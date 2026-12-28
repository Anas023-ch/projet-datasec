# LIVRAISON — DataSec Shop : interfaces et backend PHP (lots 1 à 5)

## À qui s'adresse cette archive ?

Au groupe **E-Commerce Management System / Database Security** pour intégrer la contribution **frontend + backend PHP** (catalogue, panier, commandes, gestion des produits, finances, audit, admin), en conservant le travail existant du groupe.

**Point d'entrée de cette livraison : ce document.** Le `README.md` original, ainsi que `web/README_AUTH.md` et `web/README_PHASE6.md`, restent inchangés et décrivent l'installation initiale, l'authentification et le chiffrement TLS. Ils ne reflètent pas nécessairement les pages ajoutées dans les lots 1 à 5 : le présent document en est le complément.

## Statut et périmètre

| Rôle | Pages | Fonctionnalités réalisées |
|---|---|---|
| Tous les comptes autorisés | `login.php`, `dashboard.php`, `catalogue.php` | Authentification existante conservée, accueil par rôle, lecture et filtrage du catalogue |
| Customer | `cart.php`, `checkout.php`, `my_orders.php` | Panier en session ; commande avec stock vérifié en transaction ; paiement fictif en attente ; historique limité au client |
| Catalog Manager | `manage_products.php`, `product_form.php` | Lecture, ajout, modification et archivage logique des produits ; pas de DELETE |
| Accountant | `finance.php` | Consultation limitée des commandes et paiements simulés, filtre par statut ; lecture seule |
| Auditor | `audit.php` | Journaux d'audit et tentatives de connexion ; lecture seule |
| Admin | `admin.php` | Liste des utilisateurs, rôles, états, filtres, emails masqués ; lecture seule |

L'application comporte des espaces métiers **de démonstration** : pas de paiement réel, pas de véritable traitement bancaire ni de déploiement public. La page Admin ne modifie pas les utilisateurs ou leurs privilèges.

## Modifications par rapport à l'archive originale du groupe

- **23 fichiers originaux** comparés, **aucun supprimé**.
- **21 fichiers originaux inchangés**, notamment `web/app/auth.php`, `web/app/db.php`, `web/app/config.php`, `web/public/logout.php`, **tous les scripts SQL originaux**, les scripts TLS, les scripts de sauvegarde, les README et `.gitignore`.
- **2 fichiers originaux modifiés** pour l'interface et la navigation : `web/public/login.php`, `web/public/dashboard.php`.
- **27 fichiers ajoutés** dans les lots 1 à 5 (services PHP, pages PHP, CSS, trois scripts SQL complémentaires et notices des lots). Les documents de livraison de ce ZIP sont ajoutés en plus.
- Voir `MANIFESTE_CHANGEMENTS.md` pour la liste détaillée et la comparaison des fichiers originaux.

**Correction intégrée :** `web/app/catalog_manager.php` active simultanément `ds_app_auth_role` et `ds_app_catalog_write_role` pendant l'écriture produit. Le premier test sur Windows échouait par `SELECT command denied` ; la correction a permis de modifier et d'ajouter un produit dans MySQL sur le poste du membre testeur. Le rôle SQL par défaut est restauré après l'opération.

## Installer / lancer sur un PC déjà configuré

1. Décompresser ce ZIP dans un **nouveau dossier**, sans écraser le dossier déjà validé. Ne pas recréer la base ni les comptes.
2. Les prérequis **déjà installés sur le PC de test** sont : MySQL 8.4, PHP XAMPP, base `datasec_ecommerce`, compte limité `ds_app`, configuration TLS vérifiée et fichiers privés locaux `datasec_private` **hors du dépôt**.
3. Les scripts de permissions additionnels, à faire examiner / approuver par le responsable RBAC du groupe pour la configuration commune, sont :
   - `PROJET_DATASEC_DATABASE/database/datasec_storefront_grants.sql` (commandes et stock)
   - `PROJET_DATASEC_DATABASE/database/datasec_catalog_manager_grants.sql` (écriture catalogue)
   - `PROJET_DATASEC_DATABASE/database/datasec_finance_audit_grants.sql` (lecture finances / audit)
4. Sur un PC **où ces GRANT ont déjà été appliqués**, **ne pas les rejouer**. Ils ont été appliqués avec succès sur le PC de test du membre. Ne pas rejouer non plus les scripts de création initiale ou de génération de secrets.
5. Depuis le dossier `projet-datasec-main` dans **CMD**, fermer un éventuel ancien serveur PHP (`Ctrl+C`), puis lancer :

   ```bat
   "C:\xampp\php\php.exe" -S 127.0.0.1:8000 -t "web\public"
   ```

6. Ouvrir `http://127.0.0.1:8000`. Les comptes fictifs sont définis localement dans `%USERPROFILE%\datasec_private\demo_accounts.json` ; **ne pas envoyer ce fichier**.
7. Conserver les fichiers SQL et les notices de contribution lors de l'intégration, car les fonctionnalités métier ont besoin des privilèges complémentaires approuvés.

## À ne pas faire

- Ne **jamais** inclure dans un ZIP / GitHub : `demo_accounts.json`, `app_config.json`, `encryption_key_v1.json`, les fichiers `.pem`, les fichiers de mots de passe, les dumps ou les captures contenant des secrets. **Aucun de ces fichiers privés n'est inclus ici.**
- Ne pas remplacer le compte limité `ds_app` par `root`.
- Ne pas exposer publiquement le serveur de développement PHP : **navigateur → PHP reste en HTTP local**, même si **PHP → MySQL** utilise TLS 1.3.
- Ne pas confondre l'activation d'un rôle SQL sur le **compte de service partagé `ds_app`** avec une identité MySQL différente pour chaque personne. Les contrôles côté PHP (`require_login`, vérifications de propriété, validations, CSRF) restent critiques.

## Ce qui a été testé et ce qui reste

Les résultats visibles des essais sur le PC du membre sont consignés dans `RECETTE_TESTS.md`. Les captures ont été présentées dans la discussion de travail, mais ne sont **pas incluses dans ce ZIP**, pour éviter d'embarquer des informations sensibles ou des chemins locaux. Les scénarios critiques à compléter avant la démonstration finale y sont également listés.

## Attribution et rapport

Cette contribution couvre **les interfaces et leurs services PHP métier** ; la création de la BD, l'authentification initiale et le TLS ont été réalisés par les autres membres. Le professeur demande de déclarer les outils et sources utilisés : **préciser l'assistance de ChatGPT/OpenAI** dans la section correspondante du rapport, vérifier et comprendre chaque bloc de code présenté.

Cette archive ne prétend pas terminer les phases 4, 5, 9 ou 10 du projet de sécurité dans leur totalité. L'équipe doit conserver les tests, les preuves et la documentation de ces phases séparément.
