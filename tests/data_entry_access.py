"""Run against a disposable instance after smoke.py and modules.py."""
import re
from smoke import Client, contains, PNG

admin, entry, ordinary = Client(), Client(), Client()
admin.login('admin@example.test','Admin-Private-Test-123')
ordinary.login('calendar0@example.test','Calendar-Final-Fixture-123')
account = {'name':'Entry Fixture','email':'entry-access@example.test','role':'Data Entry Executive','active':'1'}
def record_id(result):
    return re.search(r'[?&]id=(\d+)',result[1])[1]
user_id = record_id(admin.request('employees&new=1',account | {'new_password':'Entry-Temporary-Fixture-123'}))
employee = 'employees&id='+user_id
contains(entry.login(account['email'],'Entry-Temporary-Fixture-123'),'Change your temporary password')
contains(entry.request('password',{'current':'Entry-Temporary-Fixture-123','new_password':'Entry-Final-Fixture-123',
    'confirmation':'Entry-Final-Fixture-123'}),'Password changed')
contains(entry.request('dashboard'),'Dashboard')
for forbidden in ['Reports','Product master','Employees','Integrations','Settings','Archived Contacts','Contact change history','Download CSV']:
    assert forbidden.encode() not in entry.request('dashboard')[0],forbidden
for route in ['reports','export','export&source=contacts','export&source=followups','export&source=audit','export&source=archived-contacts',
              'master','employees','integrations','settings','backup','archived-contacts','contact-changes','mail','meeting-ics','attachments','mail-account']:
    entry.request(route,expected=403)
for route in ['master','employees','integrations','settings','backup','export','contact-lifecycle&id=1','mail-compose']:
    entry.request(route,{'action':'archive','confirm_archive':'1'},expected=403)
scan = entry.request('scan')
contains(scan,'Extract with OpenAI')
contains(scan,'Use device OCR')
assert b'"available":false' in entry.request('ai-action',{'purpose':'card-vision','vision_consent':'1'},{'front':PNG})[0]
entry.request('ai-action',{'purpose':'briefing','contact':'1'},expected=403)
contact = {'first_name':'Entry Audit Original','roles_present':'1','business_roles[]':['Buying'],'buying_types[]':['Manufacturer'],
    'buying_metals[]':['1'],'buying_categories[]':['1'],'buying[]':['1']}
saved = record_id(entry.request('scan',contact,{'front':PNG}))
contains(entry.request('contacts&q=Entry+Audit+Original'),'1 matching contacts')
assert b'Download CSV' not in entry.request('contacts')[0]
route = 'contact&id='+saved
view = entry.request(route)
contains(view,'Edit contact')
assert b'Delete contact' not in view[0]
updated = contact | {'revision':'1','first_name':'Entry Audit Updated','buying_types[]':['Processor'],'buying[]':['2']}
contains(entry.request(route,updated),'Contact saved.')
history = admin.request('contact-changes&id='+saved)
for marker in ['Entry Fixture','Date and time (IST)','Created','Edited','Previous values','Updated values','Entry Audit Original',
               'Entry Audit Updated','Manufacturer','Processor','Taint/Tabor']:
    contains(history,marker)
entry.request('contact-changes&id='+saved,expected=403)

# A regular employee can receive edit independently. Changing overrides affects live sessions.
ordinary_fields = {'name':'Calendar Fixture 0','email':'calendar0@example.test','role':'Employee','active':'1','permissions_present':'1'}
ordinary_id = re.search(rb'page=employees&amp;id=(\d+)">Calendar Fixture 0</a>',admin.request('employees')[0])[1].decode()
ordinary.request(route,updated | {'revision':'2'},expected=403)
admin.request('employees&id='+ordinary_id,ordinary_fields | {'permissions[contact_edit]':'enable'})
contains(ordinary.request(route,updated | {'revision':'2','first_name':'Granted Edit Fixture'}),'Contact saved.')
admin.request('employees&id='+ordinary_id,ordinary_fields | {'permissions[contact_edit]':'disable'})
ordinary.request(route,updated | {'revision':'3'},expected=403)

flags = {'permissions_present':'1','permissions[export]':'enable','permissions[reports]':'enable',
    'permissions[contact_edit]':'disable','permissions[contact_create]':'disable','permissions[card_scan]':'disable',
    'permissions[contact_view]':'disable','permissions[dashboard]':'disable'}
admin.request(employee,account | flags)
for restricted in ['dashboard','contacts','contact','scan',route,'reports','export']:
    entry.request(restricted,expected=403)
entry.request('ai-action',{'purpose':'card','ocr_text':'example'},expected=403)
entry.request(route,updated | {'revision':'3'},expected=403)
new_session = Client()
contains(new_session.login(account['email'],'Entry-Final-Fixture-123'),'Change password')
admin.request(employee,account | {'permissions_present':'1','permissions[export]':'enable','permissions[reports]':'enable'})
contains(entry.request('dashboard'),'Dashboard')
contains(entry.request(route),'Edit contact')
entry.request('reports',expected=403)
entry.request('export',expected=403)
print('PASS: separate Data Entry account, allowed flows, hidden links, server-side denials, immediate permission changes and before/after audit.')
