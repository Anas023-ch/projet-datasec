<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/finance.php';
$user = require_login(['accountant']);
$status = $_GET['status'] ?? '';
if (!is_string($status) || !in_array($status, ['', 'pending', 'confirmed', 'shipped', 'delivered', 'cancelled'], true)) {
    http_response_code(400);
    exit('Filtre invalide.');
}
$orders = [];
$error = false;
try {
    $orders = finance_recent_orders($status);
    audit((int)$user['user_id'], 'view_finance', 'payments', null, 'success', ['filter' => $status]);
} catch (Throwable $e) {
    error_log('DATASEC finance read error: ' . get_class($e) . ' - ' . $e->getCode());
    $error = true;
}
$unique = [];
$totalRecorded = 0.0;
$pendingPayments = 0;
foreach ($orders as $o) {
    $unique[(int)$o['order_id']] = true;
    if ($o['amount'] !== null) {
        $totalRecorded += (float)$o['amount'];
    }
    if ($o['payment_status'] === 'pending') {
        $pendingPayments++;
    }
}
page_start($user, 'Suivi financier', 'finance');
?>
<div class="section-heading"><div><div class="eyebrow">ESPACE COMPTABLE</div><h1>Commandes et paiements</h1><p class="muted">Suivi en lecture seule. Aucun paiement réel, aucune adresse client affichée.</p></div><span class="role-pill">accountant</span></div>
<?php if ($error): ?>
  <div class="alert alert-error" role="alert">Données financières indisponibles. Vérifiez les droits du Lot 4 avec le responsable RBAC.</div>
<?php else: ?>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Commandes affichées</div><div class="stat-value"><?= count($unique) ?></div><div class="stat-caption">40 dernières lignes au maximum</div></div>
  <div class="stat-card"><div class="stat-label">Montants enregistrés</div><div class="stat-value stat-value-sm"><?= h(finance_amount($totalRecorded)) ?></div><div class="stat-caption">Total des paiements fictifs affichés, pas du revenu encaissé</div></div>
  <div class="stat-card"><div class="stat-label">Paiements en attente</div><div class="stat-value"><?= $pendingPayments ?></div><div class="stat-caption">Dans les lignes affichées</div></div>
</div>
<section class="panel report-panel">
 <div class="manager-panel-heading"><div><h2>Transactions fictives</h2><p class="muted">Consultation limitée aux références, montants, statuts et lignes de commande autorisées.</p></div></div>
 <form class="report-filters" method="get" action="finance.php"><label for="status">État de la commande</label>
  <select id="status" name="status">
   <option value="">Toutes</option>
   <?php foreach (['pending'=>'En attente','confirmed'=>'Confirmée','shipped'=>'Expédiée','delivered'=>'Livrée','cancelled'=>'Annulée'] as $value=>$name): ?>
    <option value="<?= h($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= h($name) ?></option>
   <?php endforeach; ?>
  </select><button type="submit" class="btn btn-primary">Filtrer</button><a href="finance.php" class="btn btn-light">Réinitialiser</a>
 </form>
 <?php if ($orders === []): ?><div class="empty-report">Aucune transaction correspondant au filtre.</div>
 <?php else: ?>
  <div class="simple-table-wrap"><table class="simple-table report-table"><thead><tr><th>Commande</th><th>Date</th><th>État</th><th>Paiement simulé</th><th>Montant</th><th>Détails</th></tr></thead><tbody>
   <?php foreach ($orders as $order): ?>
    <tr><td><strong><?= h((string)$order['order_reference']) ?></strong><small>#<?= (int)$order['order_id'] ?></small></td>
    <td><?= h((string)$order['created_at']) ?></td><td><span class="manager-status manager-status-inactive"><?= h((string)$order['order_status']) ?></span></td>
    <td><span class="manager-status <?= $order['payment_status'] === 'succeeded' ? 'manager-status-active' : 'manager-status-inactive' ?>"><?= h((string)($order['payment_status'] ?? 'absent')) ?></span><small><?= h((string)($order['payment_method'] ?? '—')) ?></small></td>
    <td><strong><?= h(finance_amount($order['amount'])) ?></strong></td>
    <td><details class="report-details"><summary>Voir les lignes</summary>
       <div class="simple-table-wrap"><table class="simple-table"><thead><tr><th>Produit ID</th><th>Qté</th><th>Prix unitaire</th><th>Total</th></tr></thead><tbody>
       <?php foreach ($order['lines'] as $line): ?><tr><td>#<?= (int)$line['product_id'] ?></td><td><?= (int)$line['quantity'] ?></td><td><?= h(finance_amount($line['unit_price'])) ?></td><td><?= h(finance_amount($line['line_total'])) ?></td></tr><?php endforeach; ?>
       <?php if ($order['lines'] === []): ?><tr><td colspan="4">Aucune ligne disponible.</td></tr><?php endif; ?>
       </tbody></table></div><p class="small-note">Livraison fictive : <?= h(finance_amount($order['shipping_fee'])) ?></p>
      </details></td></tr>
   <?php endforeach; ?>
  </tbody></table></div>
 <?php endif; ?>
 <p class="small-note report-note">Vue limitée aux 40 enregistrements les plus récents ; montants et paiements entièrement simulés.</p>
</section>
<?php endif; ?>
<?php page_end(); ?>
