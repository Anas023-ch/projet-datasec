-- DATASEC SHOP / CONTRIBUTION APPLICATION - LOT 2
-- Nouvelle extension ISOLÉE : ne modifie pas les scripts SQL de Ghali.
-- À exécuter par le DBA sur une copie locale, après datasec_secure_setup.php et datasec_auth_grants.sql.
-- Ce rôle de service donne uniquement les colonnes nécessaires au parcours de commande fictive.
-- Les contrôles customer/ownership restent OBLIGATOIRES côté PHP (require_login et WHERE customer_id = ?).
USE datasec_ecommerce;

CREATE ROLE IF NOT EXISTS 'ds_app_store_role'@'localhost';

-- Voir uniquement ses commandes via le filtrage imposé dans le backend PHP.
GRANT SELECT (order_id,order_reference,customer_id,status,currency,shipping_fee,created_at)
 ON datasec_ecommerce.orders TO 'ds_app_store_role'@'localhost';
GRANT SELECT (order_item_id,order_id,product_id,quantity,unit_price,line_total)
 ON datasec_ecommerce.order_items TO 'ds_app_store_role'@'localhost';
GRANT SELECT (order_id,status,amount)
 ON datasec_ecommerce.payments TO 'ds_app_store_role'@'localhost';

-- Création d'une commande fictive, sans UPDATE ou DELETE des commandes ni des paiements.
GRANT INSERT (order_reference,customer_id,status,shipping_fee,shipping_address_ciphertext,encryption_key_version)
 ON datasec_ecommerce.orders TO 'ds_app_store_role'@'localhost';
GRANT INSERT (order_id,product_id,quantity,unit_price)
 ON datasec_ecommerce.order_items TO 'ds_app_store_role'@'localhost';
GRANT INSERT (order_id,payment_reference,amount,payment_method,status)
 ON datasec_ecommerce.payments TO 'ds_app_store_role'@'localhost';

-- Pour réserver les quantités, sans autoriser la modification des prix ou des noms.
GRANT UPDATE (stock_quantity) ON datasec_ecommerce.products TO 'ds_app_store_role'@'localhost';

GRANT 'ds_app_store_role'@'localhost' TO 'ds_app'@'localhost';
-- IMPORTANT : conserver le rôle d'authentification déjà présent !
SET DEFAULT ROLE 'ds_app_auth_role'@'localhost','ds_app_store_role'@'localhost' TO 'ds_app'@'localhost';

SHOW GRANTS FOR 'ds_app'@'localhost' USING 'ds_app_auth_role'@'localhost','ds_app_store_role'@'localhost';
