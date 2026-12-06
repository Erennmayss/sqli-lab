<?php

declare(strict_types=1);

namespace App;

use Throwable;

/**
 * Primitives de sécurité : sessions durcies, protection CSRF, échappement HTML et journalisation serveur.
 */
final class Security
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (PHP_SAPI === 'cli') {
            return;
        }

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::startSession();
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($expected) || $expected === '' || $token === null || $token === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function logTechnicalError(string $context, Throwable $e): void
    {
        $logFile = Config::logPath('sql-errors.log');
        $dir = dirname($logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $line = sprintf(
            "[%s] [%s] (%s) %s\n",
            gmdate('Y-m-d H:i:s'),
            $context,
            $e::class,
            str_replace(["\r", "\n"], ' ', $e->getMessage())
        );

        @error_log($line, 3, $logFile);
    }

    /**
     * Nettoie un message SQLSTATE pour l'affichage pédagogique dans le scénario 4
     * sans jamais exposer de chemin système ni d'identifiant de connexion.
     */
    public static function sanitizeSqlDiagnostic(string $rawMessage): string
    {
        $clean = preg_replace('#(/[a-zA-Z0-9._-]+)+#', '[path]', $rawMessage) ?? $rawMessage;
        $clean = preg_replace('#[A-Za-z]:\\\\[^\s]+#', '[path]', $clean) ?? $clean;
        return mb_substr($clean, 0, 320);
    }
}
