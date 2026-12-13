<?php

declare(strict_types=1);

namespace App;

/**
 * Gabarit HTML5 partagé (sidebar responsive, en-tête, jeton CSRF et pages scénarios).
 */
final class Layout
{
    public static function renderHeader(string $title, string $activeNav, string $pageScriptType = ''): void
    {
        Security::startSession();
        $csrf = Security::csrfToken();
        $scenarios = ScenarioCatalog::all();

        ?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="U1FMaS1MQUI=">
    <meta name="csrf-token" content="<?= Security::e($csrf) ?>">
    <title><?= Security::e($title) ?> — SQLi-LAB</title>
    <link rel="stylesheet" href="/assets/style.css?v=4">
    <script src="/assets/theme.js" defer></script>
</head>
<body data-page="<?= Security::e($pageScriptType) ?>" data-active="<?= Security::e($activeNav) ?>">
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Navigation principale">
        <a class="brand" href="/index.php" aria-label="SQLi-LAB, accueil">
            <div class="brand-mark" aria-hidden="true">SQL</div>
            <div>
                <div class="brand-title">SQLi-LAB</div>
                <div class="brand-sub">Laboratoire isolé · 127.0.0.1</div>
            </div>
        </a>

        <div class="nav-group">
            <div class="nav-label">7 Scénarios SQLi</div>
            <?php foreach ($scenarios as $sc): ?>
                <?php $key = 'scenario_' . $sc['id']; ?>
                <a class="nav-link <?= $activeNav === $key ? 'is-active' : '' ?>" href="/scenarios/<?= Security::e($sc['id']) ?>.php">
                    <span><?= (int) $sc['number'] ?>. <?= Security::e($sc['short_title']) ?></span>
                    <span class="nav-pill nav-pill-num">S<?= (int) $sc['number'] ?></span>
                </a>
            <?php endforeach; ?>
            <a class="nav-link <?= $activeNav === 'audit' ? 'is-active' : '' ?>" href="/audit.php"><span>Historique des tests</span><span class="nav-pill">LOG</span></a>
            <a class="nav-link <?= $activeNav === 'observatory' ? 'is-active' : '' ?>" href="/observatory.php"><span>Observatoire Blind</span><span class="nav-pill">BLIND</span></a>
            <a class="nav-link <?= $activeNav === 'challenges' ? 'is-active' : '' ?>" href="/challenges.php"><span>Mode Challenge</span><span class="nav-pill">CTF</span></a>
            <a class="nav-link <?= $activeNav === 'tests' ? 'is-active' : '' ?>" href="/tests.php"><span>Tests de régression</span><span class="nav-pill">QA</span></a>
        </div>

        <div class="sidebar-footer">
            <div class="env-chip" id="sidebar-health-chip">
                <span class="status-dot" id="sidebar-health-dot"></span>
                <span id="sidebar-health-text">Vérification Docker...</span>
            </div>
            <button type="button" class="btn btn-reset" id="btn-open-reset">
                Réinitialiser le Lab
            </button>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebar-backdrop"></div>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="btn-menu" id="btn-toggle-menu" aria-label="Ouvrir le menu">☰</button>
                <div>
                    <h1 class="page-title"><?= Security::e($title) ?></h1>
                    <p class="page-subtitle">Environnement pédagogique local · PHP 8.3 / PDO / MySQL 8</p>
                </div>
            </div>
            <div class="topbar-actions">
                <span class="isolation-badge" title="Accès restreint à 127.0.0.1 avec données fictives">ISOLEMENT LOCAL ACTIF</span>
                <button type="button" class="btn btn-ghost btn-sm" id="btn-theme-toggle" aria-label="Changer de thème">Mode clair</button>
                <a href="/api/report_pdf.php" class="btn btn-ghost btn-sm">Exporter PDF</a>
            </div>
        </header>

        <main class="content">
        <?php
    }

    public static function renderFooter(): void
    {
        ?>
        </main>
    </div>
</div>

<div class="modal-overlay is-hidden" id="reset-modal" role="dialog" aria-modal="true" aria-labelledby="reset-modal-title">
    <div class="modal-card">
        <h2 id="reset-modal-title">Réinitialiser les données du laboratoire</h2>
        <p class="muted">Cette action restaure les données fictives initiales avec le compte applicatif sécurisé à privilèges limités.</p>
        <label class="checkbox-row">
            <input type="checkbox" id="reset-clear-history">
            <span>Effacer également l'historique d'audit, les campagnes de tests et la progression des défis</span>
        </label>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" id="btn-cancel-reset">Annuler</button>
            <button type="button" class="btn btn-danger" id="btn-confirm-reset">Confirmer la réinitialisation</button>
        </div>
        <div class="feedback-inline" id="reset-feedback"></div>
    </div>
</div>

<script src="/assets/app.js?v=5"></script>
</body>
</html>
        <?php
    }

