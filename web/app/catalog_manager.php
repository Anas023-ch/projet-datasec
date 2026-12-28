<?php
declare(strict_types=1);
/* LOT 3 - Services catalogue pour le role applicatif catalog_manager.
 * RBAC v2 : toutes les lectures et ecritures passent par le compte MySQL dedie
 * ds_app_catalog (profil 'catalog'), qui lit la vue v_catalogue_gestion et peut
 * INSERER / MODIFIER des produits, sans DELETE, sans acces aux commandes ni aux comptes.
 * Plus aucun SET ROLE : le compte ds_app n'a plus du tout le droit d'ecrire les produits.
 * Chaque changement de prix est historise par le trigger trg_products_price_history.
 */
require_once __DIR__ . '/auth.php';

function manager_products(): array
{
    return qp('catalog', 'SELECT product_id, sku, product_name, unit_price, stock_quantity,
                     is_active, updated_at, category_name
              FROM v_catalogue_gestion
              ORDER BY product_name, product_id LIMIT 150')->fetchAll();
}

function manager_find_product(int $id): ?array
{
    if ($id < 1) {
        return null;
    }
    $row = qp('catalog', 'SELECT product_id, category_id, sku, product_name, description,
                     unit_price, stock_quantity, is_active
              FROM v_catalogue_gestion WHERE product_id = ?', [$id])->fetch();
    return $row === false ? null : $row;
}

function manager_categories(): array
{
    return qp('catalog', 'SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
}

function manager_text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

/** Retourne des champs valides ou declenche une erreur lisible par le gestionnaire. */
function manager_validate_product(array $input): array
{
    foreach (['sku','product_name','description','unit_price','stock_quantity','category_id','is_active'] as $field) {
        if (!isset($input[$field]) || !is_string($input[$field])) {
            throw new InvalidArgumentException('Le formulaire est incomplet.');
        }
    }

    $sku = strtoupper(trim($input['sku']));
    $name = trim($input['product_name']);
    $description = trim($input['description']);
    $price = str_replace(',', '.', trim($input['unit_price']));
    $stock = trim($input['stock_quantity']);
    $category = filter_var($input['category_id'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $active = $input['is_active'];

    if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{1,49}\z/D', $sku)) {
        throw new InvalidArgumentException('SKU invalide : 2 à 50 caractères (lettres, chiffres, _ ou -).');
    }
    if ($name === '' || manager_text_length($name) > 150) {
        throw new InvalidArgumentException('Le nom doit contenir entre 1 et 150 caractères.');
    }
    if (manager_text_length($description) > 2000) {
        throw new InvalidArgumentException('Description trop longue (2 000 caractères maximum).');
    }
    // Chiffres décimaux traités comme texte, sans flottants lors de l'ecriture SQL.
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/D', $price)) {
        throw new InvalidArgumentException('Prix invalide : utilisez un montant positif avec au plus deux décimales.');
    }
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,6})\z/D', $stock)) {
        throw new InvalidArgumentException('Stock invalide : entre 0 et 9 999 999 unités.');
    }
    if ($category === false) {
        throw new InvalidArgumentException('Choisissez une catégorie valide.');
    }
    if ($active !== '0' && $active !== '1') {
        throw new InvalidArgumentException('Statut du produit invalide.');
    }
    $fraction = explode('.', $price, 2);
    $normalizedPrice = $fraction[0] . '.' . str_pad($fraction[1] ?? '', 2, '0');

    return [
        'sku' => $sku,
        'product_name' => $name,
        'description' => $description,
        'unit_price' => $normalizedPrice,
        'stock_quantity' => (int)$stock,
        'category_id' => (int)$category,
        'is_active' => (int)$active,
    ];
}

/**
 * Ecriture avec le compte ds_app_catalog, apres verification de la session catalog_manager.
 */
function manager_save_product(array $raw, ?int $id, int $actorId): int
{
    $sessionUser = current_user();
    if ($sessionUser === null || ($sessionUser['role'] ?? null) !== 'catalog_manager'
        || (int)($sessionUser['user_id'] ?? 0) !== $actorId) {
        throw new DomainException('Accès réservé au gestionnaire du catalogue.');
    }
    if ($id !== null && $id < 1) {
        throw new InvalidArgumentException('Identifiant produit invalide.');
    }

    $p = manager_validate_product($raw);
    $oldStock = null;
    if ($id !== null) {
        $stockStr = $raw['expected_stock'] ?? null;
        if (!is_string($stockStr) || !preg_match('/\A(?:0|[1-9][0-9]{0,6})\z/D', $stockStr)) {
            throw new InvalidArgumentException('Formulaire expiré : actualisez le produit.');
        }
        $oldStock = (int)$stockStr;
    }

    // Verification métier : category_id doit être une catégorie existante.
    $validCategory = qp('catalog', 'SELECT category_id FROM categories WHERE category_id = ?', [$p['category_id']])->fetchColumn();
    if ($validCategory === false) {
        throw new InvalidArgumentException('Cette catégorie n’existe pas.');
    }

    $pdo = db('catalog');
    $productId = $id;
    try {
        $pdo->beginTransaction();
        if ($id === null) {
            qp('catalog', 'INSERT INTO products (category_id, sku, product_name, description, unit_price, stock_quantity, is_active)
               VALUES (?, ?, ?, ?, ?, ?, ?)', [
                $p['category_id'], $p['sku'], $p['product_name'], $p['description'],
                $p['unit_price'], $p['stock_quantity'], $p['is_active'],
            ]);
            $productId = (int)$pdo->lastInsertId();
        } else {
            // Évite d'écraser un stock entretemps modifié par une commande cliente.
            $existing = qp('catalog', 'SELECT stock_quantity FROM products WHERE product_id = ? FOR UPDATE', [$id])->fetch();
            if (!$existing) {
                throw new DomainException('Ce produit n’existe plus.');
            }
            if ((int)$existing['stock_quantity'] !== $oldStock) {
                throw new DomainException('Le stock a changé entre-temps. Rechargez la fiche avant de modifier.');
            }
            qp('catalog', 'UPDATE products
               SET category_id = ?, sku = ?, product_name = ?, description = ?,
                   unit_price = ?, stock_quantity = ?, is_active = ?
               WHERE product_id = ?', [
                $p['category_id'], $p['sku'], $p['product_name'], $p['description'],
                $p['unit_price'], $p['stock_quantity'], $p['is_active'], $id,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && $e->getCode() === '23000') {
            throw new InvalidArgumentException('SKU déjà utilisé ou catégorie invalide.', 0, $e);
        }
        throw $e;
    }

    try {
        audit($actorId, $id === null ? 'create_product' : 'update_product', 'products',
            (string)$productId, 'success', ['sku'=>$p['sku'],'active'=>$p['is_active']]);
    } catch (Throwable $e) {
        error_log('DATASEC manager audit: ' . get_class($e));
    }
    return (int)$productId;
}
