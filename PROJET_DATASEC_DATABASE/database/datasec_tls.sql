-- PROJET DATASEC - Phase 6 : chiffrement des donnees EN TRANSIT entre PHP et MySQL.
-- A lancer en DBA (root) APRES :
--   1. php scripts/datasec_tls_setup.php   (cree la CA du projet + le certificat serveur)
--   2. la copie (administrateur) de ca.pem, server-cert.pem, server-key.pem dans le datadir.
-- Si les nouveaux fichiers sont invalides, RELOAD TLS echoue et MySQL garde les anciens :
-- aucune coupure de service.

-- Versions de TLS autorisees : jamais SSLv3, TLS 1.0 ou 1.1 (obsoletes).
SET PERSIST tls_version = 'TLSv1.2,TLSv1.3';

-- Charge les certificats du projet sans redemarrer MySQL.
ALTER INSTANCE RELOAD TLS;

-- Toute connexion TCP doit etre chiffree (les sockets locaux restent autorises pour l'administration).
SET PERSIST require_secure_transport = ON;

-- Le compte de l'application est refuse s'il se connecte sans TLS, meme avec le bon mot de passe.
ALTER USER 'ds_app'@'localhost' REQUIRE SSL;

-- Preuves pour le rapport.
SHOW GLOBAL VARIABLES WHERE Variable_name IN ('tls_version', 'require_secure_transport', 'ssl_ca', 'ssl_cert', 'ssl_key');
SHOW GLOBAL STATUS WHERE Variable_name IN ('Ssl_server_not_before', 'Ssl_server_not_after');
SELECT user, host, ssl_type FROM mysql.user WHERE user = 'ds_app';

-- RETOUR ARRIERE (si besoin, ne pas executer en temps normal) :
-- ALTER USER 'ds_app'@'localhost' REQUIRE NONE;
-- SET PERSIST require_secure_transport = OFF;
-- Puis remettre les fichiers .pem d'origine dans le datadir et : ALTER INSTANCE RELOAD TLS;
