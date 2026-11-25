<?php
function conferences(string $page): void {
    $id = idValue($_GET['id'] ?? null);
    $conference = $id ? record('conferences',$id) : [];
    $error = null;
    $fields = ['name'=>['Conference name',180,'text'],'start_date'=>['Start date',10,'date'],
        'end_date'=>['End date',10,'date'],'city'=>['City',120,'text'],'country'=>['Country',120,'text'],
        'venue'=>['Venue',200,'text'],'notes'=>['Conference notes',12000,'textarea']];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $data = [];
            foreach ($fields as $key=>[, $length,$type]) $data[$key] = $type === 'date' ? day($key) : value($key,$length,$key==='name');
            if ($data['end_date'] < $data['start_date']) throw new InputError('The end date must be on or after the start date.');
            $saved = atomic(function () use ($data,$id) {
                $saved = save('conferences',$data,$id);
                audit($id ? 'updated' : 'created','conference',$saved);
                return $saved;
            });
            $_SESSION['flash'] = 'Conference saved.';
            go('conference',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($page === 'conferences' ? 'Conferences' : ($conference['name'] ?? 'Add conference'),'conferences');
    showError($error);
    if ($page === 'conferences') {
        buttonLink('Add conference','conference');
        $records = rows('SELECT c.*,COUNT(l.contact_id) AS contacts FROM conferences c LEFT JOIN contact_conferences l ON l.conference_id=c.id GROUP BY c.id,c.name,c.start_date,c.end_date,c.city,c.country,c.venue,c.notes ORDER BY c.start_date DESC');
        table(['Conference','Dates','Location','Contacts'],$records,fn($c)=>[
            linkTo($c['name'],'conference',['id'=>$c['id']]),e($c['start_date'] . ' to ' . $c['end_date']),
            e(trim($c['city'] . ' ' . $c['country'])),linkTo((string)$c['contacts'],'contacts',['conference'=>$c['id']])
        ]);
    } else {
        if ($id) buttonLink('Conference meeting schedule','meetings',['conference'=>$id,'view'=>'conference'],true);
        if ($id) buttonLink('Conference contact report','contacts',['conference'=>$id],true);
        formStart('conference',$id ? ['id'=>$id] : []);
        echo '<div class="form-grid">';
        foreach ($fields as $key=>[$label,$length,$type]) field($key,$label,$conference[$key] ?? '',$type,$key==='name'||$type==='date',$length);
        echo '</div><button>Save conference</button></form>';
    }
    endPage();
}
function opportunities(string $page): void {
    $id = idValue($_GET['id'] ?? null);
    $opportunity = $id ? record('opportunities',$id) : [];
    $contactId = (int)($opportunity['contact_id'] ?? idValue($_GET['contact'] ?? null));
    $contact = $contactId ? record('contacts',$contactId) : [];
    $fields = ['monthly_mt'=>['Monthly quantity in MT',14,'text'],'specifications'=>['Specifications',12000,'textarea'],
        'origin'=>['Material origin',150,'text'],'destination'=>['Destination',150,'text'],
        'target_price'=>['Target price and currency',120,'text'],'payment_terms'=>['Payment terms',255,'text'],
        'delivery_terms'=>['Delivery terms',255,'text'],'notes'=>['Business notes',12000,'textarea']];
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $contactId = $id ? $contactId : idValue($_POST['contact_id'] ?? null);
            record('contacts',$contactId);
            $grade = idValue($_POST['grade_id'] ?? null);
            if (!isset(gradeOptions(true)[$grade]) && (int)($opportunity['grade_id'] ?? 0) !== $grade) throw new InputError('Choose an active grade.');
            if (!$grade) throw new InputError('Choose a grade.');
            $data = ['contact_id'=>$contactId,'grade_id'=>$grade,'direction'=>choice('direction',['Buying','Selling']),
                'pricing_basis'=>choice('pricing_basis',['LME','Fixed price','Other'])];
            foreach ($fields as $key=>[, $length]) $data[$key] = value($key,$length);
            if ($data['monthly_mt'] !== '' && !preg_match('/^\d{1,10}(?:\.\d{1,3})?$/D',$data['monthly_mt'])) throw new InputError('Enter a nonnegative monthly quantity with up to three decimal places.');
            if ($data['monthly_mt'] === '') $data['monthly_mt'] = null;
            $saved = atomic(function () use ($data,$id) {
                $saved = save('opportunities',$data,$id);
                audit($id ? 'updated' : 'created','opportunity',$saved);
                return $saved;
            });
            $_SESSION['flash'] = 'Opportunity saved.';
            go('opportunity',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($page === 'opportunities' ? 'Opportunities' : ($id ? 'Edit opportunity' : 'Add opportunity'),'opportunities');
    showError($error);
    if ($page === 'opportunities') {
        buttonLink('Add opportunity','opportunity',$contactId ? ['contact'=>$contactId] : []);
        echo '<form class="panel form"><input type="hidden" name="page" value="opportunities">';
        if ($contactId) echo '<input type="hidden" name="contact" value="' . e($contactId) . '">';
        echo '<div class="form-grid">';
        productFilterForm();
        echo '</div><button>Filter opportunities</button></form>';
        $where = $contactId ? ['c.id=?'] : ['1=1'];
        $filters = $contactId ? [$contactId] : [];
        foreach (['metal'=>'m.id','category'=>'p.id','grade'=>'g.id'] as $key=>$column) {
            $selected = idValue($_GET[$key] ?? null);
            if ($selected) { $where[] = "$column=?"; $filters[] = $selected; }
        }
        $records = rows("SELECT o.*,m.name AS metal,p.name AS category,g.name AS grade,c.first_name,c.last_name,c.company
            FROM opportunities o JOIN grades g ON g.id=o.grade_id JOIN metals m ON m.id=g.metal_id
            JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id JOIN contacts c ON c.id=o.contact_id
            WHERE " . implode(' AND ',$where) . ' ORDER BY o.id DESC',$filters);
        table(['Contact','Direction','Metal / category / grade','MT / month','Pricing basis',''],$records,fn($o)=>[
            linkTo(contactName($o),'contact',['id'=>$o['contact_id']]),e($o['direction']),e($o['metal'] . ' / ' . $o['category'] . ' / ' . $o['grade']),
            e($o['monthly_mt']),e($o['pricing_basis']),linkTo('Edit','opportunity',['id'=>$o['id']])
        ]);
    } else {
        formStart('opportunity',($id ? ['id'=>$id] : []) + ($contactId ? ['contact'=>$contactId] : []));
        echo '<div class="form-grid">';
        if ($id) echo '<p>' . linkTo(contactName($contact),'contact',['id'=>$contactId]) . '</p>';
        else selectField('contact_id','Contact',contactOptions(),$contactId,false,'Choose contact');
        $grades = gradeOptions(true);
        if ($id) $grades += array_intersect_key(gradeOptions(),[$opportunity['grade_id']=>true]);
        selectField('grade_id','Metal / category / grade',$grades,$opportunity['grade_id'] ?? '',false,'Choose grade');
        selectField('direction','Requirement',enums(['Buying','Selling']),$opportunity['direction'] ?? 'Buying');
        selectField('pricing_basis','Pricing basis',enums(['LME','Fixed price','Other']),$opportunity['pricing_basis'] ?? 'LME');
        foreach ($fields as $key=>[$label,$length,$type]) field($key,$label,$opportunity[$key] ?? '',$type,false,$length);
        echo '</div><button>Save opportunity</button></form>';
    }
    endPage();
}
function contactOptions(): array {
    return options("SELECT id,CONCAT_WS(' · ',NULLIF(TRIM(CONCAT(first_name,' ',last_name)),''),NULLIF(company,'')) FROM contacts WHERE archived_at IS NULL ORDER BY company,first_name,last_name");
}
function followupFilter(array $input): array {
    $where = [];
    $values = [];
    foreach (['contact'=>'f.contact_id','employee'=>'f.assigned_to','status'=>'f.status'] as $key=>$column) {
        $value = param($input,$key);
        if ($value !== '') { $where[] = "$column=?"; $values[] = $value; }
    }
    $when = match (param($input,'when')) {
        'today'=>'f.completed_at IS NULL AND f.due_date=CURRENT_DATE',
        'overdue'=>'f.completed_at IS NULL AND f.due_date<CURRENT_DATE',
        'pending'=>'f.completed_at IS NULL',
        'completed'=>'f.completed_at IS NOT NULL',
        default=>'1=1'
    };
    $where[] = $when;
    return [implode(' AND ',$where),$values];
}
function followupRecords(array $input): array {
    [$where,$values] = followupFilter($input);
    return rows("SELECT f.*,c.first_name,c.last_name,c.company,e.name AS assignee FROM followups f JOIN contacts c ON c.id=f.contact_id JOIN employees e ON e.id=f.assigned_to WHERE $where ORDER BY f.completed_at IS NOT NULL,f.due_date,f.id",$values);
}
function followups(string $page): void {
    global $me;
    $id = idValue($_GET['id'] ?? null);
    $followup = $id ? record('followups',$id) : [];
    $contactId = (int)($followup['contact_id'] ?? idValue($_GET['contact'] ?? null));
    $contact = $contactId ? record('contacts',$contactId) : [];
    $canChange = !$id || $me['role'] === 'Admin' || (int)$followup['assigned_to'] === (int)$me['id'];
    $assignees = options('SELECT id,name FROM employees WHERE active=1 ORDER BY name');
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canChange) stop(403);
        try {
            $action = choice('action',['Save','Complete']);
            $data = [
                'contact_id'=>$id ? $contactId : idValue($_POST['contact_id'] ?? null),
                'assigned_to'=>idValue($_POST['assigned_to'] ?? null),
                'due_date'=>day('due_date'),'priority'=>choice('priority',['Low','Normal','High']),
                'status'=>choice('status',STATUSES),'notes'=>value('notes',12000)
            ];
            record('contacts',$data['contact_id']);
            if (!isset($assignees[$data['assigned_to']])) throw new InputError('Assign an active employee.');
            $next = $action === 'Complete' ? day('next_date',false) : '';
            if ($next !== '' && $next < date('Y-m-d')) throw new InputError('The next follow-up must be today or later.');
            if ($next !== '' && $data['status'] === 'Closed') throw new InputError('Choose an open status to schedule the next follow-up.');
            $saved = atomic(function () use ($id,$me,$action,$data,$next) {
                if ($id) {
                    $locked = row('SELECT assigned_to,completed_at FROM followups WHERE id=? FOR UPDATE',[$id]);
                    if ($me['role'] !== 'Admin' && (int)$locked['assigned_to'] !== (int)$me['id']) stop(403);
                    if ($locked['completed_at']) throw new InputError('This follow-up is already complete.');
                }
                if (!$id && $action === 'Complete') throw new InputError('Save the follow-up first.');
                $data['completed_at'] = $action === 'Complete' ? date('Y-m-d H:i:s') : null;
                $saved = save('followups',$data,$id);
                followupAudit($saved,$data,$action === 'Complete' ? 'completed' : ($id ? 'updated' : 'created'));
                if ($next !== '') {
                    $data['due_date'] = $next;
                    $data['notes'] = '';
                    $data['completed_at'] = null;
                    $newId = save('followups',$data);
                    followupAudit($newId,$data,'scheduled next');
                }
                return $saved;
            });
            $_SESSION['flash'] = $action === 'Complete' ? 'Follow-up completed.' : 'Follow-up saved.';
            go('followup',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($page==='followups' ? 'Follow-ups' : ($id ? 'Follow-up details' : 'Schedule follow-up'),'followups');
    showError($error);
    if ($page === 'followups') {
        buttonLink('Schedule follow-up','followup',$contactId ? ['contact'=>$contactId] : []);
        echo '<form class="panel form"><input type="hidden" name="page" value="followups"><div class="form-grid">';
        selectField('contact','Contact',contactOptions(),$contactId,false,'All');
        selectField('employee','Assignee',options('SELECT id,name FROM employees ORDER BY name'),param($_GET,'employee'),false,'All');
        selectField('status','Status',enums(STATUSES),param($_GET,'status'),false,'All');
        selectField('when','Due', ['today'=>'Today','pending'=>'Pending','overdue'=>'Overdue','completed'=>'Completed'],param($_GET,'when'),false,'All');
        echo '</div><div class="actions"><button>Apply filters</button>';
        buttonLink('Download CSV','export',['source'=>'followups']+array_intersect_key($_GET,array_flip(['contact','employee','status','when'])),true);
        echo '</div></form>';
        followupTable(followupRecords($_GET));
    } else {
        if ($id) echo '<p>' . linkTo(contactName($contact),'contact',['id'=>$contactId]) . ' · ' . e($followup['due_date']) . ' · ' . e($followup['status']) . ' · ' . e($followup['priority']) . '</p>';
        if ($canChange && empty($followup['completed_at'])) {
            formStart('followup',$id ? ['id'=>$id] : ($contactId ? ['contact'=>$contactId] : []));
            echo '<div class="form-grid">';
            if (!$id) selectField('contact_id','Contact',contactOptions(),$contactId,false,'Choose contact');
            selectField('assigned_to','Assignee',$assignees,$followup['assigned_to'] ?? $me['id'],false,'Choose employee');
            field('due_date','Due date',$followup['due_date'] ?? date('Y-m-d'),'date',true);
            selectField('priority','Priority',enums(['Low','Normal','High']),$followup['priority'] ?? 'Normal');
            selectField('status','Status',enums(STATUSES),$followup['status'] ?? 'New');
            field('notes','Discussion notes',$followup['notes'] ?? '','textarea',false,12000);
            if ($id) field('next_date','Next date if completing','','date');
            echo '</div><div class="actions"><button name="action" value="Save">Save</button>';
            if ($id) echo '<button name="action" value="Complete" class="quiet">Mark complete</button>';
            echo '</div></form>';
        } elseif ($id) {
            echo '<p class="panel">' . nl2br(e($followup['notes'])) . '</p>';
        }
        if ($id) {
            echo '<h2>Follow-up history</h2>';
            table(['When (IST)','Employee','Change'],rows('SELECT h.*,e.name FROM followup_history h JOIN employees e ON e.id=h.employee_id WHERE h.followup_id=? ORDER BY h.id DESC',[$id]),function ($entry) {
                $old = json_decode($entry['snapshot'],true);
                return [e($entry['created_at']),e($entry['name']),e($old['event'] . ' · ' . $old['due_date'] . ' · ' . $old['status']) . '<br>' . nl2br(e($old['notes']))];
            });
        }
    }
    endPage();
}
function followupAudit(int $id,array $data,string $event): void {
    global $me;
    save('followup_history',['followup_id'=>$id,'employee_id'=>$me['id'],'snapshot'=>json_encode(['event'=>$event]+$data,JSON_THROW_ON_ERROR)]);
    audit($event,'follow-up',$id);
}
function followupTable(array $records): void {
    table(['Contact','Due','Assignee','Priority','Status','Completion'],$records,fn($f)=>[
        linkTo(contactName($f),'followup',['id'=>$f['id']]),e($f['due_date']),e($f['assignee']),e($f['priority']),e($f['status']),
        $f['completed_at'] ? e($f['completed_at']) : ($f['due_date'] < date('Y-m-d') ? '<span class="overdue">Overdue</span>' : 'Pending')
    ]);
}
