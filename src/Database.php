<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

/**
 * Fabrique PDO centralisée avec isolation stricte entre les profils vulnérable et sécurisé.
 */
final class Database
{
    private static ?PDO $vulnPdo = null;
    private static ?PDO $securePdo = null;

    public static function vulnerable(): PDO
    {
        if (self::$vulnPdo === null) {
            self::$vulnPdo = self::connect(
                Config::get('DB_VULN_USER', 'sqli_vuln'),
                Config::get('DB_VULN_PASS', '')
            );
        }
        return self::$vulnPdo;
    }

    public static function secure(): PDO
    {
        if (self::$securePdo === null) {
            self::$securePdo = self::connect(
                Config::get('DB_SECURE_USER', 'sqli_secure'),
                Config::get('DB_SECURE_PASS', '')
            );
        }
        return self::$securePdo;
    }

    /**
     * Vérifie l'état réel de la base, des deux profils MySQL et des tables fictives.
     *
     * @return array<string, mixed>
     */
    public static function healthCheck(): array
    {
        $profiles = [];
        foreach (['vulnerable', 'secure'] as $profile) {
            try {
                $pdo = match ($profile) {
                    'vulnerable' => self::vulnerable(),
                    'secure' => self::secure(),
                };
                $user = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
                $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
                $profiles[$profile] = [
                    'connected' => true,
                    'mysql_user' => explode('@', $user)[0],
                    'mysql_version' => $version,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('health_' . $profile, $e);
                $profiles[$profile] = [
                    'connected' => false,
                    'mysql_user' => null,
                    'mysql_version' => null,
                ];
            }
        }

        $counts = [];
        if ($profiles['secure']['connected']) {
            try {
                $sec = self::secure();
                foreach (['students', 'products', 'categories', 'users_secure', 'audit_logs', 'test_runs'] as $table) {
                    $counts[$table] = (int) $sec->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                }
            } catch (PDOException $e) {
                Security::logTechnicalError('health_counts', $e);
            }
        }

        // Vérifier que sqli_vuln n'a pas accès à users_secure (isolation des privilèges)
        $privilegeIsolated = false;
        if ($profiles['vulnerable']['connected']) {
            try {
                self::vulnerable()->query('SELECT COUNT(*) FROM users_secure');
                $privilegeIsolated = false;
            } catch (PDOException) {
                $privilegeIsolated = true;
            }
        }

        return [
            'status' => ($profiles['vulnerable']['connected'] && $profiles['secure']['connected']) ? 'healthy' : 'degraded',
            'host' => Config::get('DB_HOST', 'db'),
            'database' => Config::get('DB_NAME', 'sqli_lab'),
            'php_version' => PHP_VERSION,
            'profiles' => $profiles,
            'privilege_isolated' => $privilegeIsolated,
            'table_counts' => $counts,
            'checked_at' => gmdate('c'),
        ];
    }

    private static function connect(string $user, string $password): PDO
    {
        $host = Config::get('DB_HOST', 'db');
        $port = Config::get('DB_PORT', '3306');
        $dbname = Config::get('DB_NAME', 'sqli_lab');

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
            $options[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
        }

        return new PDO($dsn, $user, $password, $options);
    }
}
