<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Http;
use App\TestRunner;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $latest = TestRunner::latestRun();
    Http::json([
        'ok' => true,
        'latest' => $latest,
    ]);
}

if ($method === 'POST') {
    Http::requirePostWithCsrf();
    $result = TestRunner::runAll(true);
    Http::json($result);
}

Http::json(['ok' => false, 'error' => 'Méthode non autorisée.'], 405);
