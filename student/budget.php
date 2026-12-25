<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Student';

function budgetEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function budgetMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function budgetMonthStart($month)
{
    if (!is_string($month) || !preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $month)) {
        return false;
    }

    return $month . '-01';
}

function budgetAmountValue($value)
{
    if (
        !is_string($value)
        || strlen($value) > 13
        || !preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', $value)
    ) {
        return false;
    }

    $amount = (float) $value;
    if (!is_finite($amount) || $amount <= 0 || $amount > 9999999999.99) {
        return false;
    }

    return $amount;
}

if (empty($_SESSION['budget_csrf_token'])) {
    $_SESSION['budget_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['budget_csrf_token'];
$currentMonth = date('Y-m');
$selectedMonth = isset($_GET['month']) && is_string($_GET['month'])
    ? $_GET['month']
    : $currentMonth;
$selectedMonthStart = budgetMonthStart($selectedMonth);
$errors = [];
$successMessage = '';
$postedAmount = '';
$databaseError = false;

if ($selectedMonthStart === false) {
    $errors[] = 'Choose a valid budget month.';
    $selectedMonth = $currentMonth;
    $selectedMonthStart = $currentMonth . '-01';
}

if (isset($_SESSION['budget_flash']) && is_array($_SESSION['budget_flash'])) {
    $successMessage = isset($_SESSION['budget_flash']['success'])
        ? (string) $_SESSION['budget_flash']['success']
        : '';
    unset($_SESSION['budget_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    $postedMonth = isset($_POST['budget_month']) && is_string($_POST['budget_month'])
        ? $_POST['budget_month']
        : '';
    $postedAmount = isset($_POST['budget_amount']) && is_string($_POST['budget_amount'])
        ? trim($_POST['budget_amount'])
        : '';
    $postedMonthStart = budgetMonthStart($postedMonth);
    $validatedAmount = budgetAmountValue($postedAmount);

    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your session expired. Refresh the page and submit again.';
    }
    if ($postedMonthStart === false) {
        $errors[] = 'Choose a valid budget month.';
    }
    if ($validatedAmount === false) {
        $errors[] = 'Budget amount must be greater than zero and have no more than two decimal places.';
    }

    if ($postedMonthStart !== false) {
        $selectedMonth = $postedMonth;
        $selectedMonthStart = $postedMonthStart;
    }

    if (!$errors) {
        $lockName = 'slefas_budget_' . $userId . '_' . str_replace('-', '', $postedMonth);
        $lockAcquired = false;

        try {
            $lockQuery = $pdo->prepare('SELECT GET_LOCK(:lock_name, 5)');
            $lockQuery->execute(['lock_name' => $lockName]);
            $lockAcquired = (int) $lockQuery->fetchColumn() === 1;

            if (!$lockAcquired) {
                $errors[] = 'The budget is being updated. Please wait a moment and try again.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $existingBudgetQuery = $pdo->prepare(
                        'SELECT budget_id
                         FROM budgets
                         WHERE user_id = :user_id
                           AND budget_month = :budget_month
                         ORDER BY budget_id DESC
                         LIMIT 1
                         FOR UPDATE'
                    );
                    $existingBudgetQuery->execute([
                        'user_id' => $userId,
                        'budget_month' => $postedMonthStart,
                    ]);
                    $existingBudgetId = $existingBudgetQuery->fetchColumn();

                    if ($existingBudgetId !== false) {
                        $saveBudgetQuery = $pdo->prepare(
                            'UPDATE budgets
                             SET budget_amount = :budget_amount
                             WHERE budget_id = :budget_id
                               AND user_id = :user_id
                               AND budget_month = :budget_month'
                        );
                        $saveBudgetQuery->execute([
                            'budget_amount' => $postedAmount,
                            'budget_id' => (int) $existingBudgetId,
                            'user_id' => $userId,
                            'budget_month' => $postedMonthStart,
                        ]);
                    } else {
                        $saveBudgetQuery = $pdo->prepare(
                            'INSERT INTO budgets (user_id, budget_month, budget_amount)
                             VALUES (:user_id, :budget_month, :budget_amount)'
                        );
                        $saveBudgetQuery->execute([
                            'user_id' => $userId,
                            'budget_month' => $postedMonthStart,
                            'budget_amount' => $postedAmount,
                        ]);
                    }

                    $pdo->commit();
                    $_SESSION['budget_csrf_token'] = bin2hex(random_bytes(32));
                    $_SESSION['budget_flash'] = ['success' => 'Monthly budget saved successfully.'];
                    header('Location: budget.php?month=' . rawurlencode($postedMonth));
                    exit;
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('SLEFAS monthly budget save failed: ' . $exception->getMessage());
                    if (isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1062) {
                        $errors[] = 'A budget already exists for this month. Refresh the page and update it.';
                    } else {
                        $errors[] = 'The budget could not be saved. Please try again later.';
                    }
                } finally {
                    if ($lockAcquired) {
                        try {
                            $releaseLock = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                            $releaseLock->execute(['lock_name' => $lockName]);
                        } catch (PDOException $exception) {
                            error_log('SLEFAS monthly budget lock release failed: ' . $exception->getMessage());
                        }
                    }
                }
            }
        } catch (PDOException $exception) {
            error_log('SLEFAS monthly budget lock failed: ' . $exception->getMessage());
            $errors[] = 'The budget could not be saved right now. Please try again later.';
        }
    }
}

$monthDate = new DateTimeImmutable($selectedMonthStart);
$nextMonthStart = $monthDate->modify('+1 month')->format('Y-m-d');
$monthLabel = $monthDate->format('F Y');
$budgetAmount = 0.0;
$hasBudget = false;
$totalExpenditure = 0.0;
$expenseCount = 0;
$budgetHistory = [];
$budgetReminders = [];
$unreadNotifications = 0;

try {
    $selectedBudgetQuery = $pdo->prepare(
        'SELECT budget_amount
         FROM budgets
         WHERE user_id = :user_id
           AND budget_month = :budget_month
         ORDER BY budget_id DESC
         LIMIT 1'
    );
    $selectedBudgetQuery->execute([
        'user_id' => $userId,
        'budget_month' => $selectedMonthStart,
    ]);
    $selectedBudget = $selectedBudgetQuery->fetchColumn();
    if ($selectedBudget !== false) {
        $hasBudget = true;
        $budgetAmount = (float) $selectedBudget;
    }

    $expenseSummaryQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(total_amount), 0) AS total_expenditure,
                COUNT(*) AS expense_count
         FROM expenses
         WHERE user_id = :user_id
           AND expense_date >= :month_start
           AND expense_date < :next_month_start'
    );
    $expenseSummaryQuery->execute([
        'user_id' => $userId,
        'month_start' => $selectedMonthStart,
        'next_month_start' => $nextMonthStart,
    ]);
    $expenseSummary = $expenseSummaryQuery->fetch(PDO::FETCH_ASSOC);
    if ($expenseSummary) {
        $totalExpenditure = (float) $expenseSummary['total_expenditure'];
        $expenseCount = (int) $expenseSummary['expense_count'];
    }

    $historyQuery = $pdo->prepare(
        'SELECT b.budget_month, b.budget_amount,
                COALESCE(SUM(e.total_amount), 0) AS total_expenditure
         FROM budgets b
         LEFT JOIN expenses e
           ON e.user_id = b.user_id
          AND e.expense_date >= b.budget_month
          AND e.expense_date < DATE_ADD(b.budget_month, INTERVAL 1 MONTH)
         WHERE b.user_id = :user_id
         GROUP BY b.budget_id, b.budget_month, b.budget_amount
         ORDER BY b.budget_month DESC, b.budget_id DESC'
    );
    $historyQuery->execute(['user_id' => $userId]);
    $budgetHistory = $historyQuery->fetchAll(PDO::FETCH_ASSOC);

    $reminderQuery = $pdo->prepare(
        "SELECT message, scheduled_for, created_at
         FROM notifications
         WHERE user_id = :user_id
           AND notification_type = 'budget_reminder'
           AND reference_month = :reference_month
         ORDER BY scheduled_for DESC, created_at DESC
         LIMIT 7"
    );
    $reminderQuery->execute([
        'user_id' => $userId,
        'reference_month' => $selectedMonthStart,
    ]);
    $budgetReminders = $reminderQuery->fetchAll(PDO::FETCH_ASSOC);

    $unreadQuery = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
           AND status = 'unread'"
    );
    $unreadQuery->execute(['user_id' => $userId]);
    $unreadNotifications = (int) $unreadQuery->fetchColumn();
} catch (PDOException $exception) {
    error_log('SLEFAS budget page query failed: ' . $exception->getMessage());
    $databaseError = true;
    $errors[] = 'Budget information could not be loaded. Please try again later.';
}

