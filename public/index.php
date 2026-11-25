<?php
declare(strict_types=1);
$private = getenv('GM_PRIVATE_DIR') ?: dirname(__DIR__) . '/private';
if (!is_file($private . '/core.php')) { http_response_code(503); exit('CRM configuration unavailable.'); }
$root = realpath($_SERVER['DOCUMENT_ROOT'] ?? __DIR__);
$resolved = realpath($private);
if ($root && $resolved && ($root === $resolved || str_starts_with($resolved,$root . DIRECTORY_SEPARATOR))) {
    http_response_code(503);
    exit('The private directory must be outside the document root.');
}
require $private . '/core.php';
require $private . '/access.php';
require $private . '/ui.php';
require $private . '/auth.php';
require $private . '/contacts.php';
require $private . '/workflow.php';
require $private . '/operations.php';
require $private . '/modules.php';
require $private . '/calendar.php';
require $private . '/relationships.php';
require $private . '/assist.php';
require $private . '/mail.php';
require $private . '/reminders.php';
set_exception_handler(static function (Throwable $error): never {
    error_log('Global Metals CRM: ' . get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine() . ' [' . $error->getCode() . ']');
    stop($error instanceof InputError ? 404 : 500);
});
secureStart();
$me = null;
$page = param($_GET,'page') ?: 'dashboard';
if (!is_file(PRIVATE_DIR . '/config.php')) {
    if (is_file(PRIVATE_DIR . '/install.key')) install();
    stop(404);
}
if ($page === 'install') stop(404);
$db = connect(require PRIVATE_DIR . '/config.php');
if (isset($_SESSION['employee'])) {
    $me = row('SELECT id,name,email,role,active,must_change,session_version,permission_overrides FROM employees WHERE id=?',[$_SESSION['employee']]);
    if (!$me || !$me['active'] || (int)$me['session_version'] !== $_SESSION['version']) {
        $me = null;
        $_SESSION = [];
        session_regenerate_id(true);
        go('login');
    }
}
if (!$me) {
    if ($page !== 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') stop(403);
    if ($page !== 'login') go('login');
    login();
}
if ($page === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') stop(405);
    audit('signed out','account',(int)$me['id']);
    $_SESSION = [];
    session_regenerate_id(true);
    go('login');
}
if ($me['must_change'] && !in_array($page,['password','settings'],true)) go($me['role'] === DATA_ENTRY_ROLE ? 'password' : 'settings');
if (!routeAllowed($page,$_GET)) stop(403);
if ($page === 'login') go(employeeHome());
$writePages = ['settings','password','contact','scan','contact-lifecycle','conference','opportunity','followup','employees','master','backup','meeting','interaction','ai-action','integrations','mail-compose','mail-account','imap-test','reminders'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($page,$writePages,true)) stop(405);
match ($page) {
    'dashboard','login'=>dashboard(),
    'contacts','buyers','suppliers','brokers','archived-contacts'=>contactList($page),
    'contact','scan'=>contactEditor($page),
    'contact-lifecycle'=>contactLifecycle(),
    'card'=>serveCard(),
    'conferences','conference'=>conferences($page),
    'opportunities','opportunity'=>opportunities($page),
    'followups','followup'=>followups($page),
    'master'=>master(),
    'employees'=>employees(),
    'reports'=>reports(),
    'export'=>exportReport(),
    'backup'=>backup(),
    'settings','password'=>settings($page),
    'contact-changes'=>contactChanges(),
    'meetings'=>meetingList(),
    'meeting'=>meetingPage(),
    'meeting-ics'=>meetingIcs(),
    'relationships'=>relationships(),
    'interaction'=>interactionPage(),
    'ai-action'=>aiAction(),
    'integrations'=>integrationSettings(),
    'mail'=>mailList(),
    'mail-compose'=>mailCompose(),
    'mail-account'=>mailAccount(),
    'imap-test'=>imapTest(),
    'reminders'=>remindersPage(),
    'attachment'=>attachmentDownload(),
    default=>stop(404)
};
