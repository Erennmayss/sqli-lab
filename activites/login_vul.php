<?php
require_once __DIR__ . '/db.php';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    // Requête SQL vulnérable
    $sql = "SELECT * FROM users_vuln WHERE username='$username' AND password='$password'";
    $result = $pdoVuln->query($sql);
    $user = $result->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $message = "Connexion réussie !";
    } else {
        $message = "Identifiants incorrects.";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion vulnérable</title>
</head>
<body>
<h1>Formulaire de connexion</h1>
<form action="login_vul.php" method="post">
    <label for="username">Nom d'utilisateur :</label>
    <input type="text" name="username" required>
    <br><br>
    <label for="password">Mot de passe :</label>
    <input type="password" name="password" required>
    <br><br>
    <input type="submit" value="Se connecter">
</form>
 <p><?= $message ?></p>

</body>
</html>