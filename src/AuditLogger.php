<?php

declare(strict_types=1);

namespace App;

use PDOException;

/**
 * Enregistrement et consultation de l'historique réel des tests dans MySQL.
 */
final class AuditLogger
{
    public static function record(
        string $scenario,
        string $mode,
        string $entryPoint,
        string $payloadPreview,
        int $httpStatus,
        bool $success,
        bool $exploited,
        float $durationMs,
        string $summary
    ): void {
        try {
            $pdo = Database::secure();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (scenario, mode, entry_point, payload_preview, http_status, success, vulnerable_exploited, duration_ms, summary)
                 VALUES (:scenario, :mode, :entry_point, :payload_preview, :http_status, :success, :exploited, :duration_ms, :summary)'
            );
            $stmt->execute([
                'scenario' => mb_substr($scenario, 0, 40),
                'mode' => mb_substr($mode, 0, 20),
                'entry_point' => mb_substr($entryPoint, 0, 100),
                'payload_preview' => mb_substr($payloadPreview, 0, 255),
                'http_status' => $httpStatus,
                'success' => $success ? 1 : 0,
                'exploited' => $exploited ? 1 : 0,
                'duration_ms' => round($durationMs, 2),
                'summary' => mb_substr($summary, 0, 255),
            ]);
        } catch (PDOException $e) {
            Security::logTechnicalError('audit_record', $e);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 50, ?string $scenarioFilter = null, ?string $modeFilter = null): array
    {
        try {
            $pdo = Database::secure();
            $where = [];
            $params = [];

            if ($scenarioFilter !== null && $scenarioFilter !== '' && $scenarioFilter !== 'all') {
                $where[] = 'scenario = :scenario';
                $params['scenario'] = $scenarioFilter;
            }
            if ($modeFilter !== null && $modeFilter !== '' && $modeFilter !== 'all') {
                $where[] = 'mode = :mode';
                $params['mode'] = $modeFilter;
            }

            $sql = 'SELECT id, created_at, scenario, mode, entry_point, payload_preview, http_status, success, vulnerable_exploited, duration_ms, summary
                    FROM audit_logs';
            if ($where !== []) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' ORDER BY id DESC LIMIT :lim';

            $stmt = $pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':lim', max(1, min(200, $limit)), \PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll();
        } catch (PDOException $e) {
            Security::logTechnicalError('audit_recent', $e);
            return [];
        }
    }

    /**
     * Statistiques réelles calculées directement depuis la table audit_logs et test_runs.
     *
     * @return array<string, mixed>
     */
    public static function stats(): array
    {
        $empty = [
            'total_runs' => 0,
            'vulnerable_runs' => 0,
            'secure_runs' => 0,
            'exploited_count' => 0,
            'blocked_count' => 0,
            'avg_duration_ms' => 0.0,
            'by_scenario' => [],
            'latest_regression' => null,
        ];

        try {
            $pdo = Database::secure();
            $row = $pdo->query(
                'SELECT
                    COUNT(*) AS total_runs,
                    SUM(CASE WHEN mode = "vulnerable" THEN 1 ELSE 0 END) AS vulnerable_runs,
                    SUM(CASE WHEN mode = "secure" THEN 1 ELSE 0 END) AS secure_runs,
                    SUM(CASE WHEN vulnerable_exploited = 1 THEN 1 ELSE 0 END) AS exploited_count,
                    SUM(CASE WHEN mode = "secure" AND vulnerable_exploited = 0 THEN 1 ELSE 0 END) AS blocked_count,
                    COALESCE(AVG(duration_ms), 0) AS avg_duration_ms
                 FROM audit_logs'
            )->fetch();

            $byScenario = $pdo->query(
                'SELECT scenario,
                        COUNT(*) AS total,
                        SUM(CASE WHEN vulnerable_exploited = 1 THEN 1 ELSE 0 END) AS exploited,
                        SUM(CASE WHEN mode = "secure" THEN 1 ELSE 0 END) AS secure_checks
                 FROM audit_logs
                 GROUP BY scenario
                 ORDER BY total DESC'
            )->fetchAll();

            $latestTestGroup = $pdo->query(
                'SELECT run_group, MAX(created_at) AS created_at, COUNT(*) AS total, SUM(passed) AS passed
                 FROM test_runs
                 GROUP BY run_group
                 ORDER BY MAX(id) DESC
                 LIMIT 1'
            )->fetch();

            $empty['total_runs'] = (int) ($row['total_runs'] ?? 0);
            $empty['vulnerable_runs'] = (int) ($row['vulnerable_runs'] ?? 0);
            $empty['secure_runs'] = (int) ($row['secure_runs'] ?? 0);
            $empty['exploited_count'] = (int) ($row['exploited_count'] ?? 0);
            $empty['blocked_count'] = (int) ($row['blocked_count'] ?? 0);
            $empty['avg_duration_ms'] = round((float) ($row['avg_duration_ms'] ?? 0), 2);
            $empty['by_scenario'] = $byScenario;
            $empty['latest_regression'] = $latestTestGroup ?: null;

            return $empty;
        } catch (PDOException $e) {
            Security::logTechnicalError('audit_stats', $e);
            return $empty;
        }
    }
}
