<?php

declare(strict_types=1);

namespace App;

/**
 * Configuration centralisée à partir des variables d'environnement ou du fichier .env local.
 */
final class Config
{
    private static bool $loaded = false;

    /** @var array<string, string> */
    private static array $cache = [];

    public static function get(string $key, string $default = ''): string
    {
        self::loadEnvFileIfNeeded();

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $envVal = getenv($key);
        if ($envVal !== false && $envVal !== '') {
            self::$cache[$key] = (string) $envVal;
            return self::$cache[$key];
        }

        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            self::$cache[$key] = (string) $_ENV[$key];
            return self::$cache[$key];
        }

        return $default;
    }

    public static function rootPath(): string
    {
        return dirname(__DIR__);
    }

    public static function logPath(string $filename = 'sql-errors.log'): string
    {
        return self::rootPath() . '/logs/' . basename($filename);
    }

    private static function loadEnvFileIfNeeded(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        $envFile = self::rootPath() . '/.env';
        if (!is_file($envFile) || !is_readable($envFile)) {
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $trimmed, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");
            if ($k !== '' && getenv($k) === false) {
                self::$cache[$k] = $v;
            }
        }
    }
}
