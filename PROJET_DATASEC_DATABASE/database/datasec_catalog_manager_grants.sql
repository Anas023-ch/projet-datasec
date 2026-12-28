-- DATASEC SHOP - LOT 3 - Permissions pour le gestionnaire du catalogue.
-- Script additionnel. Ne modifie AUCUN script original de Ghali ou Nada.
-- A appliquer uniquement dans la base locale de test APRES les scripts de base.
-- A faire valider par le membre responsable du RBAC avant integration au projet commun.
USE datasec_ecommerce;

CREATE ROLE IF NOT EXISTS 'ds_app_catalog_write_role'@'localhost';

-- Produits seulement ; pas de DELETE, pas d'UPDATE sur users/orders/payments.
GRANT INSERT (category_id, sku, product_name, description, unit_price, stock_quantity, is_active),
      UPDATE (category_id, sku, product_name, description, unit_price, stock_quantity, is_active)
ON datasec_ecommerce.products TO 'ds_app_catalog_write_role'@'localhost';

GRANT 'ds_app_catalog_write_role'@'localhost' TO 'ds_app'@'localhost';

-- NE PAS modifier le DEFAULT ROLE ; ce rôle est activé temporairement en PHP
-- uniquement pour un POST vérifié du gestionnaire de catalogue.
SHOW GRANTS FOR 'ds_app_catalog_write_role'@'localhost';
SHOW GRANTS FOR 'ds_app'@'localhost';
