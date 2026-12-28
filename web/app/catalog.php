<?php
declare(strict_types=1);
/* Acces en lecture au catalogue : compatible avec les GRANT SELECT de ds_app. */
require_once __DIR__ . '/db.php';

/** Retourne les categories visibles pour construire le filtre. */
function catalog_categories(): array
{
    return q('SELECT category_id, category_name FROM categories ORDER BY category_name ASC')->fetchAll();
}

/** Recherche limitee aux produits actifs, sans SQL dynamique non maitrise. */
function catalog_products(string $search = '', ?int $categoryId = null): array
{
    $sql = 'SELECT p.product_id, p.sku, p.product_name, p.description,
                   p.unit_price, p.stock_quantity, c.category_name
            FROM products AS p
            JOIN categories AS c ON c.category_id = p.category_id
            WHERE p.is_active = 1';
    $params = [];

    if ($search !== '') {
        // Escape aussi les jokers LIKE pour rechercher du texte et non un motif SQL.
        $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $sql .= " AND (p.product_name LIKE ? ESCAPE '!' OR p.sku LIKE ? ESCAPE '!')";
        $params[] = '%' . $literal . '%';
        $params[] = '%' . $literal . '%';
    }
    if ($categoryId !== null) {
        $sql .= ' AND p.category_id = ?';
        $params[] = $categoryId;
    }
    $sql .= ' ORDER BY p.product_name ASC LIMIT 60';
    return q($sql, $params)->fetchAll();
}

function catalog_summary(): array
{
    return q('SELECT COUNT(*) AS total_products, COALESCE(SUM(stock_quantity), 0) AS total_stock
              FROM products WHERE is_active = 1')->fetch();
}
