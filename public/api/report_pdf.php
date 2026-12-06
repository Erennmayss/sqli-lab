<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\AuditLogger;
use App\Database;
use App\PdfReportGenerator;
use App\TestRunner;

$health = Database::healthCheck();
$stats = AuditLogger::stats();
$latestRegression = TestRunner::latestRun();
$recentLogs = AuditLogger::recent(20);

$pdfBytes = PdfReportGenerator::generate($health, $stats, $latestRegression, $recentLogs);
$filename = 'sqli-lab-audit-' . gmdate('Ymd-His') . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdfBytes));
header('Cache-Control: no-store, no-cache, must-revalidate');
echo $pdfBytes;
exit;
