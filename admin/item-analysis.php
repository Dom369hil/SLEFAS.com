<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireAdministrator();
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Administrator';

function itemAnalysisEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function itemAnalysisInitials($name)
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

function itemAnalysisQuantity($quantity)
{
    $formatted = number_format((float) $quantity, 8, '.', ',');
    return rtrim(rtrim($formatted, '0'), '.');
}

$totalUniqueItems = 0;
$totalTransactions = 0;
$topItems = [];
$databaseError = false;

try {
    $summaryQuery = $pdo->prepare(
        "SELECT COUNT(DISTINCT NULLIF(LOWER(TRIM(e.item_name)), '')) AS unique_items,
                COUNT(*) AS total_transactions
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'"
    );
    $summaryQuery->execute();
    $summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);
    if ($summary) {
        $totalUniqueItems = (int) $summary['unique_items'];
        $totalTransactions = (int) $summary['total_transactions'];
    }

    $itemsQuery = $pdo->prepare(
        "SELECT LOWER(TRIM(e.item_name)) AS normalized_name,
                MIN(BINARY TRIM(e.item_name)) AS item_name,
                COUNT(*) AS purchase_frequency,
                COALESCE(SUM(e.quantity), 0) AS total_quantity
         FROM expenses e
         INNER JOIN users u ON u.user_id = e.user_id
         WHERE u.role = 'student'
           AND NULLIF(TRIM(e.item_name), '') IS NOT NULL
         GROUP BY LOWER(TRIM(e.item_name))
         ORDER BY purchase_frequency DESC, normalized_name ASC
         LIMIT 10"
    );
    $itemsQuery->execute();
    $topItems = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('SLEFAS item analysis query failed: ' . $exception->getMessage());
    $databaseError = true;
}

$adminInitials = itemAnalysisInitials($adminName);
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
    <title>Item Analysis | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/item-analysis.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/item-analysis.js" defer></script>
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
                <a class="nav-link active" href="item-analysis.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h14M5 12h14M5 16.5h14"/><circle cx="8" cy="7.5" r="1"/><circle cx="8" cy="12" r="1"/><circle cx="8" cy="16.5" r="1"/></svg><span>Item Analysis</span></a>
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
                    <div class="header-user"><span class="avatar"><?= itemAnalysisEscape($adminInitials) ?></span><span class="header-user-name"><?= itemAnalysisEscape($adminName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content admin-dashboard-content item-analysis-content">
                <section class="page-heading">
                    <div><p class="eyebrow">PURCHASE PATTERNS</p><h1>Item Analysis</h1><p class="page-subtitle">Analyse the most frequently purchased items across participating students.</p></div>
                </section>

                <?php if ($databaseError): ?>
                    <div class="admin-error" role="alert">Item statistics could not be loaded. Please try again later.</div>
                <?php endif; ?>

                <section class="summary-grid admin-summary-grid item-summary-grid" aria-label="Item analysis summary">
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Total Unique Items Recorded</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4.5 7.5 7.5 4 7.5-4M12 12v8.5M8 5l8 4.5"/></svg></span></div>
                        <strong class="summary-value"><?= number_format($totalUniqueItems) ?></strong>
                        <span class="summary-footnote">Case-insensitive item names</span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Total Purchase Transactions</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg></span></div>
                        <strong class="summary-value"><?= number_format($totalTransactions) ?></strong>
                        <span class="summary-footnote">Student expense records</span>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Most Frequently Purchased Item</span><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h14M5 12h14M5 16.5h14"/><circle cx="8" cy="7.5" r="1"/><circle cx="8" cy="12" r="1"/><circle cx="8" cy="16.5" r="1"/></svg></span></div>
                        <strong class="summary-value summary-item-name"><?= itemAnalysisEscape($topItems[0]['item_name'] ?? 'No items yet') ?></strong>
                        <span class="summary-footnote"><?= isset($topItems[0]) ? number_format((int) $topItems[0]['purchase_frequency']) . ' transactions' : 'Appears when students record expenses' ?></span>
                    </article>
                </section>

                <section class="panel item-table-panel" aria-labelledby="top-items-title">
                    <div class="section-heading item-table-heading">
                        <div><p class="eyebrow">AGGREGATED STUDENT EXPENSES</p><h2 id="top-items-title">Top 10 most frequently purchased items</h2><p class="item-table-subtitle">Frequency counts expense transactions; quantity sums the amount recorded in each transaction.</p></div>
                        <span class="item-table-count"><?= number_format(count($topItems)) ?> of 10 items</span>
                    </div>

                    <?php if ($databaseError): ?>
                        <div class="admin-empty item-empty-state" role="status"><span aria-hidden="true">!</span><p>Item analysis is temporarily unavailable.</p><small>Please try again later.</small></div>
                    <?php elseif (!$topItems): ?>
                        <div class="admin-empty item-empty-state" role="status"><span aria-hidden="true">i</span><p>No student expense items have been recorded yet.</p><small>Aggregated item statistics will appear here after students add expenses.</small></div>
                    <?php else: ?>
                        <div class="item-table-scroll" role="region" aria-label="Top purchased items table" tabindex="0">
                            <table class="item-analysis-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Rank</th>
                                        <th scope="col">Item Name</th>
                                        <th scope="col" class="numeric-cell">Purchase Frequency</th>
                                        <th scope="col" class="numeric-cell">Total Quantity Purchased</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topItems as $index => $item): ?>
                                        <tr>
                                            <td><span class="item-rank"><?= $index + 1 ?></span></td>
                                            <td class="item-name-cell"><?= itemAnalysisEscape($item['item_name']) ?></td>
                                            <td class="numeric-cell"><?= number_format((int) $item['purchase_frequency']) ?></td>
                                            <td class="numeric-cell"><?= itemAnalysisEscape(itemAnalysisQuantity($item['total_quantity'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="item-privacy-note">Only aggregated student purchase statistics are shown. No individual transactions or student details are displayed.</p>
                    <?php endif; ?>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Item analysis · Aggregated student data only</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
