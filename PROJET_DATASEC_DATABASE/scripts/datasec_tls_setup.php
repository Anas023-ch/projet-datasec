<?php
declare(strict_types=1);
/*
 * PROJET DATASEC - Phase 6 (donnees en transit) : certificats TLS du projet.
 *
 * Probleme : par defaut, PHP parle a MySQL EN CLAIR (requetes, e-mails, hachages
 * visibles avec Wireshark). Les certificats auto-generes par MySQL ne portent pas
 * le nom 127.0.0.1, donc PHP ne peut pas verifier qu'il parle au bon serveur.
 *
 * Ce script (a lancer en utilisateur normal, PAS en root/administrateur) :
 *  1. cree une petite autorite de certification (CA) propre au projet ;
 *  2. cree un certificat serveur MySQL valable pour 127.0.0.1 et localhost, signe par cette CA ;
 *  3. met a jour app_config.json : connexion TCP 127.0.0.1 + chemin de la CA (verification stricte).
 * Uniquement l'extension PHP openssl : fonctionne sous Windows, macOS et Linux sans outil externe.
 *
 * Fichiers produits dans ~/datasec_private/tls/ (Windows : %USERPROFILE%\datasec_private\tls\) :
 *   ca-cert.pem      certificat de la CA (public, utilise par PHP)  -> a copier dans le datadir sous le nom ca.pem
 *   ca-key.pem       cle privee de la CA (SECRETE, ne quitte jamais ce dossier)
 *   server-cert.pem  certificat du serveur MySQL  -> a copier dans le datadir sous le nom server-cert.pem
 *   server-key.pem   cle privee du serveur MySQL  -> a copier dans le datadir sous le nom server-key.pem
 * Usage : php scripts/datasec_tls_setup.php            (cree, ou reutilise si deja present)
 *         php scripts/datasec_tls_setup.php --renew    (regenere le certificat serveur, garde la CA)
 *         php scripts/datasec_tls_setup.php --renew --days=N   (duree choisie, 1 a 365 jours)
 */

const CA_DAYS     = 730;  // 2 ans
const SERVER_DAYS = 30;   // 1 mois : duree courte = une cle volee ne sert pas longtemps (renouveler avec --renew)
const TCP_DSN     = 'mysql:host=127.0.0.1;port=3306;dbname=datasec_ecommerce;charset=utf8mb4';

function fail(string $message): never {
    fwrite(STDERR, "ERROR: $message\n");
    exit(1);
}
function ok(bool $condition, string $message): void {
    if (!$condition) { fail($message); }
}
function isWindows(): bool {
    return PHP_OS_FAMILY === 'Windows';
}
function writePrivate(string $path, string $bytes): void {
    $old = umask(0077);
    $tmp = $path . '.tmp';
    ok(file_put_contents($tmp, $bytes, LOCK_EX) === strlen($bytes), "Cannot write $path");
    chmod($tmp, 0600);
    ok(rename($tmp, $path), "Cannot finalize $path");
    umask($old);
}
function opensslErrors(): string {
    $all = [];
    while (($e = openssl_error_string()) !== false) { $all[] = $e; }
    return implode(' | ', $all);
}

ok(extension_loaded('openssl'), 'PHP openssl extension required.');
ok(PHP_SAPI === 'cli', 'Run from the command line.');
$renew = in_array('--renew', $argv, true);
$serverDays = SERVER_DAYS;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--days=')) {
        $serverDays = (int)substr($arg, 7);
        ok($serverDays >= 1 && $serverDays <= 365, '--days must be between 1 and 365.');
    }
}

$home = getenv(isWindows() ? 'USERPROFILE' : 'HOME');
ok(is_string($home) && $home !== '', 'HOME/USERPROFILE unavailable.');
$private = $home . DIRECTORY_SEPARATOR . 'datasec_private';
$configPath = $private . DIRECTORY_SEPARATOR . 'app_config.json';
ok(is_file($configPath), 'app_config.json missing: run datasec_secure_setup.php first.');
$tls = $private . DIRECTORY_SEPARATOR . 'tls';
ok(!is_link($tls), 'Refusing symlink TLS directory.');
if (!is_dir($tls)) { ok(mkdir($tls, 0700), 'Cannot create TLS directory.'); }
chmod($tls, 0700);

// Configuration OpenSSL minimale, ecrite a cote : evite les soucis d'openssl.cnf introuvable (XAMPP).
$cnfPath = $tls . DIRECTORY_SEPARATOR . 'openssl_datasec.cnf';
$cnf = <<<CNF
[ req ]
distinguished_name = dn
prompt             = no
[ dn ]
CN = DataSec Project CA
[ v3_ca ]
basicConstraints       = critical, CA:TRUE, pathlen:0
keyUsage               = critical, keyCertSign, cRLSign
subjectKeyIdentifier   = hash
[ v3_server ]
basicConstraints       = critical, CA:FALSE
keyUsage               = critical, digitalSignature, keyEncipherment
extendedKeyUsage       = serverAuth
subjectKeyIdentifier   = hash
authorityKeyIdentifier = keyid
subjectAltName         = IP:127.0.0.1, DNS:localhost
CNF;
file_put_contents($cnfPath, $cnf . "\n");
$base = ['config' => $cnfPath, 'digest_alg' => 'sha256'];
$keySpec = $base + ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];

