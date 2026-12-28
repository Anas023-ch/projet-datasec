-- PROJET DATASEC - RBAC v2 (1/2) : vues par cas d'usage + detection de fraude.
-- Reponse aux remarques du professeur :
--   1. "des vues dans le RBAC"        -> chaque fonction lit des VUES, jamais les tables ;
--   2. "pour chaque cas d'usage, la fraude" -> une vue de detection par scenario de fraude.
-- A lancer en DBA (root), une fois, AVANT scripts/datasec_rbac_v2_setup.php.
-- Relancable sans risque (CREATE OR REPLACE / IF NOT EXISTS).
-- Les vues sont en SQL SECURITY DEFINER : un compte qui a SELECT sur la vue la lit
-- sans avoir aucun droit sur les tables qu'elle utilise.
USE datasec_ecommerce;

-- ---------------------------------------------------------------------------
-- A. Historique des prix (necessaire pour detecter les baisses de prix suspectes)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product_price_history (
  history_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  old_price DECIMAL(12,2) NOT NULL,
  new_price DECIMAL(12,2) NOT NULL,
  changed_by VARCHAR(288) NOT NULL,           -- compte MySQL de la session (USER()), non falsifiable par l'application
  changed_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT fk_price_history_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  INDEX idx_price_history_time (changed_at)
) ENGINE=InnoDB;

DROP TRIGGER IF EXISTS trg_products_price_history;
DELIMITER //
CREATE TRIGGER trg_products_price_history
AFTER UPDATE ON products
FOR EACH ROW
BEGIN
  IF NEW.unit_price <> OLD.unit_price THEN
    INSERT INTO product_price_history (product_id, old_price, new_price, changed_by)
    -- USER() = compte de la session qui modifie (ex. ds_app_catalog@localhost).
    -- CURRENT_USER() renverrait ici le createur du trigger (root), inutile pour l'enquete.
    VALUES (NEW.product_id, OLD.unit_price, NEW.unit_price, USER());
  END IF;
END//
DELIMITER ;

-- ---------------------------------------------------------------------------
-- B. Vues par cas d'usage
-- ---------------------------------------------------------------------------

-- Cas d'usage "gerer le catalogue" (catalog_manager) : produits + categorie, rien d'autre.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_catalogue_gestion AS
SELECT p.product_id, p.category_id, c.category_name, p.sku, p.product_name, p.description,
       p.unit_price, p.stock_quantity, p.is_active, p.updated_at
FROM products p JOIN categories c ON c.category_id = p.category_id;

-- Cas d'usage "controler les paiements" (accountant) : montants et statuts,
-- AUCUNE donnee personnelle (ni client, ni adresse, ni e-mail).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_finance_commandes AS
SELECT o.order_id, o.order_reference, o.status AS order_status, o.currency, o.shipping_fee, o.created_at,
       p.payment_reference, p.amount, p.payment_method, p.status AS payment_status, p.paid_at
FROM orders o LEFT JOIN payments p ON p.order_id = o.order_id;

CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_finance_lignes AS
SELECT order_id, product_id, quantity, unit_price, line_total FROM order_items;

-- Cas d'usage "consulter les traces" (auditor) : sans la colonne details (JSON libre).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_audit_evenements AS
SELECT audit_id, actor_user_id, db_account, action, resource_type, resource_id, outcome, ip_address, occurred_at
FROM audit_logs;

CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_audit_connexions AS
SELECT attempt_id, user_id, attempted_email, ip_address, success, failure_reason, attempted_at
FROM login_attempts;

-- Cas d'usage "superviser les comptes" (admin) : e-mail MASQUE par la base elle-meme,
-- aucun hachage, aucun telephone. L'admin ne peut pas voir les e-mails complets.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_admin_comptes AS
SELECT u.user_id, u.full_name,
       CONCAT(LEFT(u.email, 1), '***', SUBSTRING(u.email, LOCATE('@', u.email))) AS email_masque,
       r.role_name, u.is_active, u.created_at
FROM users u JOIN roles r ON r.role_id = u.role_id;

CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_admin_roles AS
SELECT r.role_id, r.role_name, COUNT(u.user_id) AS account_count
FROM roles r LEFT JOIN users u ON u.role_id = r.role_id
GROUP BY r.role_id, r.role_name;

CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_admin_resume AS
SELECT COUNT(*) AS total_accounts,
       COALESCE(SUM(is_active = 1), 0) AS active_accounts,
       COALESCE(SUM(is_active = 0), 0) AS inactive_accounts
FROM users;

-- ---------------------------------------------------------------------------
-- C. Detection de fraude : un cas d'usage -> une fraude possible -> une vue
-- ---------------------------------------------------------------------------

-- Connexion -> force brute sur un compte (5 echecs ou plus en 24 h).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_force_brute AS
SELECT attempted_email, COUNT(*) AS nb_echecs, COUNT(DISTINCT ip_address) AS nb_ip,
       MIN(attempted_at) AS premier_echec, MAX(attempted_at) AS dernier_echec
FROM login_attempts
WHERE success = 0 AND attempted_at > NOW(6) - INTERVAL 24 HOUR
GROUP BY attempted_email
HAVING COUNT(*) >= 5;

-- Connexion -> bourrage d'identifiants : une meme IP essaie 3 comptes differents ou plus en 24 h.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_ip_multi_comptes AS
SELECT ip_address, COUNT(DISTINCT attempted_email) AS nb_comptes_vises, COUNT(*) AS nb_echecs,
       MAX(attempted_at) AS dernier_echec
