<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Layout;
use App\ScenarioCatalog;
use App\Security;

$scenarios = ScenarioCatalog::all();

Layout::renderHeader('Security Audit Report', 'audit', 'audit');
?>
<section class="panel scenario-hero">
    <div class="hero-meta-row">
        <span class="tag tag-cyan">Journalisation MySQL</span>
        <span class="tag tag-violet">Génération PDF native PHP</span>
    </div>
    <p class="hero-desc">
        Consultez l'historique réel des tests exécutés dans le laboratoire (filtrable par scénario et mode) et générez un rapport PDF d'audit sécurité téléchargeable.
    </p>
    <div class="form-actions">
        <a href="/api/report_pdf.php" class="btn btn-primary" id="btn-download-pdf">Télécharger le rapport PDF (.pdf)</a>
        <button type="button" class="btn btn-ghost" id="btn-refresh-audit">Actualiser le journal</button>
    </div>
</section>

<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-label">Total des exécutions</div>
        <div class="kpi-value" id="audit-kpi-total">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Exécutions vulnérables</div>
        <div class="kpi-value text-rose" id="audit-kpi-vuln">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Exécutions sécurisées</div>
        <div class="kpi-value text-emerald" id="audit-kpi-sec">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">SQLi détectées</div>
        <div class="kpi-value text-cyan" id="audit-kpi-exploited">—</div>
    </article>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>Historique des tests exécutés</h2>
        <div class="inline-controls">
            <select id="audit-filter-scenario" class="select-input" aria-label="Filtrer par scénario">
                <option value="all">Tous les scénarios</option>
                <?php foreach ($scenarios as $sc): ?>
                    <option value="<?= Security::e($sc['id']) ?>"><?= Security::e($sc['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="audit-filter-mode" class="select-input" aria-label="Filtrer par mode">
                <option value="all">Tous les modes</option>
                <option value="vulnerable">Vulnérable</option>
                <option value="secure">Sécurisé</option>
            </select>
        </div>
    </div>
    <div id="audit-table-box" class="table-wrap">
        <div class="empty-state">Chargement du journal d'audit...</div>
    </div>
</section>
<?php
Layout::renderFooter();
