<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/catalog.php';
require_once __DIR__ . '/../app/cart.php';

$user = require_login();
$search = '';
$categoryId = null;
$inputError = null;

$rawSearch = $_GET['search'] ?? '';
if (!is_string($rawSearch) || strlen($rawSearch) > 100) {
    $inputError = 'La recherche est trop longue ou invalide (100 caractères maximum).';
} else {
    $search = trim($rawSearch);
}

$rawCategory = $_GET['category'] ?? '';
if ($rawCategory !== '') {
    if (!is_string($rawCategory)
        || filter_var($rawCategory, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        $inputError = 'La catégorie sélectionnée est invalide.';
    } else {
        $categoryId = (int)$rawCategory;
    }
}

$categories = [];
$products = [];
$dbError = false;
try {
    $categories = catalog_categories();
    if ($inputError === null) {
        $products = catalog_products($search, $categoryId);
    }
} catch (Throwable $e) {
    error_log('DATASEC catalogue error: ' . get_class($e));
    $dbError = true;
}

/** Repere visuel purement decoratif, sans images externes. */
function product_emoji(string $category): string
{
    return match ($category) {
        'Informatique' => '💻',
        'Accessoires' => '⌨️',
        'Bureautique' => '🖨️',
        default => '📦',
    };
}

page_start($user, 'Catalogue', 'catalogue');
?>
<div class="section-heading">
  <div>
    <div class="eyebrow">NOTRE BOUTIQUE</div>
    <h1>Catalogue de produits</h1>
    <p class="muted">Découvrez les produits enregistrés dans votre base MySQL.</p>
  </div>
  <div class="small-note">Produits fictifs · Prix en MAD</div>
</div>

<section class="panel" aria-label="Rechercher dans le catalogue">
  <form method="get" action="catalogue.php" class="filter-form">
    <div class="field field-search">
      <label for="search">Rechercher un produit ou un SKU</label>
      <input id="search" type="search" name="search" placeholder="Ex. souris, ordinateur…" maxlength="100" value="<?= h($search) ?>">
    </div>
    <div class="field field-category">
      <label for="category">Catégorie</label>
      <select id="category" name="category">
        <option value="">Toutes les catégories</option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= (int)$category['category_id'] ?>" <?= $categoryId === (int)$category['category_id'] ? 'selected' : '' ?>><?= h((string)$category['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Rechercher</button>
    <a href="catalogue.php" class="btn btn-light">Effacer</a>
  </form>
</section>

<?php if ($inputError !== null): ?>
  <div class="alert alert-error" role="alert"><?= h($inputError) ?></div>
<?php elseif ($dbError): ?>
  <div class="alert alert-error" role="alert">Le catalogue est momentanément indisponible. Vérifiez la connexion MySQL et la configuration du projet.</div>
<?php else: ?>
  <div class="result-line"><strong><?= count($products) ?></strong> produit(s) affiché(s) <span>· Données chargées depuis MySQL</span></div>
  <?php if ($products === []): ?>
    <div class="empty-state"><div class="empty-icon">⌕</div><h2>Aucun produit trouvé</h2><p>Essayez une autre recherche ou une autre catégorie.</p></div>
  <?php else: ?>
    <div class="product-grid">
      <?php foreach ($products as $product): ?>
        <article class="product-card">
          <div class="product-visual"><span aria-hidden="true"><?= product_emoji((string)$product['category_name']) ?></span></div>
          <div class="product-body">
            <span class="category-tag"><?= h((string)$product['category_name']) ?></span>
            <h2><?= h((string)$product['product_name']) ?></h2>
            <p class="product-description"><?= h((string)($product['description'] ?? '')) ?></p>
            <div class="product-sku">Référence : <?= h((string)$product['sku']) ?></div>
            <div class="product-bottom">
              <span class="product-price"><?= number_format((float)$product['unit_price'], 2, ',', ' ') ?> <small>MAD</small></span>
              <?php if ((int)$product['stock_quantity'] > 0): ?>
                <span class="stock-label in-stock">En stock (<?= (int)$product['stock_quantity'] ?>)</span>
              <?php else: ?>
                <span class="stock-label out-stock">Rupture de stock</span>
              <?php endif; ?>
            </div>
            <?php if ($user['role'] === 'customer' && (int)$product['stock_quantity'] > 0): ?>
              <form method="post" action="cart.php" class="product-add-form">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="product_id" value="<?= (int)$product['product_id'] ?>">
                <input type="hidden" name="quantity" value="1">
                <button type="submit" class="btn btn-primary btn-block">Ajouter au panier</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($user['role'] === 'customer'): ?><p class="small-note center-note">Le panier conserve les quantités dans votre session. Le stock et le prix sont revérifiés avant toute commande.</p><?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
<?php page_end(); ?>
