"""Run against the fixture created by smoke.py on an isolated test database."""
import datetime
import os
import re
import subprocess
from smoke import Client, contains

IST = datetime.timezone(datetime.timedelta(hours=5,minutes=30))
now = datetime.datetime.now(IST).replace(second=0,microsecond=0)
start = now + datetime.timedelta(minutes=12)
end = start + datetime.timedelta(minutes=45)
fmt = lambda moment: moment.strftime('%Y-%m-%dT%H:%M')

def saved_id(result):
    return re.search(r'[?&](?:id|category|grade)=(\d+)',result[1])[1]

admin = Client()
contains(admin.login('admin@example.test','Admin-Private-Test-123'),'Dashboard')
for number in range(2):
    admin.request('employees&new=1',{'name':f'Calendar Fixture {number}', 'email':f'calendar{number}@example.test',
        'new_password':'Calendar-Temp-Fixture-123','role':'Employee','active':'1'})
employee, observer = Client(), Client()
for number, client in enumerate([employee,observer]):
    client.login(f'calendar{number}@example.test','Calendar-Temp-Fixture-123')
    contains(client.request('settings',{'current':'Calendar-Temp-Fixture-123','new_password':'Calendar-Final-Fixture-123','confirmation':'Calendar-Final-Fixture-123'}),'Password changed.')

made = admin.request('master&new_category=1',{'metal_id':'1','name':'Test Turnings','active':'1'})
category = saved_id(made)
grade = saved_id(admin.request('master&new_grade=1',{'category_id':category,'name':'Test Fine Turnings','active':'1'}))
contains(employee.request('contact'),'Aluminium / Test Turnings / Test Fine Turnings')
employee.request('master&category='+category,{'name':'Blocked','active':'1'},expected=403)
created = employee.request('contact',{'first_name':'Meeting Fixture','company':'Sample Relationship Co','email':'sample@example.test',
    'classification':'Both','buying_categories[]':[category],'selling[]':[grade]})
contact = saved_id(created)
contains(admin.request(f'contacts&classification=Buyer&category={category}'),'1 matching contacts')
contains(admin.request(f'contacts&classification=Supplier&category={category}&grade={grade}'),'1 matching contacts')
contains(admin.request(f'export&category={category}'),'Aluminium / Test Turnings')
contains(employee.request('opportunity',{'contact_id':contact,'grade_id':grade,'direction':'Selling','pricing_basis':'Fixed price'}),'Opportunity saved.')
contains(employee.request('opportunities&category='+category),'Aluminium / Test Turnings / Test Fine Turnings')

details = {'contact_id':contact,'title':'Fixture private appointment','starts_at':fmt(start),'ends_at':fmt(end),
    'agenda':'Discuss monthly tonnage','status':'Scheduled','visibility':'Private','notification_minutes':'30','grade_id':grade,
    'participants[]':['4']}
meeting = saved_id(employee.request('meeting',details))
contains(observer.request('meeting&id='+meeting),'Fixture private appointment')
contains(admin.request('meetings&view=day&date='+start.date().isoformat()),'Fixture private appointment')
contains(observer.request('meeting',details | {'title':'Overlapping slot','visibility':'Team'}),'already has a scheduled')
contains(employee.request('meeting&id='+meeting,details | {'revision':'99'}),'This meeting changed.')
ics = employee.request('meeting-ics&id='+meeting)[0]
assert b'BEGIN:VCALENDAR\r\n' in ics and b'BEGIN:VALARM' in ics and b'DTSTART:' in ics
anonymous = Client()
contains(anonymous.request('meeting-ics&id='+meeting),'Sign in')
admin.request('employees&new=1',{'name':'Uninvited Fixture','email':'uninvited@example.test','new_password':'Calendar-Temp-Fixture-123','role':'Employee','active':'1'})
outsider = Client()
outsider.login('uninvited@example.test','Calendar-Temp-Fixture-123')
outsider.request('settings',{'current':'Calendar-Temp-Fixture-123','new_password':'Calendar-Final-Fixture-123','confirmation':'Calendar-Final-Fixture-123'})
outsider.request('meeting&id='+meeting,expected=403)
outsider.request('meeting-ics&id='+meeting,expected=403)
assert b'Fixture private appointment' not in outsider.request('meetings&view=day&date='+start.date().isoformat())[0]
contains(employee.request('meeting',details | {'contact_id':'','new_contact':'New fixture guest','new_company':'New fixture firm',
    'title':'Conference gathering','conference_id':'1','visibility':'Team','starts_at':fmt(end),'ends_at':fmt(end+datetime.timedelta(hours=1)),
    'notification_minutes':''}),'Meeting saved.')
contains(admin.request('meetings&view=conference&conference=1'),'Conference gathering')

interaction = {'contact_id':contact,'kind':'Completed meeting','subject':'Fixture relationship discussion','notes':'Agreed to review twenty tonnes.',
    'occurred_at':fmt(now),'grade_id':grade,'followup_date':now.date().isoformat(),'followup_notes':'Request specification'}
