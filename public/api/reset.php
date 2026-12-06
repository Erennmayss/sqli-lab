<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Http;
use App\LabResetter;

$body = Http::requirePostWithCsrf();
$clearHistory = !empty($body['clear_history']);

try {
    $res = LabResetter::reset($clearHistory);
    Http::json($res);
} catch (Throwable) {
    Http::json(['ok' => false, 'error' => 'Impossible de réinitialiser le laboratoire. Consultez les journaux serveur.'], 500);
}
