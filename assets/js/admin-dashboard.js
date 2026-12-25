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
        if (window.adminExpenditureChart) {
            window.adminExpenditureChart.destroy();
            createChart();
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

    function createChart() {
        const canvas = document.getElementById('adminMonthlyChart');
        if (!canvas || typeof window.Chart === 'undefined') {
            return;
        }

        const data = window.adminDashboardData || { labels: [], amounts: [] };
        const darkTheme = root.dataset.theme === 'dark';
        const gridColor = darkTheme ? 'rgba(226,225,220,0.10)' : 'rgba(31,32,36,0.07)';
        const textColor = darkTheme ? '#E2E1DC' : '#85868b';
        const context = canvas.getContext('2d');
        const gradient = context.createLinearGradient(0, 0, 0, 290);
        gradient.addColorStop(0, darkTheme ? 'rgba(226,199,126,0.32)' : 'rgba(214,180,92,0.27)');
        gradient.addColorStop(1, darkTheme ? 'rgba(226,199,126,0.015)' : 'rgba(214,180,92,0.015)');

        window.adminExpenditureChart = new window.Chart(context, {
            type: 'line',
            data: {
                labels: data.labels,
                datasets: [{
                    label: 'Monthly expenditure',
                    data: data.amounts,
                    borderColor: darkTheme ? '#E2C77E' : '#D6B45C',
                    backgroundColor: gradient,
                    borderWidth: 2,
                    tension: 0.42,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: darkTheme ? '#E2C77E' : '#D6B45C',
                    pointBorderColor: darkTheme ? '#2E3035' : '#FFFFFF',
                    pointBorderWidth: 2,
                    fill: true,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index',
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: darkTheme ? '#1F2024' : '#1B2A4A',
                        titleColor: '#FFFFFF',
                        bodyColor: '#FFFFFF',
                        borderWidth: 0,
                        padding: 11,
                        displayColors: false,
                        callbacks: {
                            label: function (item) {
                                return 'GH₵' + Number(item.raw || 0).toLocaleString(undefined, {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2,
                                });
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        border: { display: false },
                        grid: { display: false },
                        ticks: {
                            color: textColor,
                            font: { family: 'Inter', size: 9 },
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: 6,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: gridColor, drawTicks: false },
                        ticks: {
                            color: textColor,
                            font: { family: 'Inter', size: 9 },
                            padding: 8,
                            callback: function (value) {
                                return 'GH₵' + Number(value).toLocaleString();
                            },
                        },
                    },
                },
            },
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', createChart);
    } else {
        createChart();
    }
})();
