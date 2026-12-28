<?php
declare(strict_types=1);
/*
 * PROJET DATASEC - RBAC v2 (2/2) : un compte MySQL par fonction.
 *
 * Probleme corrige : ds_app detenait 5 roles (auth, store, catalog_write, finance, audit).
 * Le PHP ne les activait que "temporairement", mais toute requete executee par ds_app
 * pouvait faire SET ROLE ALL et obtenir tous les droits (modifier les prix, lire l'audit).
 *
 * Correction :
 *   ds_app          -> connexion, journalisation, boutique (roles auth + store uniquement)
 *   ds_app_catalog  -> gestion du catalogue (vue v_catalogue_gestion + ecriture produits, sans DELETE)
 *   ds_app_finance  -> vues v_finance_* uniquement
 *   ds_app_audit    -> vues v_audit_* et v_fraude_* uniquement
 *   ds_app_admin    -> vues v_admin_* uniquement (e-mails masques par la base)
 * Chaque compte : mot de passe aleatoire, TLS obligatoire (REQUIRE SSL), aucun autre role.
 * ds_app perd les roles catalog_write, finance et audit : SET ROLE ALL ne lui donne plus rien de plus.
 *
 * Prerequis : datasec_secure_setup.php, datasec_tls_setup.php + datasec_tls.sql (TLS actif),
 *             les 3 scripts *_grants.sql de la boutique, puis database/datasec_rbac_v2_views.sql.
 * Usage     : php scripts/datasec_rbac_v2_setup.php   (en utilisateur normal ; demande le mot de passe root)
 * Relancable : reutilise les mots de passe deja generes. Aucun secret n'est affiche.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
umask(0077);

const PROFILES = [
    'catalog' => ['user' => 'ds_app_catalog', 'role' => 'ds_v2_catalog_role'],
    'finance' => ['user' => 'ds_app_finance', 'role' => 'ds_v2_finance_role'],
    'audit'   => ['user' => 'ds_app_audit',   'role' => 'ds_v2_audit_role'],
    'admin'   => ['user' => 'ds_app_admin',   'role' => 'ds_v2_admin_role'],
];
const GRANTS = [
    'catalog' => [
        'SELECT ON datasec_ecommerce.v_catalogue_gestion',
        'SELECT (category_id, category_name) ON datasec_ecommerce.categories',
        'SELECT (product_id, sku, stock_quantity) ON datasec_ecommerce.products',
        'INSERT (category_id, sku, product_name, description, unit_price, stock_quantity, is_active) ON datasec_ecommerce.products',
        'UPDATE (category_id, sku, product_name, description, unit_price, stock_quantity, is_active) ON datasec_ecommerce.products',
    ],
    'finance' => [
        'SELECT ON datasec_ecommerce.v_finance_commandes',
        'SELECT ON datasec_ecommerce.v_finance_lignes',
    ],
    'audit' => [
        'SELECT ON datasec_ecommerce.v_audit_evenements',
        'SELECT ON datasec_ecommerce.v_audit_connexions',
        'SELECT ON datasec_ecommerce.v_fraude_alertes',
        'SELECT ON datasec_ecommerce.v_fraude_force_brute',
        'SELECT ON datasec_ecommerce.v_fraude_ip_multi_comptes',
        'SELECT ON datasec_ecommerce.v_fraude_paiements_echoues',
        'SELECT ON datasec_ecommerce.v_fraude_montant_incoherent',
        'SELECT ON datasec_ecommerce.v_fraude_remboursements',
        'SELECT ON datasec_ecommerce.v_fraude_commandes_rafale',
        'SELECT ON datasec_ecommerce.v_fraude_baisse_prix',
        'SELECT ON datasec_ecommerce.v_fraude_actions_nocturnes',
    ],
    'admin' => [
        'SELECT ON datasec_ecommerce.v_admin_comptes',
        'SELECT ON datasec_ecommerce.v_admin_roles',
        'SELECT ON datasec_ecommerce.v_admin_resume',
    ],
];
// Roles que ds_app ne doit plus detenir.
const REVOKE_FROM_DS_APP = ['ds_app_catalog_write_role', 'ds_finance_role', 'ds_audit_role'];

function ok(bool $c, string $m): void { if (!$c) { throw new RuntimeException($m); } }
function isWindows(): bool { return PHP_OS_FAMILY === 'Windows'; }
function q(PDO $db, string $sql, array $args = []): PDOStatement { $s = $db->prepare($sql); $s->execute($args); return $s; }
function savePrivate(string $path, array $value): void {
    ok(!is_link($path), 'Refusing a symlink for a private file.');
    $bytes = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(6));
    ok(file_put_contents($tmp, $bytes, LOCK_EX) === strlen($bytes), 'Could not write private file.');
    chmod($tmp, 0600);
    ok(rename($tmp, $path), 'Could not install private file.');
}
function askSecret(): string {
    if (isWindows()) {
        echo 'MySQL root password (VISIBLE sous Windows): ';
        $v = fgets(STDIN); ok($v !== false, 'No password read.'); return rtrim($v, "\r\n");
    }
    $state = shell_exec('stty -g 2>/dev/null');
    if (!is_string($state) || trim($state) === '') {       // pas de terminal (ex. VM avec sudo)
        echo 'MySQL root password: '; $v = fgets(STDIN); ok($v !== false, 'No password read.'); return rtrim($v, "\r\n");
    }
    echo 'MySQL root password (hidden): ';
    system('stty -echo');
    try { $v = fgets(STDIN); } finally { system('stty ' . escapeshellarg(trim($state))); echo "\n"; }
    ok($v !== false, 'No password read.');
    return rtrim($v, "\r\n");
}
function tlsOptions(array $config): array {
    return [PDO::MYSQL_ATTR_SSL_CA => $config['ssl_ca'], PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true];
}
/** Execute une requete qui DOIT etre refusee par MySQL (code 1142, 1143, 1227, 1356...). */
function mustBeDenied(PDO $db, string $sql): bool {
    try { $db->exec($sql); return false; }
    catch (PDOException $e) { return in_array((int)($e->errorInfo[1] ?? 0), [1142, 1143, 1227, 1356, 1370, 1044], true); }
}

