<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireAdministrator();
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Administrator';

function studentStatsEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function studentStatsInitials($name)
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
$newRegistrations = 0;
$registrationLabels = [];
$registrationCounts = [];
$databaseError = false;

$currentMonth = new DateTimeImmutable(date('Y-m-01'));
$nextMonthStart = $currentMonth->modify('+1 month');
$firstChartMonth = $currentMonth->modify('-5 months');

try {
    $summaryQuery = $pdo->prepare(
        "SELECT COUNT(*) AS total_students,
                COALESCE(SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END), 0) AS active_students,
                COALESCE(SUM(
                    CASE
                        WHEN created_at >= :month_start AND created_at < :next_month_start
                        THEN 1 ELSE 0
                    END
                ), 0) AS new_registrations
         FROM users
         WHERE role = 'student'"
    );
    $summaryQuery->execute([
        'month_start' => $currentMonth->format('Y-m-d'),
        'next_month_start' => $nextMonthStart->format('Y-m-d'),
    ]);
    $summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);
    if ($summary) {
        $totalStudents = (int) $summary['total_students'];
        $activeStudents = (int) $summary['active_students'];
        $newRegistrations = (int) $summary['new_registrations'];
    }

    $registrationQuery = $pdo->prepare(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_key,
                COUNT(*) AS registration_count
         FROM users
         WHERE role = 'student'
           AND created_at >= :start_date
           AND created_at < :end_date
         GROUP BY DATE_FORMAT(created_at, '%Y-%m')
         ORDER BY month_key ASC"
    );
    $registrationQuery->execute([
        'start_date' => $firstChartMonth->format('Y-m-d'),
        'end_date' => $nextMonthStart->format('Y-m-d'),
    ]);
    $registrationRows = [];
    foreach ($registrationQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $registrationRows[$row['month_key']] = (int) $row['registration_count'];
    }

    for ($index = 0; $index < 6; $index++) {
        $month = $firstChartMonth->modify("+{$index} months");
        $monthKey = $month->format('Y-m');
        $registrationLabels[] = $month->format('M Y');
        $registrationCounts[] = $registrationRows[$monthKey] ?? 0;
    }
} catch (PDOException $exception) {
    error_log('SLEFAS student statistics query failed: ' . $exception->getMessage());
    $databaseError = true;
}

$adminInitials = studentStatsInitials($adminName);
$registrationChartData = [
    'labels' => $registrationLabels,
    'counts' => $registrationCounts,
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
    <title>Student Statistics | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/student-statistics.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/student-statistics.js" defer></script>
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
                <a class="nav-link active" href="student-statistics.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 20c.5-4 2.5-6 5.5-6s5 2 5.5 6M16 5.5a3 3 0 0 1 0 5M17 14c2.2.5 3.5 2.5 3.5 5"/></svg><span>Student Statistics</span></a>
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
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme" aria-pressed="false"><svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l-1.42 1.42m11.3-11.3 1.42-1.42"/></svg><svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg></button>
                    <div class="header-user"><span class="avatar"><?= studentStatsEscape($adminInitials) ?></span><span class="header-user-name"><?= studentStatsEscape($adminName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content admin-dashboard-content student-statistics-content">
                <section class="page-heading">
                    <div><p class="eyebrow">STUDENT OVERVIEW</p><h1>Student Statistics</h1><p class="page-subtitle">Track student account totals and registration trends over time.</p></div>
                </section>

                <?php if ($databaseError): ?>
                    <div class="admin-error" role="alert">Student statistics could not be loaded. Please try again later.</div>
                <?php endif; ?>

                <section class="summary-grid admin-summary-grid student-summary-grid" aria-label="Student account summary">
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Total Registered Students</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 20c.5-4 2.5-6 5.5-6s5 2 5.5 6M16 5.5a3 3 0 0 1 0 5M17 14c2.2.5 3.5 2.5 3.5 5"/></svg></span></div>
                        <strong class="summary-value"><?= number_format($totalStudents) ?></strong>
                        <span class="summary-footnote">All student accounts</span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Active Students</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 6v5c0 5 3.4 8.5 8 10 4.6-1.5 8-5 8-10V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg></span></div>
                        <strong class="summary-value"><?= number_format($activeStudents) ?></strong>
                        <span class="summary-footnote">Currently active accounts</span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">New Registrations This Month</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16M12 13v4M10 15h4"/></svg></span></div>
                        <strong class="summary-value"><?= number_format($newRegistrations) ?></strong>
                        <span class="summary-footnote"><?= studentStatsEscape($currentMonth->format('F Y')) ?></span>
                    </article>
                </section>

                <section class="panel student-registration-panel" aria-labelledby="registration-chart-title">
                    <div class="section-heading">
                        <div><p class="eyebrow">REGISTRATION TREND</p><h2 id="registration-chart-title">Student registrations</h2><p class="student-chart-subtitle">New student accounts over the past six months.</p></div>
                        <span class="student-chart-period">Last 6 months</span>
                    </div>
                    <?php if (!$databaseError): ?>
                        <div class="student-registration-chart-wrap"><canvas id="studentRegistrationChart" aria-label="Student registrations by month"></canvas></div>
                    <?php else: ?>
                        <div class="student-chart-error" role="status">The chart is unavailable while student statistics are loading.</div>
                    <?php endif; ?>
                    <p class="student-privacy-note">This view contains aggregate counts only; individual student account details are not shown.</p>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Student statistics · Aggregate account data only</span></footer>
            </div>
        </main>
    </div>

    <script>
        window.studentStatisticsData = <?= json_encode($registrationChartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
</body>
</html>
