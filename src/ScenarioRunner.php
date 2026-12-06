<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

/**
 * Moteur centralisé d'exécution des 7 scénarios SQLi (vulnérable, sécurisé, comparaison Attack vs Defense).
 */
final class ScenarioRunner
{
    private const ALLOWED_SORT_COLS = [
        'id' => 'id',
        'name' => 'name',
        'price' => 'price',
    ];

    private const ALLOWED_SORT_DIRS = [
        'ASC' => 'ASC',
        'DESC' => 'DESC',
    ];

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function execute(string $scenarioId, string $mode, array $input, bool $recordAudit = true): array
    {
        $meta = ScenarioCatalog::get($scenarioId);
        if ($meta === null) {
            return [
                'ok' => false,
                'http_status' => 404,
                'error' => 'Scénario inconnu.',
            ];
        }

        if ($mode === 'compare') {
            $vuln = self::runSingle($meta, 'vulnerable', $input, $recordAudit);
            $sec = self::runSingle($meta, 'secure', $input, $recordAudit);
            return [
                'ok' => true,
                'scenario' => $scenarioId,
                'mode' => 'compare',
                'vulnerable' => $vuln,
                'secure' => $sec,
                'comparison' => [
                    'attack_neutralized' => !$sec['exploited'],
                    'vulnerable_exploited' => $vuln['exploited'],
                    'latency_delta_ms' => round($vuln['duration_ms'] - $sec['duration_ms'], 2),
                ],
            ];
        }

        if ($mode !== 'vulnerable' && $mode !== 'secure') {
            return [
                'ok' => false,
                'http_status' => 400,
                'error' => 'Mode invalide (attendu : vulnerable, secure ou compare).',
            ];
        }

        return self::runSingle($meta, $mode, $input, $recordAudit);
    }