$results = [];
$pass = function (string $label) use (&$results): void { $results[] = $label; echo "PASS: $label\n"; };

try {
    ok(extension_loaded('pdo_mysql'), 'PDO MySQL required.');
    $home = getenv(isWindows() ? 'USERPROFILE' : 'HOME');
    ok(is_string($home) && $home !== '', 'HOME/USERPROFILE unavailable.');
    $configPath = $home . DIRECTORY_SEPARATOR . 'datasec_private' . DIRECTORY_SEPARATOR . 'app_config.json';
    ok(is_file($configPath), 'app_config.json missing: run datasec_secure_setup.php first.');
    $config = json_decode((string)file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
    ok(($config['username'] ?? '') === 'ds_app', 'Unexpected app configuration.');
    ok(!empty($config['ssl_ca']) && is_file($config['ssl_ca']), 'TLS not configured: run datasec_tls_setup.php and datasec_tls.sql first.');

    // Connexion DBA : DATASEC_ROOT_DSN si defini ; sinon Windows = TCP + TLS, macOS = socket de Ghali.
    $rootDsn = getenv('DATASEC_ROOT_DSN') ?: (isWindows()
        ? 'mysql:host=127.0.0.1;port=3306;dbname=datasec_ecommerce;charset=utf8mb4'
        : 'mysql:unix_socket=/tmp/mysql.sock;dbname=datasec_ecommerce;charset=utf8mb4');
    $rootOpts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
    if (str_contains($rootDsn, 'host=')) { $rootOpts += tlsOptions($config); }
    $rootPassword = askSecret();
    $root = new PDO($rootDsn, 'root', $rootPassword, $rootOpts);
    unset($rootPassword);

    // Les vues doivent exister (datasec_rbac_v2_views.sql).
    $views = q($root, "SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA='datasec_ecommerce' AND TABLE_NAME LIKE 'v\\_%'")->fetchColumn();
    ok((int)$views >= 17, 'Views missing: run database/datasec_rbac_v2_views.sql first.');

    // 1. Roles et comptes par fonction.
    $accounts = $config['accounts'] ?? [];
    foreach (PROFILES as $profile => $p) {
        $root->exec("CREATE ROLE IF NOT EXISTS '{$p['role']}'@'localhost'");
        foreach (GRANTS[$profile] as $grant) {
            $root->exec("GRANT $grant TO '{$p['role']}'@'localhost'");
        }
        $password = $accounts[$profile]['password'] ?? bin2hex(random_bytes(24));
        $quoted = $root->quote($password);
        $exists = (int)q($root, 'SELECT COUNT(*) FROM mysql.user WHERE user = ? AND host = ?', [$p['user'], 'localhost'])->fetchColumn();
        if ($exists === 0) {
            $root->exec("CREATE USER '{$p['user']}'@'localhost' IDENTIFIED BY $quoted REQUIRE SSL");
        } else {
            $root->exec("ALTER USER '{$p['user']}'@'localhost' IDENTIFIED BY $quoted REQUIRE SSL");
        }
        $root->exec("GRANT '{$p['role']}'@'localhost' TO '{$p['user']}'@'localhost'");
        $root->exec("SET DEFAULT ROLE ALL TO '{$p['user']}'@'localhost'");
        $accounts[$profile] = ['username' => $p['user'], 'password' => $password];
    }

    // 2. ds_app ne garde que l'authentification et la boutique.
    $granted = q($root, "SELECT FROM_USER FROM mysql.role_edges WHERE TO_USER = 'ds_app' AND TO_HOST = 'localhost'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (REVOKE_FROM_DS_APP as $role) {
        if (in_array($role, $granted, true)) {
            $root->exec("REVOKE '$role'@'localhost' FROM 'ds_app'@'localhost'");
        }
    }
    $keep = array_values(array_intersect(['ds_app_auth_role', 'ds_app_store_role'], $granted));
    ok(in_array('ds_app_auth_role', $keep, true), 'ds_app_auth_role missing on ds_app.');
    $root->exec('SET DEFAULT ROLE ' . implode(', ', array_map(fn($r) => "'$r'@'localhost'", $keep)) . " TO 'ds_app'@'localhost'");

    // 3. Configuration privee (jamais dans le depot).
    $config['accounts'] = $accounts;
    savePrivate($configPath, $config);
    echo "Private configuration updated: accounts catalog, finance, audit, admin.\n\n";

    // 4. Autotests : chaque compte, en TLS verifie, ne fait que ce qui est prevu.
    $base = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false] + tlsOptions($config);
    $connect = fn(string $u, string $pw) => new PDO($config['dsn'], $u, $pw, $base);

    $app = $connect('ds_app', $config['password']);
    $app->exec('SET ROLE ALL');
    $roles = (string)$app->query('SELECT CURRENT_ROLE()')->fetchColumn();
    ok(!str_contains($roles, 'catalog_write') && !str_contains($roles, 'finance') && !str_contains($roles, 'audit_role'), 'ds_app still holds extra roles.');
    ok(mustBeDenied($app, 'UPDATE products SET unit_price = unit_price WHERE 1 = 0'), 'ds_app can still change prices.');
    ok(mustBeDenied($app, 'SELECT COUNT(*) FROM v_audit_evenements'), 'ds_app can read audit views.');
    $pass('ds_app: SET ROLE ALL no longer grants price changes or audit access.');

    $cat = $connect('ds_app_catalog', $accounts['catalog']['password']);
    ok((int)$cat->query('SELECT COUNT(*) FROM v_catalogue_gestion')->fetchColumn() > 0, 'catalog cannot read its view.');
    $cat->beginTransaction();
    $pid = (int)$cat->query('SELECT product_id FROM products ORDER BY product_id LIMIT 1 FOR UPDATE')->fetchColumn();
    q($cat, 'UPDATE products SET stock_quantity = stock_quantity WHERE product_id = ?', [$pid]);
    $cat->rollBack();
    ok(mustBeDenied($cat, 'SELECT COUNT(*) FROM orders'), 'catalog can read orders.');
    ok(mustBeDenied($cat, 'DELETE FROM products WHERE 1 = 0'), 'catalog can delete products.');
    ok(mustBeDenied($cat, 'SELECT password_hash FROM users LIMIT 1'), 'catalog can read password hashes.');
    $cat->exec('SET ROLE ALL');
    ok(mustBeDenied($cat, 'SELECT COUNT(*) FROM v_finance_commandes'), 'catalog reaches finance after SET ROLE ALL.');
    $pass('ds_app_catalog: reads/updates products only; no orders, no DELETE, no users, nothing more after SET ROLE ALL.');

    $fin = $connect('ds_app_finance', $accounts['finance']['password']);
    $fin->query('SELECT COUNT(*) FROM v_finance_commandes')->fetchColumn();
    $fin->query('SELECT COUNT(*) FROM v_finance_lignes')->fetchColumn();
    ok(mustBeDenied($fin, 'SELECT COUNT(*) FROM orders'), 'finance reads the orders table directly.');
    ok(mustBeDenied($fin, 'SELECT COUNT(*) FROM users'), 'finance reads users.');
    ok(mustBeDenied($fin, 'UPDATE payments SET status = status WHERE 1 = 0'), 'finance can update payments.');
    $pass('ds_app_finance: finance views only; no tables, no personal data, read-only.');

    $aud = $connect('ds_app_audit', $accounts['audit']['password']);
    $aud->query('SELECT COUNT(*) FROM v_audit_evenements')->fetchColumn();
    $aud->query('SELECT COUNT(*) FROM v_fraude_alertes')->fetchColumn();
    ok(mustBeDenied($aud, 'SELECT COUNT(*) FROM audit_logs'), 'audit reads the table directly.');
    ok(mustBeDenied($aud, 'DELETE FROM audit_logs WHERE 1 = 0'), 'audit can delete logs.');
    ok(mustBeDenied($aud, 'SELECT COUNT(*) FROM v_finance_commandes'), 'audit reads finance.');
    $pass('ds_app_audit: audit and fraud views only; cannot delete or alter logs.');

    $adm = $connect('ds_app_admin', $accounts['admin']['password']);
    $masked = (string)$adm->query('SELECT email_masque FROM v_admin_comptes LIMIT 1')->fetchColumn();
    ok(str_contains($masked, '***@'), 'admin view does not mask e-mails.');
    ok(mustBeDenied($adm, 'SELECT password_hash FROM users LIMIT 1'), 'admin reads password hashes.');
    ok(mustBeDenied($adm, 'UPDATE users SET is_active = is_active WHERE 1 = 0'), 'admin can modify users.');
    $pass('ds_app_admin: masked account view only; no hashes, no modification.');

    foreach (PROFILES as $profile => $p) {
        try {
            new PDO($config['dsn'], $p['user'], $accounts[$profile]['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            throw new RuntimeException("{$p['user']} accepted without TLS.");
        } catch (PDOException $e) { /* refus attendu */ }
    }
    $pass('all four accounts are refused without TLS.');

    echo "\nRESULT: RBAC_V2_PASS\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'RESULT: RBAC_V2_FAIL (' . get_class($e) . '): ' . $e->getMessage() . "\n");
    exit(1);
}
