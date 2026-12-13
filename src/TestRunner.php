<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

/**
 * Suite de tests fonctionnels et de sécurité reproductibles basée sur la matrice de validation du TP.
 */
final class TestRunner
{
    /**
     * @return array<string, mixed>
     */
    public static function runAll(bool $persist = true): array
    {
        $runGroup = 'run_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $cases = self::buildTestCases();
        $results = [];
        $passedCount = 0;
        $totalDuration = 0.0;

        foreach ($cases as $case) {
            $t0 = hrtime(true);
            $outcome = ($case['fn'])();
            $durationMs = round((hrtime(true) - $t0) / 1_000_000, 2);
            $totalDuration += $durationMs;

            $passed = (bool) $outcome['passed'];
            if ($passed) {
                $passedCount++;
            }

            $entry = [
                'test_name' => $case['name'],
                'scenario' => $case['scenario'],
                'mode' => $case['mode'],
                'passed' => $passed,
                'http_status' => (int) ($outcome['http_status'] ?? 200),
                'duration_ms' => $durationMs,
                'details' => (string) $outcome['details'],
            ];
            $results[] = $entry;

            if ($persist) {
                self::persistResult($runGroup, $entry);
            }
        }

        $total = count($results);
        return [
            'ok' => true,
            'run_group' => $runGroup,
            'created_at' => gmdate('c'),
            'total' => $total,
            'passed' => $passedCount,
            'failed' => $total - $passedCount,
            'pass_rate' => $total > 0 ? round(($passedCount / $total) * 100, 1) : 0.0,
            'total_duration_ms' => round($totalDuration, 2),
            'results' => $results,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function latestRun(): ?array
    {
        try {
            $group = Database::secure()
                ->query('SELECT run_group FROM test_runs ORDER BY id DESC LIMIT 1')
                ->fetchColumn();
            if (!is_string($group) || $group === '') {
                return null;
            }
            return self::getRun($group);
        } catch (PDOException $e) {
            Security::logTechnicalError('test_latest_run', $e);
            return null;
        }
    }

    /**
     * Charge les résultats détaillés d'une campagne de tests spécifique.
     *
     * @return array<string, mixed>|null
     */
    public static function getRun(string $runGroup): ?array
    {
        $runGroup = trim($runGroup);
        if ($runGroup === '') {
            return null;
        }

        try {
            $stmt = Database::secure()->prepare(
                'SELECT test_name, scenario, mode, passed, http_status, duration_ms, details, created_at
                 FROM test_runs WHERE run_group = :g ORDER BY id ASC'
            );
            $stmt->execute(['g' => $runGroup]);
            $rows = $stmt->fetchAll();
            if ($rows === []) {
                return null;
            }

            $passedCount = 0;
            $totalDuration = 0.0;
            foreach ($rows as &$r) {
                $r['passed'] = (bool) $r['passed'];
                $r['http_status'] = (int) $r['http_status'];
                $r['duration_ms'] = (float) $r['duration_ms'];
                if ($r['passed']) {
                    $passedCount++;
                }
                $totalDuration += $r['duration_ms'];
            }
            unset($r);
            $total = count($rows);

            return [
                'ok' => true,
                'run_group' => $runGroup,
                'created_at' => $rows[0]['created_at'],
                'total' => $total,
                'passed' => $passedCount,
                'failed' => $total - $passedCount,
                'pass_rate' => $total > 0 ? round(($passedCount / $total) * 100, 1) : 0.0,
                'total_duration_ms' => round($totalDuration, 2),
                'results' => $rows,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('test_get_run', $e);
            return null;
        }
    }

    /**
     * Retourne l'historique résumé des campagnes de tests enregistrées dans MySQL.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function history(int $limit = 20): array
    {
        try {
            $stmt = Database::secure()->prepare(
                'SELECT run_group,
                        MIN(created_at) AS created_at,
                        COUNT(*) AS total,
                        SUM(passed) AS passed,
                        ROUND(SUM(duration_ms), 2) AS total_duration_ms
                 FROM test_runs
                 GROUP BY run_group
                 ORDER BY MAX(id) DESC
                 LIMIT :lim'
            );
            $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
            $stmt->execute();

            $campaigns = [];
            foreach ($stmt->fetchAll() as $row) {
                $total = (int) $row['total'];
                $passed = (int) $row['passed'];
                $campaigns[] = [
                    'run_group' => (string) $row['run_group'],
                    'created_at' => (string) $row['created_at'],
                    'total' => $total,
                    'passed' => $passed,
                    'failed' => $total - $passed,
                    'pass_rate' => $total > 0 ? round(($passed / $total) * 100, 1) : 0.0,
                    'total_duration_ms' => round((float) $row['total_duration_ms'], 2),
                ];
            }

            return $campaigns;
        } catch (PDOException $e) {
            Security::logTechnicalError('test_history', $e);
            return [];
        }
    }

    /**
     * @return array<int, array{name: string, scenario: string, mode: string, fn: callable}>
     */
    private static function buildTestCases(): array
    {
        return [
            [
                'name' => 'Identifiant valide retourne le même étudiant (vulnérable vs sécurisé)',
                'scenario' => 'numeric',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('numeric', 'compare', ['id' => '1'], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['http_status'] === 200
                        && $s['http_status'] === 200
                        && $v['row_count'] === 1
                        && $s['row_count'] === 1
                        && ($v['rows'][0]['name'] ?? '') === ($s['rows'][0]['name'] ?? '');
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => sprintf('Vuln: %d ligne(s), Secure: %d ligne(s)', $v['row_count'], $s['row_count']),
                    ];
                },
            ],
            [
                'name' => 'Injection numérique 1 OR 1=1 élargit le résultat vulnérable et échoue en sécurisé',
                'scenario' => 'numeric',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('numeric', 'compare', ['id' => '1 OR 1=1'], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['exploited'] === true && $v['row_count'] > 1 && $s['http_status'] === 400 && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => sprintf('Vuln=%d lignes (exploité=%s) | Secure=HTTP %d', $v['row_count'], $v['exploited'] ? 'oui' : 'non', $s['http_status']),
                    ];
                },
            ],
            [
                'name' => 'Entrée non numérique (abc) rejetée proprement en mode sécurisé (HTTP 400)',
                'scenario' => 'numeric',
                'mode' => 'secure',
                'fn' => static function (): array {
                    $s = ScenarioRunner::execute('numeric', 'secure', ['id' => 'abc'], false);
                    $ok = $s['http_status'] === 400 && $s['row_count'] === 0 && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => 'Validation FILTER_VALIDATE_INT -> HTTP ' . $s['http_status'],
                    ];
                },
            ],
            [
                'name' => 'Authentification légitime réussie avec password_verify() (admin)',
                'scenario' => 'auth',
                'mode' => 'secure',
                'fn' => static function (): array {
                    $s = ScenarioRunner::execute('auth', 'secure', ['username' => 'admin', 'password' => 'AdminLab2026!'], false);
                    $ok = $s['http_status'] === 200 && $s['success'] === true && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => 'Connexion bcrypt validée (HTTP ' . $s['http_status'] . ')',
                    ];
                },
            ],
            [
                'name' => "Contournement d'authentification (' OR '1'='1' -- ) neutralisé en mode sécurisé",
                'scenario' => 'auth',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('auth', 'compare', ['username' => "' OR '1'='1' -- ", 'password' => 'x'], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['exploited'] === true && $v['http_status'] === 200 && $s['http_status'] === 401 && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => sprintf('Vuln=HTTP %d (bypass) | Secure=HTTP %d (refusé)', $v['http_status'], $s['http_status']),
                    ];
                },
            ],
            [
                'name' => 'UNION SELECT injecte une ligne en vulnérable et est rejeté en sécurisé',
                'scenario' => 'union',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('union', 'compare', ['category_id' => "-1 UNION SELECT 101, 'Produit fictif', 99.99"], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['exploited'] === true && $v['row_count'] === 1 && $s['http_status'] === 400 && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => sprintf('Vuln=%d ligne injectée | Secure=HTTP %d', $v['row_count'], $s['http_status']),
                    ];
                },
            ],
            [
                'name' => 'Moindre privilège MySQL : sqli_vuln ne peut pas lire users_secure via UNION',
                'scenario' => 'union',
                'mode' => 'vulnerable',
                'fn' => static function (): array {
                    $v = ScenarioRunner::execute('union', 'vulnerable', ['category_id' => '-1 UNION SELECT id, username, 0.00 FROM users_secure'], false);
                    $ok = $v['http_status'] === 403 && $v['row_count'] === 0 && $v['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $v['http_status'],
                        'details' => 'Lecture users_secure bloquée par privilèges MySQL (HTTP ' . $v['http_status'] . ')',
                    ];
                },
            ],
            [
                'name' => 'Error-based : apostrophe provoque une erreur SQL en vulnérable mais reste sûre en PDO',
                'scenario' => 'errors',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('errors', 'compare', ['name' => "'"], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['http_status'] === 500 && $v['error_diagnostic'] !== null && $s['http_status'] === 200 && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => sprintf('Vuln=HTTP %d (fuite SQLSTATE) | Secure=HTTP %d (littéral)', $v['http_status'], $s['http_status']),
                    ];
                },
            ],
            [
                'name' => 'Blind booléenne : différence VRAI/FAUX en vulnérable, aucune inférence en sécurisé',
                'scenario' => 'blind_boolean',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $vTrue = ScenarioRunner::execute('blind_boolean', 'vulnerable', ['query' => "' OR 1=1 -- "], false);
                    $vFalse = ScenarioRunner::execute('blind_boolean', 'vulnerable', ['query' => "' OR 1=2 -- "], false);
                    $sTrue = ScenarioRunner::execute('blind_boolean', 'secure', ['query' => "' OR 1=1 -- "], false);
                    $sFalse = ScenarioRunner::execute('blind_boolean', 'secure', ['query' => "' OR 1=2 -- "], false);
                    $ok = $vTrue['boolean_result'] === true
                        && $vFalse['boolean_result'] === false
                        && $sTrue['boolean_result'] === false
                        && $sFalse['boolean_result'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => 200,
                        'details' => sprintf(
                            'Vuln(1=1/1=2)=%s/%s | Secure(1=1/1=2)=%s/%s',
                            $vTrue['boolean_result'] ? 'T' : 'F',
                            $vFalse['boolean_result'] ? 'T' : 'F',
                            $sTrue['boolean_result'] ? 'T' : 'F',
                            $sFalse['boolean_result'] ? 'T' : 'F'
                        ),
                    ];
                },
            ],
            [
                'name' => 'Blind temporelle : SLEEP(1) déclenché en vulnérable (>=800 ms), neutre en sécurisé',
                'scenario' => 'blind_time',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('blind_time', 'compare', ['query' => "' OR IF(1=1, SLEEP(1), 0) -- "], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['exploited'] === true && $v['duration_ms'] >= 800.0 && $s['exploited'] === false && $s['duration_ms'] < 300.0;
                    return [
                        'passed' => $ok,
                        'http_status' => 200,
                        'details' => sprintf('Vuln=%.1f ms | Secure=%.1f ms', $v['duration_ms'], $s['duration_ms']),
                    ];
                },
            ],
            [
                'name' => 'ORDER BY non autorisé modifiable en vulnérable et bloqué par liste blanche en sécurisé',
                'scenario' => 'order_by',
                'mode' => 'compare',
                'fn' => static function (): array {
                    $res = ScenarioRunner::execute('order_by', 'compare', ['sort' => '(CASE WHEN (1=1) THEN price ELSE name END)', 'direction' => 'ASC'], false);
                    $v = $res['vulnerable'];
                    $s = $res['secure'];
                    $ok = $v['http_status'] === 200 && $v['exploited'] === true && $s['http_status'] === 400 && $s['exploited'] === false;
                    return [
                        'passed' => $ok,
                        'http_status' => $s['http_status'],
                        'details' => sprintf('Vuln=HTTP %d (tri altéré) | Secure=HTTP %d (liste blanche)', $v['http_status'], $s['http_status']),
                    ];
                },
            ],
            [
                'name' => 'Sécurité : CSRF strict et stockage haché bcrypt dans users_secure',
                'scenario' => 'security',
                'mode' => 'secure',
                'fn' => static function (): array {
                    $csrfRejectsInvalid = !Security::verifyCsrf('invalid_token_test');
                    $hashesOk = false;
                    try {
                        $rows = Database::secure()->query('SELECT password_hash FROM users_secure')->fetchAll();
                        $hashesOk = count($rows) >= 3;
                        foreach ($rows as $row) {
                            if (!str_starts_with((string) $row['password_hash'], '$2y$')) {
                                $hashesOk = false;
                            }
                        }
                    } catch (PDOException) {
                        $hashesOk = false;
                    }
                    $ok = $csrfRejectsInvalid && $hashesOk;
                    return [
                        'passed' => $ok,
                        'http_status' => 200,
                        'details' => sprintf('CSRF rejet=%s | Empreintes bcrypt=%s', $csrfRejectsInvalid ? 'OK' : 'KO', $hashesOk ? 'OK' : 'KO'),
                    ];
                },
            ],
        ];
    }

    /**
     * @param array<string, mixed> $entry
     */
    private static function persistResult(string $runGroup, array $entry): void
    {
        try {
            $stmt = Database::secure()->prepare(
                'INSERT INTO test_runs (run_group, test_name, scenario, mode, passed, http_status, duration_ms, details)
                 VALUES (:run_group, :test_name, :scenario, :mode, :passed, :http_status, :duration_ms, :details)'
            );
            $stmt->execute([
                'run_group' => $runGroup,
                'test_name' => mb_substr((string) $entry['test_name'], 0, 120),
                'scenario' => (string) $entry['scenario'],
                'mode' => (string) $entry['mode'],
                'passed' => $entry['passed'] ? 1 : 0,
                'http_status' => (int) $entry['http_status'],
                'duration_ms' => (float) $entry['duration_ms'],
                'details' => mb_substr((string) $entry['details'], 0, 255),
            ]);
        } catch (PDOException $e) {
            Security::logTechnicalError('test_persist', $e);
        }
    }
}
