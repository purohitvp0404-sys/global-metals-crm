<?php
function dashboard(): void {
    $counts = row("SELECT COUNT(*) AS total,COUNT(CASE WHEN (classification LIKE '%Buyer%' OR classification='Both') THEN 1 END) AS buyers,COUNT(CASE WHEN (classification LIKE '%Supplier%' OR classification='Both') THEN 1 END) AS suppliers,COUNT(CASE WHEN classification LIKE '%Broker%' THEN 1 END) AS brokers FROM contacts WHERE archived_at IS NULL");
    $due = row('SELECT COUNT(CASE WHEN due_date=CURRENT_DATE THEN 1 END) AS today,COUNT(CASE WHEN due_date<CURRENT_DATE THEN 1 END) AS overdue FROM followups WHERE completed_at IS NULL');
    headPage('Dashboard','dashboard');
    echo '<div class="intro"><p>Contact and follow-up activity <span>·</span> ' . e(date('d M Y')) . ' IST</p><div class="actions">';
    buttonLink('Add contact','contact',[],true);
    buttonLink('Scan visiting card','scan');
    echo '</div></div>';
    if (routeAllowed('meetings')) buttonLink('Meeting calendar','meetings',[],true);
    buttonLink('Meeting reminders','reminders',[],true);
    echo '<div class="metrics">';
    foreach ([
        ['Total contacts',$counts['total'],'contacts',[]],['Buyers',$counts['buyers'],'buyers',[]],
        ['Suppliers',$counts['suppliers'],'suppliers',[]],['Brokers',$counts['brokers'],'brokers',[]],["Today's follow-ups",$due['today'],'followups',['when'=>'today']],
        ['Overdue follow-ups',$due['overdue'],'followups',['when'=>'overdue']]
    ] as [$label,$total,$route,$parameters]) {
        if (!routeAllowed($route,$parameters)) continue;
        echo '<a class="metric" href="' . e(url($route,$parameters)) . '"><span>' . e($label) . '</span><strong>' . e($total) . '</strong></a>';
    }
    echo '</div>';
    if (can('contact_view')) {
        echo '<div class="charts">';
        foreach (breakdowns() as [$title,$filter,$sql]) {
            if ($filter === 'grade') continue;
            chart($title,$filter,rows($sql . ' LIMIT 8'));
        }
        echo '</div><section class="section"><h2>Recent contacts</h2>';
        contactsTable(rows('SELECT c.*,e.name AS employee FROM contacts c JOIN employees e ON e.id=c.created_by WHERE c.archived_at IS NULL ORDER BY c.id DESC LIMIT 8'));
        echo '</section>';
    }
    if (routeAllowed('followups')) {
        echo '<section class="section"><h2>Due today</h2>';
        followupTable(array_slice(followupRecords(['when'=>'today']),0,8));
        echo '</section><section class="section"><h2>Overdue</h2>';
        followupTable(array_slice(followupRecords(['when'=>'overdue']),0,8));
        echo '</section>';
    }
    endPage();
}
function breakdowns(): array {
    return [
        ['Contacts by metal','metal','SELECT m.id AS filter,m.name,COUNT(DISTINCT live.id) AS total FROM metals m LEFT JOIN (SELECT metal_id,contact_id FROM contact_metals UNION ALL SELECT p.metal_id,c.contact_id FROM contact_categories c JOIN product_categories p ON p.id=c.category_id WHERE p.active=1 AND p.archived_at IS NULL UNION ALL SELECT g.metal_id,cp.contact_id FROM contact_products cp JOIN grades g ON g.id=cp.grade_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories pc ON pc.id=gc.category_id WHERE g.active=1 AND g.archived_at IS NULL AND pc.active=1 AND pc.archived_at IS NULL) p ON p.metal_id=m.id LEFT JOIN contacts live ON live.id=p.contact_id AND live.archived_at IS NULL WHERE m.active=1 AND m.archived_at IS NULL GROUP BY m.id,m.name ORDER BY total DESC,m.name'],
        ['Contacts by country','country',"SELECT country AS filter,country AS name,COUNT(*) AS total FROM contacts WHERE archived_at IS NULL AND country<>'' GROUP BY country ORDER BY total DESC,country"],
        ['Contacts by conference','conference','SELECT c.id AS filter,c.name,COUNT(live.id) AS total FROM conferences c LEFT JOIN contact_conferences l ON l.conference_id=c.id LEFT JOIN contacts live ON live.id=l.contact_id AND live.archived_at IS NULL GROUP BY c.id,c.name ORDER BY total DESC,c.name'],
        ['Contacts added by employee','employee','SELECT e.id AS filter,e.name,COUNT(c.id) AS total FROM employees e LEFT JOIN contacts c ON c.created_by=e.id AND c.archived_at IS NULL GROUP BY e.id,e.name ORDER BY total DESC,e.name'],
        ['Contacts by product category','category',"SELECT p.id AS filter,CONCAT(m.name,' / ',p.name) AS name,COUNT(DISTINCT live.id) AS total
            FROM product_categories p JOIN metals m ON m.id=p.metal_id LEFT JOIN
            (SELECT category_id,contact_id FROM contact_categories UNION ALL SELECT gc.category_id,cp.contact_id FROM contact_products cp JOIN grade_categories gc ON gc.grade_id=cp.grade_id JOIN grades g ON g.id=cp.grade_id WHERE g.active=1 AND g.archived_at IS NULL) a ON a.category_id=p.id LEFT JOIN contacts live ON live.id=a.contact_id AND live.archived_at IS NULL WHERE p.active=1 AND p.archived_at IS NULL AND m.active=1 AND m.archived_at IS NULL
            GROUP BY p.id,m.name,p.name ORDER BY total DESC,name"],
        ['Contacts by grade','grade',"SELECT g.id AS filter,CONCAT(m.name,' / ',p.name,' / ',g.name) AS name,COUNT(DISTINCT live.id) AS total
            FROM grades g JOIN metals m ON m.id=g.metal_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id
            LEFT JOIN contact_products cp ON cp.grade_id=g.id LEFT JOIN contacts live ON live.id=cp.contact_id AND live.archived_at IS NULL WHERE g.active=1 AND g.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND m.active=1 AND m.archived_at IS NULL GROUP BY g.id,m.name,p.name,g.name ORDER BY total DESC,name"]
    ];
}
function chart(string $title,string $filter,array $items): void {
    $max = max([1,...array_map(fn($item)=>(int)$item['total'],$items)]);
    echo '<section class="panel chart"><h2>' . e($title) . '</h2>';
    foreach ($items as $item) {
        echo '<a class="bar" href="' . e(url('contacts',[$filter=>$item['filter']])) . '"><span>' . e($item['name']) . '</span><meter aria-label="' . e($item['name']) . '" max="' . $max . '" value="' . e($item['total']) . '"></meter><strong>' . e($item['total']) . '</strong></a>';
    }
    if (!$items) echo '<p class="muted">No data yet.</p>';
    echo '</section>';
}
function reports(): void {
    requirePermission('reports');
    global $me;
    headPage('Reports','reports');
    echo '<div class="actions">';
    foreach (['contacts'=>'All contacts','buyers'=>'Buyers','suppliers'=>'Suppliers','brokers'=>'Brokers','followups'=>'Follow-ups'] as $page=>$label) buttonLink($label,$page,[],true);
    buttonLink('Download contacts CSV','export');
    echo '</div><h2>Filter product reports</h2>';
    filterForm('contacts');
    echo '<div class="actions">';
    echo '</div><div class="charts">';
    foreach (breakdowns() as [$title,$filter,$sql]) chart($title,$filter,rows($sql));
    echo '</div>';
    if ($me['role'] === 'Admin') {
        echo '<h2>Employee activity and audit log</h2>';
        $employee = idValue($_GET['employee'] ?? null);
        echo '<form class="panel form"><input type="hidden" name="page" value="reports">';
        selectField('employee','Employee',options('SELECT id,name FROM employees ORDER BY name'),$employee,false,'All employees');
        echo '<div class="actions"><button>Filter activity</button>';
        buttonLink('Download activity CSV','export',['source'=>'audit','employee'=>$employee],true);
        echo '</div></form>';
        table(['When (IST)','Employee','Event','Record'],auditRecords($employee,250),fn($a)=>[
            e($a['created_at']),e($a['employee']),e($a['event']),e($a['entity'] . ' ' . ($a['entity_id'] ?? ''))
        ]);
        formStart('backup');
        echo '<h2>Private database backup</h2><p>Includes confidential CRM records, password hashes and original card images. Store the download securely.</p><button>Download SQL backup</button></form>';
    }
    endPage();
}
function auditRecords(int $employee,int $limit = 0): PDOStatement {
    return query('SELECT a.*,e.name AS employee FROM audit_log a LEFT JOIN employees e ON a.employee_id=e.id' .
        ($employee ? ' WHERE a.employee_id=?' : '') . ' ORDER BY a.id DESC' . ($limit ? ' LIMIT ' . $limit : ''),$employee ? [$employee] : []);
}
function csvDownload(string $name,array $headers,iterable $records,callable $map): never {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    $out = fopen('php://output','w');
    fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,$headers,',','"','');
    foreach ($records as $record) fputcsv($out,array_map('csvCell',$map($record)),',','"','');
    fclose($out);
    exit;
}
function exportReport(): never {
    requirePermission('export');
    $source = param($_GET,'source');
    if ($source === 'audit') {
        admin();
        audit('exported','activity');
        csvDownload('employee-activity',['When (IST)','Employee','Event','Entity','ID'],auditRecords(idValue($_GET['employee'] ?? null)),
            fn($a)=>[$a['created_at'],$a['employee'],$a['event'],$a['entity'],$a['entity_id']]);
    }
    if ($source === 'followups') {
        audit('exported','follow-ups');
        csvDownload('follow-ups',['Contact','Company','Due','Assignee','Priority','Status','Notes','Completed at'],followupRecords($_GET),
            fn($f)=>[contactName($f),$f['company'],$f['due_date'],$f['assignee'],$f['priority'],$f['status'],$f['notes'],$f['completed_at']]);
    }
    [$where,$params] = contactFilter($_GET,in_array($source,['buyers','suppliers','brokers'],true) ? $source : 'contacts');
    audit('exported','contacts');
    $fields = array_keys(CONTACT_FIELDS);
    $records = query("SELECT c.*,e.name AS employee,
         (SELECT GROUP_CONCAT(m.name ORDER BY m.name SEPARATOR ' | ') FROM contact_metals cm JOIN metals m ON m.id=cm.metal_id WHERE m.active=1 AND m.archived_at IS NULL AND cm.contact_id=c.id AND cm.direction='Buying') AS buying_metals,
         (SELECT GROUP_CONCAT(m.name ORDER BY m.name SEPARATOR ' | ') FROM contact_metals cm JOIN metals m ON m.id=cm.metal_id WHERE m.active=1 AND m.archived_at IS NULL AND cm.contact_id=c.id AND cm.direction='Selling') AS selling_metals,
         (SELECT GROUP_CONCAT(CONCAT(m.name,' / ',p.name) ORDER BY m.name,p.name SEPARATOR ' | ') FROM contact_categories ca JOIN product_categories p ON p.id=ca.category_id JOIN metals m ON m.id=p.metal_id WHERE m.active=1 AND m.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND ca.contact_id=c.id AND ca.direction='Buying') AS buying_categories,
         (SELECT GROUP_CONCAT(CONCAT(m.name,' / ',p.name) ORDER BY m.name,p.name SEPARATOR ' | ') FROM contact_categories ca JOIN product_categories p ON p.id=ca.category_id JOIN metals m ON m.id=p.metal_id WHERE m.active=1 AND m.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND ca.contact_id=c.id AND ca.direction='Selling') AS selling_categories,
         (SELECT GROUP_CONCAT(CONCAT(m.name,' / ',p.name,' / ',g.name) ORDER BY m.name,p.name,g.name SEPARATOR ' | ') FROM contact_products cp JOIN grades g ON g.id=cp.grade_id JOIN metals m ON m.id=g.metal_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id WHERE m.active=1 AND m.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND g.active=1 AND g.archived_at IS NULL AND cp.contact_id=c.id AND cp.direction='Buying') AS buying,
         (SELECT GROUP_CONCAT(CONCAT(m.name,' / ',p.name,' / ',g.name) ORDER BY m.name,p.name,g.name SEPARATOR ' | ') FROM contact_products cp JOIN grades g ON g.id=cp.grade_id JOIN metals m ON m.id=g.metal_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id WHERE m.active=1 AND m.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND g.active=1 AND g.archived_at IS NULL AND cp.contact_id=c.id AND cp.direction='Selling') AS selling,
         (SELECT GROUP_CONCAT(m.name ORDER BY m.name SEPARATOR ' | ') FROM contact_metals cm JOIN metals m ON m.id=cm.metal_id WHERE m.active=1 AND m.archived_at IS NULL AND cm.contact_id=c.id AND cm.direction='Brokerage') AS brokerage_metals,
         (SELECT GROUP_CONCAT(CONCAT(m.name,' / ',p.name) ORDER BY m.name,p.name SEPARATOR ' | ') FROM contact_categories ca JOIN product_categories p ON p.id=ca.category_id JOIN metals m ON m.id=p.metal_id WHERE m.active=1 AND m.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND ca.contact_id=c.id AND ca.direction='Brokerage') AS brokerage_categories,
         (SELECT GROUP_CONCAT(CONCAT(m.name,' / ',p.name,' / ',g.name) ORDER BY m.name,p.name,g.name SEPARATOR ' | ') FROM contact_products cp JOIN grades g ON g.id=cp.grade_id JOIN metals m ON m.id=g.metal_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id WHERE m.active=1 AND m.archived_at IS NULL AND p.active=1 AND p.archived_at IS NULL AND g.active=1 AND g.archived_at IS NULL AND cp.contact_id=c.id AND cp.direction='Brokerage') AS brokerage,
         (SELECT GROUP_CONCAT(CONCAT(bt.direction,' / ',bt.name) ORDER BY bt.direction,bt.name SEPARATOR ' | ') FROM contact_business_types bt WHERE bt.contact_id=c.id) AS business_types,
         (SELECT GROUP_CONCAT(n.name ORDER BY n.name SEPARATOR ' | ') FROM contact_conferences cc JOIN conferences n ON n.id=cc.conference_id WHERE cc.contact_id=c.id) AS conferences
         FROM contacts c JOIN employees e ON e.id=c.created_by WHERE $where ORDER BY c.id DESC",$params);
    csvDownload('contacts',['ID',...array_column(CONTACT_FIELDS,0),'Classification','Business types','Buying metals','Selling metals','Buying product categories','Selling product categories','Buying grades','Selling grades','Broker metals','Broker product categories','Broker grades','Conferences','Created by','Created at','Modified at'],
        $records,fn($c)=>[$c['id'],...array_map(fn($field)=>$c[$field],$fields),$c['classification'],$c['business_types'],$c['buying_metals'],$c['selling_metals'],$c['buying_categories'],$c['selling_categories'],$c['buying'],$c['selling'],$c['brokerage_metals'],$c['brokerage_categories'],$c['brokerage'],$c['conferences'],$c['employee'],$c['created_at'],$c['updated_at']]);
}
function backup(): never {
    global $db;
    admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') stop(405);
    audit('downloaded','backup');
    $tables = ['employees','metals','grades','conferences','contacts','contact_metals','contact_products','contact_conferences','cards','opportunities','followups','followup_history','audit_log','product_categories','grade_categories','contact_categories','contact_business_types','companies','meetings','meeting_participants','interactions','interaction_revisions','mail_accounts','mail_drafts','attachments','crm_options','ai_usage','reminder_events','contact_changes'];
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();
    $out = fopen('php://temp/maxmemory:1048576','w+');
    $header = "-- Global Metals CRM backup\nSET NAMES utf8mb4;\nSET time_zone='+05:30';\nSTART TRANSACTION;\n";
    if (!$out || fwrite($out,$header) !== strlen($header)) stop(500);
    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
    foreach ($tables as $table) {
        $cursor = query("SELECT * FROM $table");
        foreach ($cursor as $row) {
            $columns = implode(',',array_map(fn($key)=>"`$key`",array_keys($row)));
            // Numeric literals must remain decimal because MySQL interprets hex literals numerically in integer columns.
            $values = implode(',',array_map(static function ($key,$value) {
                if ($value === null) return 'NULL';
                if (in_array($key,['id','metal_id','grade_id','employee_id','uploaded_by','contact_id','conference_id','followup_id','entity_id','created_by','updated_by','active','assigned_to','session_version','must_change','monthly_mt','revision','category_id','company_id','meeting_id','owner_id','notification_minutes','interaction_id','draft_id','approved_by','input_tokens','output_tokens'],true)) return (string)$value;
                return $value === '' ? "''" : '0x' . bin2hex((string)$value);
            },array_keys($row),array_values($row)));
            $insert = "INSERT INTO `$table` ($columns) VALUES ($values);\n";
            if (fwrite($out,$insert) !== strlen($insert)) stop(500);
        }
        $cursor->closeCursor();
    }
    $db->commit();
    if (fwrite($out,"COMMIT;\n") !== 8 || !rewind($out)) stop(500);
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="global-metals-' . date('Ymd-His') . '.sql"');
    fpassthru($out);
    fclose($out);
    exit;
}
function employees(): void {
    global $me;
    admin();
    $id = idValue($_GET['id'] ?? null);
    $account = $id ? record('employees',$id) : [];
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $data = ['name'=>value('name',120,true),'email'=>emailValue('email',true),'role'=>choice('role',['Admin','Employee',DATA_ENTRY_ROLE]),
                'active'=>(int)choice('active',['1','0'])];
            $overrides = permissionOverrides($data['role']);
            $reset = !$id || ($_POST['new_password'] ?? '') !== '';
            if ($id === (int)$me['id'] && ($data['role'] !== 'Admin' || !$data['active'] || $reset)) throw new InputError('Use Settings to change your own password. Another administrator must change your role or deactivate your account.');
            if ($reset) {
                $data['password_hash'] = password_hash(passwordInput('new_password'),PASSWORD_DEFAULT);
                $data['must_change'] = 1;
            }
            $saved = atomic(function () use ($data,$id,$reset,$me,$overrides) {
                $administrators = rows("SELECT id FROM employees WHERE role='Admin' AND active=1 ORDER BY id FOR UPDATE");
                if (!in_array((int)$me['id'],array_map('intval',array_column($administrators,'id')),true)) stop(403);
                if ($id) {
                    $current = row('SELECT * FROM employees WHERE id=? FOR UPDATE',[$id]);
                    if ($current['role'] !== $data['role'] && $overrides === null) $data['permission_overrides'] = null;
                    if ($reset || $current['role'] !== $data['role'] || (int)$current['active'] !== $data['active']) $data['session_version'] = (int)$current['session_version'] + 1;
                }
                if ($overrides !== null) $data['permission_overrides'] = $data['role'] === 'Admin' ? null : $overrides;
                $saved = save('employees',$data,$id);
                audit(!$id ? 'created' : ($reset ? 'reset password' : 'updated'),'employee',$saved);
                return $saved;
            });
            $_SESSION['flash'] = $reset ? 'Account saved. Provide the temporary password through a secure channel.' : 'Account saved.';
            go('employees',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
        catch (PDOException $exception) { if ($exception->getCode() !== '23000') throw $exception; $error = 'That email address is already in use.'; }
    }
    headPage('Employees','employees');
    showError($error);
    buttonLink('Add employee','employees',['new'=>1]);
    if ($id || isset($_GET['new']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
        formStart('employees',$id ? ['id'=>$id] : ['new'=>1]);
        echo '<h2>' . ($id ? 'Edit employee' : 'New employee') . '</h2><div class="form-grid">';
        field('name','Name',$account['name'] ?? '','text',true,120);
        field('email','Work email',$account['email'] ?? '','email',true,190);
        selectField('role','Role',enums(['Employee',DATA_ENTRY_ROLE,'Admin']),$account['role'] ?? 'Employee');
        selectField('active','Account status',['1'=>'Active','0'=>'Inactive'],$account['active'] ?? 1);
        if ($id !== (int)$me['id']) field('new_password',$id ? 'Temporary password for reset' : 'Temporary password','','password',!$id);
        echo '</div><h3>Individual permissions</h3><p class="muted">Role defaults apply unless overridden. Data Entry Executives cannot receive reports or bulk export privileges. Administrator privileges are fixed.</p>';
        echo '<input type="hidden" name="permissions_present" value="1"><div class="form-grid">';
        $overrides = json_decode($account['permission_overrides'] ?? '{}',true);
        foreach (EMPLOYEE_PERMISSIONS as $key=>$label) {
            $selected = isset($overrides[$key]) ? ($overrides[$key] ? 'enable' : 'disable') : 'inherit';
            if (is_string($_POST['permissions'][$key] ?? null)) $selected = $_POST['permissions'][$key];
            selectField('permissions[' . $key . ']',$label,['inherit'=>'Use role default','enable'=>'Enable','disable'=>'Disable'],$selected);
        }
        echo '</div><button>Save employee</button></form>';
    }
    table(['Name','Email','Role','Status'],rows('SELECT id,name,email,role,active FROM employees ORDER BY name'),fn($employee)=>[
        linkTo($employee['name'],'employees',['id'=>$employee['id']]),e($employee['email']),e($employee['role']),$employee['active'] ? 'Active' : 'Inactive'
    ]);
    endPage();
}
function master(): void {
    admin();
    $kind = match (true) {
        isset($_GET['grade']) || isset($_GET['new_grade']) => 'grades',
        isset($_GET['category']) || isset($_GET['new_category']) => 'product_categories',
        default => 'metals'
    };
    $routeKey = ['grades'=>'grade','product_categories'=>'category','metals'=>'metal'][$kind];
    $id = idValue($_GET[$routeKey] ?? null);
    $item = $id ? record($kind,$id) : [];
    $categoryId = $kind === 'grades' && $id ? (int)scalar('SELECT category_id FROM grade_categories WHERE grade_id=?',[$id]) : 0;
    $error = null;
    $historical = param($_GET,'view') === 'history';
    $view = $historical ? ['view'=>'history'] : [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $action = param($_POST,'catalogue_action') ?: 'save';
            if (!in_array($action,['save','archive','restore','delete'],true) || (!$id && $action !== 'save')) throw new InputError('Choose a valid catalogue action.');
            $data = $action === 'save' ? ['name'=>value('name',120,true),'active'=>(int)choice('active',['0','1'])] : [];
            $saved = atomic(function () use ($kind,$id,$data,$item,$categoryId,$action) {
                if ($id) row("SELECT id FROM $kind WHERE id=? FOR UPDATE",[$id]);
                if ($action === 'delete') {
                    if (param($_POST,'confirm_delete') !== '1') throw new InputError('Confirm the permanent deletion.');
                    if ($kind === 'grades') query('DELETE FROM grade_categories WHERE grade_id=?',[$id]);
                    query("DELETE FROM $kind WHERE id=?",[$id]);
                    audit('deleted',$kind,$id);
                    return 0;
                }
                if (in_array($action,['archive','restore'],true)) {
                    save($kind,['archived_at'=>$action === 'archive' ? date('Y-m-d H:i:s') : null],$id);
                    audit($action === 'archive' ? 'archived' : 'restored',$kind,$id);
                    return $id;
                }
                $category = null;
                if ($kind === 'product_categories') {
                    $data['metal_id'] = $id ? (int)$item['metal_id'] : idValue($_POST['metal_id'] ?? null);
                    record('metals',$data['metal_id']);
                    if (!$id && !isset(metalOptions()[$data['metal_id']])) throw new InputError('Choose an available metal.');
                }
                if ($kind === 'grades') {
                    $category = idValue($_POST['category_id'] ?? null) ?: $categoryId;
                    if (!$category) {
                        $metal = idValue($_POST['metal_id'] ?? null);
                        record('metals',$metal);
                        if (!isset(metalOptions()[$metal])) throw new InputError('Choose an available metal.');
                        query("INSERT INTO product_categories(metal_id,name) VALUES (?,'General Products') ON DUPLICATE KEY UPDATE name=name",[$metal]);
                        $category = (int)scalar("SELECT id FROM product_categories WHERE metal_id=? AND name='General Products'",[$metal]);
                    }
                    $parent = record('product_categories',$category);
                    if ($category !== $categoryId && !isset(categoryOptions(true)[$category])) throw new InputError('Choose an available product category.');
                    if ($id && (int)$item['metal_id'] !== (int)$parent['metal_id']) throw new InputError('Move a grade only between categories of its current metal.');
                    $data['metal_id'] = $parent['metal_id'];
                }
                $saved = save($kind,$data,$id);
                if ($category && $id && $category !== $categoryId) {
                    foreach (['contact_products','opportunities','meetings','interactions'] as $table) {
                        if (scalar("SELECT 1 FROM $table WHERE grade_id=? LIMIT 1",[$id])) throw new InputError('A grade with historical links must stay in its existing category.');
                    }
                }
                if ($category) query('INSERT INTO grade_categories(grade_id,category_id) VALUES (?,?) ON DUPLICATE KEY UPDATE category_id=?',[$saved,$category,$category]);
                audit($id ? 'updated' : 'created',$kind,$saved);
                return $saved;
            });
            $_SESSION['flash'] = 'Catalogue updated.';
            go('master',($saved ? [$routeKey=>$saved] : []) + $view);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
        catch (PDOException $exception) { if ($exception->getCode() !== '23000') throw $exception; $error = $exception->errorInfo[1] == 1451 ? 'This item has children or historical references. Archive it instead.' : 'A catalogue item with that name already exists under this metal.'; }
    }
    headPage('Product master','master');
    showError($error);
    echo '<div class="actions">';
    buttonLink('Add metal','master',['new_metal'=>1]);
    buttonLink('Add product category','master',['new_category'=>1],true);
    buttonLink('Add grade','master',['new_grade'=>1],true);
    buttonLink($historical ? 'Active catalogue' : 'Manage inactive and archived','master',$historical ? [] : ['view'=>'history'],true);
    echo '</div>';
    if ($id || isset($_GET['new_' . $routeKey])) {
        formStart('master',($id ? [$routeKey=>$id] : ['new_' . $routeKey=>1]) + $view);
        echo '<div class="form-grid">';
        field('name',ucfirst($routeKey) . ' name',$item['name'] ?? '','text',true,120);
        if ($kind === 'product_categories' && !$id) selectField('metal_id','Metal',metalOptions(),'',false,'Choose metal');
        if ($kind === 'grades') {
            $parents = $id ? options('SELECT id,name FROM product_categories WHERE metal_id=? AND ((active=1 AND archived_at IS NULL) OR id=?) ORDER BY name',[$item['metal_id'],$categoryId]) : categoryOptions(true);
            selectField('category_id','Product category',$parents,$categoryId,false,'Choose product category');
        }
        selectField('active','Status',['1'=>'Active','0'=>'Inactive'],$item['active'] ?? 1);
        echo '</div><button>Save catalogue item</button></form>';
        if ($id) {
            echo '<p>Current status · ' . e(productStatus($item)) . '</p>';
            formStart('master',[$routeKey=>$id]+$view);
            $archived = $item['archived_at'] !== null;
            echo '<button name="catalogue_action" value="' . ($archived ? 'restore' : 'archive') . '">' . ($archived ? 'Restore' : 'Archive') . '</button></form>';
            formStart('master',[$routeKey=>$id]+$view);
            echo '<label class="check"><input type="checkbox" name="confirm_delete" value="1" required> Permanently delete this unused item</label><button name="catalogue_action" value="delete">Delete</button></form>';
        }
    }
    echo '<h2>Metals</h2>';
    $metalWhere = $historical ? '1=1' : activeProduct('m');
    $categoryWhere = $historical ? '1=1' : activeProduct('m') . ' AND ' . activeProduct('p');
    $gradeWhere = $historical ? '1=1' : $categoryWhere . ' AND ' . activeProduct('g');
    table(['Metal name','Status'],rows("SELECT m.* FROM metals m WHERE $metalWhere ORDER BY name"),fn($m)=>[linkTo($m['name'],'master',['metal'=>$m['id']]+$view),productStatus($m)]);
    echo '<h2>Product categories</h2>';
    table(['Metal','Category','Status'],rows("SELECT p.*,m.name AS metal,(" . activeProduct('m') . ") AS parent_active FROM product_categories p JOIN metals m ON m.id=p.metal_id WHERE $categoryWhere ORDER BY m.name,p.name"),fn($p)=>[
        e($p['metal']),linkTo($p['name'],'master',['category'=>$p['id']]+$view),$p['parent_active'] ? productStatus($p) : productStatus($p) . ' · parent unavailable'
    ]);
    echo '<h2>Grades</h2>';
    table(['Metal','Category','Grade','Status'],rows("SELECT g.*,m.name AS metal,p.name AS category,(" . activeProduct('p') . ' AND ' . activeProduct('m') . ") AS parent_active
        FROM grades g JOIN metals m ON m.id=g.metal_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id WHERE $gradeWhere ORDER BY m.name,p.name,g.name"),fn($g)=>[
        e($g['metal']),e($g['category']),linkTo($g['name'],'master',['grade'=>$g['id']]+$view),$g['parent_active'] ? productStatus($g) : productStatus($g) . ' · parent unavailable'
    ]);
    endPage();
}
