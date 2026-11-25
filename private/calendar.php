<?php
function meetingRead(array $meeting): void {
    global $me;
    if ($meeting['visibility'] === 'Private' && $me['role'] !== 'Admin' && (int)$meeting['owner_id'] !== (int)$me['id'] &&
        !scalar('SELECT 1 FROM meeting_participants WHERE meeting_id=? AND employee_id=?',[$meeting['id'],$me['id']])) stop(403);
}
function meetingEditor(array $meeting): bool {
    global $me;
    return !$meeting || $me['role'] === 'Admin' || (int)$meeting['owner_id'] === (int)$me['id'];
}
function meetingList(): void {
    global $me;
    $mode = param($_GET,'view') ?: 'week';
    $date = param($_GET,'date');
    if (!validDay($date)) $date = date('Y-m-d');
    $start = new DateTimeImmutable($date);
    if ($mode === 'week') $start = $start->modify('monday this week');
    $end = $start->modify($mode === 'day' ? '+1 day' : '+7 days');
    $conference = idValue($_GET['conference'] ?? null);
    $visibility = param($_GET,'calendar') === 'mine' ? 'mine' : 'team';
    $scope = '(m.owner_id=? OR EXISTS(SELECT 1 FROM meeting_participants mp WHERE mp.meeting_id=m.id AND mp.employee_id=?))';
    $where = [];
    $params = [];
    if ($visibility === 'mine' || $me['role'] !== 'Admin') {
        $where[] = $visibility === 'mine' ? $scope : "(m.visibility='Team' OR $scope)";
        array_push($params,$me['id'],$me['id']);
    }
    if ($mode !== 'conference') {
        $where[] = 'm.starts_at<? AND m.ends_at>?';
        array_push($params,$end->format('Y-m-d'),$start->format('Y-m-d'));
    }
    if ($mode === 'conference' && !$conference) $where[] = 'm.conference_id IS NOT NULL';
    if ($conference) { $where[] = 'm.conference_id=?'; $params[] = $conference; }
    [$product,$productParams] = productFilter('m');
    $data = rows('SELECT m.*,c.first_name,c.last_name,c.company FROM meetings m JOIN contacts c ON c.id=m.contact_id WHERE ' .
        implode(' AND ',$where ?: ['1=1']) . $product . ' ORDER BY m.starts_at,m.id LIMIT 500',[...$params,...$productParams]);
    $next = row("SELECT m.id,m.title,m.starts_at FROM meetings m WHERE m.status='Scheduled' AND m.starts_at>=NOW() AND $scope ORDER BY m.starts_at LIMIT 1",[$me['id'],$me['id']]);
    headPage('Meeting calendar','meetings');
    if ($next) echo '<p class="notice">Next meeting ' . linkTo($next['title'],'meeting',['id'=>$next['id']]) . ' · <time data-countdown="' .
        e((new DateTimeImmutable($next['starts_at']))->format(DATE_ATOM)) . '">' . e($next['starts_at']) . ' IST</time></p>';
    buttonLink('Schedule meeting','meeting');
    buttonLink('Reminders','reminders',[],true);
    echo '<form class="panel form"><input type="hidden" name="page" value="meetings"><div class="form-grid">';
    selectField('view','View',['day'=>'Daily','week'=>'Weekly','conference'=>'Conference schedule'],$mode);
    selectField('calendar','Calendar',['team'=>'Team','mine'=>'My meetings'],$visibility);
    field('date','Date',$date,'date');
    selectField('conference','Conference',options('SELECT id,name FROM conferences ORDER BY start_date DESC'),$conference,false,'All conferences');
    productFilterForm();
    echo '</div><button>Apply</button></form>';
    table(['Meeting','Contact','Start (IST)','End (IST)','Location','Status'],$data,fn($m)=>[
        linkTo($m['title'],'meeting',['id'=>$m['id']]),linkTo(contactName($m),'contact',['id'=>$m['contact_id']]),e($m['starts_at']),e($m['ends_at']),e($m['location']),e($m['status'])
    ]);
    endPage();
}
function meetingPage(): void {
    global $me;
    $id = idValue($_GET['id'] ?? null);
    $meeting = $id ? record('meetings',$id) : [];
    if ($meeting) meetingRead($meeting);
    $canEdit = meetingEditor($meeting);
    $members = $id ? array_column(rows('SELECT employee_id FROM meeting_participants WHERE meeting_id=?',[$id]),'employee_id') : [];
    $employees = options('SELECT id,name FROM employees WHERE active=1 ORDER BY name');
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canEdit) stop(403);
        try {
            $contact = nullableId('contact_id');
            $freshName = value('new_contact',120);
            $freshCompany = value('new_company',190);
            if ($contact && ($freshName !== '' || $freshCompany !== '')) throw new InputError('Select an existing contact or enter a new one.');
            if (!$contact && $freshName === '' && $freshCompany === '') throw new InputError('Choose a contact or enter a new contact name or company.');
            if ($contact) record('contacts',$contact);
            $conference = nullableId('conference_id');
            if ($conference) record('conferences',$conference);
            $start = dateTimeValue('starts_at');
            $end = dateTimeValue('ends_at');
            if ($end <= $start) throw new InputError('The meeting end must follow the start.');
            $reminder = value('notification_minutes',5);
            if ($reminder !== '' && (!preg_match('/^[0-9]+$/D',$reminder) || (int)$reminder>10080)) throw new InputError('Enter a reminder from 0 to 10080 minutes.');
            $data = [
                'contact_id'=>$contact,'conference_id'=>$conference,'owner_id'=>(int)($meeting['owner_id'] ?? $me['id']),
                'title'=>value('title',180,true),'starts_at'=>$start,'ends_at'=>$end,'location'=>value('location'),
                'agenda'=>value('agenda',12000),'external_participants'=>value('external_participants',500),
                'status'=>choice('status',['Scheduled','Completed','Cancelled']),'visibility'=>choice('visibility',['Team','Private']),
                'notification_minutes'=>$reminder === '' ? null : (int)$reminder
            ] + productContext($meeting);
            $chosen = array_values(array_unique([$data['owner_id'],...selectedIds('participants')]));
            sort($chosen,SORT_NUMERIC);
            $saved = atomic(function () use ($id,$data,$chosen,$freshName,$freshCompany,$me) {
                if ($id) {
                    $current = row('SELECT revision FROM meetings WHERE id=? FOR UPDATE',[$id]);
                    if ((int)$current['revision'] !== idValue($_POST['revision'] ?? null)) throw new InputError('This meeting changed. Reload the page.');
                    $data['revision'] = (int)$current['revision'] + 1;
                }
                foreach ($chosen as $employee) {
                    $active = scalar('SELECT active FROM employees WHERE id=? FOR UPDATE',[$employee]);
                    if (!$active && $employee !== $data['owner_id']) throw new InputError('Choose active participants.');
                }
                if ($data['contact_id']) scalar('SELECT id FROM contacts WHERE id=? FOR UPDATE',[$data['contact_id']]);
                if ($data['status'] === 'Scheduled') {
                    $tokens = implode(',',array_fill(0,count($chosen),'?'));
                    $conflict = scalar("SELECT m.id FROM meetings m LEFT JOIN meeting_participants p ON p.meeting_id=m.id WHERE (p.employee_id IN ($tokens) OR m.contact_id=?)
                        AND m.id<>? AND m.status='Scheduled' AND m.starts_at<? AND m.ends_at>? LIMIT 1",
                        [...$chosen,$data['contact_id'],$id,$data['ends_at'],$data['starts_at']]);
                    if ($conflict) throw new InputError('A participant or the contact already has a scheduled meeting during this time.');
                }
                if (!$data['contact_id']) {
                    $fields = array_fill_keys(array_keys(CONTACT_FIELDS),'');
                    $fields['first_name'] = $freshName;
                    $fields['company'] = $freshCompany;
                    requirePermission('contact_create',true);
                    $data['contact_id'] = save('contacts',$fields + ['classification'=>'Buyer','created_by'=>$me['id'],'updated_by'=>$me['id']]);
                    lookupCompany($freshCompany);
                    audit('created from meeting','contact',$data['contact_id']);
                    recordContactChange($data['contact_id'],'Created',null);
                }
                $saved = save('meetings',$data,$id);
                query('DELETE FROM meeting_participants WHERE meeting_id=?',[$saved]);
                foreach ($chosen as $employee) save('meeting_participants',['meeting_id'=>$saved,'employee_id'=>$employee]);
                audit($id ? 'edited' : 'created','meeting',$saved);
                return $saved;
            });
            $_SESSION['flash'] = 'Meeting saved.';
            go('meeting',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($id ? $meeting['title'] : 'Schedule meeting','meetings');
    showError($error);
    if ($id) {
        buttonLink('Export Apple / Outlook calendar file','meeting-ics',['id'=>$id],true);
        buttonLink('Record meeting discussion','interaction',['meeting'=>$id],true);
        echo '<p>' . e($meeting['starts_at']) . ' to ' . e($meeting['ends_at']) . ' IST · ' . e($meeting['location']) . ' · ' . e($meeting['status']) . '</p><p>' . nl2br(e($meeting['agenda'])) . '</p>';
        echo '<p>' . e($meeting['external_participants']) . '</p>';
        if ($members) echo '<p>' . e(implode(', ',array_column(rows('SELECT e.name FROM employees e JOIN meeting_participants p ON p.employee_id=e.id WHERE p.meeting_id=? ORDER BY e.name',[$id]),'name'))) . '</p>';
    }
    if ($canEdit) {
        formStart('meeting',$id ? ['id'=>$id] : []);
        if ($id) echo '<input type="hidden" name="revision" value="' . e($meeting['revision']) . '">';
        echo '<div class="form-grid">';
        field('title','Meeting title',$meeting['title'] ?? '', 'text',true,180);
        selectField('contact_id','Existing contact',contactOptions(),$meeting['contact_id'] ?? idValue($_GET['contact'] ?? null),false,'Choose contact');
        field('new_contact','New contact name','','text',false,120);
        field('new_company','New contact company','','text',false,190);
        selectField('conference_id','Conference',options('SELECT id,name FROM conferences ORDER BY start_date DESC'),$meeting['conference_id'] ?? '',false,'Optional');
        field('starts_at','Starts (IST)',localInput($meeting['starts_at'] ?? date('Y-m-d H:i')),'datetime-local',true);
        field('ends_at','Ends (IST)',localInput($meeting['ends_at'] ?? date('Y-m-d H:i',time()+3600)),'datetime-local',true);
        field('location','Meeting location or link',$meeting['location'] ?? '');
        selectField('participants','Employee participants',$employees,$members,true);
        field('external_participants','External participants',$meeting['external_participants'] ?? '','textarea',false,500);
        field('agenda','Agenda',$meeting['agenda'] ?? '','textarea',false,12000);
        selectField('status','Status',enums(['Scheduled','Completed','Cancelled']),$meeting['status'] ?? 'Scheduled');
        selectField('visibility','Visibility',enums(['Team','Private']),$meeting['visibility'] ?? 'Team');
        field('notification_minutes','Reminder minutes before start (blank disables)',$meeting['notification_minutes'] ?? '','number',false,5);
        productContextForm($meeting);
        echo '</div><button>Save meeting</button></form>';
    }
    endPage();
}
function icsText(string $text): string {
    return str_replace(["\\","\r\n","\r","\n",",",";"],["\\\\","\\n","\\n","\\n","\\,","\\;"],$text);
}
function icsLine(string $line): string {
    $chunks = [];
    while (strlen($line)>75) {
        $piece = mb_strcut($line,0,75,'UTF-8');
        $chunks[] = $piece;
        $line = ' ' . substr($line,strlen($piece));
    }
    return implode("\r\n",[...$chunks,$line]);
}
function meetingIcs(): never {
    $meeting = record('meetings',idValue($_GET['id'] ?? null));
    meetingRead($meeting);
    $utc = new DateTimeZone('UTC');
    $time = fn($value) => (new DateTimeImmutable($value))->setTimezone($utc)->format('Ymd\\THis\\Z');
    $status = $meeting['status'] === 'Cancelled' ? 'CANCELLED' : 'CONFIRMED';
    $lines = ['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Global Metals//CRM//EN','CALSCALE:GREGORIAN','BEGIN:VEVENT',
        'UID:global-metals-meeting-' . $meeting['id'] . '@crm.globemet.com','DTSTAMP:' . gmdate('Ymd\\THis\\Z'),
        'DTSTART:' . $time($meeting['starts_at']),'DTEND:' . $time($meeting['ends_at']),'STATUS:' . $status,'SEQUENCE:' . ($meeting['revision']-1),
        'SUMMARY:' . icsText($meeting['title']),'LOCATION:' . icsText($meeting['location']),'DESCRIPTION:' . icsText($meeting['agenda'])];
    if ($meeting['notification_minutes'] !== null && $status === 'CONFIRMED') array_push($lines,'BEGIN:VALARM','ACTION:DISPLAY','DESCRIPTION:Meeting reminder','TRIGGER:-PT' . $meeting['notification_minutes'] . 'M','END:VALARM');
    array_push($lines,'END:VEVENT','END:VCALENDAR');
    header('Content-Type: text/calendar; charset=UTF-8');
    header('Content-Disposition: attachment; filename="meeting-' . $meeting['id'] . '.ics"');
    echo implode("\r\n",array_map('icsLine',$lines)) . "\r\n";
    exit;
}
