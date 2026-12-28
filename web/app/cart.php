<?php
declare(strict_types=1);
/** Panier en session : aucune nouvelle table requise. */
require_once __DIR__ . '/catalog.php';

const CART_MAX_LINES = 25;
const CART_MAX_QUANTITY = 20;

function cart_quantities(): array
{
    $raw = $_SESSION['cart'] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $clean = [];
    foreach ($raw as $id => $quantity) {
        if (count($clean) >= CART_MAX_LINES) {
            break;
        }
        if (filter_var((string)$id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            continue;
        }
        if (!is_int($quantity) || $quantity < 1 || $quantity > CART_MAX_QUANTITY) {
            continue;
        }
        $clean[(int)$id] = $quantity;
    }
    return $clean;
}

function cart_count(): int
{
    return array_sum(cart_quantities());
}

function cart_change(int $productId, int $quantity): void
{
    if ($productId <= 0 || $quantity < 0 || $quantity > CART_MAX_QUANTITY) {
        throw new InvalidArgumentException('Quantité ou produit invalide.');
    }
    $cart = cart_quantities();
    if ($quantity === 0) {
        unset($cart[$productId]);
    } else {
        if (!isset($cart[$productId]) && count($cart) >= CART_MAX_LINES) {
            throw new DomainException('Le panier contient trop de produits différents.');
        }
        // Le contrôle de disponibilité se fait également au moment de la commande.
        $product = q('SELECT product_id, stock_quantity FROM products WHERE product_id = ? AND is_active = 1', [$productId])->fetch();
        if (!$product) {
            throw new DomainException('Produit indisponible.');
        }
        if ($quantity > (int)$product['stock_quantity']) {
            throw new DomainException('Quantité supérieure au stock disponible.');
        }
        $cart[$productId] = $quantity;
    }
    $_SESSION['cart'] = $cart;
}

/** Récupère uniquement les produits actifs ; montants actuels calculés côté serveur. */
function cart_lines(): array
{
    $quantities = cart_quantities();
    if ($quantities === []) {
        return [];
    }
    $ids = array_keys($quantities);
    $holders = implode(',', array_fill(0, count($ids), '?'));
    $rows = q(
        "SELECT product_id, sku, product_name, unit_price, stock_quantity
         FROM products WHERE is_active = 1 AND product_id IN ($holders) ORDER BY product_name",
        $ids
    )->fetchAll();
    $lines = [];
    foreach ($rows as $row) {
        $id = (int)$row['product_id'];
        $row['quantity'] = $quantities[$id];
        $lines[] = $row;
    }
    return $lines;
}

/** Convertit DECIMAL(12,2) en centimes sans utiliser les flottants. */
function amount_to_cents(string $amount): int
{
    if (!preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D', $amount, $m)) {
        throw new RuntimeException('Montant non conforme.');
    }
    return ((int)$m[1] * 100) + (int)$m[2];
}

function cents_to_amount(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function cart_total_cents(array $lines): int
{
    $total = 0;
    foreach ($lines as $line) {
        $total += amount_to_cents((string)$line['unit_price']) * (int)$line['quantity'];
    }
    return $total;
}

function cart_flash(string $message, string $kind = 'success'): void
{
    $_SESSION['cart_flash'] = ['message' => $message, 'kind' => $kind];
}

function cart_take_flash(): ?array
{
    $flash = $_SESSION['cart_flash'] ?? null;
    unset($_SESSION['cart_flash']);
    return is_array($flash) ? $flash : null;
}
