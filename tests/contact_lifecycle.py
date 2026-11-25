"""Run after smoke.py and modules.py against a disposable CRM."""
import re
from smoke import Client, contains, PNG

admin, employee = Client(), Client()
contains(admin.login('admin@example.test','Admin-Private-Test-123'),'Dashboard')
contains(employee.login('calendar0@example.test','Calendar-Final-Fixture-123'),'Dashboard')
page = employee.request('contact')
for label in ['Buyer','Supplier','Broker','Machinery Manufacturer','Other','Manufacturer','Trader','Processor','Yard Owner']:
    contains(page,label)
fields = {'first_name':'Lifecycle Fixture','roles_present':'1','business_roles[]':['Buying','Selling','Brokerage','Machinery','Other'],
    'buying_types[]':['Manufacturer','Trader','Processor'],'selling_types[]':['Yard Owner','Trader'],
    'buying_metals[]':['1'],'brokerage[]':['1'],'machinery_metals[]':['1'],'other_metals[]':['2']}
contains(employee.request('contact',fields | {'buying_types[]':['Yard Owner']}),'Choose a valid business type')
saved = employee.request('contact',fields,{'front':PNG})
contact = re.search(r'[?&]id=(\d+)',saved[1])[1]
path = 'contact&id='+contact
lifecycle = 'contact-lifecycle&id='+contact
contains(admin.request(path),'Edit contact')
contains(admin.request(path),'Delete contact (archive)')
view = employee.request(path)[0]
assert b'Edit contact' not in view and b'Delete contact' not in view and b'Save contact' not in view
image = re.search(rb'index.php\?page=card&amp;id=(\d+)',view)[1].decode()
assert employee.request('card&id='+image)[0] == PNG
employee.request(path,fields | {'revision':'1'},expected=403)
employee.request('scan&id='+contact,fields | {'revision':'1'},expected=403)
employee.request(lifecycle,{'action':'archive','confirm_archive':'1'},expected=403)
employee.request('archived-contacts',expected=403)
admin.request(lifecycle,expected=405)
admin.request(lifecycle,{'action':'archive'},expected=400)
for label in ['Buyer','Supplier','Broker','Machinery+Manufacturer','Other']:
    contains(employee.request('contacts&q=Lifecycle&classification='+label),'1 matching contacts')
archived = admin.request(lifecycle,{'action':'archive','confirm_archive':'1'})
contains(archived,'Archived Contacts')
contains(archived,'Lifecycle Fixture')
contains(admin.request(path),'Restore contact')
admin.request(path,fields | {'revision':'2'},expected=403)
employee.request(path,expected=404)
employee.request('card&id='+image,expected=404)
assert admin.request('card&id='+image)[0] == PNG
for route in ['contacts','buyers','suppliers','brokers']:
    contains(admin.request(route+'&q=Lifecycle'),'0 matching contacts')
    contains(employee.request(route+'&q=Lifecycle'),'0 matching contacts')
assert b'Lifecycle Fixture' not in employee.request('export&source=archived-contacts')[0]
assert b'Lifecycle Fixture' not in admin.request('dashboard')[0]
employee.request(lifecycle,{'action':'restore'},expected=403)
contains(admin.request(lifecycle,{'action':'restore'}),'Contact restored.')
contains(employee.request('brokers&q=Lifecycle&grade=1'),'1 matching contacts')
contains(employee.request(path),'Yard Owner')
assert employee.request('card&id='+image)[0] == PNG
print('PASS: five classifications, fixed business types, server-side edit/delete/restore permissions, archive visibility and preserved card/product links.')
