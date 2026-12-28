# DATASEC — E-Commerce Management System

**Projet final de sécurité des bases de données — Groupe 8 — UIR — Big Data & IA (4e année, 2026-2027)**

**Statut : projet finalisé — 100 % des 10 phases déclarées terminées.**

DATASEC est une application e-commerce en PHP et MySQL conçue dans le cadre du cours *Data Security*. Elle associe une boutique fonctionnelle à des mécanismes de sécurité des bases de données : contrôle d'accès, authentification, chiffrement, prévention de l'injection SQL, audit, détection de fraude, sauvegarde et restauration, durcissement et investigation d'incident.

Les données et paiements sont fictifs. Les démonstrations de vulnérabilités sont réservées à la VM autorisée du cours.

Ce README constitue le guide final du projet : il présente les contributions, l'architecture, l'installation reproductible, les contrôles de sécurité, les preuves disponibles et les consignes de maintenance. Les résultats cités sont ceux documentés par le groupe.

## Livrables finaux

| Livrable | Fichier | Description |
| --- | --- | --- |
| Rapport final | [DataSec_Shop_Final.pdf](docs/DataSec_Shop_Final.pdf) | Rapport d'évaluation de sécurité complet — 52 pages |
| Vidéo de démonstration | [DataSec_Shop_Demo.mp4](docs/DataSec_Shop_Demo.mp4) | Démonstration du projet — 2 min 23 s |

## Sommaire

