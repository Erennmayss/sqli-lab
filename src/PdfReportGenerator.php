<?php

declare(strict_types=1);

namespace App;

/**
 * Générateur PDF 1.4 natif en PHP pur (sans bibliothèque externe) pour le rapport d'audit sécurité.
 */
final class PdfReportGenerator
{
    /** @var array<int, string> */
    private array $pages = [];
    private string $currentStream = '';
    private float $y = 770.0;

    /**
     * @param array<string, mixed> $health
     * @param array<string, mixed> $stats
     * @param array<string, mixed>|null $latestRegression
     * @param array<int, array<string, mixed>> $recentLogs
     */
    public static function generate(array $health, array $stats, ?array $latestRegression, array $recentLogs): string
    {
        $pdf = new self();
        $pdf->startPage();

        // En-tête du rapport
        $pdf->drawRect(40, 748, 515, 58, 0.06, 0.11, 0.20);
        $pdf->text(54, 782, 'F2', 16, 'SQLi-LAB — RAPPORT D\'AUDIT DE SECURITE APPLICATIVE', 0.13, 0.83, 0.93);
        $pdf->text(54, 762, 'F1', 9, 'Genere le ' . gmdate('Y-m-d H:i:s') . ' UTC  |  Environnement Docker local isole (127.0.0.1)', 0.82, 0.86, 0.92);
        $pdf->y = 724.0;

        // Section 1 : Etat de l'environnement
        $pdf->sectionTitle('1. Etat de l\'environnement et isolation MySQL');
        $pdf->line('Statut global : ' . strtoupper((string) ($health['status'] ?? 'inconnu')) . ' | PHP ' . ($health['php_version'] ?? PHP_VERSION));
        $vulnUser = $health['profiles']['vulnerable']['mysql_user'] ?? 'N/A';
        $secUser = $health['profiles']['secure']['mysql_user'] ?? 'N/A';
        $iso = !empty($health['privilege_isolated']) ? 'OUI (acces users_secure refuse a sqli_vuln)' : 'NON VERIFIE';
        $pdf->line("Profils PDO : vulnerable={$vulnUser} | securise={$secUser} | Isolation moindre privilege : {$iso}");
        $pdf->y -= 6;

        // Section 2 : Statistiques reelles des tests executes
        $pdf->sectionTitle('2. Synthese des executions enregistrees');
        $pdf->line(sprintf(
            'Executions totales : %d  |  Mode vulnerable : %d  |  Mode securise : %d',
            (int) ($stats['total_runs'] ?? 0),
            (int) ($stats['vulnerable_runs'] ?? 0),
            (int) ($stats['secure_runs'] ?? 0)
        ));
        $pdf->line(sprintf(
            'Exploitations observees : %d  |  Controles securises valides : %d  |  Duree moyenne : %.2f ms',
            (int) ($stats['exploited_count'] ?? 0),
            (int) ($stats['blocked_count'] ?? 0),
            (float) ($stats['avg_duration_ms'] ?? 0)
        ));
        $pdf->y -= 6;

        // Section 3 : Derniere campagne de tests de regression
        $pdf->sectionTitle('3. Tests de regression securite (Matrice de validation)');
        if ($latestRegression !== null) {
            $pdf->line(sprintf(
                'Campagne %s (%s) : %d / %d reussis (%.1f%%) en %.2f ms',
                (string) $latestRegression['run_group'],
                (string) $latestRegression['created_at'],
                (int) $latestRegression['passed'],
                (int) $latestRegression['total'],
                (float) $latestRegression['pass_rate'],
                (float) $latestRegression['total_duration_ms']
            ));
            foreach ($latestRegression['results'] as $r) {
                $status = $r['passed'] ? '[PASS]' : '[FAIL]';
                $pdf->monoLine(sprintf('%s %-13s | HTTP %-3d | %6.1fms | %s', $status, $r['scenario'], $r['http_status'], $r['duration_ms'], $r['test_name']));
            }
        } else {
            $pdf->line('Aucune campagne de tests de regression enregistree pour le moment.');
        }
        $pdf->y -= 6;

        // Section 4 : Historique recent des executions
        $pdf->sectionTitle('4. Journal recent des tests (20 dernieres entrees)');
        if ($recentLogs === []) {
            $pdf->line('Aucun test execute dans audit_logs.');
        } else {
            foreach (array_slice($recentLogs, 0, 20) as $log) {
                $flag = !empty($log['vulnerable_exploited']) ? 'SQLI' : 'SAFE';
                $pdf->monoLine(sprintf(
                    '%s | %-13s | %-10s | HTTP %-3d | %-4s | %s',
                    substr((string) $log['created_at'], 5, 14),
                    (string) $log['scenario'],
                    (string) $log['mode'],
                    (int) $log['http_status'],
                    $flag,
                    self::truncate((string) $log['payload_preview'], 36)
                ));
            }
        }

        return $pdf->compile();
    }

