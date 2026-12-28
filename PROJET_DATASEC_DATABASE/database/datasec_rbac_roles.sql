-- PROJET DATASEC - Database roles, separate from the application roles table.
-- Run using the project's DBA account. Creates roles and grants only.
-- Existing privileges are not removed; review SHOW GRANTS on repeat runs.
USE datasec_ecommerce;

CREATE ROLE IF NOT EXISTS
 'ds_catalog_role'@'localhost',
 'ds_finance_role'@'localhost',
 'ds_audit_role'@'localhost';

-- Catalog: view, add and edit products/categories. Archive with is_active.
-- No DELETE, DDL, account management or access to customer/security tables.
GRANT SELECT ON datasec_ecommerce.categories TO 'ds_catalog_role'@'localhost';
GRANT INSERT (category_name,description), UPDATE (category_name,description)
 ON datasec_ecommerce.categories TO 'ds_catalog_role'@'localhost';
GRANT SELECT ON datasec_ecommerce.products TO 'ds_catalog_role'@'localhost';
GRANT INSERT (category_id,sku,product_name,description,unit_price,stock_quantity,is_active),
 UPDATE (category_id,sku,product_name,description,unit_price,stock_quantity,is_active)
 ON datasec_ecommerce.products TO 'ds_catalog_role'@'localhost';

-- Finance: read selected financial columns only; no addresses/password hashes.
-- SELECT * on orders is intentionally denied because it includes other columns.
GRANT SELECT (order_id,order_reference,status,currency,shipping_fee,created_at,updated_at)
 ON datasec_ecommerce.orders TO 'ds_finance_role'@'localhost';
GRANT SELECT (order_id,product_id,quantity,unit_price,line_total)
 ON datasec_ecommerce.order_items TO 'ds_finance_role'@'localhost';
GRANT SELECT (payment_id,order_id,payment_reference,amount,payment_method,status,created_at,paid_at)
 ON datasec_ecommerce.payments TO 'ds_finance_role'@'localhost';

-- Audit: read security records only; cannot modify or erase evidence.
-- Login attempts contain personal information; access is reserved for auditors.
GRANT SELECT ON datasec_ecommerce.audit_logs TO 'ds_audit_role'@'localhost';
GRANT SELECT ON datasec_ecommerce.login_attempts TO 'ds_audit_role'@'localhost';

SHOW GRANTS FOR 'ds_catalog_role'@'localhost';
SHOW GRANTS FOR 'ds_finance_role'@'localhost';
SHOW GRANTS FOR 'ds_audit_role'@'localhost';

-- Inventory only: these roles still need assignment to individual DB accounts.
-- Effective permissions must be tested by connecting as those accounts,
-- not as root (SET ROLE does not remove root's direct privileges).
-- Customer ownership filtering and PHP service accounts are separate next steps.
