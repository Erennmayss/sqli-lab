<?php
require_once __DIR__ . '/db.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    $sql = "SELECT id, username, password_hash FROM users_secure WHERE username = :username";

    $stmt = $pdoSecure->prepare($sql);
    $stmt->execute([
        'username' => $username
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password_hash'])) {
        $message = "Bienvenue " . htmlspecialchars($user['username']);
    } else {
        $message = "Identifiants incorrects";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion sécurisée</title>
</head>
<body>
<h1>Formulaire de connexion</h1>
<form action="login_secure.php" method="post">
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
