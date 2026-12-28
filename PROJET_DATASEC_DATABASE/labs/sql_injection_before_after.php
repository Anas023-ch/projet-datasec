<?php
declare(strict_types=1);
/**
 * Phases 4-5 : TEST VULNERABLE CONTROLE, SEULEMENT EN LIGNE DE COMMANDE.
 * A utiliser UNIQUEMENT sur la VM de laboratoire autorisee, contre la base
 * fictive du groupe. Ce fichier est HORS de web/public, donc non servi en HTTP.
 * Aucune ecriture SQL, aucun secret ni donnees personnelles consultes.
 *
 * Exemple sur la VM :
 *   export DATASEC_AUTHORIZED_LAB=1
 *   php PROJET_DATASEC_DATABASE/labs/sql_injection_before_after.php --authorized-lab
 */
if (PHP_SAPI !== 'cli' || !in_array('--authorized-lab', $argv ?? [], true)
    || getenv('DATASEC_AUTHORIZED_LAB') !== '1') {
    fwrite(STDERR, "TEST BLOQUE : executable uniquement sur la VM autorisee en mode CLI.\n".
        "Definir DATASEC_AUTHORIZED_LAB=1 et passer --authorized-lab.\n");
    exit(2);
}

require_once __DIR__ . '/../../web/app/product_search.php';

function unsafe_product_search_FOR_LAB_ONLY(PDO $pdo, string $sku): array
{
    // VULNERABLE : la chaine utilisateur est concatenee au langage SQL.
    // NE JAMAIS reutiliser cette fonction dans le site web ou la production.
    $sql = "SELECT sku FROM products WHERE sku = '$sku' AND is_active = 1 ORDER BY sku LIMIT 20";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function safe_product_search_FOR_LAB(PDO $pdo, string $sku): array
{
    // CORRIGE : valeur transmise separement, requete preparee native PDO.
    $stmt = $pdo->prepare('SELECT sku FROM products WHERE sku = ? AND is_active = 1 ORDER BY sku LIMIT 20');
    $stmt->execute([$sku]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

try {
    $pdo = db(); // compte ds_app, privilegies restreints et TLS si configure
    $account = (string)$pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    if (!str_starts_with($account, 'ds_app@')) {
        throw new RuntimeException('Le test doit utiliser le compte applicatif ds_app, pas root.');
    }
    $count = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
    if ($count < 2) {
        throw new RuntimeException('Charger au moins deux produits fictifs actifs (datasec_initial_data.sql).');
    }

    $knownSku = (string)$pdo->query("SELECT sku FROM products WHERE is_active = 1 ORDER BY sku LIMIT 1")->fetchColumn();
    $cases = [
        ['Cas 1 : SKU normal', $knownSku],
        ['Cas 2 : entree SQL injectee', "' OR '1'='1"],
        ['Cas 3 : SKU inexistant', 'DS-INEXISTANT-999'],
    ];
    echo "PHASES 4-5 : SQL INJECTION AVANT / APRES\n";
    echo "Compte SQL : $account | Produits actifs : $count\n";
    echo "Mode : CLI / laboratoire autorise / lecture seule\n\n";
    foreach ($cases as [$label, $input]) {
        $unsafe = unsafe_product_search_FOR_LAB_ONLY($pdo, $input);
        $safe = safe_product_search_FOR_LAB($pdo, $input);
        echo "$label\n";
        echo "  Entree       : $input\n";
        echo '  AVANT        : '.count($unsafe)." resultat(s)\n";
        echo '  APRES        : '.count($safe)." resultat(s)\n";
        if ($label === 'Cas 2 : entree SQL injectee') {
            if (count($unsafe) < 2 || count($safe) !== 0) {
                throw new RuntimeException('La comparaison avant/apres n est pas conforme.');
            }
            echo "  Analyse      : injection reussie avant, neutralisee par parametre apres\n";
        }
        if ($label === 'Cas 1 : SKU normal' && (count($unsafe) !== 1 || count($safe) !== 1)) {
            throw new RuntimeException('La recherche normale ne fonctionne pas.');
        }
        if ($label === 'Cas 3 : SKU inexistant' && (count($unsafe) !== 0 || count($safe) !== 0)) {
            throw new RuntimeException('Le cas inexistant n est pas conforme.');
        }
        echo "\n";
    }
    echo "RESULT: SQL_INJECTION_DEMO_PASS\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'RESULT: SQL_INJECTION_DEMO_FAIL ('.get_class($e).'): '.$e->getMessage()."\n");
    exit(1);
}