$remainingBalance = $budgetAmount - $totalExpenditure;
$budgetPercentage = $budgetAmount > 0
    ? ($totalExpenditure / $budgetAmount) * 100
    : 0;
$budgetProgress = min(100, max(0, $budgetPercentage));
if (!$hasBudget) {
    $budgetStatus = 'No Budget Set';
    $budgetStatusClass = 'status-none';
} elseif ($budgetPercentage >= 100) {
    $budgetStatus = 'Budget Exceeded';
    $budgetStatusClass = 'status-exceeded';
} elseif ($budgetPercentage >= 80) {
    $budgetStatus = 'Approaching Budget';
    $budgetStatusClass = 'status-approaching';
} else {
    $budgetStatus = 'On Track';
    $budgetStatusClass = 'status-track';
}

$nameParts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);
$avatarInitials = '';
if ($nameParts) {
    $avatarInitials = mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($nameParts) > 1) {
        $avatarInitials .= mb_strtoupper(mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8'), 'UTF-8');
    }
}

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
    <title>Budget Management | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/budget.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/budget.js" defer></script>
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
                <a class="nav-link active" href="budget.php" aria-current="page">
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
                    <?php if ($unreadNotifications > 0): ?><span class="nav-count"><?= $unreadNotifications ?></span><?php endif; ?>
                </a>
                <a class="nav-link" href="profile.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg>
                    <span>My Profile</span>
                </a>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <span class="avatar avatar-small"><?= budgetEscape($avatarInitials ?: 'S') ?></span>
                    <span class="sidebar-user-copy"><strong><?= budgetEscape($fullName) ?></strong><small>Student account</small></span>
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
                    <div class="header-user"><span class="avatar"><?= budgetEscape($avatarInitials ?: 'S') ?></span><span class="header-user-name"><?= budgetEscape($fullName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content budget-content">
                <section class="page-heading">
                    <div>
                        <p class="eyebrow">PLAN WITH CONFIDENCE</p>
                        <h1>Budget Management</h1>
                        <p class="page-subtitle">A clear view of your plan and spending for <?= budgetEscape($monthLabel) ?>.</p>
                    </div>
                    <a class="secondary-button budget-expense-link" href="add-expense.php">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        <span>Add Expense</span>
                    </a>
                </section>

                <?php if ($successMessage !== ''): ?>
                    <div class="budget-message budget-message-success" role="status"><?= budgetEscape($successMessage) ?></div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="budget-message budget-message-error" role="alert">
                        <ul>
                            <?php foreach (array_unique($errors) as $error): ?>
                                <li><?= budgetEscape($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <section class="summary-grid budget-summary" aria-label="Monthly budget summary">
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Monthly Budget</span><span class="summary-icon icon-gold"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 7.5 6 4h12l2 3.5M4 11h16"/><path d="M8 15.5h3"/></svg></span></div>
                        <p class="summary-value"><?= budgetMoney($budgetAmount) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-gold"></span> <?= $hasBudget ? 'Set for ' . budgetEscape($monthLabel) : 'No budget set for this month' ?></p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Total Expenditure</span><span class="summary-icon icon-coral"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5v14h14"/><path d="m8 9 4 3 3-2 4 4"/></svg></span></div>
                        <p class="summary-value"><?= budgetMoney($totalExpenditure) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-coral"></span> <?= number_format($expenseCount) ?> expense<?= $expenseCount === 1 ? '' : 's' ?> in <?= budgetEscape($monthLabel) ?></p>
                    </article>
                    <article class="summary-card summary-card-navy">
                        <div class="summary-topline"><span class="summary-label">Remaining Balance</span><span class="summary-icon icon-navy"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 7.5 6 4h12l2 3.5M4 11h16"/><path d="M8 15.5h3"/></svg></span></div>
                        <p class="summary-value <?= $remainingBalance < 0 ? 'negative-balance' : '' ?>"><?= budgetMoney($remainingBalance) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-light"></span> <?= $remainingBalance < 0 ? 'Over the set monthly budget' : 'Budget less actual expenditure' ?></p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Budget Used</span><span class="summary-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6 16V9M12 16V5M18 16v-4"/></svg></span></div>
                        <p class="summary-value"><?= $hasBudget ? number_format($budgetPercentage, 1) . '%' : '—' ?></p>
                        <div class="mini-progress" role="progressbar" aria-label="Budget used" aria-valuenow="<?= budgetEscape($budgetProgress) ?>" aria-valuemin="0" aria-valuemax="100">
                            <span style="width: <?= budgetEscape($budgetProgress) ?>%"></span>
                        </div>
                        <p class="summary-footnote"><?= $hasBudget ? 'of the monthly budget' : 'Set a budget to track usage' ?></p>
                    </article>
                </section>

                <div class="budget-grid">
                    <section class="panel budget-form-panel" aria-labelledby="budget-form-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">MONTHLY PLAN</p><h2 id="budget-form-title"><?= $hasBudget ? 'Update your budget' : 'Set a monthly budget' ?></h2></div>
                            <span class="form-step"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg> One budget per month</span>
                        </div>
                        <p class="budget-form-intro">Set one overall spending limit for the month. You can revise it any time.</p>
                        <form action="budget.php?month=<?= rawurlencode($selectedMonth) ?>" method="post" id="budget-form">
                            <input type="hidden" name="csrf_token" value="<?= budgetEscape($csrfToken) ?>">
                            <div class="budget-form-fields">
                                <div class="budget-field">
                                    <label for="budget-month">Budget month</label>
                                    <input id="budget-month" name="budget_month" type="month" value="<?= budgetEscape($selectedMonth) ?>" required>
                                </div>
                                <div class="budget-field">
                                    <label for="budget-amount">Budget amount <span>(GH₵)</span></label>
                                    <div class="currency-input">
                                        <span aria-hidden="true">GH₵</span>
                                        <input id="budget-amount" name="budget_amount" type="number" min="0.01" max="9999999999.99" step="0.01" value="<?= budgetEscape($postedAmount !== '' ? $postedAmount : ($hasBudget ? number_format($budgetAmount, 2, '.', '') : '')) ?>" placeholder="0.00" required>
                                    </div>
                                </div>
                            </div>
                            <div class="budget-form-footer">
                                <p>Students can still record expenses without setting a budget.</p>
                                <button class="primary-button" type="submit" id="save-budget-button">
                                    <span><?= $hasBudget ? 'Update Budget' : 'Save Budget' ?></span>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </button>
                            </div>
                            <p class="loading-indicator" id="budget-loading" role="status" hidden>Saving your budget…</p>
                        </form>
                    </section>

                    <aside class="panel reminder-panel" aria-labelledby="reminder-title">
                        <div class="reminder-heading">
                            <span class="reminder-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span>
                            <span class="reminder-label">BUDGET REMINDERS</span>
                        </div>
                        <h2 id="reminder-title"><?= $hasBudget ? 'Your monthly plan is set.' : 'Stay on top of your month.' ?></h2>
                        <p><?= $hasBudget ? 'You have a budget for ' . budgetEscape($monthLabel) . '. Reminders for this month stop once a budget exists.' : 'If you have not set a budget, the daily reminder task can prompt you until one is saved.' ?></p>
                        <div class="reminder-schedule-note">Automatic reminders require the included daily task to be configured in Windows Task Scheduler.</div>
                        <?php if ($budgetReminders): ?>
                            <div class="reminder-history">
                                <h3>Recent reminders</h3>
                                <?php foreach ($budgetReminders as $reminder): ?>
                                    <div class="reminder-history-item">
                                        <span class="reminder-history-dot" aria-hidden="true"></span>
                                        <span><?= budgetEscape($reminder['message']) ?></span>
                                        <time datetime="<?= budgetEscape($reminder['scheduled_for']) ?>"><?= budgetEscape(date('M j', strtotime($reminder['scheduled_for']))) ?></time>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </aside>
                </div>

                <section class="panel progress-panel" aria-labelledby="progress-title">
                    <div class="section-heading progress-heading">
                        <div><p class="eyebrow">MONTHLY PROGRESS</p><h2 id="progress-title"><?= budgetEscape($monthLabel) ?> budget overview</h2></div>
                        <span class="status-pill <?= budgetEscape($budgetStatusClass) ?>"><span></span><?= budgetEscape($budgetStatus) ?></span>
                    </div>
                    <div class="progress-numbers">
                        <div><span class="progress-detail-label">Total budget</span><strong><?= budgetMoney($budgetAmount) ?></strong></div>
                        <div><span class="progress-detail-label">Total expenses</span><strong><?= budgetMoney($totalExpenditure) ?></strong></div>
                        <div><span class="progress-detail-label">Remaining balance</span><strong class="<?= $remainingBalance < 0 ? 'negative-balance' : '' ?>"><?= budgetMoney($remainingBalance) ?></strong></div>
                        <div class="progress-percent"><strong><?= $hasBudget ? number_format($budgetPercentage, 1) . '%' : '—' ?></strong><span>used</span></div>
                    </div>
                    <div class="budget-track-wrap">
                        <div class="budget-track <?= $budgetPercentage >= 100 ? 'budget-track-exceeded' : ($budgetPercentage >= 80 ? 'budget-track-approaching' : '') ?>" role="progressbar" aria-label="Monthly budget progress" aria-valuenow="<?= budgetEscape($budgetProgress) ?>" aria-valuemin="0" aria-valuemax="100">
                            <span class="budget-fill" style="width: <?= budgetEscape($budgetProgress) ?>%"></span>
                            <span class="warning-marker" aria-hidden="true"></span>
                        </div>
                        <div class="budget-scale"><span>GH₵0</span><span class="warning-caption">80% alert</span><span><?= budgetMoney($budgetAmount) ?></span></div>
                    </div>
                    <?php if (!$hasBudget): ?>
                        <p class="no-budget-note">Set a monthly budget above to see your progress. Your spending remains available in My Expenses.</p>
                    <?php endif; ?>
                </section>

                <section class="panel budget-history-panel" aria-labelledby="history-title">
                    <div class="section-heading history-heading">
                        <div><p class="eyebrow">YOUR MONTHLY RECORD</p><h2 id="history-title">Budget history</h2><p class="history-subtitle">Select a month to review its budget and actual expenditure.</p></div>
                        <label class="history-month-control" for="history-month">View a month
                            <input id="history-month" type="month" value="<?= budgetEscape($selectedMonth) ?>">
                        </label>
                    </div>
                    <?php if ($budgetHistory): ?>
                        <div class="table-scroll budget-history-scroll">
                            <table class="budget-history-table">
                                <thead>
                                    <tr><th scope="col">Month</th><th scope="col">Budget Amount</th><th scope="col">Total Expenditure</th><th scope="col">Remaining Balance</th><th scope="col">Percentage Used</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($budgetHistory as $history): ?>
                                        <?php
                                        $historyMonthDate = new DateTimeImmutable($history['budget_month']);
                                        $historyBudget = (float) $history['budget_amount'];
                                        $historyExpenditure = (float) $history['total_expenditure'];
                                        $historyRemaining = $historyBudget - $historyExpenditure;
                                        $historyPercentage = $historyBudget > 0
                                            ? ($historyExpenditure / $historyBudget) * 100
                                            : 0;
                                        $historyMonthValue = $historyMonthDate->format('Y-m');
                                        ?>
                                        <tr>
                                            <td><a class="history-month-link" href="budget.php?month=<?= rawurlencode($historyMonthValue) ?>" <?= $historyMonthValue === $selectedMonth ? 'aria-current="page"' : '' ?>><?= budgetEscape($historyMonthDate->format('F Y')) ?></a></td>
                                            <td><?= budgetMoney($historyBudget) ?></td>
                                            <td><?= budgetMoney($historyExpenditure) ?></td>
                                            <td class="<?= $historyRemaining < 0 ? 'negative-balance' : '' ?>"><?= budgetMoney($historyRemaining) ?></td>
                                            <td><span class="history-percentage"><?= number_format($historyPercentage, 1) ?>%</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="budget-history-empty">
                            <span class="empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 4.5h14v16H5zM8 8h8M8 12h8M8 16h5"/></svg></span>
                            <p>No monthly budgets recorded yet.</p>
                            <small>Your saved monthly plans will appear here.</small>
                        </div>
                    <?php endif; ?>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Built for better financial wellbeing.</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
