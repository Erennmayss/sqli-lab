'use strict';

(() => {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';

    window.addEventListener('sqli-lab-theme-change', () => {
        const chart = window.__sqliTimingChart;
        if (chart) drawTimingChart(chart.canvas, chart.series);
    });

    function esc(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    async function apiGet(url) {
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        return res.json();
    }

    async function apiPost(url, payload) {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken,
            },
            body: JSON.stringify(payload),
        });
        return res.json();
    }

    // Navigation mobile
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const toggleBtn = document.getElementById('btn-toggle-menu');
    if (toggleBtn && sidebar && backdrop) {
        const closeMenu = () => {
            sidebar.classList.remove('is-open');
            backdrop.classList.remove('is-open');
        };
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('is-open');
            backdrop.classList.toggle('is-open');
        });
        backdrop.addEventListener('click', closeMenu);
    }

    // Statut santé sidebar
    async function refreshSidebarHealth() {
        const dot = document.getElementById('sidebar-health-dot');
        const txt = document.getElementById('sidebar-health-text');
        if (!dot || !txt) return null;
        try {
            const data = await apiGet('/api/health.php');
            const healthy = Boolean(data.ok);
            dot.classList.remove('is-ok', 'is-err');
            dot.classList.add(healthy ? 'is-ok' : 'is-err');
            txt.textContent = healthy ? 'Docker & MySQL : OK' : 'Base dégradée';
            return data;
        } catch {
            dot.classList.remove('is-ok');
            dot.classList.add('is-err');
            txt.textContent = 'API inaccessible';
            return null;
        }
    }

    // Modal Reset Lab
    const resetModal = document.getElementById('reset-modal');
    const btnOpenReset = document.getElementById('btn-open-reset');
    const btnCancelReset = document.getElementById('btn-cancel-reset');
    const btnConfirmReset = document.getElementById('btn-confirm-reset');
    const resetClearCb = document.getElementById('reset-clear-history');
    const resetFeedback = document.getElementById('reset-feedback');

    if (resetModal && btnOpenReset && btnCancelReset && btnConfirmReset) {
        btnOpenReset.addEventListener('click', () => {
            resetFeedback.textContent = '';
            resetModal.classList.remove('is-hidden');
        });
        btnCancelReset.addEventListener('click', () => {
            resetModal.classList.add('is-hidden');
        });
        btnConfirmReset.addEventListener('click', async () => {
            btnConfirmReset.disabled = true;
            resetFeedback.textContent = 'Réinitialisation en cours...';
            try {
                const res = await apiPost('/api/reset.php', {
                    clear_history: Boolean(resetClearCb && resetClearCb.checked),
                });
                if (res.ok) {
                    resetFeedback.innerHTML = '<span class="text-emerald">Données fictives restaurées avec succès.</span>';
                    setTimeout(() => window.location.reload(), 650);
                } else {
                    resetFeedback.innerHTML = `<span class="text-rose">${esc(res.error || 'Échec du reset')}</span>`;
                }
            } catch {
                resetFeedback.innerHTML = '<span class="text-rose">Erreur réseau lors du reset.</span>';
            } finally {
                btnConfirmReset.disabled = false;
            }
        });
    }

    // Dashboard refresh
    const btnRefreshHealth = document.getElementById('btn-refresh-health');
    if (btnRefreshHealth) {
        btnRefreshHealth.addEventListener('click', async () => {
            btnRefreshHealth.disabled = true;
            const data = await refreshSidebarHealth();
            if (data && data.stats) {
                const totalRuns = document.getElementById('kpi-total-runs');
                if (totalRuns) totalRuns.textContent = String(data.stats.total_runs);
            }
            if (data && data.health) {
                const kpiDocker = document.getElementById('kpi-docker-status');
                if (kpiDocker) {
                    kpiDocker.textContent = data.health.status === 'healthy' ? 'OPÉRATIONNEL' : 'DÉGRADÉ';
                }
            }
            btnRefreshHealth.disabled = false;
        });
    }

    // Page Scénario
    const scenarioRoot = document.getElementById('scenario-root');
    if (scenarioRoot) {
        initScenarioPage(scenarioRoot);
    }

    function initScenarioPage(root) {
        const scenarioId = root.dataset.scenario || '';
        const meta = JSON.parse(root.dataset.meta || '{}');
        let currentMode = 'vulnerable';

        const form = document.getElementById('scenario-form');
        const modeButtons = root.querySelectorAll('.mode-btn');
        const exampleButtons = root.querySelectorAll('.example-chip');
        const btnCompare = document.getElementById('btn-run-compare');

        modeButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                currentMode = btn.dataset.mode || 'vulnerable';
                modeButtons.forEach((b) => b.classList.toggle('is-active', b === btn));
            });
        });

        exampleButtons.forEach((chip) => {
            chip.addEventListener('click', () => {
                const idx = Number(chip.dataset.exampleIndex);
                const ex = (meta.examples || [])[idx];
                if (!ex || !ex.values) return;
                Object.entries(ex.values).forEach(([k, v]) => {
                    const input = form.querySelector(`[name="${k}"]`);
                    if (input) input.value = String(v);
                });
                executeScenario(currentMode);
            });
        });

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            executeScenario(currentMode);
        });

        if (btnCompare) {
            btnCompare.addEventListener('click', () => {
                currentMode = 'compare';
                modeButtons.forEach((b) => b.classList.toggle('is-active', b.dataset.mode === 'compare'));
                executeScenario('compare');
            });
        }

        loadScenarioHistory();

        async function loadScenarioHistory() {
            const box = document.getElementById('scenario-history-box');
            if (!box || !scenarioId) return;
            try {
                const data = await apiGet(`/api/audit.php?scenario=${encodeURIComponent(scenarioId)}&limit=10`);
                const logs = data.logs || [];
                if (logs.length === 0) {
                    box.innerHTML = '<div class="empty-state">Aucun test exécuté sur ce scénario pour le moment.</div>';
                    return;
                }
                box.innerHTML = buildAuditTableHtml(logs, false);
            } catch {
                box.innerHTML = '<div class="callout callout-vuln">Impossible de charger l\'historique du scénario.</div>';
            }
        }

        async function executeScenario(mode) {
            const btnRun = document.getElementById('btn-run-scenario');
            btnRun.disabled = true;
            if (btnCompare) btnCompare.disabled = true;

            const input = {};
            new FormData(form).forEach((val, key) => {
                input[key] = String(val);
            });

            try {
                const data = await apiPost('/api/scenario.php', {
                    scenario: scenarioId,
                    mode,
                    input,
                });

                if (mode === 'compare' && data.vulnerable && data.secure) {
                    renderVisualizer(data.vulnerable.query_visualizer, data.secure.query_visualizer);
                    renderCompareResults(data);
                } else {
                    renderVisualizer(data.query_visualizer, null);
                    renderSingleResult(data);
                }
                await loadScenarioHistory();
            } catch {
                document.getElementById('scenario-results-box').innerHTML =
                    '<div class="callout callout-vuln">Erreur lors de la communication JSON avec le serveur.</div>';
            } finally {
                btnRun.disabled = false;
                if (btnCompare) btnCompare.disabled = false;
            }
        }

        function renderTokensHtml(tokens) {
            return (tokens || []).map((t) => {
                const cls = {
                    keyword: 'tok-kw',
                    structure: 'tok-struct',
                    user_input: 'tok-user',
                    param: 'tok-param',
                }[t.type] || 'tok-struct';
                return `<span class="${cls}">${esc(t.text)}</span>`;
            }).join('');
        }

        function renderVisualizer(primary, secondary) {
            const box = document.getElementById('query-visualizer-box');
            const badge = document.getElementById('qv-driver-badge');
            const boundBox = document.getElementById('bound-params-box');

            if (!primary) return;

            if (secondary) {
                badge.textContent = 'Comparaison : PDO::query() vs PDO::prepare()';
                box.innerHTML =
                    `<div class="code-label label-vuln">Mode vulnérable (${esc(primary.driver_method)})</div>` +
                    `<div style="margin-bottom:0.75rem">${renderTokensHtml(primary.tokens)}</div>` +
                    `<div class="code-label label-sec">Mode sécurisé (${esc(secondary.driver_method)})</div>` +
                    `<div>${renderTokensHtml(secondary.tokens)}</div>`;
                renderBoundParams(boundBox, secondary.bound_params);
            } else {
                badge.textContent = primary.driver_method || 'PDO';
                box.innerHTML = renderTokensHtml(primary.tokens);
                renderBoundParams(boundBox, primary.bound_params);
            }
        }

        function renderBoundParams(container, params) {
            if (!params || params.length === 0) {
                container.classList.add('is-hidden');
                container.innerHTML = '';
                return;
            }
            container.classList.remove('is-hidden');
            const rows = params.map((p) =>
                `<tr><td><code>${esc(p.name)}</code></td><td><code>${esc(p.value)}</code></td><td><span class="badge badge-sec">${esc(p.pdo_type)}</span></td></tr>`
            ).join('');
            container.innerHTML = `
                <table class="data-table">
                    <thead><tr><th>Paramètre</th><th>Valeur liée (donnée isolée)</th><th>Type / Mécanisme</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            `;
        }

        function renderRowsTable(rows) {
            if (!rows || rows.length === 0) {
                return '<div class="muted small">Aucune ligne retournée.</div>';
            }
            const cols = Object.keys(rows[0]);
            const thead = cols.map((c) => `<th>${esc(c)}</th>`).join('');
            const tbody = rows.map((r) =>
                `<tr>${cols.map((c) => `<td>${esc(r[c])}</td>`).join('')}</tr>`
            ).join('');
            return `<div class="table-wrap"><table class="data-table"><thead><tr>${thead}</tr></thead><tbody>${tbody}</tbody></table></div>`;
        }

        function renderSingleResult(res) {
            const badge = document.getElementById('result-meta-badge');
            const box = document.getElementById('scenario-results-box');
            badge.textContent = `${res.mode.toUpperCase()} · HTTP ${res.http_status} · ${res.duration_ms} ms`;

            const sqlErrorObserved = res.mode === 'vulnerable' && res.http_status >= 400 && res.http_status !== 403;
            const privilegeBlocked = res.mode === 'vulnerable' && res.http_status === 403;
            const badgeText = res.exploited
                ? 'SQLi EXPLOITÉE'
                : sqlErrorObserved
                    ? 'ERREUR SQL OBSERVÉE'
                    : privilegeBlocked
                        ? 'BLOQUÉ · MOINDRE PRIVILÈGE'
                        : res.mode === 'secure' && res.http_status >= 400
                            ? 'ENTRÉE REJETÉE'
                            : 'AUCUNE INJECTION OBSERVÉE';
            const calloutCls = res.exploited || sqlErrorObserved
                ? 'callout-vuln'
                : (res.mode === 'secure' || privilegeBlocked ? 'callout-sec' : '');
            const badgeCls = res.exploited || sqlErrorObserved ? 'badge-vuln' : 'badge-sec';
            const diagHtml = res.error_diagnostic
                ? `<div class="terminal-box">${esc(res.error_diagnostic)}</div>`
                : '';

            box.innerHTML = `
                <div class="callout ${calloutCls}">
                    <span class="badge ${badgeCls}">${badgeText}</span>
                    <span style="margin-left:0.5rem">${esc(res.message)}</span>
                </div>
                ${diagHtml}
                ${renderRowsTable(res.rows)}
            `;
        }

        function renderCompareResults(data) {
            const badge = document.getElementById('result-meta-badge');
            const box = document.getElementById('scenario-results-box');
            const v = data.vulnerable;
            const s = data.secure;

            badge.textContent = `ATTACK VS DEFENSE · Vuln ${v.duration_ms} ms vs Sec ${s.duration_ms} ms`;

            box.innerHTML = `
                <div class="compare-grid">
                    <div class="compare-card is-vuln">
                        <div class="panel-header">
                            <strong class="text-rose">Mode Vulnérable</strong>
                            <span class="badge badge-vuln">HTTP ${esc(v.http_status)} · ${esc(v.duration_ms)} ms</span>
                        </div>
                        <p class="small">${esc(v.message)}</p>
                        ${v.error_diagnostic ? `<div class="terminal-box">${esc(v.error_diagnostic)}</div>` : ''}
                        ${renderRowsTable(v.rows)}
                    </div>
                    <div class="compare-card is-sec">
                        <div class="panel-header">
                            <strong class="text-emerald">Mode Sécurisé</strong>
                            <span class="badge badge-sec">HTTP ${esc(s.http_status)} · ${esc(s.duration_ms)} ms</span>
                        </div>
                        <p class="small">${esc(s.message)}</p>
                        ${renderRowsTable(s.rows)}
                    </div>
                </div>
            `;
        }
    }

    // Page Observatoire Blind
    if (document.body.dataset.page === 'observatory') {
        initObservatoryPage();
    }

    function initObservatoryPage() {
        const btnBool = document.getElementById('btn-run-bool-matrix');
        const boolBox = document.getElementById('bool-matrix-box');
        const btnBench = document.getElementById('btn-run-time-bench');
        const benchRuns = document.getElementById('bench-runs');
        const benchSummary = document.getElementById('time-bench-summary');
        const canvas = document.getElementById('time-chart');

        btnBool.addEventListener('click', async () => {
            btnBool.disabled = true;
            boolBox.innerHTML = '<div class="muted">Exécution des 6 sondes booléennes en cours...</div>';
            try {
                const data = await apiPost('/api/observatory.php', { action: 'boolean_matrix' });
                const rows = (data.matrix || []).map((row) => `
                    <tr>
                        <td><strong>${esc(row.label)}</strong><br><code>${esc(row.query)}</code></td>
                        <td><span class="badge ${row.vulnerable.found ? 'badge-sec' : 'badge-vuln'}">${esc(row.vulnerable.message)}</span></td>
                        <td><span class="badge ${row.secure.found ? 'badge-sec' : 'badge-info'}">${esc(row.secure.message)}</span></td>
                        <td>${row.vulnerable.exploited ? '<span class="badge badge-vuln">Inférence possible</span>' : '<span class="badge badge-sec">Cohérent</span>'}</td>
                    </tr>
                `).join('');
                boolBox.innerHTML = `
                    <table class="data-table">
                        <thead><tr><th>Sonde</th><th>Réponse Vulnérable</th><th>Réponse Sécurisée</th><th>Constat</th></tr></thead>
                        <tbody>${rows}</tbody>
                    </table>
                `;
            } catch {
                boolBox.innerHTML = '<div class="callout callout-vuln">Erreur lors de la matrice booléenne.</div>';
            } finally {
                btnBool.disabled = false;
            }
        });

        btnBench.addEventListener('click', async () => {
            btnBench.disabled = true;
            benchSummary.innerHTML = '<div class="muted">Chronométrage réel en cours (inclut SLEEP(1) répété sur MySQL)...</div>';
            try {
                const runs = Number(benchRuns.value || 3);
                const data = await apiPost('/api/observatory.php', { action: 'time_benchmark', runs });
                drawTimingChart(canvas, data.series || []);
                const rows = (data.series || []).map((s) => `
                    <tr>
                        <td><strong>${esc(s.label)}</strong><br><code>${esc(s.query)}</code></td>
                        <td>${esc(s.min_ms)} ms</td>
                        <td><strong>${esc(s.avg_ms)} ms</strong></td>
                        <td>${esc(s.max_ms)} ms</td>
                        <td><code>${esc((s.runs_ms || []).join(' ms, '))} ms</code></td>
                    </tr>
                `).join('');
                benchSummary.innerHTML = `
                    <table class="data-table">
                        <thead><tr><th>Série mesurée</th><th>Min</th><th>Moyenne</th><th>Max</th><th>Mesures individuelles</th></tr></thead>
                        <tbody>${rows}</tbody>
                    </table>
                `;
            } catch {
                benchSummary.innerHTML = '<div class="callout callout-vuln">Erreur lors du chronométrage temporel.</div>';
            } finally {
                btnBench.disabled = false;
            }
        });
    }

    function drawTimingChart(canvas, series) {
        if (!canvas || !canvas.getContext || series.length === 0) return;
        window.__sqliTimingChart = { canvas, series };
        const ctx = canvas.getContext('2d');
        const themeStyles = getComputedStyle(document.documentElement);
        const textColor = themeStyles.getPropertyValue('--text').trim();
        const mutedColor = themeStyles.getPropertyValue('--muted').trim();
        const amberColor = themeStyles.getPropertyValue('--amber').trim();
        const w = canvas.width;
        const h = canvas.height;
        ctx.clearRect(0, 0, w, h);

        const pad = { top: 28, right: 24, bottom: 56, left: 64 };
        const plotW = w - pad.left - pad.right;
        const plotH = h - pad.top - pad.bottom;

        const maxVal = Math.max(1200, ...series.map((s) => Number(s.max_ms || s.avg_ms || 0) * 1.12));

        // Grille horizontale
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.16)';
        ctx.fillStyle = mutedColor;
        ctx.font = '11px monospace';
        ctx.lineWidth = 1;
        for (let i = 0; i <= 4; i++) {
            const val = (maxVal / 4) * i;
            const y = pad.top + plotH - (val / maxVal) * plotH;
            ctx.beginPath();
            ctx.moveTo(pad.left, y);
            ctx.lineTo(pad.left + plotW, y);
            ctx.stroke();
            ctx.fillText(`${Math.round(val)} ms`, 8, y + 4);
        }

        // Ligne seuil 800ms
        const threshY = pad.top + plotH - (800 / maxVal) * plotH;
        ctx.save();
        ctx.setLineDash([6, 4]);
        ctx.strokeStyle = amberColor;
        ctx.beginPath();
        ctx.moveTo(pad.left, threshY);
        ctx.lineTo(pad.left + plotW, threshY);
        ctx.stroke();
        ctx.fillStyle = amberColor;
        ctx.fillText('Seuil détection SLEEP(1) ~ 800 ms', pad.left + 8, threshY - 6);
        ctx.restore();

        // Barres
        const barSlot = plotW / series.length;
        const barW = Math.min(86, barSlot * 0.52);

        series.forEach((s, i) => {
            const cx = pad.left + barSlot * i + barSlot / 2;
            const avg = Number(s.avg_ms || 0);
            const barH = (avg / maxVal) * plotH;
            const x = cx - barW / 2;
            const y = pad.top + plotH - barH;

            const isDelayed = avg >= 800;
            ctx.fillStyle = s.mode === 'secure'
                ? 'rgba(52, 211, 153, 0.78)'
                : (isDelayed ? 'rgba(251, 113, 133, 0.85)' : 'rgba(34, 211, 238, 0.75)');
            ctx.fillRect(x, y, barW, barH);

            // Points de mesure individuelle
            ctx.fillStyle = textColor;
            (s.runs_ms || []).forEach((runVal) => {
                const ry = pad.top + plotH - (Number(runVal) / maxVal) * plotH;
                ctx.beginPath();
                ctx.arc(cx, ry, 3.2, 0, Math.PI * 2);
                ctx.fill();
            });

            ctx.fillStyle = textColor;
            ctx.font = 'bold 11px monospace';
            ctx.textAlign = 'center';
            ctx.fillText(`${avg.toFixed(1)} ms`, cx, y - 8);

            ctx.fillStyle = mutedColor;
            ctx.font = '11px sans-serif';
            const shortLabel = s.id === 'baseline' ? 'Normal (vuln)'
                : s.id === 'sleep_true' ? 'SLEEP(1) VRAI (vuln)'
                : s.id === 'sleep_false' ? 'SLEEP(1) FAUX (vuln)'
                : 'SLEEP(1) PDO (sécurisé)';
            ctx.fillText(shortLabel, cx, pad.top + plotH + 22);
        });
        ctx.textAlign = 'left';
    }

    // Page Tests de régression
    if (document.body.dataset.page === 'tests') {
        initTestsPage();
    }

    function initTestsPage() {
        const btnRun = document.getElementById('btn-run-regression');
        const historyBox = document.getElementById('tests-history-box');
        const historyCount = document.getElementById('test-history-count');
        let activeRunGroup = null;
        let cachedHistory = [];

        loadLatestTests();

        btnRun.addEventListener('click', async () => {
            btnRun.disabled = true;
            document.getElementById('test-run-group').textContent = 'Exécution en cours...';
            try {
                const res = await apiPost('/api/tests.php', {});
                renderTestsSuite(res);
                if (Array.isArray(res.history)) {
                    cachedHistory = res.history;
                    renderTestsHistory(cachedHistory);
                }
            } finally {
                btnRun.disabled = false;
            }
        });

        async function loadLatestTests() {
            try {
                const data = await apiGet('/api/tests.php');
                cachedHistory = Array.isArray(data.history) ? data.history : [];
                if (data.latest) {
                    renderTestsSuite(data.latest);
                } else {
                    document.getElementById('test-run-group').textContent = 'Aucune campagne exécutée';
                    document.getElementById('tests-results-box').innerHTML =
                        '<div class="empty-state">Cliquez sur « Exécuter toute la suite de tests » pour lancer la vérification réelle.</div>';
                }
                renderTestsHistory(cachedHistory);
            } catch {
                document.getElementById('tests-results-box').innerHTML =
                    '<div class="callout callout-vuln">Impossible de charger les tests.</div>';
                if (historyBox) {
                    historyBox.innerHTML = '<div class="callout callout-vuln">Impossible de charger l\'historique.</div>';
                }
            }
        }

        function renderTestsSuite(suite) {
            activeRunGroup = suite.run_group || null;
            document.getElementById('test-kpi-total').textContent = String(suite.total);
            document.getElementById('test-kpi-passed').textContent = String(suite.passed);
            document.getElementById('test-kpi-failed').textContent = String(suite.failed);
            document.getElementById('test-kpi-rate').textContent = `${suite.pass_rate}%`;
            document.getElementById('test-run-group').textContent = `${suite.run_group} · ${suite.total_duration_ms} ms`;

            const rows = (suite.results || []).map((r) => `
                <tr>
                    <td><span class="badge ${r.passed ? 'badge-sec' : 'badge-vuln'}">${r.passed ? 'PASS' : 'FAIL'}</span></td>
                    <td>${esc(r.test_name)}</td>
                    <td><code>${esc(r.scenario)}</code></td>
                    <td><code>HTTP ${esc(r.http_status)}</code></td>
                    <td>${esc(r.duration_ms)} ms</td>
                    <td class="muted">${esc(r.details)}</td>
                </tr>
            `).join('');

            document.getElementById('tests-results-box').innerHTML = `
                <table class="data-table">
                    <thead><tr><th>Statut</th><th>Assertion</th><th>Scénario</th><th>HTTP</th><th>Durée</th><th>Observation réelle</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            `;
        }

        function renderTestsHistory(history) {
            if (!historyBox) return;
            if (historyCount) {
                const count = history.length;
                historyCount.textContent = `${count} campagne${count > 1 ? 's' : ''}`;
            }

            if (history.length === 0) {
                historyBox.innerHTML = '<div class="empty-state">Aucune campagne enregistrée dans l\'historique pour le moment.</div>';
                return;
            }

            const rows = history.map((item) => {
                const isSelected = item.run_group === activeRunGroup;
                const allPassed = Number(item.failed) === 0;
                return `
                    <tr class="${isSelected ? 'is-active-row' : ''}">
                        <td><span class="badge ${allPassed ? 'badge-sec' : 'badge-vuln'}">${allPassed ? 'PASS' : 'FAIL'}</span></td>
                        <td><code>${esc(item.run_group)}</code></td>
                        <td class="muted small">${esc(item.created_at)}</td>
                        <td><strong>${esc(item.passed)}</strong> / ${esc(item.total)}</td>
                        <td>${esc(item.pass_rate)}%</td>
                        <td>${esc(item.total_duration_ms)} ms</td>
                        <td>
                            ${isSelected
                                ? '<span class="badge badge-info">Affichée</span>'
                                : `<button type="button" class="btn btn-ghost btn-sm btn-load-run" data-run-group="${esc(item.run_group)}">Voir</button>`
                            }
                        </td>
                    </tr>
                `;
            }).join('');

            historyBox.innerHTML = `
                <table class="data-table">
                    <thead><tr><th>Verdict</th><th>Campagne</th><th>Date (UTC)</th><th>Score</th><th>Conformité</th><th>Durée</th><th>Action</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            `;

            historyBox.querySelectorAll('.btn-load-run').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const group = btn.dataset.runGroup || '';
                    if (!group) return;
                    btn.disabled = true;
                    try {
                        const res = await apiGet(`/api/tests.php?run_group=${encodeURIComponent(group)}`);
                        if (res.ok && res.run) {
                            renderTestsSuite(res.run);
                            renderTestsHistory(cachedHistory);
                        }
                    } finally {
                        btn.disabled = false;
                    }
                });
            });
        }
    }

    function buildAuditTableHtml(logs, includeScenario) {
        const rows = logs.map((l) => `
            <tr>
                <td class="muted small">${esc(l.created_at)}</td>
                ${includeScenario ? `<td><code>${esc(l.scenario)}</code></td>` : ''}
                <td><span class="badge ${l.mode === 'vulnerable' ? 'badge-vuln' : 'badge-sec'}">${esc(l.mode)}</span></td>
                <td><code>${esc(l.payload_preview)}</code></td>
                <td><code>${esc(l.http_status)}</code></td>
                <td>${Number(l.vulnerable_exploited) === 1 ? '<span class="badge badge-vuln">Exploitée</span>' : '<span class="badge badge-sec">Maîtrisée</span>'}</td>
                <td>${esc(l.duration_ms)} ms</td>
                <td class="small">${esc(l.summary)}</td>
            </tr>
        `).join('');

        return `
            <table class="data-table">
                <thead><tr><th>Date (UTC)</th>${includeScenario ? '<th>Scénario</th>' : ''}<th>Mode</th><th>Entrée</th><th>HTTP</th><th>Verdict</th><th>Durée</th><th>Résumé</th></tr></thead>
                <tbody>${rows}</tbody>
            </table>
        `;
    }

    // Page Audit Report
    if (document.body.dataset.page === 'audit') {
        initAuditPage();
    }

    function initAuditPage() {
        const scenarioSel = document.getElementById('audit-filter-scenario');
        const modeSel = document.getElementById('audit-filter-mode');
        const btnRefresh = document.getElementById('btn-refresh-audit');

        const urlScenario = new URLSearchParams(window.location.search).get('scenario');
        if (urlScenario && scenarioSel.querySelector(`option[value="${CSS.escape(urlScenario)}"]`)) {
            scenarioSel.value = urlScenario;
        }

        async function loadAudit() {
            const sc = encodeURIComponent(scenarioSel.value);
            const md = encodeURIComponent(modeSel.value);
            const data = await apiGet(`/api/audit.php?scenario=${sc}&mode=${md}&limit=80`);

            if (data.stats) {
                document.getElementById('audit-kpi-total').textContent = String(data.stats.total_runs);
                document.getElementById('audit-kpi-vuln').textContent = String(data.stats.vulnerable_runs);
                document.getElementById('audit-kpi-sec').textContent = String(data.stats.secure_runs);
                document.getElementById('audit-kpi-exploited').textContent = String(data.stats.exploited_count);
            }

            const logs = data.logs || [];
            const box = document.getElementById('audit-table-box');
            if (logs.length === 0) {
                box.innerHTML = '<div class="empty-state">Aucune exécution enregistrée pour ces filtres.</div>';
                return;
            }

            box.innerHTML = buildAuditTableHtml(logs, true);
        }

        scenarioSel.addEventListener('change', loadAudit);
        modeSel.addEventListener('change', loadAudit);
        btnRefresh.addEventListener('click', loadAudit);
        loadAudit();
    }

    // Page Challenges
    if (document.body.dataset.page === 'challenges') {
        initChallengesPage();
    }

    function initChallengesPage() {
        const container = document.getElementById('challenges-list');
        const scoreEl = document.getElementById('challenge-score');
        const solvedEl = document.getElementById('challenge-solved');

        async function loadChallenges() {
            const data = await apiGet('/api/challenges.php');
            updateSummary(data.summary);
            renderCards(data.challenges || []);
        }

        function updateSummary(sum) {
            if (!sum) return;
            scoreEl.textContent = `${sum.points} / ${sum.max_points} pts`;
            solvedEl.textContent = `${sum.solved_count} / ${sum.total_challenges}`;
        }

        function renderCards(list) {
            container.innerHTML = list.map((ch) => `
                <article class="panel challenge-card ${ch.solved ? 'is-solved' : ''}" data-challenge-id="${esc(ch.id)}">
                    <div class="panel-header">
                        <h2>${esc(ch.title)}</h2>
                        <span class="badge ${ch.solved ? 'badge-sec' : 'badge-info'}">${ch.solved ? 'RÉSOLU' : `${esc(ch.points)} pts`}</span>
                    </div>
                    <p class="small">${esc(ch.prompt)}</p>
                    <form class="stack-form challenge-form">
                        <div class="field-group">
                            <label>${esc(ch.input_label)}</label>
                            <input type="text" name="payload" placeholder="${esc(ch.placeholder)}" autocomplete="off" required>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Vérifier en direct</button>
                            <button type="button" class="btn btn-ghost btn-sm btn-hint">Indice</button>
                        </div>
                    </form>
                    <div class="callout is-hidden hint-box small">${esc(ch.hint)}</div>
                    <div class="feedback-inline challenge-feedback">
                        ${ch.solved ? `<div class="callout callout-sec small">${esc(ch.explanation)}</div>` : ''}
                    </div>
                </article>
            `).join('');

            container.querySelectorAll('.challenge-card').forEach((card) => {
                const id = card.dataset.challengeId;
                const hintBtn = card.querySelector('.btn-hint');
                const hintBox = card.querySelector('.hint-box');
                const form = card.querySelector('.challenge-form');
                const fb = card.querySelector('.challenge-feedback');

                hintBtn.addEventListener('click', () => hintBox.classList.toggle('is-hidden'));

                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const payload = form.querySelector('input[name="payload"]').value;
                    const btn = form.querySelector('button[type="submit"]');
                    btn.disabled = true;
                    try {
                        const res = await apiPost('/api/challenges.php', { challenge_id: id, payload });
                        updateSummary(res.progress);
                        if (res.solved) {
                            card.classList.add('is-solved');
                            fb.innerHTML = `
                                <div class="callout callout-sec small">
                                    <strong>${esc(res.feedback)}</strong><br>
                                    ${esc(res.explanation || '')}
                                </div>
                            `;
                        } else {
                            fb.innerHTML = `<div class="callout callout-vuln small">${esc(res.feedback)}</div>`;
                        }
                    } finally {
                        btn.disabled = false;
                    }
                });
            });
        }

        loadChallenges();
    }

    refreshSidebarHealth();
})();
