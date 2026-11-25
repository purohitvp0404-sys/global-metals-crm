<?php
const CONTACT_FIELDS = [
    'first_name'=>['First name',120,'text'], 'last_name'=>['Last name',120,'text'],
    'designation'=>['Designation',120,'text'], 'company'=>['Company name',190,'text'],
    'email'=>['Email',190,'email'], 'secondary_email'=>['Secondary email',190,'email'],
    'mobile'=>['Mobile with country code',40,'tel'], 'telephone'=>['Telephone',40,'tel'],
    'whatsapp'=>['WhatsApp number',40,'tel'], 'website'=>['Website',255,'text'],
    'address'=>['Address',500,'textarea'], 'city'=>['City',120,'text'],
    'state'=>['State',120,'text'], 'country'=>['Country',120,'text'], 'postal_code'=>['Postal code',30,'text']
];
const CRM_CLASSIFICATIONS = ['Buying'=>'Buyer','Selling'=>'Supplier','Brokerage'=>'Broker','Machinery'=>'Machinery Manufacturer','Other'=>'Other'];
const CRM_BUSINESS_TYPES = ['Buying'=>['Manufacturer','Trader','Processor'],'Selling'=>['Yard Owner','Trader']];

function classificationRoles(string $value): array {
    if ($value === 'Both') return ['Buying','Selling'];
    $labels = preg_split('/,\s*| and /',$value);
    return array_keys(array_intersect(CRM_CLASSIFICATIONS,$labels));
}
function classificationInput(): string {
    if (!isset($_POST['roles_present'])) {
        $value = value('classification',100,true);
        $roles = classificationRoles($value);
        if (!$roles) throw new InputError('Choose at least one business classification.');
    } else {
        $roles = $_POST['business_roles'] ?? [];
        if (!is_array($roles) || !$roles || count($roles)>5 || array_filter($roles,fn($role)=>!is_string($role) || !isset(CRM_CLASSIFICATIONS[$role]))) {
            throw new InputError('Choose at least one valid business classification.');
        }
    }
    $chosen = array_intersect_key(CRM_CLASSIFICATIONS,array_flip($roles));
    if (array_keys($chosen) === ['Buying','Selling']) return 'Both';
    $last = array_pop($chosen);
    return $chosen ? implode(', ',$chosen) . ' and ' . $last : $last;
}
function contactBusinessTypes(string $direction,int $id): array {
    return array_column(rows('SELECT name FROM contact_business_types WHERE contact_id=? AND direction=? ORDER BY name',[$id,$direction]),'name');
}
function businessTypes(string $key,string $direction,int $id): array {
    if (isset(CRM_BUSINESS_TYPES[$direction])) {
        $types = $_POST[$key] ?? [];
        $allowed = [...CRM_BUSINESS_TYPES[$direction],...contactBusinessTypes($direction,$id)];
        if (!is_array($types) || count($types)>count($allowed) || array_filter($types,fn($type)=>!is_string($type) || !in_array($type,$allowed,true))) {
            throw new InputError('Choose a valid business type for this classification.');
        }
        return array_unique($types);
    }
    $types = array_unique(array_filter(array_map('trim',explode(',',value($key,600))),fn($type)=>$type!==''));
    if (count($types)>10) throw new InputError('Enter up to ten business types per role.');
    foreach ($types as $type) if (mb_strlen($type)>120) throw new InputError('Use up to 120 characters per business type.');
    return $types;
}
function preserveHistoricalProducts(array $selected,array $old,array $available,string $key,string $direction): array {
    $historical = [];
    foreach ($old as $entry) {
        if ($entry['direction'] === $direction && !isset($available[$entry[$key]])) $historical[] = (int)$entry[$key];
    }
    return array_values(array_unique([...$selected,...$historical]));
}
function contactName(array $contact): string {
    return trim($contact['first_name'] . ' ' . $contact['last_name']) ?: $contact['company'];
}
function gradeOptions(bool $active = false): array {
    return categoryGradeOptions($active);
}
function selectedIds(string $key): array {
    $items = $_POST[$key] ?? [];
    if (!is_array($items) || count($items)>500) throw new InputError('Too many selections.');
    $ids = array_unique(array_map('idValue',$items));
    if (in_array(0,$ids,true)) throw new InputError('Choose valid records.');
    return $ids;
}
function contactFilter(array $input, string $page = 'contacts'): array {
    $clauses = [$page === 'archived-contacts' ? 'c.archived_at IS NOT NULL' : 'c.archived_at IS NULL'];
    $values = [];
    $search = mb_substr(param($input,'q'),0,120);
    if ($search !== '') {
        $term = '%' . strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
        $clauses[] = "(CONCAT_WS(' ',c.first_name,c.last_name,c.company) LIKE ? ESCAPE '!' OR c.email LIKE ? ESCAPE '!' OR c.secondary_email LIKE ? ESCAPE '!' OR c.mobile LIKE ? ESCAPE '!' OR c.telephone LIKE ? ESCAPE '!')";
        array_push($values,$term,$term,$term,$term,$term);
    }
    $type = match ($page) { 'buyers'=>'Buyer','suppliers'=>'Supplier','brokers'=>'Broker',default=>param($input,'classification') };
    $direction = array_search($type,CRM_CLASSIFICATIONS,true) ?: null;
    if ($direction) {
        $both = in_array($direction,['Buying','Selling'],true) ? " OR c.classification='Both'" : '';
        $clauses[] = "(FIND_IN_SET(?,REPLACE(REPLACE(c.classification,' and ',','),', ',','))>0$both)";
        $values[] = $type;
    } elseif ($type === 'Both') {
        $clauses[] = "c.classification='Both'";
    }
    $businessType = mb_substr(param($input,'business_type'),0,120);
    if ($businessType !== '') {
        $clauses[] = 'EXISTS(SELECT 1 FROM contact_business_types bt WHERE bt.contact_id=c.id AND bt.name=?' . ($direction ? ' AND bt.direction=?' : '') . ')';
        $values[] = $businessType;
        if ($direction) $values[] = $direction;
    }
    foreach ([
        'country'=>'c.country=?',
        'employee'=>'c.created_by=?',
        'conference'=>'EXISTS(SELECT 1 FROM contact_conferences cc WHERE cc.contact_id=c.id AND cc.conference_id=?)',
        'status'=>'EXISTS(SELECT 1 FROM followups f WHERE f.contact_id=c.id AND f.status=?)',
        'from'=>'c.created_at>=?',
        'to'=>"c.created_at<=CONCAT(?,' 23:59:59.999999')"
    ] as $key=>$clause) {
        $value = param($input,$key);
        if ($value === '') continue;
        if (in_array($key,['from','to'],true) && !validDay($value)) {
            $clauses[] = '1=0';
            continue;
        }
        if (in_array($key,['employee','conference'],true) && !idValue($value)) {
            $clauses[] = '1=0';
            continue;
        }
        $clauses[] = $clause;
        $values[] = $value;
    }
    $grade = idValue($input['grade'] ?? null);
    $category = idValue($input['category'] ?? null);
    $metal = idValue($input['metal'] ?? null);
    if ($grade || $category || $metal) {
        $product = 'EXISTS(SELECT 1 FROM contact_products cp JOIN grades g ON g.id=cp.grade_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id JOIN metals m ON m.id=g.metal_id WHERE cp.contact_id=c.id AND ' . activeProduct('g') . ' AND ' . activeProduct('p') . ' AND ' . activeProduct('m');
        if ($grade) { $product .= ' AND g.id=?'; $values[] = $grade; }
        if ($category) { $product .= ' AND gc.category_id=?'; $values[] = $category; }
        if ($metal) { $product .= ' AND g.metal_id=?'; $values[] = $metal; }
        if ($direction) { $product .= ' AND cp.direction=?'; $values[] = $direction; }
        if ($businessType !== '' && !$direction) { $product .= ' AND EXISTS(SELECT 1 FROM contact_business_types bt WHERE bt.contact_id=c.id AND bt.direction=cp.direction AND bt.name=?)'; $values[] = $businessType; }
        $product .= ')';
        if (!$grade) {
            $product .= ' OR EXISTS(SELECT 1 FROM contact_categories cc JOIN product_categories p ON p.id=cc.category_id JOIN metals m ON m.id=p.metal_id WHERE cc.contact_id=c.id AND ' . activeProduct('p') . ' AND ' . activeProduct('m');
            if ($category) { $product .= ' AND cc.category_id=?'; $values[] = $category; }
            if ($metal) { $product .= ' AND p.metal_id=?'; $values[] = $metal; }
            if ($direction) { $product .= ' AND cc.direction=?'; $values[] = $direction; }
            if ($businessType !== '' && !$direction) { $product .= ' AND EXISTS(SELECT 1 FROM contact_business_types bt WHERE bt.contact_id=c.id AND bt.direction=cc.direction AND bt.name=?)'; $values[] = $businessType; }
            $product .= ')';
        }
        if (!$grade && !$category) {
            $product .= ' OR EXISTS(SELECT 1 FROM contact_metals cm JOIN metals m ON m.id=cm.metal_id WHERE cm.contact_id=c.id AND cm.metal_id=? AND ' . activeProduct('m');
            $values[] = $metal;
            if ($direction) { $product .= ' AND cm.direction=?'; $values[] = $direction; }
            if ($businessType !== '' && !$direction) { $product .= ' AND EXISTS(SELECT 1 FROM contact_business_types bt WHERE bt.contact_id=c.id AND bt.direction=cm.direction AND bt.name=?)'; $values[] = $businessType; }
            $product .= ')';
        }
        $clauses[] = '(' . $product . ')';
    }
    return [implode(' AND ',$clauses),$values];
}
function filterForm(string $page): void {
    echo '<form class="panel form filters" action="index.php"><input type="hidden" name="page" value="' . e($page) . '"><div class="form-grid">';
    field('q','Name, company, email or phone',param($_GET,'q'));
    if (!in_array($page,['buyers','suppliers','brokers'],true)) selectField('classification','Business classification',enums([...array_values(CRM_CLASSIFICATIONS),'Both']),param($_GET,'classification'),false,'All');
    field('business_type','Business type',param($_GET,'business_type'));
    selectField('metal','Metal name',metalOptions(),param($_GET,'metal'),false,'All');
    selectField('category','Product category',categoryOptions(true),param($_GET,'category'),false,'All');
    selectField('grade','Grade',gradeOptions(true),param($_GET,'grade'),false,'All');
    selectField('country','Country',options("SELECT DISTINCT country,country FROM contacts WHERE archived_at IS NULL AND country<>'' ORDER BY country"),param($_GET,'country'),false,'All');
    selectField('conference','Conference',options('SELECT id,name FROM conferences ORDER BY name'),param($_GET,'conference'),false,'All');
    selectField('employee','Created by',options('SELECT id,name FROM employees ORDER BY name'),param($_GET,'employee'),false,'All');
    selectField('status','Follow-up status',enums(STATUSES),param($_GET,'status'),false,'All');
    field('from','Created from',param($_GET,'from'),'date');
    field('to','Created through',param($_GET,'to'),'date');
    echo '</div><div class="actions"><button>Apply filters</button>';
    buttonLink('Clear',$page,[],true);
    $export = array_intersect_key($_GET,array_flip(['q','classification','business_type','metal','category','grade','country','conference','employee','status','from','to']));
    if ($page !== 'archived-contacts') buttonLink('Download CSV','export',['source'=>$page]+$export,true);
    echo '</div></form>';
}
function contactList(string $page): void {
    if ($page === 'archived-contacts') admin();
    [$where,$params] = contactFilter($_GET,$page);
    $count = (int)scalar("SELECT COUNT(*) FROM contacts c WHERE $where",$params);
    $pageNumber = min(max(1,idValue($_GET['p'] ?? null)),max(1,(int)ceil($count/30)));
    $offset = ($pageNumber-1)*30;
    $records = rows("SELECT c.*,e.name AS employee FROM contacts c JOIN employees e ON e.id=c.created_by WHERE $where ORDER BY c.id DESC LIMIT 30 OFFSET $offset",$params);
    headPage(match($page){'buyers'=>'Buyers','suppliers'=>'Suppliers','brokers'=>'Brokers','archived-contacts'=>'Archived Contacts',default=>'Contacts'},$page);
    echo '<div class="actions">';
    if ($page === 'archived-contacts') buttonLink('Active contacts','contacts');
    else {
        buttonLink('Add contact','contact');
        buttonLink('Scan card','scan',[],true);
    }
    echo '</div>';
    filterForm($page);
    echo '<p class="muted">' . e($count) . ' matching contacts</p>';
    contactsTable($records);
    if ($count > 30) {
        $base = $_GET;
        unset($base['page'],$base['p']);
        echo '<div class="actions">';
        if ($pageNumber > 1) buttonLink('Previous',$page,['p'=>$pageNumber-1]+$base,true);
        if ($pageNumber * 30 < $count) buttonLink('Next',$page,['p'=>$pageNumber+1]+$base,true);
        echo '</div>';
    }
    endPage();
}
function contactsTable(array $records): void {
    table(['Contact','Company','Classification','Country','Created by','Date added'],$records,fn($c)=>[
        linkTo(contactName($c),'contact',['id'=>$c['id']]),e($c['company']),e($c['classification']),
        e($c['country']),e($c['employee']),e(substr($c['created_at'],0,10))
    ]);
}
function uploadedCard(string $key): ?array {
    $file = $_FILES[$key] ?? [];
    if (!$file || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || $file['size'] < 1 || $file['size'] > CARD_LIMIT || !is_uploaded_file($file['tmp_name'])) {
        throw new InputError('Use an image up to 4 MiB for each side.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $size = @getimagesize($file['tmp_name']);
    if (!$size || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || $size['mime'] !== $mime || $size[0]*$size[1] > 40000000) {
        throw new InputError('Choose a valid JPEG, PNG or WebP image up to 40 megapixels.');
    }
    $image = file_get_contents($file['tmp_name']);
    if ($image === false || strlen($image) !== $file['size']) throw new InputError('The uploaded file could not be read.');
    return ['mime'=>$mime,'image'=>$image];
}
function serveCard(): never {
    global $me;
    $card = record('cards',idValue($_GET['id'] ?? null));
    if ($me['role'] !== 'Admin' && scalar('SELECT archived_at FROM contacts WHERE id=?',[$card['contact_id']])) stop(404);
    header('Content-Type: ' . $card['mime']);
    header('Content-Disposition: inline; filename="visiting-card.' . match($card['mime']) {'image/jpeg'=>'jpg','image/png'=>'png',default=>'webp'} . '"');
    echo $card['image'];
    exit;
}
function possibleDuplicates(array $data, int $id): array {
    $conditions = [];
    $params = [$id];
    foreach (array_unique(array_filter([$data['email'],$data['secondary_email']])) as $email) {
        $conditions[] = '(email=? OR secondary_email=?)';
        array_push($params,$email,$email);
    }
    if ($data['company'] !== '') {
        $conditions[] = 'company=?';
        $params[] = $data['company'];
    }
    foreach (array_unique(array_filter([$data['telephone'],$data['mobile'],$data['whatsapp']])) as $phone) {
        $digits = preg_replace('/\D/','',$phone);
        if (strlen($digits) < 6) continue;
        $conditions[] = "(REGEXP_REPLACE(telephone,'[^0-9]','')=? OR REGEXP_REPLACE(mobile,'[^0-9]','')=? OR REGEXP_REPLACE(whatsapp,'[^0-9]','')=?)";
        array_push($params,$digits,$digits,$digits);
    }
    if (!$conditions) return [];
    return rows('SELECT id,first_name,last_name,company,email,mobile FROM contacts WHERE archived_at IS NULL AND id<>? AND (' . implode(' OR ',$conditions) . ') ORDER BY id DESC LIMIT 12',$params);
}
function contactEditor(string $page): void {
    global $me;
    $id = idValue($_GET['id'] ?? null);
    $contact = $id ? record('contacts',$id) : [];
    $archived = $id && $contact['archived_at'] !== null;
    if ($id && !can('contact_view')) stop(403);
    if ($archived && $me['role'] !== 'Admin') stop(404);
    if ($id && $_SERVER['REQUEST_METHOD'] === 'POST' && (!can('contact_edit') || $archived)) stop(403);
    $readOnly = $id && ($archived || !can('contact_edit'));
    $error = null;
    $duplicates = [];
    $sides = ['front'=>'Front','back'=>'Back'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requirePermission($id ? 'contact_edit' : 'contact_create');
        try {
            $data = [];
            foreach (CONTACT_FIELDS as $key=>[, $length,$kind]) $data[$key] = $kind === 'email' ? emailValue($key) : value($key,$length);
            if (contactName($data) === '') throw new InputError('Enter a name or company.');
            if ($data['mobile'] !== '' && (!preg_match('/^\+[1-9][0-9 ()-]*$/D',$data['mobile']) || !preg_match('/^[1-9][0-9]{6,14}$/D',preg_replace('/\D/','',$data['mobile'])))) throw new InputError('Enter the mobile number with + and a country code.');
            $data['classification'] = classificationInput();
            $duplicates = possibleDuplicates($data,$id);
            if ($duplicates && param($_POST,'confirm_duplicate') !== '1') throw new InputError('Review possible duplicates before saving. Re-select card images if needed.');
            $images = [];
            foreach ($sides as $key=>$side) {
                $image = uploadedCard($key);
                if ($image) $images[$side] = $image;
            }
            if ($images) requirePermission('card_scan');
            $saved = atomic(function () use ($data,$id,$me,$images): int {
                requirePermission($id ? 'contact_edit' : 'contact_create',true);
                if ($id) requirePermission('contact_view',true);
                if ($images) requirePermission('card_scan',true);
                $previous = null;
                if ($id) {
                    $locked = row('SELECT revision,archived_at FROM contacts WHERE id=? FOR UPDATE',[$id]);
                    if ($locked['archived_at'] !== null || (string)($locked['revision'] ?? '') !== param($_POST,'revision')) throw new InputError('This contact changed. Reload it before editing.');
                    $previous = contactSnapshot($id);
                }
                $allowed = gradeOptions(true);
                $old = $id ? rows('SELECT grade_id,direction FROM contact_products WHERE contact_id=?',[$id]) : [];
                $activeMetals = metalOptions();
                $oldMetals = $id ? rows('SELECT metal_id,direction FROM contact_metals WHERE contact_id=?',[$id]) : [];
                $activeCategories = categoryOptions(true);
                $oldCategories = $id ? rows('SELECT category_id,direction FROM contact_categories WHERE contact_id=?',[$id]) : [];
                foreach (CRM_CLASSIFICATIONS as $direction=>$label) {
                    $key = strtolower($direction);
                    $items = selectedIds($key);
                    $types[$direction] = isset($_POST['roles_present']) ? businessTypes($key . '_types',$direction,$id) : null;
                    $validDirection = in_array($direction,classificationRoles($data['classification']),true);
                    $metalIds = selectedIds($key . '_metals');
                    $categoryIds = selectedIds($key . '_categories');
                    if (!$validDirection && ($items || $metalIds || $categoryIds || $types[$direction])) throw new InputError('Product interests must match the contact classification.');
                    foreach ($items as $grade) {
                        if (!isset($allowed[$grade]) && !in_array(['grade_id'=>$grade,'direction'=>$direction],$old)) throw new InputError('Choose active grades for new product interests.');
                    }
                    foreach ($metalIds as $metalId) {
                        if (!isset($activeMetals[$metalId]) && !in_array(['metal_id'=>$metalId,'direction'=>$direction],$oldMetals)) throw new InputError('Choose active metals for new interests.');
                    }
                    foreach ($categoryIds as $categoryId) {
                        if (!isset($activeCategories[$categoryId]) && !in_array(['category_id'=>$categoryId,'direction'=>$direction],$oldCategories)) throw new InputError('Choose active categories for new product interests.');
                    }
                    $categories[$direction] = preserveHistoricalProducts($categoryIds,$oldCategories,$activeCategories,'category_id',$direction);
                    $metals[$direction] = preserveHistoricalProducts($metalIds,$oldMetals,$activeMetals,'metal_id',$direction);
                    $products[$direction] = preserveHistoricalProducts($items,$old,$allowed,'grade_id',$direction);
                }
                $values = $data + ['updated_by'=>$me['id'],'updated_at'=>(new DateTimeImmutable())->format('Y-m-d H:i:s.u')];
                if ($id) $values['revision'] = (int)$locked['revision'] + 1;
                if (!$id) $values['created_by'] = $me['id'];
                $saved = save('contacts',$values,$id);
                lookupCompany($values['company']);
                foreach ($types as $direction=>$names) {
                    if ($names === null) continue;
                    query('DELETE FROM contact_business_types WHERE contact_id=? AND direction=?',[$saved,$direction]);
                    foreach ($names as $name) query('INSERT INTO contact_business_types(contact_id,direction,name) VALUES (?,?,?) ON DUPLICATE KEY UPDATE name=name',[$saved,$direction,$name]);
                }
                query('DELETE FROM contact_categories WHERE contact_id=?',[$saved]);
                foreach ($categories as $direction=>$items) foreach ($items as $categoryId) {
                    save('contact_categories',['contact_id'=>$saved,'category_id'=>$categoryId,'direction'=>$direction]);
                }
                query('DELETE FROM contact_metals WHERE contact_id=?',[$saved]);
                query('DELETE FROM contact_products WHERE contact_id=?',[$saved]);
                query('DELETE FROM contact_conferences WHERE contact_id=?',[$saved]);
                foreach ($metals as $direction=>$items) foreach ($items as $metalId) {
                    save('contact_metals',['contact_id'=>$saved,'metal_id'=>$metalId,'direction'=>$direction]);
                }
                foreach ($products as $direction=>$items) foreach ($items as $grade) {
                    save('contact_products',['contact_id'=>$saved,'grade_id'=>$grade,'direction'=>$direction]);
                }
                foreach (selectedIds('conferences') as $conference) {
                    record('conferences',$conference);
                    save('contact_conferences',['contact_id'=>$saved,'conference_id'=>$conference]);
                }
                foreach ($images as $side=>$image) {
                    query('INSERT INTO cards(contact_id,side,mime,image,uploaded_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE mime=?,image=?,uploaded_by=?,created_at=CURRENT_TIMESTAMP',
                        [$saved,$side,$image['mime'],$image['image'],$me['id'],$image['mime'],$image['image'],$me['id']]);
                }
                audit($images ? ($id ? 'updated with card' : 'created with card') : ($id ? 'updated' : 'created'),'contact',$saved);
                recordContactChange($saved,$id ? 'Edited' : 'Created',$previous);
                return $saved;
            });
            $_SESSION['flash'] = 'Contact saved.';
            if (!can('contact_view')) go(employeeHome());
            go('contact',['id'=>$saved]);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($id ? contactName($contact) : ($page === 'scan' ? 'Scan visiting card' : 'Add contact'),$page === 'scan' ? 'scan' : 'contacts');
    showError($error);
    if ($id) {
        $creator = record('employees',(int)$contact['created_by']);
        echo '<p class="muted">Added by ' . e($creator['name']) . ' on ' . e($contact['created_at']) . ' · Updated ' . e($contact['updated_at']) . ' IST</p><div class="actions">';
        if (!$archived) {
        if (can('contact_edit')) echo '<a class="button secondary" href="#edit-contact">Edit contact</a>';
        buttonLink('Schedule meeting','meeting',['contact'=>$id],true);
        buttonLink('Relationship timeline','relationships',['contact'=>$id],true);
        buttonLink('Record interaction','interaction',['contact'=>$id],true);
        buttonLink('Draft email','mail-compose',['contact'=>$id],true);
        buttonLink('Add opportunity','opportunity',['contact'=>$id]);
        buttonLink('Schedule follow-up','followup',['contact'=>$id],true);
        buttonLink('Follow-up history','followups',['contact'=>$id],true);
        buttonLink('Opportunities','opportunities',['contact'=>$id],true);
        }
        echo '</div><div class="card-images">';
        foreach (rows('SELECT id,side FROM cards WHERE contact_id=? ORDER BY side DESC',[$id]) as $card) {
            echo '<a href="' . e(url('card',['id'=>$card['id']])) . '"><img alt="' . e($card['side']) . ' of visiting card" src="' . e(url('card',['id'=>$card['id']])) . '"></a>';
        }
        echo '</div>';
    }
    if ($id && $me['role'] === 'Admin') {
        buttonLink('View contact change history','contact-changes',['id'=>$id],true);
        formStart('contact-lifecycle',['id'=>$id]);
        if (!$archived) echo '<label class="check"><input type="checkbox" name="confirm_archive" value="1" required> Confirm moving this contact to Archived Contacts</label>';
        echo '<button name="action" value="' . ($archived ? 'restore' : 'archive') . '">' . ($archived ? 'Restore contact' : 'Delete contact (archive)') . '</button></form>';
    }
    if ($readOnly) {
        contactReadOnly($contact);
        endPage();
        return;
    }
    if ($id) echo '<h2 id="edit-contact">Edit contact</h2>';
    formStart($page,($id ? ['id'=>$id] : []),true);
    if ($id) echo '<input type="hidden" name="revision" value="' . e(param($_POST,'revision') ?: $contact['revision']) . '">';
    if (can('card_scan')) {
    echo '<section id="card-scanner" data-endpoint="' . e(url('ai-action')) . '"><h2>Visiting card images</h2>';
    echo '<div class="form-grid">';
    foreach (['front'=>'Front','back'=>'Back'] as $key=>$side) {
        echo '<fieldset class="card-side" data-side="' . e($key) . '"><legend>' . e($side) . ' side</legend>';
        echo '<label>Choose a photo<input type="file" name="' . e($key) . '" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif"></label>';
        echo '<input type="file" data-camera accept="image/*" capture="environment" hidden><div class="actions">';
        echo '<button class="quiet" type="button" data-card-action="camera">Take photo</button>';
        echo '<button class="quiet" type="button" data-card-action="rotate" hidden>Rotate</button>';
        echo '<button class="quiet" type="button" data-card-action="reset" hidden>Reset edits</button>';
        echo '<button class="quiet" type="button" data-card-action="clear" hidden>Remove photo</button></div>';
        echo '<canvas class="card-preview" aria-label="' . e($side) . ' image preview" hidden></canvas>';
        echo '<details data-crop hidden><summary>Crop photo</summary><div class="crop-grid">';
        foreach (['top','bottom','left','right'] as $edge) {
            echo '<label>Trim ' . e($edge) . '<input type="range" data-edge="' . e($edge) . '" min="0" max="40" value="0"></label>';
        }
        echo '</div></details><p class="muted" data-card-status role="status"></p></fieldset>';
    }
    echo '</div><label class="check"><input type="checkbox" id="vision-consent"> I agree to send the prepared photos to OpenAI for extraction.</label>';
    echo '<div class="actions"><button type="button" id="vision-button">Extract with OpenAI</button><button type="button" class="quiet" id="ocr-button">Use device OCR</button></div>';
    echo '<p id="ocr-status" role="status"></p><div id="card-suggestions" hidden></div>';
    echo '<details id="ocr-result" hidden><summary>Raw OCR text</summary><pre></pre></details></section>';
    echo '<script type="module" src="assets/card-scanner.js?v=1.0.1"></script>';
    }
    echo '<h2>Contact information</h2><div class="form-grid">';
    foreach (CONTACT_FIELDS as $key=>[$label,$length,$kind]) field($key,$label,$contact[$key] ?? '',$kind,false,$length);
    echo '<input type="hidden" name="roles_present" value="1">';
    $roles = classificationRoles($contact['classification'] ?? 'Buyer');
    selectField('business_roles','Business classification',CRM_CLASSIFICATIONS,$roles,true);
    echo '</div><h2>Business types and product interests</h2>';
    $categoryParents = options('SELECT id,metal_id FROM product_categories');
    $gradeParents = [];
    foreach (rows('SELECT g.id,g.metal_id,gc.category_id FROM grades g JOIN grade_categories gc ON gc.grade_id=g.id') as $item) {
        $gradeParents[$item['id']] = ['metal'=>$item['metal_id'],'category'=>$item['category_id']];
    }
    $levels = [
        ['Metal name','contact_metals','metal_id','_metals',metalOptions(),metalOptions(false),[]],
        ['Product category','contact_categories','category_id','_categories',categoryOptions(true),categoryOptions(),array_map(fn($metal)=>['metal'=>$metal],$categoryParents)],
        ['Product grade','contact_products','grade_id','',gradeOptions(true),gradeOptions(),$gradeParents]
    ];
    foreach (CRM_CLASSIFICATIONS as $direction=>$label) {
        $key = strtolower($direction);
        echo '<fieldset class="card-side" data-business-role="' . e($direction) . '"><legend>' . e($label) . '</legend><div class="form-grid">';
        $types = contactBusinessTypes($direction,$id);
        if (isset(CRM_BUSINESS_TYPES[$direction])) {
            selectField($key . '_types','Business types',enums(array_unique([...CRM_BUSINESS_TYPES[$direction],...$types])),$types,true);
        } else {
            field($key . '_types','Business types (comma-separated)',implode(', ',$types),'text',false,600);
        }
        foreach ($levels as [$label,$table,$column,$suffix,$available,$all,$metadata]) {
            $ids = array_column(rows("SELECT $column FROM $table WHERE contact_id=? AND direction=?",[$id,$direction]),$column);
            selectField($key . $suffix,$label,$available,$ids,true,null,$metadata);
            $historical = array_intersect_key($all,array_diff_key(array_flip($ids),$available));
            if ($historical) echo '<p class="muted">Historical ' . e(strtolower($label)) . ' · ' . e(implode(', ',$historical)) . '</p>';
        }
        echo '</div></fieldset>';
    }
    echo '<div class="form-grid">';
    selectField('conferences','Conferences',options('SELECT id,name FROM conferences ORDER BY start_date DESC'),array_column(rows('SELECT conference_id FROM contact_conferences WHERE contact_id=?',[$id]),'conference_id'),true);
    echo '</div>';
    if ($duplicates) {
        echo '<div class="notice"><strong>Possible duplicates</strong><ul>';
        foreach ($duplicates as $duplicate) echo '<li>' . linkTo(contactName($duplicate) . ' · ' . $duplicate['company'] . ' · ' . $duplicate['email'],'contact',['id'=>$duplicate['id']]) . '</li>';
        echo '</ul><label class="check"><input type="checkbox" name="confirm_duplicate" value="1" required> Save this as a separate contact</label></div>';
    }
    if ($id ? can('contact_edit') : can('contact_create')) echo '<div class="actions"><button>Save contact</button></div>';
    echo '</form>';
    endPage();
}

function contactReadOnly(array $contact): void {
    if ($contact['archived_at']) notice('Archived contact.');
    echo '<section class="panel"><h2>Contact information</h2><dl>';
    foreach (CONTACT_FIELDS as $key=>[$label]) {
        if ($contact[$key] !== '') echo '<dt>' . e($label) . '</dt><dd>' . e($contact[$key]) . '</dd>';
    }
    echo '<dt>Business classification</dt><dd>' . e($contact['classification']) . '</dd></dl>';
    foreach (CRM_CLASSIFICATIONS as $direction=>$label) {
        $links = array_merge(
            array_intersect_key(metalOptions(false),array_flip(array_column(rows('SELECT metal_id FROM contact_metals WHERE contact_id=? AND direction=?',[$contact['id'],$direction]),'metal_id'))),
            array_intersect_key(categoryOptions(),array_flip(array_column(rows('SELECT category_id FROM contact_categories WHERE contact_id=? AND direction=?',[$contact['id'],$direction]),'category_id'))),
            array_intersect_key(gradeOptions(),array_flip(array_column(rows('SELECT grade_id FROM contact_products WHERE contact_id=? AND direction=?',[$contact['id'],$direction]),'grade_id')))
        );
        $types = contactBusinessTypes($direction,(int)$contact['id']);
        if ($links || $types) echo '<h3>' . e($label) . '</h3><p>' . e(implode(', ',[...$types,...$links])) . '</p>';
    }
    echo '</section>';
}
function contactLifecycle(): never {
    global $me;
    admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') stop(405);
    $id = idValue($_GET['id'] ?? null);
    $action = param($_POST,'action');
    if (!in_array($action,['archive','restore'],true) || ($action === 'archive' && param($_POST,'confirm_archive') !== '1')) stop(400);
    atomic(function () use ($id,$action,$me) {
        $current = row('SELECT archived_at,revision FROM contacts WHERE id=? FOR UPDATE',[$id]);
        if (!$current) stop(404);
        $archiving = $action === 'archive';
        if ($archiving === ($current['archived_at'] !== null)) return;
        $previous = contactSnapshot($id);
        save('contacts',['archived_at'=>$archiving ? date('Y-m-d H:i:s') : null,
            'revision'=>(int)$current['revision']+1,'updated_by'=>$me['id']],$id);
        audit($archiving ? 'archived' : 'restored','contact',$id);
        recordContactChange($id,$archiving ? 'Archived' : 'Restored',$previous);
    });
    $_SESSION['flash'] = $action === 'archive' ? 'Contact moved to Archived Contacts.' : 'Contact restored.';
    go('archived-contacts');
}

function contactSnapshot(int $id): array {
    $contact = record('contacts',$id);
    return [
        'contact'=>array_intersect_key($contact,CONTACT_FIELDS + array_fill_keys(['classification','archived_at','revision'],true)),
        'business_types'=>rows('SELECT direction,name FROM contact_business_types WHERE contact_id=? ORDER BY direction,name',[$id]),
        'metals'=>rows('SELECT cm.direction,m.id,m.name FROM contact_metals cm JOIN metals m ON m.id=cm.metal_id WHERE cm.contact_id=? ORDER BY cm.direction,m.id',[$id]),
        'categories'=>rows('SELECT cc.direction,p.id,m.name AS metal,p.name FROM contact_categories cc JOIN product_categories p ON p.id=cc.category_id JOIN metals m ON m.id=p.metal_id WHERE cc.contact_id=? ORDER BY cc.direction,p.id',[$id]),
        'grades'=>rows('SELECT cp.direction,g.id,m.name AS metal,p.name AS category,g.name FROM contact_products cp JOIN grades g ON g.id=cp.grade_id JOIN metals m ON m.id=g.metal_id JOIN grade_categories gc ON gc.grade_id=g.id JOIN product_categories p ON p.id=gc.category_id WHERE cp.contact_id=? ORDER BY cp.direction,g.id',[$id]),
        'conferences'=>rows('SELECT c.id,c.name FROM contact_conferences cc JOIN conferences c ON c.id=cc.conference_id WHERE cc.contact_id=? ORDER BY c.id',[$id]),
        'cards'=>rows('SELECT side,mime,uploaded_by,SHA2(image,256) AS checksum FROM cards WHERE contact_id=? ORDER BY side',[$id])
    ];
}
function recordContactChange(int $id,string $action,?array $previous): void {
    global $me;
    save('contact_changes',[
        'contact_id'=>$id,'employee_id'=>$me['id'],'employee_name'=>$me['name'],'action'=>$action,
        'previous_values'=>$previous === null ? null : json_encode($previous,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        'updated_values'=>json_encode(contactSnapshot($id),JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
    ]);
}
function contactChanges(): void {
    admin();
    $id = idValue($_GET['id'] ?? null);
    $before = idValue($_GET['before'] ?? null);
    $where = [];
    $args = [];
    if ($id) { $where[] = 'x.contact_id=?'; $args[] = $id; }
    if ($before) { $where[] = 'x.id<?'; $args[] = $before; }
    $history = rows('SELECT x.*,c.first_name,c.last_name,c.company FROM contact_changes x JOIN contacts c ON c.id=x.contact_id' .
        ($where ? ' WHERE ' . implode(' AND ',$where) : '') . ' ORDER BY x.id DESC LIMIT 31',$args);
    headPage('Contact change history','contact-changes');
    $pretty = static fn(?string $json): string => $json === null ? 'New contact' :
        '<details><summary>View values</summary><pre>' . e(json_encode(json_decode($json,true),JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre></details>';
    table(['Date and time (IST)','Employee','Contact','Action','Previous values','Updated values'],array_slice($history,0,30),fn($item)=>[
        e($item['changed_at']),e($item['employee_name']),linkTo(contactName($item),'contact',['id'=>$item['contact_id']]),
        e($item['action']),$pretty($item['previous_values']),$pretty($item['updated_values'])
    ]);
    if (count($history)>30) buttonLink('Older changes','contact-changes',array_filter(['id'=>$id,'before'=>$history[29]['id']]),true);
    if ($id || $before) buttonLink('All recent changes','contact-changes',[],true);
    endPage();
}
