<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\AuditLogger;
use App\ChallengeManager;
use App\Database;
use App\Http;
use App\Security;

Security::startSession();

$health = Database::healthCheck();
$stats = AuditLogger::stats();
$challenges = ChallengeManager::summary();

Http::json([
    'ok' => $health['status'] === 'healthy',
    'health' => $health,
    'stats' => $stats,
    'challenges' => $challenges,
    'csrf_token' => Security::csrfToken(),
]);
