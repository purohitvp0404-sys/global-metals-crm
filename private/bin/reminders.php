<?php
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/core.php';
require PRIVATE_DIR . '/reminders.php';
$db = connect(require PRIVATE_DIR . '/config.php');
$created = createReminderEvents();
sendPendingReminders();
echo 'Reminder events created: ' . $created . PHP_EOL;
