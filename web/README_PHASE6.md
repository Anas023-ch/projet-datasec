# Phase 6 - Protection des donnees sensibles (Nada)

Trois volets demandes par l'enonce : **donnees au repos**, **donnees en transit**, **gestion des cles**, avec la **justification** de chaque donnee protegee.

| Volet | Etat | Qui |
| --- | --- | --- |
| Hachage des mots de passe (Argon2id) | Fait | Ghali (setup) + Nada (verification a la connexion) |
| Chiffrement au repos (AES-256-GCM) | Fait | Ghali |
| Chiffrement en transit PHP <-> MySQL (TLS verifie) | Fait | Nada |
| Gestion des cles (separation, permissions, CA, expiration) | Fait | Ghali (cle de donnees) + Nada (CA et certificats) |
| Rotation de la cle de donnees v1 -> v2 | A faire (procedure decrite plus bas) | - |

## 1. Quelles donnees, et pourquoi

| Donnee | Colonne | Classification | Pourquoi la proteger | Protection au repos |
| --- | --- | --- | --- | --- |
| Mot de passe | `users.password_hash` | Tres sensible | Une fuite permet de prendre le compte, et souvent d'autres comptes (reutilisation des mots de passe) | Hachage Argon2id sale, irreversible |
| Donnees de carte | (aucune) | Tres sensible (PCI DSS) | Fraude financiere directe | **Jamais stockees** : seulement une reference, un montant et `card_simulated` |
| Telephone | `users.phone_ciphertext` | Confidentiel - donnee personnelle (loi 09-08, CNDP) | Identifie une personne ; sert au harcelement et a l'hameconnage | AES-256-GCM ; `ds_app` n'a meme pas le droit de lire la colonne |
| Adresse du client | `customer_addresses.address_ciphertext` | Confidentiel - donnee personnelle | Localise le domicile | AES-256-GCM |
| Adresse de livraison | `orders.shipping_address_ciphertext` | Confidentiel - donnee personnelle | Domicile + habitudes d'achat | AES-256-GCM |
| E-mail | `users.email` | Interne | Identifiant de connexion | En clair (necessaire pour retrouver le compte a la connexion) ; lecture limitee par colonnes |
| Journaux de securite | `audit_logs`, `login_attempts` | Interne, integrite critique | Preuves en cas d'incident | L'application peut seulement ajouter (INSERT), jamais modifier ni supprimer |
| Cle de chiffrement | fichier `encryption_key_v1.json` | Secret | Sans elle, toutes les donnees chiffrees sont lisibles | Hors de la base, hors du code, hors du site web, permissions 0600, jamais sur GitHub |

Limite assumee : l'e-mail et le nom restent en clair. Les chiffrer empecherait de retrouver un compte a la connexion (il faudrait un index aveugle, hors du perimetre du projet).

## 2. Donnees au repos (deja en place)

- **Mots de passe** : `password_hash()` Argon2id (memoire 64 Mo, 3 passes), sel aleatoire par utilisateur. Deux mots de passe identiques donnent deux hachages differents.
- **Champs personnels** : AES-256-GCM, IV aleatoire de 96 bits a chaque chiffrement, tag d'authentification de 128 bits.
- **Donnees associees (AAD)** : chaque chiffre est lie a sa ligne (ex. `addresses:5:v1`). Copier l'adresse chiffree d'un client sur la ligne d'un autre la rend indechiffrable.
- **Integrite** : si un octet du chiffre ou du tag est modifie, le dechiffrement echoue (teste par le setup : *altered authentication tag rejected*).

## 3. Donnees en transit (nouveau)

**Avant** : PHP parlait a MySQL en clair. Avec Wireshark sur le port 3306, on lit les requetes SQL, les e-mails et les hachages de mots de passe.

**Apres** :

| Mesure | Effet |
| --- | --- |
| CA du projet + certificat serveur pour `127.0.0.1` / `localhost` (`datasec_tls_setup.php`) | PHP peut verifier qu'il parle au vrai serveur MySQL |
| `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT = true` (`web/app/db.php`) | Un faux serveur (attaque de l'homme du milieu) est refuse |
| Verification de `Ssl_cipher` apres connexion | Si la session n'est pas chiffree, l'application s'arrete (echec ferme) |
| `ALTER USER ds_app REQUIRE SSL` | MySQL refuse `ds_app` sans TLS, meme avec le bon mot de passe |
| `require_secure_transport = ON` | Toute connexion reseau a MySQL doit etre chiffree, root compris |
| `tls_version = TLSv1.2,TLSv1.3` | Les versions obsoletes (SSLv3, TLS 1.0/1.1) sont interdites |

Preuve automatique : `php scripts/datasec_tls_check.php` affiche `RESULT: TLS_CHECK_PASS` avec trois tests (connexion TLS verifiee, connexion en clair refusee, fausse CA refusee).

## 4. Gestion des cles : les principes appliques

1. **Separation** : la cle n'est jamais dans la base. Un vol de la base ou d'une sauvegarde SQL ne donne que des chiffres.
2. **Hors du code et du web** : la cle et le mot de passe de `ds_app` sont dans `datasec_private/`, en dehors du depot Git et du dossier `web/public`.
3. **Moindre privilege** : fichiers en 0600, dossier en 0700 ; `ds_app` ne lit pas les colonnes chiffrees.
4. **Sauvegarde separee** : la cle se sauvegarde a part des dumps SQL. Perdre la cle = perdre les donnees ; la stocker avec le dump = annuler le chiffrement.
5. **Versionnement** : colonne `encryption_key_version` et suffixe `v1` dans l'AAD, pour pouvoir changer de cle.
6. **Cle de la CA** : `ca-key.pem` ne quitte jamais `datasec_private/tls/`. Seuls le certificat de la CA et le certificat + la cle du serveur vont dans le datadir de MySQL.
7. **Expiration** : certificat serveur valable 1 mois (duree courte : une cle volee ne sert pas longtemps), CA 2 ans ; renouvellement avec `datasec_tls_setup.php --renew`, puis nouvelle copie des 2 fichiers serveur et `ALTER INSTANCE RELOAD TLS`.

**Rotation de la cle de donnees (procedure, a scripter)** : creer `encryption_key_v2.json` ; pour chaque ligne, dechiffrer avec v1 puis rechiffrer avec v2 (AAD `...:v2`) dans une transaction ; mettre `encryption_key_version = 2` ; verifier que tout se dechiffre avec v2 ; archiver puis detruire v1. A faire si la cle fuit, si une personne qui la connaissait quitte le projet, ou periodiquement.

## 5. Installation (Windows, apres la Phase 3)

Voir les etapes detaillees donnees au groupe. Ordre : capture Wireshark **avant**, `datasec_tls_setup.php`, copie des 3 fichiers dans le datadir (administrateur), `datasec_tls.sql`, `datasec_tls_check.php`, capture Wireshark **apres**.

## 6. Captures a faire pour le rapport

1. Wireshark **avant** : *Follow TCP Stream* montrant la requete `SELECT ... WHERE u.email = ...` et l'e-mail en clair.
2. Sortie de `datasec_tls_setup.php` (CA + certificat 127.0.0.1).
3. Sortie de `datasec_tls.sql` (`require_secure_transport ON`, `ssl_type ANY` pour `ds_app`, date d'expiration du certificat).
4. Sortie de `datasec_tls_check.php` (`TLS_CHECK_PASS`).
5. Wireshark **apres** : uniquement `TLSv1.3 Application Data`, plus rien de lisible.
6. Connexion au site qui fonctionne toujours apres l'activation du TLS.
