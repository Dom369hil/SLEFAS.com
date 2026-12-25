<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireAdministrator();
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Administrator';

function adminEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function adminInitials($name)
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

$totalStudents = 0;
$activeStudents = 0;
$totalTransactions = 0;
$totalExpenditure = 0.0;
$monthlyLabels = [];
$monthlyAmounts = [];
$categories = [];
$mostFrequentItem = null;
$highestExpenditureItem = null;
$highestExpenditureCategory = null;
$unreadNotifications = 0;
$databaseError = false;

try {
    $summaryQuery = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE role = 'student') AS total_students,
            (SELECT COUNT(*) FROM users WHERE role = 'student' AND account_status = 'active') AS active_students,
            (SELECT COUNT(*) FROM expenses e INNER JOIN users u ON u.user_id = e.user_id WHERE u.role = 'student') AS total_transactions,
            (SELECT COALESCE(SUM(e.total_amount), 0)
             FROM expenses e
             INNER JOIN users u ON u.user_id = e.user_id
             WHERE u.role = 'student') AS total_expenditure"
    );
    $summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);
    if ($summary) {
        $totalStudents = (int) $summary['total_students'];
        $activeStudents = (int) $summary['active_students'];
        $totalTransactions = (int) $summary['total_transactions'];
        $totalExpenditure = (float) $summary['total_expenditure'];
    }

    $startMonth = new DateTimeImmutable(date('Y-m-01'));
    $startMonth = $startMonth->modify('-11 months');
    $monthlyRows = [];
    $monthlyQuery = $pdo->prepare(
        "SELECT DATE_FORMAT(e.expense_date, '%Y-%m') AS month_key,
                COALESCE(SUM(e.total_amount), 0) AS month_total
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'
           AND e.expense_date >= :start_month
           AND e.expense_date <= :end_date
         GROUP BY DATE_FORMAT(e.expense_date, '%Y-%m')
         ORDER BY month_key ASC"
    );
    $monthlyQuery->execute([
        'start_month' => $startMonth->format('Y-m-d'),
        'end_date' => date('Y-m-d'),
    ]);
    foreach ($monthlyQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $monthlyRows[$row['month_key']] = (float) $row['month_total'];
    }

    for ($index = 0; $index < 12; $index++) {
        $month = $startMonth->modify("+{$index} months");
        $monthKey = $month->format('Y-m');
        $monthlyLabels[] = $month->format('M Y');
        $monthlyAmounts[] = $monthlyRows[$monthKey] ?? 0.0;
    }

    $categoryQuery = $pdo->query(
        "SELECT c.category_name,
                COALESCE(SUM(
                    CASE WHEN u.role = 'student' THEN e.total_amount ELSE 0 END
                ), 0) AS category_total
         FROM categories c
         LEFT JOIN expenses e ON e.category_id = c.category_id
         LEFT JOIN users u ON u.user_id = e.user_id
         GROUP BY c.category_id, c.category_name
         ORDER BY category_total DESC, c.category_name ASC"
    );
    $categoryRows = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);
    $categoryLookup = [];
    foreach ($categoryRows as $row) {
        $categoryLookup[$row['category_name']] = (float) $row['category_total'];
    }

    $categoryNames = [
        'Food',
        'Transportation',
        'Accommodation',
        'Internet and Data',
        'Learning Materials',
        'Healthcare',
        'Entertainment',
        'Personal Care',
        'Other Expenses',
    ];
    $categoryGrandTotal = array_sum($categoryLookup);
    foreach ($categoryNames as $categoryName) {
        $categoryTotal = $categoryLookup[$categoryName] ?? 0.0;
        $categories[] = [
            'name' => $categoryName,
            'total' => $categoryTotal,
            'percentage' => $categoryGrandTotal > 0
                ? ($categoryTotal / $categoryGrandTotal) * 100
                : 0.0,
        ];
    }
    usort($categories, static function ($left, $right) {
        return $right['total'] <=> $left['total'];
    });

    $frequentQuery = $pdo->query(
        "SELECT e.item_name,
                COUNT(*) AS transaction_count,
                COALESCE(SUM(e.quantity), 0) AS total_quantity
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'
         GROUP BY e.item_name
         ORDER BY transaction_count DESC, total_quantity DESC, e.item_name ASC
         LIMIT 1"
    );
    $mostFrequentItem = $frequentQuery->fetch(PDO::FETCH_ASSOC) ?: null;

    $highestItemQuery = $pdo->query(
        "SELECT e.item_name,
                COALESCE(SUM(e.total_amount), 0) AS item_total,
                COUNT(*) AS transaction_count
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'
         GROUP BY e.item_name
         ORDER BY item_total DESC, e.item_name ASC
         LIMIT 1"
    );
    $highestExpenditureItem = $highestItemQuery->fetch(PDO::FETCH_ASSOC) ?: null;

    $highestCategoryQuery = $pdo->query(
        "SELECT c.category_name,
                COALESCE(SUM(e.total_amount), 0) AS category_total
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         INNER JOIN categories c ON c.category_id = e.category_id
         WHERE u.role = 'student'
         GROUP BY c.category_id, c.category_name
         ORDER BY category_total DESC, c.category_name ASC
         LIMIT 1"
    );
    $highestExpenditureCategory = $highestCategoryQuery->fetch(PDO::FETCH_ASSOC) ?: null;

    $notificationQuery = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :admin_id
           AND status = 'unread'"
    );
    $notificationQuery->execute(['admin_id' => $adminId]);
    $unreadNotifications = (int) $notificationQuery->fetchColumn();
} catch (PDOException $exception) {
    error_log('SLEFAS administrator dashboard query failed: ' . $exception->getMessage());
    $databaseError = true;
}

