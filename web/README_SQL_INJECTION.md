# Phases 4 et 5 — Analyse et prevention d'une injection SQL

**Projet :** Secure E-Commerce Management System — Groupe 8.

## 1. Situation initiale du depot

- `web/app/db.php` fournit deja `q($sql, $params)` avec `PDO::ATTR_EMULATE_PREPARES = false`.
- `web/app/auth.php` recherche l'utilisateur par une requete parametree : ne pas modifier ce login.
- Le serveur de donnees est **MySQL Community Server 8+** : ne pas utiliser MariaDB integree a XAMPP.
- `ds_app` est le compte applicatif a droits limites. On utilise uniquement des produits fictifs.
- Le README du groupe impose que les **tests d'attaque aient lieu uniquement sur la VM de laboratoire autorisee**.

## 2. Livrables developpes pour les Phases 4-5

1. `web/app/product_search.php` : fonction PHP de recherche par SKU utilisant un `?` PDO.
2. `web/public/products.php` : page de recherche fonctionnelle, authentification necessaire, validation cote serveur, affichage echappe et messages d'erreur generiques.
3. `PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php` : exemple *volontairement vulnerable*, **CLI uniquement**, hors du repertoire web public, avec preuve avant/apres sur la VM.

Ne **jamais** copier la fonction vulnerable dans `web/public`.

## 3. Execution du site securise sur Windows

Prerequis : avoir termine la configuration MySQL/TLS et l'authentification du README principal. Ne pas relancer `secure_setup.php` inutilement.

Ouvrir `cmd`, dans le dossier racine `projet-datasec-main` :

```bat
C:\xampp\php\php.exe -l web\app\product_search.php
C:\xampp\php\php.exe -l web\public\products.php
C:\xampp\php\php.exe -l PROJET_DATASEC_DATABASE\labs\sql_injection_before_after.php
C:\xampp\php\php.exe -S 127.0.0.1:8000 -t web\public
```

Ouvrir `http://127.0.0.1:8000/login.php`, se connecter avec son compte de demonstration local (identifiants dans le repertoire prive) et ouvrir `http://127.0.0.1:8000/products.php`.

Tester `DS-PC-001` : un produit normal si les donnees fictives sont chargees. Tester un SKU inexistant : zero resultat. Tester une valeur avec apostrophes : la page refuse la saisie (validation cote serveur).

## 4. Test AVANT / APRES dans la VM de TP autorisee

La VM doit disposer de MySQL 8+, du schema, des donnees fictives et du fichier prive `datasec_private/app_config.json` valide pour cette VM (ne jamais copier les secrets d'un autre membre). Selon la configuration Apache/VM, ajuster `DATASEC_CONFIG` si necessaire.

Dans un terminal **sur la VM autorisee**, a la racine du depot :

```sh
php -l PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php
export DATASEC_AUTHORIZED_LAB=1
php PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php --authorized-lab
```

Verifier que le script annonce `ds_app@localhost`, pas `root`.

Le script execute exactement le meme jeu d'essais sur la version vulnerable et la version corrigee, en lecture seule sur `products` :

| Entree | Version vulnerable (avant) | Version parametree (apres) |
| --- | --- | --- |
| SKU fictif existant | 1 resultat | 1 resultat |
| `' OR '1'='1` | plusieurs produits (contournement du filtre) | 0 resultat |
| `DS-INEXISTANT-999` | 0 resultat | 0 resultat |

Le nombre exact de produits retournes peut varier selon la VM. Le script verifie les attentes et affiche `RESULT: SQL_INJECTION_DEMO_PASS` uniquement si les trois tests reussissent.

**Explication :** avant, la valeur introduit `OR '1'='1'` dans la requete SQL concatenee ; elle modifie la condition de filtre. Apres, le serveur traite la meme entree comme une seule valeur de `sku`, et non comme du SQL executable. Le controle n'utilise ni compte administrateur, ni modification/destruction de donnees.

## 5. Mesures et limites

- **Mitigation principale** : prepared statements + parametres PDO ; `ATTR_EMULATE_PREPARES=false` dans `web/app/db.php`.
- **Defense complementaire** : validation du SKU cote serveur (caracteres autorises et longueur maximale).
- **Defense complementaire** : `ds_app` possede uniquement les droits de lecture necessaires pour le catalogue.
- **Defenses complementaires** : session requise et encodage HTML des valeurs affichees (`h()`).
- **Limite** : les requetes parametrees ne remplacent pas RBAC, l'echappement HTML ni la validation metier ; les noms de colonnes dynamiques doivent provenir d'une liste de choix predeterminie.
- **Isolation** : la requete vulnerable ne se trouve que dans un script CLI de labo et n'est jamais exposee au navigateur.

## 6. Captures et texte pour le rapport

**Captures conseillees :**

1. Test d'un produit valide dans `products.php` (application fonctionnelle).
2. Code de construction SQL par concatenation dans le script CLI (AVANT).
3. Terminal de VM avec les resultats AVANT/APRES et `SQL_INJECTION_DEMO_PASS`.
4. Code de requete parametree dans `web/app/product_search.php` (APRES).
5. `SHOW GRANTS` pour `ds_app`, avec les secrets caches, si autorise et deja configure.

**Paragraphe rapport en anglais, a adapter avec les captures effectives :**

> We evaluated an SQL injection vulnerability in a deliberately unsafe product lookup implemented exclusively in an authorized command-line lab. The vulnerable version concatenated a user-controlled SKU value into an SQL query. During the controlled test, a boolean expression altered the WHERE condition and returned multiple catalog records instead of the intended exact-match product. We remediated the issue using native PDO prepared statements and parameter binding, supported by server-side SKU validation and a least-privileged database account. Repeating the same test against the parameterized query returned no matching records while legitimate searches remained functional. The deliberately vulnerable code is not available through the web application.

## 7. Publication GitHub

Dans votre copie Git sous Windows :

```bat
git checkout main
git pull
git checkout -b phase4-5-sql-injection
git status

git add web/app/product_search.php web/public/products.php web/README_SQL_INJECTION.md PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php
git commit -m "Phases 4-5: SQL injection lab and prepared catalog lookup"
git push -u origin phase4-5-sql-injection
```

Ouvrir ensuite une Pull Request, faire relire les modifications et ne pas modifier les fichiers de vos camarades. Verifier qu'aucun secret, fichier `app_config.json` ou identifiant de demo n'est present dans le commit.
