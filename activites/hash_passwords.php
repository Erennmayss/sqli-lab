
<?php
require_once __DIR__ . '/db.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$users = [
    'admin' => 'AdminLab2026!',
    'sara' => 'SaraLab2026!'
];

$stmt = $pdoSecure->prepare(
    'UPDATE users_secure SET password_hash = :password WHERE username = :username'
);

foreach ($users as $username => $password) {
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt->execute([
        'password' => $hash,
        'username' => $username
    ]);
}

echo "Mots de passe hachés avec succès !";
