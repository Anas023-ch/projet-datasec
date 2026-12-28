<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/catalog.php';

$user = require_login();
$section = ROLE_HOME[$user['role']] ?? 'Espace utilisateur';
$summary = null;
try {
    $summary = catalog_summary();
} catch (Throwable $e) {
    error_log('DATASEC dashboard catalogue summary error: ' . get_class($e));
}

$roleDescriptions = [
    'admin' => 'Votre espace de supervision de la boutique.',
    'catalog_manager' => 'Votre espace de gestion du catalogue et des stocks.',
    'accountant' => 'Votre espace de suivi financier des commandes fictives.',
    'auditor' => 'Votre espace de vérification des activités de sécurité.',
    'customer' => 'Bienvenue dans votre espace client.',
];
page_start($user, $section, 'dashboard');
?>
<div class="section-heading">
  <div>
    <div class="eyebrow">TABLEAU DE BORD</div>
    <h1>Bonjour, <?= h((string)$user['full_name']) ?> 👋</h1>
    <p class="muted"><?= h($roleDescriptions[$user['role']] ?? 'Votre espace sécurisé.') ?></p>
  </div>
  <span class="role-pill"><?= h((string)$user['role']) ?></span>
</div>
<section class="welcome-banner">
  <div>
    <div class="banner-eyebrow">DATASEC SHOP</div>
    <h2>Votre boutique, vos données protégées.</h2>
    <p>Découvrez le catalogue connecté à MySQL. Vos permissions sont vérifiées côté serveur.</p>
    <a href="catalogue.php" class="btn btn-white">Voir les produits <span aria-hidden="true">→</span></a>
  </div>
  <div class="banner-art" aria-hidden="true">◈</div>
</section>
<div class="stat-grid">
  <div class="stat-card">
    <div class="stat-label">Produits actifs</div>
    <div class="stat-value"><?= $summary !== null ? number_format((int)$summary['total_products'], 0, ',', ' ') : '—' ?></div>
    <div class="stat-caption">Catalogue MySQL</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Unités en stock</div>
    <div class="stat-value"><?= $summary !== null ? number_format((int)$summary['total_stock'], 0, ',', ' ') : '—' ?></div>
    <div class="stat-caption">Produits actifs uniquement</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Session</div>
    <div class="stat-value stat-value-sm">Active</div>
    <div class="stat-caption">Expiration après <?= (int)(SESSION_IDLE_SECONDS / 60) ?> min d'inactivité</div>
  </div>
</div>
<section class="panel next-panel">
  <div>
    <div class="eyebrow">FONCTIONNALITÉS</div>
    <h2>Votre espace <?= h($section) ?></h2>
    <p class="muted"><?= $user['role'] === 'customer' ? 'Consultez les produits, préparez un panier puis créez une commande fictive en toute sécurité.' : ($user['role'] === 'catalog_manager' ? 'Ajoutez des articles, ajustez les stocks et archivez les produits tout en conservant les traces de gestion.' : ($user['role'] === 'accountant' ? 'Consultez les commandes et paiements fictifs en lecture seule.' : ($user['role'] === 'auditor' ? 'Examinez les journaux et les tentatives de connexion en lecture seule.' : 'Supervisez les comptes et leurs rôles applicatifs en lecture seule.'))) ?></p>
  </div>
  <?php if ($user['role'] === 'customer'): ?>
    <div class="dashboard-actions"><a href="cart.php" class="btn btn-primary">Mon panier →</a><a href="my_orders.php" class="btn btn-light">Mes commandes</a></div>
  <?php elseif ($user['role'] === 'catalog_manager'): ?>
    <div class="dashboard-actions"><a href="manage_products.php" class="btn btn-primary">Gérer les produits →</a><a href="catalogue.php" class="btn btn-light">Voir le catalogue</a></div>
  <?php elseif ($user['role'] === 'accountant'): ?>
    <div class="dashboard-actions"><a href="finance.php" class="btn btn-primary">Suivi financier →</a></div>
  <?php elseif ($user['role'] === 'auditor'): ?>
    <div class="dashboard-actions"><a href="audit.php" class="btn btn-primary">Consulter les journaux →</a></div>
  <?php elseif ($user['role'] === 'admin'): ?>
    <div class="dashboard-actions"><a href="admin.php" class="btn btn-primary">Superviser les comptes →</a><a href="catalogue.php" class="btn btn-light">Voir le catalogue</a></div>
  <?php else: ?><a href="catalogue.php" class="btn btn-primary">Ouvrir le catalogue →</a><?php endif; ?>
</section>
<?php page_end(); ?>
