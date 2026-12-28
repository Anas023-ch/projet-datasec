<?php
declare(strict_types=1);
/**
 * Lot 4 - Vue finances des paiements fictifs.
 * RBAC v2 : lecture avec le compte ds_app_finance, uniquement sur les vues
 * v_finance_commandes et v_finance_lignes (aucune donnee personnelle, aucune table).
 * Les chiffres affichés portent sur les 40 commandes les plus récentes.
 */
require_once __DIR__ . '/role_readonly.php';

function finance_recent_orders(string $status = ''): array
{
    $allowed = ['', 'pending', 'confirmed', 'shipped', 'delivered', 'cancelled'];
    if (!in_array($status, $allowed, true)) {
        throw new InvalidArgumentException('Filtre de commande invalide.');
    }
    return readonly_role_query('accountant', static function (string $profile) use ($status): array {
        $conditions = $status === '' ? '' : 'WHERE order_status = ?';
        $params = $status === '' ? [] : [$status];
        $rows = qp($profile,
            'SELECT order_id, order_reference, order_status, currency, shipping_fee, created_at,
                    payment_reference, amount, payment_method, payment_status, paid_at
             FROM v_finance_commandes
             ' . $conditions . '
             ORDER BY created_at DESC, order_id DESC
             LIMIT 40',
            $params
        )->fetchAll();
        if ($rows === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map(static fn (array $r): int => (int)$r['order_id'], $rows)));
        $holders = implode(',', array_fill(0, count($ids), '?'));
        // Liste fermée de marqueurs : aucun paramètre utilisateur dans le SQL.
        $lines = qp($profile,
            'SELECT order_id, product_id, quantity, unit_price, line_total
             FROM v_finance_lignes WHERE order_id IN (' . $holders . ')
             ORDER BY order_id, product_id LIMIT 500',
            $ids
        )->fetchAll();
        $linesByOrder = [];
        foreach ($lines as $line) {
            $linesByOrder[(int)$line['order_id']][] = $line;
        }
        foreach ($rows as &$row) {
            $row['lines'] = $linesByOrder[(int)$row['order_id']] ?? [];
        }
        unset($row);
        return $rows;
    });
}

function finance_amount(float|int|string|null $amount): string
{
    return $amount === null ? '—' : number_format((float)$amount, 2, ',', ' ') . ' MAD';
}
