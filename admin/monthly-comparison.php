<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireAdministrator();
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Administrator';

function monthlyComparisonEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function monthlyComparisonInitials($name)
{
    $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) {
        return 'A';
    }

    $initials = mb_strtoupper(mb_substr($parts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($parts) > 1) {
        $initials .= mb_strtoupper(
            mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8'),
            'UTF-8'
        );
    }

    return $initials;
}

function monthlyComparisonMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function monthlyComparisonChange($currentAmount, $previousAmount)
{
    $currentAmount = (float) $currentAmount;
    $previousAmount = (float) $previousAmount;

    if ($previousAmount == 0.0) {
        if ($currentAmount > 0.0) {
            return ['kind' => 'new', 'percent' => null, 'label' => 'New'];
        }

        return ['kind' => 'steady', 'percent' => 0.0, 'label' => '0.0%'];
    }

    $percent = (($currentAmount - $previousAmount) / $previousAmount) * 100;
    if ($percent > 0) {
        $kind = 'increase';
        $label = '+' . number_format($percent, 1) . '%';
    } elseif ($percent < 0) {
        $kind = 'decrease';
        $label = number_format($percent, 1) . '%';
    } else {
        $kind = 'steady';
        $label = '0.0%';
    }

    return ['kind' => $kind, 'percent' => $percent, 'label' => $label];
}

$monthlyRows = [];
$monthlyChartLabels = [];
$monthlyChartAmounts = [];
$currentMonthAmount = 0.0;
$previousMonthAmount = 0.0;
$currentMonthTransactions = 0;
$previousMonthTransactions = 0;
$databaseError = false;

$currentMonth = new DateTimeImmutable(date('Y-m-01'));
$previousMonth = $currentMonth->modify('-1 month');
$firstVisibleMonth = $currentMonth->modify('-11 months');
$baselineMonth = $firstVisibleMonth->modify('-1 month');
$rangeEndExclusive = (new DateTimeImmutable('today'))->modify('+1 day');
$monthlyByKey = [];

try {
    $monthlyQuery = $pdo->prepare(
        "SELECT DATE_FORMAT(e.expense_date, '%Y-%m') AS month_key,
                COUNT(*) AS transaction_count,
                COALESCE(SUM(e.total_amount), 0) AS monthly_total
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'
           AND e.expense_date >= :range_start
           AND e.expense_date < :range_end
         GROUP BY DATE_FORMAT(e.expense_date, '%Y-%m')
         ORDER BY month_key ASC"
    );
    $monthlyQuery->execute([
        'range_start' => $baselineMonth->format('Y-m-d'),
        'range_end' => $rangeEndExclusive->format('Y-m-d'),
    ]);

    foreach ($monthlyQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $monthlyByKey[$row['month_key']] = [
            'total' => (float) $row['monthly_total'],
            'transactions' => (int) $row['transaction_count'],
        ];
    }

    for ($index = 0; $index < 13; $index++) {
        $month = $baselineMonth->modify("+{$index} months");
        $monthKey = $month->format('Y-m');
        $monthData = $monthlyByKey[$monthKey] ?? [
            'total' => 0.0,
            'transactions' => 0,
        ];

        if ($monthKey === $currentMonth->format('Y-m')) {
            $currentMonthAmount = $monthData['total'];
            $currentMonthTransactions = $monthData['transactions'];
        }
        if ($monthKey === $previousMonth->format('Y-m')) {
            $previousMonthAmount = $monthData['total'];
            $previousMonthTransactions = $monthData['transactions'];
        }
    }

    for ($index = 0; $index < 12; $index++) {
        $month = $firstVisibleMonth->modify("+{$index} months");
        $monthKey = $month->format('Y-m');
        $previousKey = $month->modify('-1 month')->format('Y-m');
        $monthData = $monthlyByKey[$monthKey] ?? [
            'total' => 0.0,
            'transactions' => 0,
        ];
        $priorMonthData = $monthlyByKey[$previousKey] ?? [
            'total' => 0.0,
            'transactions' => 0,
        ];

        $monthlyChartLabels[] = $month->format('M Y');
        $monthlyChartAmounts[] = $monthData['total'];
        $monthlyRows[] = [
            'month' => $month->format('F Y'),
            'total' => $monthData['total'],
            'transactions' => $monthData['transactions'],
            'change' => monthlyComparisonChange($monthData['total'], $priorMonthData['total']),
        ];
    }
} catch (PDOException $exception) {
    error_log('SLEFAS monthly comparison query failed: ' . $exception->getMessage());
    $databaseError = true;
}

