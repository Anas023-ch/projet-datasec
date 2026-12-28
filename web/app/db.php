<?php
declare(strict_types=1);
/* PROJET DATASEC - Connexions a la base.
 * Requetes preparees reelles (ATTR_EMULATE_PREPARES = false) : la requete et
 * les donnees partent separement, une entree utilisateur ne devient jamais du SQL.
 *
 * Phase 6 (donnees en transit) : des que app_config.json contient "ssl_ca"
 * (ajoute par scripts/datasec_tls_setup.php), la connexion est chiffree en TLS ET
 * le certificat du serveur est verifie (signe par la CA du projet, nom 127.0.0.1).
 * Si la session n'est pas chiffree, on refuse de continuer (echec ferme).
 *
 * RBAC v2 : db() = compte ds_app (connexion, journaux, boutique) ;
 * db('catalog' | 'finance' | 'audit' | 'admin') = compte MySQL dedie a cette fonction,
 * qui ne lit que ses vues. Plus aucun SET ROLE dans l'application.
 */
require_once __DIR__ . '/config.php';

function db_options(array $config): array
{
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (!empty($config['ssl_ca'])) {
        if (!is_file($config['ssl_ca'])) {
            throw new RuntimeException('Certificat de la CA introuvable.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $config['ssl_ca'];
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true; // refuse un faux serveur
    }
    return $options;
}

function db(string $profile = 'app'): PDO
{
    static $pool = [];
    if (!isset($pool[$profile])) {
        $c = app_config();
        $account = app_account($profile);
        $pdo = new PDO($c['dsn'], $account['username'], $account['password'], db_options($c));
        if (!empty($c['ssl_ca'])) {
            $cipher = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM)[1] ?? '';
            if ($cipher === '') {
                throw new RuntimeException('Connexion a la base non chiffree : refusee.');
            }
        }
        $pool[$profile] = $pdo;
    }
    return $pool[$profile];
}

/** Requete preparee avec le compte ds_app. */
function q(string $sql, array $params = []): PDOStatement
{
    return qp('app', $sql, $params);
}

/** Requete preparee avec le compte d'une fonction (catalog, finance, audit, admin). */
function qp(string $profile, string $sql, array $params = []): PDOStatement
{
    $stmt = db($profile)->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
