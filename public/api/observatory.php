<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Http;
use App\ScenarioRunner;

$body = Http::requirePostWithCsrf();
$action = is_string($body['action'] ?? null) ? $body['action'] : '';

if ($action === 'boolean_matrix') {
    $probes = [
        ['label' => 'Produit existant (Laptop Pro)', 'query' => 'Laptop Pro', 'expected' => 'Existant'],
        ['label' => 'Produit inexistant (Scanner)', 'query' => 'Scanner', 'expected' => 'Inexistant'],
        ['label' => 'Condition toujours VRAIE (OR 1=1)', 'query' => "' OR 1=1 -- ", 'expected' => 'Oracle VRAI en vulnérable'],
        ['label' => 'Condition toujours FAUSSE (OR 1=2)', 'query' => "' OR 1=2 -- ", 'expected' => 'Oracle FAUX'],
        ['label' => "Inférence DB 1er car. = 's'", 'query' => "' OR SUBSTRING(DATABASE(),1,1)='s' -- ", 'expected' => 'Oracle VRAI (sqli_lab)'],
        ['label' => "Inférence DB 1er car. = 'z'", 'query' => "' OR SUBSTRING(DATABASE(),1,1)='z' -- ", 'expected' => 'Oracle FAUX'],
    ];

    $matrix = [];
    foreach ($probes as $probe) {
        $v = ScenarioRunner::execute('blind_boolean', 'vulnerable', ['query' => $probe['query']], false);
        $s = ScenarioRunner::execute('blind_boolean', 'secure', ['query' => $probe['query']], false);

        $matrix[] = [
            'label' => $probe['label'],
            'query' => $probe['query'],
            'expected' => $probe['expected'],
            'vulnerable' => [
                'found' => (bool) $v['boolean_result'],
                'message' => $v['message'],
                'duration_ms' => $v['duration_ms'],
                'exploited' => (bool) $v['exploited'],
            ],
            'secure' => [
                'found' => (bool) $s['boolean_result'],
                'message' => $s['message'],
                'duration_ms' => $s['duration_ms'],
                'exploited' => (bool) $s['exploited'],
            ],
        ];
    }

    Http::json([
        'ok' => true,
        'action' => 'boolean_matrix',
        'measured_at' => gmdate('c'),
        'matrix' => $matrix,
    ]);
}

if ($action === 'time_benchmark') {
    $runs = (int) ($body['runs'] ?? 3);
    $runs = max(3, min(5, $runs));

    $seriesDefs = [
        ['id' => 'baseline', 'label' => 'Normal (Laptop Pro / vulnérable)', 'mode' => 'vulnerable', 'query' => 'Laptop Pro'],
        ['id' => 'sleep_true', 'label' => 'Condition VRAIE SLEEP(1) / vulnérable', 'mode' => 'vulnerable', 'query' => "' OR IF(1=1, SLEEP(1), 0) -- "],
        ['id' => 'sleep_false', 'label' => 'Condition FAUSSE SLEEP(1) / vulnérable', 'mode' => 'vulnerable', 'query' => "' OR IF(1=2, SLEEP(1), 0) -- "],
        ['id' => 'secure_pdo', 'label' => 'Payload SLEEP(1) / sécurisé PDO', 'mode' => 'secure', 'query' => "' OR IF(1=1, SLEEP(1), 0) -- "],
    ];

    $series = [];
    foreach ($seriesDefs as $def) {
        $durations = [];
        for ($i = 0; $i < $runs; $i++) {
            $res = ScenarioRunner::execute('blind_time', $def['mode'], ['query' => $def['query']], false);
            $durations[] = (float) ($res['sql_duration_ms'] ?? $res['duration_ms']);
        }
        $avg = round(array_sum($durations) / count($durations), 2);
        $series[] = [
            'id' => $def['id'],
            'label' => $def['label'],
            'mode' => $def['mode'],
            'query' => $def['query'],
            'runs_ms' => $durations,
            'min_ms' => round(min($durations), 2),
            'avg_ms' => $avg,
            'max_ms' => round(max($durations), 2),
        ];
    }

    Http::json([
        'ok' => true,
        'action' => 'time_benchmark',
        'runs_per_series' => $runs,
        'measured_at' => gmdate('c'),
        'note' => 'Mesures réelles exécutées séquentiellement sur le conteneur MySQL local (plafond SLEEP(1)).',
        'series' => $series,
    ]);
}

Http::json(['ok' => false, 'error' => 'Action observatoire inconnue.'], 400);
