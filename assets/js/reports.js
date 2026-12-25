(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');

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

    const savedTheme = window.localStorage.getItem('slefas-theme');
    const preferredTheme = window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
    setTheme(savedTheme || preferredTheme);

    if (themeToggle) {
        themeToggle.addEventListener('click', function () {
            const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            window.localStorage.setItem('slefas-theme', theme);
            setTheme(theme);
        });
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

    const reportPeriod = document.getElementById('report-period');
    const fromDate = document.getElementById('custom-from');
    const toDate = document.getElementById('custom-to');
    const dateFields = document.querySelectorAll('.custom-date-field');

    function updateCustomDateFields() {
        const isCustom = reportPeriod && reportPeriod.value === 'custom';
        dateFields.forEach(function (field) {
            field.hidden = !isCustom;
        });
        [fromDate, toDate].forEach(function (input) {
            if (input) {
                input.disabled = !isCustom;
                input.required = Boolean(isCustom);
            }
        });
        if (fromDate && toDate) {
            toDate.min = fromDate.value || '';
        }
    }

    if (reportPeriod) {
        reportPeriod.addEventListener('change', updateCustomDateFields);
        updateCustomDateFields();
    }

    if (fromDate && toDate) {
        fromDate.addEventListener('change', function () {
            toDate.min = fromDate.value || '';
            if (toDate.value && fromDate.value > toDate.value) {
                toDate.value = fromDate.value;
            }
            toDate.setCustomValidity('');
        });
        toDate.addEventListener('input', function () {
            toDate.setCustomValidity('');
        });

        const generator = document.getElementById('report-generator');
        if (generator) {
            generator.addEventListener('submit', function (event) {
                if (
                    reportPeriod.value === 'custom'
                    && fromDate.value
                    && toDate.value
                    && fromDate.value > toDate.value
                ) {
                    event.preventDefault();
                    toDate.setCustomValidity('The end date must be on or after the start date.');
                    toDate.reportValidity();
                } else {
                    toDate.setCustomValidity('');
                }
            });
        }
    }
})();