    private function startPage(): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
        }
        $this->currentStream = '';
        $this->y = 775.0;
    }

    private function ensureSpace(float $needed): void
    {
        if ($this->y - $needed < 50.0) {
            $this->startPage();
        }
    }

    private function sectionTitle(string $title): void
    {
        $this->ensureSpace(26.0);
        $this->text(40, $this->y, 'F2', 11, $title, 0.42, 0.25, 0.78);
        $this->y -= 5.0;
        $this->currentStream .= sprintf("0.82 0.85 0.90 RG 0.7 w 40 %.2f m 555 %.2f l S\n", $this->y, $this->y);
        $this->y -= 14.0;
    }

    private function line(string $text): void
    {
        foreach ($this->wrapText($text, 92) as $chunk) {
            $this->ensureSpace(14.0);
            $this->text(44, $this->y, 'F1', 9.5, $chunk, 0.12, 0.16, 0.24);
            $this->y -= 13.0;
        }
    }

    private function monoLine(string $text): void
    {
        foreach ($this->wrapText($text, 95) as $chunk) {
            $this->ensureSpace(12.0);
            $this->text(44, $this->y, 'F3', 8.0, $chunk, 0.18, 0.22, 0.30);
            $this->y -= 11.5;
        }
    }

    private function drawRect(float $x, float $y, float $w, float $h, float $r, float $g, float $b): void
    {
        $this->currentStream .= sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f\n", $r, $g, $b, $x, $y, $w, $h);
    }

    private function text(float $x, float $y, string $font, float $size, string $str, float $r, float $g, float $b): void
    {
        $escaped = $this->encodePdfText($str);
        $this->currentStream .= sprintf("BT /%s %.2f Tf %.3f %.3f %.3f rg 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n", $font, $size, $r, $g, $b, $x, $y, $escaped);
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, int $maxLen): array
    {
        $clean = str_replace(["\r", "\n"], ' ', $text);
        if (mb_strlen($clean) <= $maxLen) {
            return [$clean];
        }
        return explode("\n", wordwrap($clean, $maxLen, "\n", true));
    }

    private static function truncate(string $text, int $len): string
    {
        $clean = str_replace(["\r", "\n"], ' ', $text);
        return mb_strlen($clean) > $len ? mb_substr($clean, 0, $len - 3) . '...' : $clean;
    }

    private function encodePdfText(string $text): string
    {
        // Convertir UTF-8 vers Windows-1252 pour les polices PDF Type1 WinAnsiEncoding
        $win = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($win === false) {
            $win = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $win);
    }

    private function compile(): string
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
        }

        $objects = [];
        // 1: Catalog, 2: Pages, 3..5: Fonts
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>";

        $pageRefs = [];
        $nextId = 6;
        foreach ($this->pages as $stream) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents {$contentId} 0 R >>";
            $pageRefs[] = "{$pageId} 0 R";
        }

        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageRefs) . "] /Count " . count($pageRefs) . " >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
        return $pdf;
    }
}
