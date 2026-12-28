-- DATASEC SHOP - LOT 4 / finance et audit (lecture seule).
-- Script COMPLEMENTAIRE, à faire valider par le responsable RBAC.
-- Requiert les 3 roles MySQL d'origine et le compte ds_app (déjà créés).
-- N'ajoute aucun droit INSERT, UPDATE, DELETE, ni accès aux données chiffrées.
-- Les rôles ne sont PAS définis comme rôles par défaut.
USE datasec_ecommerce;

GRANT 'ds_finance_role'@'localhost', 'ds_audit_role'@'localhost'
    TO 'ds_app'@'localhost';

-- Garder les rôles par défaut existants (auth + commandes).
-- Le PHP active temporairement le rôle approprié uniquement après contrôle
-- de la session : require_login(['accountant']) ou require_login(['auditor']).
SHOW GRANTS FOR 'ds_app'@'localhost';
SHOW GRANTS FOR 'ds_finance_role'@'localhost';
SHOW GRANTS FOR 'ds_audit_role'@'localhost';
