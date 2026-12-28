<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/cart.php';

$user = require_login(['customer']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !check_csrf($_POST['csrf'])) {
        http_response_code(403);
        exit('Session expirée. Rechargez la page.');
    }
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => CART_MAX_QUANTITY]]);
    if ($productId === false || $quantity === false) {
        cart_flash('Produit ou quantité invalide.', 'error');
    } else {
        try {
            cart_change((int)$productId, (int)$quantity);
            cart_flash($quantity === 0 ? 'Produit retiré du panier.' : 'Panier actualisé.');
        } catch (DomainException | InvalidArgumentException $e) {
            cart_flash($e->getMessage(), 'error');
        } catch (Throwable $e) {
            error_log('DATASEC cart error: ' . get_class($e));
            cart_flash('Le panier est momentanément indisponible.', 'error');
        }
    }
    header('Location: cart.php', true, 303);
    exit;
}
$lines = [];
$dbError = false;
try {
    $lines = cart_lines();
} catch (Throwable $e) {
    $dbError = true;
    error_log('DATASEC cart read error: ' . get_class($e));
}
$flash = cart_take_flash();
$total = $dbError ? 0 : cart_total_cents($lines);
page_start($user, 'Mon panier', 'cart');
?>
<div class="section-heading"><div><div class="eyebrow">ESPACE CLIENT</div><h1>Mon panier</h1><p class="muted">Vérifiez les quantités avant de valider votre commande.</p></div><a href="catalogue.php" class="btn btn-light">← Continuer mes achats</a></div>
<?php if ($flash): ?><div class="alert <?= $flash['kind'] === 'error' ? 'alert-error' : 'alert-success' ?>" role="status"><?= h((string)$flash['message']) ?></div><?php endif; ?>
<?php if ($dbError): ?>
  <div class="alert alert-error" role="alert">Impossible de charger le panier : vérifiez votre base MySQL.</div>
<?php elseif ($lines === []): ?>
  <section class="empty-state"><div class="empty-icon">🛒</div><h2>Votre panier est vide</h2><p>Explorez le catalogue et ajoutez des produits.</p><a href="catalogue.php" class="btn btn-primary">Voir les produits</a></section>
<?php else: ?>
<div class="two-col-layout">
 <section class="panel"><h2>Produits sélectionnés</h2><div class="cart-lines">
 <?php foreach ($lines as $line): ?>
  <div class="cart-line">
   <div class="cart-icon" aria-hidden="true">📦</div>
   <div class="cart-info"><strong><?= h((string)$line['product_name']) ?></strong><small>SKU <?= h((string)$line['sku']) ?> · <?= number_format((float)$line['unit_price'], 2, ',', ' ') ?> MAD / unité</small>
   <?php if ((int)$line['stock_quantity'] < (int)$line['quantity']): ?><span class="small-note">Stock actuel : <?= (int)$line['stock_quantity'] ?>. Réduisez la quantité.</span><?php endif; ?></div>
   <form method="post" action="cart.php" class="cart-action"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="product_id" value="<?= (int)$line['product_id'] ?>"><label for="qty-<?= (int)$line['product_id'] ?>">Quantité</label><div class="cart-quantity"><input id="qty-<?= (int)$line['product_id'] ?>" type="number" min="0" max="<?= min(CART_MAX_QUANTITY, (int)$line['stock_quantity']) ?>" name="quantity" value="<?= (int)$line['quantity'] ?>" required><button class="btn btn-light btn-small" type="submit">OK</button></div><small>0 pour supprimer</small></form>
  </div>
 <?php endforeach; ?>
 </div></section>
 <aside class="panel summary-panel"><h2>Récapitulatif</h2><div class="summary-row"><span>Sous-total</span><strong><?= number_format($total / 100, 2, ',', ' ') ?> MAD</strong></div><div class="summary-row"><span>Livraison simulée</span><strong>30,00 MAD</strong></div><div class="summary-row summary-total"><span>Total estimé</span><strong><?= number_format(($total + 3000) / 100, 2, ',', ' ') ?> MAD</strong></div><p class="small-note">Les prix et stocks seront revérifiés lors de la commande. Aucun paiement réel.</p><a class="btn btn-primary btn-block" href="checkout.php">Passer commande →</a></aside>
</div>
<?php endif; ?>
<?php page_end(); ?>
