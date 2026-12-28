-- PROJET DATASEC: application roles and fictional product catalog.
-- No MySQL users, passwords, encryption keys, or personal data.
-- Existing rows are preserved; missing rows are inserted by unique name/SKU.
SET NAMES utf8mb4;
USE datasec_ecommerce;
START TRANSACTION;

INSERT INTO roles (role_name, description)
SELECT 'admin', 'Administration des comptes et de l application'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE role_name='admin');
INSERT INTO roles (role_name, description)
SELECT 'catalog_manager', 'Gestion du catalogue et du stock'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE role_name='catalog_manager');
INSERT INTO roles (role_name, description)
SELECT 'accountant', 'Consultation financiere et suivi des paiements'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE role_name='accountant');
INSERT INTO roles (role_name, description)
SELECT 'auditor', 'Consultation des traces de securite'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE role_name='auditor');
INSERT INTO roles (role_name, description)
SELECT 'customer', 'Acces a son profil et a ses propres commandes'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE role_name='customer');

INSERT INTO categories (category_name, description)
SELECT 'Informatique', 'Materiel informatique fictif pour les demonstrations'
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Informatique');
INSERT INTO categories (category_name, description)
SELECT 'Accessoires', 'Accessoires fictifs pour les demonstrations'
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Accessoires');
INSERT INTO categories (category_name, description)
SELECT 'Bureautique', 'Equipements de bureau fictifs'
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Bureautique');

INSERT INTO products (category_id,sku,product_name,description,unit_price,stock_quantity)
SELECT c.category_id, 'DS-PC-001', 'Ordinateur portable Demo', 'Produit fictif', 6500.00, 12
FROM categories c WHERE c.category_name='Informatique'
AND NOT EXISTS (SELECT 1 FROM products WHERE sku='DS-PC-001');
INSERT INTO products (category_id,sku,product_name,description,unit_price,stock_quantity)
SELECT c.category_id, 'DS-SCR-001', 'Ecran Demo 24 pouces', 'Produit fictif', 1500.00, 20
FROM categories c WHERE c.category_name='Informatique'
AND NOT EXISTS (SELECT 1 FROM products WHERE sku='DS-SCR-001');
INSERT INTO products (category_id,sku,product_name,description,unit_price,stock_quantity)
SELECT c.category_id, 'DS-MOU-001', 'Souris Demo', 'Produit fictif', 120.00, 50
FROM categories c WHERE c.category_name='Accessoires'
AND NOT EXISTS (SELECT 1 FROM products WHERE sku='DS-MOU-001');
INSERT INTO products (category_id,sku,product_name,description,unit_price,stock_quantity)
SELECT c.category_id, 'DS-KEY-001', 'Clavier Demo', 'Produit fictif', 250.00, 35
FROM categories c WHERE c.category_name='Accessoires'
AND NOT EXISTS (SELECT 1 FROM products WHERE sku='DS-KEY-001');
INSERT INTO products (category_id,sku,product_name,description,unit_price,stock_quantity)
SELECT c.category_id, 'DS-PRN-001', 'Imprimante Demo', 'Produit fictif', 1800.00, 8
FROM categories c WHERE c.category_name='Bureautique'
AND NOT EXISTS (SELECT 1 FROM products WHERE sku='DS-PRN-001');
INSERT INTO products (category_id,sku,product_name,description,unit_price,stock_quantity)
SELECT c.category_id, 'DS-SCN-001', 'Scanner Demo', 'Produit fictif', 900.00, 10
FROM categories c WHERE c.category_name='Bureautique'
AND NOT EXISTS (SELECT 1 FROM products WHERE sku='DS-SCN-001');

COMMIT;

SELECT 'tables' AS verification, COUNT(*) AS actual, 10 AS expected
FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'
UNION ALL SELECT 'foreign_keys', COUNT(*), 7
FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND constraint_type='FOREIGN KEY'
UNION ALL SELECT 'checks', COUNT(*), 14
FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND constraint_type='CHECK';

SELECT table_name,constraint_name,enforced FROM information_schema.table_constraints
WHERE constraint_schema=DATABASE() AND constraint_type='CHECK'
ORDER BY table_name,constraint_name;

SELECT 'roles' AS entity,COUNT(*) AS actual,5 AS expected FROM roles
UNION ALL SELECT 'categories',COUNT(*),3 FROM categories
UNION ALL SELECT 'products',COUNT(*),6 FROM products;

SELECT role_id,role_name,description FROM roles ORDER BY role_id;
SELECT p.sku,p.product_name,c.category_name,p.unit_price,p.stock_quantity
FROM products p JOIN categories c ON c.category_id=p.category_id ORDER BY p.sku;
-- These checks inventory the schema; behavioral privilege/security tests follow later.
