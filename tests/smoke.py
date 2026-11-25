"""Run against a fresh, isolated CRM instance with a dedicated empty database."""
import base64
import datetime
import http.cookiejar
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

TODAY = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=5,minutes=30))).date().isoformat()
BASE = os.getenv('GM_TEST_URL','http://127.0.0.1:8080/index.php')
PNG = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X1AAAAABJRU5ErkJggg==')

class Client:
    def __init__(self):
        self.http = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''

    def request(self, page, data=None, files=None, expected=200):
        address = BASE + '?page=' + page
        if data is None:
            request = urllib.request.Request(address)
        else:
            fields = {'csrf':self.csrf} | data
            if files:
                boundary = 'GM-test-boundary'
                chunks = []
                for key, value in fields.items():
                    for item in value if isinstance(value,list) else [value]:
                        chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{item}\r\n'.encode())
                for key, value in files.items():
                    chunks.extend([f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="card.png"\r\nContent-Type: image/png\r\n\r\n'.encode(),value,b'\r\n'])
                request = urllib.request.Request(address,b''.join(chunks)+f'--{boundary}--\r\n'.encode(),{'Content-Type':'multipart/form-data; boundary='+boundary})
            else:
                request = urllib.request.Request(address,urllib.parse.urlencode(fields,doseq=True).encode())
        try:
            response = self.http.open(request)
        except urllib.error.HTTPError as error:
            response = error
        body = response.read()
        assert response.code == expected, (page,response.code,body[:500])
        token = re.search(rb'name="csrf" value="([0-9a-f]+)"',body)
        if token: self.csrf = token[1].decode()
        return body, response.url

    def login(self,email,password):
        self.request('login')
        return self.request('login',{'email':email,'login_password':password})

def contains(result, text):
    body, location = result
    assert text.encode() in body, (text,location,re.findall(rb'<p class="notice[^>]*>(.*?)</p>',body))

if __name__ == '__main__':
    admin = Client()
    admin.request('install')
    install_fields = {name:os.environ['GM_TEST_'+name.upper()] for name in ('install_key','database','user','database_password')}
    install_fields |= {'host':'127.0.0.1','port':os.getenv('GM_TEST_DB_PORT','3306'),
                       'name':'Admin One','email':'admin@example.test','new_password':'Admin-Private-Test-123'}
    admin.request('install',install_fields | {'install_key':'invalid','install_action':'Install'},expected=403)
    contains(admin.request('install',{k:v for k,v in install_fields.items() if k not in ('name','email','new_password')} | {'install_action':'Test connection'}),'Database is reachable')
    contains(admin.request('install',install_fields | {'install_action':'Install'}),'Setup complete')
    admin.request('install',expected=404)
    contains(admin.login('admin@example.test','Admin-Private-Test-123'),'Dashboard')
    admin.request('employees',{'csrf':'wrong'},expected=403)
    admin.request('employees&new=1',{'name':'Trader Two','email':'trader@example.test','new_password':'Trader-Temporary-123','role':'Employee','active':'1'})
    employee = Client()
    contains(employee.login('trader@example.test','Trader-Temporary-123'),'Change your temporary password')
    contains(employee.request('settings',{'current':'Trader-Temporary-123','new_password':'Trader-Final-Private-123','confirmation':'Trader-Final-Private-123'}),'Password changed.')
    employee.request('employees',expected=403)
    employee.request('master',expected=403)
    employee.request('master&new_metal=1',{'name':'Blocked category','active':'1'},expected=403)
    employee.request('employees&id=2',{'name':'Trader Two','email':'trader@example.test','role':'Admin','active':'1'},expected=403)
    metals = admin.request('master&new_metal=1',{'name':'Test Titanium','active':'1'})
    metal_id = int(metals[1].split('metal=')[-1])
    grades = admin.request('master&new_grade=1',{'name':'Test Ti Sheet','metal_id':metal_id,'active':'1'})
    grade_id = int(grades[1].split('grade=')[-1])
    contains(employee.request('contact'), 'Test Titanium / General Products / Test Ti Sheet')
    contains(admin.request(f'master&grade={grade_id}',{'name':'Test Ti Plate','active':'1'}),'Test Ti Plate')
    contains(admin.request(f'master&metal={metal_id}',{'name':'Test Titanium','active':'0'}),'Inactive')
    assert b'Test Ti Plate' not in employee.request('contact')[0]
    contains(admin.request(f'master&metal={metal_id}',{'name':'Test Titanium','active':'1'}),'Catalogue updated.')
    contains(employee.request('contact'),'Test Titanium / General Products / Test Ti Plate')
    employee.request('backup',{},expected=403)
    employee.request('export&source=audit',expected=403)
    employee.request('conference',{'name':'Metals Forum','start_date':'2026-11-25','end_date':'2026-11-26','city':'Mumbai','country':'India'})
    employee.request('contact')
    contact = {'first_name':'Asha','last_name':'Patel','company':'=METALS','email':'asha@example.test','country':'India','mobile':'+919123456789',
               'classification':'Both','selling_metals[]':['2'],'buying[]':['1'],'selling[]':['2'],'conferences[]':['1']}
    contains(employee.request('contact',contact | {'mobile':'+9------'}),'Enter the mobile number')
    contains(employee.request('contact',contact,{'front':b'not an image'}),'Choose a valid JPEG')
    contains(employee.request('contact',contact,{'front':PNG,'back':PNG}),'Contact saved.')
    contains(employee.request('contact',contact),'Review possible duplicates')
    assert employee.request('card&id=1')[0] == PNG
    anon = Client()
    contains(anon.request('card&id=1'),'Sign in')
    contains(admin.request('contacts&country=India&metal=1&grade=1&conference=1&employee=2&q=Asha'),'1 matching contacts')
    contains(admin.request('contacts&to=2026-02-31'),'0 matching contacts')
    contains(admin.request('contacts&to=9999-12-31'),'1 matching contacts')
    contains(admin.request('contacts&from='+TODAY+'&to='+TODAY),'1 matching contacts')
    contains(admin.request('contacts&q=%25'),'0 matching contacts')
    contains(admin.request('suppliers&metal=2'),'1 matching contacts')
    contains(admin.request('buyers&metal=2'),'0 matching contacts')
    contains(admin.request('suppliers&grade=1'),'0 matching contacts')
    contains(admin.request('buyers&grade=1'),'1 matching contacts')
    contains(admin.request('contact&id=1',contact | {'revision':'1'}),'Contact saved.')
    employee.request('contact&id=1',contact | {'revision':'1'},expected=403)
    contains(admin.request('contact&id=1',contact | {'revision':'1'}),'This contact changed.')
    contains(admin.request('export&country=India'),"'=METALS")
    contains(admin.request('export&country=India'),"UBC")
    escaped = contact | {'first_name':'<trade sample>','email':'escaped@example.test','company':'Second Firm','mobile':''}
    saved = employee.request('contact', escaped)
    contains(saved,'&lt;trade sample&gt;')
    assert b'<trade sample>' not in saved[0]
    contains(employee.request('opportunity',{'contact_id':'1','grade_id':'1','direction':'Buying','pricing_basis':'LME','monthly_mt':'15.25'}),'Opportunity saved')
    contains(employee.request('opportunities'),'15.250')
    followup = {'contact_id':'1','assigned_to':'1','due_date':'2020-01-01','priority':'High','status':'Negotiation','notes':'Check terms','action':'Save'}
    contains(employee.request('followup',followup),'Follow-up saved')
    employee.request('followup&id=1',followup,expected=403)
    contains(admin.request('followups&when=overdue'),'Overdue')
    contains(admin.request('followup&id=1',followup | {'action':'Complete','next_date':'2099-01-01'}),'Follow-up completed.')
    contains(admin.request('followup&id=1',followup | {'action':'Complete','next_date':'2099-01-01'}),'already complete')
    contains(admin.request('followups&when=pending'),'2099-01-01')
    contains(admin.request('followup&id=1'),'Check terms')
    contains(admin.request('contacts&status=Negotiation'),'1 matching contacts')
    contains(admin.request('export&source=followups&when=completed'),'Check terms')
    contains(employee.request('followup',followup | {'assigned_to':'2','due_date':TODAY}),'Follow-up saved')
    contains(admin.request('followups&when=today'),'Trader Two')
    contains(admin.request('reports'),'Employee activity')
    backup, _ = admin.request('backup',{})
    assert b'INSERT INTO `cards`' in backup and backup.endswith(b'COMMIT;\n')
    if len(sys.argv) > 1:
        with open(sys.argv[1],'wb') as out: out.write(backup)
    contains(admin.request('employees&id=2',{'name':'Trader Two','email':'trader@example.test','role':'Employee','active':'1','new_password':'Reset-Fixture-123'}),'temporary password')
    contains(employee.request('contacts'),'Sign in')
    contains(employee.login('trader@example.test','Reset-Fixture-123'),'Change your temporary password')
    admin.request('employees&id=2',{'name':'Trader Two','email':'trader@example.test','role':'Employee','active':'0'})
    contains(employee.request('contacts'),'Sign in')
    outsider = Client()
    outsider.request('login')
    for _ in range(10):
        contains(outsider.request('login',{'email':'unknown@example.test','login_password':'incorrect'}),'incorrect')
    outsider.request('login',{'email':'unknown@example.test','login_password':'incorrect'},expected=429)
    print('PASS: installer, login, CSRF, rate limiting, employee authorization and deactivation, contacts, duplicates, uploads, filters, export, opportunity, follow-up and backup')
