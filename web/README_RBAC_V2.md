# RBAC v2 — vues par cas d'usage, détection de fraude, un compte MySQL par fonction (Nada)

Réponse aux deux remarques du professeur (« des vues dans le RBAC » et « pour chaque cas d'usage, la fraude ») et correction de la faille `SET ROLE ALL`.

## 1. Le problème corrigé

Avant, `ds_app` **détenait 5 rôles** (auth, store, catalog_write, finance, audit). Le PHP n'en activait certains que le temps d'une opération, mais **n'importe quelle requête exécutée par `ds_app` pouvait taper `SET ROLE ALL`** :

```
UPDATE products SET unit_price = 1 ...   (sans SET ROLE)       -> refusé (1143)
SET ROLE ALL                                                   -> 5 rôles actifs
UPDATE products SET unit_price = 1 ...   (après SET ROLE ALL)  -> ACCEPTÉ
```

Au moindre défaut dans le code (injection SQL), un attaquant pouvait donc baisser les prix ou lire tous les journaux d'audit. Le moindre privilège n'était pas réel.

## 2. La correction

| Compte MySQL | Utilisé par | Peut faire | Ne peut pas |
| --- | --- | --- | --- |
| `ds_app` | connexion, journaux, boutique | rôles `ds_app_auth_role` + `ds_app_store_role` **uniquement** | modifier un prix, lire les vues finance/audit/admin, même après `SET ROLE ALL` |
| `ds_app_catalog` | page « Gérer les produits » | lire `v_catalogue_gestion`, insérer / modifier des produits | `DELETE`, lire les commandes, les comptes, les hachages |
| `ds_app_finance` | page « Finances » | lire `v_finance_commandes`, `v_finance_lignes` | lire une table, une donnée personnelle, modifier un paiement |
| `ds_app_audit` | page « Journaux d'audit » | lire `v_audit_*` et `v_fraude_*` | lire les tables directement, modifier ou supprimer un journal |
| `ds_app_admin` | page « Administration » | lire `v_admin_*` (e-mails **masqués par la base**) | voir un e-mail complet, un hachage, modifier un compte |

Chaque compte : mot de passe aléatoire (dans `datasec_private/app_config.json`, jamais sur GitHub), **TLS obligatoire** (`REQUIRE SSL`), un seul rôle. Le PHP choisit le compte d'après le rôle de la session (`db('finance')`, `db('audit')`…), jamais d'après une entrée utilisateur. **Plus aucun `SET ROLE` dans l'application.**

## 3. Vues par cas d'usage

| Vue | Cas d'usage | Ce qu'elle cache ou calcule |
| --- | --- | --- |
| `v_catalogue_gestion` | gérer le catalogue | produits + nom de catégorie, rien d'autre |
| `v_finance_commandes`, `v_finance_lignes` | contrôler les paiements | montants et statuts ; **ni client, ni adresse, ni e-mail** |
| `v_audit_evenements`, `v_audit_connexions` | consulter les traces | sans la colonne `details` (JSON libre) |
| `v_admin_comptes`, `v_admin_roles`, `v_admin_resume` | superviser les comptes | e-mail masqué (`a***@example.invalid`), aucun hachage, aucun téléphone |

Les vues sont en `SQL SECURITY DEFINER` : un compte qui a `SELECT` sur la vue la lit **sans avoir aucun droit sur les tables**.

## 4. Détection de fraude : un cas d'usage → une fraude → une vue

| Cas d'usage | Fraude possible | Vue | Règle |
| --- | --- | --- | --- |
| Connexion | force brute sur un compte | `v_fraude_force_brute` | ≥ 5 échecs en 24 h pour un e-mail |
| Connexion | bourrage d'identifiants | `v_fraude_ip_multi_comptes` | une IP échoue sur ≥ 3 comptes en 24 h |
| Paiement | test de cartes volées | `v_fraude_paiements_echoues` | ≥ 3 paiements `failed` pour un client |
| Paiement | montant manipulé | `v_fraude_montant_incoherent` | montant payé ≠ total des lignes + livraison |
| Remboursement | remboursements abusifs | `v_fraude_remboursements` | ≥ 2 paiements `refunded` pour un client |
| Commande | rafale de commandes | `v_fraude_commandes_rafale` | ≥ 3 commandes du même client en 1 h |
| Gestion du catalogue | prix cassé pour un complice | `v_fraude_baisse_prix` | baisse ≥ 30 % (historique `product_price_history`, alimenté par un trigger) |
| Actions privilégiées | activité anormale la nuit | `v_fraude_actions_nocturnes` | action entre 0 h et 6 h (hors connexion) |

`v_fraude_alertes` regroupe toutes les alertes ; elle s'affiche en haut de la page **Journaux d'audit** (rôle auditor).

Le trigger `trg_products_price_history` enregistre l'ancien et le nouveau prix et le **compte MySQL de la session** (`USER()`, ex. `ds_app_catalog@localhost`). Point appris pendant les tests : dans un trigger, `CURRENT_USER()` renvoie le **créateur** du trigger (root), pas la session ; il faut `USER()`.

## 5. Installation (une fois, après la boutique et le TLS)

Windows, depuis `PROJET_DATASEC_DATABASE` :

```bat
"%MYSQL%" -u root -p < database\datasec_rbac_v2_views.sql
C:\xampp\php\php.exe scripts\datasec_rbac_v2_setup.php
```

macOS : `/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_rbac_v2_views.sql`, puis `/Applications/XAMPP/xamppfiles/bin/php scripts/datasec_rbac_v2_setup.php`.

VM Ubuntu (non encore testé sur la VM du cours) : `sudo mysql < database/datasec_rbac_v2_views.sql`, puis `sudo DATASEC_ROOT_DSN='mysql:unix_socket=/var/run/mysqld/mysqld.sock;dbname=datasec_ecommerce' HOME=$HOME php scripts/datasec_rbac_v2_setup.php` (laisser le mot de passe vide si root utilise `auth_socket`), et enfin `sudo chown $USER ~/datasec_private/app_config.json` pour que le fichier reste lisible par votre utilisateur.

Résultat attendu : 6 lignes `PASS` puis `RESULT: RBAC_V2_PASS`. Les deux scripts sont relançables.

## 6. Tests réalisés

| Test | Résultat |
| --- | --- |
| `ds_app` + `SET ROLE ALL` → modifier un prix / lire l'audit | **refusé** |
| `ds_app_catalog` : lire sa vue, modifier un produit / lire les commandes, `DELETE`, hachages, finance après `SET ROLE ALL` | OK / **refusé** |
| `ds_app_finance` : ses vues / tables `orders`, `users`, `UPDATE payments` | OK / **refusé** |
| `ds_app_audit` : vues audit et fraude / table `audit_logs`, `DELETE`, finance | OK / **refusé** |
| `ds_app_admin` : vue masquée / `password_hash`, `UPDATE users` | OK / **refusé** |
| Les 4 comptes sans TLS | **refusés** |
| 8 pages × 5 rôles | accès identiques à avant (200 sur ses pages, 403 ailleurs) |
| Page admin | aucun e-mail complet dans la page |
| Baisse de prix de 40 % par le gestionnaire | alerte « Baisse de prix suspecte », attribuée à `ds_app_catalog@localhost` |
| 6 mauvais mots de passe sur un compte | alerte « Force brute » |
| Commande client, `TLS_CHECK_PASS` | toujours OK |

## 7. Fichiers

- Nouveaux : `database/datasec_rbac_v2_views.sql`, `scripts/datasec_rbac_v2_setup.php`, ce fichier.
- Modifiés : `web/app/config.php` (comptes par profil), `web/app/db.php` (`db($profil)`, `qp()`), `web/app/role_readonly.php` (plus de `SET ROLE`), `web/app/finance.php`, `web/app/security_audit.php` (+ alertes de fraude), `web/app/admin_overview.php`, `web/app/catalog_manager.php`, `web/public/audit.php` (panneau « Alertes de fraude »).
- Les scripts `datasec_catalog_manager_grants.sql` et `datasec_finance_audit_grants.sql` restent dans le dépôt pour l'historique ; `datasec_rbac_v2_setup.php` retire leurs rôles de `ds_app`.

Code produit avec l'aide de Claude (Anthropic), testé et vérifié par le groupe.
