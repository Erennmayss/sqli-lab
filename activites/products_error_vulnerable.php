
<?php
require_once __DIR__ . '/db.php';

$name = $_GET['name'] ?? '';

try {
    $sql = "SELECT * FROM products WHERE name = '$name'";

    $result = $pdoVuln->query($sql);
    $products = $result->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $product) {
        echo htmlspecialchars($product['name']) . '<br>';
    }


} catch (PDOException $e) {

    // Enregistrer les détails techniques côté serveur
    error_log(
        date('Y-m-d H:i:s') . ' - ' . $e->getMessage() . PHP_EOL,
        3,
        (getenv('APP_LOG_DIR') ?: dirname(__DIR__) . '/logs') . '/sql-errors.log'
    );

    // Afficher un message générique côté client
    http_response_code(500);
    echo "Une erreur est survenue. Veuillez réessayer plus tard.";
}