$summaryChange = monthlyComparisonChange($currentMonthAmount, $previousMonthAmount);
$adminInitials = monthlyComparisonInitials($adminName);
$chartData = [
    'labels' => $monthlyChartLabels,
    'amounts' => $monthlyChartAmounts,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F8F7F4">
    <link rel="icon" type="image/png" sizes="16x16" href="../assets/images/logo/favicon-16x16.png" data-favicon-light="../assets/images/logo/favicon-16x16.png" data-favicon-dark="../assets/images/logo/favicon-dark-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/images/logo/favicon-32x32.png" data-favicon-light="../assets/images/logo/favicon-32x32.png" data-favicon-dark="../assets/images/logo/favicon-dark-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/images/logo/apple-touch-icon.png">
    <title>Monthly Comparison | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/monthly-comparison.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/monthly-comparison.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Administrator navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS administrator dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>
            <p class="nav-caption">ADMINISTRATION</p>
            <nav class="main-nav">
                <a class="nav-link" href="dashboard.php"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg><span>Dashboard</span></a>
                <a class="nav-link" href="student-statistics.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 20c.5-4 2.5-6 5.5-6s5 2 5.5 6M16 5.5a3 3 0 0 1 0 5M17 14c2.2.5 3.5 2.5 3.5 5"/></svg><span>Student Statistics</span></a>
                <a class="nav-link" href="item-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h14M5 12h14M5 16.5h14"/><circle cx="8" cy="7.5" r="1"/><circle cx="8" cy="12" r="1"/><circle cx="8" cy="16.5" r="1"/></svg><span>Item Analysis</span></a>
                <a class="nav-link" href="expenditure-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg><span>Expenditure Analysis</span></a>
                <a class="nav-link" href="category-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg><span>Category Analysis</span></a>
                <a class="nav-link active" href="monthly-comparison.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9.5M12 16V5.5M17.5 16v-4"/><path d="m5 7 6-3 5 4 3-2"/></svg><span>Monthly Comparison</span></a>
                <a class="nav-link" href="statistical-reports.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg><span>Statistical Reports</span></a>
            </nav>
            <div class="sidebar-bottom">
                <a class="nav-link logout-link" href="../logout.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="M14 8l4 4-4 4M18 12H9"/></svg><span>Logout</span></a>
            </div>
        </aside>
        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
        <main class="main-content">
            <header class="topbar">
                <button class="icon-button menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5h16M4 12h16M4 17.5h16"/></svg></button>
                <div class="topbar-date"><?= date('l, d F Y') ?></div>
                <div class="topbar-actions">
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme" aria-pressed="false"><svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l-1.42 1.42m11.3-11.3 1.42-1.42"/></svg><svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg></button>
                    <div class="header-user"><span class="avatar"><?= monthlyComparisonEscape($adminInitials) ?></span><span class="header-user-name"><?= monthlyComparisonEscape($adminName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content admin-dashboard-content monthly-comparison-content">
                <section class="page-heading">
                    <div><p class="eyebrow">STUDENT SPENDING</p><h1>Monthly Comparison</h1><p class="page-subtitle">Compare aggregated student expenditure across different months.</p></div>
                </section>

                <?php if ($databaseError): ?>
                    <div class="admin-error" role="alert">Monthly statistics could not be loaded. Please try again later.</div>
                <?php endif; ?>

                <section class="summary-grid admin-summary-grid monthly-summary-grid" aria-label="Month-over-month expenditure comparison">
                    <article class="summary-card summary-card-navy">
                        <div class="summary-topline"><span class="summary-label">Current Month Expenditure</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M16 7.5c0-1.4-1.8-2.5-4-2.5S8 6.1 8 7.5 9.8 10 12 10s4 1.1 4 2.5S14.2 15 12 15s-4-1.1-4-2.5"/></svg></span></div>
                        <strong class="summary-value"><?= monthlyComparisonMoney($currentMonthAmount) ?></strong>
                        <span class="summary-footnote"><?= monthlyComparisonEscape($currentMonth->format('F Y')) ?></span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Previous Month Expenditure</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg></span></div>
                        <strong class="summary-value"><?= monthlyComparisonMoney($previousMonthAmount) ?></strong>
                        <span class="summary-footnote"><?= monthlyComparisonEscape($previousMonth->format('F Y')) ?></span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Percentage Change</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17 10 12l3 3 6-8"/><path d="M14 7h5v5"/></svg></span></div>
                        <strong class="summary-value change-value change-<?= monthlyComparisonEscape($summaryChange['kind']) ?>"><?= monthlyComparisonEscape($summaryChange['label']) ?></strong>
                        <span class="summary-footnote"><?= monthlyComparisonEscape(
                            $summaryChange['kind'] === 'new'
                                ? 'Increase from zero previous-month spending'
                                : ucfirst($summaryChange['kind']) . ' compared with previous month'
                        ) ?></span>
                    </article>
                </section>

                <section class="panel monthly-chart-panel" aria-labelledby="monthly-chart-title">
                    <div class="section-heading monthly-chart-heading">
                        <div><p class="eyebrow">12-MONTH TREND</p><h2 id="monthly-chart-title">Monthly student expenditure</h2><p class="monthly-chart-subtitle">Monthly totals include the current month through today.</p></div>
                        <span class="monthly-chart-period">Last 12 months</span>
                    </div>
                    <?php if ($databaseError): ?>
                        <div class="admin-empty monthly-empty-state" role="status"><span aria-hidden="true">!</span><p>The monthly chart is temporarily unavailable.</p><small>Please try again later.</small></div>
                    <?php else: ?>
                        <div class="monthly-chart-wrap"><canvas id="monthlyExpenditureChart" aria-label="Line chart showing student expenditure across the past 12 months"></canvas></div>
                    <?php endif; ?>
                </section>

                <section class="panel monthly-table-panel" aria-labelledby="monthly-table-title">
                    <div class="section-heading monthly-table-heading">
                        <div><p class="eyebrow">MONTH-BY-MONTH BREAKDOWN</p><h2 id="monthly-table-title">Monthly expenditure details</h2><p class="monthly-table-subtitle">Percentage change compares each month with the immediately preceding month.</p></div>
                        <span class="monthly-table-count"><?= number_format(count($monthlyRows)) ?> months</span>
                    </div>
                    <?php if ($databaseError): ?>
                        <div class="admin-empty monthly-empty-state" role="status"><span aria-hidden="true">!</span><p>Monthly details are temporarily unavailable.</p><small>Please try again later.</small></div>
                    <?php else: ?>
                        <div class="monthly-table-scroll" role="region" aria-label="Monthly expenditure table" tabindex="0">
                            <table class="monthly-comparison-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Month</th>
                                        <th scope="col" class="numeric-cell">Total Expenditure</th>
                                        <th scope="col" class="numeric-cell">Number of Transactions</th>
                                        <th scope="col" class="numeric-cell">Percentage Change</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($monthlyRows as $row): ?>
                                        <tr>
                                            <td class="monthly-name-cell"><?= monthlyComparisonEscape($row['month']) ?></td>
                                            <td class="numeric-cell monthly-total-cell"><?= monthlyComparisonMoney($row['total']) ?></td>
                                            <td class="numeric-cell"><?= number_format($row['transactions']) ?></td>
                                            <td class="numeric-cell"><span class="change-badge change-<?= monthlyComparisonEscape($row['change']['kind']) ?>"><?= monthlyComparisonEscape($row['change']['label']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="monthly-privacy-note">This view contains aggregated student spending only; no individual transactions or student details are displayed.</p>
                    <?php endif; ?>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Monthly comparison · Aggregated student data only</span></footer>
            </div>
        </main>
    </div>
    <script>
        window.monthlyComparisonData = <?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
</body>
</html>
