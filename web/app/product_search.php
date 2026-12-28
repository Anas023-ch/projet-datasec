<?php
declare(strict_types=1);
/**
 * Phases 4-5 : recherche de produits SECURISEE par SKU.
 * Le SQL est constant, la saisie utilisateur est transmise comme parametre.
 * Cette fonction est utilisable par la page web et les tests du labo.
 */
require_once __DIR__ . '/db.php';

/** @return array<int, array<string, mixed>> */
function find_products_by_sku(string $sku): array
{
    return q(
        'SELECT product_id, sku, product_name, unit_price, stock_quantity
         FROM products
         WHERE sku = ? AND is_active = 1
         ORDER BY sku LIMIT 20',
        [$sku]
    )->fetchAll();
}

/** Validation metier cote serveur (en supplement des requetes parametrees). */
function is_valid_sku(string $sku): bool
{
    return preg_match('/\A[A-Za-z0-9_-]{1,50}\z/D', $sku) === 1;
}
