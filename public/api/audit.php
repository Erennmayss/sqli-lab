<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\AuditLogger;
use App\Http;

$scenario = isset($_GET['scenario']) && is_string($_GET['scenario']) ? trim($_GET['scenario']) : null;
$mode = isset($_GET['mode']) && is_string($_GET['mode']) ? trim($_GET['mode']) : null;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;

Http::json([
    'ok' => true,
    'stats' => AuditLogger::stats(),
    'logs' => AuditLogger::recent($limit, $scenario, $mode),
]);
