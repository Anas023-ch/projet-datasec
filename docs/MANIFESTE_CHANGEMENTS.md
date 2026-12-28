# Manifeste des changements par rapport au ZIP d'origine du groupe

Référence de comparaison : `projet-datasec-main(1).zip` (23 fichiers). La liste a été établie en comparant les **contenus binaires** (SHA-256) des deux arborescences.

## Fichiers originaux modifiés (2)

- `web/public/login.php` — design / présentation de la connexion ; fonctions de sécurité existantes réutilisées.
- `web/public/dashboard.php` — présentation et navigation adaptée aux rôles.

## Fichiers originaux supprimés (0)

Aucun.

## Fichiers originaux inchangés (21)

- `.gitignore`
- `PROJET_DATASEC_DATABASE/README.md`
- `PROJET_DATASEC_DATABASE/database/datasec_auth_grants.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_initial_data.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_rbac_accounts.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_rbac_roles.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_schema.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_tls.sql`
- `PROJET_DATASEC_DATABASE/scripts/datasec_backup_restore.sh`
- `PROJET_DATASEC_DATABASE/scripts/datasec_secure_setup.php`
- `PROJET_DATASEC_DATABASE/scripts/datasec_test_rbac.sh`
- `PROJET_DATASEC_DATABASE/scripts/datasec_tls_check.php`
- `PROJET_DATASEC_DATABASE/scripts/datasec_tls_setup.php`
- `README.md`
- `web/README_AUTH.md`
- `web/README_PHASE6.md`
- `web/app/auth.php`
- `web/app/config.php`
- `web/app/db.php`
- `web/public/index.php`
- `web/public/logout.php`

## Nouveaux fichiers applicatifs et scripts du Lot 5 (27)

- `CONTRIBUTION_LOT2.md`
- `CONTRIBUTION_LOT3_CATALOG_MANAGER.md`
- `CONTRIBUTION_LOT4_FINANCE_AUDIT.md`
- `CONTRIBUTION_LOT5_ADMIN.md`
- `MODIFICATIONS_INTERFACE.md`
- `PROJET_DATASEC_DATABASE/database/datasec_catalog_manager_grants.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_finance_audit_grants.sql`
- `PROJET_DATASEC_DATABASE/database/datasec_storefront_grants.sql`
- `web/app/admin_overview.php`
- `web/app/cart.php`
- `web/app/catalog.php`
- `web/app/catalog_manager.php`
- `web/app/finance.php`
- `web/app/orders.php`
- `web/app/role_readonly.php`
- `web/app/security_audit.php`
- `web/app/view.php`
- `web/public/admin.php`
- `web/public/assets/css/style.css`
- `web/public/audit.php`
- `web/public/cart.php`
- `web/public/catalogue.php`
- `web/public/checkout.php`
- `web/public/finance.php`
- `web/public/manage_products.php`
- `web/public/my_orders.php`
- `web/public/product_form.php`

## Documents ajoutés pour cette livraison finale

- `LIVRAISON_FULLSTACK_AU_GROUPE.md`
- `RECETTE_TESTS.md`
- `MANIFESTE_CHANGEMENTS.md` (ce fichier)

**Attention à l'intégration :** l'archive originale du groupe peut avoir évolué sur GitHub depuis le ZIP reçu. Il faut comparer les versions courantes avant de remplacer `login.php` ou `dashboard.php`.
