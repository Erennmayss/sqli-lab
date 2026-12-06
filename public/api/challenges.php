<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\ChallengeManager;
use App\Http;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    Http::json([
        'ok' => true,
        'summary' => ChallengeManager::summary(),
        'challenges' => ChallengeManager::listWithProgress(),
    ]);
}

if ($method === 'POST') {
    $body = Http::requirePostWithCsrf();
    $challengeId = is_string($body['challenge_id'] ?? null) ? trim($body['challenge_id']) : '';
    if ($challengeId === '') {
        Http::json(['ok' => false, 'error' => 'Identifiant de défi manquant.'], 400);
    }
    $result = ChallengeManager::evaluate($challengeId, $body);
    Http::json($result, !empty($result['ok']) ? 200 : (int) ($result['http_status'] ?? 400));
}

Http::json(['ok' => false, 'error' => 'Méthode non autorisée.'], 405);
