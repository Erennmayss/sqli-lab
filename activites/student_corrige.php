<?php 
require_once __DIR__ . '/db.php';
$id = filter_input(INPUT_GET, 'id' , FILTER_VALIDATE_INT);
if ($id == false || $id == null || $id < 1){
    http_response_code(400);
    exit('Identifiant invalide ');
}
$stmt=$pdoSecure->prepare('SELECT * FROM students WHERE id= :id');
$stmt->bindValue(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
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