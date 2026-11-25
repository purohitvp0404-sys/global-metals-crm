<?php
function headPage(string $title, string $section = ''): void {
    global $me;
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>' . e($title) . ' | Global Metals CRM</title><meta name="theme-color" content="#102740"><link rel="manifest" href="manifest.webmanifest"><link rel="apple-touch-icon" href="assets/icon-192.png"><link rel="stylesheet" href="assets/app.css?v=1.0.1"><script defer src="assets/app.js?v=1.0.2"></script><body>';
    if ($me) {
        $navigation = ['dashboard'=>'Dashboard','scan'=>'Scan Visiting Card','contacts'=>'Contacts','archived-contacts'=>'Archived Contacts','buyers'=>'Buyers','suppliers'=>'Suppliers','brokers'=>'Brokers','opportunities'=>'Opportunities','conferences'=>'Conferences','meetings'=>'Meetings','relationships'=>'Relationship history','mail'=>'Email','followups'=>'Follow-ups','master'=>'Product master','employees'=>'Employees','reports'=>'Reports','integrations'=>'Integrations','settings'=>'Settings'];
        echo '<aside class="rail"><a class="brand" href="' . e(url('dashboard')) . '"><span>GM</span><strong>GLOBAL METALS<small>CONTACT CRM</small></strong></a><nav aria-label="Main navigation">';
        foreach ($navigation as $route=>$label) {
            if (in_array($route, ['master','employees','integrations','archived-contacts'], true) && $me['role'] !== 'Admin') continue;
            navLink($route, $label, $section === $route);
        }
        echo '</nav><div class="rail-user">' . e($me['name']) . '<small>' . e($me['role']) . '</small></div></aside>';
        echo '<div class="workspace"><header class="top"><form method="get" action="index.php" class="search"><input type="hidden" name="page" value="contacts"><input aria-label="Search contacts" name="q" placeholder="Search contacts, companies or email" value="' . e(param($_GET, 'q')) . '"><button>Search</button></form><details class="mobile-menu"><summary>Menu</summary><nav>';
        foreach ($navigation as $route=>$label) {
            if (in_array($route, ['master','employees','integrations','archived-contacts'], true) && $me['role'] !== 'Admin') continue;
            navLink($route,$label,$section === $route);
        }
        echo '</nav></details><form method="post" action="' . e(url('logout')) . '">' . csrf() . '<button class="quiet">Sign out</button></form></header><main>';
    } else {
        echo '<main class="entry"><div class="brand"><span>GM</span><strong>GLOBAL METALS<small>CONTACT CRM</small></strong></div>';
    }
    echo '<div class="heading"><h1>' . e($title) . '</h1></div>';
    if (isset($_SESSION['flash'])) {
        notice($_SESSION['flash']);
        unset($_SESSION['flash']);
    }
}
function navLink(string $route, string $label, bool $active = false): void {
    echo '<a href="' . e(url($route)) . '"' . ($active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
}
function endPage(): void {
    global $me;
    echo '</main>';
    if ($me) {
        echo '</div><nav class="mobile-bar" aria-label="Quick actions">';
        foreach (['scan'=>'Scan Card','contact'=>'Add Contact','contacts'=>'Search','followups'=>'Follow-ups','dashboard'=>'Dashboard'] as $route=>$label) navLink($route,$label);
        echo '</nav>';
    }
    echo '</body></html>';
}
function notice(string $message, bool $error = false): void {
    echo '<p class="notice' . ($error ? ' error' : '') . '" role="' . ($error ? 'alert' : 'status') . '">' . e($message) . '</p>';
}
function buttonLink(string $label, string $route, array $params = [], bool $secondary = false): void {
    echo '<a class="button' . ($secondary ? ' secondary' : '') . '" href="' . e(url($route, $params)) . '">' . e($label) . '</a> ';
}
function formStart(string $route, array $params = [], bool $upload = false): void {
    echo '<form method="post" class="panel form" action="' . e(url($route,$params)) . '"' . ($upload ? ' enctype="multipart/form-data"' : '') . '>' . csrf();
}
function field(string $key, string $label, mixed $initial = '', string $type = 'text', bool $required = false, int $max = 255): void {
    $posted = $_SERVER['REQUEST_METHOD'] === 'POST' && $type !== 'password' && $type !== 'file' && is_string($_POST[$key] ?? null);
    $value = $posted ? $_POST[$key] : $initial;
    echo '<label>' . e($label);
    if ($type === 'textarea') {
        echo '<textarea name="' . e($key) . '" maxlength="' . $max . '">' . e($value) . '</textarea>';
    } else {
        echo '<input name="' . e($key) . '" type="' . e($type) . '"';
        if ($type === 'file') echo ' accept="image/jpeg,image/png,image/webp"' . (($_GET['page'] ?? '') === 'scan' && !isset($_GET['upload']) ? ' capture="environment"' : '');
        elseif ($type === 'password') echo ' autocomplete="' . (in_array($key,['current','login_password'],true) ? 'current-password' : 'new-password') . '" maxlength="72"';
        else echo ' value="' . e($value) . '" maxlength="' . $max . '"';
        echo ($required ? ' required' : '') . '>';
    }
    echo '</label>';
}
function selectField(string $key, string $label, array $options, mixed $selected = '', bool $multi = false, ?string $blank = null, array $metadata = []): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') $selected = $_POST[$key] ?? ($multi ? [] : $selected);
    $chosen = array_map('strval', array_filter((array)$selected, 'is_scalar'));
    if ($multi) {
        echo '<details class="multi-picker"><summary>' . e($label) . ' <span data-selection-count>' . count($chosen) . ' selected</span></summary>';
        echo '<label class="picker-search" hidden>Filter choices<input type="search" autocomplete="off"></label><div class="picker-options">';
        foreach ($options as $id=>$name) {
            echo '<label class="check"><input type="checkbox" name="' . e($key) . '[]" value="' . e($id) . '"' .
                (in_array((string)$id,$chosen,true) ? ' checked' : '') .
                (isset($metadata[$id]['metal']) ? ' data-parent-metal="' . e($metadata[$id]['metal']) . '"' : '') .
                (isset($metadata[$id]['category']) ? ' data-parent-category="' . e($metadata[$id]['category']) . '"' : '') . '><span>' . e($name) . '</span></label>';
        }
        if (!$options) echo '<p class="muted">No choices available.</p>';
        echo '</div></details>';
        return;
    }
    echo '<label>' . e($label) . '<select name="' . e($key)  . '">';
    if ($blank !== null) echo '<option value="">' . e($blank) . '</option>';
    foreach ($options as $id=>$name) {
        echo '<option value="' . e($id) . '"' . (in_array((string)$id,$chosen,true) ? ' selected' : '') . '>' . e($name) . '</option>';
    }
    echo '</select></label>';
}
function options(string $sql, array $params = []): array {
    return query($sql, $params)->fetchAll(PDO::FETCH_KEY_PAIR);
}
function enums(array $values): array { return array_combine($values,$values); }
function table(array $headers, iterable $records, callable $render): void {
    echo '<div class="table-wrap" tabindex="0" role="region" aria-label="Scrollable results"><table><thead><tr>';
    foreach ($headers as $header) echo '<th scope="col">' . e($header) . '</th>';
    echo '</tr></thead><tbody>';
    $empty = true;
    foreach ($records as $record) {
        $empty = false;
        echo '<tr>';
        foreach ($render($record) as $cell) echo '<td>' . $cell . '</td>';
        echo '</tr>';
    }
    if ($empty) echo '<tr><td colspan="' . count($headers) . '" class="muted">No records found.</td></tr>';
    echo '</tbody></table></div>';
}
function linkTo(string $label, string $page, array $params = []): string {
    return '<a href="' . e(url($page,$params)) . '">' . e($label) . '</a>';
}
function showError(?string $error): void { if ($error) notice($error, true); }
