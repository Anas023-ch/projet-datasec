-- PROJET DATASEC - E-commerce schema
-- Creates missing tables only. Does not drop tables or delete data.
-- Existing tables are preserved; compare their definitions after import.
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS datasec_ecommerce
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE datasec_ecommerce;

CREATE TABLE IF NOT EXISTS roles (
 role_id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 role_name VARCHAR(30) NOT NULL UNIQUE,
 description VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
 user_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 role_id TINYINT UNSIGNED NOT NULL,
 full_name VARCHAR(120) NOT NULL,
 email VARCHAR(254) NOT NULL UNIQUE,
 password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 phone_ciphertext VARBINARY(512) NULL,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE RESTRICT,
 CONSTRAINT chk_users_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_addresses (
 address_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 label VARCHAR(50) NOT NULL DEFAULT 'Principal',
 address_ciphertext BLOB NOT NULL,
 encryption_key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_addresses_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
 category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 category_name VARCHAR(100) NOT NULL UNIQUE,
 description VARCHAR(500) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
 product_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 category_id INT UNSIGNED NOT NULL,
 sku VARCHAR(50) NOT NULL UNIQUE,
 product_name VARCHAR(150) NOT NULL,
 description TEXT NULL,
 unit_price DECIMAL(12,2) NOT NULL,
 stock_quantity INT NOT NULL DEFAULT 0,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT,
 CONSTRAINT chk_products_price CHECK (unit_price >= 0),
 CONSTRAINT chk_products_stock CHECK (stock_quantity >= 0),
 CONSTRAINT chk_products_active CHECK (is_active IN (0,1)),
 INDEX idx_products_name (product_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
 order_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_reference VARCHAR(40) NOT NULL UNIQUE,
 customer_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 currency CHAR(3) NOT NULL DEFAULT 'MAD',
 shipping_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
 shipping_address_ciphertext BLOB NOT NULL,
 encryption_key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES users(user_id) ON DELETE RESTRICT,
 CONSTRAINT chk_orders_status CHECK (status IN ('pending','confirmed','shipped','delivered','cancelled')),
 CONSTRAINT chk_orders_shipping CHECK (shipping_fee >= 0),
 CONSTRAINT chk_orders_currency CHECK (currency = 'MAD'),
 INDEX idx_orders_customer_date (customer_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
 order_item_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 quantity INT NOT NULL,
 unit_price DECIMAL(12,2) NOT NULL,
 line_total DECIMAL(22,2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
 CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE RESTRICT,
 CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE RESTRICT,
 CONSTRAINT uq_items_order_product UNIQUE (order_id,product_id),
 CONSTRAINT chk_items_quantity CHECK (quantity > 0),
 CONSTRAINT chk_items_price CHECK (unit_price >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
 payment_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL,
 payment_reference VARCHAR(100) NOT NULL UNIQUE,
 amount DECIMAL(12,2) NOT NULL,
 payment_method VARCHAR(30) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 paid_at TIMESTAMP NULL DEFAULT NULL,
 CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE RESTRICT,
 CONSTRAINT chk_payments_amount CHECK (amount > 0),
 CONSTRAINT chk_payments_method CHECK (payment_method IN ('card_simulated','bank_transfer','cash_on_delivery')),
 CONSTRAINT chk_payments_status CHECK (status IN ('pending','succeeded','failed','refunded'))
) ENGINE=InnoDB;

-- Audit IDs intentionally have no user FK: preserve historical references.
-- These tables require logging code and restrictive grants in later stages.
CREATE TABLE IF NOT EXISTS audit_logs (
 audit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor_user_id BIGINT UNSIGNED NULL,
 db_account VARCHAR(288) NOT NULL,
 action VARCHAR(60) NOT NULL,
 resource_type VARCHAR(60) NOT NULL,
 resource_id VARCHAR(100) NULL,
 outcome VARCHAR(10) NOT NULL,
 ip_address VARCHAR(45) NULL,
 details JSON NULL,
 occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CONSTRAINT chk_audit_outcome CHECK (outcome IN ('success','failure','denied')),
 INDEX idx_audit_actor_time (actor_user_id,occurred_at),
 INDEX idx_audit_resource (resource_type,resource_id),
 INDEX idx_audit_time (occurred_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
 attempt_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 attempted_email VARCHAR(254) NOT NULL,
 ip_address VARCHAR(45) NOT NULL,
 success BOOLEAN NOT NULL,
 failure_reason VARCHAR(50) NULL,
 attempted_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CONSTRAINT chk_login_success CHECK (success IN (0,1)),
 INDEX idx_login_email_time (attempted_email,attempted_at),
 INDEX idx_login_ip_time (ip_address,attempted_at),
 INDEX idx_login_user_time (user_id,attempted_at)
) ENGINE=InnoDB;

SHOW TABLES;
SELECT COUNT(*) AS number_of_tables FROM information_schema.tables
 WHERE table_schema='datasec_ecommerce' AND table_type='BASE TABLE';
-- Structure inventory: successful CREATE alone does not verify existing tables.
SELECT table_name,column_name,column_type,is_nullable,column_key,extra
 FROM information_schema.columns WHERE table_schema='datasec_ecommerce'
 ORDER BY table_name,ordinal_position;
