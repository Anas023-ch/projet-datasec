# DataSec Shop — Phases 4 et 5 : SQL Injection Analysis & Prevention

**Module :** Database Security — Secure E-Commerce Management System  
**Projet du groupe :** DataSec Shop  
**Contribution :** Phase 4 (Controlled Vulnerability Analysis) et Phase 5 (SQL Injection Prevention & Secure Coding)  
**Environnement réellement testé :** Ubuntu (VMware, laboratoire autorisé), MySQL 8.0.46, PHP CLI avec PDO MySQL.  
**Résultat vérifié le 21 novembre 2026 :** `RESULT: SQL_INJECTION_DEMO_PASS` (voir `preuves/01_terminal_sql_injection_PASS.png`).

> **Périmètre de sécurité :** exécuter la démonstration vulnérable uniquement dans la VM de laboratoire autorisée, sur la base fictive du groupe, avec le compte SQL `ds_app` et des requêtes **en lecture seule**. Ne jamais exposer la fonction vulnérable sur Internet, dans `web/public` ou dans une application de production.

## 1. Résumé de ce qui a été réalisé

La fonctionnalité choisie est la **recherche d'un produit e-commerce par sa référence SKU**. Deux implémentations sont comparées :

- **Avant (vulnérable)** : une requête SQL construite par concaténation directe d'une entrée utilisateur. Une chaîne injectée peut modifier la condition de recherche.
- **Après (corrigée)** : une requête SQL paramétrée utilisant `PDO::prepare()` et `execute()` ; la valeur du SKU ne modifie plus la structure SQL.
- **Contrôles complémentaires** : validation côté serveur du SKU (caractères autorisés et longueur), session requise pour la page Web, échappement HTML, messages d'erreur génériques, compte MySQL à droits limités.
- **Validation pratique** : trois cas ont été exécutés avec succès sur Ubuntu et le test a affiché `SQL_INJECTION_DEMO_PASS`.

L'authentification du groupe n'a pas été remplacée ni modifiée. Le code volontairement vulnérable est placé dans `PROJET_DATASEC_DATABASE/labs/`, à l'extérieur du répertoire Web public.

## 2. Fichiers livrés et intégration manuelle (sans GitHub)

À la racine du ZIP de contribution, les fichiers reprennent les mêmes chemins que ceux du projet complet :

| Chemin | Rôle |
|---|---|
| `web/app/product_search.php` | Fonction `find_products_by_sku()` sécurisée, validation `is_valid_sku()` |
| `web/public/products.php` | Formulaire Web de recherche, accessible après connexion |
| `PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php` | Démonstration contrôlée et automatisée avant/après, CLI seulement |
| `web/README_SQL_INJECTION.md` | Documentation technique complémentaire originale |
| `README_Phases_4_5_SQL_Injection.md` | Ce guide de remise et de reproduction des tests |
| `preuves/01_terminal_sql_injection_PASS.png` | Capture réelle du résultat des tests sur Ubuntu |

**Intégration :** décompresser l'archive de contribution **dans la racine du projet du groupe**, en conservant les sous-dossiers `web/` et `PROJET_DATASEC_DATABASE/`. Examiner les éventuels conflits avant tout remplacement. Le ZIP ne contient aucun fichier de secrets ni de sauvegarde privée.

## 3. Prérequis de la VM de TP

- VM Ubuntu du cours, utilisée avec autorisation.
- **MySQL Server 8+** et base fictive `datasec_ecommerce` ; le client `mysql --version` seul ne prouve pas que le serveur tourne.
- PHP CLI 8+ avec extensions PDO / `pdo_mysql`.
- Projet complet du groupe (scripts de base de données + code existant), auquel ajouter les fichiers de contribution ci-dessus.
- Compte MySQL **`ds_app`** limité et configuré localement dans `~/datasec_private/app_config.json`, avec les clés `dsn`, `username`, `password` comme attendu dans `web/app/config.php`. Ne jamais transférer ce fichier, le mot de passe ou les clés privées au groupe.

Pour vérifier/installer les outils manquants dans une VM autorisée (si nécessaire) :

