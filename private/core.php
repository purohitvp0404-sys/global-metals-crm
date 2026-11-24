<?php
declare(strict_types=1);

const PRIVATE_DIR = __DIR__;
const STATUSES = ['New','Contacted','Negotiation','Active','On Hold','Closed'];
const CARD_LIMIT = 4 * 1024 * 1024;

date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');

final class InputError extends RuntimeException {}
function stop(int $status): never {
    http_response_code($status);
    exit(match ($status) {
        403 => 'Access denied.', 404 => 'Record unavailable.',
        405 => 'Method unavailable.', 429 => 'Too many attempts. Try again later.',
        default => 'The request could not be completed.'
    });
}
function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function param(array $input, string $key): string {
    $raw = $input[$key] ?? null;
    return is_string($raw) && preg_match('//u',$raw) ? trim($raw) : '';
}
function value(string $key, int $max = 255, bool $required = false): string {
    $value = param($_POST, $key);
    if (($required && $value === '') || (is_string($_POST[$key] ?? null) && !mb_check_encoding($_POST[$key], 'UTF-8')) || mb_strlen($value) > $max) {
        throw new InputError('Check the value for ' . str_replace('_', ' ', $key) . '.');
    }
    return $value;
}
function choice(string $key, array $allowed): string {
    $value = value($key);
    if (!in_array($value, $allowed, true)) throw new InputError('Choose a valid ' . str_replace('_', ' ', $key) . '.');
    return $value;
}
function emailValue(string $key, bool $required = false): string {
    $value = strtolower(value($key, 190, $required));
    if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) throw new InputError('Enter a valid email address.');
    return $value;
}
function validDay(string $value): bool {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value) || $value < '1000-01-01') return false;
    [$year,$month,$day] = array_map('intval',explode('-',$value));
    return checkdate($month,$day,$year);
}
function day(string $key, bool $required = true): string {
    $value = value($key, 10, $required);
    if (!$required && $value === '') return '';
    if (!validDay($value)) throw new InputError('Choose a valid date.');
    return $value;
}
function idValue(mixed $id): int {
    return filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]) ?: 0;
}
function url(string $page, array $params = []): string {
    return 'index.php?' . http_build_query(['page'=>$page] + $params);
}
function go(string $page, array $params = []): never {
    header('Location: ' . url($page, $params), true, 303);
    exit;
}
function connect(array $config): PDO {
    if (!preg_match('/^[a-zA-Z0-9._-]+$/D', $config['host']) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $config['database'])) {
        throw new InputError('Enter a valid database host and name.');
    }
    $port = $config['port'] ?? 3306;
    $db = new PDO(
        "mysql:host={$config['host']};port=" . (int)$port . ";dbname={$config['database']};charset=utf8mb4",
        $config['user'], $config['password'],
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
    );
    $db->exec("SET SESSION group_concat_max_len=1048576");
    $db->exec("SET time_zone = '+05:30'");
    return $db;
}
function query(string $sql, array $params = []): PDOStatement {
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}
function rows(string $sql, array $params = []): array { return query($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): array { return query($sql, $params)->fetch() ?: []; }
function scalar(string $sql, array $params = []): mixed { return query($sql, $params)->fetchColumn(); }
function record(string $table, int $id): array {
    return row("SELECT * FROM $table WHERE id=?", [$id]) ?: throw new InputError('The selected record is unavailable.');
}
function save(string $table, array $data, int $id = 0): int {
    global $db;
    $columns = array_keys($data);
    if ($id) {
        $assignments = implode(',', array_map(fn($column) => "$column=?", $columns));
        query("UPDATE $table SET $assignments WHERE id=?", [...array_values($data), $id]);
        return $id;
    }
    $fields = implode(',', $columns);
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    query("INSERT INTO $table ($fields) VALUES ($placeholders)", array_values($data));
    return (int)$db->lastInsertId();
}
function atomic(callable $operation): mixed {
    global $db;
    $db->beginTransaction();
    try {
        $result = $operation();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
function audit(string $event, string $entity, ?int $id = null, ?int $actor = null): void {
    global $me;
    save('audit_log', ['employee_id'=>$actor ?? ($me['id'] ?? null),'event'=>$event,'entity'=>$entity,'entity_id'=>$id]);
}
function admin(): void {
    global $me;
    if (($me['role'] ?? '') !== 'Admin') stop(403);
}
function csrf(): string {
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function passwordInput(string $key): string {
    $password = $_POST[$key] ?? '';
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InputError('Use a password between 12 and 72 bytes.');
    }
    return $password;
}
function secureStart(): void {
    $local = PHP_SAPI === 'cli-server' && getenv('GM_LOCAL_TEST') === '1' &&
        in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (!$https && !$local) {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') stop(403);
        $host = getenv('GM_HTTPS_HOST') ?: 'crm.globemet.com';
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/iD',$host)) stop(500);
        $page = param($_GET,'page');
        $destination = $page === 'install' ? '/index.php?page=install' : '/index.php';
        header('Location: https://' . $host . $destination, true, 302);
        exit;
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    if ($https) header('Strict-Transport-Security: max-age=31536000');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; img-src 'self' blob:; connect-src 'self'; worker-src 'self' blob:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('GMCRM');
    session_set_cookie_params(['secure'=>$https,'httponly'=>true,'samesite'=>'Lax','path'=>'/']);
    $sessionDirectory = PRIVATE_DIR . '/sessions';
    if (!is_dir($sessionDirectory) && !@mkdir($sessionDirectory,0700) && !is_dir($sessionDirectory)) stop(500);
    session_save_path($sessionDirectory);
    if (!session_start()) stop(500);
    header_remove('X-Powered-By');
    if (isset($_SESSION['seen']) && (time() - $_SESSION['seen'] > 1800 || time() - ($_SESSION['started'] ?? 0) > 43200)) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
    $_SESSION['started'] ??= time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','POST'], true)) stop(405);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], param($_POST, 'csrf'))) stop(403);
}
function csvCell(mixed $value): string {
    $text = (string)$value;
    return preg_match('/^(?:[\p{Z}\p{C}]*[=+\-@＝＋－＠]|[\t\r\n])/u', $text) ? "'" . $text : $text;
}