    public static function renderScenarioPage(string $scenarioId): void
    {
        $meta = ScenarioCatalog::get($scenarioId);
        if ($meta === null) {
            http_response_code(404);
            exit('Scénario introuvable');
        }

        self::renderHeader((int) $meta['number'] . '. ' . (string) $meta['title'], 'scenario_' . $scenarioId, 'scenario');
        $payloadJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        ?>
        <div id="scenario-root" data-scenario="<?= Security::e($scenarioId) ?>" data-meta="<?= Security::e($payloadJson) ?>">
            <section class="panel scenario-hero">
                <div class="hero-meta-row">
                    <span class="tag tag-cyan">Scénario <?= (int) $meta['number'] ?>/7</span>
                    <span class="tag tag-violet"><?= Security::e($meta['tp_activity']) ?></span>
                    <span class="tag tag-warn">Criticité : <?= Security::e($meta['severity']) ?></span>
                    <span class="tag tag-mono">Table : <?= Security::e($meta['target_table']) ?></span>
                </div>
                <p class="hero-desc"><?= Security::e($meta['description']) ?></p>
                <div class="endpoint-strip">
                    <div><span class="muted">Point d'entrée JSON :</span> <code><?= Security::e($meta['entry_point']) ?></code></div>
                    <div><span class="muted">Vecteur simulé :</span> <code><?= Security::e($meta['virtual_endpoint']) ?></code></div>
                </div>
            </section>

            <section class="grid-2">
                <div class="panel">
                    <div class="panel-header">
                        <h2>Banc d'essai interactif</h2>
                        <div class="mode-switch" role="group" aria-label="Mode d'exécution">
                            <button type="button" class="mode-btn is-active" data-mode="vulnerable">Vulnérable</button>
                            <button type="button" class="mode-btn" data-mode="secure">Sécurisé</button>
                            <button type="button" class="mode-btn mode-btn-compare" data-mode="compare">Attack vs Defense</button>
                        </div>
                    </div>

                    <form id="scenario-form" class="stack-form">
                        <?php foreach ($meta['fields'] as $field): ?>
                            <div class="field-group">
                                <label for="field-<?= Security::e($field['name']) ?>"><?= Security::e($field['label']) ?></label>
                                <input
                                    id="field-<?= Security::e($field['name']) ?>"
                                    name="<?= Security::e($field['name']) ?>"
                                    type="<?= Security::e($field['type']) ?>"
                                    value="<?= Security::e($field['default']) ?>"
                                    placeholder="<?= Security::e($field['placeholder']) ?>"
                                    autocomplete="off"
                                >
                            </div>
                        <?php endforeach; ?>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary" id="btn-run-scenario">Exécuter la requête</button>
                            <button type="button" class="btn btn-ghost" id="btn-run-compare">Comparer Vulnérable vs Sécurisé</button>
                        </div>
                    </form>

                    <div class="examples-box">
                        <div class="examples-title">Exemples de tests rapides (1 clic)</div>
                        <div class="examples-list" id="scenario-examples">
                            <?php foreach ($meta['examples'] as $idx => $ex): ?>
                                <button
                                    type="button"
                                    class="example-chip <?= $ex['kind'] === 'attack' ? 'chip-attack' : 'chip-normal' ?>"
                                    data-example-index="<?= (int) $idx ?>"
                                >
                                    <?= Security::e($ex['label']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-header">
                        <h2>SQL Query Visualizer</h2>
                        <span class="tag tag-mono" id="qv-driver-badge">En attente d'exécution</span>
                    </div>
                    <p class="muted small">Distinction visuelle entre structure SQL, entrée utilisateur injectée et paramètres liés PDO.</p>
                    <div class="query-legend">
                        <span><i class="swatch sw-kw"></i> Mot-clé SQL</span>
                        <span><i class="swatch sw-struct"></i> Structure</span>
                        <span><i class="swatch sw-user"></i> Entrée utilisateur (concaténée)</span>
                        <span><i class="swatch sw-param"></i> Paramètre PDO / Liste blanche</span>
                    </div>
                    <div class="code-viewer" id="query-visualizer-box">
                        <span class="muted">Lancez un test pour inspecter la requête générée en temps réel.</span>
                    </div>
                    <div id="bound-params-box" class="bound-params is-hidden"></div>
                </div>
            </section>

            <section class="panel" id="results-panel">
                <div class="panel-header">
                    <h2>Résultats observés</h2>
                    <span class="tag tag-mono" id="result-meta-badge">Aucun test lancé</span>
                </div>
                <div id="scenario-results-box">
                    <div class="empty-state">Soumettez le formulaire ou cliquez sur un exemple pour observer le comportement réel de MySQL.</div>
                </div>
            </section>

            <section class="panel" id="scenario-history-panel">
                <div class="panel-header">
                    <h2>Historique des tests sur ce scénario</h2>
                    <a class="btn btn-ghost btn-sm" href="/audit.php?scenario=<?= Security::e($scenarioId) ?>">Voir tout l'historique</a>
                </div>
                <div id="scenario-history-box" class="table-wrap">
                    <div class="empty-state">Chargement de l'historique...</div>
                </div>
            </section>

            <section class="grid-2">
                <div class="panel">
                    <div class="panel-header">
                        <h2>Code PHP comparé</h2>
                    </div>
                    <div class="code-compare">
                        <div>
                            <div class="code-label label-vuln">Implémentation vulnérable</div>
                            <pre class="code-block"><code><?= Security::e($meta['vulnerable_code']) ?></code></pre>
                        </div>
                        <div>
                            <div class="code-label label-sec">Implémentation sécurisée</div>
                            <pre class="code-block"><code><?= Security::e($meta['secure_code']) ?></code></pre>
                        </div>
                    </div>
                </div>

                <details class="panel disclosure-panel">
                    <summary class="disclosure-summary">
                        <span>Explication de la protection</span>
                        <span class="disclosure-hint">Ouvrir pour lire</span>
                    </summary>
                    <div class="disclosure-content">
                        <p><?= Security::e($meta['protection_explanation']) ?></p>
                        <ul class="takeaways-list">
                            <?php foreach ($meta['key_takeaways'] as $point): ?>
                                <li><?= Security::e($point) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </details>
            </section>
        </div>
        <?php
        self::renderFooter();
    }
}