$adminInitials = adminInitials($adminName);
$monthlyChartData = [
    'labels' => $monthlyLabels,
    'amounts' => $monthlyAmounts,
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
    <title>Administrator Dashboard | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/admin-dashboard.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Administrator navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS administrator dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>
            <p class="nav-caption">ADMINISTRATION</p>
            <nav class="main-nav">
                <a class="nav-link active" href="dashboard.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg><span>Dashboard</span></a>
                <a class="nav-link" href="student-statistics.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 20c.5-4 2.5-6 5.5-6s5 2 5.5 6M16 5.5a3 3 0 0 1 0 5M17 14c2.2.5 3.5 2.5 3.5 5"/></svg><span>Student Statistics</span></a>
                <a class="nav-link" href="item-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h14M5 12h14M5 16.5h14"/><circle cx="8" cy="7.5" r="1"/><circle cx="8" cy="12" r="1"/><circle cx="8" cy="16.5" r="1"/></svg><span>Item Analysis</span></a>
                <a class="nav-link" href="expenditure-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg><span>Expenditure Analysis</span></a>
                <a class="nav-link" href="category-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg><span>Category Analysis</span></a>
                <a class="nav-link" href="monthly-comparison.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9.5M12 16V5.5M17.5 16v-4"/><path d="m5 7 6-3 5 4 3-2"/></svg><span>Monthly Comparison</span></a>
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
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme" aria-pressed="false"><svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg><svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg></button>
                    <div class="header-user"><span class="avatar"><?= adminEscape($adminInitials) ?></span><span class="header-user-name"><?= adminEscape($adminName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content admin-dashboard-content">
                <section class="page-heading">
                    <div><p class="eyebrow">SYSTEM OVERVIEW</p><h1>Welcome, Administrator</h1><p class="page-subtitle">A high-level view of student activity and shared spending.</p></div>
                </section>

                <?php if ($databaseError): ?>
                    <div class="admin-error" role="alert">System information could not be loaded. Please try again later.</div>
                <?php endif; ?>

                <section class="summary-grid admin-summary-grid" aria-label="Administrator summary">
                    <article class="summary-card"><div class="summary-topline"><span class="summary-label">Total Registered Students</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 20c.5-4 2.5-6 5.5-6s5 2 5.5 6M16 5.5a3 3 0 0 1 0 5M17 14c2.2.5 3.5 2.5 3.5 5"/></svg></span></div><strong class="summary-value"><?= number_format($totalStudents) ?></strong><span class="summary-footnote">Student accounts only</span></article>
                    <article class="summary-card"><div class="summary-topline"><span class="summary-label">Active Students</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 6v5c0 5 3.4 8.5 8 10 4.6-1.5 8-5 8-10V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg></span></div><strong class="summary-value"><?= number_format($activeStudents) ?></strong><span class="summary-footnote">Current active accounts</span></article>
                    <article class="summary-card"><div class="summary-topline"><span class="summary-label">Total Recorded Transactions</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg></span></div><strong class="summary-value"><?= number_format($totalTransactions) ?></strong><span class="summary-footnote">Across all students</span></article>
                    <article class="summary-card summary-card-navy"><div class="summary-topline"><span class="summary-label">Total Recorded Expenditure</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M16 7.5c0-1.4-1.8-2.5-4-2.5S8 6.1 8 7.5 9.8 10 12 10s4 1.1 4 2.5S14.2 15 12 15s-4-1.1-4-2.5"/></svg></span></div><strong class="summary-value"><?= adminMoney($totalExpenditure) ?></strong><span class="summary-footnote">All student expenses</span></article>
                </section>

                <section class="admin-content-grid">
                    <article class="panel admin-chart-panel" aria-labelledby="financial-overview-title">
                        <div class="section-heading"><div><p class="eyebrow">MONTHLY EXPENDITURE</p><h2 id="financial-overview-title">Financial overview</h2></div><span class="admin-chart-period">Last 12 months</span></div>
                        <?php if ($totalTransactions > 0): ?>
                            <div class="admin-chart-wrap"><canvas id="adminMonthlyChart" aria-label="Monthly student expenditure chart"></canvas></div>
                        <?php else: ?>
                            <div class="admin-empty"><span aria-hidden="true">↗</span><p>No expenditure has been recorded yet.</p><small>Monthly totals will appear here once students add expenses.</small></div>
                        <?php endif; ?>
                    </article>

                    <article class="panel admin-category-panel" aria-labelledby="category-overview-title">
                        <div class="section-heading"><div><p class="eyebrow">SPENDING MIX</p><h2 id="category-overview-title">Expense categories</h2></div></div>
                        <div class="admin-category-list">
                            <?php foreach ($categories as $category): ?>
                                <div class="admin-category-row">
                                    <div class="admin-category-meta"><span><?= adminEscape($category['name']) ?></span><strong><?= adminMoney($category['total']) ?><small><?= number_format($category['percentage'], 1) ?>%</small></strong></div>
                                    <div class="admin-category-track"><span style="width: <?= min(100, max(0, $category['percentage'])) ?>%"></span></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </article>
                </section>

                <section class="panel admin-insights-panel" aria-labelledby="insights-title">
                    <div class="section-heading"><div><p class="eyebrow">SYSTEM INSIGHTS</p><h2 id="insights-title">Important findings</h2></div></div>
                    <?php if ($totalTransactions > 0): ?>
                        <div class="admin-insights-grid">
                            <article><span class="admin-insight-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h14M5 12h14M5 16.5h14"/><circle cx="8" cy="7.5" r="1"/><circle cx="8" cy="12" r="1"/><circle cx="8" cy="16.5" r="1"/></svg></span><div><small>Most frequently purchased</small><strong><?= adminEscape($mostFrequentItem['item_name'] ?? 'Not available') ?></strong><p><?= number_format((int) ($mostFrequentItem['transaction_count'] ?? 0)) ?> transactions</p></div></article>
                            <article><span class="admin-insight-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M16 7.5c0-1.4-1.8-2.5-4-2.5S8 6.1 8 7.5 9.8 10 12 10s4 1.1 4 2.5S14.2 15 12 15s-4-1.1-4-2.5"/></svg></span><div><small>Highest expenditure item</small><strong><?= adminEscape($highestExpenditureItem['item_name'] ?? 'Not available') ?></strong><p><?= adminMoney($highestExpenditureItem['item_total'] ?? 0) ?> total</p></div></article>
                            <article><span class="admin-insight-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg></span><div><small>Highest spending category</small><strong><?= adminEscape($highestExpenditureCategory['category_name'] ?? 'Not available') ?></strong><p><?= adminMoney($highestExpenditureCategory['category_total'] ?? 0) ?> total</p></div></article>
                        </div>
                    <?php else: ?>
                        <div class="admin-empty admin-insights-empty"><span aria-hidden="true">i</span><p>Insights require aggregated expense records.</p><small>No individual student information is displayed.</small></div>
                    <?php endif; ?>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Administrator overview · Aggregated data only</span></footer>
            </div>
        </main>
    </div>

    <script>
        window.adminDashboardData = <?= json_encode($monthlyChartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
</body>
</html>
