<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\AuditLogger;
use App\Database;
use App\LabResetter;
use App\PdfReportGenerator;
use App\TestRunner;

echo "=== SQLi-LAB : Suite de tests fonctionnels et de sécurité ===\n";

$health = Database::healthCheck();
echo "Statut DB : {$health['status']} | Isolation moindre privilège : "
    . ($health['privilege_isolated'] ? 'OK' : 'ECHEC') . "\n";

if ($health['status'] !== 'healthy' || !$health['privilege_isolated']) {
    fwrite(STDERR, "ERREUR : La base de données ou l'isolation des privilèges n'est pas prête.\n");
    exit(1);
}

$reset = LabResetter::reset(false);
echo "Reset initial : OK (students={$reset['counts']['students']}, products={$reset['counts']['products']})\n\n";

$suite = TestRunner::runAll(true);
foreach ($suite['results'] as $item) {
    $badge = $item['passed'] ? '[PASS]' : '[FAIL]';
    echo sprintf("%s %-72s (%6.1f ms) -> %s\n", $badge, $item['test_name'], $item['duration_ms'], $item['details']);
}

$pdf = PdfReportGenerator::generate($health, AuditLogger::stats(), $suite, AuditLogger::recent(10));
$pdfValid = str_starts_with($pdf, '%PDF-1.4') && str_contains($pdf, '%%EOF');
echo sprintf("\nGénération PDF native : %s (%d octets)\n", $pdfValid ? 'OK' : 'ECHEC', strlen($pdf));

echo sprintf(
    "\nBilan : %d/%d tests réussis (%.1f%%) en %.2f ms\n",
    $suite['passed'],
    $suite['total'],
    $suite['pass_rate'],
    $suite['total_duration_ms']
);

exit(($suite['failed'] === 0 && $pdfValid) ? 0 : 1);
