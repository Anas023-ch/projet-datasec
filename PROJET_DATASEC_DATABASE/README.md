# PROJET DATASEC - Base e-commerce pour le groupe

Ce dossier permet de recréer la base localement avec des secrets propres à chaque membre.
Il contient les scripts utilisés pour la base de Ghali, sans exporter ses identifiants,
ses clés, ses sauvegardes ni les données chiffrées de sa machine.

## Ce qui est partagé

- Le schéma des 10 tables, les relations et contraintes.
- Les rôles de l'application et un catalogue fictif commun.
- Les rôles MySQL et leurs permissions.
- La création des comptes de test.
- La génération locale de six utilisateurs fictifs, deux commandes et deux paiements simulés.
- Les tests RBAC et le test de sauvegarde/restauration.

Chaque membre obtient les mêmes données métier de démonstration, mais ses mots de passe,
ses hachages, ses clés et ses valeurs chiffrées seront différents. Les dates et certains
identifiants peuvent aussi différer : le code doit utiliser les références métier prévues.
Les modifications effectuées sur une copie locale ne sont pas synchronisées automatiquement.
Partager les évolutions du schéma sous forme de nouveaux scripts versionnés.

## Environnement et limites

Installation déjà testée chez Ghali : macOS ARM, MySQL Community Server 26.7.0 installé
sous `/usr/local/mysql`, PHP 8.2.4 XAMPP, PDO MySQL et OpenSSL.

Les commandes ci-dessous ciblent cet environnement Mac. Les scripts SQL ciblent MySQL,
pas le serveur MariaDB fourni par certaines installations XAMPP. XAMPP peut fournir PHP
pendant que le serveur MySQL utilisé est une installation distincte.

Pour Windows/Linux : les scripts SQL sont réutilisables, mais il faut adapter les chemins,
le socket/DSN et la saisie cachée du mot de passe dans le script PHP. Les scripts Bash
dépendent aussi des chemins Mac. Ne pas lancer tels quels ces scripts sur Windows.

Ce dossier ne comprend pas encore de site web, de sessions, de contrôle de propriété des
commandes par client, de démonstration SQL injection avant/après, ni de durcissement complet.
Le compte `ds_app` couvre actuellement l'authentification, la lecture du catalogue et
l'écriture des journaux. Il ne permet pas encore de créer des commandes depuis une interface.

## Installation sur un nouveau Mac

Ouvrir Terminal dans le dossier racine de cette archive décompressée (ou du dépôt).
Le serveur MySQL doit être démarré normalement, sans `--skip-grant-tables`.
Le mot de passe demandé par les imports est celui du compte root MySQL de CHAQUE membre.
Ne pas partager le mot de passe root de Ghali.

### 1. Créer le schéma et le catalogue

```bash
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_schema.sql
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_initial_data.sql
```

Résultats attendus : 10 tables, 7 clés étrangères, 14 CHECK activés, 5 rôles applicatifs,
3 catégories et 6 produits. Les scripts créent les objets absents sans effacer les existants ;
ils ne corrigent pas automatiquement une ancienne table dont la structure diffère.

### 2. Configurer les rôles MySQL

```bash
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p < database/datasec_rbac_roles.sql
```

Les rôles MySQL sont distincts des lignes de la table `roles`.

### 3. Créer les comptes de test UNE SEULE FOIS

Vérifier que `~/datasec_credentials.txt` n'existe pas déjà avant cette étape.
Si les comptes existent déjà, ne pas relancer : conserver leur fichier privé d'origine.

```bash
umask 077
/usr/local/mysql/bin/mysql --protocol=SOCKET --socket=/tmp/mysql.sock -u root -p --batch --raw < database/datasec_rbac_accounts.sql > "$HOME/datasec_credentials.txt"
```

Juste après, `echo $?` doit afficher `0`. Une erreur peut laisser une création partielle :
arrêter et diagnostiquer avant toute nouvelle tentative. Ne pas écraser le fichier privé.

### 4. Tester les permissions

```bash
bash scripts/datasec_test_rbac.sh
```

Résultat attendu : `17 PASS, 0 FAIL`. Le rapport sans mots de passe est créé dans
`~/datasec_rbac_results.txt`. Un refus d'accès attendu compte comme un succès du test.

### 5. Générer les données protégées et le compte PHP local

```bash
/Applications/XAMPP/xamppfiles/bin/php -l scripts/datasec_secure_setup.php
/Applications/XAMPP/xamppfiles/bin/php scripts/datasec_secure_setup.php
```

La première commande doit afficher `No syntax errors detected`. La seconde demande le
mot de passe root MySQL, masqué pendant la saisie, puis doit afficher `SECURE_SETUP_PASS`.
Elle utilise PDO avec des requêtes préparées pour les données, et OpenSSL AES-256-GCM.
Les mots de passe utilisent Argon2id si disponible, sinon bcrypt coût 12.

Les fichiers suivants sont créés UNIQUEMENT sur la machine du membre :

| Fichier privé | Utilité |
| --- | --- |
| `~/datasec_private/app_config.json` | Connexion locale du compte `ds_app` |
| `~/datasec_private/encryption_key_v1.json` | Clé de chiffrement locale |
| `~/datasec_private/demo_accounts.json` | Identifiants des utilisateurs fictifs locaux |
| `~/datasec_credentials.txt` | Identifiants des comptes MySQL de test locaux |

Ne pas committer, envoyer ou mettre ces fichiers dans `htdocs`. Chaque membre utilise
ses propres fichiers. Le script ne conserve pas le mot de passe root.
Une réexécution conserve les secrets existants ; ne pas les supprimer pour recommencer.

### 6. Tester la restauration avec les données protégées présentes

```bash
bash scripts/datasec_backup_restore.sh
```

Résultat attendu : `BACKUP_AND_RECOVERY_PASS`. Le script sauvegarde la base puis simule
la perte de `order_items` dans une nouvelle base `datasec_recovery_...`, jamais dans
`datasec_ecommerce`. Il conserve la copie de restauration pour la démonstration.
Les exports SQL sont dans `~/datasec_backups/`. Ils ne sauvegardent pas les comptes MySQL,
leurs rôles ni les clés externes. Protéger et sauvegarder les clés séparément.
Le test compare les données chiffrées ; il ne teste pas le déchiffrement dans la copie restaurée.

## Partage avec GitHub

Décompresser l'archive et ajouter son contenu dans un dossier `database_setup/` du dépôt
privé de votre groupe. Ajouter le contenu du `.gitignore` fourni au `.gitignore` du dépôt
(sans remplacer les règles existantes). Inviter les cinq collègues comme collaborateurs
depuis les paramètres du dépôt ; chacun clone le dépôt et suit ce README.

Partager les scripts, pas les secrets ni le dossier de données interne de MySQL.
Ne pas inclure `~/datasec_private`, les identifiants ni les sauvegardes privées.
Le `.gitignore` n'efface pas un secret qui a déjà été committé : dans ce cas, retirer le
fichier du suivi et remplacer les secrets exposés.

Sur le Mac déjà configuré de Ghali, NE PAS refaire l'installation pour partager l'archive.

## Une seule base commune en direct ?

Ce dossier fournit des copies locales indépendantes. Une base commune nécessite un serveur
de laboratoire accessible par les membres, des comptes nominatifs et un accès réseau limité
via VPN ou tunnel SSH. Respecter l'environnement de labo autorisé par le professeur.
Ne pas exposer le MySQL personnel sur Internet ni ouvrir le port 3306 au public.
