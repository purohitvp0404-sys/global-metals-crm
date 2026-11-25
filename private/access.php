<?php
const DATA_ENTRY_ROLE = 'Data Entry Executive';
const EMPLOYEE_PERMISSIONS = [
    'dashboard'=>'Dashboard', 'contact_view'=>'View and search contacts',
    'contact_create'=>'Add contacts', 'contact_edit'=>'Edit contacts', 'card_scan'=>'Scan cards with OpenAI or OCR',
    'reports'=>'Reports', 'export'=>'Bulk exports'
];

function employeePermission(array $account,string $permission): bool {
    if (!isset(EMPLOYEE_PERMISSIONS[$permission])) return false;
    if ($account['role'] === 'Admin') return true;
    if ($account['role'] === DATA_ENTRY_ROLE && in_array($permission,['reports','export'],true)) return false;
    $overrides = json_decode($account['permission_overrides'] ?? '{}',true);
    if (is_bool($overrides[$permission] ?? null)) return $overrides[$permission];
    return $permission !== 'contact_edit' || $account['role'] === DATA_ENTRY_ROLE;
}
function can(string $permission): bool {
    global $me;
    return $me && employeePermission($me,$permission);
}
function requirePermission(string $permission,bool $lock = false): void {
    global $me;
    $account = $lock ? row('SELECT role,active,session_version,permission_overrides FROM employees WHERE id=? FOR UPDATE',[$me['id']]) : $me;
    if (!$account || !$account['active'] || ($lock && (int)$account['session_version'] !== (int)$me['session_version']) ||
        !employeePermission($account,$permission)) stop(403);
}
function routeAllowed(string $page,array $params = []): bool {
    global $me;
    if (in_array($page,['login','password','logout'],true)) return true;
    if (!$me) return false;
    if (in_array($page,['master','employees','integrations','backup','archived-contacts','contact-lifecycle','contact-changes'],true)) {
        return $me['role'] === 'Admin';
    }
    if (in_array($page,['reports','export'],true)) return can($page) && can('contact_view');
    return match ($page) {
        'dashboard'=>can('dashboard'),
        'contacts','buyers','suppliers','brokers','card'=>can('contact_view'),
        'scan'=>can('card_scan'),
        'contact'=>empty($params['id']) ? can('contact_create') : can('contact_view'),
        'ai-action'=>$me['role'] !== DATA_ENTRY_ROLE || can('card_scan'),
        'settings'=>$me['role'] !== DATA_ENTRY_ROLE,
        'conferences','conference','opportunities','opportunity','followups','followup','meetings','meeting','meeting-ics',
        'relationships','interaction','mail','mail-compose','attachment','reminders','ai-action-non-card'=>$me['role'] !== DATA_ENTRY_ROLE && can('contact_view'),
        default=>$me['role'] !== DATA_ENTRY_ROLE
    };
}
function employeeHome(): string {
    foreach (['dashboard','contacts','scan','contact','password'] as $page) if (routeAllowed($page)) return $page;
    return 'password';
}
function permissionOverrides(string $role): ?string {
    if (!isset($_POST['permissions_present'])) return null;
    $posted = $_POST['permissions'] ?? [];
    if (!is_array($posted) || array_diff_key($posted,EMPLOYEE_PERMISSIONS)) throw new InputError('Choose valid employee permissions.');
    $result = [];
    foreach ($posted as $key=>$state) {
        if (!in_array($state,['inherit','enable','disable'],true)) throw new InputError('Choose a valid permission state.');
        if ($role === DATA_ENTRY_ROLE && in_array($key,['reports','export'],true)) continue;
        if ($state !== 'inherit') $result[$key] = $state === 'enable';
    }
    return json_encode((object)$result,JSON_THROW_ON_ERROR);
}
