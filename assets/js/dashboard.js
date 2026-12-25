(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    let weeklyChart = null;

    function setTheme(theme) {
        root.dataset.theme = theme;
        themeToggle.setAttribute('aria-pressed', String(theme === 'dark'));
        themeToggle.setAttribute(
            'aria-label',
            theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'
        );
        document.querySelector('meta[name="theme-color"]').content =
            theme === 'dark' ? '#1F2024' : '#F8F7F4';
        updateChartTheme();
    }

    const savedTheme = window.localStorage.getItem('slefas-theme');
    const preferredTheme = window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
    setTheme(savedTheme || preferredTheme);

    themeToggle.addEventListener('click', function () {
        const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        window.localStorage.setItem('slefas-theme', theme);
        setTheme(theme);
    });

    function closeSidebar() {
        sidebar.classList.remove('is-open');
        backdrop.classList.remove('is-visible');
        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Open navigation menu');
        document.body.classList.remove('menu-open');
    }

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
    sidebar.querySelectorAll('a[href^="#"]').forEach(function (link) {
        link.addEventListener('click', closeSidebar);
    });

    const chartDataElement = document.getElementById('weekly-chart-data');
    const chartCanvas = document.getElementById('weeklyChart');
    const chartFallback = document.getElementById('chart-fallback');
    function formatCurrency(amount) {
        return 'GH₵' + Number(amount).toLocaleString('en-GH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function updateChartTheme() {
        if (!weeklyChart) {
            return;
        }

        const styles = getComputedStyle(root);
        weeklyChart.options.scales.x.ticks.color = styles.getPropertyValue('--muted').trim();
        weeklyChart.options.scales.y.ticks.color = styles.getPropertyValue('--muted').trim();
        weeklyChart.options.scales.x.grid.color = styles.getPropertyValue('--border').trim();
        weeklyChart.options.scales.y.grid.color = styles.getPropertyValue('--border').trim();
        weeklyChart.options.plugins.tooltip.backgroundColor =
            root.dataset.theme === 'dark' ? '#17181b' : '#1F2024';
        weeklyChart.update('none');
    }

    if (chartCanvas && chartDataElement && window.Chart) {
        const chartData = JSON.parse(chartDataElement.textContent);
        const context = chartCanvas.getContext('2d');
        const gradient = context.createLinearGradient(0, 0, 0, chartCanvas.clientHeight || 240);
        gradient.addColorStop(0, 'rgba(214, 180, 92, 0.25)');
        gradient.addColorStop(1, 'rgba(214, 180, 92, 0.015)');

        weeklyChart = new Chart(chartCanvas, {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: 'Daily expenditure',
                    data: chartData.amounts,
                    borderColor: '#D6B45C',
                    backgroundColor: gradient,
                    fill: true,
                    tension: 0.38,
                    borderWidth: 2.5,
                    pointRadius: function (context) {
                        return context.dataIndex === chartData.todayIndex ? 5 : 3;
                    },
                    pointHoverRadius: 6,
                    pointBackgroundColor: function (context) {
                        return context.dataIndex === chartData.todayIndex ? '#1B2A4A' : '#D6B45C';
                    },
                    pointBorderColor: function (context) {
                        return context.dataIndex === chartData.todayIndex ? '#D6B45C' : '#FFFFFF';
                    },
                    pointBorderWidth: function (context) {
                        return context.dataIndex === chartData.todayIndex ? 2 : 1.5;
                    },
                    pointHitRadius: 14
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                layout: {
                    padding: { top: 8, right: 8, left: 2 }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        displayColors: false,
                        padding: 11,
                        cornerRadius: 9,
                        titleFont: { family: 'Inter', size: 10, weight: '500' },
                        bodyFont: { family: 'Inter', size: 11, weight: '600' },
                        callbacks: {
                            label: function (context) {
                                return formatCurrency(context.parsed.y);
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        border: { display: false },
                        grid: { display: false },
                        ticks: {
                            color: '#85868b',
                            font: { family: 'Inter', size: 9 },
                            padding: 8
                        }
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false, dash: [3, 5] },
                        grid: {
                            color: '#ebe9e2',
                            drawTicks: false
                        },
                        ticks: {
                            color: '#85868b',
                            padding: 9,
                            maxTicksLimit: 5,
                            font: { family: 'Inter', size: 8 },
                            callback: function (value) {
                                return 'GH₵' + Number(value).toLocaleString('en-GH');
                            }
                        }
                    }
                }
            }
        });
        updateChartTheme();
    } else if (chartFallback) {
        chartFallback.hidden = false;
    }
})();
