<?php
const INTERACTION_KINDS = ['Note','Phone call','WhatsApp','Physical meeting','Video call','Completed meeting'];

function interactionRead(array $interaction): void {
    if ($interaction['meeting_id']) meetingRead(record('meetings',(int)$interaction['meeting_id']));
}
function relationshipScope(): array {
    global $me;
    if ($me['role'] === 'Admin') return ['1=1',[]];
    return ["(m.id IS NULL OR m.visibility='Team' OR m.owner_id=? OR EXISTS(SELECT 1 FROM meeting_participants mp WHERE mp.meeting_id=m.id AND mp.employee_id=?))",[$me['id'],$me['id']]];
}
function relationshipEntries(?int $contact,?int $company,int $limit = 30,int $offset = 0): array {
    [$scope,$values] = relationshipScope();
    if ($contact) { $scope .= ' AND i.contact_id=?'; $values[] = $contact; }
    if ($company) {
        $scope .= ' AND (i.company_id=? OR (i.company_id IS NULL AND c.company=(SELECT name FROM companies WHERE id=?)))';
        array_push($values,$company,$company);
    }
    return rows("SELECT i.*,e.name AS author,c.first_name,c.last_name,COALESCE(co.name,c.company,'') AS company
        FROM interactions i JOIN employees e ON e.id=i.employee_id LEFT JOIN contacts c ON c.id=i.contact_id
        LEFT JOIN companies co ON co.id=i.company_id LEFT JOIN meetings m ON m.id=i.meeting_id
        WHERE $scope ORDER BY i.occurred_at DESC,i.id DESC LIMIT $limit OFFSET $offset",$values);
}
function relationshipTimeline(?int $contact,?int $company,int $page): array {
    global $me;
    [$visibility,$visibilityParams] = relationshipScope();
    [$product,$productParams] = productFilter('i');
    [$meetingProduct,$meetingProductParams] = productFilter('m');
    $owner = $me['role'] === 'Admin' ? '1=1' : 'd.employee_id=' . (int)$me['id'];
    $contactScope = " AND (? IS NULL OR c.id=?) AND (? IS NULL OR c.company=(SELECT name FROM companies WHERE id=?))";
    $contactParams = [$contact,$contact,$company,$company];
    $queries = [
        ["SELECT i.id,'interaction' AS route,i.occurred_at AS occurred_at,i.kind AS kind,i.subject AS subject,
            i.notes AS details,e.name AS author,COALESCE(co.name,c.company,'') AS company,c.first_name,c.last_name
            FROM interactions i JOIN employees e ON e.id=i.employee_id LEFT JOIN contacts c ON c.id=i.contact_id
            LEFT JOIN companies co ON co.id=i.company_id LEFT JOIN meetings m ON m.id=i.meeting_id
            WHERE $visibility AND (? IS NULL OR i.contact_id=?) AND (? IS NULL OR i.company_id=? OR
                (i.company_id IS NULL AND c.company=(SELECT name FROM companies WHERE id=?))) $product",
            [...$visibilityParams,$contact,$contact,$company,$company,$company,...$productParams]],
        ["SELECT m.id,'meeting',m.starts_at,'Meeting',m.title,m.status,e.name,c.company,c.first_name,c.last_name
            FROM meetings m JOIN contacts c ON c.id=m.contact_id JOIN employees e ON e.id=m.owner_id
            WHERE $visibility $contactScope $meetingProduct",[...$visibilityParams,...$contactParams,...$meetingProductParams]]
    ];
    if (!$product) {
        $queries[] = ["SELECT f.id,'followup',COALESCE(f.completed_at,CAST(f.due_date AS DATETIME)),'Follow-up',f.status,f.notes,e.name,c.company,c.first_name,c.last_name
            FROM followups f JOIN contacts c ON c.id=f.contact_id JOIN employees e ON e.id=f.assigned_to WHERE 1=1 $contactScope",$contactParams];
        $queries[] = ["SELECT d.id,'mail-compose',d.sent_at,'Sent email',d.subject,'',e.name,COALESCE(c.company,''),c.first_name,c.last_name
            FROM mail_drafts d JOIN employees e ON e.id=d.employee_id LEFT JOIN contacts c ON c.id=d.contact_id
            LEFT JOIN interactions i ON i.id=d.interaction_id LEFT JOIN meetings m ON m.id=i.meeting_id
            WHERE $owner AND $visibility AND d.state='Sent' AND d.purpose<>'Test' $contactScope",[...$visibilityParams,...$contactParams]];
    }
    $sql = implode(' UNION ALL ',array_column($queries,0));
    $params = array_merge(...array_column($queries,1));
    $offset = ($page-1)*30;
    return rows("$sql ORDER BY occurred_at DESC,id DESC,route LIMIT 31 OFFSET $offset",$params);
}
function relationships(): void {
    $contact = idValue($_GET['contact'] ?? null) ?: null;
    $company = idValue($_GET['company'] ?? null) ?: null;
    $page = min(100000,max(1,idValue($_GET['p'] ?? null)));
    $entries = relationshipTimeline($contact,$company,$page);
    headPage('Relationship timeline','relationships');
    buttonLink('Record interaction','interaction',array_filter(['contact'=>$contact,'company'=>$company]));
    echo '<form class="panel form"><input type="hidden" name="page" value="relationships"><div class="form-grid">';
    selectField('contact','Contact',contactOptions(),$contact,false,'All contacts');
    selectField('company','Company',options('SELECT id,name FROM companies ORDER BY name'),$company,false,'All companies');
    productFilterForm();
    echo '</div><button>Filter timeline</button></form>';
    if ($contact || $company) {
        formStart('ai-action');
        echo '<input type="hidden" name="purpose" value="briefing"><input type="hidden" name="contact" value="' . e($contact) . '"><input type="hidden" name="company" value="' . e($company) . '">';
        echo '<button>Prepare pre-meeting briefing</button></form>';
    }
    table(['Date and time (IST)','Interaction','Contact / company','Recorded by','Notes'],array_slice($entries,0,30),fn($item)=>[
        e($item['occurred_at']),linkTo($item['subject'],$item['route'],['id'=>$item['id']]) . '<br>' . e($item['kind']),
        e(trim(($item['first_name'] ?? '') . ' ' . ($item['last_name'] ?? '')) . ' · ' . $item['company']),e($item['author']),e(mb_strimwidth($item['details'],0,210,'…'))
    ]);
    $filter = array_filter(['contact'=>$contact,'company'=>$company]) + array_intersect_key($_GET,array_flip(['metal','category','grade']));
    if ($page>1) buttonLink('Previous','relationships',['p'=>$page-1]+$filter,true);
    if (count($entries)>30) buttonLink('Next','relationships',['p'=>$page+1]+$filter,true);
    endPage();
}
function interactionPage(): void {
    global $me;
    $id = idValue($_GET['id'] ?? null);
    $current = $id ? record('interactions',$id) : [];
    if ($current) interactionRead($current);
    $allowed = !$id || $me['role'] === 'Admin' || (int)$current['employee_id'] === (int)$me['id'];
    $meetingId = (int)($current['meeting_id'] ?? idValue($_GET['meeting'] ?? null));
    $meeting = $meetingId ? record('meetings',$meetingId) : [];
    if ($meeting) meetingRead($meeting);
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$allowed) stop(403);
        try {
            $contactId = $meeting ? (int)$meeting['contact_id'] : nullableId('contact_id');
            $contact = $contactId ? record('contacts',$contactId) : [];
            $companyId = nullableId('company_id');
            if ($companyId) record('companies',$companyId);
            $companyName = value('company_name',190);
            if (!$contactId && !$companyId && $companyName === '') throw new InputError('Choose a contact or company.');
            $followDate = day('followup_date',false);
            if ($followDate && !$contactId) throw new InputError('Select a contact to schedule a follow-up.');
            if ($followDate && !empty($current['followup_id'])) throw new InputError('Edit the existing follow-up from its link.');
            $discussion = value('notes',12000,true);
            $nextAction = value('followup_notes',12000);
            if (!$followDate && $nextAction !== '') {
                $discussion .= "\n\nNext action: " . $nextAction;
                if (mb_strlen($discussion)>12000) throw new InputError('Shorten the discussion and next action.');
            }
            $data = ['contact_id'=>$contactId,'company_id'=>$companyId,'meeting_id'=>$meetingId ?: null,
                'employee_id'=>(int)($current['employee_id'] ?? $me['id']),'occurred_at'=>dateTimeValue('occurred_at'),
                'kind'=>choice('kind',INTERACTION_KINDS),'subject'=>value('subject',180,true),'notes'=>$discussion] + productContext($current);
            $saved = atomic(function () use ($id,$me,$data,$contact,$companyName,$followDate,$nextAction) {
                if ($id) {
                    $prior = row('SELECT * FROM interactions WHERE id=? FOR UPDATE',[$id]);
                    if ((int)$prior['revision'] !== idValue($_POST['revision'] ?? null)) throw new InputError('This interaction changed. Reload the page.');
                    $data['revision'] = (int)$prior['revision']+1;
                }
                if ($companyName !== '') $data['company_id'] = lookupCompany($companyName);
                elseif (!$data['company_id']) $data['company_id'] = lookupCompany($contact['company'] ?? '');
                if ($followDate) {
                    $task = ['contact_id'=>$data['contact_id'],'assigned_to'=>$me['id'],'due_date'=>$followDate,'priority'=>'Normal',
                        'status'=>'New','notes'=>$nextAction];
                    $data['followup_id'] = save('followups',$task);
                    followupAudit($data['followup_id'],$task,'created from interaction');
                }
                $saved = save('interactions',$data,$id);
                attachFile($saved,null);
                $snapshot = record('interactions',$saved);
                $snapshot['attachments'] = rows('SELECT id,filename FROM attachments WHERE interaction_id=? ORDER BY id',[$saved]);
                save('interaction_revisions',['interaction_id'=>$saved,'revision'=>$snapshot['revision'],'employee_id'=>$me['id'],
                    'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR)]);
                audit($id ? 'edited' : 'recorded','interaction',$saved);
                return $saved;
            });
            $_SESSION['flash'] = 'Interaction recorded.';
            go('interaction',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($id ? $current['subject'] : 'Record interaction','relationships');
    showError($error);
    if ($id) {
        $author = record('employees',(int)$current['employee_id']);
        echo '<p>' . e($current['kind'] . ' · ' . $current['occurred_at'] . ' IST · ' . $author['name']) . '</p><p>' . nl2br(e($current['notes'])) . '</p>';
        attachmentsList('interaction_id',$id);
        if ($current['followup_id']) buttonLink('Open follow-up','followup',['id'=>$current['followup_id']],true);
        if ($current['contact_id']) buttonLink('Draft email','mail-compose',['interaction'=>$id],true);
        formStart('ai-action');
        echo '<input type="hidden" name="purpose" value="summary"><input type="hidden" name="interaction" value="' . e($id) . '"><button>Summarize discussion</button></form>';
    }
    if ($allowed) {
        formStart('interaction',array_filter(['id'=>$id,'meeting'=>$meetingId]),true);
        if ($id) echo '<input type="hidden" name="revision" value="' . e($current['revision']) . '">';
        echo '<div class="form-grid">';
        if ($meeting) echo '<p>' . linkTo($meeting['title'],'meeting',['id'=>$meetingId]) . '</p>';
        else selectField('contact_id','Contact',contactOptions(),$current['contact_id'] ?? idValue($_GET['contact'] ?? null),false,'Optional if company provided');
        selectField('company_id','Company',options('SELECT id,name FROM companies ORDER BY name'),$current['company_id'] ?? idValue($_GET['company'] ?? null),false,'Use contact company or enter name');
        field('company_name','New company name','','text',false,190);
        selectField('kind','Interaction',enums(INTERACTION_KINDS),$current['kind'] ?? ($meeting ? 'Completed meeting' : 'Note'));
        field('occurred_at','Occurred (IST)',localInput($current['occurred_at'] ?? $meeting['starts_at'] ?? date('Y-m-d H:i')),'datetime-local',true);
        field('subject','Subject',$current['subject'] ?? $meeting['title'] ?? '','text',true,180);
        field('notes','Discussion notes',$current['notes'] ?? '','textarea',true,12000);
        echo '<label>Attachment (up to 4 MiB)<input name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.txt"></label>';
        if (empty($current['followup_id'])) {
            field('followup_date','Next follow-up date','','date');
            field('followup_notes','Follow-up action','','textarea',false,12000);
        }
        productContextForm($current);
        echo '</div><button>Record interaction</button></form>';
    }
    if ($id) {
        echo '<h2>Revision history</h2>';
        table(['Revision','Edited by','When (IST)','Previous version'],rows('SELECT r.*,e.name FROM interaction_revisions r JOIN employees e ON e.id=r.employee_id WHERE interaction_id=? ORDER BY revision DESC',[$id]),function ($entry) {
            $snapshot = json_decode($entry['snapshot'],true);
            return [e($entry['revision']),e($entry['name']),e($entry['changed_at']),'<strong>' . e($snapshot['subject']) . '</strong><br>' . nl2br(e($snapshot['notes']))];
        });
    }
    endPage();
}
