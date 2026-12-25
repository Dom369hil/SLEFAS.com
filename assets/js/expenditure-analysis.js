(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    const chartCanvas = document.getElementById('topExpenditureChart');
    let expenditureChart = null;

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
        if (expenditureChart) {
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

    function wrapLabel(label, maxLength) {
        const words = label.split(/\s+/);
        const lines = [];
        let line = '';

        words.forEach(function (word) {
            const candidate = line ? line + ' ' + word : word;
            if (line && candidate.length > maxLength) {
                lines.push(line);
                line = word;
            } else {
                line = candidate;
            }
        });
        if (line) {
            lines.push(line);
        }
        return lines;
    }

    function createChart() {
        if (!chartCanvas || typeof window.Chart === 'undefined') {
            return;
        }
        if (expenditureChart) {
            expenditureChart.destroy();
        }

        const data = window.expenditureAnalysisData || { labels: [], amounts: [] };
        const darkTheme = root.dataset.theme === 'dark';
        const gridColor = darkTheme ? 'rgba(226,225,220,0.10)' : 'rgba(31,32,36,0.07)';
        const textColor = darkTheme ? '#E2E1DC' : '#777980';
        const gold = darkTheme ? '#E2C77E' : '#D6B45C';

        expenditureChart = new window.Chart(chartCanvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: data.labels.map(function (label) {
                    return wrapLabel(String(label), 22);
                }),
                datasets: [{
                    label: 'Total expenditure',
                    data: data.amounts,
                    backgroundColor: darkTheme
                        ? 'rgba(226,199,126,0.82)'
                        : 'rgba(214,180,92,0.88)',
                    borderColor: gold,
                    borderWidth: 1,
                    borderRadius: 5,
                    maxBarThickness: 28,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'nearest',
                    axis: 'y',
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
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: gridColor, drawTicks: false },
                        ticks: {
                            color: textColor,
                            font: { family: 'Inter', size: 9 },
                            padding: 7,
                            callback: function (value) {
                                return 'GH₵' + Number(value).toLocaleString();
                            },
                        },
                    },
                    y: {
                        border: { display: false },
                        grid: { display: false },
                        ticks: {
                            color: textColor,
                            font: { family: 'Inter', size: 9 },
                            padding: 8,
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
        message.className = 'expenditure-empty-state admin-empty';
        message.setAttribute('role', 'status');
        message.textContent = 'The expenditure chart could not be loaded. Check your internet connection and reload the page.';
        chartCanvas.parentNode.replaceWith(message);
        return;
    }
    createChart();
})();
