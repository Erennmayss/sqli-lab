<?php

declare(strict_types=1);

namespace App;

use PDOException;

/**
 * Réinitialisation contrôlée des données fictives via le compte sqli_secure.
 */
final class LabResetter
{
    /**
     * @return array<string, mixed>
     */
    public static function reset(bool $clearHistory = false): array
    {
        $pdo = Database::secure();

        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            $pdo->beginTransaction();

            $tablesToReset = ['products', 'categories', 'students', 'users_vuln', 'users_secure'];
            if ($clearHistory) {
                $tablesToReset[] = 'audit_logs';
                $tablesToReset[] = 'test_runs';
                $tablesToReset[] = 'challenge_progress';
            }

            foreach ($tablesToReset as $table) {
                $pdo->exec("DELETE FROM `{$table}`");
            }

            // Réinsertion déterministe des données fictives
            $catStmt = $pdo->prepare('INSERT INTO categories (id, name, description) VALUES (?, ?, ?)');
            foreach ([
                [1, 'Matériel Sécurité', 'Stations de travail et clés matérielles de laboratoire'],
                [2, 'Réseau & Audit', "Équipements d'analyse et sondes réseau locales"],
                [3, 'Périphériques', "Accessoires de laboratoire et postes d'ingénierie"],
            ] as $row) {
                $catStmt->execute($row);
            }

            $stuStmt = $pdo->prepare('INSERT INTO students (id, name, email, department, gpa) VALUES (?, ?, ?, ?, ?)');
            foreach ([
                [1, 'Ahmed Benali', 'ahmed@example.test', 'Cybersecurity', 16.40],
                [2, 'Sara Mansouri', 'sara@example.test', 'Software Engineering', 17.20],
                [3, 'Yacine Bouziane', 'yacine@example.test', 'Cybersecurity', 15.80],
                [4, 'Lina Khelifi', 'lina@example.test', 'Network Security', 16.90],
                [5, 'Mehdi Cherif', 'mehdi@example.test', 'Cloud & DevSecOps', 15.10],
            ] as $row) {
                $stuStmt->execute($row);
            }

            $prodStmt = $pdo->prepare('INSERT INTO products (id, category_id, name, price, stock, sku) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ([
                [1, 1, 'Laptop Pro', 185000.00, 12, 'LAB-SEC-001'],
                [2, 1, 'Clé FIDO2 Lab', 8500.00, 40, 'LAB-SEC-002'],
                [3, 2, 'Sonde Réseau Tap', 42000.00, 8, 'LAB-NET-003'],
                [4, 2, 'Pare-feu Éducatif', 96000.00, 5, 'LAB-NET-004'],
                [5, 3, 'Clavier Mécanique', 14500.00, 22, 'LAB-PER-005'],
                [6, 3, 'Souris Optique', 4800.00, 35, 'LAB-PER-006'],
            ] as $row) {
                $prodStmt->execute($row);
            }

            $vulnUserStmt = $pdo->prepare('INSERT INTO users_vuln (id, username, password, role, email) VALUES (?, ?, ?, ?, ?)');
            $secUserStmt = $pdo->prepare('INSERT INTO users_secure (id, username, password_hash, role, email) VALUES (?, ?, ?, ?, ?)');
            foreach ([
                [1, 'admin', 'AdminLab2026!', 'lab_admin', 'admin@example.test'],
                [2, 'sara', 'SaraLab2026!', 'student', 'sara@example.test'],
                [3, 'guest', 'GuestLab2026!', 'observer', 'guest@example.test'],
            ] as [$id, $username, $plain, $role, $email]) {
                $vulnUserStmt->execute([$id, $username, $plain, $role, $email]);
                $secUserStmt->execute([$id, $username, password_hash($plain, PASSWORD_BCRYPT), $role, $email]);
            }

            $pdo->commit();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

            return [
                'ok' => true,
                'history_cleared' => $clearHistory,
                'counts' => [
                    'categories' => 3,
                    'students' => 5,
                    'products' => 6,
                    'users_vuln' => 3,
                    'users_secure' => 3,
                ],
                'reset_at' => gmdate('c'),
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (\Throwable) {
            }
            Security::logTechnicalError('lab_reset', $e);
            throw $e;
        }
    }
}
