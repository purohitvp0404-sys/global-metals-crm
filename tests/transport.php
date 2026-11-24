<?php
if (PHP_SAPI !== 'cli' || $argc !== 3) exit(1);
$private = $argv[1];
require $private . '/core.php';
require $private . '/modules.php';
require $private . '/assist.php';
require $private . '/mail.php';
$db = connect(require PRIVATE_DIR . '/config.php');
$draft = record('mail_drafts',(int)$argv[2]);
$me = record('employees',(int)$draft['employee_id']);
$_SESSION = [];
$account = row('SELECT * FROM mail_accounts WHERE employee_id=?',[$draft['employee_id']]);
if ($account['secret'] === 'Synthetic-Only-Not-Live') throw new RuntimeException('Plaintext credential');
$delivered = false;
sendApprovedMail((int)$draft['id'],function ($mailer) use (&$delivered) {
    if ($mailer->Host !== 'smtp.hostinger.com' || $mailer->Port !== 465 || $mailer->SMTPSecure !== 'ssl' ||
        $mailer->Password !== 'Synthetic-Only-Not-Live' || count($mailer->getAttachments()) !== 1 || count($mailer->getToAddresses()) !== 1) {
        throw new RuntimeException('Unexpected message or transport');
    }
    $delivered = true;
});
if (!$delivered || record('mail_drafts',(int)$draft['id'])['state'] !== 'Sent') throw new RuntimeException('Delivery state was not stored.');
try { sendApprovedMail((int)$draft['id'],function () { throw new RuntimeException('Transport must not run again'); }); }
catch (InputError) { echo "PASS: encrypted mailbox, PHPMailer preparation, mocked send and duplicate claim rejection.\n"; exit; }
throw new RuntimeException('Repeated send was accepted.');