```bash
sudo apt update
sudo apt install -y php-cli php-mysql mysql-server unzip
mysql --version
php -v
php -m | grep -Ei '^(PDO|pdo_mysql)$'
sudo systemctl is-active mysql
sudo mysql -e "SELECT VERSION();"
```

### Chargement initial de la base (uniquement sur une VM vierge)

Les fichiers SQL du groupe sont à importer **depuis le projet complet**, sans réécrire les tables manuellement. Depuis sa racine :

```bash
cd ~/Downloads/projet-datasec_phases_4_5/projet-datasec-main
sudo mysql < PROJET_DATASEC_DATABASE/database/datasec_schema.sql
sudo mysql < PROJET_DATASEC_DATABASE/database/datasec_initial_data.sql
sudo mysql < PROJET_DATASEC_DATABASE/database/datasec_rbac_roles.sql
sudo mysql -e "SELECT COUNT(*) AS active_products FROM datasec_ecommerce.products WHERE is_active = 1;"
```

**Ne pas réimporter à l'aveugle dans une base déjà configurée par un autre membre.** Les comptes et leurs permissions doivent être vérifiés sur chaque VM. Pour cette démonstration seule, `ds_app` n'a besoin que de `SELECT` sur `datasec_ecommerce.products` ; la configuration complète du groupe peut comporter d'autres permissions et TLS.

## 4. Commandes de vérification et de test (Ubuntu)

À exécuter dans le terminal **de la VM autorisée**, depuis la racine du projet :

```bash
# 1) Se placer dans le projet complet décompressé
cd ~/Downloads/projet-datasec_phases_4_5/projet-datasec-main

# 2) Vérifier la base et les données de test
sudo mysql -e "SELECT VERSION();"
sudo mysql -e "SELECT sku, product_name FROM datasec_ecommerce.products;"

# 3) Vérifier la syntaxe de tous les nouveaux fichiers PHP
php -l web/app/product_search.php
php -l web/public/products.php
php -l PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php

# 4) Vérifier la connexion PDO avec le compte applicatif limité
php -r 'require "web/app/db.php"; echo db()->query("SELECT CURRENT_USER()")->fetchColumn(), PHP_EOL;'
# Attendu : ds_app@localhost (ou autre hôte ds_app autorisé), jamais root.

# 5) Lancer la démonstration DANS LA VM AUTORISÉE uniquement
export DATASEC_AUTHORIZED_LAB=1
php PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php --authorized-lab
```

Le script refuse son exécution hors CLI ou si le drapeau `--authorized-lab` et la variable `DATASEC_AUTHORIZED_LAB=1` sont absents. Il vérifie aussi que la connexion utilise `ds_app` et qu'au moins deux produits actifs existent. Les requêtes de démonstration n'écrivent ni ne suppriment de données.

**Option pour garder une trace textuelle** (à exécuter à la place de la dernière commande) :

```bash
php PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php --authorized-lab | tee ~/Downloads/resultats_sql_injection.txt
```

## 5. Résultats réellement observés sur la VM

Capture vérifiée le **21/11/2026**, affichant le compte `ds_app@localhost`, **6 produits actifs** :

| Test | Entrée | Avant (vulnérable) | Après (sécurisée) | Résultat |
|---|---|---:|---:|---|
| 1. Recherche normale | `DS-KEY-001` | 1 | 1 | PASS |
| 2. Injection SQL contrôlée | `' OR '1'='1` | 6 | 0 | PASS |
| 3. SKU inexistant | `DS-INEXISTANT-999` | 0 | 0 | PASS |

**Sortie finale affichée :**

```text
RESULT: SQL_INJECTION_DEMO_PASS
```

Ce résultat prouve la correction pour **ces trois scénarios sur la base fictive du laboratoire**. Il ne constitue pas un audit exhaustif de toute l'application.

## 6. Code expliqué : cause et remédiation

**Avant — concaténation dangereuse (fichier de laboratoire uniquement) :**

```php
$sql = "SELECT sku FROM products WHERE sku = '$sku' AND is_active = 1 ORDER BY sku LIMIT 20";
return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
```

