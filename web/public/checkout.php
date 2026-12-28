<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/orders.php';

$user = require_login(['customer']);
$error = null;
$recipient = trim((string)$user['full_name']);
$address = '';
$city = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !check_csrf($_POST['csrf']) || !is_string($_POST['nonce'] ?? null)
        || !hash_equals((string)($_SESSION['checkout_nonce'] ?? ''), $_POST['nonce'])
        || ($_SESSION['checkout_nonce'] ?? '') === '') {
        http_response_code(403);
        exit('Formulaire expiré. Rechargez la page.');
    }
    // Consommer le nonce AVANT l'enregistrement pour empêcher un deuxième envoi.
    unset($_SESSION['checkout_nonce']);
    $recipient = is_string($_POST['recipient'] ?? null) ? trim($_POST['recipient']) : '';
    $address = is_string($_POST['address'] ?? null) ? trim($_POST['address']) : '';
    $city = is_string($_POST['city'] ?? null) ? trim($_POST['city']) : '';
    try {
        $reference = place_customer_order((int)$user['user_id'], $recipient, $address, $city);
        $_SESSION['order_success'] = $reference;
        header('Location: my_orders.php', true, 303);
        exit;
    } catch (DomainException | InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('DATASEC checkout error: ' . get_class($e));
        $error = 'Le service de commande est momentanément indisponible.';
    }
}
$_SESSION['checkout_nonce'] = bin2hex(random_bytes(16));
try {
    $lines = cart_lines();
    $subtotal = cart_total_cents($lines);
} catch (Throwable $e) {
    error_log('DATASEC checkout cart error: ' . get_class($e));
    $lines = [];
    $subtotal = 0;
    $error = 'Les produits ne sont pas disponibles pour le moment.';
}
if ($lines === []) {
    header('Location: cart.php', true, 303);
    exit;
}
page_start($user, 'Commander', 'cart');
?>
<div class="section-heading"><div><div class="eyebrow">COMMANDE FICTIVE</div><h1>Valider ma commande</h1><p class="muted">Aucun paiement réel : le statut du paiement restera « pending ».</p></div><a href="cart.php" class="btn btn-light">← Mon panier</a></div>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= h($error) ?></div><?php endif; ?>
<div class="two-col-layout">
<section class="panel"><h2>Adresse de livraison fictive</h2><p class="small-note">N'entrez pas de véritable adresse personnelle. Ce formulaire sert uniquement à la démonstration.</p>
<form method="post" action="checkout.php" class="stack-form">
 <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="nonce" value="<?= h($_SESSION['checkout_nonce']) ?>">
 <div class="field"><label for="recipient">Destinataire fictif</label><input id="recipient" name="recipient" value="<?= h($recipient) ?>" maxlength="120" required></div>
 <div class="field"><label for="address">Adresse fictive</label><input id="address" name="address" value="<?= h($address) ?>" placeholder="Rue de démonstration (fictive)" maxlength="300" required></div>
 <div class="field"><label for="city">Ville fictive</label><input id="city" name="city" value="<?= h($city) ?>" maxlength="100" required></div>
 <div class="field"><label>Mode de paiement</label><div class="readonly-field">Paiement à la livraison — simulé</div></div>
 <button class="btn btn-primary btn-block" type="submit">Confirmer la commande fictive</button>
</form></section>
<aside class="panel summary-panel"><h2>Votre commande</h2>
<?php foreach ($lines as $line): ?><div class="summary-row"><span><?= h((string)$line['product_name']) ?> × <?= (int)$line['quantity'] ?></span><strong><?= number_format(amount_to_cents((string)$line['unit_price']) * (int)$line['quantity'] / 100, 2, ',', ' ') ?> MAD</strong></div><?php endforeach; ?>
<div class="summary-row"><span>Livraison simulée</span><strong>30,00 MAD</strong></div><div class="summary-row summary-total"><span>Total</span><strong><?= number_format(($subtotal + STORE_SHIPPING_CENTS) / 100, 2, ',', ' ') ?> MAD</strong></div>
<p class="small-note">La commande, les lignes, la mise à jour du stock et le paiement simulé sont enregistrés ensemble dans une transaction.</p></aside>
</div>
<?php page_end(); ?>
