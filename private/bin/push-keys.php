<?php
if (PHP_SAPI !== 'cli' || $argc !== 2 || !filter_var($argv[1],FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR,"Usage: php push-keys.php operator-email\n");
    exit(1);
}
require dirname(__DIR__) . '/vendor/autoload.php';
$path = dirname(__DIR__) . '/push-config.php';
umask(0077);
$out = @fopen($path,'x');
if (!$out) { fwrite(STDERR,"Push configuration already exists or cannot be written.\n"); exit(1); }
try {
    $configuration = ['subject'=>'mailto:' . $argv[1]] + Minishlink\WebPush\VAPID::createVapidKeys();
    fwrite($out,'<?php return ' . var_export($configuration,true) . ';' . PHP_EOL);
} catch (Throwable $exception) {
    fclose($out);
    unlink($path);
    throw $exception;
}
fclose($out);
echo "Private VAPID configuration saved.\n";
