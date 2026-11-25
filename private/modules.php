<?php
function migrateModules(): void {
    global $db;
    foreach (explode(';',file_get_contents(PRIVATE_DIR . '/schema-modules.sql')) as $sql) {
        if (trim($sql) !== '') $db->exec($sql);
    }
    migrateProductClassification();
    migrateEmployeeAccess();
    atomic(function (): void {
        foreach (rows('SELECT g.id,g.metal_id,g.name,m.name AS metal FROM grades g JOIN metals m ON m.id=g.metal_id LEFT JOIN grade_categories gc ON gc.grade_id=g.id WHERE gc.grade_id IS NULL ORDER BY g.id') as $grade) {
            $name = $grade['name'];
            $category = match (true) {
                in_array($name,['De-ox Cubes','Notch Bars','Shots'],true) => 'De-oxidants',
                str_contains($name,'Ingot') || in_array($name,['ADC12','LM24','LM6'],true) => str_contains($grade['metal'],'Aluminium') ? 'Alloy Ingots' : 'Ingots',
                str_contains($name,'Wire Rod') || $name === 'Copper Cathodes' => 'Refined Products',
                $grade['metal'] === 'Alloy Steel' || preg_match('/^SS [0-9]/',$name) => 'Steel Grades',
                in_array($grade['metal'],['Aluminium','Copper','Brass','Zinc','Lead','Stainless Steel'],true) => 'Scrap',
                default => 'General Products'
            };
            query('INSERT INTO product_categories(metal_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE name=name',[$grade['metal_id'],$category]);
            $id = scalar('SELECT id FROM product_categories WHERE metal_id=? AND name=?',[$grade['metal_id'],$category]);
            query('INSERT INTO grade_categories(grade_id,category_id) VALUES (?,?) ON DUPLICATE KEY UPDATE category_id=category_id',[$grade['id'],$id]);
        }
        query("INSERT INTO companies(name) SELECT DISTINCT company FROM contacts WHERE company<>'' ON DUPLICATE KEY UPDATE name=companies.name");
        query("INSERT INTO crm_options(name,setting) VALUES ('schema_modules','1') ON DUPLICATE KEY UPDATE setting='1'");
    });
}
function migrateProductClassification(): void {
    global $db;
    foreach (['metals','product_categories','grades','contacts'] as $table) {
        if (!scalar("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name='archived_at'",[$table])) {
            $db->exec("ALTER TABLE $table ADD archived_at DATETIME NULL");
        }
    }
    $classification = (string)scalar("SELECT data_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='contacts' AND column_name='classification'");
    if ($classification !== 'varchar') $db->exec('ALTER TABLE contacts MODIFY classification VARCHAR(100) NOT NULL');
    foreach (['contact_metals','contact_categories','contact_products','contact_business_types'] as $table) {
        $type = (string)scalar("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name='direction'",[$table]);
        if (stripos($type,"'Machinery'") === false) {
            $db->exec("ALTER TABLE $table MODIFY direction ENUM('Buying','Selling','Brokerage','Machinery','Other') NOT NULL");
        }
    }
}
function migrateEmployeeAccess(): void {
    global $db;
    $columns = query("SELECT column_name,column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='employees'")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (stripos($columns['role'] ?? '',"'Data Entry Executive'") === false) {
        $db->exec("ALTER TABLE employees MODIFY role ENUM('Admin','Employee','Data Entry Executive') NOT NULL DEFAULT 'Employee'");
    }
    if (!isset($columns['permission_overrides'])) $db->exec('ALTER TABLE employees ADD permission_overrides TEXT NULL');
}
function activeProduct(string $alias): string { return "$alias.active=1 AND $alias.archived_at IS NULL"; }
function metalOptions(bool $active = true): array {
    return options("SELECT m.id,m.name FROM metals m" . ($active ? ' WHERE ' . activeProduct('m') : '') . ' ORDER BY m.name');
}
function productStatus(array $item): string {
    return $item['archived_at'] ? 'Archived' : ($item['active'] ? 'Active' : 'Inactive');
}
function optionValue(string $name, string $fallback = ''): string {
    $value = scalar('SELECT setting FROM crm_options WHERE name=?',[$name]);
    return $value === false ? $fallback : (string)$value;
}
function setOption(string $name,string $setting): void {
    query('INSERT INTO crm_options(name,setting) VALUES (?,?) ON DUPLICATE KEY UPDATE setting=?',[$name,$setting,$setting]);
}
function dateTimeValue(string $name): string {
    $input = value($name,16,true);
    if (!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})T([01][0-9]|2[0-3]):([0-5][0-9])$/D',$input,$parts) || !validDay($parts[1])) {
        throw new InputError('Enter a valid date and time in India Standard Time.');
    }
    return str_replace('T',' ',$input) . ':00';
}
function localInput(?string $date): string { return str_replace(' ','T',substr($date ?? '',0,16)); }
function nullableId(string $key): ?int { return idValue($_POST[$key] ?? null) ?: null; }
function lookupCompany(string $name): ?int {
    if ($name === '') return null;
    query('INSERT INTO companies(name) VALUES (?) ON DUPLICATE KEY UPDATE name=name',[$name]);
    return (int)scalar('SELECT id FROM companies WHERE name=?',[$name]);
}
function categoryOptions(bool $active = false): array {
    return options("SELECT p.id,CONCAT(m.name,' / ',p.name,IF(p.active AND m.active AND p.archived_at IS NULL AND m.archived_at IS NULL,'',' (historical)')) FROM product_categories p JOIN metals m ON m.id=p.metal_id" .
        ($active ? ' WHERE ' . activeProduct('p') . ' AND ' . activeProduct('m') : '') . ' ORDER BY m.name,p.name');
}
function categoryGradeOptions(bool $active = false): array {
    return options("SELECT g.id,CONCAT(m.name,' / ',p.name,' / ',g.name,IF(g.active AND p.active AND m.active AND g.archived_at IS NULL AND p.archived_at IS NULL AND m.archived_at IS NULL,'',' (historical)'))
        FROM grades g JOIN metals m ON m.id=g.metal_id JOIN grade_categories x ON x.grade_id=g.id JOIN product_categories p ON p.id=x.category_id" .
        ($active ? ' WHERE ' . activeProduct('g') . ' AND ' . activeProduct('p') . ' AND ' . activeProduct('m') : '') . ' ORDER BY m.name,p.name,g.name');
}
function productContext(array $prior = []): array {
    $metal = nullableId('metal_id');
    $category = nullableId('category_id');
    $grade = nullableId('grade_id');
    if ($grade) {
        $parent = row('SELECT g.metal_id,gc.category_id FROM grades g JOIN grade_categories gc ON gc.grade_id=g.id WHERE g.id=?',[$grade]);
        if (!$parent || ($grade !== (int)($prior['grade_id'] ?? 0) && !isset(categoryGradeOptions(true)[$grade]))) throw new InputError('Choose an active grade.');
        if (($metal && $metal !== (int)$parent['metal_id']) || ($category && $category !== (int)$parent['category_id'])) throw new InputError('Choose a matching metal, category and grade.');
        $category = (int)$parent['category_id'];
        $metal = (int)$parent['metal_id'];
    }
    if ($category) {
        $parent = record('product_categories',$category);
        if (!$grade && $category !== (int)($prior['category_id'] ?? 0) && !isset(categoryOptions(true)[$category])) throw new InputError('Choose an active product category.');
        if ($metal && $metal !== (int)$parent['metal_id']) throw new InputError('Choose a category belonging to the selected metal.');
        $metal = (int)$parent['metal_id'];
    }
    if ($metal && !$category && $metal !== (int)($prior['metal_id'] ?? 0) && !scalar('SELECT id FROM metals WHERE id=? AND active=1 AND archived_at IS NULL',[$metal])) throw new InputError('Choose an active metal.');
    return ['metal_id'=>$metal,'category_id'=>$category,'grade_id'=>$grade];
}
function productContextForm(array $prior): void {
    $metals = options('SELECT id,name FROM metals WHERE (active=1 AND archived_at IS NULL) OR id=? ORDER BY name',[$prior['metal_id'] ?? 0]);
    $categories = categoryOptions(true) + array_intersect_key(categoryOptions(),[$prior['category_id'] ?? 0=>true]);
    $grades = categoryGradeOptions(true) + array_intersect_key(categoryGradeOptions(),[$prior['grade_id'] ?? 0=>true]);
    selectField('metal_id','Metal',$metals,$prior['metal_id'] ?? '',false,'Optional / derived from selection');
    selectField('category_id','Product category',$categories,$prior['category_id'] ?? '',false,'Optional / derived from grade');
    selectField('grade_id','Grade',$grades,$prior['grade_id'] ?? '',false,'Optional');
}
function attachFile(?int $interaction,?int $draft): void {
    global $me;
    $file = $_FILES['attachment'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return;
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > CARD_LIMIT || !is_uploaded_file($file['tmp_name'])) throw new InputError('Choose an attachment of at most 4 MiB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types = ['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','text/plain'=>'txt'];
    if (!isset($types[$mime])) throw new InputError('Choose a PDF, JPEG, PNG, WebP or plain text attachment.');
    $filename = preg_replace('/[^A-Za-z0-9_. -]/','_',pathinfo(basename($file['name']),PATHINFO_FILENAME));
    $contents = file_get_contents($file['tmp_name']);
    if ($contents === false) throw new InputError('Unable to read the attachment.');
    save('attachments',['interaction_id'=>$interaction,'draft_id'=>$draft,'employee_id'=>$me['id'],
        'filename'=>(substr($filename,0,160) ?: 'attachment') . '.' . $types[$mime],'mime'=>$mime,'contents'=>$contents]);
}
function attachmentsList(string $column,int $id,bool $remove = false): void {
    foreach (rows("SELECT id,filename FROM attachments WHERE $column=? ORDER BY id",[$id]) as $item) {
        echo '<p>' . linkTo($item['filename'],'attachment',['id'=>$item['id']]);
        if ($remove) echo ' <label class="check"><input type="checkbox" name="remove_attachment[]" value="' . e($item['id']) . '"> Remove</label>';
        echo '</p>';
    }
}
function attachmentDownload(): never {
    $item = record('attachments',idValue($_GET['id'] ?? null));
    if ($item['draft_id']) mailRead(record('mail_drafts',(int)$item['draft_id']));
    elseif ($item['interaction_id']) interactionRead(record('interactions',(int)$item['interaction_id']));
    else stop(404);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $item['filename'] . '"');
    echo $item['contents'];
    exit;
}

function productFilter(string $alias): array {
    $clauses = '';
    $params = [];
    foreach (['metal','category','grade'] as $key) {
        $id = idValue($_GET[$key] ?? null);
        if ($id) { $clauses .= " AND {$alias}.{$key}_id=?"; $params[] = $id; }
    }
    return [$clauses,$params];
}
function productFilterForm(): void {
    selectField('metal','Metal',metalOptions(),param($_GET,'metal'),false,'All');
    selectField('category','Product category',categoryOptions(true),param($_GET,'category'),false,'All');
    selectField('grade','Grade',categoryGradeOptions(true),param($_GET,'grade'),false,'All');
}
