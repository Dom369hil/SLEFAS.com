<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Student';

function analyticsEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function analyticsMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function analyticsValidDate($value)
{
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);
    $dateErrors = DateTime::getLastErrors();

    return $date !== false
        && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function analyticsQueryParams($userId, $startDate, $endDate)
{
    return [
        'user_id' => $userId,
        'start_date' => $startDate,
        'end_date' => $endDate,
    ];
}

$today = new DateTimeImmutable('today');
$todayString = $today->format('Y-m-d');
$availablePeriods = ['week', 'month', 'last_month', 'last_3_months', 'year', 'custom'];
$period = isset($_GET['period']) && is_string($_GET['period'])
    ? $_GET['period']
    : 'month';
$filterErrors = [];

if (!in_array($period, $availablePeriods, true)) {
    $period = 'month';
    $filterErrors[] = 'Choose a valid date range.';
}

$customFrom = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : '';
$customTo = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : '';
$rangeStart = null;
$rangeEnd = null;

switch ($period) {
    case 'week':
        $rangeStart = $today->modify('monday this week');
        $rangeEnd = $today->modify('sunday this week');
        break;
    case 'last_month':
        $rangeStart = $today->modify('first day of last month');
        $rangeEnd = $today->modify('last day of last month');
        break;
    case 'last_3_months':
        $rangeStart = $today->modify('first day of this month')->modify('-2 months');
        $rangeEnd = $today;
        break;
    case 'year':
        $rangeStart = $today->setDate((int) $today->format('Y'), 1, 1);
        $rangeEnd = $today;
        break;
    case 'custom':
        if (
            !analyticsValidDate($customFrom)
            || !analyticsValidDate($customTo)
            || $customFrom > $customTo
            || $customTo > $todayString
        ) {
            $filterErrors[] = 'Enter a valid custom date range ending today or earlier.';
            $period = 'month';
            $rangeStart = $today->modify('first day of this month');
            $rangeEnd = $today;
            $customFrom = '';
            $customTo = '';
        } else {
            $rangeStart = new DateTimeImmutable($customFrom);
            $rangeEnd = new DateTimeImmutable($customTo);
        }
        break;
    case 'month':
    default:
        $rangeStart = $today->modify('first day of this month');
        $rangeEnd = $today;
        break;
}

$startDate = $rangeStart->format('Y-m-d');
$endDate = $rangeEnd->format('Y-m-d');
$rangeLabel = $rangeStart->format('M j, Y') === $rangeEnd->format('M j, Y')
    ? $rangeStart->format('F j, Y')
    : $rangeStart->format('M j, Y') . ' – ' . $rangeEnd->format('M j, Y');
$rangeDays = (int) $rangeStart->diff($rangeEnd)->days + 1;
$averageEnd = $rangeEnd > $today ? $today : $rangeEnd;
$averageDays = $averageEnd >= $rangeStart
    ? (int) $rangeStart->diff($averageEnd)->days + 1
    : 0;

$grouping = 'daily';
if ($period === 'year') {
    $grouping = 'monthly';
} elseif ($period === 'last_3_months') {
    $grouping = 'weekly';
} elseif ($period === 'custom') {
    $grouping = $rangeDays <= 31 ? 'daily' : ($rangeDays <= 183 ? 'weekly' : 'monthly');
}

$summary = ['total' => 0.0, 'transactions' => 0, 'average_daily' => 0.0];
$highestDay = null;
$categorySpending = [];
$frequentItems = [];
$highestItems = [];
$weekdaySpending = array_fill(0, 7, ['total' => 0.0, 'transactions' => 0]);
$monthlyRows = [];
$chartLabels = [];
$chartAmounts = [];
$budget = null;
$budgetSpent = 0.0;
$unreadNotifications = 0;
$periodComparisonTotal = 0.0;
$analyticsError = false;

