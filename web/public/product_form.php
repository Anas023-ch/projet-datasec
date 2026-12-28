<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/catalog_manager.php';

$user = require_login(['catalog_manager']);
$rawId = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['product_id'] ?? '') : ($_GET['id'] ?? '');
if (!is_string($rawId) || ($rawId !== '' && filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false)) {
    http_response_code(400);
    exit('Identifiant produit invalide.');
}
$id = $rawId === '' ? null : (int)$rawId;
$error = null;
$defaults = [
    'category_id'=>'', 'sku'=>'', 'product_name'=>'', 'description'=>'',
    'unit_price'=>'', 'stock_quantity'=>'0', 'is_active'=>'1', 'expected_stock'=>'',
];
$fields = $defaults;
try {
    $categories = manager_categories();
    if ($id !== null) {
        $product = manager_find_product($id);
        if ($product === null) {
            http_response_code(404);
            exit('Produit introuvable.');
        }
        foreach (array_keys($defaults) as $key) {
            $fields[$key] = $key === 'expected_stock' ? (string)$product['stock_quantity'] : (string)($product[$key] ?? '');
        }
    }
} catch (Throwable $e) {
    error_log('DATASEC manager load product form: ' . get_class($e));
    http_response_code(503);
    exit('La fiche produit est momentanément indisponible.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !check_csrf($_POST['csrf'])) {
        http_response_code(403);
        exit('Formulaire expiré. Rechargez la page.');
    }
    foreach (array_keys($defaults) as $key) {
        $fields[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }
    try {
        $savedId = manager_save_product($fields, $id, (int)$user['user_id']);
        $_SESSION['manager_success'] = ($id === null ? 'Produit ajouté' : 'Produit modifié') . ' avec succès (n° ' . $savedId . ').';
        header('Location: manage_products.php', true, 303);
        exit;
    } catch (InvalidArgumentException | DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('DATASEC manager save error: ' . get_class($e));
        $error = 'Enregistrement impossible. Si les droits ne sont pas installés, demandez au DBA d’exécuter datasec_catalog_manager_grants.sql.';
    }
}

$edit = $id !== null;
page_start($user, $edit ? 'Modifier un produit' : 'Nouveau produit', 'manage_products');
?>
<div class="section-heading">
  <div>
    <div class="eyebrow">GESTION DU CATALOGUE</div>
    <h1><?= $edit ? 'Modifier un produit' : 'Ajouter un produit' ?></h1>
    <p class="muted">Enregistrement dans MySQL. Champs vérifiés côté serveur.</p>
  </div>
  <a href="manage_products.php" class="btn btn-light">← Retour aux produits</a>
</div>
<?php if ($error !== null): ?>
  <div class="alert alert-error" role="alert"><?= h($error) ?></div>
<?php endif; ?>
<section class="panel manager-form-panel">
  <form method="post" action="product_form.php" class="manager-form">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="product_id" value="<?= $id ?? '' ?>">
    <input type="hidden" name="expected_stock" value="<?= h($fields['expected_stock']) ?>">
    <div class="manager-form-grid">
      <div class="field"><label for="sku">Référence (SKU)</label><input required id="sku" name="sku" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9_-]{1,49}" value="<?= h($fields['sku']) ?>" placeholder="DS-EX-001"></div>
      <div class="field"><label for="category_id">Catégorie</label><select required id="category_id" name="category_id"><option value="">Choisir une catégorie</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= (int)$category['category_id'] ?>" <?= (string)$category['category_id'] === $fields['category_id'] ? 'selected' : '' ?>><?= h((string)$category['category_name']) ?></option>
      <?php endforeach; ?>
      </select></div>
      <div class="field manager-span-2"><label for="product_name">Nom du produit</label><input required id="product_name" name="product_name" maxlength="150" value="<?= h($fields['product_name']) ?>" placeholder="Ex. Webcam Demo"></div>
      <div class="field"><label for="unit_price">Prix (MAD)</label><input required id="unit_price" name="unit_price" inputmode="decimal" maxlength="11" value="<?= h($fields['unit_price']) ?>" placeholder="299.00"></div>
      <div class="field"><label for="stock_quantity">Stock</label><input required id="stock_quantity" name="stock_quantity" type="number" min="0" max="9999999" step="1" value="<?= h($fields['stock_quantity']) ?>"></div>
      <div class="field"><label for="is_active">Disponibilité</label><select id="is_active" name="is_active"><option value="1" <?= $fields['is_active'] === '1' ? 'selected' : '' ?>>Actif (visible dans le catalogue)</option><option value="0" <?= $fields['is_active'] === '0' ? 'selected' : '' ?>>Archivé (masqué du catalogue)</option></select></div>
      <div class="field manager-span-2"><label for="description">Description</label><textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Description du produit fictif"><?= h($fields['description']) ?></textarea></div>
    </div>
    <div class="manager-form-actions"><button type="submit" class="btn btn-primary"><?= $edit ? 'Enregistrer les modifications' : 'Ajouter le produit' ?></button><a href="manage_products.php" class="btn btn-light">Annuler</a></div>
    <p class="small-note">Aucune suppression physique : l’archivage masque l’article tout en préservant l’historique des commandes.</p>
  </form>
</section>
<?php page_end(); ?>
