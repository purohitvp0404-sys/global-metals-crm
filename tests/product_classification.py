"""Run against an isolated fixture after smoke.py and modules.py."""
from smoke import Client, contains
import re

def record_id(result, key):
    return re.search(rf'[?&]{key}=(\d+)',result[1])[1]

admin, employee = Client(), Client()
admin.login('admin@example.test','Admin-Private-Test-123')
employee.login('calendar0@example.test','Calendar-Final-Fixture-123')
metal = record_id(admin.request('master&new_metal=1',{'name':'Test Niobium','active':'1'}),'metal')
category = record_id(admin.request('master&new_category=1',{'metal_id':metal,'name':'Test Bar','active':'1'}),'category')
grade = record_id(admin.request('master&new_grade=1',{'category_id':category,'name':'Test Nb Grade','active':'1'}),'grade')
contact_fields = {'first_name':'Broker Fixture','classification':'Broker','roles_present':'1',
    'business_roles[]':['Buying','Selling','Brokerage'],'buying_types[]':['Manufacturer','Processor'],'selling_types[]':['Yard Owner','Trader'],'brokerage_types':'Agent',
    'buying_metals[]':[metal],'selling_categories[]':[category],'brokerage[]':[grade]}
contact = record_id(employee.request('contact',contact_fields),'id')
contains(employee.request('contact&id='+contact),'Agent')
contains(admin.request(f'brokers&metal={metal}&category={category}&grade={grade}&business_type=Agent'),'1 matching contacts')
contains(admin.request(f'buyers&metal={metal}&category={category}&grade={grade}'),'0 matching contacts')
contains(admin.request(f'contacts&category={category}&business_type=Yard+Owner'),'1 matching contacts')
contains(admin.request(f'contacts&category={category}&business_type=Processor'),'0 matching contacts')
contains(admin.request(f'export&source=brokers&grade={grade}'),'Brokerage / Agent')
employee.request('master&grade='+grade,{'catalogue_action':'archive'},expected=403)
for key, item in [('grade',grade),('category',category),('metal',metal)]:
    contains(admin.request(f'master&{key}={item}',{'catalogue_action':'archive'}),'Current status · Archived')
    assert b'Test Nb Grade' not in employee.request('contact')[0]
    contains(admin.request(f'brokers&grade={grade}'),'0 matching contacts')
    contains(employee.request('contact&id='+contact),'Test Nb Grade')
    contains(admin.request(f'master&{key}={item}',{'catalogue_action':'delete','confirm_delete':'1'}),'Archive it instead')
    contains(admin.request(f'master&{key}={item}',{'catalogue_action':'restore'}),'Current status · Active')
    contains(admin.request(f'brokers&grade={grade}'),'1 matching contacts')

contains(admin.request('master&grade='+grade,{'name':'Renamed Nb Grade','active':'0'}),'Current status · Inactive')
assert b'Renamed Nb Grade' not in employee.request('contact')[0]
save = {key:value for key,value in contact_fields.items() if key != 'brokerage[]'}
contains(admin.request('contact&id='+contact,save | {'revision':'1'}),'Renamed Nb Grade')
contains(admin.request('master&grade='+grade,{'name':'Renamed Nb Grade','active':'1'}),'Current status · Active')
contains(admin.request(f'brokers&grade={grade}'),'1 matching contacts')
extra_m = record_id(admin.request('master&new_metal=1',{'name':'Unused Metal Fixture','active':'1'}),'metal')
extra_c = record_id(admin.request('master&new_category=1',{'name':'Unused Category Fixture','metal_id':extra_m,'active':'1'}),'category')
extra_g = record_id(admin.request('master&new_grade=1',{'name':'Unused Grade Fixture','category_id':extra_c,'active':'1'}),'grade')
for key,item in [('grade',extra_g),('category',extra_c),('metal',extra_m)]:
    admin.request(f'master&{key}={item}',{'catalogue_action':'delete','confirm_delete':'1'})
    admin.request(f'master&{key}={item}',expected=404)
print('PASS: roles and types, independent role associations, combined filters, all three lifecycle levels and historical link retention.')
