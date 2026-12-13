<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Http;
use App\TestRunner;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $runGroup = isset($_GET['run_group']) && is_string($_GET['run_group']) ? trim($_GET['run_group']) : '';
    if ($runGroup !== '') {
        $run = TestRunner::getRun($runGroup);
        if ($run === null) {
            Http::json(['ok' => false, 'error' => 'Campagne de tests introuvable.'], 404);
        }
        Http::json([
            'ok' => true,
            'run' => $run,
        ]);
    }

    $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;
    $latest = TestRunner::latestRun();
    $history = TestRunner::history($limit);
    Http::json([
        'ok' => true,
        'latest' => $latest,
        'history' => $history,
    ]);
}

if ($method === 'POST') {
    Http::requirePostWithCsrf();
    $result = TestRunner::runAll(true);
    $result['history'] = TestRunner::history(20);
    Http::json($result);
}

Http::json(['ok' => false, 'error' => 'Méthode non autorisée.'], 405);
