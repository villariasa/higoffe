// Theme controller: defaults to system preference (prefers-color-scheme),
// allows toggling between System / Light / Dark, updates live when OS theme
// changes, and persists to both localStorage and the DB (/profile/theme.php).
(function () {
    const STORAGE_KEY = 'higoffe_theme';
    const ORDER = ['system', 'light', 'dark'];
    const LABELS = { system: 'System', light: 'Light', dark: 'Dark' };
    const mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function getPref() {
        const attr = document.documentElement.dataset.themePref;
        if (ORDER.includes(attr)) return attr;
        try {
            const s = localStorage.getItem(STORAGE_KEY);
            if (ORDER.includes(s)) return s;
        } catch (e) {}
        return 'system';
    }

    function applyTheme(pref) {
        const isDark = pref === 'dark' || (pref === 'system' && mq && mq.matches);
        document.documentElement.classList.toggle('dark', isDark);
        document.documentElement.dataset.themePref = pref;
        syncUI(pref, isDark);
    }

    function syncUI(pref, isDark) {
        document.querySelectorAll('[data-theme-label]').forEach(function (el) {
            el.textContent = LABELS[pref] || 'System';
        });
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('title', 'Theme: ' + (LABELS[pref] || 'System') + ' (click to switch)');
            btn.setAttribute('aria-label', 'Theme: ' + (LABELS[pref] || 'System'));
            const iconSun = btn.querySelector('.theme-icon-light');
            const iconMoon = btn.querySelector('.theme-icon-dark');
            const iconSys = btn.querySelector('.theme-icon-system');
            if (iconSun) iconSun.classList.toggle('hidden', pref !== 'light');
            if (iconMoon) iconMoon.classList.toggle('hidden', pref !== 'dark');
            if (iconSys) iconSys.classList.toggle('hidden', pref !== 'system');
        });
        document.querySelectorAll('[data-theme-set]').forEach(function (btn) {
            const active = btn.dataset.themeSet === pref;
            btn.classList.toggle('bg-accent', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('text-muted', !active);
        });
    }

    function setPref(pref) {
        if (!ORDER.includes(pref)) pref = 'system';
        try { localStorage.setItem(STORAGE_KEY, pref); } catch (e) {}
        applyTheme(pref);

        if (window.HIGOFFE_USER_ID) {
            fetch('/profile/theme.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'theme_pref=' + encodeURIComponent(pref)
            }).catch(function () { /* non-fatal; localStorage already updated */ });
        }
    }

    function cycle() {
        const cur = getPref();
        const next = ORDER[(ORDER.indexOf(cur) + 1) % ORDER.length];
        setPref(next);
        if (window.higoffeToast) {
            window.higoffeToast('Theme: ' + LABELS[next], 'info');
        }
    }

    if (mq) {
        const onSystemChange = function () {
            if (getPref() === 'system') applyTheme('system');
        };
        if (mq.addEventListener) mq.addEventListener('change', onSystemChange);
        else if (mq.addListener) mq.addListener(onSystemChange);
    }

    document.addEventListener('click', function (e) {
        const toggleBtn = e.target.closest('[data-theme-toggle]');
        if (toggleBtn) {
            e.preventDefault();
            cycle();
            return;
        }
        const setBtn = e.target.closest('[data-theme-set]');
        if (setBtn) {
            e.preventDefault();
            setPref(setBtn.dataset.themeSet);
        }
    });

    function init() {
        applyTheme(getPref());
    }
    document.addEventListener('DOMContentLoaded', init);
    document.addEventListener('turbo:load', init);

    window.HigoffeTheme = { getPref: getPref, setPref: setPref, cycle: cycle };
})();
