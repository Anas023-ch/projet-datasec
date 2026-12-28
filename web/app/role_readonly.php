<?php
declare(strict_types=1);
/**
 * Acces en lecture seule pour les pages Finance / Audit / Administration.
 *
 * RBAC v2 : l'ancienne version activait temporairement un role MySQL sur ds_app
 * (SET ROLE). Or ds_app detenait alors tous ces roles : n'importe quelle requete
 * executee par ds_app pouvait faire SET ROLE ALL. Desormais, chaque fonction a son
 * propre compte MySQL (ds_app_finance, ds_app_audit, ds_app_admin) qui ne lit que ses vues.
 *
 * Cette fonction verifie toujours le role applicatif de la session (defense en profondeur),
 * puis donne au rappel la connexion du compte dedie. Aucune entree utilisateur ne choisit le compte.
 */
require_once __DIR__ . '/auth.php';

function readonly_role_query(string $expectedAppRole, callable $callback): mixed
{
    $profiles = [
        'accountant' => 'finance',
        'auditor'    => 'audit',
        'admin'      => 'admin',
    ];
    $user = current_user();
    if ($user === null || ($user['role'] ?? null) !== $expectedAppRole
        || !array_key_exists($expectedAppRole, $profiles)) {
        throw new DomainException('Accès réservé à ce rôle.');
    }
    return $callback($profiles[$expectedAppRole]); // liste blanche, jamais fournie par GET/POST
}