note = saved_id(employee.request('interaction',interaction,{'attachment':b'Plain text fixture attachment\n'}))
contains(employee.request('interaction&id='+note),'Open follow-up')
amended = interaction | {'revision':'1','notes':'Revised to review thirty tonnes.','followup_date':''}
contains(employee.request('interaction&id='+note,amended),'Agreed to review twenty tonnes.')
observer.request('interaction&id='+note,amended,expected=403)
private_note = saved_id(employee.request('interaction&meeting='+meeting,interaction | {
    'subject':'Private discussion fixture','followup_date':'','notes':'Private discussion details'}))
outsider.request('interaction&id='+private_note,expected=403)
assert b'Private discussion fixture' not in outsider.request('relationships&contact='+contact)[0]
contains(employee.request('relationships&contact='+contact),'Private discussion fixture')
contains(employee.request('ai-action',{'purpose':'briefing','contact':contact}),'Revised to review thirty tonnes.')
contains(employee.request('ai-action',{'purpose':'summary','interaction':note}),'AI unavailable')
assert b'"available":false' in employee.request('ai-action',{'purpose':'card','ocr_text':'Example text'})[0]
contains(employee.request('interaction',{'company_name':'Standalone company fixture','occurred_at':fmt(now),
    'kind':'WhatsApp','subject':'Standalone company discussion','notes':'Company-level notes.','followup_notes':'Check declared origin.'}),'Interaction recorded.')
contains(employee.request('relationships'),'Standalone company discussion')
contains(employee.request('relationships'),'Check declared origin.')

employee.request('integrations',expected=403)
settings = {'ai_enabled':'0','ai_model':'gpt-4.1-mini','ai_daily_limit':'10',
    'company_intro':'Global Metals supplies non-ferrous trading services.','mail_approval':'Management'}
contains(admin.request('integrations',settings),'Integration settings saved.')
contains(employee.request('mail-account',{'address':'calendar0@example.test','mail_password':'Synthetic-Only-Not-Live','signature':'Calendar Fixture'}),'Mailbox settings saved.')
template = employee.request('mail-compose&interaction='+note,{'purpose':'Thank you','action':'Template'})
contains(template,'Revised to review thirty tonnes.')
contains(template,settings['company_intro'])
draft_content = {'purpose':'Thank you','recipients':'sample@example.test','subject':'Synthetic fixture thank you',
    'body':'Thank you for reviewing thirty tonnes.','signature':'Calendar Fixture','action':'Save'}
draft = saved_id(employee.request('mail-compose&interaction='+note,draft_content,{'attachment':b'Fixture mail attachment\n'}))
observer.request('mail-compose&id='+draft,expected=403)
contains(employee.request('mail-compose&id='+draft,{'action':'Send'}),'Only an approved email can be sent.')
employee.request('mail-compose&id='+draft,{'action':'Approve'},expected=403)
view = admin.request('mail-compose&id='+draft)[0]
fingerprint = re.search(rb'name="review_fingerprint" value="([a-f0-9]+)"',view)[1].decode()
contains(admin.request('mail-compose&id='+draft,{'action':'Approve','review_fingerprint':fingerprint}),'Email approved.')
contains(employee.request('mail-compose&id='+draft,draft_content | {'body':'Changed approval content.'}),'Approval is required')
contains(admin.request('mail-compose&id='+draft,{'action':'Approve','review_fingerprint':fingerprint}),'changed after review')
contains(employee.request('mail-compose&id='+draft,{'action':'Send'}),'Only an approved email can be sent.')
admin.request('integrations',settings | {'mail_approval':'Self'})
view = employee.request('mail-compose&id='+draft)[0]
fingerprint = re.search(rb'name="review_fingerprint" value="([a-f0-9]+)"',view)[1].decode()
contains(employee.request('mail-compose&id='+draft,{'action':'Approve','review_fingerprint':fingerprint}),'Email approved.')

if os.getenv('GM_TEST_PHP') and os.getenv('GM_TEST_PRIVATE'):
    private = os.environ['GM_TEST_PRIVATE']
    php = os.environ['GM_TEST_PHP']
    subprocess.run([php,private+'/bin/reminders.php'],check=True)
    subprocess.run([php,private+'/bin/reminders.php'],check=True)
    contains(employee.request('reminders'),'Fixture private appointment')
    subprocess.run([php,os.path.join(os.path.dirname(__file__),'transport.php'),private,draft],check=True)
    contains(employee.request('mail'), 'Sent')
    contains(employee.request('relationships&contact='+contact),'Sent email')
    contains(employee.request('mail-compose&id='+draft,{'action':'Send'}),'Only an approved email can be sent.')
print('PASS: three-level catalogue, calendars, conflicts, privacy, ICS, notes, revisions, attachments, fallback, approvals and reminder inbox.')
if os.getenv('GM_TEST_MODULE_BACKUP'):
    backup = admin.request('backup',{})[0]
    assert all(token in backup for token in (b'INSERT INTO `meetings`',b'INSERT INTO `interaction_revisions`',b'INSERT INTO `mail_drafts`',b'INSERT INTO `attachments`'))
    with open(os.environ['GM_TEST_MODULE_BACKUP'],'wb') as output:
        output.write(backup)
