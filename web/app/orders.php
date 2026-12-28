<?php
declare(strict_types=1);
/** Commandes clientes : contrôles de propriétaire et transactions atomiques. */
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/auth.php';

const STORE_SHIPPING_CENTS = 3000; // 30 MAD : démo uniquement

/** Compatible avec le format AES-256-GCM et l'AAD de datasec_secure_setup.php. */
function encrypt_order_address(string $plain, string $reference): string
{
    $config = app_config();
    $path = $config['key_file'] ?? '';
    if (!is_string($path) || $path === '' || !is_file($path) || is_link($path)) {
        throw new RuntimeException('Clé de chiffrement introuvable.');
    }
    $record = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (($record['version'] ?? null) !== 1 || !is_string($record['key_base64'] ?? null)) {
        throw new RuntimeException('Version de clé non prise en charge.');
    }
    $key = base64_decode($record['key_base64'], true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('Clé de chiffrement incorrecte.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, "shipping:$reference:v1", 16);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('Échec du chiffrement.');
    }
    return json_encode(['v'=>1,'iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ct'=>base64_encode($cipher)], JSON_THROW_ON_ERROR);
}

/** Crée une commande et un paiement en attente, sans service bancaire réel. */
function place_customer_order(int $customerId, string $recipient, string $address, string $city): string
{
    if ($customerId < 1 || $recipient === '' || $address === '' || $city === ''
        || strlen($recipient) > 120 || strlen($address) > 300 || strlen($city) > 100) {
        throw new InvalidArgumentException('Complétez une adresse de livraison valide.');
    }
    $cart = cart_quantities();
    if ($cart === []) {
        throw new DomainException('Votre panier est vide.');
    }

    $reference = 'DS-' . strtoupper(bin2hex(random_bytes(10)));
    $plain = json_encode([
        'recipient' => $recipient,
        'address' => $address,
        'city' => $city,
        'country' => 'MA',
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $encryptedAddress = encrypt_order_address($plain, $reference);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $products = [];
        $subtotal = 0;
        // Ordre stable de verrouillage pour limiter les deadlocks concurrents.
        ksort($cart, SORT_NUMERIC);
        foreach ($cart as $id => $quantity) {
            $p = q(
                'SELECT product_id, unit_price, stock_quantity, is_active FROM products WHERE product_id = ? FOR UPDATE',
                [$id]
            )->fetch();
            if (!$p || (int)$p['is_active'] !== 1 || (int)$p['stock_quantity'] < $quantity) {
                throw new DomainException('Un produit est indisponible ou le stock a changé. Actualisez votre panier.');
            }
            $products[] = ['id' => $id, 'qty' => $quantity, 'price' => (string)$p['unit_price']];
            $subtotal += amount_to_cents((string)$p['unit_price']) * $quantity;
        }
        if ($subtotal < 1 || $subtotal + STORE_SHIPPING_CENTS > 999999999999) {
            throw new DomainException('Le total de la commande est invalide.');
        }
        q(
            'INSERT INTO orders (order_reference, customer_id, status, shipping_fee, shipping_address_ciphertext, encryption_key_version)
             VALUES (?, ?, ?, ?, ?, 1)',
            [$reference, $customerId, 'pending', cents_to_amount(STORE_SHIPPING_CENTS), $encryptedAddress]
        );
        $orderId = (int)$pdo->lastInsertId();
        foreach ($products as $p) {
            $updated = q(
                'UPDATE products SET stock_quantity = stock_quantity - ? WHERE product_id = ? AND stock_quantity >= ? AND is_active = 1',
                [$p['qty'], $p['id'], $p['qty']]
            );
            if ($updated->rowCount() !== 1) {
                throw new DomainException('Stock insuffisant.');
            }
            q(
                'INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)',
                [$orderId, $p['id'], $p['qty'], $p['price']]
            );
        }
        q(
            'INSERT INTO payments (order_id, payment_reference, amount, payment_method, status)
             VALUES (?, ?, ?, ?, ?)',
            [$orderId, 'SIM-' . $reference, cents_to_amount($subtotal + STORE_SHIPPING_CENTS), 'cash_on_delivery', 'pending']
        );
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    unset($_SESSION['cart']);
    try {
        audit($customerId, 'create_order', 'orders', (string)$orderId, 'success', ['reference' => $reference]);
    } catch (Throwable $e) {
        error_log('DATASEC order audit error: ' . get_class($e));
    }
    return $reference;
}

/** Lecture strictement filtrée par customer_id à partir de la session serveur. */
function customer_orders(int $customerId): array
{
    $rows = q(
        'SELECT o.order_id, o.order_reference, o.status, o.currency, o.shipping_fee, o.created_at,
                p.status AS payment_status, p.amount AS payment_amount
         FROM orders o LEFT JOIN payments p ON p.order_id = o.order_id
         WHERE o.customer_id = ? ORDER BY o.created_at DESC, o.order_id DESC LIMIT 30',
        [$customerId]
    )->fetchAll();
    if ($rows === []) {
        return [];
    }
    $holders = implode(',', array_fill(0, count($rows), '?'));
    $items = q(
        "SELECT i.order_id, i.quantity, i.unit_price, i.line_total, p.product_name
         FROM order_items i JOIN products p ON p.product_id = i.product_id
         WHERE i.order_id IN ($holders) ORDER BY i.order_item_id",
        array_map(static fn($row) => (int)$row['order_id'], $rows)
    )->fetchAll();
    $byOrder = [];
    foreach ($items as $item) {
        $byOrder[(int)$item['order_id']][] = $item;
    }
    foreach ($rows as &$row) {
        $row['items'] = $byOrder[(int)$row['order_id']] ?? [];
    }
    unset($row);
    return $rows;
}
