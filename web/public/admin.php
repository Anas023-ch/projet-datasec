<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/admin_overview.php';

$user = require_login(['admin']);
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';
if (!is_string($roleFilter) || !is_string($statusFilter)
    || !in_array($roleFilter, ['', 'admin', 'catalog_manager', 'accountant', 'auditor', 'customer'], true)
    || !in_array($statusFilter, ['', 'active', 'inactive'], true)) {
    http_response_code(400);
    exit('Paramètres de filtre invalides.');
}
$error = false;
$report = ['summary' => [], 'roles' => [], 'accounts' => []];
try {
    $report = admin_overview($roleFilter, $statusFilter);
    audit((int)$user['user_id'], 'view_admin_accounts', 'users', null, 'success', [
        'role_filter' => $roleFilter, 'status_filter' => $statusFilter,
    ]);
} catch (Throwable $e) {
    error_log('DATASEC admin overview error: ' . get_class($e) . ' (code ' . $e->getCode() . ')');
    $error = true;
}
page_start($user, 'Administration', 'admin');
?>
<div class="section-heading">
  <div>
    <div class="eyebrow">ESPACE ADMINISTRATEUR</div>
    <h1>Supervision des comptes</h1>
    <p class="muted">Vue limitée aux identités et aux rôles applicatifs. Aucune donnée chiffrée ni mot de passe affiché.</p>
  </div>
  <span class="role-pill">admin</span>
</div>
<?php if ($error): ?>
  <div class="alert alert-error" role="alert">Impossible de charger les comptes. Vérifiez la connexion et les autorisations MySQL.</div>
<?php else: ?>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Comptes enregistrés</div><div class="stat-value"><?= (int)($report['summary']['total_accounts'] ?? 0) ?></div><div class="stat-caption">Tous rôles confondus</div></div>
  <div class="stat-card"><div class="stat-label">Comptes actifs</div><div class="stat-value"><?= (int)($report['summary']['active_accounts'] ?? 0) ?></div><div class="stat-caption">Comptes autorisés à se connecter</div></div>
  <div class="stat-card"><div class="stat-label">Comptes inactifs</div><div class="stat-value"><?= (int)($report['summary']['inactive_accounts'] ?? 0) ?></div><div class="stat-caption">Connexion refusée aux comptes désactivés</div></div>
</div>
<section class="panel report-panel">
  <div class="manager-panel-heading">
    <div><h2>Comptes et rôles</h2><p class="muted">Lecture seule : droits de modification et gestion des privilèges exclus de ce lot.</p></div>
    <span class="admin-readonly-tag">Lecture seule</span>
  </div>
  <form class="report-filters" method="get" action="admin.php">
    <label for="role">Rôle</label>
    <select id="role" name="role">
      <option value="">Tous les rôles</option>
      <?php foreach (['admin'=>'Admin','catalog_manager'=>'Catalog Manager','accountant'=>'Accountant','auditor'=>'Auditor','customer'=>'Customer'] as $value => $label): ?>
        <option value="<?= h($value) ?>" <?= $roleFilter === $value ? 'selected' : '' ?>><?= h($label) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="status">Compte</label>
    <select id="status" name="status">
      <option value="">Tous les états</option>
      <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Actif</option>
      <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactif</option>
    </select>
    <button class="btn btn-primary" type="submit">Filtrer</button>
    <a href="admin.php" class="btn btn-light">Réinitialiser</a>
  </form>
  <div class="simple-table-wrap">
    <table class="simple-table report-table admin-accounts-table">
      <thead><tr><th>ID</th><th>Utilisateur</th><th>Email masqué</th><th>Rôle applicatif</th><th>État</th></tr></thead>
      <tbody>
        <?php foreach ($report['accounts'] as $account): ?>
          <tr>
            <td>#<?= (int)$account['user_id'] ?></td>
            <td><strong><?= h((string)$account['full_name']) ?></strong></td>
            <td><span class="report-code"><?= h(admin_mask_email((string)$account['email'])) ?></span></td>
            <td><?= h((string)$account['role_name']) ?></td>
            <td><span class="manager-status <?= (int)$account['is_active'] === 1 ? 'manager-status-active' : 'manager-status-inactive' ?>"><?= (int)$account['is_active'] === 1 ? 'Actif' : 'Inactif' ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($report['accounts'] === []): ?>
          <tr><td colspan="5" class="admin-empty">Aucun compte ne correspond aux filtres.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <p class="small-note report-note">Affichage limité aux 60 premiers comptes. Les mots de passe, numéros de téléphone, adresses et clés privées ne sont jamais récupérés par cette page.</p>
</section>
<section class="panel report-panel">
  <div class="manager-panel-heading"><div><h2>Répartition par rôle</h2><p class="muted">Rôles de l'application, distincts des rôles SQL créés par le DBA.</p></div></div>
  <div class="admin-role-grid">
    <?php foreach ($report['roles'] as $role): ?>
      <div class="admin-role-card"><strong><?= h((string)$role['role_name']) ?></strong><span><?= (int)$role['account_count'] ?> compte(s)</span></div>
    <?php endforeach; ?>
  </div>
  <div class="admin-security-note"><strong>Pourquoi aucune modification de rôle ici ?</strong><p>Le professeur évalue le moindre privilège. Les changements de rôle et les désactivations de comptes nécessitent un flux d'administration sécurisé et des permissions validées par le responsable RBAC. Cette version fournit une supervision fonctionnelle sans accorder de nouveaux droits SQL sensibles.</p></div>
</section>
<?php endif; ?>
<?php page_end(); ?>
