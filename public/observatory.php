<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Layout;

Layout::renderHeader('Brute Force Blind Booléenne', 'observatory', 'observatory');
?>
<section class="panel scenario-hero">
    <div class="hero-meta-row">
        <span class="tag tag-cyan">Activité 7 · Blind Booléenne</span>
        <span class="tag tag-violet">Extraction automatisée par force brute</span>
    </div>
    <p class="hero-desc">
        Exploite l'oracle binaire du scénario Blind Booléenne (<code>Produit trouvé</code> / <code>Produit introuvable</code>)
        pour deviner d'abord la longueur d'une donnée secrète, puis extraire chaque caractère via <code>ASCII(SUBSTRING(...))</code>.
        Comparez l'attaque en mode <strong>Vulnérable</strong> et son blocage immédiat en mode <strong>Sécurisé (PDO)</strong>.
    </p>
</section>

<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-label">Statut de l'attaque</div>
        <div class="kpi-value text-cyan" id="bf-kpi-status">Prêt</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Requêtes envoyées</div>
        <div class="kpi-value" id="bf-kpi-requests">0</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Longueur détectée</div>
        <div class="kpi-value text-violet" id="bf-kpi-length">—</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-label">Durée écoulée</div>
        <div class="kpi-value text-emerald" id="bf-kpi-time">0.00 s</div>
    </article>
</section>

<section class="grid-2">
    <div class="panel">
        <div class="panel-header">
            <h2>Configuration de l'attaque</h2>
            <span class="tag tag-mono">Oracle : /api/observatory.php</span>
        </div>

        <form id="bf-form" class="stack-form">
            <div class="field-group">
                <label for="bf-target">Donnée cible à extraire</label>
                <select id="bf-target" class="select-input">
                    <option value="db_name">Nom de la base : DATABASE()</option>
                    <option value="admin_pass" selected>Mot de passe admin (table users_vuln)</option>
                    <option value="sara_pass">Mot de passe sara (table users_vuln)</option>
                    <option value="student_email">Email du 1er étudiant (table students)</option>
                    <option value="protected_users_secure">Table protégée users_secure (moindre privilège)</option>
                </select>
            </div>

            <div class="field-group">
                <label for="bf-algorithm">Stratégie d'énumération</label>
                <select id="bf-algorithm" class="select-input">
                    <option value="linear" selected>Brute force séquentiel (test caractère par caractère)</option>
                    <option value="binary">Recherche dichotomique ASCII (O(log N) · ~7 req/car.)</option>
                </select>
            </div>

            <div class="field-group">
                <label for="bf-mode">Implémentation ciblée</label>
                <select id="bf-mode" class="select-input">
                    <option value="vulnerable" selected>Mode Vulnérable (concaténation PDO::query)</option>
                    <option value="secure">Mode Sécurisé (requête préparée PDO)</option>
                </select>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary" id="btn-bf-start">Lancer le brute force</button>
                <button type="button" class="btn btn-danger" id="btn-bf-stop" disabled>Arrêter</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="panel-header">
            <h2>Extraction en temps réel</h2>
            <span class="tag tag-mono" id="bf-progress-badge">0 / 0 caractères</span>
        </div>

        <div class="bf-progress-track" aria-label="Progression de l'extraction">
            <div class="bf-progress-fill" id="bf-progress-bar" style="width: 0%"></div>
        </div>

        <div class="bf-result-label muted small">Valeur reconstruite :</div>
        <div class="bf-secret-display" id="bf-secret-output">En attente de lancement...</div>

        <div class="bf-result-label muted small">Sonde SQL actuellement testée :</div>
        <div class="code-viewer small" id="bf-current-payload">
            <span class="muted">Aucune sonde envoyée.</span>
        </div>

        <div id="bf-verdict-box" class="feedback-inline"></div>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <h2>Journal des sondes booléennes</h2>
        <span class="tag tag-mono" id="bf-log-count">0 sonde</span>
    </div>
    <p class="muted small">Affiche les tests de longueur et les correspondances / étapes réelles renvoyées par MySQL.</p>
    <div id="bf-log-box" class="table-wrap">
        <div class="empty-state">Lancez le brute force pour observer chaque requête envoyée à l'oracle booléen.</div>
    </div>
</section>
<?php
Layout::renderFooter();
