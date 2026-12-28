<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/security_audit.php';
$user = require_login(['auditor']);
$outcome = $_GET['outcome'] ?? '';
$attemptsFilter = $_GET['attempts'] ?? '';
if (!is_string($outcome) || !in_array($outcome, ['', 'success', 'failure', 'denied'], true)
    || !is_string($attemptsFilter) || !in_array($attemptsFilter, ['', 'success', 'failure'], true)) {
    http_response_code(400);
    exit('Filtres invalides.');
}
$data = ['events'=>[], 'logins'=>[], 'fraud'=>[]];
$error = false;
try {
    $data = auditor_recent_events($outcome, $attemptsFilter);
    audit((int)$user['user_id'], 'view_audit', 'audit_logs', null, 'success', ['outcome_filter'=>$outcome]);
} catch (Throwable $e) {
    error_log('DATASEC audit view error: ' . get_class($e) . ' - ' . $e->getCode());
    $error = true;
}
$failed = count(array_filter($data['logins'], static fn(array $r): bool => (int)$r['success'] === 0));
$denied = count(array_filter($data['events'], static fn(array $r): bool => $r['outcome'] === 'denied'));
page_start($user, 'Journaux de sécurité', 'audit');
?>
<div class="section-heading"><div><div class="eyebrow">ESPACE AUDITEUR</div><h1>Journaux de sécurité</h1><p class="muted">Consultez les activités enregistrées. Accès en lecture seule, réservé au rôle auditor.</p></div><span class="role-pill">auditor</span></div>
<?php if ($error): ?>
 <div class="alert alert-error" role="alert">Journaux indisponibles. Vérifiez que le DBA a lancé datasec_rbac_v2_views.sql et datasec_rbac_v2_setup.php.</div>
<?php else: ?>
 <div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Événements d'audit affichés</div><div class="stat-value"><?= count($data['events']) ?></div><div class="stat-caption">60 événements récents au maximum</div></div>
  <div class="stat-card"><div class="stat-label">Actions refusées</div><div class="stat-value"><?= $denied ?></div><div class="stat-caption">Dans les événements affichés</div></div>
  <div class="stat-card"><div class="stat-label">Connexions échouées</div><div class="stat-value"><?= $failed ?></div><div class="stat-caption">Dans les tentatives affichées</div></div>
  <div class="stat-card"><div class="stat-label">Alertes de fraude</div><div class="stat-value"><?= count($data['fraud']) ?></div><div class="stat-caption">Toutes règles de détection confondues</div></div>
 </div>
 <section class="panel report-panel">
  <div class="manager-panel-heading"><div><h2>Alertes de fraude</h2><p class="muted">Une règle de détection par cas d'usage : connexion, paiement, remboursement, commande, gestion du catalogue, actions de nuit. Calculées par les vues v_fraude_* de MySQL.</p></div></div>
  <?php if ($data['fraud'] === []): ?><div class="empty-report">Aucune alerte : aucune règle de fraude n'est déclenchée.</div>
  <?php else: ?><div class="simple-table-wrap"><table class="simple-table report-table"><thead><tr><th>Scénario</th><th>Cas d'usage</th><th>Cible</th><th>Détail</th><th>Détecté le</th></tr></thead><tbody>
  <?php foreach ($data['fraud'] as $alert): $cible = (string)$alert['cible']; ?><tr>
   <td><span class="manager-status manager-status-inactive"><?= h((string)$alert['scenario']) ?></span></td>
   <td><?= h((string)$alert['cas_usage']) ?></td>
   <td><span class="report-code"><?= h(str_contains($cible, '@') ? auditor_mask_email($cible) : $cible) ?></span></td>
   <td><?= h((string)$alert['detail']) ?></td>
   <td><?= h((string)($alert['detecte_le'] ?? '—')) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
 </section>
 <section class="panel report-panel">
  <div class="manager-panel-heading"><div><h2>Actions et accès</h2><p class="muted">Date, compte, action, cible et résultat.</p></div></div>
  <form class="report-filters" method="get" action="audit.php"><label for="outcome">Résultat</label>
   <select name="outcome" id="outcome"><option value="">Tous</option>
    <?php foreach (['success'=>'Succès','failure'=>'Échec','denied'=>'Refusé'] as $k=>$v): ?><option value="<?= h($k) ?>" <?= $outcome === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?>
   </select><label for="attempts">Connexions</label><select name="attempts" id="attempts"><option value="">Toutes</option>
   <option value="success" <?= $attemptsFilter === 'success' ? 'selected' : '' ?>>Réussies</option><option value="failure" <?= $attemptsFilter === 'failure' ? 'selected' : '' ?>>Échouées</option></select>
   <button type="submit" class="btn btn-primary">Filtrer</button><a href="audit.php" class="btn btn-light">Réinitialiser</a>
  </form>
  <?php if ($data['events'] === []): ?><div class="empty-report">Aucun événement d'audit disponible.</div>
  <?php else: ?><div class="simple-table-wrap"><table class="simple-table report-table"><thead><tr><th>Date</th><th>Utilisateur ID</th><th>Compte BD</th><th>Action</th><th>Ressource</th><th>Résultat</th></tr></thead><tbody>
  <?php foreach ($data['events'] as $event): ?><tr><td><?= h((string)$event['occurred_at']) ?></td>
   <td><?= $event['actor_user_id'] === null ? '—' : '#'.(int)$event['actor_user_id'] ?></td>
   <td><span class="report-code"><?= h((string)$event['db_account']) ?></span></td>
   <td><?= h((string)$event['action']) ?></td>
   <td><?= h((string)$event['resource_type']) ?><?= $event['resource_id'] === null ? '' : ' · '.h((string)$event['resource_id']) ?></td>
   <td><span class="manager-status <?= $event['outcome'] === 'success' ? 'manager-status-active' : 'manager-status-inactive' ?>"><?= h((string)$event['outcome']) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
 </section>
 <section class="panel report-panel report-second">
  <div class="manager-panel-heading"><div><h2>Tentatives de connexion</h2><p class="muted">E-mails et adresses IP partiellement masqués dans l'interface.</p></div></div>
  <?php if ($data['logins'] === []): ?><div class="empty-report">Aucune tentative disponible.</div>
  <?php else: ?><div class="simple-table-wrap"><table class="simple-table report-table"><thead><tr><th>Date</th><th>Compte</th><th>IP</th><th>Utilisateur ID</th><th>Résultat</th><th>Raison</th></tr></thead><tbody>
  <?php foreach ($data['logins'] as $attempt): ?><tr><td><?= h((string)$attempt['attempted_at']) ?></td>
   <td><?= h(auditor_mask_email((string)$attempt['attempted_email'])) ?></td>
   <td><?= h(auditor_mask_ip((string)$attempt['ip_address'])) ?></td>
   <td><?= $attempt['user_id'] === null ? '—' : '#'.(int)$attempt['user_id'] ?></td>
   <td><span class="manager-status <?= (int)$attempt['success'] === 1 ? 'manager-status-active' : 'manager-status-inactive' ?>"><?= (int)$attempt['success'] === 1 ? 'Succès' : 'Échec' ?></span></td>
   <td><?= h((string)($attempt['failure_reason'] ?? '—')) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
 </section>
 <p class="small-note report-note">Pour les investigations complètes, le DBA peut consulter les journaux originaux dans l'environnement autorisé.</p>
<?php endif; ?>
<?php page_end(); ?>
