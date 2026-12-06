<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Http;
use App\ScenarioRunner;

$body = Http::requirePostWithCsrf();

$scenario = is_string($body['scenario'] ?? null) ? trim($body['scenario']) : '';
$mode = is_string($body['mode'] ?? null) ? trim($body['mode']) : 'vulnerable';
$input = is_array($body['input'] ?? null) ? $body['input'] : [];

if ($scenario === '') {
    Http::json(['ok' => false, 'error' => 'Paramètre scenario manquant.'], 400);
}

$result = ScenarioRunner::execute($scenario, $mode, $input, true);

if (empty($result['ok'])) {
    Http::json($result, (int) ($result['http_status'] ?? 400));
}

// Pour le mode simple, on retourne HTTP 200 côté enveloppe JSON API tout en conservant le code HTTP métier dans result.http_status
Http::json($result, 200);
