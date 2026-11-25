<?php
function install(): never {
    $keyFile = PRIVATE_DIR . '/install.key';
    if (!is_file($keyFile) || file_exists(PRIVATE_DIR . '/config.php')) stop(404);
    $missing = array_filter(['pdo_mysql','fileinfo','mbstring','openssl'], fn($ext) => !extension_loaded($ext));
    $ready = PHP_VERSION_ID >= 80300 && !$missing;
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
        $lock = fopen(PRIVATE_DIR . '/installer.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) stop(500);
        try {
            if (file_exists(PRIVATE_DIR . '/config.php') || !is_file($keyFile)) stop(404);
            $key = trim((string)file_get_contents($keyFile));
            if (strlen($key) < 32 || !hash_equals($key, param($_POST, 'install_key'))) stop(403);
            $config = [
                'host'=>value('host',190,true), 'database'=>value('database',64,true),
                'user'=>value('user',190,true), 'password'=>$_POST['database_password'] ?? ''
            ];
            if (!is_string($config['password'])) throw new InputError('Enter a valid database password.');
            $port = idValue($_POST['port'] ?? 3306);
            if ($port < 1 || $port > 65535) throw new InputError('Enter a valid database port.');
            $config['port'] = $port;
            global $db;
            $db = connect($config);
            if (choice('install_action',['Test connection','Install']) === 'Test connection') {
                noticePage('Database is reachable. Re-enter passwords and choose Install to finish.');
                exit;
            }
            $name = value('name',120,true);
            $email = emailValue('email',true);
            $password = password_hash(passwordInput('new_password'), PASSWORD_DEFAULT);
            if (scalar('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')) {
                throw new InputError('Choose an empty dedicated database. See the deployment guide for recovery after interrupted setup.');
            }
            foreach (explode(';', (string)file_get_contents(PRIVATE_DIR . '/schema.sql')) as $sql) {
                if (trim($sql) !== '') $db->exec($sql);
            }
            atomic(function () use ($name,$email,$password): void {
                $adminId = save('employees',['name'=>$name,'email'=>$email,'password_hash'=>$password,'role'=>'Admin']);
                $catalogue = json_decode(file_get_contents(PRIVATE_DIR . '/catalogue.json'),true,512,JSON_THROW_ON_ERROR);
                foreach ($catalogue as $metal=>$grades) {
                    $metalId = save('metals',['name'=>$metal]);
                    foreach ($grades as $grade) save('grades',['metal_id'=>$metalId,'name'=>$grade]);
                }
                audit('installed','application',null,$adminId);
            });
            migrateModules();
            $oldMask = umask(0077);
            $temporary = PRIVATE_DIR . '/.config-' . bin2hex(random_bytes(10));
            $data = "<?php\nreturn " . var_export($config,true) . ";\n";
            if (file_put_contents($temporary,$data) !== strlen($data) || !rename($temporary,PRIVATE_DIR . '/config.php')) {
                @unlink($temporary);
                throw new InputError('Could not store private configuration. See the deployment guide.');
            }
            umask($oldMask);
            @unlink($keyFile);
            $_SESSION['flash'] = 'Setup complete. Sign in using your administrator account.';
            go('login');
        } catch (InputError $exception) {
            $error = $exception->getMessage();
        } catch (Throwable) {
            $error = 'The database operation failed. Check credentials, privileges and the deployment guide.';
        } finally {
            flock($lock,LOCK_UN);
            fclose($lock);
        }
    }
    setupForm($ready,$missing,$error);
    exit;
}
function noticePage(string $notice): void { setupForm(true,[],$notice,false); }
function setupForm(bool $ready,array $missing,?string $message,bool $error = true): void {
    headPage('Install Global Metals CRM');
    if ($message) notice($message,$error);
    if (!$ready) {
        notice('Requires PHP 8.3 or later and pdo_mysql, fileinfo, mbstring and OpenSSL. Missing: ' . implode(', ',$missing),true);
    } else {
        formStart('install');
        echo '<div class="form-grid">';
        field('install_key','Installation key','','password',true);
        field('host','Database host','localhost','text',true);
        field('port','Database port','3306','text',true);
        field('database','Database name','','text',true);
        field('user','Database username','','text',true);
        field('database_password','Database password','','password');
        field('name','Administrator name','','text',true);
        field('email','Administrator email','','email',true);
        field('new_password','Administrator password','','password',true);
        echo '</div><div class="actions"><button name="install_action" value="Test connection" class="quiet" formnovalidate>Test connection</button><button name="install_action" value="Install">Install</button></div></form>';
    }
    endPage();
}
function login(): never {
    global $me;
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = strtolower(substr(param($_POST,'email'),0,190));
        $password = $_POST['login_password'] ?? '';
        $now = time();
        query('DELETE FROM login_limits WHERE expires<? LIMIT 100',[$now - 3600]);
        $limited = false;
        $user = $email !== '' && filter_var($email,FILTER_VALIDATE_EMAIL) ?
            row('SELECT id,email,password_hash,role,active,must_change,session_version,permission_overrides FROM employees WHERE email=?',[$email]) : [];
        $accountBucket = 'email:' . ($user['email'] ?? $email);
        foreach (['ip:' . ($_SERVER['REMOTE_ADDR'] ?? '')=>30,$accountBucket=>10] as $subject=>$limit) {
            $key = hash('sha256',$subject);
            $attempts = atomic(function () use ($key,$now): int {
                query('INSERT INTO login_limits(bucket,attempts,expires) VALUES (?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(expires<=?,1,attempts+1),expires=IF(expires<=?,?,expires)',[$key,$now+900,$now,$now,$now+900]);
                return (int)scalar('SELECT attempts FROM login_limits WHERE bucket=?',[$key]);
            });
            $limited = $limited || $attempts > $limit;
        }
        if ($limited) stop(429);
        $valid = is_string($password) && strlen($password) <= 72 && !str_contains($password,"\0") &&
            password_verify($password,$user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro0HxHmqQiZ4.YiHdv2F7vJe');
        if ($valid && !empty($user['active'])) {
            audit('signed in','account',(int)$user['id'],(int)$user['id']);
            query('DELETE FROM login_limits WHERE bucket=?',[hash('sha256',$accountBucket)]);
            session_regenerate_id(true);
            $_SESSION = ['employee'=>(int)$user['id'],'version'=>(int)$user['session_version'],'csrf'=>bin2hex(random_bytes(32)),'seen'=>$now,'started'=>$now];
            $me = $user;
            go($user['must_change'] ? ($user['role'] === DATA_ENTRY_ROLE ? 'password' : 'settings') : employeeHome());
        }
        $error = 'The email or password is incorrect.';
    }
    headPage('Sign in');
    showError($error);
    formStart('login');
    field('email','Work email','','email',true);
    field('login_password','Password','','password',true);
    echo '<button>Sign in</button><p class="muted">For password resets, contact your CRM administrator.</p></form>';
    endPage();
    exit;
}
function settings(string $page = 'settings'): void {
    global $me;
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $current = passwordInput('current');
            $new = passwordInput('new_password');
            if ($new !== passwordInput('confirmation')) throw new InputError('The new passwords must match.');
            if ($new === $current) throw new InputError('Choose a different password.');
            $version = atomic(function () use ($me,$current,$new): int {
                $account = row('SELECT * FROM employees WHERE id=? FOR UPDATE',[$me['id']]);
                if (!$account['active'] || (int)$account['session_version'] !== (int)$me['session_version'] || !password_verify($current,$account['password_hash'])) {
                    throw new InputError('The current password is incorrect or your session has changed.');
                }
                $version = (int)$account['session_version'] + 1;
                save('employees',['password_hash'=>password_hash($new,PASSWORD_DEFAULT),'session_version'=>$version,'must_change'=>0],(int)$me['id']);
                audit('changed password','account',(int)$me['id']);
                return $version;
            });
            session_regenerate_id(true);
            $_SESSION['version'] = $version;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['flash'] = 'Password changed.';
            go($page);
        } catch (InputError $exception) { $error = $exception->getMessage(); }
    }
    headPage($page === 'password' ? 'Change password' : 'Settings',$page);
    showError($error);
    if ($me['must_change']) notice('Change your temporary password to continue.');
    formStart($page);
    echo '<h2>Change password</h2>';
    field('current','Current password','','password',true);
    field('new_password','New password','','password',true);
    field('confirmation','Confirm new password','','password',true);
    echo '<button>Change password</button></form>';
    endPage();
}
