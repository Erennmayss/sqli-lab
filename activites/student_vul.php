<?php
require_once __DIR__ . '/db.php';

$id = $_GET['id'] ?? '' ;
$sql= "SELECT * FROM students WHERE id= $id";
$result=$pdoVuln->query($sql);
$students=$result->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Recherche étudiant</title>
</head>
<body>

<h1>Recherche d'un étudiant</h1>
<?php foreach ($students as $student): ?>

    <p>ID : <?= htmlspecialchars($student['id']) ?></p>
    <p>Nom : <?= htmlspecialchars($student['name']) ?></p>
    <p>Email : <?= htmlspecialchars($student['email']) ?></p>
    <p>Département : <?= htmlspecialchars($student['department']) ?></p>

<?php endforeach; ?>

</body>
</html>