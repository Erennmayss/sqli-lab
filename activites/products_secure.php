
<?php
require_once __DIR__ . '/db.php';

$categoryId = filter_input(
    INPUT_GET,
    'category_id',
    FILTER_VALIDATE_INT
);

if ($categoryId === false || $categoryId === null || $categoryId < 1) {
    http_response_code(400);
    exit('Identifiant de catégorie invalide');
}

$sql = "SELECT id, name, price
        FROM products
        WHERE category_id = :category_id";

$stmt = $pdoSecure->prepare($sql);

$stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);

$stmt->execute();

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Produits sécurisés</title>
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
