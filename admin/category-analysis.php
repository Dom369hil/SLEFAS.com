<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireAdministrator();
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Administrator';

function categoryAnalysisEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function categoryAnalysisInitials($name)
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

function categoryAnalysisMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

$totalExpenditure = 0.0;
$categoriesUsed = 0;
$categoryRows = [];
$overviewCategories = [];
$highestCategory = null;
$databaseError = false;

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

try {
    $totalQuery = $pdo->prepare(
        "SELECT COALESCE(SUM(e.total_amount), 0)
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'"
    );
    $totalQuery->execute();
    $totalExpenditure = (float) $totalQuery->fetchColumn();

    $categoryQuery = $pdo->prepare(
        "SELECT c.category_id,
                c.category_name,
                COALESCE(student_totals.transaction_count, 0) AS transaction_count,
                COALESCE(student_totals.total_expenditure, 0) AS total_expenditure
         FROM categories c
         LEFT JOIN (
             SELECT e.category_id,
                    COUNT(*) AS transaction_count,
                    COALESCE(SUM(e.total_amount), 0) AS total_expenditure
             FROM expenses e
             INNER JOIN users u ON u.user_id = e.user_id
             WHERE u.role = 'student'
             GROUP BY e.category_id
         ) AS student_totals ON student_totals.category_id = c.category_id
         ORDER BY total_expenditure DESC, c.category_name ASC"
    );
    $categoryQuery->execute();
    $categoryRows = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);

    $categoryLookup = [];
    foreach ($categoryRows as $row) {
        $row['transaction_count'] = (int) $row['transaction_count'];
        $row['total_expenditure'] = (float) $row['total_expenditure'];
        $row['percentage'] = $totalExpenditure > 0
            ? ($row['total_expenditure'] / $totalExpenditure) * 100
            : 0.0;
        $categoryLookup[$row['category_name']] = $row;
        if ($row['transaction_count'] > 0) {
            $categoriesUsed++;
        }
    }

    foreach ($categoryNames as $categoryName) {
        $overviewCategories[] = $categoryLookup[$categoryName] ?? [
            'category_name' => $categoryName,
            'transaction_count' => 0,
            'total_expenditure' => 0.0,
            'percentage' => 0.0,
        ];
    }

    if ($categoriesUsed > 0 && $categoryRows) {
        $highestCategory = $categoryRows[0];
    }
} catch (PDOException $exception) {
    error_log('SLEFAS category analysis query failed: ' . $exception->getMessage());
    $databaseError = true;
}