FROM login_attempts
WHERE success = 0 AND attempted_at > NOW(6) - INTERVAL 24 HOUR
GROUP BY ip_address
HAVING COUNT(DISTINCT attempted_email) >= 3;

-- Paiement -> test de cartes volees : 3 paiements echoues ou plus pour un meme client.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_paiements_echoues AS
SELECT o.customer_id, COUNT(*) AS nb_paiements_echoues, MAX(p.created_at) AS dernier_echec
FROM payments p JOIN orders o ON o.order_id = p.order_id
WHERE p.status = 'failed'
GROUP BY o.customer_id
HAVING COUNT(*) >= 3;

-- Paiement -> montant paye different du total de la commande (manipulation du montant).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_montant_incoherent AS
SELECT o.order_id, o.order_reference, o.customer_id, p.payment_reference, p.amount AS montant_paye,
       t.total_lignes + o.shipping_fee AS montant_attendu
FROM orders o
JOIN payments p ON p.order_id = o.order_id
JOIN (SELECT order_id, SUM(line_total) AS total_lignes FROM order_items GROUP BY order_id) t ON t.order_id = o.order_id
WHERE p.amount <> t.total_lignes + o.shipping_fee;

-- Remboursement -> remboursements repetes pour un meme client (2 ou plus).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_remboursements AS
SELECT o.customer_id, COUNT(*) AS nb_remboursements, SUM(p.amount) AS montant_rembourse
FROM payments p JOIN orders o ON o.order_id = p.order_id
WHERE p.status = 'refunded'
GROUP BY o.customer_id
HAVING COUNT(*) >= 2;

-- Commande -> rafale : 3 commandes ou plus du meme client en moins d'une heure.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_commandes_rafale AS
SELECT o1.customer_id, o1.order_id AS premiere_commande, o1.created_at AS debut,
       COUNT(o2.order_id) AS nb_commandes_1h
FROM orders o1
JOIN orders o2 ON o2.customer_id = o1.customer_id
              AND o2.created_at >= o1.created_at
              AND o2.created_at < o1.created_at + INTERVAL 1 HOUR
GROUP BY o1.customer_id, o1.order_id, o1.created_at
HAVING COUNT(o2.order_id) >= 3;

-- Gestion du catalogue -> baisse de prix de 30 % ou plus (prix casse pour un complice).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_baisse_prix AS
SELECT h.history_id, h.product_id, p.sku, h.old_price, h.new_price,
       ROUND(100 * (h.old_price - h.new_price) / h.old_price, 1) AS baisse_pct,
       h.changed_by, h.changed_at
FROM product_price_history h JOIN products p ON p.product_id = h.product_id
WHERE h.old_price > 0 AND h.new_price <= h.old_price * 0.70;

-- Actions privilegiees -> activite entre 0 h et 6 h (hors connexion/deconnexion).
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_actions_nocturnes AS
SELECT audit_id, actor_user_id, db_account, action, resource_type, resource_id, outcome, occurred_at
FROM audit_logs
WHERE HOUR(occurred_at) < 6 AND action NOT IN ('login', 'logout', 'session_expired');

-- Synthese pour la page auditeur : une ligne par alerte, tous scenarios confondus.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW v_fraude_alertes AS
SELECT 'Force brute' AS scenario, 'Connexion' AS cas_usage, attempted_email AS cible,
       CONCAT(nb_echecs, ' echecs depuis ', nb_ip, ' IP') AS detail, dernier_echec AS detecte_le
FROM v_fraude_force_brute
UNION ALL
SELECT 'Bourrage d''identifiants', 'Connexion', ip_address,
       CONCAT(nb_comptes_vises, ' comptes vises, ', nb_echecs, ' echecs'), dernier_echec
FROM v_fraude_ip_multi_comptes
UNION ALL
SELECT 'Paiements echoues en serie', 'Paiement', CONCAT('client #', customer_id),
       CONCAT(nb_paiements_echoues, ' paiements refuses'), dernier_echec
FROM v_fraude_paiements_echoues
UNION ALL
SELECT 'Montant incoherent', 'Paiement', order_reference,
       CONCAT('paye ', montant_paye, ' MAD, attendu ', montant_attendu, ' MAD'), NULL
FROM v_fraude_montant_incoherent
UNION ALL
SELECT 'Remboursements repetes', 'Remboursement', CONCAT('client #', customer_id),
       CONCAT(nb_remboursements, ' remboursements, ', montant_rembourse, ' MAD'), NULL
FROM v_fraude_remboursements
UNION ALL
SELECT 'Rafale de commandes', 'Commande', CONCAT('client #', customer_id),
       CONCAT(nb_commandes_1h, ' commandes en 1 h'), debut
FROM v_fraude_commandes_rafale
UNION ALL
SELECT 'Baisse de prix suspecte', 'Gestion du catalogue', sku,
       CONCAT(old_price, ' -> ', new_price, ' MAD (-', baisse_pct, ' %) par ', changed_by), changed_at
FROM v_fraude_baisse_prix
UNION ALL
SELECT 'Action de nuit', 'Actions privilegiees', CONCAT('utilisateur #', COALESCE(actor_user_id, 0)),
       CONCAT(action, ' sur ', resource_type, ' (', outcome, ')'), occurred_at
FROM v_fraude_actions_nocturnes;

SELECT TABLE_NAME AS vue FROM information_schema.VIEWS
WHERE TABLE_SCHEMA = 'datasec_ecommerce' ORDER BY TABLE_NAME;
