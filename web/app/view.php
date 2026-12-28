<?php
declare(strict_types=1);
/* Mise en page partagee du frontend. Aucun secret ni acces BD ici. */
require_once __DIR__ . '/auth.php';

/** Icônes SVG statiques pour la navigation (aucun appel externe). */
function ds_nav_icon(string $name): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.4"/><rect x="14" y="3" width="7" height="7" rx="1.4"/><rect x="14" y="14" width="7" height="7" rx="1.4"/><rect x="3" y="14" width="7" height="7" rx="1.4"/>',
        'catalogue' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
        'manager' => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="m3.5 8 8.5 4.3L20.5 8M12 12v9"/>',
        'finance' => '<path d="M3 3v18h18"/><path d="m7 16 5-5 3 3 5-7"/>',
        'audit' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h4"/>',
        'admin' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'cart' => '<circle cx="9" cy="20" r="1"/><circle cx="19" cy="20" r="1"/><path d="M2 3h2l2.7 12.5h12.7l2-9.5H5"/>',
        'orders' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3.5h6M8 9h8M8 13h8M8 17h5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    ];
    $path = $paths[$name] ?? $paths['dashboard'];
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

function page_start(array $user, string $title, string $activePage = ''): void
{
    $name = h((string)($user['full_name'] ?? 'Utilisateur'));
    $role = h((string)($user['role'] ?? ''));
    $titleSafe = h($title);
    $dashboardActive = $activePage === 'dashboard' ? ' is-active' : '';
    $catalogueActive = $activePage === 'catalogue' ? ' is-active' : '';
    $csrf = h(csrf_token());
    $customer = ($user['role'] ?? '') === 'customer';
    $manager = ($user['role'] ?? '') === 'catalog_manager';
    $accountant = ($user['role'] ?? '') === 'accountant';
    $auditor = ($user['role'] ?? '') === 'auditor';
    $admin = ($user['role'] ?? '') === 'admin';
    $adminActive = $activePage === 'admin' ? ' is-active' : '';
    $financeActive = $activePage === 'finance' ? ' is-active' : '';
    $auditActive = $activePage === 'audit' ? ' is-active' : '';
    $manageActive = $activePage === 'manage_products' ? ' is-active' : '';
    $cartActive = $activePage === 'cart' ? ' is-active' : '';
    $ordersActive = $activePage === 'orders' ? ' is-active' : '';
    ?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title><?= $titleSafe ?> · DataSec Shop</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/polish.css?v=2">
</head>
<body class="app-shell">
  <aside class="sidebar" aria-label="Navigation principale">
    <a class="brand brand-sidebar" href="dashboard.php" aria-label="DataSec Shop, accueil">
      <span class="brand-mark" aria-hidden="true">D</span><span>DataSec <strong>Shop</strong></span>
    </a>
    <div class="sidebar-label">ESPACE SÉCURISÉ</div>
    <nav class="nav-links">
      <a class="nav-link<?= $dashboardActive ?>" href="dashboard.php"><span class="nav-icon"><?= ds_nav_icon('dashboard') ?></span> Tableau de bord</a>
      <a class="nav-link<?= $catalogueActive ?>" href="catalogue.php"><span class="nav-icon"><?= ds_nav_icon('catalogue') ?></span> Catalogue</a>
      <?php if ($manager): ?>
        <a class="nav-link<?= $manageActive ?>" href="manage_products.php"><span class="nav-icon"><?= ds_nav_icon('manager') ?></span> Gérer les produits</a>
      <?php endif; ?>
      <?php if ($accountant): ?>
        <a class="nav-link<?= $financeActive ?>" href="finance.php"><span class="nav-icon"><?= ds_nav_icon('finance') ?></span> Finances</a>
      <?php endif; ?>
      <?php if ($auditor): ?>
        <a class="nav-link<?= $auditActive ?>" href="audit.php"><span class="nav-icon"><?= ds_nav_icon('audit') ?></span> Journaux d'audit</a>
      <?php endif; ?>
      <?php if ($admin): ?>
        <a class="nav-link<?= $adminActive ?>" href="admin.php"><span class="nav-icon"><?= ds_nav_icon('admin') ?></span> Administration</a>
      <?php endif; ?>
      <?php if ($customer): ?>
        <a class="nav-link<?= $cartActive ?>" href="cart.php"><span class="nav-icon"><?= ds_nav_icon('cart') ?></span> Mon panier</a>
        <a class="nav-link<?= $ordersActive ?>" href="my_orders.php"><span class="nav-icon"><?= ds_nav_icon('orders') ?></span> Mes commandes</a>
      <?php endif; ?>
    </nav>
    <div class="sidebar-bottom">
      <span class="security-dot" aria-hidden="true"></span> Session authentifiée
      <small>Accès limité selon votre rôle</small>
    </div>
  </aside>
  <div class="page-wrap">
    <header class="topbar">
      <div class="topbar-loc"><span class="topbar-overline">DATASEC SHOP / ESPACE SÉCURISÉ</span><span class="topbar-page"><?= $titleSafe ?></span></div>
      <div class="topbar-brand"><span class="brand-mark" aria-hidden="true">D</span> DataSec Shop</div>
      <div class="topbar-user">
        <span class="user-avatar" aria-hidden="true"><?= ds_nav_icon('user') ?></span>
        <span class="topbar-identity"><strong><?= $name ?></strong><small><?= $role ?></small></span>
        <form method="post" action="logout.php" class="logout-form">
          <input type="hidden" name="csrf" value="<?= $csrf ?>">
          <button type="submit" class="btn btn-outline btn-small">Déconnexion</button>
        </form>
      </div>
    </header>
    <nav class="mobile-nav" aria-label="Navigation mobile">
      <a href="dashboard.php" class="<?= trim($dashboardActive) ?>">Accueil</a>
      <a href="catalogue.php" class="<?= trim($catalogueActive) ?>">Catalogue</a>
      <?php if ($manager): ?><a href="manage_products.php" class="<?= trim($manageActive) ?>">Gestion</a><?php endif; ?>
      <?php if ($accountant): ?><a href="finance.php" class="<?= trim($financeActive) ?>">Finances</a><?php endif; ?>
      <?php if ($auditor): ?><a href="audit.php" class="<?= trim($auditActive) ?>">Audit</a><?php endif; ?>
      <?php if ($admin): ?><a href="admin.php" class="<?= trim($adminActive) ?>">Admin</a><?php endif; ?>
      <?php if ($customer): ?>
        <a href="cart.php" class="<?= trim($cartActive) ?>">Panier</a>
        <a href="my_orders.php" class="<?= trim($ordersActive) ?>">Commandes</a>
      <?php endif; ?>
    </nav>
    <main class="main-content">
<?php
}

function page_end(): void
{
    ?>
    </main>
    <footer class="site-footer">DataSec Shop · Projet pédagogique de sécurité des bases de données · Paiements simulés</footer>
  </div>
</body>
</html>
<?php
}
