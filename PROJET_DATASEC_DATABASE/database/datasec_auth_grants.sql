-- PROJET DATASEC - Phase 3 (authentification) : droits supplementaires pour ds_app.
-- A lancer UNE FOIS, en DBA, apres datasec_secure_setup.php (qui cree ds_app_auth_role).
-- Pourquoi : pour bloquer un compte apres plusieurs echecs, l'application doit
-- COMPTER les tentatives recentes. Elle avait seulement le droit d'en ecrire.
-- Moindre privilege : lecture limitee aux colonnes utiles au comptage,
-- toujours aucun UPDATE ni DELETE (l'application ne peut pas effacer les traces).
USE datasec_ecommerce;

GRANT SELECT (attempted_email, ip_address, success, attempted_at)
 ON datasec_ecommerce.login_attempts TO 'ds_app_auth_role'@'localhost';

SHOW GRANTS FOR 'ds_app'@'localhost' USING 'ds_app_auth_role'@'localhost';
