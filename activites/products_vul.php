
<?php
require_once __DIR__ . '/db.php';

$categoryId = $_GET['category_id'] ?? '';

$sql = "SELECT id, name, price
        FROM products
        WHERE category_id = $categoryId";

$result = $pdoVuln->query($sql);
$products = $result->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Recherche de produits</title>
</head>
<body>

    <h1>Liste des produits</h1>

    <?php foreach ($products as $product): ?>
        <p>ID : <?= htmlspecialchars($product['id']) ?></p>
        <p>Nom : <?= htmlspecialchars($product['name']) ?></p>
        <p>Prix : <?= htmlspecialchars($product['price']) ?> DA</p>
        <hr>
    <?php endforeach; ?>

</body>
</html>
