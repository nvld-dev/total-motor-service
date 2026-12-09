(() => {
    const root = document.documentElement;
    const system = matchMedia('(prefers-color-scheme: dark)');

    const read = (key) => {
        try {
            return localStorage.getItem('tms-' + key);
        } catch {
            return null;
        }
    };

    const write = (key, value) => {
        try {
            localStorage.setItem('tms-' + key, value);
        } catch {
            // Keep the current UI state if browser storage is unavailable.
        }
    };

    let theme = read('theme');
    if (theme !== 'light' && theme !== 'dark') {
        theme = null;
    }

    const applyTheme = () => {
        root.dataset.theme = theme ?? (system.matches ? 'dark' : 'light');
        document.getElementById('theme-toggle')?.setAttribute('aria-pressed', String(root.dataset.theme === 'dark'));
    };
    const applySidebar = () => {
        const collapsed = root.dataset.sidebar === 'collapsed';
        const toggle = document.getElementById('sidebar-toggle');
        toggle?.setAttribute('aria-expanded', String(!collapsed));
        toggle?.setAttribute('aria-label', collapsed ? 'Perluas sidebar' : 'Ringkas sidebar');
    };

    root.dataset.sidebar = read('sidebar') === 'collapsed' ? 'collapsed' : 'expanded';
    applyTheme();
    system.addEventListener('change', applyTheme);

    document.addEventListener('DOMContentLoaded', () => {
        applyTheme();
        applySidebar();

        document.getElementById('theme-toggle')?.addEventListener('click', () => {
            theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            write('theme', theme);
            applyTheme();
        });

        document.getElementById('sidebar-toggle')?.addEventListener('click', () => {
            root.dataset.sidebar = root.dataset.sidebar === 'collapsed' ? 'expanded' : 'collapsed';
            write('sidebar', root.dataset.sidebar);
            applySidebar();
        });
    });
})();
