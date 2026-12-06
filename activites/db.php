<?php

declare(strict_types=1);

// Exercices locaux des Activités I/II : aucun compte administrateur n'est utilisé.
$host = getenv('ACTIVITY_DB_HOST') ?: (getenv('DB_HOST') ?: '127.0.0.1');
$port = getenv('ACTIVITY_DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'sqli_lab';
$vulnUser = getenv('DB_VULN_USER') ?: 'sqli_vuln';
$secureUser = getenv('DB_SECURE_USER') ?: 'sqli_secure';
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];

try {
    $pdoVuln = new PDO($dsn, $vulnUser, getenv('DB_VULN_PASS') ?: '', $options);
    $pdoSecure = new PDO($dsn, $secureUser, getenv('DB_SECURE_PASS') ?: '', $options);
} catch (PDOException $e) {
    error_log('[activites-db] ' . $e->getMessage());
    http_response_code(503);
    exit('Base pédagogique indisponible. Vérifiez la configuration locale.');
}