    /**
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runSingle(array $meta, string $mode, array $input, bool $recordAudit): array
    {
        $scenarioId = (string) $meta['id'];
        $startNs = hrtime(true);

        $result = match ($scenarioId) {
            'auth' => self::runAuth($mode, $input),
            'numeric' => self::runNumeric($mode, $input),
            'union' => self::runUnion($mode, $input),
            'errors' => self::runErrors($mode, $input),
            'blind_boolean' => self::runBlindBoolean($mode, $input),
            'blind_time' => self::runBlindTime($mode, $input),
            'order_by' => self::runOrderBy($mode, $input),
            default => ['http_status' => 404, 'success' => false, 'exploited' => false, 'message' => 'Scénario non pris en charge'],
        };

        $durationMs = round((hrtime(true) - $startNs) / 1_000_000, 2);
        $result['ok'] = true;
        $result['scenario'] = $scenarioId;
        $result['mode'] = $mode;
        $result['duration_ms'] = $durationMs;

        if ($recordAudit) {
            AuditLogger::record(
                $scenarioId,
                $mode,
                (string) $meta['virtual_endpoint'],
                self::summarizeInput($input),
                (int) $result['http_status'],
                (bool) $result['success'],
                (bool) $result['exploited'],
                $durationMs,
                (string) $result['message']
            );
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runAuth(string $mode, array $input): array
    {
        $username = (string) ($input['username'] ?? '');
        $password = (string) ($input['password'] ?? '');

        if ($mode === 'vulnerable') {
            $sql = "SELECT id, username, role FROM users_vuln WHERE username = '$username' AND password = '$password'";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query()',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id, username, role '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'users_vuln '],
                    ['type' => 'keyword', 'text' => 'WHERE '],
                    ['type' => 'structure', 'text' => "username = '"],
                    ['type' => 'user_input', 'text' => $username],
                    ['type' => 'structure', 'text' => "' "],
                    ['type' => 'keyword', 'text' => 'AND '],
                    ['type' => 'structure', 'text' => "password = '"],
                    ['type' => 'user_input', 'text' => $password],
                    ['type' => 'structure', 'text' => "'"],
                ],
                $sql
            );

            try {
                $user = Database::vulnerable()->query($sql)->fetch();
                if ($user) {
                    $isLegit = self::verifyRealCredentials((string) $user['username'], $password);
                    return [
                        'http_status' => 200,
                        'success' => true,
                        'exploited' => !$isLegit,
                        'message' => $isLegit
                            ? "Authentification légitime réussie pour « {$user['username']} » ({$user['role']})."
                            : "Contournement d'authentification SQLi ! Connecté en tant que « {$user['username']} » ({$user['role']}) sans mot de passe valide.",
                        'rows' => [$user],
                        'row_count' => 1,
                        'boolean_result' => true,
                        'error_diagnostic' => null,
                        'validation_passed' => true,
                        'query_visualizer' => $visualizer,
                    ];
                }

                return [
                    'http_status' => 401,
                    'success' => false,
                    'exploited' => false,
                    'message' => 'Identifiants incorrects.',
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => false,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_auth_vuln', $e);
                return [
                    'http_status' => 500,
                    'success' => false,
                    'exploited' => false,
                    'message' => 'Erreur SQL lors de l’exécution vulnérable (syntaxe cassée).',
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => false,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }
        }

        // Mode sécurisé : requête préparée + password_verify + régénération session
        $template = 'SELECT id, username, role, password_hash FROM users_secure WHERE username = :username';
        $visualizer = self::buildPreparedVisualizer(
            'PDO::prepare() + execute() + password_verify()',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id, username, role, password_hash '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'users_secure '],
                ['type' => 'keyword', 'text' => 'WHERE '],
                ['type' => 'structure', 'text' => 'username = '],
                ['type' => 'param', 'text' => ':username'],
            ],
            $template,
            [
                ['name' => ':username', 'value' => $username, 'pdo_type' => 'PDO::PARAM_STR'],
                ['name' => 'password_verify()', 'value' => '[secret vérifié en PHP, jamais en SQL]', 'pdo_type' => 'BCRYPT'],
            ]
        );

        try {
            $stmt = Database::secure()->prepare($template);
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->execute();
            $user = $stmt->fetch();

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
                $safeUser = [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'role' => $user['role'],
                ];
                return [
                    'http_status' => 200,
                    'success' => true,
                    'exploited' => false,
                    'message' => "Authentification sécurisée réussie pour « {$user['username']} » (bcrypt + session régénérée).",
                    'rows' => [$safeUser],
                    'row_count' => 1,
                    'boolean_result' => true,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }

            return [
                'http_status' => 401,
                'success' => false,
                'exploited' => false,
                'message' => 'Identifiants incorrects (toute injection est traitée comme simple texte).',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_auth_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Erreur interne du service.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runNumeric(string $mode, array $input): array
    {
        $idRaw = trim((string) ($input['id'] ?? ''));

        if ($mode === 'vulnerable') {
            $sql = "SELECT id, name, email, department FROM students WHERE id = $idRaw";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query()',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id, name, email, department '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'students '],
                    ['type' => 'keyword', 'text' => 'WHERE '],
                    ['type' => 'structure', 'text' => 'id = '],
                    ['type' => 'user_input', 'text' => $idRaw === '' ? '[vide]' : $idRaw],
                ],
                $sql
            );

            try {
                $rows = Database::vulnerable()->query($sql)->fetchAll();
                $isPurePositiveInt = ctype_digit($idRaw) && (int) $idRaw >= 1;
                $exploited = (!$isPurePositiveInt && count($rows) > 0) || count($rows) > 1;

                return [
                    'http_status' => 200,
                    'success' => true,
                    'exploited' => $exploited,
                    'message' => $exploited
                        ? sprintf('Injection numérique réussie : %d étudiant(s) retourné(s) pour une entrée non entière.', count($rows))
                        : sprintf('%d étudiant(s) retourné(s).', count($rows)),
                    'rows' => $rows,
                    'row_count' => count($rows),
                    'boolean_result' => count($rows) > 0,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_numeric_vuln', $e);
                return [
                    'http_status' => 400,
                    'success' => false,
                    'exploited' => false,
                    'message' => 'La requête vulnérable a provoqué une erreur SQL avec cette entrée. Aucune injection n’a abouti : essaie une entrée numérique valide ou l’exemple d’injection.',
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => false,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }
        }

        // Mode sécurisé
        $template = 'SELECT id, name, email, department FROM students WHERE id = :id';
        $idInt = filter_var($idRaw, FILTER_VALIDATE_INT);

        if ($idInt === false || $idInt < 1) {
            return [
                'http_status' => 400,
                'success' => false,
                'exploited' => false,
                'message' => 'Identifiant invalide : un entier positif strict est requis (rejet avant SQL).',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => false,
                'query_visualizer' => self::buildPreparedVisualizer(
                    'Validation FILTER_VALIDATE_INT (requête non exécutée)',
                    [
                        ['type' => 'keyword', 'text' => 'SELECT '],
                        ['type' => 'structure', 'text' => 'id, name, email, department '],
                        ['type' => 'keyword', 'text' => 'FROM '],
                        ['type' => 'structure', 'text' => 'students '],
                        ['type' => 'keyword', 'text' => 'WHERE '],
                        ['type' => 'structure', 'text' => 'id = '],
                        ['type' => 'param', 'text' => ':id'],
                    ],
                    $template,
                    [['name' => ':id', 'value' => "[REJETÉ : '{$idRaw}' n'est pas un entier >= 1]", 'pdo_type' => 'PDO::PARAM_INT']]
                ),
            ];
        }

        $visualizer = self::buildPreparedVisualizer(
            'PDO::prepare() + bindValue(PDO::PARAM_INT)',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id, name, email, department '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'students '],
                ['type' => 'keyword', 'text' => 'WHERE '],
                ['type' => 'structure', 'text' => 'id = '],
                ['type' => 'param', 'text' => ':id'],
            ],
            $template,
            [['name' => ':id', 'value' => $idInt, 'pdo_type' => 'PDO::PARAM_INT']]
        );

        try {
            $stmt = Database::secure()->prepare($template);
            $stmt->bindValue(':id', $idInt, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();

            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => false,
                'message' => sprintf('%d étudiant(s) retourné(s) via requête préparée.', count($rows)),
                'rows' => $rows,
                'row_count' => count($rows),
                'boolean_result' => count($rows) > 0,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_numeric_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Erreur interne du service.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runUnion(string $mode, array $input): array
    {
        $categoryRaw = trim((string) ($input['category_id'] ?? ''));

        if ($mode === 'vulnerable') {
            $sql = "SELECT id, name, price FROM products WHERE category_id = $categoryRaw";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query()',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id, name, price '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'products '],
                    ['type' => 'keyword', 'text' => 'WHERE '],
                    ['type' => 'structure', 'text' => 'category_id = '],
                    ['type' => 'user_input', 'text' => $categoryRaw === '' ? '[vide]' : $categoryRaw],
                ],
                $sql
            );

            try {
                $rows = Database::vulnerable()->query($sql)->fetchAll();
                $isPurePositiveInt = ctype_digit($categoryRaw) && (int) $categoryRaw >= 1;
                $exploited = !$isPurePositiveInt && count($rows) > 0;

                return [
                    'http_status' => 200,
                    'success' => true,
                    'exploited' => $exploited,
                    'message' => $exploited
                        ? sprintf('Injection UNION réussie : %d ligne(s) combinée(s) ou injectée(s) depuis la requête détournée.', count($rows))
                        : sprintf('%d produit(s) trouvé(s) pour la catégorie.', count($rows)),
                    'rows' => $rows,
                    'row_count' => count($rows),
                    'boolean_result' => count($rows) > 0,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_union_vuln', $e);
                $diag = Security::sanitizeSqlDiagnostic($e->getMessage());
                $privilegeBlocked = str_contains($diag, '1142') || stripos($diag, 'command denied') !== false;

                return [
                    'http_status' => $privilegeBlocked ? 403 : 500,
                    'success' => false,
                    'exploited' => false,
                    'message' => $privilegeBlocked
                        ? "Tentative bloquée par le moindre privilège : le compte du mode vulnérable ne peut pas lire cette table protégée. Le refus est enregistré dans les journaux serveur."
                        : 'La requête UNION a échoué. Vérifie le nombre de colonnes et la syntaxe de l’exemple.',
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => false,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }
        }

        // Mode sécurisé
        $template = 'SELECT id, name, price FROM products WHERE category_id = :category_id';
        $catInt = filter_var($categoryRaw, FILTER_VALIDATE_INT);

        if ($catInt === false || $catInt < 1) {
            return [
                'http_status' => 400,
                'success' => false,
                'exploited' => false,
                'message' => 'Identifiant de catégorie invalide : entrée rejetée avant toute exécution SQL.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => false,
                'query_visualizer' => self::buildPreparedVisualizer(
                    'Validation FILTER_VALIDATE_INT (requête non exécutée)',
                    [
                        ['type' => 'keyword', 'text' => 'SELECT '],
                        ['type' => 'structure', 'text' => 'id, name, price '],
                        ['type' => 'keyword', 'text' => 'FROM '],
                        ['type' => 'structure', 'text' => 'products '],
                        ['type' => 'keyword', 'text' => 'WHERE '],
                        ['type' => 'structure', 'text' => 'category_id = '],
                        ['type' => 'param', 'text' => ':category_id'],
                    ],
                    $template,
                    [['name' => ':category_id', 'value' => "[REJETÉ : '{$categoryRaw}']", 'pdo_type' => 'PDO::PARAM_INT']]
                ),
            ];
        }

        $visualizer = self::buildPreparedVisualizer(
            'PDO::prepare() + bindValue(PDO::PARAM_INT)',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id, name, price '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'products '],
                ['type' => 'keyword', 'text' => 'WHERE '],
                ['type' => 'structure', 'text' => 'category_id = '],
                ['type' => 'param', 'text' => ':category_id'],
            ],
            $template,
            [['name' => ':category_id', 'value' => $catInt, 'pdo_type' => 'PDO::PARAM_INT']]
        );

        try {
            $stmt = Database::secure()->prepare($template);
            $stmt->bindValue(':category_id', $catInt, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();

            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => false,
                'message' => sprintf('%d produit(s) retourné(s) en toute sécurité.', count($rows)),
                'rows' => $rows,
                'row_count' => count($rows),
                'boolean_result' => count($rows) > 0,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_union_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Erreur interne du service.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runErrors(string $mode, array $input): array
    {
        $name = (string) ($input['name'] ?? '');

        if ($mode === 'vulnerable') {
            $sql = "SELECT id, name, price, stock FROM products WHERE name = '$name'";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query() avec exception exposée',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id, name, price, stock '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'products '],
                    ['type' => 'keyword', 'text' => 'WHERE '],
                    ['type' => 'structure', 'text' => "name = '"],
                    ['type' => 'user_input', 'text' => $name],
                    ['type' => 'structure', 'text' => "'"],
                ],
                $sql
            );

            try {
                $rows = Database::vulnerable()->query($sql)->fetchAll();
                $exploited = count($rows) > 1 || (str_contains($name, "'") && count($rows) > 0);

                return [
                    'http_status' => 200,
                    'success' => true,
                    'exploited' => $exploited,
                    'message' => $exploited
                        ? sprintf("Concaténation SQL exploitée sans erreur visible : %d ligne(s) retournée(s) (preuve qu'un masquage d'erreur ne corrige pas la SQLi).", count($rows))
                        : sprintf('%d produit(s) correspondant(s).', count($rows)),
                    'rows' => $rows,
                    'row_count' => count($rows),
                    'boolean_result' => count($rows) > 0,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_errors_vuln', $e);
                $diagnostic = Security::sanitizeSqlDiagnostic($e->getMessage());

                return [
                    'http_status' => 500,
                    'success' => false,
                    'exploited' => true,
                    'message' => "Fuite d'information SQL (Error-based) : l'exception PDO expose la structure ou des données via le message d'erreur.",
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => false,
                    'error_diagnostic' => $diagnostic,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }
        }

        // Mode sécurisé
        $template = 'SELECT id, name, price, stock FROM products WHERE name = :name';
        $visualizer = self::buildPreparedVisualizer(
            'PDO::prepare() + journalisation serveur privée',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id, name, price, stock '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'products '],
                ['type' => 'keyword', 'text' => 'WHERE '],
                ['type' => 'structure', 'text' => 'name = '],
                ['type' => 'param', 'text' => ':name'],
            ],
            $template,
            [['name' => ':name', 'value' => $name, 'pdo_type' => 'PDO::PARAM_STR']]
        );

        try {
            $stmt = Database::secure()->prepare($template);
            $stmt->bindValue(':name', $name, PDO::PARAM_STR);
            $stmt->execute();
            $rows = $stmt->fetchAll();

            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => false,
                'message' => sprintf("%d produit(s) trouvé(s). Aucune erreur SQL provoquée : les apostrophes sont traitées comme texte littéral.", count($rows)),
                'rows' => $rows,
                'row_count' => count($rows),
                'boolean_result' => count($rows) > 0,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_errors_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Une erreur technique est survenue. Veuillez réessayer plus tard.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runBlindBoolean(string $mode, array $input): array
    {
        $query = (string) ($input['query'] ?? '');

        if ($mode === 'vulnerable') {
            $sql = "SELECT id FROM products WHERE name = '$query' LIMIT 1";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query() — oracle booléen silencieux',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'products '],
                    ['type' => 'keyword', 'text' => 'WHERE '],
                    ['type' => 'structure', 'text' => "name = '"],
                    ['type' => 'user_input', 'text' => $query],
                    ['type' => 'structure', 'text' => "' "],
                    ['type' => 'keyword', 'text' => 'LIMIT '],
                    ['type' => 'structure', 'text' => '1'],
                ],
                $sql
            );

            try {
                $found = (bool) Database::vulnerable()->query($sql)->fetch();
                $literalExists = self::productExistsLiterally($query);
                $exploited = $found !== $literalExists;

                return [
                    'http_status' => 200,
                    'success' => true,
                    'exploited' => $exploited,
                    'message' => $found ? 'Produit trouvé' : 'Produit introuvable',
                    'rows' => [],
                    'row_count' => $found ? 1 : 0,
                    'boolean_result' => $found,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_blind_boolean_vuln', $e);
                return [
                    'http_status' => 200,
                    'success' => false,
                    'exploited' => false,
                    'message' => 'Produit introuvable',
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => false,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }
        }

        // Mode sécurisé
        $template = 'SELECT id FROM products WHERE name = :name LIMIT 1';
        $visualizer = self::buildPreparedVisualizer(
            'PDO::prepare() + bindValue(PDO::PARAM_STR)',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'products '],
                ['type' => 'keyword', 'text' => 'WHERE '],
                ['type' => 'structure', 'text' => 'name = '],
                ['type' => 'param', 'text' => ':name'],
                ['type' => 'keyword', 'text' => ' LIMIT '],
                ['type' => 'structure', 'text' => '1'],
            ],
            $template,
            [['name' => ':name', 'value' => $query, 'pdo_type' => 'PDO::PARAM_STR']]
        );

        try {
            $stmt = Database::secure()->prepare($template);
            $stmt->bindValue(':name', $query, PDO::PARAM_STR);
            $stmt->execute();
            $found = (bool) $stmt->fetch();

            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => false,
                'message' => $found ? 'Produit trouvé' : 'Produit introuvable',
                'rows' => [],
                'row_count' => $found ? 1 : 0,
                'boolean_result' => $found,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_blind_boolean_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Erreur interne du service.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => false,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runBlindTime(string $mode, array $input): array
    {
        $query = (string) ($input['query'] ?? '');

        if ($mode === 'vulnerable') {
            // Garde-fou laboratoire : limite SLEEP() et plafond MySQL max_execution_time à 2500ms
            $boundedQuery = preg_replace_callback(
                '/SLEEP\s*\(\s*(\d+(?:\.\d+)?)\s*\)/i',
                static fn (array $m): string => 'SLEEP(' . min(1.0, max(0.0, (float) $m[1])) . ')',
                $query
            ) ?? $query;

            $sql = "SELECT id FROM products WHERE name = '$boundedQuery' LIMIT 1";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query() — plafond SLEEP(1) / max_execution_time=2500ms',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'products '],
                    ['type' => 'keyword', 'text' => 'WHERE '],
                    ['type' => 'structure', 'text' => "name = '"],
                    ['type' => 'user_input', 'text' => $boundedQuery],
                    ['type' => 'structure', 'text' => "' "],
                    ['type' => 'keyword', 'text' => 'LIMIT '],
                    ['type' => 'structure', 'text' => '1'],
                ],
                $sql
            );

            $pdo = Database::vulnerable();
            $t0 = hrtime(true);
            try {
                $pdo->exec('SET SESSION max_execution_time = 2500');
                $pdo->query($sql)->fetch();
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_blind_time_vuln', $e);
            }
            $sqlMs = round((hrtime(true) - $t0) / 1_000_000, 2);
            $exploited = $sqlMs >= 800.0;

            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => $exploited,
                'message' => $exploited
                    ? sprintf('Réponse générique envoyée — retard SQL observé (%.0f ms) trahissant une condition VRAIE.', $sqlMs)
                    : sprintf('Réponse générique envoyée — aucun retard significatif (%.1f ms).', $sqlMs),
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => null,
                'sql_duration_ms' => $sqlMs,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }

        // Mode sécurisé
        $template = 'SELECT id FROM products WHERE name = :name LIMIT 1';
        $visualizer = self::buildPreparedVisualizer(
            'PDO::prepare() + bindValue(PDO::PARAM_STR)',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'products '],
                ['type' => 'keyword', 'text' => 'WHERE '],
                ['type' => 'structure', 'text' => 'name = '],
                ['type' => 'param', 'text' => ':name'],
                ['type' => 'keyword', 'text' => ' LIMIT '],
                ['type' => 'structure', 'text' => '1'],
            ],
            $template,
            [['name' => ':name', 'value' => $query, 'pdo_type' => 'PDO::PARAM_STR']]
        );

        $t0 = hrtime(true);
        try {
            $stmt = Database::secure()->prepare($template);
            $stmt->bindValue(':name', $query, PDO::PARAM_STR);
            $stmt->execute();
            $stmt->fetch();
            $sqlMs = round((hrtime(true) - $t0) / 1_000_000, 2);

            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => false,
                'message' => sprintf('Réponse générique envoyée (%.1f ms) : aucune fonction temporelle exécutée.', $sqlMs),
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => null,
                'sql_duration_ms' => $sqlMs,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_blind_time_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Erreur interne du service.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => null,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function runOrderBy(string $mode, array $input): array
    {
        $sort = trim((string) ($input['sort'] ?? 'name'));
        $direction = trim((string) ($input['direction'] ?? 'ASC'));

        if ($mode === 'vulnerable') {
            $sql = "SELECT id, name, price FROM products ORDER BY $sort $direction";
            $visualizer = self::buildConcatVisualizer(
                'PDO::query() sans liste blanche',
                [
                    ['type' => 'keyword', 'text' => 'SELECT '],
                    ['type' => 'structure', 'text' => 'id, name, price '],
                    ['type' => 'keyword', 'text' => 'FROM '],
                    ['type' => 'structure', 'text' => 'products '],
                    ['type' => 'keyword', 'text' => 'ORDER BY '],
                    ['type' => 'user_input', 'text' => $sort === '' ? '[vide]' : $sort],
                    ['type' => 'structure', 'text' => ' '],
                    ['type' => 'user_input', 'text' => $direction === '' ? '[vide]' : $direction],
                ],
                $sql
            );

            try {
                $rows = Database::vulnerable()->query($sql)->fetchAll();
                $isWhitelisted = isset(self::ALLOWED_SORT_COLS[$sort], self::ALLOWED_SORT_DIRS[strtoupper($direction)]);

                return [
                    'http_status' => 200,
                    'success' => true,
                    'exploited' => !$isWhitelisted,
                    'message' => !$isWhitelisted
                        ? 'Structure ORDER BY modifiée ! Une expression ou clause non autorisée a été évaluée par MySQL.'
                        : sprintf('Produits triés par %s %s.', $sort, strtoupper($direction)),
                    'rows' => $rows,
                    'row_count' => count($rows),
                    'boolean_result' => null,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            } catch (PDOException $e) {
                Security::logTechnicalError('scenario_order_by_vuln', $e);
                return [
                    'http_status' => 500,
                    'success' => false,
                    'exploited' => false,
                    'message' => 'Erreur SQL dans la clause ORDER BY.',
                    'rows' => [],
                    'row_count' => 0,
                    'boolean_result' => null,
                    'error_diagnostic' => null,
                    'validation_passed' => true,
                    'query_visualizer' => $visualizer,
                ];
            }
        }

        // Mode sécurisé : liste blanche stricte
        $dirUpper = strtoupper($direction);
        if (!isset(self::ALLOWED_SORT_COLS[$sort], self::ALLOWED_SORT_DIRS[$dirUpper])) {
            return [
                'http_status' => 400,
                'success' => false,
                'exploited' => false,
                'message' => 'Paramètre de tri refusé par la liste blanche (colonnes autorisées : id, name, price ; directions : ASC, DESC).',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => null,
                'error_diagnostic' => null,
                'validation_passed' => false,
                'query_visualizer' => self::buildPreparedVisualizer(
                    'Liste blanche serveur (requête rejetée)',
                    [
                        ['type' => 'keyword', 'text' => 'SELECT '],
                        ['type' => 'structure', 'text' => 'id, name, price '],
                        ['type' => 'keyword', 'text' => 'FROM '],
                        ['type' => 'structure', 'text' => 'products '],
                        ['type' => 'keyword', 'text' => 'ORDER BY '],
                        ['type' => 'param', 'text' => '[REJETÉ]'],
                    ],
                    'SELECT id, name, price FROM products ORDER BY {WHITELIST_COL} {WHITELIST_DIR}',
                    [
                        ['name' => 'whitelist(sort)', 'value' => "[REJETÉ : '{$sort}']", 'pdo_type' => 'ALLOWLIST'],
                        ['name' => 'whitelist(direction)', 'value' => $dirUpper, 'pdo_type' => 'ALLOWLIST'],
                    ]
                ),
            ];
        }

        $safeCol = self::ALLOWED_SORT_COLS[$sort];
        $safeDir = self::ALLOWED_SORT_DIRS[$dirUpper];
        $sql = "SELECT id, name, price FROM products ORDER BY {$safeCol} {$safeDir}";
        $visualizer = self::buildPreparedVisualizer(
            'Liste blanche stricte (identifiant issu du dictionnaire serveur)',
            [
                ['type' => 'keyword', 'text' => 'SELECT '],
                ['type' => 'structure', 'text' => 'id, name, price '],
                ['type' => 'keyword', 'text' => 'FROM '],
                ['type' => 'structure', 'text' => 'products '],
                ['type' => 'keyword', 'text' => 'ORDER BY '],
                ['type' => 'param', 'text' => "{$safeCol} {$safeDir}"],
            ],
            $sql,
            [
                ['name' => 'whitelist(sort)', 'value' => $safeCol, 'pdo_type' => 'ALLOWLIST'],
                ['name' => 'whitelist(direction)', 'value' => $safeDir, 'pdo_type' => 'ALLOWLIST'],
            ]
        );

        try {
            $rows = Database::secure()->query($sql)->fetchAll();
            return [
                'http_status' => 200,
                'success' => true,
                'exploited' => false,
                'message' => sprintf('Produits triés en sécurité selon la liste blanche (%s %s).', $safeCol, $safeDir),
                'rows' => $rows,
                'row_count' => count($rows),
                'boolean_result' => null,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        } catch (PDOException $e) {
            Security::logTechnicalError('scenario_order_by_secure', $e);
            return [
                'http_status' => 500,
                'success' => false,
                'exploited' => false,
                'message' => 'Erreur interne du service.',
                'rows' => [],
                'row_count' => 0,
                'boolean_result' => null,
                'error_diagnostic' => null,
                'validation_passed' => true,
                'query_visualizer' => $visualizer,
            ];
        }
    }

    private static function verifyRealCredentials(string $username, string $password): bool
    {
        try {
            $stmt = Database::secure()->prepare('SELECT password_hash FROM users_secure WHERE username = :username');
            $stmt->execute(['username' => $username]);
            $hash = $stmt->fetchColumn();
            return is_string($hash) && password_verify($password, $hash);
        } catch (PDOException) {
            return false;
        }
    }

    private static function productExistsLiterally(string $name): bool
    {
        try {
            $stmt = Database::secure()->prepare('SELECT 1 FROM products WHERE name = :name LIMIT 1');
            $stmt->execute(['name' => $name]);
            return (bool) $stmt->fetchColumn();
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * @param array<int, array{type: string, text: string}> $tokens
     * @return array<string, mixed>
     */
    private static function buildConcatVisualizer(string $driverMethod, array $tokens, string $renderedSql): array
    {
        return [
            'mode' => 'vulnerable',
            'driver_method' => $driverMethod,
            'template' => $renderedSql,
            'tokens' => $tokens,
            'bound_params' => [],
        ];
    }

    /**
     * @param array<int, array{type: string, text: string}> $tokens
     * @param array<int, array{name: string, value: mixed, pdo_type: string}> $boundParams
     * @return array<string, mixed>
     */
    private static function buildPreparedVisualizer(string $driverMethod, array $tokens, string $template, array $boundParams): array
    {
        return [
            'mode' => 'secure',
            'driver_method' => $driverMethod,
            'template' => $template,
            'tokens' => $tokens,
            'bound_params' => $boundParams,
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function summarizeInput(array $input): string
    {
        $parts = [];
        foreach ($input as $k => $v) {
            if ($k === 'password' && $v !== '') {
                $parts[] = 'password=[masqué]';
                continue;
            }
            $parts[] = $k . '=' . (string) $v;
        }
        return implode(' | ', $parts);
    }
}
