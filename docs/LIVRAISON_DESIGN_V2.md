# DataSec Shop — Refonte visuelle v2

## Objectif

Améliorer l'apparence de l'application E-Commerce existante **sans changer son fonctionnement** ni les composants de sécurité du projet commun.

Cette livraison reprend le ZIP `DataSec_Shop_Contribution_FullStack_Final.zip` et ajoute une couche de design locale. Tous les espaces du site en bénéficient : connexion, tableau de bord, catalogue, panier, commande, historique, Catalog Manager, Accountant, Auditor et Admin.

## Fichiers modifiés / ajoutés

| Fichier | Changement |
|---|---|
| `web/public/assets/css/polish.css` | **Nouveau** : couleurs, cartes, formulaires, tableaux, boutons, adaptation mobile et login. Aucun CDN ni dépendance externe. |
| `web/app/view.php` | **Modifié uniquement pour la présentation** : inclusion de `polish.css`, icônes SVG statiques des menus, fil d'espace et avatar décoratif dans la barre supérieure. Les menus conditionnés par rôle, le formulaire de déconnexion et le token CSRF sont conservés. |
| `web/public/login.php` | **Modifié uniquement côté HTML/CSS** : inclusion de `polish.css` et ajout d'un aperçu visuel explicitement décoratif du projet. Le traitement des connexions, les vérifications CSRF et les messages d'erreur sont conservés. |
| `LIVRAISON_DESIGN_V2.md` | **Nouveau** : cette notice. |

**Le fichier CSS original `style.css` est conservé, sans modification**, pour faciliter le retour arrière. Le nouveau fichier `polish.css` est chargé après pour surcharger les styles. Il n'y a pas de JavaScript supplémentaire.

## Fichiers explicitement inchangés

- `web/app/config.php` et `web/app/db.php` (configuration et connexion MySQL/TLS)
- `web/app/auth.php` (connexion, sessions, CSRF, droits)
- Tous les autres fichiers `web/app/` métier (produits, panier, commandes, finance, audit, admin)
- Tous les scripts SQL originaux et complémentaires de `PROJET_DATASEC_DATABASE/database/`
- Les scripts de tests, de sauvegarde et de certificats
- Les fichiers `README.md` existants
- `logout.php` et les autres pages fonctionnelles (hors `login.php`)

Aucun changement de table, de privilège MySQL, de connexion, de certificat ou de mot de passe.

## Installation locale Windows

1. Conserver le dossier précédent comme sauvegarde.
2. Décompresser ce ZIP dans un **nouveau dossier**.
3. Ne pas relancer les scripts d'initialisation MySQL : la base locale et les secrets privés existent déjà.
4. Arrêter le précédent serveur PHP si le port `8000` est encore utilisé (`Ctrl+C`).
5. Dans le nouveau dossier `projet-datasec-main`, lancer :

```bat
"C:\xampp\php\php.exe" -S 127.0.0.1:8000 -t "web\public"
```

6. Ouvrir `http://127.0.0.1:8000/login.php`.
7. Si l'ancien design reste affiché dans le navigateur, actualiser avec `Ctrl+F5` : `polish.css?v=2` évite généralement ce problème.

## Tests recommandés

- Connexion et déconnexion avec le compte de démonstration **sans partager son mot de passe**.
- Navigation par rôle (Customer, Catalog Manager, Accountant, Auditor, Admin).
- Catalogue, recherche et panier, puis commandes fictives.
- Gestion produit : modification/ajout et vérification en MySQL.
- Filtres Accountant et Admin, journaux Auditor.
- Accès interdit (par exemple un Customer sur `admin.php` ou `manage_products.php`).
- Affichage sur ordinateur et smartphone.

Les tests effectués pour cette refonte couvrent la vérification de syntaxe PHP, l'intégrité des fichiers sensibles et des aperçus statiques desktop/mobile. Ils **ne remplacent pas** les tests de bout en bout sur votre instance MySQL Windows.

## Retour arrière simple

En cas de problème visuel, retirer uniquement les deux lignes d'inclusion de `polish.css` dans `web/app/view.php` et `web/public/login.php`, ou reprendre les deux fichiers depuis l'archive FullStack précédente. **Ne pas toucher à la base de données pour annuler le design.**

## Note pour le groupe

Cette version est un lot **UI/design**, qui s'ajoute à la contribution full-stack existante. Les fichiers PHP modifiés restent des fichiers de présentation. Pour l'intégration commune, comparer uniquement `view.php`, `login.php` et le nouveau fichier `polish.css`.
