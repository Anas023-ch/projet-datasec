# Phase 3 - Authentification securisee (Nada)

Page de connexion PHP branchee sur la base de Ghali (`datasec_ecommerce`), avec le compte limite `ds_app`.

## Ce qui est en place

| Exigence de l'enonce | Implementation |
| --- | --- |
| Comptes individuels | Table `users`, un compte par personne (6 comptes de demo) |
| Login | `public/login.php` |
| Stockage securise / hachage | `password_verify()` sur les hachages Argon2id crees par `datasec_secure_setup.php` |
| Identification du role | Jointure `users` -> `roles`, role garde en session, `require_login(['admin'])` pour restreindre une page |
| Gestion de session | Cookie `HttpOnly` + `SameSite=Strict`, `session_regenerate_id()` apres connexion, expiration apres 15 min d'inactivite ou 8 h |
| Logout | `public/logout.php` (POST + jeton CSRF), session et cookie detruits |
| Echecs d'authentification | Message unique, blocage apres 5 echecs en 15 min par compte (20 par IP), meme temps de reponse pour un e-mail inconnu |
| Journalisation (aide la Phase 7) | Chaque tentative dans `login_attempts` et `audit_logs` (qui, quoi, quand, resultat, IP) |

## Installation (apres le README de Ghali, etapes 1 a 5)

1. Lancer une fois, en DBA, le nouveau script SQL :

   ```bash
   mysql -u root -p < PROJET_DATASEC_DATABASE/database/datasec_auth_grants.sql
   ```
   (Sur la VM Ubuntu : `sudo mysql < ...`)

   Il donne a `ds_app` le droit de LIRE quelques colonnes de `login_attempts`, necessaire pour compter les echecs. Toujours ni UPDATE ni DELETE.

2. Lancer le site depuis la racine du depot :

   ```bash
   php -S 127.0.0.1:8000 -t web/public
   ```
   Puis ouvrir http://127.0.0.1:8000.
   Mac XAMPP : remplacer `php` par `/Applications/XAMPP/xamppfiles/bin/php`.

3. Les mots de passe des comptes de demo sont dans `~/datasec_private/demo_accounts.json` (fichier prive, jamais sur GitHub).

Le fichier de configuration est lu dans `~/datasec_private/app_config.json`. Pour un autre emplacement (Apache par exemple), definir la variable d'environnement `DATASEC_CONFIG`.

## Tests a refaire pour le rapport (captures)

1. Ouvrir `dashboard.php` sans etre connecte -> redirection vers `login.php`.
2. Connexion avec le bon mot de passe -> page de son role.
3. E-mail inconnu, puis mauvais mot de passe -> meme message "E-mail ou mot de passe incorrect".
4. 5 mauvais mots de passe puis le bon -> "Trop de tentatives echouees".
5. Deconnexion puis retour sur `dashboard.php` -> redirection vers `login.php`.
6. Requete de preuve :

   ```sql
   SELECT attempted_email, success, failure_reason, attempted_at FROM login_attempts ORDER BY attempt_id;
   SELECT actor_user_id, db_account, action, outcome, details, occurred_at FROM audit_logs WHERE action IN ('login','logout');
   ```

## A dire a l'oral : clair, chiffrement, hachage, hachage securise

- **En clair** : le mot de passe est lisible par quiconque lit la table (fuite = tous les comptes).
- **Chiffrement** : reversible avec une cle ; si la cle fuit, tous les mots de passe sont lus. Inadapte : on n'a jamais besoin de relire un mot de passe.
- **Hachage simple (MD5, SHA-1)** : irreversible, mais tres rapide et sans sel -> craquage par dictionnaire en secondes (Lab 3.2, hashcat `-m 0`).
- **Hachage securise (Argon2id, bcrypt)** : sel aleatoire par utilisateur + calcul volontairement lent et gourmand en memoire -> meme deux mots de passe identiques donnent des hachages differents, et chaque essai coute cher a l'attaquant.

## Limites connues (prochaines etapes)

- Pas encore de HTTPS : le cookie passera en `Secure` automatiquement des que le site sera servi en HTTPS (Phase 6).
- `password_needs_rehash()` n'est pas utilise : `ds_app` n'a pas le droit UPDATE sur `users` (choix de moindre privilege).
- Les pages metier de chaque role (catalogue, finance...) restent a construire ; elles devront appeler `require_login([...roles autorises])`.
