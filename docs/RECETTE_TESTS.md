# Recette fonctionnelle et sécurité — DataSec Shop

## Résultats observés sur le poste Windows du membre (19 novembre 2026)

Ces éléments proviennent des sorties et captures communiquées pendant les tests. Le ZIP lui-même **n'embarque ni base MySQL, ni secrets locaux**, et ces tests n'ont pas été rejoués dans cet environnement de préparation.

| ID | Parcours | Observation | Statut |
|---|---|---|---|
| T01 | MySQL 8.4 / 10 tables, 7 FK, 14 CHECK | Sorties SQL conformes | PASS observé |
| T02 | Initialisation sécurisée / `SECURE_SETUP_PASS` | 6 comptes fictifs, compte `ds_app` ; hachage et chiffrement vérifiés par le script du groupe | PASS observé |
| T03 | TLS `datasec_tls_check.php` | `TLS_CHECK_PASS` : connexion TLS 1.3 et certificat vérifié ; connexions non conformes rejetées | PASS observé |
| T04 | Client : login / dashboard | Tableau de bord Customer affiché, données de catalogue MySQL visibles | PASS observé |
| T05 | Client : catalogue et panier | 6 produits initiaux visibles ; panier et total affichés | PASS observé |
| T06 | Client : commande fictive | Commande 6 900 MAD enregistrée dans l'historique ; paiement en attente | PASS observé |
| T07 | Client : stock après commande | Clavier 33, souris 47, ordinateur portable 11 après passage de commande | PASS observé |
| T08 | Catalog Manager : modification | Prix Clavier Demo de 250 à 260 MAD après correction de `SET ROLE` | PASS observé |
| T09 | Catalog Manager : ajout | `Webcam Demo`, SKU `DS-WEB-001`, prix 350 MAD, stock 15 ; 7 produits affichés | PASS observé |
| T10 | Customer : accès direct à `manage_products.php` | Accès refusé | PASS observé |
| T11 | Accountant : commandes / paiements | 3 commandes, total fictif 7 450 MAD affiché | PASS observé |
| T12 | Accountant : filtre « en attente » | Une seule commande, 6 900 MAD affichée | PASS observé |
| T13 | Auditor : vue journaux | Traces `create_product`, `update_product`, `access_page` refusé visibles | PASS observé |
| T14 | Auditor : accès direct à `manage_products.php` | Accès refusé | PASS observé |
| T15 | Admin : comptes et rôles | Six utilisateurs et cinq rôles affichés, emails masqués | PASS observé |
| T16 | Admin : filtre customer | Filtre indiqué fonctionnel par le testeur | PASS déclaré |
| T17 | Customer : accès direct à `admin.php` | Accès refusé | PASS déclaré |

## Vérifications de code effectuées pendant la préparation de l'archive

- `php -l` sur **tous les fichiers PHP** : aucune erreur de syntaxe.
- Archive ZIP inspectée ; contrôle de conservation des 21 fichiers originaux inchangés.
- Aucun fichier de secrets locaux, clé privée ou dump exporté.
- Les tests avec MySQL ci-dessus sont **observés sur le PC du membre**, et non exécutés ici.

## Tests complémentaires à réaliser avant la livraison finale du projet

- [ ] Confirmer les filtres Admin avec comptes actifs / inactifs.
- [ ] Confirmer qu'un Customer ne peut voir **aucune commande d'un autre Customer**, y compris par URL directe.
- [ ] Vérifier les refus de `finance.php`, `audit.php`, `product_form.php`, `checkout.php`, `my_orders.php` pour les rôles non autorisés et visiteurs anonymes (HTTP 403 ou redirection prévue).
- [ ] Vérifier le refus de méthodes ou de requêtes non autorisées, et les contrôles CSRF sur les formulaires d'écriture (tests locaux contrôlés uniquement).
- [ ] Tester l'archivage d'un produit : invisible du catalogue, toujours visible dans la gestion, sans suppression physique.
- [ ] Vérifier que le comptable et l'auditeur ne peuvent pas **écrire** dans les tables sous leurs rôles SQL : tests de privilèges du groupe.
- [ ] Vérifier que toute commande est transactionnelle en cas de stock insuffisant et qu'aucune commande partielle n'est conservée.
- [ ] Vérifier la rotation/récupération des clés privées, l'expiration du certificat TLS et le comportement d'échec fermé.
- [ ] Vérifier que les journaux d'audit ne contiennent pas de secrets, et que les événements critiques sont bien enregistrés.
- [ ] Faire relire les rôles SQL ajoutés par Ghali : les `GRANT` ont été utilisés localement pour démontrer les interfaces, mais leur intégration générale doit être approuvée.
- [ ] Préparer la démonstration (10 minutes + 5 minutes Q/R), les preuves et la vidéo, sans exposer de mots de passe.

## Requête MySQL de contrôle (lecture seule)

Dans MySQL connecté à `datasec_ecommerce` :

```sql
SELECT sku, product_name, unit_price, stock_quantity, is_active
FROM products
ORDER BY product_id;
```

Les valeurs peuvent varier, car le client a passé une commande fictive et le gestionnaire a changé le catalogue.
