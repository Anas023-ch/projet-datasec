<?php
declare(strict_types=1);
/* PROJET DATASEC - Configuration de l'application web.
 * Les secrets (mot de passe de ds_app) ne sont PAS dans le code : ils sont lus
 * dans le fichier prive cree par scripts/datasec_secure_setup.php,
 * en dehors du dossier web public.
 * Chemin : variable d'environnement DATASEC_CONFIG, sinon ~/datasec_private/app_config.json
 * (Windows : %USERPROFILE%\datasec_private\app_config.json)
 */

const LOGIN_MAX_FAILURES_PER_EMAIL = 5;   // echecs autorises par compte...
const LOGIN_MAX_FAILURES_PER_IP    = 20;  // ...et par adresse IP...
const LOGIN_WINDOW_MINUTES         = 15;  // ...sur cette fenetre glissante
const SESSION_IDLE_SECONDS         = 900;   // deconnexion apres 15 min d'inactivite
const SESSION_ABSOLUTE_SECONDS     = 28800; // duree maximale d'une session : 8 h

// Page d'accueil de chaque role applicatif (table roles).
const ROLE_HOME = [
    'admin'           => 'Administration',
    'catalog_manager' => 'Gestion du catalogue',
    'accountant'      => 'Finance',
    'auditor'         => 'Audit de securite',
    'customer'        => 'Mon compte client',
];

function app_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    $path = getenv('DATASEC_CONFIG');
    if (!is_string($path) || $path === '') {
        // HOME sous macOS/Linux, USERPROFILE sous Windows.
        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');
        if (!is_string($home) || $home === '') {
            throw new RuntimeException('Configuration introuvable (HOME absent).');
        }
        $path = $home . '/datasec_private/app_config.json';
    }
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Fichier de configuration prive introuvable.');
    }
    $data = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    foreach (['dsn', 'username', 'password'] as $key) {
        if (!isset($data[$key]) || !is_string($data[$key])) {
            throw new RuntimeException('Configuration privee incomplete.');
        }
    }
    if ($data['username'] !== 'ds_app') {
        throw new RuntimeException('L\'application doit se connecter avec ds_app, jamais root.');
    }
    return $config = $data;
}

/* RBAC v2 : un compte MySQL par fonction (cree par scripts/datasec_rbac_v2_setup.php).
 *   app     -> ds_app          (connexion, journaux, boutique)
 *   catalog -> ds_app_catalog  (gestion du catalogue)
 *   finance -> ds_app_finance  (vues finances)
 *   audit   -> ds_app_audit    (vues audit + fraude)
 *   admin   -> ds_app_admin    (vues administration)
 * Le profil est choisi par le code serveur, jamais par l'utilisateur.
 */
const DB_PROFILES = ['app', 'catalog', 'finance', 'audit', 'admin'];

/** @return array{username: string, password: string} */
function app_account(string $profile): array
{
    if (!in_array($profile, DB_PROFILES, true)) {
        throw new InvalidArgumentException('Profil de connexion inconnu.');
    }
    $c = app_config();
    if ($profile === 'app') {
        return ['username' => $c['username'], 'password' => $c['password']];
    }
    $a = $c['accounts'][$profile] ?? null;
    if (!is_array($a) || !is_string($a['username'] ?? null) || !is_string($a['password'] ?? null)) {
        throw new RuntimeException('Compte "' . $profile . '" absent : lancer scripts/datasec_rbac_v2_setup.php.');
    }
    if ($a['username'] !== 'ds_app_' . $profile) {
        throw new RuntimeException('Configuration du compte "' . $profile . '" inattendue.');
    }
    return ['username' => $a['username'], 'password' => $a['password']];
}