$caCertPath = $tls . DIRECTORY_SEPARATOR . 'ca-cert.pem';
$caKeyPath  = $tls . DIRECTORY_SEPARATOR . 'ca-key.pem';
$srvCertPath = $tls . DIRECTORY_SEPARATOR . 'server-cert.pem';
$srvKeyPath  = $tls . DIRECTORY_SEPARATOR . 'server-key.pem';

// 1. CA du projet (creee une seule fois).
if (is_file($caCertPath) && is_file($caKeyPath)) {
    $caCert = (string)file_get_contents($caCertPath);
    $caKey = openssl_pkey_get_private((string)file_get_contents($caKeyPath));
    ok($caKey !== false, 'Existing CA key unreadable.');
    echo "CA: existing project CA reused.\n";
} else {
    $caKey = openssl_pkey_new($keySpec);
    ok($caKey !== false, 'CA key generation failed: ' . opensslErrors());
    $caCsr = openssl_csr_new(['commonName' => 'DataSec Project CA', 'organizationName' => 'UIR DataSec Group 8'], $caKey, $base);
    ok($caCsr !== false, 'CA request failed: ' . opensslErrors());
    $caX509 = openssl_csr_sign($caCsr, null, $caKey, CA_DAYS, $base + ['x509_extensions' => 'v3_ca'], random_int(1, PHP_INT_MAX));
    ok($caX509 !== false, 'CA signing failed: ' . opensslErrors());
    ok(openssl_x509_export($caX509, $caCert) && openssl_pkey_export($caKey, $caKeyPem, null, $base), 'CA export failed.');
    writePrivate($caKeyPath, $caKeyPem);
    file_put_contents($caCertPath, $caCert);
    echo "CA: project CA created (valid " . CA_DAYS . " days).\n";
}

// 2. Certificat serveur MySQL pour 127.0.0.1 / localhost.
if (!$renew && is_file($srvCertPath) && is_file($srvKeyPath)) {
    echo "SERVER: existing server certificate reused (use --renew to replace it).\n";
} else {
    $srvKey = openssl_pkey_new($keySpec);
    ok($srvKey !== false, 'Server key generation failed: ' . opensslErrors());
    $srvCsr = openssl_csr_new(['commonName' => '127.0.0.1', 'organizationName' => 'UIR DataSec Group 8'], $srvKey, $base);
    ok($srvCsr !== false, 'Server request failed: ' . opensslErrors());
    $srvX509 = openssl_csr_sign($srvCsr, $caCert, $caKey, $serverDays, $base + ['x509_extensions' => 'v3_server'], random_int(1, PHP_INT_MAX));
    ok($srvX509 !== false, 'Server signing failed: ' . opensslErrors());
    ok(openssl_x509_export($srvX509, $srvCert) && openssl_pkey_export($srvKey, $srvKeyPem, null, $base), 'Server export failed.');
    writePrivate($srvKeyPath, $srvKeyPem);
    file_put_contents($srvCertPath, $srvCert);
    echo "SERVER: certificate for 127.0.0.1 and localhost created (valid " . $serverDays . " days).\n";
}

// 3. Verifications : signature par la CA, nom, usage serveur.
$caPub = openssl_pkey_get_public($caCert);
$srv = (string)file_get_contents($srvCertPath);
ok($caPub !== false && openssl_x509_verify($srv, $caPub) === 1, 'Server certificate is NOT signed by the project CA.');
$info = openssl_x509_parse($srv);
ok(str_contains($info['extensions']['subjectAltName'] ?? '', 'IP Address:127.0.0.1'), 'Server certificate does not name 127.0.0.1.');
ok(openssl_x509_check_private_key($srv, (string)file_get_contents($srvKeyPath)), 'Server key does not match certificate.');
echo "PASS: server certificate signed by project CA, names 127.0.0.1, key matches.\n";
$daysLeft = (int)floor(($info['validTo_time_t'] - time()) / 86400);
echo 'Server certificate expires: ' . date('Y-m-d', $info['validTo_time_t']) . " ($daysLeft days left)\n";
if ($daysLeft < 7) {
    echo "WARNING: certificate expires soon: run with --renew, then copy server-cert.pem and server-key.pem again.\n";
}

// 4. Configuration de l'application : TCP + verification stricte du certificat.
$config = json_decode((string)file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
ok(($config['username'] ?? '') === 'ds_app', 'Unexpected app configuration.');
$config['dsn'] = TCP_DSN;          // TLS impossible sur socket Unix avec PHP : TCP obligatoire
$config['ssl_ca'] = $caCertPath;   // PHP refusera tout serveur non signe par la CA du projet
writePrivate($configPath, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo "PASS: app_config.json now uses TCP 127.0.0.1 with strict certificate verification.\n";

echo "\nNEXT (administrator step): copy into the MySQL data directory, replacing the files of the same name\n";
echo "(keep a backup of the originals first):\n";
echo "  $caCertPath  -> ca.pem\n";
echo "  $srvCertPath -> server-cert.pem\n";
echo "  $srvKeyPath  -> server-key.pem\n";
echo "Then, as MySQL root: mysql -u root -p < database/datasec_tls.sql\n";
echo "Never copy ca-key.pem anywhere and never commit the tls folder.\n";
