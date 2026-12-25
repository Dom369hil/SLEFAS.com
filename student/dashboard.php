<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? 'Student';

$currentMonthValue = date('Y-m');
$currentMonth = $currentMonthValue . '-01';
$today = date('Y-m-d');

// Current month budget
$budgetQuery = $pdo->prepare(
    "SELECT budget_amount
     FROM budgets
     WHERE user_id = :user_id
     AND budget_month = :budget_month
     LIMIT 1"
);

$budgetQuery->execute([
    'user_id' => $userId,
    'budget_month' => $currentMonth
]);

$budgetValue = $budgetQuery->fetchColumn();
$hasBudget = $budgetValue !== false;
$budget = $hasBudget ? (float) $budgetValue : 0;

// Monthly expenditure
$expenseQuery = $pdo->prepare(
    "SELECT COALESCE(SUM(total_amount), 0)
     FROM expenses
     WHERE user_id = :user_id
     AND expense_date >= :month_start
     AND expense_date <= :today"
);

$expenseQuery->execute([
    'user_id' => $userId,
    'month_start' => $currentMonth,
    'today' => $today
]);

$totalExpenses = (float) $expenseQuery->fetchColumn();

$remainingBalance = $budget - $totalExpenses;

$budgetPercentage = $budget > 0
    ? ($totalExpenses / $budget) * 100
    : 0;

$budgetPercentage = round($budgetPercentage, 1);

// Transaction count
$countQuery = $pdo->prepare(
    "SELECT COUNT(*)
     FROM expenses
     WHERE user_id = :user_id
     AND expense_date >= :month_start
     AND expense_date <= :today"
);

$countQuery->execute([
    'user_id' => $userId,
    'month_start' => $currentMonth,
    'today' => $today
]);

$transactionCount = (int) $countQuery->fetchColumn();

// Weekly expenditure: Monday to Sunday
$monday = date('Y-m-d', strtotime('monday this week'));
$sunday = date('Y-m-d', strtotime('sunday this week'));

$weeklyQuery = $pdo->prepare(
    "SELECT expense_date, SUM(total_amount) AS daily_total
     FROM expenses
     WHERE user_id = :user_id
     AND expense_date BETWEEN :monday AND :sunday
     GROUP BY expense_date"
);

$weeklyQuery->execute([
    'user_id' => $userId,
    'monday' => $monday,
    'sunday' => $sunday
]);

$weeklyResults = $weeklyQuery->fetchAll(PDO::FETCH_KEY_PAIR);

$weeklyLabels = [];
$weeklyAmounts = [];

for ($i = 0; $i < 7; $i++) {
    $date = date('Y-m-d', strtotime("$monday +$i days"));

    $weeklyLabels[] = date('D', strtotime($date));
    $weeklyAmounts[] = (float) ($weeklyResults[$date] ?? 0);
}

// Monthly category spending
$categoryQuery = $pdo->prepare(
    "SELECT c.category_name, COALESCE(SUM(e.total_amount), 0) AS category_total
     FROM categories c
     LEFT JOIN expenses e
        ON c.category_id = e.category_id
        AND e.user_id = :user_id
        AND e.expense_date >= :month_start
        AND e.expense_date <= :today
     GROUP BY c.category_id, c.category_name
     ORDER BY category_total DESC"
);

$categoryQuery->execute([
    'user_id' => $userId,
    'month_start' => $currentMonth,
    'today' => $today
]);

$categories = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);

// Recent transactions
$recentQuery = $pdo->prepare(
    "SELECT e.expense_id, e.item_name, e.total_amount,
            e.expense_date, c.category_name
     FROM expenses e
     JOIN categories c ON e.category_id = c.category_id
     WHERE e.user_id = :user_id
     ORDER BY e.expense_date DESC, e.created_at DESC
     LIMIT 5"
);

$recentQuery->execute(['user_id' => $userId]);

$recentExpenses = $recentQuery->fetchAll(PDO::FETCH_ASSOC);

// Recent notifications
$notificationQuery = $pdo->prepare(
    "SELECT notification_id, message, notification_type, created_at
     FROM notifications
     WHERE user_id = :user_id
     ORDER BY created_at DESC
     LIMIT 3"
);

$notificationQuery->execute(['user_id' => $userId]);

$notifications = $notificationQuery->fetchAll(PDO::FETCH_ASSOC);

// Currency formatting
function money($amount) {
    return 'GH₵' . number_format((float) $amount, 2);
}

function escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$nameParts = preg_split('/\s+/u', trim((string) $fullName), -1, PREG_SPLIT_NO_EMPTY);
$avatarInitials = '';
if ($nameParts) {
    $avatarInitials = mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($nameParts) > 1) {
        $avatarInitials .= mb_strtoupper(mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8'), 'UTF-8');
    }
}
$weeklyTotal = array_sum($weeklyAmounts);
$todayIndex = (int) date('N') - 1;
$budgetProgress = min(100, max(0, $budgetPercentage));
$budgetStatus = $budgetPercentage >= 100
    ? 'Budget Exceeded'
    : ($budgetPercentage >= 80 ? 'Approaching Budget' : 'On Track');
$budgetStatusClass = $budgetPercentage >= 100
    ? 'status-exceeded'
    : ($budgetPercentage >= 80 ? 'status-approaching' : 'status-track');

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
    <title>Student Dashboard | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=2">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/dashboard.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Main navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>

            <p class="nav-caption">WORKSPACE</p>
            <nav class="main-nav">
                <a class="nav-link active" href="dashboard.php" aria-current="page">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
                    <span>Dashboard</span>
                </a>
                <a class="nav-link" href="expenses.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16M4 12h16M4 18.5h16"/><circle cx="7" cy="5.5" r="1"/><circle cx="7" cy="12" r="1"/><circle cx="7" cy="18.5" r="1"/></svg>
                    <span>My Expenses</span>
                </a>
                <a class="nav-link" href="add-expense.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v8M8 12h8"/></svg>
                    <span>Add Expense</span>
                </a>
                <a class="nav-link" href="budget.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9.5M12 16V5.5M17.5 16v-4"/><path d="m5 7 6-3 5 4 3-2"/></svg>
                    <span>Budget Management</span>
                </a>
                <a class="nav-link" href="analytics.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg>
                    <span>Financial Analytics</span>
                </a>
                <a class="nav-link" href="reports.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg>
                    <span>Reports</span>
                </a>
            </nav>

            <p class="nav-caption nav-caption-secondary">ACCOUNT</p>
            <nav class="main-nav">
                <a class="nav-link" href="notifications.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                    <span>Notifications</span>
                    <?php if ($notifications): ?>
                        <span class="nav-count"><?= count($notifications) ?></span>
                    <?php endif; ?>
                </a>
                <a class="nav-link" href="profile.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg>
                    <span>My Profile</span>
                </a>
            </nav>

            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <span class="avatar avatar-small"><?= escape($avatarInitials ?: 'S') ?></span>
                    <span class="sidebar-user-copy">
                        <strong><?= escape($fullName) ?></strong>
                        <small>Student account</small>
                    </span>
                </div>
                <a class="nav-link logout-link" href="../logout.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="M14 8l4 4-4 4M18 12H9"/></svg>
                    <span>Logout</span>
                </a>
            </div>
        </aside>

        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
        <main class="main-content">
            <header class="topbar">
                <button class="icon-button menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sidebar">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5h16M4 12h16M4 17.5h16"/></svg>
                </button>
                <div class="topbar-date"><?= date('l, d F Y') ?></div>
                <div class="topbar-actions">
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme" aria-pressed="false">
                        <svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
                        <svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg>
                    </button>
                    <a class="icon-button notification-button" href="notifications.php" aria-label="View notifications">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <?php if ($notifications): ?><span class="notification-dot" aria-hidden="true"></span><?php endif; ?>
                    </a>
                    <div class="header-user">
                        <span class="avatar"><?= escape($avatarInitials ?: 'S') ?></span>
                        <span class="header-user-name"><?= escape($fullName) ?></span>
                    </div>
                </div>
            </header>

            <div class="dashboard-content">
                <section class="page-heading">
                    <div>
                        <p class="eyebrow">YOUR FINANCIAL OVERVIEW</p>
                        <h1>Welcome back, <?= escape($fullName) ?></h1>
                        <p class="page-subtitle">Here’s how your money is looking this month.</p>
                    </div>
                    <a class="primary-button" href="add-expense.php">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        <span>Add Expense</span>
                    </a>
                </section>

                <section class="summary-grid" aria-label="Monthly financial summary">
                    <article class="summary-card<?= !$hasBudget ? ' has-no-budget' : '' ?>">
                        <div class="summary-topline">
                            <span class="summary-label">Monthly Budget</span>
                            <span class="summary-icon icon-gold"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 7.5 6 4h12l2 3.5M4 11h16"/><path d="M8 15.5h3"/></svg></span>
                        </div>
                        <?php if ($hasBudget): ?>
                            <p class="summary-value"><?= money($budget) ?></p>
                            <p class="summary-footnote"><span class="metric-dot dot-gold"></span> Your planned monthly limit</p>
                        <?php else: ?>
                            <p class="summary-value summary-value-empty">No budget set for this month</p>
                            <a class="primary-button budget-card-action" href="budget.php?month=<?= rawurlencode($currentMonthValue) ?>">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                <span>Set Monthly Budget</span>
                            </a>
                        <?php endif; ?>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline">
                            <span class="summary-label">Total Expenses</span>
                            <span class="summary-icon icon-coral"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5v14h14"/><path d="m8 9 4 3 3-2 4 4"/></svg></span>
                        </div>
                        <p class="summary-value"><?= money($totalExpenses) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-coral"></span> <?= $transactionCount ?> transactions this month</p>
                    </article>
                    <article class="summary-card summary-card-navy">
                        <div class="summary-topline">
                            <span class="summary-label">Remaining Balance</span>
                            <span class="summary-icon icon-navy"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 7.5 6 4h12l2 3.5M4 11h16"/><path d="M8 15.5h3"/></svg></span>
                        </div>
                        <p class="summary-value"><?= money($remainingBalance) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-light"></span> <?= $remainingBalance >= 0 ? 'Available to spend this month' : 'Over your monthly budget' ?></p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline">
                            <span class="summary-label">Budget Used</span>
                            <span class="summary-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6 16V9M12 16V5M18 16v-4"/></svg></span>
                        </div>
                        <p class="summary-value"><?= number_format($budgetPercentage, 1) ?><span class="value-unit">%</span></p>
                        <div class="mini-progress" role="progressbar" aria-label="Monthly budget used" aria-valuenow="<?= escape($budgetProgress) ?>" aria-valuemin="0" aria-valuemax="100">
                            <span style="width: <?= escape($budgetProgress) ?>%"></span>
                        </div>
                        <p class="summary-footnote"><?= $budget > 0 ? 'of your monthly budget' : 'Set a budget to track usage' ?></p>
                    </article>
                </section>

                <section class="budget-panel panel" id="budget-overview" aria-labelledby="budget-title">
                    <div class="section-heading budget-heading">
                        <div>
                            <p class="eyebrow">MONTHLY PLAN</p>
                            <h2 id="budget-title">Budget overview</h2>
                        </div>
                        <span class="status-pill <?= escape($budgetStatusClass) ?>"><span></span><?= escape($budgetStatus) ?></span>
                    </div>
                    <div class="budget-numbers">
                        <div><span class="detail-label">Budget amount</span><strong><?= money($budget) ?></strong></div>
                        <div><span class="detail-label">Amount spent</span><strong><?= money($totalExpenses) ?></strong></div>
                        <div><span class="detail-label">Remaining balance</span><strong class="<?= $remainingBalance < 0 ? 'negative-value' : '' ?>"><?= money($remainingBalance) ?></strong></div>
                        <div class="budget-percent"><strong><?= number_format($budgetPercentage, 1) ?>%</strong><span>used</span></div>
                    </div>
                    <div class="budget-track-wrap">
                        <div class="budget-track" role="progressbar" aria-label="Budget used" aria-valuenow="<?= escape($budgetProgress) ?>" aria-valuemin="0" aria-valuemax="100">
                            <span class="budget-fill" style="width: <?= escape($budgetProgress) ?>%"></span>
                            <span class="warning-marker" aria-hidden="true"></span>
                        </div>
                        <div class="budget-scale"><span>GH₵0</span><span class="warning-caption">80% budget alert</span><span><?= money($budget) ?></span></div>
                    </div>
                </section>

                <div class="content-grid">
                    <section class="panel chart-panel" id="analytics" aria-labelledby="weekly-title">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">DAILY BREAKDOWN</p>
                                <h2 id="weekly-title">Weekly expenditure</h2>
                            </div>
                            <span class="period-chip">This week</span>
                        </div>
                        <div class="chart-summary"><span class="chart-total"><?= money($weeklyTotal) ?></span><span class="chart-total-label">spent this week</span></div>
                        <div class="chart-wrap">
                            <canvas id="weeklyChart" role="img" aria-label="Line chart of daily expenditure for this week"></canvas>
                            <p class="chart-fallback" id="chart-fallback" hidden>Weekly chart is unavailable right now.</p>
                        </div>
                    </section>

                    <section class="panel categories-panel" aria-labelledby="category-title">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">WHERE IT GOES</p>
                                <h2 id="category-title">Category spending</h2>
                            </div>
                            <span class="category-period">This month</span>
                        </div>
                        <?php if ($categories): ?>
                            <div class="category-list">
                                <?php foreach ($categories as $index => $category): ?>
                                    <?php
                                    $categoryAmount = (float) $category['category_total'];
                                    $categoryPercentage = $totalExpenses > 0
                                        ? ($categoryAmount / $totalExpenses) * 100
                                        : 0;
                                    $categoryProgress = min(100, max(0, $categoryPercentage));
                                    ?>
                                    <div class="category-item">
                                        <div class="category-meta">
                                            <span class="category-name"><span class="category-marker category-marker-<?= $index % 5 ?>"></span><?= escape($category['category_name']) ?></span>
                                            <span class="category-amount"><?= money($categoryAmount) ?></span>
                                        </div>
                                        <div class="category-track" role="progressbar" aria-label="<?= escape($category['category_name']) ?> share of spending" aria-valuenow="<?= escape(round($categoryPercentage, 1)) ?>" aria-valuemin="0" aria-valuemax="100">
                                            <span class="category-fill category-fill-<?= $index % 5 ?>" style="width: <?= escape($categoryProgress) ?>%"></span>
                                        </div>
                                        <p class="category-share"><?= number_format($categoryPercentage, 1) ?>% of total spending</p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state"><span class="empty-icon">◎</span><p>No spending categories to show yet.</p></div>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="content-grid lower-grid">
                    <section class="panel transactions-panel" id="transactions" aria-labelledby="transactions-title">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">LATEST ACTIVITY</p>
                                <h2 id="transactions-title">Recent transactions</h2>
                            </div>
                            <button class="text-action" type="button" disabled title="All expenses view is not available yet">View all <span aria-hidden="true">→</span></button>
                        </div>
                        <?php if ($recentExpenses): ?>
                            <div class="table-scroll">
                                <table>
                                    <thead>
                                        <tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Action</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentExpenses as $expense): ?>
                                            <tr>
                                                <td><span class="transaction-item"><?= escape($expense['item_name']) ?></span></td>
                                                <td><span class="category-tag"><?= escape($expense['category_name']) ?></span></td>
                                                <td class="transaction-date"><?= escape(date('M j, Y', strtotime($expense['expense_date']))) ?></td>
                                                <td class="transaction-amount"><?= money($expense['total_amount']) ?></td>
                                                <td><button class="row-action" type="button" disabled aria-label="Transaction details are not available yet" title="Transaction details are not available yet">···</button></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state"><span class="empty-icon">↗</span><p>You haven’t recorded any expenses yet.</p><small>Your recent activity will appear here.</small></div>
                        <?php endif; ?>
                    </section>

                    <section class="panel notifications-panel" id="notifications" aria-labelledby="notifications-title">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">STAY UP TO DATE</p>
                                <h2 id="notifications-title">Notifications</h2>
                            </div>
                            <span class="notification-heading-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                            </span>
                        </div>
                        <?php if ($notifications): ?>
                            <div class="notification-list">
                                <?php foreach ($notifications as $notification): ?>
                                    <?php
                                    $notificationTimestamp = strtotime($notification['created_at']);
                                    $notificationDate = $notificationTimestamp !== false
                                        ? date('M j, g:i a', $notificationTimestamp)
                                        : $notification['created_at'];
                                    $notificationType = preg_replace('/[^a-z0-9_-]/i', '', (string) $notification['notification_type']);
                                    ?>
                                    <article class="notification-item">
                                        <span class="notification-marker notification-marker-<?= escape($notificationType ?: 'default') ?>" aria-hidden="true"></span>
                                        <div class="notification-copy">
                                            <p><?= escape($notification['message']) ?></p>
                                            <time datetime="<?= escape($notification['created_at']) ?>"><?= escape($notificationDate) ?></time>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state"><span class="empty-icon">♧</span><p>You’re all caught up.</p><small>New notifications will appear here.</small></div>
                        <?php endif; ?>
                    </section>
                </div>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Built for better financial wellbeing.</span></footer>
            </div>
        </main>
    </div>
    <script id="weekly-chart-data" type="application/json"><?= json_encode([
        'labels' => $weeklyLabels,
        'amounts' => $weeklyAmounts,
        'todayIndex' => $todayIndex,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</body>
</html>