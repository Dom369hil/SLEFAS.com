<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Student';

function expensesEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function expensesMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function expensesValidDate($value)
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

function expensesDecimal($value, $integerDigits)
{
    if (!is_string($value) || strlen($value) > $integerDigits + 3) {
        return false;
    }

    $pattern = '/\A\d{1,' . (int) $integerDigits . '}(?:\.\d{1,2})?\z/';
    if (!preg_match($pattern, $value)) {
        return false;
    }

    return (float) $value;
}

function expensesPageUrl($page, $filters)
{
    $query = $filters;
    $query['page'] = $page;

    return 'expenses.php?' . http_build_query($query);
}

if (empty($_SESSION['expenses_csrf_token'])) {
    $_SESSION['expenses_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['expenses_csrf_token'];
$errors = [];
$successMessage = '';
$editValues = null;
$editExpenseId = null;

if (
    isset($_SESSION['expenses_flash'])
    && is_array($_SESSION['expenses_flash'])
) {
    $successMessage = isset($_SESSION['expenses_flash']['success'])
        ? (string) $_SESSION['expenses_flash']['success']
        : '';
    $errors = isset($_SESSION['expenses_flash']['errors']) && is_array($_SESSION['expenses_flash']['errors'])
        ? $_SESSION['expenses_flash']['errors']
        : [];
    unset($_SESSION['expenses_flash']);
}

$databaseError = false;

try {
    $categoryQuery = $pdo->query(
        'SELECT category_id, category_name
         FROM categories
         ORDER BY category_name ASC'
    );
    $categories = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('SLEFAS expenses category query failed: ' . $exception->getMessage());
    $categories = [];
    $databaseError = true;
    $errors[] = 'Expense categories could not be loaded. Please try again later.';
}

$categoryIds = [];
foreach ($categories as $category) {
    $categoryIds[(int) $category['category_id']] = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? $_POST['action']
        : '';
    $postedId = isset($_POST['expense_id']) && is_string($_POST['expense_id'])
        ? filter_var($_POST['expense_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;

    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    } elseif (!in_array($action, ['update', 'delete'], true) || $postedId === false) {
        $errors[] = 'The requested expense could not be processed.';
    } elseif ($action === 'delete') {
        try {
            $deleteQuery = $pdo->prepare(
                'DELETE FROM expenses
                 WHERE expense_id = :expense_id
                   AND user_id = :user_id'
            );
            $deleteQuery->execute([
                'expense_id' => (int) $postedId,
                'user_id' => $userId,
            ]);

            if ($deleteQuery->rowCount() === 1) {
                $_SESSION['expenses_flash'] = ['success' => 'Expense deleted successfully.'];
                header('Location: expenses.php');
                exit;
            }

            $errors[] = 'That expense could not be found or deleted.';
        } catch (PDOException $exception) {
            error_log('SLEFAS expense delete failed: ' . $exception->getMessage());
            $errors[] = 'The expense could not be deleted. Please try again.';
        }
    } elseif ($action === 'update') {
        $editExpenseId = (int) $postedId;
        $editValues = [
            'item_name' => isset($_POST['item_name']) && is_string($_POST['item_name'])
                ? trim($_POST['item_name'])
                : '',
            'category_id' => isset($_POST['category_id']) && is_string($_POST['category_id'])
                ? $_POST['category_id']
                : '',
            'quantity' => isset($_POST['quantity']) && is_string($_POST['quantity'])
                ? trim($_POST['quantity'])
                : '',
            'unit_price' => isset($_POST['unit_price']) && is_string($_POST['unit_price'])
                ? trim($_POST['unit_price'])
                : '',
            'unit_of_measure' => isset($_POST['unit_of_measure']) && is_string($_POST['unit_of_measure'])
                ? trim($_POST['unit_of_measure'])
                : '',
            'expense_date' => isset($_POST['expense_date']) && is_string($_POST['expense_date'])
                ? $_POST['expense_date']
                : '',
            'description' => isset($_POST['description']) && is_string($_POST['description'])
                ? trim($_POST['description'])
                : '',
        ];

        try {
            $ownedExpenseQuery = $pdo->prepare(
                'SELECT expense_id
                 FROM expenses
                 WHERE expense_id = :expense_id
                   AND user_id = :user_id
                 LIMIT 1'
            );
            $ownedExpenseQuery->execute([
                'expense_id' => $editExpenseId,
                'user_id' => $userId,
            ]);
            $isOwnedExpense = $ownedExpenseQuery->fetchColumn() !== false;
        } catch (PDOException $exception) {
            error_log('SLEFAS expense ownership check failed: ' . $exception->getMessage());
            $isOwnedExpense = false;
            $errors[] = 'The expense could not be loaded. Please try again.';
        }

        if (!$isOwnedExpense && !$errors) {
            $errors[] = 'That expense could not be found or updated.';
        }

        if ($isOwnedExpense) {
            $categoryId = filter_var(
                $editValues['category_id'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $quantity = expensesDecimal($editValues['quantity'], 8);
            $unitPrice = expensesDecimal($editValues['unit_price'], 10);

            if ($editValues['item_name'] === '' || mb_strlen($editValues['item_name'], 'UTF-8') > 150) {
                $errors[] = 'Enter an item name of up to 150 characters.';
            }
            if ($categoryId === false || !isset($categoryIds[(int) $categoryId])) {
                $errors[] = 'Choose a valid expense category.';
            }
            if ($quantity === false || $quantity <= 0) {
                $errors[] = 'Quantity must be greater than zero and have no more than two decimal places.';
            }
            if ($unitPrice === false || $unitPrice < 0) {
                $errors[] = 'Unit price must be zero or more and have no more than two decimal places.';
            }
            if ($quantity !== false && $unitPrice !== false && $quantity * $unitPrice > 9999999999.99) {
                $errors[] = 'Quantity multiplied by unit price exceeds the supported total amount.';
            }
            if (mb_strlen($editValues['unit_of_measure'], 'UTF-8') > 30) {
                $errors[] = 'Unit of measure must be 30 characters or fewer.';
            }
            if (!expensesValidDate($editValues['expense_date'])) {
                $errors[] = 'Enter a valid expense date.';
            }
            if (mb_strlen($editValues['description'], 'UTF-8') > 2000) {
                $errors[] = 'Description must be 2,000 characters or fewer.';
            }

            if (!$errors) {
                try {
                    $updateQuery = $pdo->prepare(
                        'UPDATE expenses
                         SET category_id = :category_id,
                             item_name = :item_name,
                             quantity = :quantity,
                             unit_price = :unit_price,
                             unit_of_measure = :unit_of_measure,
                             expense_date = :expense_date,
                             description = :description
                         WHERE expense_id = :expense_id
                           AND user_id = :user_id'
                    );
                    $updateQuery->execute([
                        'category_id' => (int) $categoryId,
                        'item_name' => $editValues['item_name'],
                        'quantity' => $editValues['quantity'],
                        'unit_price' => $editValues['unit_price'],
                        'unit_of_measure' => $editValues['unit_of_measure'] === ''
                            ? null
                            : $editValues['unit_of_measure'],
                        'expense_date' => $editValues['expense_date'],
                        'description' => $editValues['description'] === ''
                            ? null
                            : $editValues['description'],
                        'expense_id' => $editExpenseId,
                        'user_id' => $userId,
                    ]);

                    $_SESSION['expenses_flash'] = ['success' => 'Expense updated successfully.'];
                    header('Location: expenses.php');
                    exit;
                } catch (PDOException $exception) {
                    error_log('SLEFAS expense update failed: ' . $exception->getMessage());
                    $errors[] = 'The expense could not be updated. Please try again.';
                }
            }
        }
    }
}

$filterValues = [
    'q' => isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '',
    'category' => isset($_GET['category']) && is_string($_GET['category']) ? $_GET['category'] : '',
    'from' => isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : '',
    'to' => isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : '',
    'min_amount' => isset($_GET['min_amount']) && is_string($_GET['min_amount']) ? trim($_GET['min_amount']) : '',
    'max_amount' => isset($_GET['max_amount']) && is_string($_GET['max_amount']) ? trim($_GET['max_amount']) : '',
];
$pageNumber = isset($_GET['page']) && is_string($_GET['page'])
    ? filter_var($_GET['page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : 1;
$pageNumber = $pageNumber === false ? 1 : (int) $pageNumber;
$filterErrors = [];

if (strlen($filterValues['q']) > 150) {
    $filterErrors[] = 'Search text must be 150 characters or fewer.';
    $filterValues['q'] = '';
}

$selectedCategory = null;
if ($filterValues['category'] !== '') {
    $selectedCategory = filter_var(
        $filterValues['category'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($selectedCategory === false || !isset($categoryIds[(int) $selectedCategory])) {
        $filterErrors[] = 'Choose a valid category filter.';
        $selectedCategory = null;
        $filterValues['category'] = '';
    }
}

$validFrom = $filterValues['from'] === '' || expensesValidDate($filterValues['from']);
$validTo = $filterValues['to'] === '' || expensesValidDate($filterValues['to']);
if (!$validFrom) {
    $filterErrors[] = 'Enter a valid start date.';
    $filterValues['from'] = '';
}
if (!$validTo) {
    $filterErrors[] = 'Enter a valid end date.';
    $filterValues['to'] = '';
}
if ($validFrom && $validTo && $filterValues['from'] !== '' && $filterValues['to'] !== '' && $filterValues['from'] > $filterValues['to']) {
    $filterErrors[] = 'Start date must be on or before end date.';
    $filterValues['from'] = '';
    $filterValues['to'] = '';
}

$minimumAmount = null;
$maximumAmount = null;
if ($filterValues['min_amount'] !== '') {
    $minimumAmount = expensesDecimal($filterValues['min_amount'], 10);
    if ($minimumAmount === false) {
        $filterErrors[] = 'Enter a valid minimum amount with up to two decimal places.';
        $filterValues['min_amount'] = '';
    }
}
if ($filterValues['max_amount'] !== '') {
    $maximumAmount = expensesDecimal($filterValues['max_amount'], 10);
    if ($maximumAmount === false) {
        $filterErrors[] = 'Enter a valid maximum amount with up to two decimal places.';
        $filterValues['max_amount'] = '';
    }
}
if ($minimumAmount !== null && $maximumAmount !== null && $minimumAmount > $maximumAmount) {
    $filterErrors[] = 'Minimum amount must not exceed maximum amount.';
    $minimumAmount = null;
    $maximumAmount = null;
    $filterValues['min_amount'] = '';
    $filterValues['max_amount'] = '';
}

$errors = array_merge($errors, $filterErrors);
$filters = [];
$filterParameters = ['user_id' => $userId];

if ($filterValues['q'] !== '') {
    $filters[] = 'e.item_name LIKE :item_search';
    $filterParameters['item_search'] = '%' . $filterValues['q'] . '%';
}
if ($selectedCategory !== null) {
    $filters[] = 'e.category_id = :category_id';
    $filterParameters['category_id'] = (int) $selectedCategory;
}
if ($filterValues['from'] !== '') {
    $filters[] = 'e.expense_date >= :from_date';
    $filterParameters['from_date'] = $filterValues['from'];
}
if ($filterValues['to'] !== '') {
    $filters[] = 'e.expense_date <= :to_date';
    $filterParameters['to_date'] = $filterValues['to'];
}
if ($minimumAmount !== null) {
    $filters[] = 'e.total_amount >= :minimum_amount';
    $filterParameters['minimum_amount'] = $minimumAmount;
}
if ($maximumAmount !== null) {
    $filters[] = 'e.total_amount <= :maximum_amount';
    $filterParameters['maximum_amount'] = $maximumAmount;
}

$whereSql = 'e.user_id = :user_id';
if ($filters) {
    $whereSql .= ' AND ' . implode(' AND ', $filters);
}

$summary = [
    'total' => 0,
    'count' => 0,
    'highest' => 0,
    'average' => 0,
];
$expenses = [];
$totalPages = 1;
$pageSize = 10;

try {
    $summaryQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(total_amount), 0) AS total_amount,
                COUNT(*) AS transaction_count,
                COALESCE(MAX(total_amount), 0) AS highest_expense,
                COALESCE(AVG(total_amount), 0) AS average_expense
         FROM expenses
         WHERE user_id = :user_id'
    );
    $summaryQuery->execute(['user_id' => $userId]);
    $summaryRow = $summaryQuery->fetch(PDO::FETCH_ASSOC);
    if ($summaryRow) {
        $summary = [
            'total' => (float) $summaryRow['total_amount'],
            'count' => (int) $summaryRow['transaction_count'],
            'highest' => (float) $summaryRow['highest_expense'],
            'average' => (float) $summaryRow['average_expense'],
        ];
    }

    $countQuery = $pdo->prepare(
        'SELECT COUNT(*)
         FROM expenses e
         WHERE ' . $whereSql
    );
    $countQuery->execute($filterParameters);
    $filteredCount = (int) $countQuery->fetchColumn();
    $totalPages = max(1, (int) ceil($filteredCount / $pageSize));
    $pageNumber = min($pageNumber, $totalPages);
    $offset = ($pageNumber - 1) * $pageSize;

    $expensesQuery = $pdo->prepare(
        'SELECT e.expense_id, e.item_name, e.category_id, c.category_name,
                e.quantity, e.unit_price, e.total_amount, e.unit_of_measure,
                e.expense_date, e.description
         FROM expenses e
         INNER JOIN categories c ON c.category_id = e.category_id
         WHERE ' . $whereSql . '
         ORDER BY e.expense_date DESC, e.created_at DESC, e.expense_id DESC
         LIMIT :page_size OFFSET :page_offset'
    );
    foreach ($filterParameters as $name => $value) {
        $expensesQuery->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $expensesQuery->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
    $expensesQuery->bindValue(':page_offset', $offset, PDO::PARAM_INT);
    $expensesQuery->execute();
    $expenses = $expensesQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('SLEFAS expenses list query failed: ' . $exception->getMessage());
    $databaseError = true;
    $errors[] = 'Expenses could not be loaded. Please try again later.';
    $expenses = [];
}

$filtersActive = $filterValues['q'] !== ''
    || $filterValues['category'] !== ''
    || $filterValues['from'] !== ''
    || $filterValues['to'] !== ''
    || $filterValues['min_amount'] !== ''
    || $filterValues['max_amount'] !== '';
$filterQuery = http_build_query(array_filter($filterValues, function ($value) {
    return $value !== '';
}));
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
    <title>My Expenses | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/expenses.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/expenses.js" defer></script>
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
                <a class="nav-link active" href="expenses.php" aria-current="page">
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
                </a>
                <a class="nav-link" href="profile.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg>
                    <span>My Profile</span>
                </a>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <span class="avatar avatar-small"><?= expensesEscape($avatarInitials ?: 'S') ?></span>
                    <span class="sidebar-user-copy"><strong><?= expensesEscape($fullName) ?></strong><small>Student account</small></span>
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
                    </a>
                    <div class="header-user"><span class="avatar"><?= expensesEscape($avatarInitials ?: 'S') ?></span><span class="header-user-name"><?= expensesEscape($fullName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content expenses-content">
                <section class="page-heading">
                    <div>
                        <p class="eyebrow">YOUR SPENDING HISTORY</p>
                        <h1>My Expenses</h1>
                        <p class="page-subtitle">Review, search, and manage your recorded expenses.</p>
                    </div>
                    <a class="primary-button" href="add-expense.php">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        <span>Add Expense</span>
                    </a>
                </section>

                <?php if ($successMessage !== ''): ?>
                    <div class="expense-message message-success" role="status"><?= expensesEscape($successMessage) ?></div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="expense-message message-error" role="alert">
                        <ul>
                            <?php foreach (array_unique($errors) as $error): ?>
                                <li><?= expensesEscape($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($databaseError): ?>
                    <div class="expense-message message-error" role="alert">Some expense information is currently unavailable.</div>
                <?php endif; ?>

                <section class="summary-grid expenses-summary" aria-label="Expense summary">
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Total Expenses</span><span class="summary-icon icon-gold"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 7.5 6 4h12l2 3.5M4 11h16"/><path d="M8 15.5h3"/></svg></span></div>
                        <p class="summary-value"><?= expensesMoney($summary['total']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-gold"></span> Across your recorded expenses</p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Number of Transactions</span><span class="summary-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5.5h14M5 12h14M5 18.5h14"/><circle cx="3.5" cy="5.5" r=".5"/><circle cx="3.5" cy="12" r=".5"/><circle cx="3.5" cy="18.5" r=".5"/></svg></span></div>
                        <p class="summary-value"><?= number_format($summary['count']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-gold"></span> Total transactions recorded</p>
                    </article>
                    <article class="summary-card">
                        <div class="summary-topline"><span class="summary-label">Highest Single Expense</span><span class="summary-icon icon-coral"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19h14M7 15l4-4 3 2 5-7"/><path d="M14 6h5v5"/></svg></span></div>
                        <p class="summary-value"><?= expensesMoney($summary['highest']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-coral"></span> Largest single transaction</p>
                    </article>
                    <article class="summary-card summary-card-navy">
                        <div class="summary-topline"><span class="summary-label">Average Expense</span><span class="summary-icon icon-navy"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/><path d="M8 4v16M16 4v16"/></svg></span></div>
                        <p class="summary-value"><?= expensesMoney($summary['average']) ?></p>
                        <p class="summary-footnote"><span class="metric-dot dot-light"></span> Average per transaction</p>
                    </article>
                </section>

                <section class="panel filters-panel" aria-labelledby="filters-title">
                    <div class="section-heading">
                        <div><p class="eyebrow">FIND A TRANSACTION</p><h2 id="filters-title">Search &amp; filters</h2></div>
                    </div>
                    <form class="expense-filters" action="expenses.php" method="get" id="expense-filters">
                        <div class="filter-field filter-search">
                            <label for="filter-q">Item name</label>
                            <div class="search-input-wrap">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.3"/><path d="m15.5 15.5 4.2 4.2"/></svg>
                                <input id="filter-q" name="q" type="search" maxlength="150" value="<?= expensesEscape($filterValues['q']) ?>" placeholder="Search expenses">
                            </div>
                        </div>
                        <div class="filter-field">
                            <label for="filter-category">Category</label>
                            <select id="filter-category" name="category">
                                <option value="">All categories</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['category_id'] ?>" <?= (string) $filterValues['category'] === (string) $category['category_id'] ? 'selected' : '' ?>><?= expensesEscape($category['category_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-field">
                            <label for="filter-from">From date</label>
                            <input id="filter-from" name="from" type="date" value="<?= expensesEscape($filterValues['from']) ?>">
                        </div>
                        <div class="filter-field">
                            <label for="filter-to">To date</label>
                            <input id="filter-to" name="to" type="date" value="<?= expensesEscape($filterValues['to']) ?>">
                        </div>
                        <div class="filter-field">
                            <label for="filter-min">Min amount (GH₵)</label>
                            <input id="filter-min" name="min_amount" type="number" min="0" step="0.01" value="<?= expensesEscape($filterValues['min_amount']) ?>" placeholder="0.00">
                        </div>
                        <div class="filter-field">
                            <label for="filter-max">Max amount (GH₵)</label>
                            <input id="filter-max" name="max_amount" type="number" min="0" step="0.01" value="<?= expensesEscape($filterValues['max_amount']) ?>" placeholder="Any">
                        </div>
                        <div class="filter-actions">
                            <button class="primary-button filter-submit" type="submit" id="filter-submit">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                                <span>Apply Filters</span>
                            </button>
                            <a class="secondary-button" href="expenses.php">Clear Filters</a>
                        </div>
                    </form>
                </section>

                <section class="panel expense-table-panel" aria-labelledby="expense-table-title" aria-busy="<?= $databaseError ? 'true' : 'false' ?>">
                    <div class="table-heading section-heading">
                        <div>
                            <p class="eyebrow">PERSONAL RECORDS</p>
                            <h2 id="expense-table-title">All expenses</h2>
                            <p class="table-subtitle"><?= number_format($filteredCount ?? 0) ?> result<?= ($filteredCount ?? 0) === 1 ? '' : 's' ?><?= $filtersActive ? ' matching your filters' : '' ?></p>
                        </div>
                        <span class="period-chip">Page <?= $pageNumber ?> of <?= $totalPages ?></span>
                    </div>

                    <p class="loading-indicator" id="loading-indicator" role="status" hidden>Loading expenses…</p>
                    <?php if (!$databaseError && $expenses): ?>
                        <div class="table-scroll expense-table-scroll">
                            <table class="expense-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Item Name</th>
                                        <th scope="col">Category</th>
                                        <th scope="col">Quantity</th>
                                        <th scope="col">Unit Price</th>
                                        <th scope="col">Total Amount</th>
                                        <th scope="col">Date</th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($expenses as $expense): ?>
                                        <tr>
                                            <td><span class="expense-item-name"><?= expensesEscape($expense['item_name']) ?></span><?php if ($expense['description']): ?><small class="expense-description"><?= expensesEscape($expense['description']) ?></small><?php endif; ?></td>
                                            <td><span class="category-tag"><?= expensesEscape($expense['category_name']) ?></span></td>
                                            <td><?= expensesEscape(rtrim(rtrim(number_format((float) $expense['quantity'], 2, '.', ''), '0'), '.')) ?><?= $expense['unit_of_measure'] ? ' ' . expensesEscape($expense['unit_of_measure']) : '' ?></td>
                                            <td><?= expensesMoney($expense['unit_price']) ?></td>
                                            <td class="expense-total"><?= expensesMoney($expense['total_amount']) ?></td>
                                            <td><?= expensesEscape(date('M j, Y', strtotime($expense['expense_date']))) ?></td>
                                            <td>
                                                <div class="row-actions">
                                                    <button
                                                        class="row-action edit-expense"
                                                        type="button"
                                                        aria-label="Edit <?= expensesEscape($expense['item_name']) ?>"
                                                        data-expense-id="<?= (int) $expense['expense_id'] ?>"
                                                        data-item-name="<?= expensesEscape($expense['item_name']) ?>"
                                                        data-category-id="<?= (int) $expense['category_id'] ?>"
                                                        data-quantity="<?= expensesEscape($expense['quantity']) ?>"
                                                        data-unit-price="<?= expensesEscape($expense['unit_price']) ?>"
                                                        data-unit-of-measure="<?= expensesEscape($expense['unit_of_measure']) ?>"
                                                        data-expense-date="<?= expensesEscape($expense['expense_date']) ?>"
                                                        data-description="<?= expensesEscape($expense['description']) ?>"
                                                    >Edit</button>
                                                    <form action="expenses.php<?= $filterQuery !== '' ? '?' . expensesEscape($filterQuery) : '' ?>" method="post" class="delete-form">
                                                        <input type="hidden" name="csrf_token" value="<?= expensesEscape($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="expense_id" value="<?= (int) $expense['expense_id'] ?>">
                                                        <button class="row-action row-action-delete" type="submit">Delete</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($totalPages > 1): ?>
                            <nav class="pagination" aria-label="Expense pages">
                                <?php if ($pageNumber > 1): ?>
                                    <a class="page-button" href="<?= expensesEscape(expensesPageUrl($pageNumber - 1, $filterValues)) ?>" aria-label="Previous page">‹</a>
                                <?php else: ?>
                                    <span class="page-button page-disabled" aria-disabled="true">‹</span>
                                <?php endif; ?>
                                <?php
                                $firstPage = max(1, $pageNumber - 2);
                                $lastPage = min($totalPages, $pageNumber + 2);
                                for ($page = $firstPage; $page <= $lastPage; $page++):
                                ?>
                                    <a class="page-button <?= $page === $pageNumber ? 'page-active' : '' ?>" href="<?= expensesEscape(expensesPageUrl($page, $filterValues)) ?>" <?= $page === $pageNumber ? 'aria-current="page"' : '' ?>><?= $page ?></a>
                                <?php endfor; ?>
                                <?php if ($pageNumber < $totalPages): ?>
                                    <a class="page-button" href="<?= expensesEscape(expensesPageUrl($pageNumber + 1, $filterValues)) ?>" aria-label="Next page">›</a>
                                <?php else: ?>
                                    <span class="page-button page-disabled" aria-disabled="true">›</span>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php elseif (!$databaseError): ?>
                        <?php if ($filtersActive): ?>
                            <div class="empty-state expenses-empty">
                                <span class="empty-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.3"/><path d="m15.5 15.5 4.2 4.2"/></svg></span>
                                <p>No expenses match these filters.</p>
                                <small>Try changing your search or clearing the filters.</small>
                                <a class="secondary-button" href="expenses.php">Clear Filters</a>
                            </div>
                        <?php else: ?>
                            <div class="empty-state expenses-empty">
                                <span class="empty-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 7.5 6 4h12l2 3.5M4 11h16"/></svg></span>
                                <p>No expenses recorded yet.</p>
                                <small>Add your first expense to start tracking your spending.</small>
                                <a class="primary-button" href="add-expense.php">Add Expense</a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Built for better financial wellbeing.</span></footer>
            </div>
        </main>
    </div>

    <div class="modal-backdrop" id="edit-modal" aria-hidden="true">
        <section class="edit-modal" role="dialog" aria-modal="true" aria-labelledby="edit-modal-title">
            <div class="modal-heading">
                <div><p class="eyebrow">UPDATE YOUR RECORD</p><h2 id="edit-modal-title">Edit expense</h2></div>
                <button class="modal-close" type="button" id="close-edit-modal" aria-label="Close edit expense dialog">×</button>
            </div>
            <form action="expenses.php<?= $filterQuery !== '' ? '?' . expensesEscape($filterQuery) : '' ?>" method="post" id="edit-expense-form">
                <input type="hidden" name="csrf_token" value="<?= expensesEscape($csrfToken) ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="expense_id" id="edit-expense-id" value="<?= $editExpenseId ? (int) $editExpenseId : '' ?>">
                <div class="edit-form-grid">
                    <div class="form-field form-field-wide">
                        <label for="edit-item-name">Item name</label>
                        <input id="edit-item-name" name="item_name" type="text" maxlength="150" required value="<?= expensesEscape($editValues['item_name'] ?? '') ?>">
                    </div>
                    <div class="form-field">
                        <label for="edit-category-id">Category</label>
                        <select id="edit-category-id" name="category_id" required>
                            <option value="">Choose category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int) $category['category_id'] ?>" <?= isset($editValues['category_id']) && (string) $editValues['category_id'] === (string) $category['category_id'] ? 'selected' : '' ?>><?= expensesEscape($category['category_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="edit-expense-date">Date</label>
                        <input id="edit-expense-date" name="expense_date" type="date" required value="<?= expensesEscape($editValues['expense_date'] ?? '') ?>">
                    </div>
                    <div class="form-field">
                        <label for="edit-quantity">Quantity</label>
                        <input id="edit-quantity" name="quantity" type="number" min="0.01" max="99999999.99" step="0.01" required value="<?= expensesEscape($editValues['quantity'] ?? '') ?>">
                    </div>
                    <div class="form-field">
                        <label for="edit-unit-price">Unit price (GH₵)</label>
                        <input id="edit-unit-price" name="unit_price" type="number" min="0" max="9999999999.99" step="0.01" required value="<?= expensesEscape($editValues['unit_price'] ?? '') ?>">
                    </div>
                    <div class="form-field">
                        <label for="edit-unit-of-measure">Unit of measure <span class="optional-label">Optional</span></label>
                        <input id="edit-unit-of-measure" name="unit_of_measure" type="text" maxlength="30" value="<?= expensesEscape($editValues['unit_of_measure'] ?? '') ?>" placeholder="e.g. items, kg">
                    </div>
                    <div class="form-field form-field-wide">
                        <label for="edit-description">Description <span class="optional-label">Optional</span></label>
                        <textarea id="edit-description" name="description" rows="3" maxlength="2000"><?= expensesEscape($editValues['description'] ?? '') ?></textarea>
                    </div>
                </div>
                <p class="calculated-total">Total amount <strong id="edit-total-preview">GH₵0.00</strong><small>Automatically calculated from quantity × unit price.</small></p>
                <div class="modal-actions">
                    <button class="secondary-button" type="button" id="cancel-edit-modal">Cancel</button>
                    <button class="primary-button" type="submit" id="save-expense-button">Save changes</button>
                </div>
            </form>
        </section>
    </div>
    <script id="edit-form-state" type="application/json"><?= json_encode([
        'open' => $editValues !== null,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</body>
</html>