try {
    $summaryQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(e.total_amount), 0) AS total,
                COUNT(*) AS transactions
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date'
    );
    $summaryQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $summaryRow = $summaryQuery->fetch(PDO::FETCH_ASSOC);
    if ($summaryRow) {
        $summary['total'] = (float) $summaryRow['total'];
        $summary['transactions'] = (int) $summaryRow['transactions'];
        $summary['average_daily'] = $averageDays > 0
            ? $summary['total'] / $averageDays
            : 0.0;
    }

    $highestDayQuery = $pdo->prepare(
        'SELECT e.expense_date, SUM(e.total_amount) AS daily_total
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date
         GROUP BY e.expense_date
         ORDER BY daily_total DESC, e.expense_date DESC
         LIMIT 1'
    );
    $highestDayQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $highestDay = $highestDayQuery->fetch(PDO::FETCH_ASSOC) ?: null;

    $bucketExpression = 'e.expense_date';
    if ($grouping === 'weekly') {
        $bucketExpression = 'DATE_SUB(e.expense_date, INTERVAL WEEKDAY(e.expense_date) DAY)';
    } elseif ($grouping === 'monthly') {
        $bucketExpression = "DATE_FORMAT(e.expense_date, '%Y-%m-01')";
    }
    $trendQuery = $pdo->prepare(
        'SELECT ' . $bucketExpression . ' AS bucket_date,
                SUM(e.total_amount) AS bucket_total
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date
         GROUP BY bucket_date
         ORDER BY bucket_date'
    );
    $trendQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $trendRows = $trendQuery->fetchAll(PDO::FETCH_ASSOC);
    $trendTotals = [];
    foreach ($trendRows as $trendRow) {
        $trendTotals[(string) $trendRow['bucket_date']] = (float) $trendRow['bucket_total'];
    }

    if ($grouping === 'daily') {
        for ($date = $rangeStart; $date <= $rangeEnd; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $chartLabels[] = $date->format('D, M j');
            $chartAmounts[] = $trendTotals[$key] ?? 0.0;
        }
    } elseif ($grouping === 'weekly') {
        $firstWeek = $rangeStart->modify('monday this week');
        $lastWeek = $rangeEnd->modify('monday this week');
        for ($date = $firstWeek; $date <= $lastWeek; $date = $date->modify('+1 week')) {
            $key = $date->format('Y-m-d');
            $chartLabels[] = $date->format('M j');
            $chartAmounts[] = $trendTotals[$key] ?? 0.0;
        }
    } else {
        $firstMonth = $rangeStart->modify('first day of this month');
        $lastMonth = $rangeEnd->modify('first day of this month');
        for ($date = $firstMonth; $date <= $lastMonth; $date = $date->modify('+1 month')) {
            $key = $date->format('Y-m-01');
            $chartLabels[] = $date->format('M Y');
            $chartAmounts[] = $trendTotals[$key] ?? 0.0;
        }
    }

    $categoryQuery = $pdo->prepare(
        'SELECT c.category_id, c.category_name,
                COALESCE(SUM(e.total_amount), 0) AS category_total,
                COUNT(e.expense_id) AS transactions
         FROM categories c
         LEFT JOIN expenses e
           ON e.category_id = c.category_id
          AND e.user_id = :user_id
          AND e.expense_date >= :start_date
          AND e.expense_date <= :end_date
         GROUP BY c.category_id, c.category_name
         ORDER BY category_total DESC, c.category_name ASC'
    );
    $categoryQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $categorySpending = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);

    $frequentItemsQuery = $pdo->prepare(
        'SELECT e.item_name, COUNT(*) AS transactions,
                COALESCE(SUM(e.quantity), 0) AS total_quantity,
                COALESCE(SUM(e.total_amount), 0) AS total_spent
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date
         GROUP BY e.item_name
         ORDER BY transactions DESC, total_quantity DESC, e.item_name ASC
         LIMIT 5'
    );
    $frequentItemsQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $frequentItems = $frequentItemsQuery->fetchAll(PDO::FETCH_ASSOC);

    $highestItemsQuery = $pdo->prepare(
        'SELECT e.item_name, COUNT(*) AS transactions,
                COALESCE(SUM(e.total_amount), 0) AS total_spent
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date
         GROUP BY e.item_name
         ORDER BY total_spent DESC, transactions DESC, e.item_name ASC
         LIMIT 5'
    );
    $highestItemsQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $highestItems = $highestItemsQuery->fetchAll(PDO::FETCH_ASSOC);

    $weekdayQuery = $pdo->prepare(
        'SELECT MOD(DAYOFWEEK(e.expense_date) + 5, 7) AS weekday_index,
                SUM(e.total_amount) AS weekday_total,
                COUNT(*) AS transactions
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date
         GROUP BY weekday_index'
    );
    $weekdayQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    foreach ($weekdayQuery->fetchAll(PDO::FETCH_ASSOC) as $weekdayRow) {
        $weekdaySpending[(int) $weekdayRow['weekday_index']] = [
            'total' => (float) $weekdayRow['weekday_total'],
            'transactions' => (int) $weekdayRow['transactions'],
        ];
    }

    $monthlyQuery = $pdo->prepare(
        "SELECT DATE_FORMAT(e.expense_date, '%Y-%m-01') AS month_start,
                SUM(e.total_amount) AS monthly_total,
                COUNT(*) AS transactions
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date
         GROUP BY month_start
         ORDER BY month_start"
    );
    $monthlyQuery->execute(analyticsQueryParams($userId, $startDate, $endDate));
    $monthlyTotals = [];
    foreach ($monthlyQuery->fetchAll(PDO::FETCH_ASSOC) as $monthlyRow) {
        $monthlyTotals[$monthlyRow['month_start']] = [
            'total' => (float) $monthlyRow['monthly_total'],
            'transactions' => (int) $monthlyRow['transactions'],
        ];
    }

    $firstDisplayedMonth = $rangeStart->modify('first day of this month');
    $lastDisplayedMonth = $rangeEnd->modify('first day of this month');
    $previousDisplayedMonth = $firstDisplayedMonth->modify('-1 month');
    $previousMonthDays = (int) $previousDisplayedMonth->format('t');
    $baselineStartDay = min((int) $rangeStart->format('j'), $previousMonthDays);
    $baselineEndDay = $firstDisplayedMonth->format('Y-m') === $lastDisplayedMonth->format('Y-m')
        ? (int) $rangeEnd->format('j')
        : (int) $firstDisplayedMonth->format('t');
    $baselineEndDay = min($baselineEndDay, $previousMonthDays);
    $previousMonthQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(e.total_amount), 0)
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :previous_start
           AND e.expense_date <= :previous_end'
    );
    $previousMonthQuery->execute([
        'user_id' => $userId,
        'previous_start' => $previousDisplayedMonth->setDate(
            (int) $previousDisplayedMonth->format('Y'),
            (int) $previousDisplayedMonth->format('n'),
            $baselineStartDay
        )->format('Y-m-d'),
        'previous_end' => $previousDisplayedMonth->setDate(
            (int) $previousDisplayedMonth->format('Y'),
            (int) $previousDisplayedMonth->format('n'),
            $baselineEndDay
        )->format('Y-m-d'),
    ]);
    $previousMonthTotal = (float) $previousMonthQuery->fetchColumn();

    for ($date = $firstDisplayedMonth; $date <= $lastDisplayedMonth; $date = $date->modify('+1 month')) {
        $key = $date->format('Y-m-01');
        $previousKey = $date->modify('-1 month')->format('Y-m-01');
        $currentMonthData = $monthlyTotals[$key] ?? ['total' => 0.0, 'transactions' => 0];
        $previousMonthAmount = isset($monthlyTotals[$previousKey])
            ? $monthlyTotals[$previousKey]['total']
            : $previousMonthTotal;
        $change = $previousMonthAmount > 0
            ? (($currentMonthData['total'] - $previousMonthAmount) / $previousMonthAmount) * 100
            : null;
        $monthlyRows[] = [
            'month' => $date,
            'total' => $currentMonthData['total'],
            'transactions' => $currentMonthData['transactions'],
            'change' => $change,
        ];
    }

    $budgetMonthStart = $rangeEnd->modify('first day of this month');
    $budgetMonthEnd = $rangeEnd->modify('last day of this month');
    $budgetQuery = $pdo->prepare(
        'SELECT budget_amount
         FROM budgets
         WHERE user_id = :user_id
           AND budget_month = :budget_month
         ORDER BY budget_id DESC
         LIMIT 1'
    );
    $budgetQuery->execute([
        'user_id' => $userId,
        'budget_month' => $budgetMonthStart->format('Y-m-d'),
    ]);
    $budgetValue = $budgetQuery->fetchColumn();
    if ($budgetValue !== false) {
        $budget = (float) $budgetValue;
    }

    $budgetRangeStart = $budgetMonthStart;
    $budgetRangeEnd = $rangeEnd < $budgetMonthEnd ? $rangeEnd : $budgetMonthEnd;
    if ($budgetRangeEnd > $today) {
        $budgetRangeEnd = $today;
    }
    if ($budgetRangeStart <= $budgetRangeEnd) {
        $budgetExpensesQuery = $pdo->prepare(
            'SELECT COALESCE(SUM(e.total_amount), 0)
             FROM expenses e
             WHERE e.user_id = :user_id
               AND e.expense_date >= :start_date
               AND e.expense_date <= :end_date'
        );
        $budgetExpensesQuery->execute(analyticsQueryParams(
            $userId,
            $budgetRangeStart->format('Y-m-d'),
            $budgetRangeEnd->format('Y-m-d')
        ));
        $budgetSpent = (float) $budgetExpensesQuery->fetchColumn();
    }

    $periodPreviousEnd = $rangeStart->modify('-1 day');
    $periodPreviousStart = $periodPreviousEnd->modify('-' . ($rangeDays - 1) . ' days');
    $periodComparisonQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(e.total_amount), 0)
         FROM expenses e
         WHERE e.user_id = :user_id
           AND e.expense_date >= :start_date
           AND e.expense_date <= :end_date'
    );
    $periodComparisonQuery->execute(analyticsQueryParams(
        $userId,
        $periodPreviousStart->format('Y-m-d'),
        $periodPreviousEnd->format('Y-m-d')
    ));
    $periodComparisonTotal = (float) $periodComparisonQuery->fetchColumn();

    $notificationQuery = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
           AND status = 'unread'"
    );
    $notificationQuery->execute(['user_id' => $userId]);
    $unreadNotifications = (int) $notificationQuery->fetchColumn();
} catch (PDOException $exception) {
    error_log('SLEFAS analytics query failed: ' . $exception->getMessage());
    $analyticsError = true;
}

$weekdayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$highestCategory = null;
foreach ($categorySpending as $category) {
    if ((float) $category['category_total'] > 0) {
        $highestCategory = $category;
        break;
    }
}
$budgetRemaining = $budget !== null ? $budget - $budgetSpent : 0.0;
$budgetPercentage = $budget !== null && $budget > 0
    ? ($budgetSpent / $budget) * 100
    : 0.0;
$budgetProgress = min(100, max(0, $budgetPercentage));
if ($budget === null) {
    $budgetStatus = 'No budget set';
    $budgetStatusClass = 'status-none';
} elseif ($budgetPercentage >= 100) {
    $budgetStatus = 'Budget exceeded';
    $budgetStatusClass = 'status-exceeded';
} elseif ($budgetPercentage >= 80) {
    $budgetStatus = 'Approaching budget';
    $budgetStatusClass = 'status-approaching';
} else {
    $budgetStatus = 'On track';
    $budgetStatusClass = 'status-track';
}

$periodChange = $periodComparisonTotal > 0
    ? (($summary['total'] - $periodComparisonTotal) / $periodComparisonTotal) * 100
    : null;
$nameParts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);
$avatarInitials = '';
if ($nameParts) {
    $avatarInitials = mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($nameParts) > 1) {
        $avatarInitials .= mb_strtoupper(mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8'), 'UTF-8');
    }
}

