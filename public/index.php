<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\AuditLogger;
use App\ChallengeManager;
use App\Database;
use App\Layout;
use App\ScenarioCatalog;
use App\Security;

$health = Database::healthCheck();
$stats = AuditLogger::stats();
$challenges = ChallengeManager::summary();
$scenarios = ScenarioCatalog::all();

Layout::renderHeader('Dashboard de cybersécurité', 'dashboard', 'dashboard');
?>
<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-label">Scénarios SQLi actifs</div>
        <div class="kpi-value text-cyan"><?= count($scenarios) ?></div>
        <div class="kpi-foot">7 vecteurs obligatoires exécutables</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Tests exécutés (réels)</div>
        <div class="kpi-value" id="kpi-total-runs"><?= (int) $stats['total_runs'] ?></div>
        <div class="kpi-foot">Vuln : <?= (int) $stats['vulnerable_runs'] ?> · Sécurisés : <?= (int) $stats['secure_runs'] ?></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">SQLi observées / Bloquées</div>
        <div class="kpi-value">
            <span class="text-rose"><?= (int) $stats['exploited_count'] ?></span>
            <span class="muted">/</span>
            <span class="text-emerald"><?= (int) $stats['blocked_count'] ?></span>
        </div>
        <div class="kpi-foot">Latence moyenne : <?= number_format((float) $stats['avg_duration_ms'], 2) ?> ms</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Environnement Docker & DB</div>
        <div class="kpi-value <?= $health['status'] === 'healthy' ? 'text-emerald' : 'text-rose' ?>" id="kpi-docker-status">
            <?= $health['status'] === 'healthy' ? 'OPÉRATIONNEL' : 'DÉGRADÉ' ?>
        </div>
        <div class="kpi-foot">
            Isolation privilèges : <?= $health['privilege_isolated'] ? 'Vérifiée' : 'À vérifier' ?>
        </div>
    </article>
</section>

<section class="grid-2">
    <div class="panel">
        <div class="panel-header">
            <h2>État en temps réel de l'infrastructure</h2>
            <button type="button" class="btn btn-ghost btn-sm" id="btn-refresh-health">Actualiser</button>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Composant / Profil PDO</th>
                        <th>État</th>
                        <th>Compte MySQL</th>
                        <th>Détail</th>
                    </tr>
                </thead>
                <tbody id="health-profiles-body">
                    <?php foreach ($health['profiles'] as $profile => $info): ?>
                        <tr>
                            <td><code><?= Security::e($profile) ?></code></td>
                            <td>
                                <span class="badge <?= !empty($info['connected']) ? 'badge-sec' : 'badge-vuln' ?>">
                                    <?= !empty($info['connected']) ? 'Connecté' : 'Hors ligne' ?>
                                </span>
                            </td>
                            <td><code><?= Security::e($info['mysql_user'] ?? 'N/A') ?></code></td>
                            <td class="muted"><?= Security::e($info['mysql_version'] ?? 'Indisponible') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="pill-metrics">
            <span>PHP <?= Security::e(PHP_VERSION) ?></span>
            <span>Port lié à <code>127.0.0.1</code></span>
            <span>Moindre privilège : <?= $health['privilege_isolated'] ? 'Actif' : 'Inactif' ?></span>
            <span>Défis résolus : <?= (int) $challenges['solved_count'] ?>/<?= (int) $challenges['total_challenges'] ?></span>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header">
            <h2>Dernière campagne & outils avancés</h2>
            <a href="/tests.php" class="btn btn-primary btn-sm">Lancer les tests</a>
        </div>
        <?php if ($stats['latest_regression'] !== null): ?>
            <div class="callout callout-sec">
                <strong>Dernière campagne :</strong>
                <code><?= Security::e($stats['latest_regression']['run_group']) ?></code> —
                <?= (int) $stats['latest_regression']['passed'] ?>/<?= (int) $stats['latest_regression']['total'] ?> assertions réussies
                (<?= Security::e($stats['latest_regression']['created_at']) ?>).
            </div>
        <?php else: ?>
            <div class="callout">
                Aucune campagne de régression enregistrée pour l'instant. Exécutez la suite pour alimenter la matrice de validation et le rapport PDF.
            </div>
        <?php endif; ?>
        <div class="quick-tools">
            <a class="tool-tile" href="/observatory.php">
                <strong>Brute Force Blind Booléenne</strong>
                <span>Extraction caractère par caractère via l'oracle booléen (linéaire ou dichotomie)</span>
            </a>
            <a class="tool-tile" href="/audit.php">
                <strong>Rapport d'audit & PDF</strong>
                <span>Historique MySQL filtrable et export PDF natif téléchargeable</span>
            </a>
            <a class="tool-tile" href="/challenges.php">
                <strong>Mode Challenge (<?= (int) $challenges['points'] ?>/<?= (int) $challenges['max_points'] ?> pts)</strong>
                <span>7 défis pratiques validés en direct contre le moteur du laboratoire</span>
            </a>
        </div>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>Catalogue des 7 scénarios SQLi</h2>
        <span class="muted small">Chaque scénario dispose d'un banc d'essai vulnérable, sécurisé et Attack vs Defense</span>
    </div>
    <div class="scenario-cards">
        <?php foreach ($scenarios as $sc): ?>
            <a class="scenario-card" href="/scenarios/<?= Security::e($sc['id']) ?>.php">
                <div class="scenario-card-top">
                    <span class="tag tag-cyan">Scénario <?= (int) $sc['number'] ?></span>
                    <span class="tag tag-violet"><?= Security::e($sc['tp_activity']) ?></span>
                </div>
                <h3><?= Security::e($sc['title']) ?></h3>
                <p><?= Security::e($sc['description']) ?></p>
                <div class="scenario-card-foot">
                    <code><?= Security::e($sc['virtual_endpoint']) ?></code>
                    <span class="link-arrow">Ouvrir →</span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php
Layout::renderFooter();
