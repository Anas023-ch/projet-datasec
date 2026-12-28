<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';

start_secure_session();
if (current_user() !== null) {
    header('Location: dashboard.php');
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!check_csrf($_POST['csrf'] ?? null)) {
            $error = 'Session expiree, rechargez la page.';
        } else {
            $error = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            if ($error === null) {
                header('Location: dashboard.php');
                exit;
            }
        }
    } catch (Throwable $e) {
        // Gestion d'erreur securisee : rien de technique n'est montre a l'utilisateur.
        error_log('DATASEC login error: ' . get_class($e));
        $error = 'Service momentanement indisponible.';
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title>Connexion · DataSec Shop</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/polish.css?v=2">
</head>
<body class="login-body">
  <div class="login-layout">
    <section class="login-showcase" aria-label="Présentation de DataSec Shop">
      <a class="brand brand-white" href="login.php"><span class="brand-mark" aria-hidden="true">D</span><span>DataSec <strong>Shop</strong></span></a>
      <div class="login-showcase-content">
        <div class="hero-chip">PROJET DATA SECURITY</div>
        <h1>Votre boutique.<br><em>En toute confiance.</em></h1>
        <p>Une application E-Commerce conçue pour mettre la protection des données au premier plan.</p>
        <div class="showcase-features"><span>✓ Authentification sécurisée</span><span>✓ Accès adaptés aux rôles</span><span>✓ Données protégées</span></div>
        <div class="showcase-visual" aria-hidden="true">
          <div class="showcase-visual-top"><span>APERÇU DU PROJET</span><span>● Espace démo</span></div>
          <div class="showcase-visual-grid">
            <div class="showcase-visual-item"><strong>05</strong><small>Profils d'accès</small></div>
            <div class="showcase-visual-item"><strong>SQL</strong><small>Données structurées</small></div>
            <div class="showcase-visual-item"><strong>PHP</strong><small>Application web</small></div>
          </div>
        </div>
      </div>
      <div class="showcase-footer">Démo pédagogique · Aucun paiement réel</div>
    </section>
    <main class="login-main">
      <div class="login-card">
        <div class="login-mobile-brand"><span class="brand-mark" aria-hidden="true">D</span> DataSec Shop</div>
        <div class="eyebrow">ESPACE MEMBRE</div>
        <h2>Ravi de vous revoir</h2>
        <p class="muted login-intro">Connectez-vous pour accéder à votre espace sécurisé.</p>
        <?php if ($error !== null): ?><div class="alert alert-error" role="alert"><?= h($error) ?></div><?php endif; ?>
        <form method="post" action="login.php" autocomplete="off" class="login-form">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <div class="field">
            <label for="email">Adresse e-mail</label>
            <input id="email" name="email" type="email" placeholder="nom@exemple.com" maxlength="254" autocomplete="username" required autofocus>
          </div>
          <div class="field">
            <label for="password">Mot de passe</label>
            <input id="password" name="password" type="password" placeholder="Votre mot de passe" maxlength="1024" autocomplete="current-password" required>
          </div>
          <button type="submit" class="btn btn-primary login-submit">Se connecter <span aria-hidden="true">→</span></button>
        </form>
        <div class="login-footnote"><span aria-hidden="true">🔒</span> Accès réservé aux utilisateurs autorisés</div>
        <div class="login-trustline"><span class="security-dot" aria-hidden="true"></span><span>Environnement pédagogique · Paiements simulés</span></div>
      </div>
    </main>
  </div>
</body>
</html>
