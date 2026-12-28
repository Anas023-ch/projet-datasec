<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';

start_secure_session();
// Deconnexion uniquement en POST avec jeton CSRF : un lien piege ne peut pas deconnecter.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_csrf($_POST['csrf'] ?? null)) {
    logout();
}
header('Location: login.php');
exit;
