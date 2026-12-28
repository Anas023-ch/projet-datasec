<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/catalog_manager.php';

$user = require_login(['catalog_manager']);
$products = [];
$dbError = false;
try {
    $products = manager_products();
} catch (Throwable $e) {
    error_log('DATASEC manager list error: ' . get_class($e));
    $dbError = true;
}
$success = $_SESSION['manager_success'] ?? null;
unset($_SESSION['manager_success']);
page_start($user, 'Gestion des produits', 'manage_products');
?>
<div class="section-heading">
  <div>
    <div class="eyebrow">ESPACE GESTIONNAIRE</div>
    <h1>Gestion du catalogue</h1>
    <p class="muted">Ajoutez ou modifiez les articles. Les suppressions définitives sont désactivées.</p>
  </div>
  <a href="product_form.php" class="btn btn-primary">+ Nouveau produit</a>
</div>
<?php if (is_string($success) && $success !== ''): ?>
  <div class="alert alert-success" role="status"><?= h($success) ?></div>
<?php endif; ?>
<?php if ($dbError): ?>
  <div class="alert alert-error" role="alert">Impossible de charger le catalogue. Vérifiez votre connexion MySQL.</div>
<?php else: ?>
  <section class="panel manager-panel">
    <div class="manager-panel-heading">
      <div>
        <h2>Produits de la boutique</h2>
        <p class="muted">Produits actifs et archivés · <?= count($products) ?> article(s) affiché(s)</p>
      </div>
      <span class="small-note">Modifications enregistrées dans MySQL</span>
    </div>
    <?php if ($products === []): ?>
      <div class="empty-state"><h2>Aucun produit</h2><p>Créez votre premier article.</p></div>
    <?php else: ?>
      <div class="simple-table-wrap">
        <table class="simple-table manager-table">
          <thead><tr><th>Article</th><th>Catégorie</th><th>Prix</th><th>Stock</th><th>État</th><th>Action</th></tr></thead>
          <tbody>
          <?php foreach ($products as $product): ?>
            <tr>
              <td><strong><?= h((string)$product['product_name']) ?></strong><small><?= h((string)$product['sku']) ?></small></td>
              <td><?= h((string)$product['category_name']) ?></td>
              <td><strong><?= number_format((float)$product['unit_price'], 2, ',', ' ') ?> MAD</strong></td>
              <td><?= (int)$product['stock_quantity'] ?></td>
              <td><span class="manager-status <?= (int)$product['is_active'] === 1 ? 'manager-status-active' : 'manager-status-inactive' ?>"><?= (int)$product['is_active'] === 1 ? 'Actif' : 'Archivé' ?></span></td>
              <td><a class="btn btn-outline btn-small" href="product_form.php?id=<?= (int)$product['product_id'] ?>">Modifier</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php page_end(); ?>
