<?php
declare(strict_types=1);
/* PROJET DATASEC - CLI-only secure demo data and limited PHP account.
 * Run with XAMPP PHP from Terminal, never through Apache.
 * Secrets are generated on the user's Mac, outside htdocs, and never printed.
 * Re-running reuses secrets and existing demo users/orders; it does not reset them.
 * The ds_app account currently supports authentication, catalog reads and logging.
 * Checkout/profile mutations and customer ownership checks belong to the next app stage.
 * Compatible macOS (socket Unix, comme chez Ghali) ET Windows (TCP 127.0.0.1:3306,
 * dossier prive sous %USERPROFILE%). Sous Windows, lancer depuis l'Invite de commandes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
umask(0077);

function requireOk(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
function savePrivate(string $path, array $value): void {
    requireOk(!is_link($path), 'Refusing a symlink for a private file.');
    $bytes = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    $temp = $path.'.tmp.'.bin2hex(random_bytes(6));
    requireOk(file_put_contents($temp, $bytes, LOCK_EX) === strlen($bytes), 'Could not write private file.');
    chmod($temp, 0600);
    requireOk(rename($temp, $path), 'Could not install private file.');
}
function readPrivate(string $path): array {
    requireOk(!is_link($path), 'Refusing a private-file symlink.');
    requireOk(chmod($path, 0600), 'Cannot protect private file.');
    return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}
function isWindows(): bool {
    return PHP_OS_FAMILY === 'Windows';
}
function askSecret(): string {
    if (isWindows()) {
        // Windows n'a pas stty : la saisie reste visible. Verifier que personne ne regarde l'ecran.
        echo 'MySQL root password (VISIBLE sous Windows): ';
        $value = fgets(STDIN);
        requireOk($value !== false, 'No password read.');
        return rtrim($value, "\r\n");
    }
    $state = shell_exec('stty -g 2>/dev/null');
    requireOk(is_string($state) && trim($state) !== '', 'Run directly in an interactive Terminal.');
    echo 'MySQL root password (hidden): ';
    system('stty -echo', $code);
    requireOk($code === 0, 'Cannot hide terminal input.');
    try { $value = fgets(STDIN); }
    finally { system('stty '.escapeshellarg(trim($state))); echo "\n"; }
    requireOk($value !== false, 'No password read.');
    return rtrim($value, "\r\n");
}
function encryptField(string $plain, string $key, string $context): string {
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
    requireOk($cipher !== false && strlen($tag) === 16, 'Encryption failed.');
    return json_encode(['v'=>1,'iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ct'=>base64_encode($cipher)], JSON_THROW_ON_ERROR);
}
function decryptField(string $packed, string $key, string $context): string {
    $e = json_decode($packed, true, 512, JSON_THROW_ON_ERROR);
    requireOk(($e['v'] ?? null) === 1, 'Unknown encryption version.');
    $iv = base64_decode($e['iv'], true); $tag = base64_decode($e['tag'], true); $ct = base64_decode($e['ct'], true);
    requireOk($iv !== false && strlen($iv) === 12 && $tag !== false && strlen($tag) === 16 && $ct !== false, 'Invalid envelope.');
    $plain = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context);
    requireOk($plain !== false, 'Authentication/decryption failed.');
    return $plain;
}
function run(PDO $db, string $sql, array $args = []): PDOStatement {
    $s = $db->prepare($sql); $s->execute($args); return $s;
}

$db = null;
try {
    requireOk(extension_loaded('pdo_mysql') && extension_loaded('openssl'), 'PDO MySQL and OpenSSL required.');
    requireOk(in_array('aes-256-gcm', openssl_get_cipher_methods(), true), 'AES-256-GCM unavailable.');
    $home = getenv(isWindows() ? 'USERPROFILE' : 'HOME'); requireOk(is_string($home) && $home !== '', 'HOME/USERPROFILE unavailable.');
    $private = $home.'/datasec_private';
    requireOk(!is_link($private), 'Refusing symlink private directory.');
    if (!is_dir($private)) { requireOk(mkdir($private, 0700), 'Cannot create private directory.'); }
    requireOk(chmod($private, 0700), 'Cannot protect private directory.');
    $dsn = isWindows()
        ? 'mysql:host=127.0.0.1;port=3306;dbname=datasec_ecommerce;charset=utf8mb4'
        : 'mysql:unix_socket=/tmp/mysql.sock;dbname=datasec_ecommerce;charset=utf8mb4';
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false];
    $rootOptions = $options;
    // Phase 6 : avec require_secure_transport=ON, une connexion TCP (Windows) doit etre en TLS.
    $earlyConfig = is_file($private.'/app_config.json') ? readPrivate($private.'/app_config.json') : [];
    if (isWindows() && !empty($earlyConfig['ssl_ca']) && is_file($earlyConfig['ssl_ca'])) {
        $rootOptions += [PDO::MYSQL_ATTR_SSL_CA=>$earlyConfig['ssl_ca'], PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=>true];
    }
    $rootPassword = askSecret();
    $db = new PDO($dsn, 'root', $rootPassword, $rootOptions); unset($rootPassword);
    if (isWindows()) {
        // Verifier qu'on parle bien a MySQL 8+ et pas au MariaDB de XAMPP.
        $version = (string)$db->query('SELECT VERSION()')->fetchColumn();
        requireOk(stripos($version, 'mariadb') === false && version_compare($version, '8.0.18', '>='), 'MySQL 8 required (MariaDB/XAMPP detected): stop.');
    } else {
        requireOk($db->query('SELECT @@datadir')->fetchColumn() === '/usr/local/mysql/data/', 'Wrong MySQL instance: stop.');
    }

    $configPath = $private.'/app_config.json';
    $existing = (int)run($db, "SELECT COUNT(*) FROM mysql.user WHERE user='ds_app' AND host='localhost'")->fetchColumn();
    if (file_exists($configPath)) { $config = readPrivate($configPath); }
    else {
        requireOk($existing === 0, 'ds_app exists but its private config is missing. Stop; do not reset it automatically.');
        $config = ['dsn'=>$dsn,'username'=>'ds_app','password'=>bin2hex(random_bytes(24)), 'key_file'=>$private.'/encryption_key_v1.json'];
        savePrivate($configPath, $config);
    }
    // Phase 6 : apres datasec_tls_setup.php, l'application passe en TCP 127.0.0.1 + TLS verifie.
    $tcpDsn = 'mysql:host=127.0.0.1;port=3306;dbname=datasec_ecommerce;charset=utf8mb4';
    $tlsEnabled = !empty($config['ssl_ca']);
    requireOk((($config['dsn'] ?? '') === $dsn || ($tlsEnabled && ($config['dsn'] ?? '') === $tcpDsn)) && ($config['username'] ?? '') === 'ds_app', 'Unexpected app configuration.');
    $appOptions = $options;
    if ($tlsEnabled) {
        requireOk(is_file($config['ssl_ca']), 'Configured CA certificate missing.');
        $appOptions += [PDO::MYSQL_ATTR_SSL_CA=>$config['ssl_ca'], PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=>true];
    }
    if (!$existing) {
        $db->exec("CREATE USER 'ds_app'@'localhost' IDENTIFIED BY ".$db->quote($config['password']));
    }
    $db->exec("CREATE ROLE IF NOT EXISTS 'ds_app_auth_role'@'localhost'");
    $db->exec("GRANT SELECT (user_id,role_id,full_name,email,password_hash,is_active) ON datasec_ecommerce.users TO 'ds_app_auth_role'@'localhost'");
    foreach (['roles','categories','products'] as $table) {
        $db->exec("GRANT SELECT ON datasec_ecommerce.$table TO 'ds_app_auth_role'@'localhost'");
    }
    $db->exec("GRANT INSERT (user_id,attempted_email,ip_address,success,failure_reason) ON datasec_ecommerce.login_attempts TO 'ds_app_auth_role'@'localhost'");
    $db->exec("GRANT INSERT (actor_user_id,db_account,action,resource_type,resource_id,outcome,ip_address,details) ON datasec_ecommerce.audit_logs TO 'ds_app_auth_role'@'localhost'");
    $db->exec("GRANT 'ds_app_auth_role'@'localhost' TO 'ds_app'@'localhost'");
    $db->exec("SET DEFAULT ROLE 'ds_app_auth_role'@'localhost' TO 'ds_app'@'localhost'");
    $app = new PDO($config['dsn'], $config['username'], $config['password'], $appOptions);
    requireOk($app->query('SELECT CURRENT_USER()')->fetchColumn() === 'ds_app@localhost', 'App identity mismatch.');
    echo "PASS: PHP connects as ds_app (not root).\n";

    $keyPath = $private.'/encryption_key_v1.json';
    if (file_exists($keyPath)) { $keyRecord = readPrivate($keyPath); }
    else {
        $encryptedCount = (int)$db->query('SELECT (SELECT COUNT(*) FROM users WHERE phone_ciphertext IS NOT NULL)+(SELECT COUNT(*) FROM customer_addresses)+(SELECT COUNT(*) FROM orders)')->fetchColumn();
        requireOk($encryptedCount === 0, 'Encrypted records exist but key is missing. Restore the key instead of generating a replacement.');
        $keyRecord = ['version'=>1,'key_base64'=>base64_encode(random_bytes(32))]; savePrivate($keyPath, $keyRecord);
    }
    $key = base64_decode($keyRecord['key_base64'], true);
    requireOk($key !== false && strlen($key) === 32 && $keyRecord['version'] === 1, 'Invalid encryption key.');
    $users = [
      ['admin.demo@example.invalid','Admin Demo','admin'],
      ['catalog.demo@example.invalid','Catalogue Demo','catalog_manager'],
      ['finance.demo@example.invalid','Finance Demo','accountant'],
      ['audit.demo@example.invalid','Audit Demo','auditor'],
      ['client.a@example.invalid','Client Demo A','customer'],
      ['client.b@example.invalid','Client Demo B','customer']
    ];
    $demoPath = $private.'/demo_accounts.json';
    $demo = file_exists($demoPath) ? readPrivate($demoPath) : [];
    foreach ($users as [$email,$name,$role]) {
        if (!isset($demo[$email])) {
            $already = run($db,'SELECT COUNT(*) FROM users WHERE email=?',[$email])->fetchColumn();
            requireOk((int)$already === 0, 'Existing demo user has no saved password; stop rather than reset it.');
            $demo[$email] = ['role'=>$role,'password'=>bin2hex(random_bytes(12))];
        }
    }
    savePrivate($demoPath, $demo);
    $algorithm = in_array('argon2id', password_algos(), true) ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $hashOptions = $algorithm === PASSWORD_BCRYPT ? ['cost'=>12] : ['memory_cost'=>65536,'time_cost'=>3,'threads'=>1];
    $db->beginTransaction();
    $ids = [];
    foreach ($users as [$email,$name,$role]) {
        $roleId = run($db,'SELECT role_id FROM roles WHERE role_name=?',[$role])->fetchColumn();
        requireOk($roleId !== false, 'Required application role missing.');
        $row = run($db,'SELECT user_id,role_id,password_hash FROM users WHERE email=?',[$email])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $hash = password_hash($demo[$email]['password'], $algorithm, $hashOptions);
            run($db,'INSERT INTO users(role_id,full_name,email,password_hash) VALUES(?,?,?,?)',[$roleId,$name,$email,$hash]);
            $id = (int)$db->lastInsertId();
            $phone = encryptField('DEMO-PHONE-NOT-REAL', $key, "users:$id:phone:v1");
            run($db,'UPDATE users SET phone_ciphertext=? WHERE user_id=?',[$phone,$id]);
        } else {
            requireOk(password_verify($demo[$email]['password'],$row['password_hash']) && (int)$row['role_id']===(int)$roleId, 'Existing demo user does not match saved credentials.');
            $id = (int)$row['user_id'];
        }
        $ids[$email] = $id;
    }
    foreach (['client.a@example.invalid','client.b@example.invalid'] as $index=>$email) {
        $id = $ids[$email];
        $addressPlain = json_encode(['recipient'=>'Client Demo '.($index===0?'A':'B'),'address'=>'ADRESSE FICTIVE - NON LIVRABLE','city'=>'Ville Demo','country'=>'MA'], JSON_THROW_ON_ERROR);
        if (!(int)run($db,"SELECT COUNT(*) FROM customer_addresses WHERE user_id=? AND label='Demo'",[$id])->fetchColumn()) {
            run($db,'INSERT INTO customer_addresses(user_id,label,address_ciphertext) VALUES(?,?,?)',[$id,'Demo',encryptField($addressPlain,$key,"addresses:$id:v1")]);
        }
        $reference = 'DEMO-ORDER-'.($index+1);
        if (!(int)run($db,'SELECT COUNT(*) FROM orders WHERE order_reference=?',[$reference])->fetchColumn()) {
            run($db,'INSERT INTO orders(order_reference,customer_id,status,shipping_fee,shipping_address_ciphertext) VALUES(?,?,?,?,?)',[$reference,$id,'confirmed',30.00,encryptField($addressPlain,$key,"shipping:$reference:v1")]);
            $orderId = (int)$db->lastInsertId();
            $sku = $index===0 ? 'DS-MOU-001' : 'DS-KEY-001'; $qty = $index===0 ? 2 : 1;
            $p = run($db,'SELECT product_id,unit_price FROM products WHERE sku=? FOR UPDATE',[$sku])->fetch(PDO::FETCH_ASSOC);
            requireOk($p !== false, 'Required product missing.');
            $update = run($db,'UPDATE products SET stock_quantity=stock_quantity-? WHERE product_id=? AND stock_quantity>=?',[$qty,$p['product_id'],$qty]);
            requireOk($update->rowCount()===1,'Insufficient demo stock.');
            run($db,'INSERT INTO order_items(order_id,product_id,quantity,unit_price) VALUES(?,?,?,?)',[$orderId,$p['product_id'],$qty,$p['unit_price']]);
            run($db,"INSERT INTO payments(order_id,payment_reference,amount,payment_method,status,paid_at) SELECT order_id,?,(SELECT SUM(line_total) FROM order_items WHERE order_id=?)+shipping_fee,'card_simulated','succeeded',CURRENT_TIMESTAMP FROM orders WHERE order_id=?",['DEMO-PAY-'.($index+1),$orderId,$orderId]);
        }
    }
    run($db,"INSERT INTO audit_logs(actor_user_id,db_account,action,resource_type,outcome,details) VALUES(NULL,CURRENT_USER(),'secure_demo_setup','database','success',?)",[json_encode(['source'=>'CLI setup','data'=>'synthetic'],JSON_THROW_ON_ERROR)]);
    $db->commit();

    foreach ($users as [$email,$name,$role]) {
        $u = run($db,'SELECT user_id,password_hash,phone_ciphertext FROM users WHERE email=?',[$email])->fetch(PDO::FETCH_ASSOC);
        requireOk(password_verify($demo[$email]['password'],$u['password_hash']), 'Password verification failed.');
        requireOk(!password_verify('deliberately-wrong-password',$u['password_hash']), 'Wrong password unexpectedly accepted.');
        requireOk(decryptField($u['phone_ciphertext'],$key,'users:'.$u['user_id'].':phone:v1') === 'DEMO-PHONE-NOT-REAL', 'Phone encryption round trip failed.');
    }
    echo "PASS: six demo password hashes verified; wrong passwords rejected.\n";
    echo "PASS: six encrypted demo phones decrypted successfully.\n";
    $one = run($db,'SELECT user_id,address_ciphertext FROM customer_addresses WHERE user_id=? AND label=?',[$ids['client.a@example.invalid'],'Demo'])->fetch(PDO::FETCH_ASSOC);
    $plain = decryptField($one['address_ciphertext'],$key,'addresses:'.$one['user_id'].':v1');
    requireOk(str_contains($plain,'NON LIVRABLE'), 'Address decryption check failed.');
    $tampered = json_decode($one['address_ciphertext'],true,512,JSON_THROW_ON_ERROR);
    $tag = base64_decode($tampered['tag'],true); $tag[0] = chr(ord($tag[0]) ^ 1); $tampered['tag'] = base64_encode($tag);
    $rejected = false;
    try { decryptField(json_encode($tampered,JSON_THROW_ON_ERROR),$key,'addresses:'.$one['user_id'].':v1'); }
    catch (RuntimeException $e) { $rejected=true; }
    requireOk($rejected, 'Tampered ciphertext not rejected.');
    echo "PASS: address encryption verified; altered authentication tag rejected.\n";

    // Test the limited app identity, not the root setup connection.
    $auth = run($app,'SELECT user_id,password_hash,is_active FROM users WHERE email=?',['client.a@example.invalid'])->fetch(PDO::FETCH_ASSOC);
    requireOk($auth && password_verify($demo['client.a@example.invalid']['password'],$auth['password_hash']), 'App auth query failed.');
    run($app,'INSERT INTO login_attempts(user_id,attempted_email,ip_address,success,failure_reason) VALUES(?,?,?,?,?)',[$auth['user_id'],'client.a@example.invalid','127.0.0.1',1,null]);
    $wrongAccepted = password_verify('deliberately-wrong-password',$auth['password_hash']);
    requireOk(!$wrongAccepted, 'Wrong password accepted in app authentication check.');
    run($app,'INSERT INTO login_attempts(user_id,attempted_email,ip_address,success,failure_reason) VALUES(?,?,?,?,?)',[$auth['user_id'],'client.a@example.invalid','127.0.0.1',0,'demo_wrong_password']);
    run($app,"INSERT INTO audit_logs(actor_user_id,db_account,action,resource_type,resource_id,outcome,details) VALUES(?,CURRENT_USER(),'demo_login_check','users',?,'success',?)",[$auth['user_id'],(string)$auth['user_id'],json_encode(['source'=>'CLI test','checks'=>['valid_password','invalid_password']],JSON_THROW_ON_ERROR)]);
    echo "PASS: controlled login checks recorded through the limited app account.\n";
    $denied=0;
    foreach (['SELECT phone_ciphertext FROM users LIMIT 0','DELETE FROM users WHERE 1=0','UPDATE users SET role_id=role_id WHERE 1=0'] as $sql) {
        try { $app->exec($sql); }
        catch (PDOException $e) { if (in_array((int)($e->errorInfo[1]??0),[1142,1143],true)) {$denied++;} else {throw $e;} }
    }
    requireOk($denied===3, 'Application account has unexpected privileges.');
    echo "PASS: app can read authentication fields; cannot read encrypted phones, delete users or change roles.\n";
    echo 'Hash algorithm: '.($algorithm===PASSWORD_BCRYPT?'bcrypt cost 12':'Argon2id')."\n";
    foreach (['users','customer_addresses','orders','order_items','payments','audit_logs'] as $table) {
        echo $table.': '.$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()." rows\n";
    }
    echo "RESULT: SECURE_SETUP_PASS\n";
    echo "Private files: $private (do not share or commit).\n";
    echo "Back up the encryption key separately from SQL backups; keep both protected.\n";
    echo "No web login/session system is implemented by this CLI setup.\n";
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) { $db->rollBack(); }
    // Do not print SQL or bound parameters (which may contain secrets).
    if ($e instanceof PDOException) {
        fwrite(STDERR,'ERROR: database operation failed; SQLSTATE '.$e->getCode().', MySQL '.($e->errorInfo[1]??'unknown').".\n");
    } else { fwrite(STDERR,'ERROR: '.$e->getMessage()."\n"); }
    fwrite(STDERR,"Stop and share only this error. Existing secrets were preserved.\n");
    exit(1);
}
