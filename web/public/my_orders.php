<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/orders.php';
$user = require_login(['customer']);
$success = $_SESSION['order_success'] ?? null;
unset($_SESSION['order_success']);
$orders = [];
$error = false;
try {
    $orders = customer_orders((int)$user['user_id']);
} catch (Throwable $e) {
    $error = true;
    error_log('DATASEC orders history error: ' . get_class($e));
}
page_start($user, 'Mes commandes', 'orders');
?>
<div class="section-heading"><div><div class="eyebrow">ESPACE CLIENT</div><h1>Mes commandes</h1><p class="muted">Historique personnel : vous ne pouvez consulter que vos propres achats fictifs.</p></div><a href="catalogue.php" class="btn btn-light">Continuer mes achats</a></div>
<?php if (is_string($success)): ?><div class="alert alert-success" role="status">Commande <strong><?= h($success) ?></strong> enregistrée avec succès. Aucun paiement réel n'a été effectué.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert">Historique indisponible. Vérifiez les droits MySQL complémentaires.</div>
<?php elseif ($orders === []): ?><section class="empty-state"><div class="empty-icon">🧾</div><h2>Aucune commande</h2><p>Les nouvelles commandes apparaîtront ici.</p></section>
<?php else: ?>
<div class="orders-list">
<?php foreach ($orders as $order): ?>
  <section class="panel order-panel"><div class="order-head"><div><span class="eyebrow">COMMANDE <?= h((string)$order['order_reference']) ?></span><h2><?= h((string)$order['order_reference']) ?></h2><p class="small-note">Le <?= h((string)$order['created_at']) ?></p></div><div class="order-badges"><span class="role-pill"><?= h((string)$order['status']) ?></span><span class="status-light"><?= h((string)($order['payment_status'] ?? 'indisponible')) ?> (fictif)</span></div></div>
 <div class="simple-table-wrap"><table class="simple-table"><thead><tr><th>Produit</th><th>Quantité</th><th>Prix unitaire</th><th>Total ligne</th></tr></thead><tbody>
 <?php foreach ($order['items'] as $item): ?><tr><td><?= h((string)$item['product_name']) ?></td><td><?= (int)$item['quantity'] ?></td><td><?= number_format((float)$item['unit_price'], 2, ',', ' ') ?> MAD</td><td><?= number_format((float)$item['line_total'], 2, ',', ' ') ?> MAD</td></tr><?php endforeach; ?>
 </tbody></table></div><div class="order-footer"><span>Livraison simulée : <?= number_format((float)$order['shipping_fee'], 2, ',', ' ') ?> MAD</span><strong>Total : <?= $order['payment_amount'] !== null ? number_format((float)$order['payment_amount'], 2, ',', ' ') . ' MAD' : 'Non disponible' ?></strong></div></section>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_end(); ?>
