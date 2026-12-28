<?php
declare(strict_types=1);
/**
 * Phases 4-5 : vraie fonctionnalite E-Commerce (recherche catalogue securisee).
 * Accessible uniquement avec une session valide, selon la Phase 3 existante.
 * Aucune requete vulnerable n'est accessible depuis le navigateur.
 */
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/product_search.php';

$user = require_login();
$rawSku = $_GET['sku'] ?? null;
$sku = is_string($rawSku) ? $rawSku : '';
$searched = array_key_exists('sku', $_GET);
$error = null;
$products = [];
if ($searched) {
    if (!is_string($rawSku) || !is_valid_sku($sku)) {
        $error = 'SKU invalide : 1 a 50 caracteres (lettres, chiffres, - et _).';
    } else {
        try {
            $products = find_products_by_sku($sku);
        } catch (Throwable $e) {
            error_log('DATASEC product lookup error: ' . get_class($e));
            $error = 'Recherche momentanement indisponible.';
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Recherche securisee - DataSec Shop</title>
  <style>
    body{font:16px system-ui,sans-serif;background:#f4f5f7;color:#1d2937;margin:0}
    header{background:#1f4e79;color:white;padding:15px 22px}
    header a{color:white;margin-right:14px}
    main{max-width:750px;margin:30px auto;background:white;padding:26px;border-radius:10px}
    label{display:block;margin-bottom:7px}
    input{padding:10px;border:1px solid #aab5c2;border-radius:5px;width:min(95%,350px)}
    button{background:#1f4e79;color:white;border:0;padding:10px 18px;border-radius:5px;cursor:pointer}
    table{width:100%;border-collapse:collapse;margin-top:20px}
    th,td{text-align:left;border-bottom:1px solid #ddd;padding:10px}
    .error{color:#942020}.hint{color:#586779;font-size:14px}
  </style>
</head>
<body>
<header>
  <a href="dashboard.php">Tableau de bord</a> DataSec Shop — Recherche catalogue
</header>
<main>
  <h1>Recherche de produit par SKU</h1>
  <p class="hint">Utilisateur connecte : <?= h((string)$user['full_name']) ?>. Recherche protegee par une requete parametree PDO.</p>
  <form action="products.php" method="get">
    <label for="sku">Reference (SKU)</label>
    <input id="sku" name="sku" maxlength="50" value="<?= h($sku) ?>" placeholder="Ex. DS-PC-001" required>
    <button type="submit">Rechercher</button>
  </form>
  <?php if ($error !== null): ?>
    <p class="error" role="alert"><?= h($error) ?></p>
  <?php elseif ($searched): ?>
    <p><?= count($products) ?> resultat(s).</p>
    <?php if ($products !== []): ?>
      <table><thead><tr><th>SKU</th><th>Produit</th><th>Prix (MAD)</th><th>Stock</th></tr></thead><tbody>
      <?php foreach ($products as $p): ?>
        <tr>
          <td><?= h((string)$p['sku']) ?></td>
          <td><?= h((string)$p['product_name']) ?></td>
          <td><?= h(number_format((float)$p['unit_price'],2,',',' ')) ?></td>
          <td><?= (int)$p['stock_quantity'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php endif; ?>
  <?php endif; ?>
</main>
</body>
</html>
