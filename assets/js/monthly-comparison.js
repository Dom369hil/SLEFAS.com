(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    const chartCanvas = document.getElementById('monthlyExpenditureChart');
    let monthlyChart = null;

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
        if (monthlyChart) {
            createChart();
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
        if (!chartCanvas || typeof window.Chart === 'undefined') {
            return;
        }
        if (monthlyChart) {
            monthlyChart.destroy();
        }

        const data = window.monthlyComparisonData || { labels: [], amounts: [] };
        const darkTheme = root.dataset.theme === 'dark';
        const gridColor = darkTheme ? 'rgba(226,225,220,0.10)' : 'rgba(31,32,36,0.07)';
        const textColor = darkTheme ? '#E2E1DC' : '#85868b';
        const context = chartCanvas.getContext('2d');
        const gradient = context.createLinearGradient(0, 0, 0, 300);
        gradient.addColorStop(0, darkTheme ? 'rgba(226,199,126,0.32)' : 'rgba(214,180,92,0.27)');
        gradient.addColorStop(1, darkTheme ? 'rgba(226,199,126,0.015)' : 'rgba(214,180,92,0.015)');

        monthlyChart = new window.Chart(context, {
            type: 'line',
            data: {
                labels: data.labels,
                datasets: [{
                    label: 'Monthly student expenditure',
                    data: data.amounts,
                    borderColor: darkTheme ? '#E2C77E' : '#D6B45C',
                    backgroundColor: gradient,
                    borderWidth: 2.5,
                    tension: 0.38,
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
                            maxTicksLimit: 12,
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

    if (!chartCanvas) {
        return;
    }
    if (typeof window.Chart === 'undefined') {
        const message = document.createElement('p');
        message.className = 'admin-empty monthly-empty-state';
        message.setAttribute('role', 'status');
        message.textContent = 'The monthly chart could not be loaded. Check your internet connection and reload the page.';
        chartCanvas.parentNode.replaceWith(message);
        return;
    }
    createChart();
})();
