'use strict';

(() => {
    const key = 'sqli-lab-theme';
    const root = document.documentElement;
    const button = document.getElementById('btn-theme-toggle');
    let theme = 'dark';

    try {
        const saved = localStorage.getItem(key);
        if (saved === 'light' || saved === 'dark') theme = saved;
    } catch { /* Le thème sombre reste disponible si le stockage est désactivé. */ }

    const applyTheme = (nextTheme) => {
        theme = nextTheme;
        root.dataset.theme = theme;
        if (!button) return;
        button.textContent = theme === 'dark' ? 'Mode clair' : 'Mode sombre';
        button.setAttribute('aria-pressed', String(theme === 'light'));
        button.setAttribute('aria-label', `Activer le mode ${theme === 'dark' ? 'clair' : 'sombre'}`);
        window.dispatchEvent(new Event('sqli-lab-theme-change'));
    };

    applyTheme(theme);
    button?.addEventListener('click', () => {
        const nextTheme = theme === 'dark' ? 'light' : 'dark';
        applyTheme(nextTheme);
        try { localStorage.setItem(key, theme); } catch { /* Le choix reste actif pour cette page. */ }
    });
})();
