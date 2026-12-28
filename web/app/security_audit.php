<?php
declare(strict_types=1);
/**
 * Lot 4 - consultation en lecture seule pour le rôle auditor.
 * RBAC v2 : lecture avec le compte ds_app_audit, uniquement sur les vues
 * v_audit_evenements, v_audit_connexions et v_fraude_* (aucun accès direct aux tables,
 * aucune modification ni suppression possible des journaux).
 */
require_once __DIR__ . '/role_readonly.php';

function auditor_recent_events(string $outcome = '', string $attempts = ''): array
{
    if (!in_array($outcome, ['', 'success', 'failure', 'denied'], true)
        || !in_array($attempts, ['', 'success', 'failure'], true)) {
        throw new InvalidArgumentException('Filtres invalides.');
    }
    return readonly_role_query('auditor', static function (string $profile) use ($outcome, $attempts): array {
        $auditWhere = $outcome === '' ? '' : 'WHERE outcome = ?';
        $auditParams = $outcome === '' ? [] : [$outcome];
        // La vue exclut la colonne 'details' (JSON libre) pour ne révéler aucun contenu privé.
        $events = qp($profile,
            'SELECT audit_id, actor_user_id, db_account, action, resource_type,
                    resource_id, outcome, occurred_at
             FROM v_audit_evenements ' . $auditWhere . '
             ORDER BY occurred_at DESC, audit_id DESC LIMIT 60',
            $auditParams
        )->fetchAll();
        $loginWhere = $attempts === '' ? '' : 'WHERE success = ?';
        $loginParams = $attempts === '' ? [] : [$attempts === 'success' ? 1 : 0];
        $logins = qp($profile,
            'SELECT attempt_id, user_id, attempted_email, ip_address, success,
                    failure_reason, attempted_at
             FROM v_audit_connexions ' . $loginWhere . '
             ORDER BY attempted_at DESC, attempt_id DESC LIMIT 60',
            $loginParams
        )->fetchAll();
        // Détection de fraude : une ligne par alerte, tous cas d'usage confondus.
        $fraud = qp($profile,
            'SELECT scenario, cas_usage, cible, detail, detecte_le
             FROM v_fraude_alertes
             ORDER BY detecte_le IS NULL, detecte_le DESC LIMIT 100'
        )->fetchAll();
        return ['events' => $events, 'logins' => $logins, 'fraud' => $fraud];
    });
}

/** Affichage masqué de l'e-mail ; les valeurs originales restent dans MySQL. */
function auditor_mask_email(string $email): string
{
    $at = strrpos($email, '@');
    if ($at === false) {
        return '***';
    }
    $local = substr($email, 0, $at);
    return ($local === '' ? '*' : substr($local, 0, 1) . '***') . substr($email, $at);
}

/** IP partiellement masquée : affichage pédagogique, pas une exportation brute. */
function auditor_mask_ip(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $p = explode('.', $ip);
        return $p[0] . '.' . $p[1] . '.x.x';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return substr($ip, 0, 4) . ':…';
    }
    return '—';
}