$adminInitials = categoryAnalysisInitials($adminName);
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
    <title>Category Analysis | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/category-analysis.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/category-analysis.js" defer></script>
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
                <a class="nav-link active" href="category-analysis.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg><span>Category Analysis</span></a>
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
                    <div class="header-user"><span class="avatar"><?= categoryAnalysisEscape($adminInitials) ?></span><span class="header-user-name"><?= categoryAnalysisEscape($adminName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content admin-dashboard-content category-analysis-content">
                <section class="page-heading">
                    <div><p class="eyebrow">STUDENT SPENDING</p><h1>Category Analysis</h1><p class="page-subtitle">Understand how students distribute their expenditure across different expense categories.</p></div>
                </section>

                <?php if ($databaseError): ?>
                    <div class="admin-error" role="alert">Category statistics could not be loaded. Please try again later.</div>
                <?php endif; ?>

                <section class="summary-grid admin-summary-grid category-summary-grid" aria-label="Category analysis summary">
                    <article class="summary-card summary-card-navy">
                        <div class="summary-topline"><span class="summary-label">Total Recorded Expenditure</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M16 7.5c0-1.4-1.8-2.5-4-2.5S8 6.1 8 7.5 9.8 10 12 10s4 1.1 4 2.5S14.2 15 12 15s-4-1.1-4-2.5"/></svg></span></div>
                        <strong class="summary-value"><?= categoryAnalysisMoney($totalExpenditure) ?></strong>
                        <span class="summary-footnote">Across student expense records</span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Highest-Spending Category</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg></span></div>
                        <strong class="summary-value category-highest-name"><?= categoryAnalysisEscape($highestCategory['category_name'] ?? 'No spending yet') ?></strong>
                        <span class="summary-footnote"><?= $highestCategory ? categoryAnalysisMoney($highestCategory['total_expenditure']) . ' total' : 'Appears when students record expenses' ?></span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Number of Categories Used</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg></span></div>
                        <strong class="summary-value"><?= number_format($categoriesUsed) ?> <span class="category-count-total">of 9</span></strong>
                        <span class="summary-footnote">Categories with student transactions</span>
                    </article>
                </section>

                <section class="panel category-overview-panel" aria-labelledby="category-overview-title">
                    <div class="section-heading category-section-heading">
                        <div><p class="eyebrow">SPENDING MIX</p><h2 id="category-overview-title">Category expenditure overview</h2><p class="category-panel-subtitle">Each bar uses the same scale: percentage of total student expenditure.</p></div>
                    </div>
                    <?php if ($databaseError): ?>
                        <div class="admin-empty category-empty-state" role="status"><span aria-hidden="true">!</span><p>Category overview is temporarily unavailable.</p><small>Please try again later.</small></div>
                    <?php else: ?>
                        <div class="category-progress-grid">
                            <?php foreach ($overviewCategories as $category): ?>
                                <?php
                                $percentage = (float) $category['percentage'];
                                $barWidth = min(100, max(0, $percentage));
                                ?>
                                <article class="category-progress-item">
                                    <div class="category-progress-heading">
                                        <span class="category-progress-name"><?= categoryAnalysisEscape($category['category_name']) ?></span>
                                        <strong class="category-progress-total"><?= categoryAnalysisMoney($category['total_expenditure']) ?></strong>
                                    </div>
                                    <div class="category-progress-track" role="progressbar" aria-label="<?= categoryAnalysisEscape($category['category_name']) ?> share of total expenditure" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= number_format($percentage, 2, '.', '') ?>">
                                        <span style="width: <?= number_format($barWidth, 4, '.', '') ?>%"></span>
                                    </div>
                                    <div class="category-progress-foot"><span><?= number_format($percentage, 1) ?>% of total expenditure</span></div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel category-table-panel" aria-labelledby="category-table-title">
                    <div class="section-heading category-table-heading">
                        <div><p class="eyebrow">CATEGORY RANKING</p><h2 id="category-table-title">Detailed category breakdown</h2></div>
                        <span class="category-table-count"><?= number_format(count($overviewCategories)) ?> categories</span>
                    </div>
                    <?php if ($databaseError): ?>
                        <div class="admin-empty category-empty-state" role="status"><span aria-hidden="true">!</span><p>Category details are temporarily unavailable.</p><small>Please try again later.</small></div>
                    <?php else: ?>
                        <div class="category-table-scroll" role="region" aria-label="Category expenditure table" tabindex="0">
                            <table class="category-analysis-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Rank</th>
                                        <th scope="col">Category</th>
                                        <th scope="col" class="numeric-cell">Number of Transactions</th>
                                        <th scope="col" class="numeric-cell">Total Expenditure</th>
                                        <th scope="col" class="numeric-cell">Percentage Contribution</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categoryRows as $index => $category): ?>
                                        <?php
                                        $percentage = $totalExpenditure > 0
                                            ? ((float) $category['total_expenditure'] / $totalExpenditure) * 100
                                            : 0.0;
                                        ?>
                                        <tr>
                                            <td><span class="category-rank"><?= $index + 1 ?></span></td>
                                            <td class="category-table-name"><?= categoryAnalysisEscape($category['category_name']) ?></td>
                                            <td class="numeric-cell"><?= number_format((int) $category['transaction_count']) ?></td>
                                            <td class="numeric-cell category-table-total"><?= categoryAnalysisMoney($category['total_expenditure']) ?></td>
                                            <td class="numeric-cell"><?= number_format($percentage, 1) ?>%</td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="category-privacy-note">This report contains aggregated student spending only; no individual transactions or student details are displayed.</p>
                    <?php endif; ?>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Category analysis · Aggregated student data only</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