1. [Le groupe](#1-le-groupe)
2. [Avancement](#2-avancement)
3. [Architecture](#3-architecture)
4. [Contenu du dépôt](#4-contenu-du-dépôt)
5. [Prérequis](#5-prérequis)
6. [Installation sous Windows](#6-installation-sous-windows)
7. [Installation sous macOS](#7-installation-sous-macos)
8. [Lancer le site et se connecter](#8-lancer-le-site-et-se-connecter)
9. [Ce qui est sécurisé, et comment le prouver](#9-ce-qui-est-sécurisé-et-comment-le-prouver)
10. [Règles du groupe : Git et secrets](#10-règles-du-groupe--git-et-secrets)
11. [Dépannage](#11-dépannage)
12. [Bilan final et validation](#12-bilan-final-et-validation)
13. [Références et outils utilisés](#13-références-et-outils-utilisés)

---

## 1. Le groupe

| Membre | Contribution / rôle |
| --- | --- |
| Mohammed El Ghali Cherkaoui Meknassi | **Coordinateur** ; conception, RBAC, protection au repos, audit, sauvegarde et restauration |
| Nada Ezzouine | Authentification, protection en transit, RBAC v2 et détection de fraude |
| Ahmad Asfouri | Membre du groupe |
| Amine Fellah | Membre du groupe |
| Adam Belfqih | Membre du groupe |
| **ANAS CHENTOUF** | **Phases 4-5 : injection SQL ; phase 9 : durcissement ; phase 10 : incident simulé et enquête** |

Les contributions collectives à la boutique et aux pages par rôle sont documentées dans `docs/`. Tous les membres participent à l'implémentation et à la présentation conformément aux consignes du cours. Les sources et outils, y compris les assistants IA, sont à citer dans le rapport académique.

---

## 2. Avancement

**État final communiqué par le groupe : 100 % — 10 phases sur 10 finalisées.**

| Phase | Sujet | Fait par | État / synthèse |
| --- | --- | --- | --- |
| 1 | Conception de la base de données | Ghali | ✅ Finalisée — schéma, relations, contraintes et données de démonstration |
| 2 | Rôles MySQL, RBAC et moindre privilège | Ghali + PR #2 + Nada (PR #4) | ✅ Finalisée — rôles, comptes par fonction, vues, 17 tests de privilèges et correction de `SET ROLE ALL` |
| 3 | Authentification sécurisée | Nada | ✅ Finalisée — connexion, sessions, protection anti-force brute et journalisation |
| 4-5 | Vulnérabilité contrôlée + prévention de l'injection SQL | **ANAS CHENTOUF (PR #1)** | ✅ Finalisées — démonstration contrôlée, requêtes préparées et preuves avant/après |
| 6 | Protection des données sensibles | Ghali (au repos) + Nada (en transit) | ✅ Finalisée — hachage, AES-256-GCM, TLS entre PHP et MySQL et gestion des clés |
| 7 | Audit et surveillance | Ghali (tables) + Nada (connexions, fraude) + PR #2 (page auditeur) | ✅ Finalisée — journaux, historique des prix, alertes de fraude |
| 8 | Sauvegarde et restauration | Ghali | ✅ Finalisée — sauvegarde, contrôle d'intégrité et procédure de récupération |
| 9 | Durcissement | **ANAS CHENTOUF** | ✅ Finalisée — 23/37 contrôles réussis avant durcissement, 37/37 après (rapport final, p. 31–33) |
| 10 | Incident simulé + enquête | **ANAS CHENTOUF** | ✅ Finalisée — investigation et chronologie du 19 décembre 2026 (rapport final, p. 33–35) |
| — | Boutique et pages par rôle | PR #2 | ✅ Fonctionnelle — catalogue, panier, commandes, stock, gestion des produits, finances, audit et administration |

Les phases 9 et 10 sont documentées dans le [rapport final](docs/DataSec_Shop_Final.pdf), notamment les résultats de durcissement et l'investigation d'incident. Les preuves et résultats du groupe sont détaillés aux sections 9 et 12.

Les documents des PR #1, #2 et #4 conservent l'historique des contributions.

---

## 3. Architecture

```mermaid
flowchart LR
    U["Navigateur<br/>(client, gestionnaire,<br/>comptable, auditeur, admin)"] -- "HTTP local :8000<br/>(démonstration)" --> W["Site PHP<br/>web/public<br/>pages par rôle"]
    W -- "TLS 1.3 vérifié<br/>1 compte MySQL par fonction<br/>(ds_app, ds_app_catalog,<br/>ds_app_finance, ds_app_audit,<br/>ds_app_admin)" --> DB[("MySQL 8+<br/>datasec_ecommerce<br/>tables + vues")]
    W -. "lit" .-> P["~/datasec_private<br/>mots de passe des comptes<br/>clé AES, CA"]
    DBA["DBA (root)"] -- "socket local ou TLS" --> DB
    T["Comptes de test<br/>ds_catalog_test<br/>ds_finance_test<br/>ds_audit_test"] -- "rôles MySQL" --> DB
```

Points clés :

- Le site ne se connecte **jamais** en root. Depuis RBAC v2, il utilise **un compte MySQL par fonction** : `ds_app` (connexion, journaux, boutique : rôles `ds_app_auth_role` + `ds_app_store_role` uniquement), `ds_app_catalog` (gestion des produits), `ds_app_finance`, `ds_app_audit` et `ds_app_admin` (lecture seule, **uniquement sur des vues**). Le PHP choisit le compte d'après le rôle de la session, jamais d'après une entrée utilisateur, et ne fait plus aucun `SET ROLE` (voir [la faille corrigée](#faille-corrigée--set-role-all)).
- Aucun rôle ne donne `DELETE` : un produit est **archivé**, jamais supprimé. `ds_app` ne lit pas les téléphones chiffrés et ne peut pas modifier les rôles ni les comptes.
- Les secrets (mots de passe des 5 comptes de l'application, clé de chiffrement, clé de la CA) sont dans `~/datasec_private/` (Windows : `%USERPROFILE%\datasec_private\`), **en dehors du dépôt**.
- Chaque membre a **sa propre** base locale : mêmes données métier, mais mots de passe, hachages, clés et valeurs chiffrées différents.

### Schéma final : 11 tables

| Table | Contenu | Données sensibles |
| --- | --- | --- |
| `roles` | 5 rôles applicatifs (admin, catalog_manager, accountant, auditor, customer) | — |
| `users` | Comptes du site | `password_hash` (Argon2id), `phone_ciphertext` (AES-256-GCM) |
| `customer_addresses` | Adresses des clients | `address_ciphertext` (AES-256-GCM) |
| `categories`, `products` | Catalogue (3 catégories, 6 produits fictifs) | — |
| `orders`, `order_items` | Commandes | `shipping_address_ciphertext` (AES-256-GCM) |
| `payments` | Paiements **simulés** | Aucune donnée de carte n'est jamais stockée |
| `audit_logs` | Journal d'audit (qui, quoi, quand, résultat) | Intégrité : l'application peut seulement ajouter |
| `login_attempts` | Toutes les tentatives de connexion | Intégrité : idem |
| `product_price_history` | Historique des prix, rempli **par un trigger** (RBAC v2) | Intégrité : aucun compte de l'application ne peut l'écrire directement |

Les 10 tables du schéma de départ, plus `product_price_history` ajoutée par RBAC v2. Au-dessus des tables, **17 vues** (8 fonctionnelles, 8 de détection de fraude et 1 de synthèse des alertes) : voir [section 9](#rbac-v2--un-compte-mysql-par-fonction-et-des-vues-par-cas-dusage).

Le site de démonstration sert uniquement `web/public/` ; les services, la configuration et les accès aux données restent dans `web/app/`.

---

## 4. Contenu du dépôt

```
projet-datasec/
├── README.md                              <- ce fichier : point d'entrée
├── .gitignore                             <- bloque les secrets, clés, dumps, captures
├── docs/                                  <- documentation technique et historique des contributions
│   ├── DataSec_Shop_Final.pdf               <- rapport final (52 pages)
│   ├── DataSec_Shop_Demo.mp4                <- vidéo de démonstration (2 min 23 s)
│   ├── LIVRAISON_FULLSTACK_AU_GROUPE.md   <- boutique et pages par rôle (PR #2)
│   ├── LIVRAISON_DESIGN_V2.md             <- refonte visuelle (PR #2)
│   ├── MANIFESTE_CHANGEMENTS.md           <- liste des fichiers modifiés / ajoutés (PR #2)
│   ├── RECETTE_TESTS.md                   <- tests fonctionnels T01 à T17 (PR #2)
│   └── README_Phases_4_5_SQL_Injection.md <- Phases 4-5 : reproduction sur la VM (PR #1)
├── preuves/                               <- captures de validation en laboratoire (phases 4-5)
├── PROJET_DATASEC_DATABASE/
│   ├── README.md                          <- guide détaillé de Ghali (macOS)
│   ├── database/
│   │   ├── datasec_schema.sql                  <- Phase 1 : 10 tables, 7 FK, 14 CHECK
│   │   ├── datasec_initial_data.sql            <- rôles applicatifs + catalogue fictif
│   │   ├── datasec_rbac_roles.sql              <- Phase 2 : rôles MySQL catalogue / finance / audit
│   │   ├── datasec_rbac_accounts.sql           <- Phase 2 : comptes de test (UNE SEULE FOIS)
│   │   ├── datasec_auth_grants.sql             <- Phase 3 : droit de compter les échecs de connexion
│   │   ├── datasec_tls.sql                     <- Phase 6 : TLS obligatoire
│   │   ├── datasec_storefront_grants.sql       <- boutique : commandes, paiements simulés, stock
│   │   ├── datasec_catalog_manager_grants.sql  <- gestion des produits (sans DELETE)
│   │   ├── datasec_finance_audit_grants.sql    <- pages finances et journaux (ancienne version, remplacée par RBAC v2)
│   │   └── datasec_rbac_v2_views.sql           <- RBAC v2 : 17 vues (fonctionnelles, fraude et synthèse), historique des prix + trigger
│   ├── labs/
│   │   └── sql_injection_before_after.php      <- Phases 4-5 : démo vulnérable / corrigée, CLI uniquement, VM
│   └── scripts/
│       ├── datasec_secure_setup.php  <- utilisateurs fictifs, hachage, chiffrement, compte ds_app (macOS + Windows)
│       ├── datasec_test_rbac.sh      <- Phase 2 : 17 tests de privilèges (script prévu pour macOS)
│       ├── datasec_backup_restore.sh <- Phase 8 : sauvegarde + restauration (script prévu pour macOS)
│       ├── datasec_tls_setup.php     <- Phase 6 : CA du projet + certificat serveur 30 jours
│       ├── datasec_tls_check.php     <- Phase 6 : preuve TLS (3 tests)
│       └── datasec_rbac_v2_setup.php <- RBAC v2 : 4 comptes par fonction + 6 tests (RBAC_V2_PASS)
└── web/
    ├── README_AUTH.md            <- Phase 3 : détails, tests, explications pour l'oral
    ├── README_PHASE6.md          <- Phase 6 : classification, au repos / en transit, gestion des clés
    ├── README_SQL_INJECTION.md   <- Phases 4-5 : détails techniques
    ├── README_RBAC_V2.md         <- RBAC v2 : comptes par fonction, vues, détection de fraude
    ├── app/                      <- code NON public : config, connexion BD, authentification, services métier
    │   ├── config.php, db.php, auth.php        <- socle (Phases 3 et 6) ; db($profil) choisit le compte MySQL
    │   ├── view.php                            <- gabarit commun, menu selon le rôle
    │   ├── catalog.php, cart.php, orders.php   <- boutique
    │   ├── catalog_manager.php                 <- gestion des produits
    │   ├── finance.php, security_audit.php     <- pages comptable et auditeur (+ alertes de fraude)
    │   ├── admin_overview.php                  <- page administrateur
    │   ├── role_readonly.php                   <- rôle de session -> compte MySQL en lecture seule (sans SET ROLE)
    │   └── product_search.php                  <- recherche par SKU protégée (Phases 4-5)
    └── public/                   <- seul dossier servi par le serveur web (une page par écran)
        ├── login.php, logout.php, dashboard.php, index.php
        ├── catalogue.php, products.php, cart.php, checkout.php, my_orders.php
        ├── manage_products.php, product_form.php
        ├── finance.php, audit.php, admin.php
        └── assets/css/style.css, polish.css
```

Les guides complémentaires dans `web/`, `docs/` et `PROJET_DATASEC_DATABASE/` conservent les détails des contributions et les résultats observés aux dates de test. Le présent README indique le statut final communiqué.

---

## 5. Prérequis

| Outil | Version | Remarque |
| --- | --- | --- |
| **MySQL Community Server** | 8.0.18 ou plus (le groupe utilise 26.7 en local, 8.0 sur la VM) | **Pas MariaDB.** Le module « MySQL » de XAMPP est MariaDB : ne jamais le démarrer (rôles, `RANDOM PASSWORD` et collation `utf8mb4_0900_ai_ci` incompatibles) |
| **PHP** | 8.1 ou plus, avec `pdo_mysql` et `openssl` | Celui de XAMPP convient (Windows : `C:\xampp\php\php.exe`, Mac : `/Applications/XAMPP/xamppfiles/bin/php`) |
| **Git** | récent | Windows : Git for Windows |
| **Wireshark** | 4.x | Uniquement pour les preuves de la Phase 6 (avec Npcap sous Windows) |

Vérifier PHP :

```bat
C:\xampp\php\php.exe -v
C:\xampp\php\php.exe -m | findstr /i "pdo_mysql openssl"
```

Si `pdo_mysql` n'apparaît pas : ouvrir `C:\xampp\php\php.ini`, enlever le `;` devant `extension=pdo_mysql`, enregistrer.

**Périmètre d'utilisation :** la recette fonctionnelle peut être effectuée sur les machines locales. Les tests de vulnérabilités et les démonstrations d'attaque doivent exclusivement se dérouler sur la VM autorisée du cours, avec des données de test.

---

## 6. Installation sous Windows

Testé sur Windows 11, MySQL 26.7.0, PHP 8.2.12 (XAMPP). Toutes les commandes se tapent dans l'**Invite de commandes (cmd)**, **pas PowerShell** (PowerShell ne comprend pas `<`).

### 6.1 Récupérer le dépôt

Le dépôt est privé : utiliser un compte GitHub autorisé à le consulter.

```bat
cd C:\
git clone https://github.com/Anas023-ch/projet-datasec.git
cd projet-datasec\PROJET_DATASEC_DATABASE
```

Indiquer où est `mysql.exe` (vérifier le nom exact du dossier dans `C:\Program Files\MySQL\`, ou utiliser `where /r "C:\Program Files\MySQL" mysql.exe`) :

```bat
set MYSQL=C:\Program Files\MySQL\MySQL Server 26.7\bin\mysql.exe
"%MYSQL%" -u root -p -e "SELECT VERSION(), @@port;"
```

Résultat attendu : une version 8.x ou 26.x (pas « MariaDB ») et le port 3306.

> La variable `MYSQL` est perdue quand on ferme la fenêtre : la redéfinir à chaque nouvelle Invite de commandes.

### 6.2 Créer la base (Phases 1 et 2)

Lancer les commandes **une par une** et vérifier chaque résultat avant la suivante (le mot de passe root de **votre** MySQL est demandé à chaque fois) :

```bat
"%MYSQL%" -u root -p < database\datasec_schema.sql
"%MYSQL%" -u root -p < database\datasec_initial_data.sql
"%MYSQL%" -u root -p < database\datasec_rbac_roles.sql
```

| Commande | Résultat attendu |
| --- | --- |
| `datasec_schema.sql` | liste des 10 tables, `number_of_tables 10` |
| `datasec_initial_data.sql` | `tables 10 10`, `foreign_keys 7 7`, `checks 14 14`, `roles 5 5`, `categories 3 3`, `products 6 6` |
| `datasec_rbac_roles.sql` | trois blocs `Grants for ds_catalog_role`, `ds_finance_role`, `ds_audit_role` |

Créer les comptes de test **UNE SEULE FOIS** (si `%USERPROFILE%\datasec_credentials.txt` existe déjà, **ne pas relancer**) :

```bat
"%MYSQL%" -u root -p --batch --raw < database\datasec_rbac_accounts.sql > "%USERPROFILE%\datasec_credentials.txt"
echo %errorlevel%
```

Attendu : `0`. Sinon, **ne pas relancer** : demander de l'aide au groupe.

### 6.3 Données protégées et compte de l'application (Phases 3 et 6)

```bat
C:\xampp\php\php.exe scripts\datasec_secure_setup.php
"%MYSQL%" -u root -p < database\datasec_auth_grants.sql
```

- Le script PHP demande le mot de passe root (**visible** pendant la saisie sous Windows : vérifier que personne ne regarde l'écran) et doit finir par `RESULT: SECURE_SETUP_PASS`.
- Il crée vos fichiers privés dans `%USERPROFILE%\datasec_private\` : `app_config.json`, `encryption_key_v1.json`, `demo_accounts.json`.
- `datasec_auth_grants.sql` doit afficher une ligne `GRANT SELECT (attempted_at, attempted_email, ip_address, success), INSERT (...) ON ... login_attempts`.

Petit test des rôles (les 17 tests complets sont disponibles dans un script Bash prévu pour macOS ; adapter les chemins et outils à l'environnement utilisé) : prendre le mot de passe de `ds_catalog_test` dans `%USERPROFILE%\datasec_credentials.txt`, puis

```bat
"%MYSQL%" -u ds_catalog_test -p datasec_ecommerce -e "SELECT sku FROM products LIMIT 3; DELETE FROM products WHERE 1=0;"
```

Attendu : la première requête marche, la seconde affiche `ERROR 1142` (refus voulu).

### 6.4 Chiffrement en transit : TLS (Phase 6)

> **Avant de commencer** : si vous devez faire la capture Wireshark « avant TLS », faites-la **maintenant** (voir [section 9](#9-ce-qui-est-sécurisé-et-comment-le-prouver)). Enchaînez ensuite les 4 étapes sans vous arrêter : entre l'étape 1 et l'étape 3, le site ne peut plus se connecter à la base.

**Étape 1 — certificats** (Invite de commandes normale, dans `PROJET_DATASEC_DATABASE`) :

```bat
C:\xampp\php\php.exe scripts\datasec_tls_setup.php
"%MYSQL%" -u root -p -e "SELECT @@datadir;"
```

Attendu : 2 lignes `PASS`, `valid 30 days`, puis le dossier de données (souvent `C:\ProgramData\MySQL\MySQL Server 26.7\Data\`).

**Étape 2 — copie dans MySQL** : ouvrir une Invite de commandes **en tant qu'administrateur**, utiliser le dossier de profil Windows et remplacer `DATA` par le dossier affiché (sans `\` final) :

```bat
set TLS=%USERPROFILE%\datasec_private\tls
set DATA=C:\ProgramData\MySQL\MySQL Server 26.7\Data
mkdir "%DATA%\pem_backup_original"
copy "%DATA%\ca.pem" "%DATA%\pem_backup_original\"
copy "%DATA%\server-cert.pem" "%DATA%\pem_backup_original\"
copy "%DATA%\server-key.pem" "%DATA%\pem_backup_original\"
copy /Y "%TLS%\ca-cert.pem" "%DATA%\ca.pem"
copy /Y "%TLS%\server-cert.pem" "%DATA%\server-cert.pem"
copy /Y "%TLS%\server-key.pem" "%DATA%\server-key.pem"
```

Attendu : `1 fichier(s) copié(s)` six fois. **Ne jamais copier `ca-key.pem`.**

**Étape 3 — activer le TLS** (fenêtre normale) :

```bat
"%MYSQL%" -u root -p < database\datasec_tls.sql
```

Attendu : `require_secure_transport ON`, `tls_version TLSv1.2,TLSv1.3`, `Ssl_server_not_after` = dans 30 jours, `ds_app localhost ANY`.

**Étape 4 — preuve** :

```bat
C:\xampp\php\php.exe scripts\datasec_tls_check.php
```

Attendu : 3 `PASS` et `RESULT: TLS_CHECK_PASS`.

> **Le certificat serveur expire après 30 jours** (choix de sécurité : une clé volée ne sert pas longtemps). Pour le renouveler, refaire l'étape 1 avec `--renew`, puis l'étape 2 (seulement `server-cert.pem` et `server-key.pem`), puis : `"%MYSQL%" -u root -p -e "ALTER INSTANCE RELOAD TLS;"`. Contrôler la date d'expiration avant toute démonstration ou réinstallation.

### 6.5 Droits de la boutique et des pages par rôle

À lancer **une seule fois**, dans cet ordre, depuis `PROJET_DATASEC_DATABASE` :

```bat
"%MYSQL%" -u root -p < database\datasec_storefront_grants.sql
"%MYSQL%" -u root -p < database\datasec_catalog_manager_grants.sql
"%MYSQL%" -u root -p < database\datasec_finance_audit_grants.sql
```

Attendu : des lignes `Grants for ...` sans `ERROR`.

> Sans ces scripts, la connexion marche mais le panier, les commandes, la gestion des produits, les finances et les journaux affichent une erreur (`command denied`).

Ces trois scripts donnent encore 5 rôles à `ds_app` : c'est l'étape suivante (6.6) qui corrige cela. **Ne pas s'arrêter à 6.5.**

### 6.6 RBAC v2 : vues, détection de fraude, un compte par fonction

À lancer **après 6.4 (TLS) et 6.5**, depuis `PROJET_DATASEC_DATABASE`. Les deux commandes sont relançables sans risque :

```bat
"%MYSQL%" -u root -p < database\datasec_rbac_v2_views.sql
C:\xampp\php\php.exe scripts\datasec_rbac_v2_setup.php
```

| Commande | Résultat attendu |
| --- | --- |
| `datasec_rbac_v2_views.sql` | la liste des **17 vues** (8 fonctionnelles, 8 règles de fraude et `v_fraude_alertes`) |
| `datasec_rbac_v2_setup.php` | demande le mot de passe root (**visible** : personne ne doit regarder l'écran, et **ne pas faire de capture** de cette ligne), puis `Private configuration updated: accounts catalog, finance, audit, admin.`, **6 lignes `PASS`** et `RESULT: RBAC_V2_PASS` |

Ce que fait le script :

- il crée les comptes `ds_app_catalog`, `ds_app_finance`, `ds_app_audit` et `ds_app_admin`, avec un mot de passe aléatoire, `REQUIRE SSL` et **un seul rôle** chacun ;
- il enregistre leurs mots de passe dans **votre** `%USERPROFILE%\datasec_private\app_config.json` (jamais sur GitHub) ;
- il retire à `ds_app` les rôles catalogue, finance et audit : il ne garde que `ds_app_auth_role` et `ds_app_store_role` ;
- il vérifie tout (6 tests), y compris que `SET ROLE ALL` ne donne plus rien et que les 4 comptes sont refusés sans TLS.

> Sans cette étape, après un `git pull`, les pages **Finances**, **Journaux d'audit** et **Administration** affichent une erreur, et la gestion des produits ne peut plus enregistrer. Détails : [`web/README_RBAC_V2.md`](web/README_RBAC_V2.md).

---

## 7. Installation sous macOS

Suivre le guide détaillé de Ghali : [`PROJET_DATASEC_DATABASE/README.md`](PROJET_DATASEC_DATABASE/README.md) (étapes 1 à 6, testées sur macOS ARM, MySQL 26.7.0 dans `/usr/local/mysql`, PHP XAMPP).

Puis, depuis `PROJET_DATASEC_DATABASE` :

```bash
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_auth_grants.sql
```

TLS (Phase 6) sous macOS :

```bash
/Applications/XAMPP/xamppfiles/bin/php scripts/datasec_tls_setup.php
sudo mkdir -p /usr/local/mysql/data/pem_backup_original
sudo cp -p /usr/local/mysql/data/{ca.pem,server-cert.pem,server-key.pem} /usr/local/mysql/data/pem_backup_original/ 2>/dev/null
sudo cp ~/datasec_private/tls/ca-cert.pem     /usr/local/mysql/data/ca.pem
sudo cp ~/datasec_private/tls/server-cert.pem /usr/local/mysql/data/server-cert.pem
sudo cp ~/datasec_private/tls/server-key.pem  /usr/local/mysql/data/server-key.pem
sudo chown _mysql /usr/local/mysql/data/{ca.pem,server-cert.pem,server-key.pem}
sudo chmod 600 /usr/local/mysql/data/server-key.pem
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_tls.sql
/Applications/XAMPP/xamppfiles/bin/php scripts/datasec_tls_check.php
```

Puis les droits de la boutique (voir 6.5), dans le même ordre :

```bash
for f in storefront catalog_manager finance_audit; do
  /usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_${f}_grants.sql
done
```

Puis RBAC v2 (voir 6.6) :

```bash
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_rbac_v2_views.sql
/Applications/XAMPP/xamppfiles/bin/php scripts/datasec_rbac_v2_setup.php
```

Attendu : 17 vues, puis `RESULT: RBAC_V2_PASS`. Pour la procédure adaptée à la VM Ubuntu : voir la section 5 de [`web/README_RBAC_V2.md`](web/README_RBAC_V2.md).

> **Important (Mac)** : avec `REQUIRE SSL`, le compte `ds_app` ne peut plus passer par le socket Unix. Après `datasec_tls_setup.php`, l'application se connecte en **TCP `127.0.0.1:3306` + TLS** (c'est automatique : le script met à jour `app_config.json`). Les commandes root par socket continuent de fonctionner.

---

## 8. Lancer le site et se connecter

Depuis la **racine** du dépôt :

```bat
C:\xampp\php\php.exe -S 127.0.0.1:8000 -t web\public
```

(Mac : `/Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8000 -t web/public`)

Ouvrir **http://127.0.0.1:8000** dans le navigateur. Ce serveur est destiné à une démonstration locale. La fenêtre de commande doit rester ouverte (c'est le serveur) ; **Ctrl + C** pour l'arrêter.

Les comptes de démonstration et **leurs mots de passe** sont dans **votre** fichier privé :

```bat
notepad "%USERPROFILE%\datasec_private\demo_accounts.json"
```

| E-mail | Rôle | Pages accessibles |
| --- | --- | --- |
| `client.a@example.invalid`, `client.b@example.invalid` | customer | catalogue, recherche SKU, panier, commande, mes commandes |
| `catalog.demo@example.invalid` | catalog_manager | catalogue, recherche SKU, gérer les produits (ajout, modification, archivage) |
| `finance.demo@example.invalid` | accountant | catalogue, recherche SKU, finances (lecture seule) |
| `audit.demo@example.invalid` | auditor | catalogue, recherche SKU, journaux d'audit, tentatives de connexion et **alertes de fraude** (lecture seule) |
| `admin.demo@example.invalid` | admin | catalogue, recherche SKU, administration (comptes et rôles, e-mails masqués, lecture seule) |

Toute autre page renvoie **403 Accès refusé** (et l'essai est journalisé) ; sans session, toutes les pages renvoient vers la connexion.

Les mots de passe sont **différents chez chaque membre** (générés localement) : ne pas les copier d'un PC à l'autre, ne pas les mettre dans le rapport.

---

## 9. Ce qui est sécurisé, et comment le prouver

Cette section regroupe les contrôles, les méthodes de vérification et les résultats documentés. Les résultats attendus ne constituent pas une nouvelle exécution des tests.

### Phase 1 — Conception et intégrité des données

Le schéma initial comporte 10 tables, 7 clés étrangères et 14 contraintes CHECK. L'historique des prix ajoute une onzième table. Les scripts `datasec_schema.sql` et `datasec_initial_data.sql` initialisent la structure et les données fictives ; les sorties attendues figurent en section 6.2.

### Phase 2 — RBAC et moindre privilège

| Mesure | Preuve |
| --- | --- |
| Rôles MySQL avec droits **par colonne** (ex. la finance ne voit pas l'adresse de livraison chiffrée) | `SHOW GRANTS FOR ds_finance_role@localhost;` |
| Le site n'utilise jamais root, et `ds_app` n'a plus que 2 rôles | `SHOW GRANTS FOR ds_app@localhost;` : seulement `ds_app_auth_role` et `ds_app_store_role` |
| Un compte MySQL par fonction, qui ne lit **que des vues** | `SHOW GRANTS FOR ds_v2_finance_role@localhost;` : uniquement `SELECT` sur `v_finance_commandes` et `v_finance_lignes` |
| Une action interdite est refusée par MySQL | `ERROR 1142` (voir 6.3) ; 17 tests : `bash scripts/datasec_test_rbac.sh` (macOS) ; 6 tests RBAC v2 : `RESULT: RBAC_V2_PASS` (voir 6.6) |

### RBAC v2 : un compte MySQL par fonction et des vues par cas d'usage

Le RBAC v2 associe les fonctions applicatives aux comptes MySQL dédiés et aux vues métiers conformément au principe du moindre privilège. Détails : [`web/README_RBAC_V2.md`](web/README_RBAC_V2.md).

| Compte MySQL | Page | Peut lire / faire | Ne peut pas |
| --- | --- | --- | --- |
| `ds_app` | connexion, boutique | connexion, journaux, commandes, stock | modifier un prix, lire finances / audit / admin, **même après `SET ROLE ALL`** |
| `ds_app_catalog` | Gérer les produits | `v_catalogue_gestion`, ajouter / modifier un produit | `DELETE`, lire les commandes, les comptes, les hachages |
| `ds_app_finance` | Finances | `v_finance_commandes`, `v_finance_lignes` | lire une table, une donnée personnelle, modifier un paiement |
| `ds_app_audit` | Journaux d'audit | `v_audit_*`, `v_fraude_*` | lire les tables, modifier ou supprimer un journal |
| `ds_app_admin` | Administration | `v_admin_*` (e-mails **masqués par la base**) | voir un e-mail complet, un hachage, modifier un compte |

Les vues sont en `SQL SECURITY DEFINER` : un compte qui a `SELECT` sur une vue la lit **sans aucun droit sur les tables**, et ne voit que les colonnes utiles à son cas d'usage (la finance ne voit ni client, ni adresse, ni e-mail ; l'audit ne voit pas la colonne `details`).

### Détection de fraude : un cas d'usage, une fraude, une vue

| Cas d'usage | Fraude possible | Vue | Règle |
| --- | --- | --- | --- |
| Connexion | force brute sur un compte | `v_fraude_force_brute` | ≥ 5 échecs en 24 h pour un e-mail |
| Connexion | bourrage d'identifiants | `v_fraude_ip_multi_comptes` | une IP échoue sur ≥ 3 comptes en 24 h |
| Paiement | test de cartes volées | `v_fraude_paiements_echoues` | ≥ 3 paiements `failed` pour un client |
| Paiement | montant manipulé | `v_fraude_montant_incoherent` | montant payé ≠ total des lignes + livraison |
| Remboursement | remboursements abusifs | `v_fraude_remboursements` | ≥ 2 paiements `refunded` pour un client |
| Commande | rafale de commandes | `v_fraude_commandes_rafale` | ≥ 3 commandes du même client en 1 h |
| Gestion du catalogue | prix cassé pour un complice | `v_fraude_baisse_prix` | baisse ≥ 30 % (historique rempli par le trigger `trg_products_price_history`) |
| Actions privilégiées | activité anormale la nuit | `v_fraude_actions_nocturnes` | action entre 0 h et 6 h (hors connexion) |

`v_fraude_alertes` regroupe toutes les alertes. Elles s'affichent en haut de la page **Journaux d'audit** (compte `audit.demo`).

**Démonstration (testée)** :

1. Se connecter avec `catalog.demo`, puis baisser le prix d'un produit d'au moins 30 % (ex. 120 → 60 MAD).
2. Se connecter avec `audit.demo` et ouvrir **Journaux d'audit** : le panneau « Alertes de fraude » affiche **Baisse de prix suspecte**, `120.00 -> 60.00 MAD (-50.0 %) par ds_app_catalog@localhost`.
3. Autre essai : 6 mauvais mots de passe sur un compte font apparaître l'alerte **Force brute**.

Point appris pendant les tests : dans un trigger, `CURRENT_USER()` renvoie le **créateur** du trigger (root), pas la session. Le trigger utilise donc `USER()` pour enregistrer le vrai compte (`ds_app_catalog@localhost`).

### Phase 3 — Authentification (détails : [`web/README_AUTH.md`](web/README_AUTH.md))

| Test | Résultat attendu |
| --- | --- |
| Ouvrir `dashboard.php` sans être connecté | renvoi vers la connexion |
| Connexion admin, puis client | page du bon rôle |
| E-mail inconnu / mauvais mot de passe | **même** message « E-mail ou mot de passe incorrect » (anti-énumération) |
| 5 mauvais mots de passe puis le bon | « Trop de tentatives échouées » (anti force brute) |
| Déconnexion puis `dashboard.php` | renvoi vers la connexion |
| `SELECT ... FROM login_attempts` | chaque tentative : qui, quand, résultat, raison |

Mécanismes : `password_verify()` sur Argon2id, `session_regenerate_id()` après connexion, cookie `HttpOnly` + `SameSite=Strict`, expiration après 15 min d'inactivité, jeton CSRF, requêtes préparées, messages d'erreur génériques.

### Phases 4-5 — Injection SQL (détails : [`docs/README_Phases_4_5_SQL_Injection.md`](docs/README_Phases_4_5_SQL_Injection.md))

| Élément | Où | Preuve |
| --- | --- | --- |
| Recherche par SKU protégée (requête préparée + validation du format + échappement HTML) | `web/public/products.php`, `web/app/product_search.php` | `' OR '1'='1` est refusé (« SKU invalide ») et réaffiché échappé |
| Démo vulnérable / corrigée, **ligne de commande uniquement, sur la VM** | `PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php` | `RESULT: SQL_INJECTION_DEMO_PASS` (6 résultats avant, 0 après) |

```bash
export DATASEC_AUTHORIZED_LAB=1
php PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php --authorized-lab
```

**Captures de preuve livrées dans le dépôt :**

- [Démonstration SQL et résultat des tests](preuves/01_terminal_sql_injection_PASS.png)
- [Contrôle des privilèges MySQL](preuves/02_mysql_privileges.png)
- [Capture de la version volontairement vulnérable](preuves/03_sqlmap_vulnerable.png)
- [Rejet d'un SKU invalide](preuves/04_site_sku_invalid.png)
- [Capture du contrôle de la version sécurisée](preuves/05_sqlmap_secure.png)

La fiche [Phases 4-5](docs/README_Phases_4_5_SQL_Injection.md) consigne les trois cas testés sur Ubuntu. Le code volontairement vulnérable est isolé du site et réservé à la VM autorisée.

### Phase 6 — Données sensibles (détails : [`web/README_PHASE6.md`](web/README_PHASE6.md))

| Volet | Mesure |
| --- | --- |
| Au repos | Mots de passe : Argon2id salé. Téléphone / adresses : AES-256-GCM, IV aléatoire, AAD liée à la ligne, altération détectée. Aucune donnée de carte stockée |
| En transit | TLS 1.3 entre PHP et MySQL, certificat vérifié (CA du projet), `REQUIRE SSL` sur `ds_app`, `require_secure_transport=ON`, TLS ≤ 1.1 interdit |
| Gestion des clés | Clé hors base / hors code / hors web, permissions restreintes, jamais sur GitHub, sauvegardée séparément, versionnée (v1), certificat serveur 30 jours |

**Preuve Wireshark (avant / après)** :

1. Wireshark → double-clic sur **« Adapter for loopback traffic capture »** → filtre `tcp.port == 3306` → se connecter sur le site → arrêter.
2. **Avant TLS** : lignes `MySQL Request Query` ; clic droit → *Suivre → Flux TCP* : on lit le `SELECT`, l'e-mail et le hachage. Le filtre `mysql.query` liste les requêtes.
3. **Après TLS** : seulement `Client Hello`, `Server Hello`, puis `TLSv1.3 Application Data` ; le Flux TCP est illisible ; le filtre `mysql.query` ne trouve **rien**.

Les fichiers `.pcapng` contiennent des hachages : ne pas les mettre sur GitHub (bloqués par le `.gitignore`).

**Périmètre du déploiement de démonstration :** le serveur PHP local documenté utilise HTTP entre le navigateur et l'application ; TLS protège la connexion entre PHP et MySQL. Un déploiement exposé exige également HTTPS côté navigateur.

### Boutique — contrôles côté application

| Mesure | Preuve |
| --- | --- |
| Chaque page vérifie le rôle (`require_login([...])`) | Testé : 5 rôles × 10 pages, 403 hors du périmètre, redirection sans session |
| Un client ne voit **que ses** commandes (`WHERE customer_id = ?` depuis la session) | Client B ne voit pas les commandes de client A |
| Jeton CSRF sur tous les formulaires d'écriture, jeton unique à la commande | Ajout au panier sans jeton : **403** |
| Commande dans une transaction, stock verrouillé (`FOR UPDATE`) | Stock passé à 0 avant le paiement : commande refusée, **aucune ligne créée** |
| Adresse de livraison chiffrée (AES-256-GCM) à la création de la commande | `HEX(shipping_address_ciphertext)` illisible en base |
| Aucune suppression : produits archivés (`is_active = 0`) | Aucun rôle n'a `DELETE` |

### Faille corrigée : `SET ROLE ALL`

**Avant RBAC v2**, `ds_app` **détenait** 5 rôles. Le PHP n'en activait certains que pour une opération, mais **n'importe quelle requête exécutée par `ds_app` pouvait taper `SET ROLE ALL`** :

```
UPDATE products SET unit_price=1 ...  (sans SET ROLE)      -> refusé (1143)
SET ROLE ALL                                               -> 5 rôles actifs
UPDATE products SET unit_price=1 ...  (après SET ROLE ALL) -> ACCEPTÉ
```

Au moindre défaut dans le code (injection SQL), un attaquant pouvait donc changer les prix ou lire les journaux d'audit : le moindre privilège n'était pas réel.

**Après RBAC v2** (PR #4) : `ds_app` ne détient plus que `ds_app_auth_role` et `ds_app_store_role`. Le même test donne :

```
SET ROLE ALL                                               -> 2 rôles actifs
UPDATE products SET unit_price=1 ...                       -> refusé (1143)
SELECT * FROM v_audit_evenements                           -> refusé (1142)
```

Les autres fonctions passent par leurs propres comptes, qui n'ont chacun qu'un rôle : `SET ROLE ALL` ne leur apporte rien de plus. C'est le premier test de `datasec_rbac_v2_setup.php`.

**Bon exemple pour l'oral** : une faille trouvée par nos propres tests, expliquée, corrigée, puis vérifiée par un test automatique.

### Phase 7 — Audit et surveillance

Les journaux d'audit, les tentatives de connexion, l'historique des prix et les vues de fraude relient les événements aux comptes concernés. Les alertes sont consultables depuis la page auditeur ; les comptes de lecture seule ne peuvent ni modifier ni supprimer ces traces. La recette fonctionnelle et les contrôles RBAC v2 décrivent les vérifications disponibles.

### Phase 8 — Sauvegarde et restauration

Le script [datasec_backup_restore.sh](PROJET_DATASEC_DATABASE/scripts/datasec_backup_restore.sh), prévu pour macOS, produit une sauvegarde, calcule son empreinte SHA-256, restaure une copie de la base et contrôle les données et contraintes. Le résultat attendu est `RESULT: BACKUP_AND_RECOVERY_PASS`.

Les sauvegardes restent hors du dépôt, doivent être protégées au repos et ne doivent pas être diffusées sans chiffrement approprié. Le script de référence ne chiffre pas lui-même l'archive.

### Phase 9 — Durcissement (ANAS CHENTOUF)

Le [rapport final](docs/DataSec_Shop_Final.pdf) (p. 31–33) documente une progression de **23 PASS / 14 FAIL avant durcissement à 37 PASS / 0 FAIL après durcissement**, avec un second contrôle sur un autre poste. Le dépôt présente également le moindre privilège, les comptes applicatifs distincts de root, la séparation des répertoires publics, les permissions des clés et TLS MySQL. Les résultats cités proviennent des tests rapportés par le groupe ; ils dépendent de l'environnement effectivement configuré.

### Phase 10 — Incident simulé et enquête (ANAS CHENTOUF)

Le [rapport final](docs/DataSec_Shop_Final.pdf) (p. 33–35) présente l'investigation de l'incident simulé, les éléments de preuve et la chronologie du **19 décembre 2026**, notamment l'analyse des tentatives de connexion et des opérations anormales. Les journaux applicatifs, historiques et vues d'alerte permettent de corréler les événements et de documenter les mesures correctives.

---

## 10. Règles du groupe : Git et secrets

### Ne JAMAIS committer

- le dossier `datasec_private` (mot de passe de `ds_app`, clé AES, CA), `datasec_credentials.txt`, `demo_accounts.json` ;
- les fichiers `.pem` / `.key` ;
- les sauvegardes SQL de vos données (`~/datasec_backups`) ;
- les captures Wireshark ;
- votre mot de passe root MySQL (même dans une capture d'écran).

Le `.gitignore` bloque ces fichiers, mais **il n'efface pas un secret déjà committé**. Si cela arrive : prévenir le groupe, retirer le fichier (`git rm --cached`), **et changer le secret**.

**Toujours lancer `git status` avant `git add`** et vérifier la liste.

### Maintenance et contributions après la livraison

1. Avant de commencer : `git checkout main` puis `git pull`.
2. Une branche par personne et par sujet : `git checkout -b prenom-maintenance` (ex. `prenom-maintenance`).
3. Changement de la base = **nouveau script SQL** dans `database/` (ex. `datasec_audit_triggers.sql`), jamais une modification silencieuse d'un script déjà utilisé par les autres.
4. Tester **avant** de pousser, et noter dans le message ce qui a été testé.
5. `git push -u origin prenom-maintenance`, puis ouvrir une **Pull Request** sur GitHub ; le coordinateur (ou un autre membre) relit avant de fusionner dans `main`.

Exemple complet :

```bat
git checkout main
git pull
git checkout -b prenom-maintenance
REM ... travail + tests ...
git status
git add README.md
git commit -m "Mise à jour de la documentation"
git push -u origin prenom-maintenance
```

Première utilisation de Git :

```bat
git config --global user.name "Prénom Nom"
git config --global user.email "votre.email@exemple.com"
```

---

## 11. Dépannage

| Message | Cause | Solution |
| --- | --- | --- |
| `'<' n'est pas reconnu` / erreur de redirection | Vous êtes dans PowerShell | Utiliser l'**Invite de commandes (cmd)** |
| `ERROR 1045 Access denied for user 'root'` | Mauvais mot de passe root | Utiliser le mot de passe de **votre** MySQL |
| `MySQL 8 required (MariaDB/XAMPP detected)` | Le MySQL de XAMPP (MariaDB) tourne | L'arrêter dans XAMPP, démarrer le service MySQL (`net start` + nom du service, en administrateur) |
| `could not find driver` | `pdo_mysql` désactivé | Activer `extension=pdo_mysql` dans `php.ini` |
| `Connections using insecure transport are prohibited` | `require_secure_transport=ON` et client sans TLS | Normal après activation de TLS : `mysql.exe` négocie le TLS tout seul ; pour PHP, la config est mise à jour par `datasec_tls_setup.php` |
| Le site affiche « Service momentanément indisponible » après activation de TLS | Étapes TLS incomplètes, ou certificat expiré | Finir les étapes 2 à 4 de 6.4 ; si expiré, `--renew` (voir 6.4) ; lancer `datasec_tls_check.php` pour diagnostiquer |
| `Trop de tentatives échouées` alors que le mot de passe est bon | Blocage après 5 échecs (voulu) | Attendre 15 minutes, ou tester avec un autre compte |
| `SELECT command denied` / `INSERT command denied` sur le panier ou les commandes | Scripts de droits de la boutique non lancés | Lancer les 3 scripts de 6.5 |
| Erreur sur **Finances**, **Journaux d'audit**, **Administration** ou **Gérer les produits** après une mise à jour | RBAC v2 pas installé (vues ou comptes absents) | Lancer les 2 commandes de 6.6 jusqu'à `RBAC_V2_PASS` |
| `RBAC_V2_PASS` n'apparaît pas | TLS pas encore installé, scripts de 6.5 non lancés, ou mauvais mot de passe root | Finir 6.4 et 6.5, puis relancer 6.6 (relançable) ; lire la ligne `FAIL` |
| `Port 8000` déjà utilisé | Un ancien serveur PHP tourne encore | Ctrl + C dans son Invite de commandes, ou utiliser `-S 127.0.0.1:8001` |
| Le service MySQL ne démarre pas après la copie des certificats | Fichier `.pem` invalide | Remettre les fichiers de `pem_backup_original` dans le dossier de données, redémarrer, demander de l'aide |

---

## 12. Bilan final et validation

**Projet finalisé à 100 % selon le statut communiqué par le groupe.** Le résultat intègre la boutique, la conception de la base, les contrôles applicatifs et MySQL, les protections des données, l'analyse des vulnérabilités, les mécanismes de surveillance et de récupération ainsi que les phases de durcissement et d'investigation.

### Résultats et preuves disponibles

| Domaine | Résultat documenté / critère de validation | Référence |
| --- | --- | --- |
| Schéma initial | 10 tables, 7 clés étrangères, 14 CHECK ; historique des prix ajouté ensuite | [Schéma SQL](PROJET_DATASEC_DATABASE/database/datasec_schema.sql) |
| Initialisation sécurisée | `RESULT: SECURE_SETUP_PASS` | [Script d'initialisation](PROJET_DATASEC_DATABASE/scripts/datasec_secure_setup.php) |
| Contrôle des privilèges | 17 tests de privilèges rapportés ; 6 contrôles supplémentaires du RBAC v2 avec `RBAC_V2_PASS` | [Guide RBAC v2](web/README_RBAC_V2.md) |
| Authentification | Sessions, journalisation et accès selon le rôle | [Guide Auth](web/README_AUTH.md) |
| Injection SQL | 3 cas de test PASS et `SQL_INJECTION_DEMO_PASS`, démonstration avant/après | [Preuve](preuves/01_terminal_sql_injection_PASS.png) |
| Chiffrement et TLS | `TLS_CHECK_PASS`, TLS 1.3 documenté | [Guide Phase 6](web/README_PHASE6.md) |
| Boutique | 17 cas de recette : 15 PASS observés et 2 PASS déclarés dans la fiche historique | [Recette fonctionnelle](docs/RECETTE_TESTS.md) |
| Surveillance | 8 règles de fraude, vue de synthèse, historique des prix et journalisation | [Vues SQL](PROJET_DATASEC_DATABASE/database/datasec_rbac_v2_views.sql) |
| Sauvegarde / restauration | Procédure et critères de récupération, `BACKUP_AND_RECOVERY_PASS` attendu | [Script de récupération](PROJET_DATASEC_DATABASE/scripts/datasec_backup_restore.sh) |
| Durcissement | 37 PASS / 0 FAIL après durcissement | [Rapport final, p. 31–33](docs/DataSec_Shop_Final.pdf) |
| Incident simulé | Investigation et chronologie du 19 décembre 2026 | [Rapport final, p. 33–35](docs/DataSec_Shop_Final.pdf) |
| Évaluation finale | 9 questions d'évaluation renseignées positivement selon le rapport | [Rapport final, p. 36](docs/DataSec_Shop_Final.pdf) |
| Livrables | Rapport final et vidéo de démonstration disponibles | [PDF](docs/DataSec_Shop_Final.pdf) · [MP4](docs/DataSec_Shop_Demo.mp4) |

### Guide de démonstration finale

1. Présenter l'architecture de la base, les rôles et les fonctionnalités de la boutique.
2. Montrer l'authentification, le contrôle des accès et le moindre privilège.
3. Présenter les captures avant/après de l'injection SQL dans l'environnement autorisé.
4. Expliquer le hachage, le chiffrement des données et le transport TLS.
5. Présenter la surveillance, les alertes et la restauration de sauvegarde.
6. Présenter le durcissement, le scénario d'incident, l'analyse et les conclusions du groupe.

### Conclusion

DATASEC illustre une approche intégrée de la sécurité des bases de données : prévenir les vulnérabilités, limiter les privilèges, protéger les informations, détecter les comportements anormaux et assurer la récupération. Le code et les captures disponibles permettent de reproduire les contrôles documentés dans un cadre pédagogique. Le projet final ne constitue pas une certification de sécurité pour un déploiement en production ; les certificats, les sauvegardes, les permissions et la configuration de chaque environnement doivent être maintenus dans le temps.

---

## 13. Références et outils utilisés

- Énoncé du projet et fiches de TP du cours *Data Security* (UIR, 2026-2027).
- Documentation MySQL 8 : rôles, privilèges par colonne, `REQUIRE SSL`, `require_secure_transport`, `ALTER INSTANCE RELOAD TLS`.
- Documentation PHP : PDO MySQL, `password_hash` / `password_verify`, OpenSSL (`openssl_encrypt` AES-256-GCM, génération de certificats).
- OWASP : Authentication Cheat Sheet, Session Management Cheat Sheet, SQL Injection Prevention Cheat Sheet.
- Wireshark / Npcap pour les preuves réseau.
- **Assistants IA**, à citer dans la section Références du rapport comme l'exige l'énoncé :
  - **Claude (Anthropic)** : code des Phases 3 et 6 (connexion, sessions, TLS), RBAC v2 (vues, détection de fraude, comptes par fonction) et la documentation initiale ;
  - **ChatGPT (OpenAI)** : boutique et pages par rôle (PR #2), d'après `docs/LIVRAISON_FULLSTACK_AU_GROUPE.md`, ainsi que la mise à jour finale du README.
  
  Les résultats historiques sont attribués au groupe et à ses fiches de recette. La présente mise à jour documentaire ne correspond pas à une nouvelle exécution des tests. Chaque membre doit pouvoir expliquer le code et les mesures de sécurité.