$chartPayload = json_encode(
    ['labels' => $chartLabels, 'amounts' => $chartAmounts],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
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
    <title>Financial Analytics | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/analytics.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/analytics.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Main navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>
            <p class="nav-caption">WORKSPACE</p>
            <nav class="main-nav">
                <a class="nav-link" href="dashboard.php">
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
                <a class="nav-link active" href="analytics.php" aria-current="page">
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
                    <?php if ($unreadNotifications > 0): ?><span class="nav-count"><?= $unreadNotifications ?></span><?php endif; ?>
                </a>
                <a class="nav-link" href="profile.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg>
                    <span>My Profile</span>
                </a>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <span class="avatar avatar-small"><?= analyticsEscape($avatarInitials ?: 'S') ?></span>
                    <span class="sidebar-user-copy"><strong><?= analyticsEscape($fullName) ?></strong><small>Student account</small></span>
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
                        <?php if ($unreadNotifications > 0): ?><span class="notification-dot" aria-hidden="true"></span><?php endif; ?>
                    </a>
                    <div class="header-user"><span class="avatar"><?= analyticsEscape($avatarInitials ?: 'S') ?></span><span class="header-user-name"><?= analyticsEscape($fullName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content analytics-content">
                <section class="page-heading">
                    <div>
                        <p class="eyebrow">YOUR FINANCIAL PICTURE</p>
                        <h1>Financial Analytics</h1>
                        <p class="page-subtitle">Explore your actual spending from <?= analyticsEscape($rangeLabel) ?>.</p>
                    </div>
                    <a class="primary-button analytics-add-link" href="add-expense.php">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        <span>Add Expense</span>
                    </a>
                </section>

                <?php if ($filterErrors): ?>
                    <div class="analytics-message" role="alert">
                        <?php foreach ($filterErrors as $filterError): ?>
                            <p><?= analyticsEscape($filterError) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($analyticsError): ?>
                    <div class="analytics-message" role="alert">Analytics could not be loaded. Please try again later.</div>
                <?php endif; ?>

                <section class="panel period-panel" aria-label="Analytics date filters">
                    <div class="period-panel-heading">
                        <div><p class="eyebrow">ANALYSIS PERIOD</p><h2>Choose a date range</h2></div>
                        <span class="period-current"><?= analyticsEscape($rangeLabel) ?></span>
                    </div>
                    <nav class="period-presets" aria-label="Preset date ranges">
                        <?php
                        $periodOptions = [
                            'week' => 'This Week',
                            'month' => 'This Month',
                            'last_month' => 'Last Month',
                            'last_3_months' => 'Last 3 Months',
                            'year' => 'This Year',
                        ];
                        foreach ($periodOptions as $periodValue => $periodLabel):
                        ?>
                            <a class="period-chip <?= $period === $periodValue ? 'is-active' : '' ?>" href="analytics.php?period=<?= rawurlencode($periodValue) ?>" <?= $period === $periodValue ? 'aria-current="page"' : '' ?>><?= analyticsEscape($periodLabel) ?></a>
                        <?php endforeach; ?>
                    </nav>
                    <form class="custom-range-form" method="get" action="analytics.php">
                        <input type="hidden" name="period" value="custom">
                        <div class="custom-range-title"><span class="custom-range-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17"/></svg></span><strong>Custom Date Range</strong></div>
                        <label class="range-field" for="range-from"><span>From</span><input id="range-from" type="date" name="from" value="<?= analyticsEscape($customFrom) ?>" max="<?= analyticsEscape($todayString) ?>" required></label>
                        <label class="range-field" for="range-to"><span>To</span><input id="range-to" type="date" name="to" value="<?= analyticsEscape($customTo) ?>" max="<?= analyticsEscape($todayString) ?>" required></label>
                        <button class="secondary-button range-submit" type="submit">Apply Range</button>
                    </form>
                </section>

                <section class="summary-grid analytics-summary" aria-label="Spending summary">
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Total Expenditure</span><span class="summary-icon icon-gold"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5v14h14"/><path d="m8 9 4 3 3-2 4 4"/></svg></span></div>
                        <p class="summary-value"><?= analyticsMoney($summary['total']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-gold"></span> Across <?= number_format($summary['transactions']) ?> transactions</p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Transactions</span><span class="summary-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5.5h14M5 12h14M5 18.5h14"/><circle cx="3.5" cy="5.5" r=".5"/><circle cx="3.5" cy="12" r=".5"/><circle cx="3.5" cy="18.5" r=".5"/></svg></span></div>
                        <p class="summary-value"><?= number_format($summary['transactions']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-gold"></span> Recorded in this period</p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Average Daily Spending</span><span class="summary-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16v-4M12 16V6M17.5 16v-7"/></svg></span></div>
                        <p class="summary-value"><?= analyticsMoney($summary['average_daily']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-blue"></span> Per elapsed day in range</p>
                    </article>
                    <article class="summary-card summary-card-navy">
                        <div class="summary-topline"><span class="summary-label">Highest Spending Day</span><span class="summary-icon icon-navy"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4v2M18 4v2M4 8h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z"/><path d="m9 15 2 2 4-4"/></svg></span></div>
                        <?php if ($highestDay): ?>
                            <p class="summary-value summary-value-date"><?= analyticsEscape(date('M j', strtotime($highestDay['expense_date']))) ?></p>
                            <p class="summary-footnote"><span class="metric-dot dot-light"></span> <?= analyticsMoney($highestDay['daily_total']) ?> spent that day</p>
                        <?php else: ?>
                            <p class="summary-value summary-value-date">—</p>
                            <p class="summary-footnote"><span class="metric-dot dot-light"></span> No expenses in this period</p>
                        <?php endif; ?>
                    </article>
                </section>

                <div class="analytics-grid analytics-primary-grid">
                    <section class="panel analytics-chart-panel" aria-labelledby="trend-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">SPENDING TREND</p><h2 id="trend-title">Expenditure over time</h2><p class="section-subtitle"><?= $grouping === 'daily' ? 'Daily totals' : ($grouping === 'weekly' ? 'Weekly totals' : 'Monthly totals') ?> · <?= analyticsEscape($rangeLabel) ?></p></div>
                            <div class="trend-total"><strong><?= analyticsMoney($summary['total']) ?></strong><span>in selected period</span></div>
                        </div>
                        <div class="analytics-chart-wrap">
                            <canvas id="spending-chart" role="img" aria-label="Line chart showing spending over the selected date range"></canvas>
                            <p id="chart-fallback" class="chart-fallback" hidden>Spending chart is unavailable right now.</p>
                        </div>
                        <script type="application/json" id="analytics-chart-data"><?= $chartPayload ?></script>
                    </section>

                    <section class="panel category-panel" aria-labelledby="category-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">WHERE IT GOES</p><h2 id="category-title">Category analysis</h2></div>
                            <span class="panel-period"><?= number_format(count($categorySpending)) ?> categories</span>
                        </div>
                        <div class="analytics-category-list">
                            <?php foreach ($categorySpending as $index => $category): ?>
                                <?php
                                $categoryAmount = (float) $category['category_total'];
                                $categoryPercentage = $summary['total'] > 0
                                    ? ($categoryAmount / $summary['total']) * 100
                                    : 0;
                                $categoryWidth = $categoryPercentage;
                                ?>
                                <div class="analytics-category-item">
                                    <div class="analytics-category-meta">
                                        <span class="analytics-category-name"><span class="category-marker category-marker-<?= $index % 5 ?>"></span><?= analyticsEscape($category['category_name']) ?></span>
                                        <strong><?= analyticsMoney($categoryAmount) ?></strong>
                                    </div>
                                    <div class="analytics-category-track" role="progressbar" aria-label="<?= analyticsEscape($category['category_name']) ?> share of spending" aria-valuenow="<?= analyticsEscape(number_format($categoryWidth, 1, '.', '')) ?>" aria-valuemin="0" aria-valuemax="100">
                                        <span class="category-fill category-fill-<?= $index % 5 ?>" style="width: <?= analyticsEscape($categoryWidth) ?>%"></span>
                                    </div>
                                    <span class="analytics-category-share"><?= number_format($categoryPercentage, 1) ?>% of total</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($summary['total'] <= 0): ?><p class="analytics-empty-note">Category shares appear after you record expenses in this period.</p><?php endif; ?>
                    </section>
                </div>

                <div class="analytics-grid analytics-pattern-grid">
                    <section class="panel analysis-list-panel" aria-labelledby="frequent-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">PURCHASE FREQUENCY</p><h2 id="frequent-title">Most frequently purchased</h2></div>
                        </div>
                        <?php if ($frequentItems): ?>
                            <div class="analytics-table-scroll">
                                <table class="analytics-table">
                                    <thead><tr><th scope="col">Item</th><th scope="col">Transactions</th><th scope="col">Total quantity</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($frequentItems as $item): ?>
                                            <tr>
                                                <td class="analytics-item-name"><?= analyticsEscape($item['item_name']) ?></td>
                                                <td><?= number_format((int) $item['transactions']) ?></td>
                                                <td><?= analyticsEscape(rtrim(rtrim(number_format((float) $item['total_quantity'], 2, '.', ''), '0'), '.')) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="analytics-empty-state"><p>No purchased items to analyze yet.</p><span>Recorded expenses will appear here.</span></div>
                        <?php endif; ?>
                    </section>

                    <section class="panel analysis-list-panel" aria-labelledby="highest-items-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">COST DISTRIBUTION</p><h2 id="highest-items-title">Highest expenditure items</h2></div>
                        </div>
                        <?php if ($highestItems): ?>
                            <div class="analytics-table-scroll">
                                <table class="analytics-table">
                                    <thead><tr><th scope="col">Item</th><th scope="col">Total spent</th><th scope="col">Transactions</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($highestItems as $item): ?>
                                            <tr>
                                                <td class="analytics-item-name"><?= analyticsEscape($item['item_name']) ?></td>
                                                <td class="analytics-amount"><?= analyticsMoney($item['total_spent']) ?></td>
                                                <td><?= number_format((int) $item['transactions']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="analytics-empty-state"><p>No expenditure items to compare.</p><span>Recorded expenses will appear here.</span></div>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="analytics-grid analytics-detail-grid">
                    <section class="panel weekday-panel" aria-labelledby="weekday-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">SPENDING RHYTHM</p><h2 id="weekday-title">Monday to Sunday</h2><p class="section-subtitle">Totals by weekday within the selected period.</p></div>
                        </div>
                        <div class="analytics-table-scroll">
                            <table class="analytics-table weekday-table">
                                <thead><tr><th scope="col">Day</th><th scope="col">Expenditure</th><th scope="col">Transactions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($weekdayNames as $weekdayIndex => $weekdayName): ?>
                                        <tr>
                                            <td><?= analyticsEscape($weekdayName) ?></td>
                                            <td class="analytics-amount"><?= analyticsMoney($weekdaySpending[$weekdayIndex]['total']) ?></td>
                                            <td><?= number_format($weekdaySpending[$weekdayIndex]['transactions']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="panel monthly-panel" aria-labelledby="monthly-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">MONTH OVER MONTH</p><h2 id="monthly-title">Monthly comparison</h2><p class="section-subtitle">Amounts reflect expenses inside the selected range.</p></div>
                        </div>
                        <?php if ($monthlyRows): ?>
                            <div class="analytics-table-scroll">
                                <table class="analytics-table monthly-table">
                                    <thead><tr><th scope="col">Month</th><th scope="col">Expenditure</th><th scope="col">Transactions</th><th scope="col">Change</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($monthlyRows as $monthRow): ?>
                                            <tr>
                                                <td><?= analyticsEscape($monthRow['month']->format('F Y')) ?></td>
                                                <td class="analytics-amount"><?= analyticsMoney($monthRow['total']) ?></td>
                                                <td><?= number_format($monthRow['transactions']) ?></td>
                                                <?php if ($monthRow['change'] === null): ?>
                                                    <td class="change-neutral">—</td>
                                                <?php else: ?>
                                                    <td class="<?= $monthRow['change'] > 0 ? 'change-up' : ($monthRow['change'] < 0 ? 'change-down' : 'change-neutral') ?>"><?= $monthRow['change'] > 0 ? '+' : '' ?><?= number_format($monthRow['change'], 1) ?>%</td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="analytics-grid analytics-bottom-grid">
                    <section class="panel performance-panel" aria-labelledby="performance-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">PLAN VS ACTUAL</p><h2 id="performance-title">Budget performance</h2><p class="section-subtitle"><?= analyticsEscape($rangeEnd->format('F Y')) ?> monthly budget and recorded spending</p></div>
                            <span class="status-pill <?= analyticsEscape($budgetStatusClass) ?>"><span></span><?= analyticsEscape($budgetStatus) ?></span>
                        </div>
                        <?php if ($budget !== null): ?>
                            <div class="performance-stats">
                                <div><span>Monthly budget</span><strong><?= analyticsMoney($budget) ?></strong></div>
                                <div><span>Actual expenditure</span><strong><?= analyticsMoney($budgetSpent) ?></strong></div>
                                <div><span>Remaining balance</span><strong class="<?= $budgetRemaining < 0 ? 'analytics-negative' : '' ?>"><?= analyticsMoney($budgetRemaining) ?></strong></div>
                                <div><span>Budget used</span><strong><?= number_format($budgetPercentage, 1) ?>%</strong></div>
                            </div>
                            <div class="performance-track" role="progressbar" aria-label="Budget used" aria-valuenow="<?= analyticsEscape(number_format($budgetProgress, 1, '.', '')) ?>" aria-valuemin="0" aria-valuemax="100">
                                <span class="performance-fill <?= analyticsEscape($budgetStatusClass) ?>" style="width: <?= analyticsEscape($budgetProgress) ?>%"></span>
                                <span class="performance-warning-marker" aria-hidden="true"></span>
                            </div>
                            <div class="performance-scale"><span>GH₵0</span><span>80% alert</span><span><?= analyticsMoney($budget) ?></span></div>
                        <?php else: ?>
                            <div class="analytics-empty-state"><p>No monthly budget set for <?= analyticsEscape($rangeEnd->format('F Y')) ?>.</p><a href="budget.php">Set a monthly budget</a></div>
                        <?php endif; ?>
                    </section>

                    <section class="panel insights-panel" aria-labelledby="insights-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">BASED ON YOUR RECORDS</p><h2 id="insights-title">Financial insights</h2></div>
                        </div>
                        <?php if ($summary['transactions'] === 0): ?>
                            <div class="analytics-empty-state insight-empty"><p>More expense records are needed for meaningful insights.</p><span>Add expenses to reveal your spending patterns.</span></div>
                        <?php else: ?>
                            <ul class="insight-list">
                                <?php if ($highestCategory): ?>
                                    <li><span class="insight-bullet"></span><span><strong><?= analyticsEscape($highestCategory['category_name']) ?></strong> is your highest spending category at <?= analyticsMoney($highestCategory['category_total']) ?>.</span></li>
                                <?php endif; ?>
                                <?php if ($frequentItems): ?>
                                    <li><span class="insight-bullet"></span><span><strong><?= analyticsEscape($frequentItems[0]['item_name']) ?></strong> is your most frequently purchased item (<?= number_format((int) $frequentItems[0]['transactions']) ?> transactions; <?= analyticsEscape(rtrim(rtrim(number_format((float) $frequentItems[0]['total_quantity'], 2, '.', ''), '0'), '.')) ?> total quantity).</span></li>
                                <?php endif; ?>
                                <?php if ($highestDay): ?>
                                    <li><span class="insight-bullet"></span><span>Your highest spending day was <strong><?= analyticsEscape(date('l, M j', strtotime($highestDay['expense_date']))) ?></strong> at <?= analyticsMoney($highestDay['daily_total']) ?>.</span></li>
                                <?php endif; ?>
                                <?php if ($periodChange !== null): ?>
                                    <li><span class="insight-bullet"></span><span>Spending is <strong><?= number_format(abs($periodChange), 1) ?>% <?= $periodChange > 0 ? 'higher' : ($periodChange < 0 ? 'lower' : 'unchanged') ?></strong> than the preceding <?= number_format($rangeDays) ?>-day period.</span></li>
                                <?php elseif ($summary['total'] > 0): ?>
                                    <li><span class="insight-bullet"></span><span>There was no spending in the preceding period for a percentage comparison.</span></li>
                                <?php endif; ?>
                                <?php if ($budget !== null): ?>
                                    <li><span class="insight-bullet"></span><span>Your budget is <strong><?= analyticsEscape($budgetStatus) ?></strong> at <?= number_format($budgetPercentage, 1) ?>% used.</span></li>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                </div>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Insights are calculated from your recorded expenses.</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
