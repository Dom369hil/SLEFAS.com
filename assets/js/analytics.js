(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    const chartCanvas = document.getElementById('spending-chart');
    const chartFallback = document.getElementById('chart-fallback');
    let spendingChart = null;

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

        if (spendingChart) {
            const styles = window.getComputedStyle(root);
            const gold = styles.getPropertyValue('--gold').trim();
            const gradient = spendingChart.ctx.createLinearGradient(0, 0, 0, 280);
            gradient.addColorStop(0, theme === 'dark'
                ? 'rgba(226, 199, 126, 0.25)'
                : 'rgba(214, 180, 92, 0.26)');
            gradient.addColorStop(1, theme === 'dark'
                ? 'rgba(226, 199, 126, 0.015)'
                : 'rgba(214, 180, 92, 0.015)');
            spendingChart.data.datasets[0].borderColor = gold;
            spendingChart.data.datasets[0].backgroundColor = gradient;
            spendingChart.data.datasets[0].pointHoverBackgroundColor = gold;
            spendingChart.options.scales.x.ticks.color = styles.getPropertyValue('--muted').trim();
            spendingChart.options.scales.x.grid.color = styles.getPropertyValue('--border').trim();
            spendingChart.options.scales.y.ticks.color = styles.getPropertyValue('--muted').trim();
            spendingChart.options.scales.y.grid.color = styles.getPropertyValue('--border').trim();
            spendingChart.update('none');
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

    const customRangeForm = document.querySelector('.custom-range-form');
    if (customRangeForm) {
        const from = document.getElementById('range-from');
        const to = document.getElementById('range-to');
        customRangeForm.addEventListener('submit', function (event) {
            if (from.value && to.value && from.value > to.value) {
                event.preventDefault();
                to.setCustomValidity('The end date must be on or after the start date.');
                to.reportValidity();
            } else {
                to.setCustomValidity('');
            }
        });
        to.addEventListener('input', function () {
            to.setCustomValidity('');
        });
    }

    if (!chartCanvas || !chartFallback) {
        return;
    }

    if (!window.Chart) {
        chartFallback.hidden = false;
        return;
    }

    const chartDataElement = document.getElementById('analytics-chart-data');
    let chartData;
    try {
        chartData = JSON.parse(chartDataElement.textContent);
    } catch (error) {
        console.error('SLEFAS analytics chart data could not be read.', error);
        chartFallback.hidden = false;
        return;
    }

    const context = chartCanvas.getContext('2d');
    const gradient = context.createLinearGradient(0, 0, 0, 280);
    gradient.addColorStop(0, 'rgba(214, 180, 92, 0.26)');
    gradient.addColorStop(1, 'rgba(214, 180, 92, 0.015)');
    const styles = window.getComputedStyle(root);
    const gold = styles.getPropertyValue('--gold').trim() || '#D6B45C';

    spendingChart = new window.Chart(context, {
        type: 'line',
        data: {
            labels: chartData.labels,
            datasets: [{
                data: chartData.amounts,
                borderColor: gold,
                backgroundColor: gradient,
                fill: true,
                tension: 0.38,
                borderWidth: 2.5,
                pointRadius: 0,
                pointHoverRadius: 5,
                pointHoverBorderWidth: 2,
                pointHoverBackgroundColor: gold,
                pointHoverBorderColor: '#FFFFFF'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                intersect: false,
                mode: 'index'
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    displayColors: false,
                    padding: 11,
                    backgroundColor: root.dataset.theme === 'dark' ? '#1F2024' : '#1F2024',
                    titleFont: { family: 'Inter', size: 10, weight: '600' },
                    bodyFont: { family: 'Inter', size: 11, weight: '600' },
                    callbacks: {
                        label: function (contextValue) {
                            return 'GH₵' + Number(contextValue.parsed.y || 0).toLocaleString(
                                'en-GH',
                                { minimumFractionDigits: 2, maximumFractionDigits: 2 }
                            );
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: {
                        display: false,
                        color: styles.getPropertyValue('--border').trim()
                    },
                    border: { display: false },
                    ticks: {
                        color: styles.getPropertyValue('--muted').trim(),
                        maxRotation: 0,
                        autoSkip: true,
                        maxTicksLimit: 9,
                        font: { family: 'Inter', size: 9 }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: styles.getPropertyValue('--border').trim(),
                        drawTicks: false
                    },
                    border: { display: false },
                    ticks: {
                        color: styles.getPropertyValue('--muted').trim(),
                        padding: 9,
                        maxTicksLimit: 5,
                        font: { family: 'Inter', size: 9 },
                        callback: function (value) {
                            return 'GH₵' + Number(value).toLocaleString('en-GH');
                        }
                    }
                }
            }
        }
    });
    setTheme(root.dataset.theme);
})();
