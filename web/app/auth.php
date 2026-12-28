<?php
declare(strict_types=1);
/* PROJET DATASEC - Phase 3 : authentification securisee.
 *  - mots de passe verifies avec password_verify() (hachages Argon2id/bcrypt) ;
 *  - message d'erreur unique (on ne revele pas si l'e-mail existe) ;
 *  - blocage apres trop d'echecs (par compte et par IP), sans meme tester le mot de passe ;
 *  - session durcie : cookie HttpOnly + SameSite, nouvel identifiant apres connexion,
 *    expiration par inactivite et duree maximale ;
 *  - chaque tentative est enregistree dans login_attempts et audit_logs.
 */
require_once __DIR__ . '/db.php';

// Hachage factice : quand l'e-mail n'existe pas, on fait quand meme un password_verify
// pour que le temps de reponse ne revele pas si le compte existe.
// (hachage d'une valeur aleatoire jetee : aucun mot de passe ne lui correspond)
const DUMMY_HASH = '$argon2id$v=19$m=65536,t=3,p=1$dE0weTdwNjBOS0VLUGNWag$iWdJsd+q7+GV0CIDQDk3bNAIdsRIXwqseOZO19lB708';

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');   // refuse un identifiant de session invente
    ini_set('session.use_only_cookies', '1');  // jamais d'identifiant dans l'URL
    session_name('DATASECSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,   // true des que le site passe en HTTPS (Phase 6)
        'httponly' => true,     // inaccessible au JavaScript
        'samesite' => 'Strict',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(?string $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function audit(?int $userId, string $action, string $resourceType, ?string $resourceId, string $outcome, array $details = []): void
{
    q(
        'INSERT INTO audit_logs (actor_user_id, db_account, action, resource_type, resource_id, outcome, ip_address, details)
         VALUES (?, CURRENT_USER(), ?, ?, ?, ?, ?, ?)',
        [$userId, $action, $resourceType, $resourceId, $outcome, client_ip(), json_encode($details, JSON_THROW_ON_ERROR)]
    );
}

function record_attempt(?int $userId, string $email, bool $success, ?string $reason): void
{
    q(
        'INSERT INTO login_attempts (user_id, attempted_email, ip_address, success, failure_reason) VALUES (?, ?, ?, ?, ?)',
        [$userId, $email, client_ip(), $success ? 1 : 0, $reason]
    );
}

function is_locked(string $email): bool
{
    $window = LOGIN_WINDOW_MINUTES;
    $byEmail = (int)q(
        "SELECT COUNT(*) FROM login_attempts
         WHERE attempted_email = ? AND success = 0 AND attempted_at > NOW(6) - INTERVAL $window MINUTE",
        [$email]
    )->fetchColumn();
    $byIp = (int)q(
        "SELECT COUNT(*) FROM login_attempts
         WHERE ip_address = ? AND success = 0 AND attempted_at > NOW(6) - INTERVAL $window MINUTE",
        [client_ip()]
    )->fetchColumn();
    return $byEmail >= LOGIN_MAX_FAILURES_PER_EMAIL || $byIp >= LOGIN_MAX_FAILURES_PER_IP;
}

/**
 * Tente une connexion. Renvoie null si elle reussit, sinon le message a afficher.
 */
function attempt_login(string $email, string $password): ?string
{
    $generic = 'E-mail ou mot de passe incorrect.';
    $email = strtolower(trim($email));

    // Validation cote serveur avant tout acces a la base.
    if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $password === '' || strlen($password) > 1024) {
        return $generic;
    }

    if (is_locked($email)) {
        record_attempt(null, $email, false, 'locked');
        audit(null, 'login', 'users', null, 'denied', ['reason' => 'locked', 'email' => $email]);
        return 'Trop de tentatives echouees. Reessayez dans ' . LOGIN_WINDOW_MINUTES . ' minutes.';
    }

    $user = q(
        'SELECT u.user_id, u.full_name, u.password_hash, u.is_active, r.role_name
         FROM users u JOIN roles r ON r.role_id = u.role_id
         WHERE u.email = ?',
        [$email]
    )->fetch();

    if (!$user) {
        password_verify($password, DUMMY_HASH); // meme duree que pour un vrai compte
        record_attempt(null, $email, false, 'unknown_user');
        audit(null, 'login', 'users', null, 'failure', ['reason' => 'unknown_user', 'email' => $email]);
        return $generic;
    }

    $userId = (int)$user['user_id'];
    if (!password_verify($password, $user['password_hash'])) {
        record_attempt($userId, $email, false, 'wrong_password');
        audit($userId, 'login', 'users', (string)$userId, 'failure', ['reason' => 'wrong_password']);
        return $generic;
    }
    if ((int)$user['is_active'] !== 1) {
        record_attempt($userId, $email, false, 'inactive');
        audit($userId, 'login', 'users', (string)$userId, 'denied', ['reason' => 'inactive']);
        return $generic;
    }

    // Succes : nouvel identifiant de session (contre la fixation de session).
    session_regenerate_id(true);
    $now = time();
    $_SESSION = [
        'user_id'    => $userId,
        'full_name'  => $user['full_name'],
        'role'       => $user['role_name'],
        'login_at'   => $now,
        'last_seen'  => $now,
        'csrf'       => bin2hex(random_bytes(32)),
    ];
    record_attempt($userId, $email, true, null);
    audit($userId, 'login', 'users', (string)$userId, 'success', ['role' => $user['role_name']]);
    return null;
}

function logout(): void
{
    if (isset($_SESSION['user_id'])) {
        audit((int)$_SESSION['user_id'], 'logout', 'users', (string)$_SESSION['user_id'], 'success');
    }
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $p['path'],
        'secure'   => $p['secure'],
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_destroy();
}

/** Renvoie l'utilisateur connecte, ou null si pas de session valide. */
function current_user(): ?array
{
    if (!isset($_SESSION['user_id'], $_SESSION['last_seen'], $_SESSION['login_at'])) {
        return null;
    }
    $now = time();
    if ($now - $_SESSION['last_seen'] > SESSION_IDLE_SECONDS
        || $now - $_SESSION['login_at'] > SESSION_ABSOLUTE_SECONDS) {
        audit((int)$_SESSION['user_id'], 'session_expired', 'users', (string)$_SESSION['user_id'], 'success');
        logout();
        return null;
    }
    $_SESSION['last_seen'] = $now;
    return $_SESSION;
}

/** A appeler en haut de chaque page protegee. $roles vide = tout utilisateur connecte. */
function require_login(array $roles = []): array
{
    start_secure_session();
    $user = current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    if ($roles !== [] && !in_array($user['role'], $roles, true)) {
        audit((int)$user['user_id'], 'access_page', 'page', basename($_SERVER['SCRIPT_NAME'] ?? ''), 'denied', ['role' => $user['role']]);
        http_response_code(403);
        exit('Acces refuse.');
    }
    return $user;
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
