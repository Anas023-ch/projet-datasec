<?php
declare(strict_types=1);
/*
 * PROJET DATASEC - Phase 6 : preuve que les donnees en transit sont protegees.
 * A lancer en utilisateur normal apres datasec_tls.sql :
 *     php scripts/datasec_tls_check.php
 * Trois tests avec le compte de l'application (ds_app) :
 *   1. connexion TLS avec verification du certificat      -> doit REUSSIR (affiche version + chiffrement)
 *   2. connexion SANS TLS, avec le bon mot de passe        -> doit etre REFUSEE par MySQL (REQUIRE SSL)
 *   3. connexion TLS en faisant confiance a une autre CA   -> doit etre REFUSEE par PHP (faux serveur)
 * Aucun mot de passe n'est affiche.
 */

function isWindows(): bool { return PHP_OS_FAMILY === 'Windows'; }
function line(string $status, string $text): void { echo str_pad($status, 6) . $text . "\n"; }

$home = getenv(isWindows() ? 'USERPROFILE' : 'HOME');
$configPath = $home . DIRECTORY_SEPARATOR . 'datasec_private' . DIRECTORY_SEPARATOR . 'app_config.json';
if (!is_file($configPath)) { fwrite(STDERR, "ERROR: app_config.json missing.\n"); exit(1); }
$c = json_decode((string)file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
if (empty($c['ssl_ca'])) { fwrite(STDERR, "ERROR: run datasec_tls_setup.php first.\n"); exit(1); }

$base = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$failures = 0;
echo "Connexion : {$c['username']} -> " . preg_replace('/;dbname=.*/', '', $c['dsn']) . "\n\n";

// 1. TLS + verification stricte.
try {
    $pdo = new PDO($c['dsn'], $c['username'], $c['password'], $base + [
        PDO::MYSQL_ATTR_SSL_CA => $c['ssl_ca'],
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
    ]);
    $s = $pdo->query("SHOW SESSION STATUS WHERE Variable_name IN ('Ssl_version','Ssl_cipher')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $user = $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    if (($s['Ssl_cipher'] ?? '') !== '') {
        line('PASS', "1. connexion chiffree et certificat verifie : {$s['Ssl_version']} / {$s['Ssl_cipher']} (compte $user)");
    } else {
        line('FAIL', '1. connexion etablie mais NON chiffree'); $failures++;
    }
} catch (PDOException $e) {
    line('FAIL', '1. connexion TLS impossible : ' . $e->getMessage()); $failures++;
}

// 2. Sans TLS : MySQL doit refuser ds_app (REQUIRE SSL / require_secure_transport).
try {
    new PDO($c['dsn'], $c['username'], $c['password'], $base);
    line('FAIL', '2. connexion EN CLAIR acceptee : TLS non impose !'); $failures++;
} catch (PDOException $e) {
    line('PASS', '2. connexion en clair refusee par MySQL : ' . ($e->errorInfo[1] ?? '') . ' ' . preg_replace('/^SQLSTATE\[\w+\] \[\d+\] /', '', $e->getMessage()));
}

// 3. Mauvaise CA : PHP doit refuser un serveur qu'il ne peut pas authentifier.
$fakeCaPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'datasec_fake_ca_' . bin2hex(random_bytes(4)) . '.pem';
$cnf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'datasec_fake_' . bin2hex(random_bytes(4)) . '.cnf';
file_put_contents($cnf, "[ req ]\ndistinguished_name = dn\n[ dn ]\n[ v3_ca ]\nbasicConstraints = critical, CA:TRUE\n");
$opt = ['config' => $cnf, 'digest_alg' => 'sha256', 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
$k = openssl_pkey_new($opt);
$x = openssl_csr_sign(openssl_csr_new(['commonName' => 'Fake CA'], $k, $opt), null, $k, 1, $opt + ['x509_extensions' => 'v3_ca']);
openssl_x509_export($x, $fakePem);
file_put_contents($fakeCaPath, $fakePem);
try {
    new PDO($c['dsn'], $c['username'], $c['password'], $base + [
        PDO::MYSQL_ATTR_SSL_CA => $fakeCaPath,
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
    ]);
    line('FAIL', '3. serveur accepte avec une CA qui ne l\'a pas signe !'); $failures++;
} catch (PDOException $e) {
    line('PASS', '3. serveur non signe par la CA attendue : connexion refusee par PHP');
} finally {
    @unlink($fakeCaPath);
    @unlink($cnf);
}

echo "\n" . ($failures === 0 ? 'RESULT: TLS_CHECK_PASS' : "RESULT: TLS_CHECK_FAIL ($failures)") . "\n";
exit($failures === 0 ? 0 : 1);
