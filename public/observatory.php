<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Layout;

Layout::renderHeader('Blind SQLi Observatory', 'observatory', 'observatory');
?>
<section class="panel scenario-hero">
    <div class="hero-meta-row">
        <span class="tag tag-cyan">Activités 7 & 8</span>
        <span class="tag tag-violet">Inférence aveugle & canal temporel</span>
    </div>
    <p class="hero-desc">
        Comparez en conditions réelles les réponses booléennes (oracle VRAI / FAUX sans fuite de données) et mesurez à plusieurs reprises
        les temps d'exécution SQL lors d'injections <code>SLEEP(1)</code> plafonnées au laboratoire.
    </p>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>1. Observateur booléen comparatif (Vulnérable vs Sécurisé)</h2>
        <button type="button" class="btn btn-primary" id="btn-run-bool-matrix">Exécuter la matrice booléenne (6 sondes)</button>
    </div>
    <p class="muted small">Envoie 6 sondes réelles à <code>/api/observatory.php</code> et compare l'oracle booléen entre l'implémentation concaténée et la requête préparée PDO.</p>
    <div id="bool-matrix-box" class="table-wrap">
        <div class="empty-state">Cliquez sur « Exécuter la matrice booléenne » pour observer les réponses réelles de MySQL.</div>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>2. Chronomètre & graphique des temps de réponse (Blind Temporelle)</h2>
        <div class="inline-controls">
            <label for="bench-runs" class="muted small">Répétitions par série :</label>
            <select id="bench-runs" class="select-input">
                <option value="3" selected>3 mesures</option>
                <option value="4">4 mesures</option>
                <option value="5">5 mesures</option>
            </select>
            <button type="button" class="btn btn-primary" id="btn-run-time-bench">Lancer les mesures réelles</button>
        </div>
    </div>
    <div class="callout">
        <strong>Précaution méthodologique :</strong> toutes les durées affichées ci-dessous sont des <em>mesures réelles</em> chronométrées côté serveur (<code>hrtime()</code>)
        sur le conteneur MySQL local, répétées plusieurs fois pour limiter l'effet de gigue CPU/réseau. Aucune donnée illustrative ou simulée n'est tracée.
    </div>
    <div class="chart-wrap">
        <canvas id="time-chart" width="880" height="300" aria-label="Graphique des temps de réponse mesurés"></canvas>
    </div>
    <div id="time-bench-summary" class="table-wrap">
        <div class="empty-state">Lancez le chronomètre pour tracer les temps minimum, moyen et maximum de chaque série.</div>
    </div>
</section>
<?php
Layout::renderFooter();
