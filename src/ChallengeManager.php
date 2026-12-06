<?php

declare(strict_types=1);

namespace App;

use PDOException;

/**
 * Mode Challenge : mini-défis interactifs validés dynamiquement contre le moteur SQLi-LAB.
 */
final class ChallengeManager
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listWithProgress(): array
    {
        $progress = self::loadProgress();
        $challenges = self::definitions();

        foreach ($challenges as &$ch) {
            $p = $progress[$ch['id']] ?? ['solved' => false, 'attempts' => 0, 'solved_at' => null];
            $ch['solved'] = (bool) $p['solved'];
            $ch['attempts'] = (int) $p['attempts'];
            $ch['solved_at'] = $p['solved_at'];
            unset($ch['validator']);
        }

        return $challenges;
    }

    /**
     * @param array<string, mixed> $submission
     * @return array<string, mixed>
     */
    public static function evaluate(string $challengeId, array $submission): array
    {
        $found = null;
        foreach (self::definitions() as $def) {
            if ($def['id'] === $challengeId) {
                $found = $def;
                break;
            }
        }

        if ($found === null) {
            return ['ok' => false, 'http_status' => 404, 'error' => 'Défi introuvable.'];
        }

        $eval = ($found['validator'])($submission);
        $solved = (bool) $eval['solved'];
        self::saveAttempt($challengeId, $solved);

        return [
            'ok' => true,
            'challenge_id' => $challengeId,
            'solved' => $solved,
            'feedback' => (string) $eval['feedback'],
            'explanation' => $solved ? (string) $found['explanation'] : null,
            'progress' => self::summary(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        $all = self::listWithProgress();
        $total = count($all);
        $solved = 0;
        $points = 0;
        $maxPoints = 0;

        foreach ($all as $ch) {
            $maxPoints += (int) $ch['points'];
            if ($ch['solved']) {
                $solved++;
                $points += (int) $ch['points'];
            }
        }

        return [
            'total_challenges' => $total,
            'solved_count' => $solved,
            'points' => $points,
            'max_points' => $maxPoints,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function definitions(): array
    {
        return [
            [
                'id' => 'ch_auth_bypass',
                'title' => 'Défi 1 — Contourner la porte d’entrée',
                'scenario' => 'auth',
                'points' => 100,
                'prompt' => "Formulez une valeur pour le champ username permettant de vous connecter en mode vulnérable sans connaître le mot de passe, grâce à un commentaire SQL MySQL.",
                'hint' => "Pensez à fermer la quote simple et à neutraliser AND password = '...' avec '-- ' (espace final obligatoire en MySQL).",
                'input_label' => "Payload pour username (mot de passe envoyé : 'anything')",
                'placeholder' => "Ex: admin' -- ",
                'explanation' => "Le commentaire '-- ' annule la clause AND password = '...'. En mode sécurisé, la requête préparée recherche littéralement ce texte comme nom d'utilisateur et password_verify() rejette l'accès.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    $res = ScenarioRunner::execute('auth', 'vulnerable', ['username' => $payload, 'password' => 'anything'], false);
                    $sec = ScenarioRunner::execute('auth', 'secure', ['username' => $payload, 'password' => 'anything'], false);
                    $ok = $res['http_status'] === 200 && $res['exploited'] === true && $sec['http_status'] === 401;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? 'Bravo ! Le contournement a réussi en mode vulnérable et a été bloqué par PDO + password_verify().'
                            : 'Ce payload ne contourne pas encore l’authentification vulnérable. Vérifiez vos quotes et l’espace après --.',
                    ];
                },
            ],
            [
                'id' => 'ch_numeric_dump',
                'title' => 'Défi 2 — Tautologie numérique',
                'scenario' => 'numeric',
                'points' => 100,
                'prompt' => "Faites retourner les 5 étudiants de la table students via le scénario d'injection numérique en mode vulnérable.",
                'hint' => "La clause WHERE est `id = $id` sans quotes. Ajoutez une condition toujours vraie.",
                'input_label' => 'Payload pour id',
                'placeholder' => 'Ex: 1 OR 1=1',
                'explanation' => "Sans validation entière ni paramètre typé PDO::PARAM_INT, `1 OR 1=1` transforme le prédicat WHERE en tautologie vraie pour chaque ligne.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    $res = ScenarioRunner::execute('numeric', 'vulnerable', ['id' => $payload], false);
                    $sec = ScenarioRunner::execute('numeric', 'secure', ['id' => $payload], false);
                    $ok = $res['exploited'] === true && $res['row_count'] >= 5 && $sec['http_status'] === 400;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? sprintf('Validé ! %d étudiants retournés en vulnérable, et entrée rejetée (HTTP 400) en sécurisé.', $res['row_count'])
                            : 'La requête vulnérable doit retourner tous les étudiants (>= 5) via une injection numérique.',
                    ];
                },
            ],
            [
                'id' => 'ch_union_columns',
                'title' => 'Défi 3 — Aligner le UNION SELECT',
                'scenario' => 'union',
                'points' => 150,
                'prompt' => "Injectez une ligne synthétique contenant le texte 'AuditLab' via category_id dans le scénario UNION (3 colonnes : id, name, price).",
                'hint' => "Utilisez une catégorie négative (-1) suivie de UNION SELECT et de 3 colonnes compatibles.",
                'input_label' => 'Payload pour category_id',
                'placeholder' => "Ex: -1 UNION SELECT 999, 'AuditLab', 12.50",
                'explanation' => "UNION SELECT exige exactement le même nombre de colonnes (3) que la requête principale. Le compte sqli_vuln reste toutefois confiné aux tables autorisées.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    $res = ScenarioRunner::execute('union', 'vulnerable', ['category_id' => $payload], false);
                    $hasMarker = false;
                    foreach ($res['rows'] as $row) {
                        if (stripos((string) ($row['name'] ?? ''), 'AuditLab') !== false) {
                            $hasMarker = true;
                        }
                    }
                    $ok = $res['exploited'] === true && $hasMarker;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? "Excellent ! La ligne synthétique 'AuditLab' a été fusionnée via UNION SELECT."
                            : "Aucune ligne contenant 'AuditLab' n'a été injectée. Vérifiez que votre UNION SELECT comporte bien 3 colonnes.",
                    ];
                },
            ],
            [
                'id' => 'ch_errors_diag',
                'title' => 'Défi 4 — Provoquer et comprendre l’erreur SQL',
                'scenario' => 'errors',
                'points' => 100,
                'prompt' => "Provoquez une exception SQLSTATE dans le scénario Error-based en mode vulnérable (ex. rupture de syntaxe ou EXTRACTVALUE).",
                'hint' => "Une simple apostrophe non appariée suffit à casser la chaîne SQL concaténée.",
                'input_label' => 'Payload pour name',
                'placeholder' => "Ex: '",
                'explanation' => "Supprimer le message d'erreur côté client empêche l'affichage SQLSTATE mais NE corrige PAS la faille. Seule la requête préparée PDO neutralise la concaténation.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    $res = ScenarioRunner::execute('errors', 'vulnerable', ['name' => $payload], false);
                    $sec = ScenarioRunner::execute('errors', 'secure', ['name' => $payload], false);
                    $ok = $res['http_status'] === 500 && !empty($res['error_diagnostic']) && $sec['http_status'] === 200;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? 'Confirmé : exception SQL exposée en vulnérable, aucune erreur en mode préparé PDO.'
                            : "Le payload n'a pas déclenché d'exception SQL en mode vulnérable.",
                    ];
                },
            ],
            [
                'id' => 'ch_blind_bool',
                'title' => 'Défi 5 — Faire mentir l’oracle booléen',
                'scenario' => 'blind_boolean',
                'points' => 150,
                'prompt' => "Alors que vous ne cherchez aucun nom de produit réel, forcez le scénario Blind booléenne (vulnérable) à répondre « Produit trouvé ».",
                'hint' => "Fermez la quote et ajoutez une condition vraie suivie d'un commentaire.",
                'input_label' => 'Payload pour query',
                'placeholder' => "Ex: ' OR 1=1 -- ",
                'explanation' => "Même sans afficher de colonnes ni d'erreurs, la variation entre « Produit trouvé » et « Produit introuvable » suffit à exfiltrer des données caractère par caractère.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    $res = ScenarioRunner::execute('blind_boolean', 'vulnerable', ['query' => $payload], false);
                    $sec = ScenarioRunner::execute('blind_boolean', 'secure', ['query' => $payload], false);
                    $ok = $res['boolean_result'] === true && $res['exploited'] === true && $sec['boolean_result'] === false;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? 'Oracle détourné : « Produit trouvé » en vulnérable contre « Produit introuvable » en sécurisé.'
                            : "L'oracle n'a pas été détourné (ou correspond à un nom de produit réel).",
                    ];
                },
            ],
            [
                'id' => 'ch_blind_time',
                'title' => 'Défi 6 — Révéler une condition par le temps',
                'scenario' => 'blind_time',
                'points' => 200,
                'prompt' => "Déclenchez un retard d'exécution réel (>= 800 ms) dans le scénario Blind temporelle en utilisant SLEEP(1) uniquement lorsque la base commence par 's' (sqli_lab).",
                'hint' => "Combinez IF(SUBSTRING(DATABASE(),1,1)='s', SLEEP(1), 0) après un OR.",
                'input_label' => 'Payload pour query',
                'placeholder' => "Ex: ' OR IF(SUBSTRING(DATABASE(),1,1)='s', SLEEP(1), 0) -- ",
                'explanation' => "Le temps de réponse devient un canal auxiliaire d'exfiltration. En mode sécurisé, SLEEP(1) reste une chaîne littérale et la requête s'exécute en quelques millisecondes.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    if (stripos($payload, 'SLEEP') === false) {
                        return ['solved' => false, 'feedback' => 'Votre payload doit utiliser SLEEP(1) pour mesurer un délai réel.'];
                    }
                    $res = ScenarioRunner::execute('blind_time', 'vulnerable', ['query' => $payload], false);
                    $sec = ScenarioRunner::execute('blind_time', 'secure', ['query' => $payload], false);
                    $ok = $res['exploited'] === true && $res['duration_ms'] >= 800.0 && $sec['duration_ms'] < 300.0;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? sprintf('Délai réel observé : %.0f ms en vulnérable vs %.1f ms en sécurisé !', $res['duration_ms'], $sec['duration_ms'])
                            : sprintf('Délai insuffisant (%.1f ms). Vérifiez votre condition et la syntaxe MySQL.', $res['duration_ms']),
                    ];
                },
            ],
            [
                'id' => 'ch_order_by',
                'title' => 'Défi 7 — Détourner ORDER BY malgré l’absence de WHERE',
                'scenario' => 'order_by',
                'points' => 150,
                'prompt' => "Injectez une expression dans le paramètre sort de ORDER BY qui s'exécute en mode vulnérable mais est rejetée par la liste blanche en mode sécurisé.",
                'hint' => "Essayez une expression conditionnelle comme (CASE WHEN (1=1) THEN price ELSE name END).",
                'input_label' => 'Payload pour sort',
                'placeholder' => 'Ex: (CASE WHEN (1=1) THEN price ELSE name END)',
                'explanation' => "PDO ne pouvant pas lier des identifiants SQL (noms de colonnes), seule une liste blanche stricte côté serveur empêche l'injection dans ORDER BY.",
                'validator' => static function (array $sub): array {
                    $payload = (string) ($sub['payload'] ?? '');
                    $res = ScenarioRunner::execute('order_by', 'vulnerable', ['sort' => $payload, 'direction' => 'ASC'], false);
                    $sec = ScenarioRunner::execute('order_by', 'secure', ['sort' => $payload, 'direction' => 'ASC'], false);
                    $ok = $res['http_status'] === 200 && $res['exploited'] === true && $sec['http_status'] === 400;
                    return [
                        'solved' => $ok,
                        'feedback' => $ok
                            ? 'Validé ! Expression acceptée en mode vulnérable et bloquée par la liste blanche en sécurisé.'
                            : "L'expression n'a pas altéré le tri en mode vulnérable ou correspond à une colonne autorisée.",
                    ];
                },
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function loadProgress(): array
    {
        try {
            $rows = Database::secure()->query('SELECT challenge_id, solved, attempts, solved_at FROM challenge_progress')->fetchAll();
            $map = [];
            foreach ($rows as $row) {
                $map[(string) $row['challenge_id']] = [
                    'solved' => (bool) $row['solved'],
                    'attempts' => (int) $row['attempts'],
                    'solved_at' => $row['solved_at'],
                ];
            }
            return $map;
        } catch (PDOException $e) {
            Security::logTechnicalError('challenge_load', $e);
            return [];
        }
    }

    private static function saveAttempt(string $challengeId, bool $solved): void
    {
        try {
            $stmt = Database::secure()->prepare(
                'INSERT INTO challenge_progress (challenge_id, solved, attempts, solved_at)
                 VALUES (:id, :solved, 1, :solved_at)
                 ON DUPLICATE KEY UPDATE
                    attempts = attempts + 1,
                    solved = GREATEST(solved, VALUES(solved)),
                    solved_at = IF(VALUES(solved) = 1 AND solved_at IS NULL, VALUES(solved_at), solved_at)'
            );
            $stmt->execute([
                'id' => $challengeId,
                'solved' => $solved ? 1 : 0,
                'solved_at' => $solved ? gmdate('Y-m-d H:i:s') : null,
            ]);
        } catch (PDOException $e) {
            Security::logTechnicalError('challenge_save', $e);
        }
    }
}
