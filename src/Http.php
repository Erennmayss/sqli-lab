<?php

declare(strict_types=1);

namespace App;

/**
 * Utilitaires HTTP/JSON pour les endpoints API.
 */
final class Http
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * @return array<string, mixed>
     */
    public static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::json(['ok' => false, 'error' => 'Corps JSON invalide.'], 400);
        }
        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    public static function requirePostWithCsrf(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::json(['ok' => false, 'error' => 'Méthode HTTP non autorisée. Utilisez POST.'], 405);
        }

        $body = self::readJsonBody();
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $bodyToken = isset($body['csrf_token']) && is_string($body['csrf_token']) ? $body['csrf_token'] : null;
        $token = is_string($headerToken) ? $headerToken : $bodyToken;

        if (!Security::verifyCsrf($token)) {
            self::json(['ok' => false, 'error' => 'Jeton CSRF invalide ou expiré. Rechargez la page.'], 403);
        }

        return $body;
    }
}