Quand `$sku` contient `' OR '1'='1`, l'entrée est incorporée à l'expression SQL, ce qui modifie le filtre et retourne plusieurs produits.

**Après — valeur liée à un paramètre :**

```php
$stmt = $pdo->prepare(
    'SELECT sku FROM products WHERE sku = ? AND is_active = 1 ORDER BY sku LIMIT 20'
);
$stmt->execute([$sku]);
return $stmt->fetchAll(PDO::FETCH_COLUMN);
```

L'entrée reste une seule valeur de `sku`, non interprétée comme une partie de la requête. Le fichier `web/app/db.php` du groupe utilise `PDO::ATTR_EMULATE_PREPARES = false` et fournit la fonction `q()` ; `web/app/product_search.php` réemploie cette infrastructure.

Sur la page Web `web/public/products.php`, `is_valid_sku()` restreint les références à 1–50 caractères (`A–Z`, `a–z`, chiffres, `_`, `-`) : le formulaire refuse donc la chaîne d'injection. Cette validation **complète**, mais ne remplace pas, les requêtes préparées. L'interface sécurisée n'expose jamais la version vulnérable.

## 7. Vérification facultative de l'interface Web sur Windows

Depuis la racine du projet complet sous Windows (serveur MySQL du groupe opérationnel, configuration privée et compte client de démonstration disponibles) :

```powershell
C:\xampp\php\php.exe -l web\app\product_search.php
C:\xampp\php\php.exe -l web\public\products.php
C:\xampp\php\php.exe -S 127.0.0.1:8000 -t web\public
```

Ouvrir `http://127.0.0.1:8000/login.php`, se connecter avec un compte de démonstration, puis `http://127.0.0.1:8000/products.php`.

- Recherche `DS-PC-001` : **un produit** si le jeu de données fictif a été importé.
- Recherche `DS-FAUX-999` : **zéro produit**.
- Recherche `' OR '1'='1` : **saisie invalide**, refusée par la validation serveur ; ce refus côté Web ne remplace pas le test avant/après du script CLI.

**Attention :** ne pas lancer la version volontairement vulnérable dans le navigateur. Ne pas utiliser de systèmes publics ou tiers pour les tests.

## 8. Captures à transmettre au groupe

1. **Obligatoire — Résultat terminal Ubuntu :** capture `preuves/01_terminal_sql_injection_PASS.png` avec les trois cas et le message `RESULT: SQL_INJECTION_DEMO_PASS`. **Déjà fournie dans ce ZIP.**
2. **Recommandée — Code vulnérable :** capture de la fonction `unsafe_product_search_FOR_LAB_ONLY()` dans `PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php` ; nom conseillé `02_code_avant.png`.
3. **Recommandée — Code corrigé :** capture de `find_products_by_sku()` dans `web/app/product_search.php` et/ou de `q()` dans `web/app/db.php` ; nom conseillé `03_code_apres.png`.
4. **Complémentaire — Interface Web :** capture d'une recherche valide dans `products.php` et du refus d'un SKU invalide ; noms suggérés `04_recherche_valide.png`, `05_validation_saisie.png`.

Ne jamais inclure les fichiers `app_config.json`, `demo_accounts.json`, les mots de passe, les clés de chiffrement ou des captures les révélant.

## 9. Conclusion pour le rapport

> In our authorized Ubuntu lab, we demonstrated an SQL injection vulnerability in a deliberately unsafe product lookup. The vulnerable query directly concatenated the user-supplied SKU into SQL. The injection test returned six records before remediation. We corrected the lookup using PDO prepared statements and parameter binding; the same input then returned zero records, while normal product searches continued to work. All three controlled tests passed (`SQL_INJECTION_DEMO_PASS`). The vulnerable code is isolated in a command-line lab script and is not part of the public web application.

**Limites :** les tests reproduisent un cas de recherche de catalogue en lecture seule. Ils ne vérifient pas toutes les requêtes, tous les parcours utilisateur ni toutes les attaques possibles. La preuve doit être accompagnée des explications et des captures dans le rapport final du groupe.
