(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    const startDate = document.getElementById('start-date');
    const endDate = document.getElementById('end-date');

    function setTheme(theme) {
        root.dataset.theme = theme;
        if (themeToggle) {
            themeToggle.setAttribute('aria-pressed', String(theme === 'dark'));
            themeToggle.setAttribute(
                'aria-label',
                theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'
            );
            const themeColor = document.querySelector('meta[name="theme-color"]');
            if (themeColor) {
                themeColor.content = theme === 'dark' ? '#1F2024' : '#F8F7F4';
            }
        }
    }

    let savedTheme = null;
    try {
        savedTheme = window.localStorage.getItem('slefas-theme');
    } catch (error) {
        savedTheme = null;
    }
    const preferredTheme = window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
    setTheme(savedTheme || preferredTheme);

    if (themeToggle) {
        themeToggle.addEventListener('click', function () {
            const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            try {
                window.localStorage.setItem('slefas-theme', theme);
            } catch (error) {
                // Theme still updates for this page if storage is unavailable.
            }
            setTheme(theme);
        });
    }

    function syncDateBounds() {
        if (startDate && endDate) {
            endDate.min = startDate.value || '';
        }
    }
    if (startDate && endDate) {
        startDate.addEventListener('change', syncDateBounds);
        syncDateBounds();
    }

    function closeSidebar() {
        if (!sidebar || !menuToggle || !backdrop) {
            return;
        }
        sidebar.classList.remove('is-open');
        backdrop.classList.remove('is-visible');
        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Open navigation menu');
        document.body.classList.remove('menu-open');
    }

    if (sidebar && menuToggle && backdrop) {
        menuToggle.addEventListener('click', function () {
            const isOpen = sidebar.classList.toggle('is-open');
            backdrop.classList.toggle('is-visible', isOpen);
            menuToggle.setAttribute('aria-expanded', String(isOpen));
            menuToggle.setAttribute(
                'aria-label',
                isOpen ? 'Close navigation menu' : 'Open navigation menu'
            );
            document.body.classList.toggle('menu-open', isOpen);
        });
        backdrop.addEventListener('click', closeSidebar);
        sidebar.querySelectorAll('a[href]').forEach(function (link) {
            link.addEventListener('click', closeSidebar);
        });
    }
})();
