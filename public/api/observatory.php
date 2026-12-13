<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Http;
use App\ScenarioRunner;

$body = Http::requirePostWithCsrf();
$action = is_string($body['action'] ?? null) ? $body['action'] : '';

if ($action === 'blind_probe') {
    $mode = is_string($body['mode'] ?? null) ? trim($body['mode']) : 'vulnerable';
    if ($mode !== 'vulnerable' && $mode !== 'secure') {
        Http::json(['ok' => false, 'error' => 'Mode invalide (vulnerable ou secure attendu).'], 400);
    }

    $query = is_string($body['query'] ?? null) ? $body['query'] : '';
    if ($query === '' || mb_strlen($query) > 300) {
        Http::json(['ok' => false, 'error' => 'Payload de sonde invalide.'], 400);
    }

    // Exécution réelle contre le moteur blind_boolean sans polluer audit_logs à chaque itération brute-force
    $res = ScenarioRunner::execute('blind_boolean', $mode, ['query' => $query], false);

    Http::json([
        'ok' => true,
        'mode' => $mode,
        'query' => $query,
        'found' => (bool) ($res['boolean_result'] ?? false),
        'exploited' => (bool) ($res['exploited'] ?? false),
        'message' => (string) ($res['message'] ?? ''),
        'duration_ms' => (float) ($res['duration_ms'] ?? 0.0),
    ]);
}

Http::json(['ok' => false, 'error' => 'Action observatoire inconnue.'], 400);
