<?php
declare(strict_types=1);
/**
 * LOT 5 — Vue d'administration, volontairement en lecture seule.
 * RBAC v2 : lecture avec le compte ds_app_admin, uniquement sur les vues
 * v_admin_resume, v_admin_roles et v_admin_comptes. L'e-mail est masqué PAR LA BASE :
 * l'administrateur ne peut pas obtenir l'adresse complète, ni un hachage, ni un téléphone.
 * Vérification du rôle applicatif à chaque appel (défense en profondeur).
 */
require_once __DIR__ . '/role_readonly.php';

function admin_overview(string $roleFilter = '', string $statusFilter = ''): array
{
    $allowedRoles = ['', 'admin', 'catalog_manager', 'accountant', 'auditor', 'customer'];
    if (!in_array($roleFilter, $allowedRoles, true)
        || !in_array($statusFilter, ['', 'active', 'inactive'], true)) {
        throw new InvalidArgumentException('Filtre invalide.');
    }
    return readonly_role_query('admin', static function (string $profile) use ($roleFilter, $statusFilter): array {
        $summary = qp($profile,
            'SELECT total_accounts, active_accounts, inactive_accounts FROM v_admin_resume'
        )->fetch();
        $roleCounts = qp($profile,
            'SELECT role_name, account_count FROM v_admin_roles ORDER BY role_id'
        )->fetchAll();

        $filters = [];
        $params = [];
        if ($roleFilter !== '') {
            $filters[] = 'role_name = ?';
            $params[] = $roleFilter;
        }
        if ($statusFilter !== '') {
            $filters[] = 'is_active = ?';
            $params[] = $statusFilter === 'active' ? 1 : 0;
        }
        // Seules les constantes ci-dessus influencent la structure de la requête.
        $where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';
        $accounts = qp($profile,
            'SELECT user_id, full_name, email_masque AS email, is_active, role_name
             FROM v_admin_comptes
             ' . $where . '
             ORDER BY user_id ASC LIMIT 60',
            $params
        )->fetchAll();
        return [
            'summary' => $summary,
            'roles' => $roleCounts,
            'accounts' => $accounts,
        ];
    });
}

/** L'e-mail arrive déjà masqué par la vue ; on garantit le masquage même si la vue changeait. */
function admin_mask_email(string $email): string
{
    $at = strrpos($email, '@');
    if ($at === false) {
        return '***';
    }
    $local = substr($email, 0, $at);
    return ($local === '' ? '*' : substr($local, 0, 1) . '***') . substr($email, $at);
}
