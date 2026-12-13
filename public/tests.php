<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Layout;

Layout::renderHeader('Security Regression Tests', 'tests', 'tests');
?>
<section class="panel scenario-hero">
    <div class="hero-meta-row">
        <span class="tag tag-cyan">Matrice de validation</span>
        <span class="tag tag-violet">12 assertions fonctionnelles & sécurité</span>
    </div>
    <p class="hero-desc">
        Exécute automatiquement la suite de tests reproductibles contre les implémentations vulnérables et sécurisées,
        vérifie le moindre privilège MySQL, le hachage bcrypt et la protection CSRF, puis enregistre la campagne dans MySQL.
    </p>
    <div class="form-actions">
        <button type="button" class="btn btn-primary" id="btn-run-regression">Exécuter toute la suite de tests</button>
        <a href="/api/report_pdf.php" class="btn btn-ghost">Télécharger le rapport PDF</a>
    </div>
</section>

<section class="kpi-grid" id="tests-kpi-grid">
    <article class="kpi-card">
        <div class="kpi-label">Assertions totales</div>
        <div class="kpi-value" id="test-kpi-total">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Tests réussis</div>
        <div class="kpi-value text-emerald" id="test-kpi-passed">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Tests échoués</div>
        <div class="kpi-value text-rose" id="test-kpi-failed">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Taux de conformité</div>
        <div class="kpi-value text-cyan" id="test-kpi-rate">—</div>
    </article>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>Résultats détaillés de la campagne</h2>
        <span class="tag tag-mono" id="test-run-group">Chargement...</span>
    </div>
    <div id="tests-results-box" class="table-wrap">
        <div class="empty-state">Chargement de la dernière campagne de tests...</div>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>Historique des campagnes effectuées</h2>
        <span class="tag tag-cyan" id="test-history-count">0 campagne</span>
    </div>
    <p class="muted small">Sélectionnez une campagne passée pour afficher ses résultats détaillés et comparer les exécutions.</p>
    <div id="tests-history-box" class="table-wrap">
        <div class="empty-state">Chargement de l'historique des campagnes...</div>
    </div>
</section>
<?php
Layout::renderFooter();
