<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Student';

function addExpenseEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function addExpenseValidDate($value)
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

function addExpenseDecimal($value, $integerDigits)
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

if (empty($_SESSION['expenses_csrf_token'])) {
    $_SESSION['expenses_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['expenses_csrf_token'];
$errors = [];
$formValues = [
    'item_name' => '',
    'category_id' => '',
    'quantity' => '1',
    'unit_price' => '',
    'unit_of_measure' => '',
    'expense_date' => date('Y-m-d'),
    'description' => '',
];

try {
    $categoriesQuery = $pdo->query(
        'SELECT category_id, category_name
         FROM categories
         ORDER BY category_name ASC'
    );
    $categories = $categoriesQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('SLEFAS add expense category query failed: ' . $exception->getMessage());
    $categories = [];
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
    foreach ($formValues as $field => $default) {
        if (isset($_POST[$field]) && is_string($_POST[$field])) {
            $formValues[$field] = trim($_POST[$field]);
        }
    }

    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your session expired. Refresh the page and submit again.';
    }

    $categoryId = filter_var(
        $formValues['category_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $quantity = addExpenseDecimal($formValues['quantity'], 8);
    $unitPrice = addExpenseDecimal($formValues['unit_price'], 10);

    if ($formValues['item_name'] === '' || mb_strlen($formValues['item_name'], 'UTF-8') > 150) {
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
    if (mb_strlen($formValues['unit_of_measure'], 'UTF-8') > 30) {
        $errors[] = 'Unit of measure must be 30 characters or fewer.';
    }
    if (!addExpenseValidDate($formValues['expense_date'])) {
        $errors[] = 'Enter a valid expense date.';
    }
    if (mb_strlen($formValues['description'], 'UTF-8') > 2000) {
        $errors[] = 'Description must be 2,000 characters or fewer.';
    }

    if (!$errors) {
        try {
            $insertExpense = $pdo->prepare(
                'INSERT INTO expenses
                    (user_id, category_id, item_name, quantity, unit_price,
                     unit_of_measure, expense_date, description)
                 VALUES
                    (:user_id, :category_id, :item_name, :quantity, :unit_price,
                     :unit_of_measure, :expense_date, :description)'
            );
            $insertExpense->execute([
                'user_id' => $userId,
                'category_id' => (int) $categoryId,
                'item_name' => $formValues['item_name'],
                'quantity' => $formValues['quantity'],
                'unit_price' => $formValues['unit_price'],
                'unit_of_measure' => $formValues['unit_of_measure'] === ''
                    ? null
                    : $formValues['unit_of_measure'],
                'expense_date' => $formValues['expense_date'],
                'description' => $formValues['description'] === ''
                    ? null
                    : $formValues['description'],
            ]);

            $_SESSION['expenses_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['expenses_flash'] = ['success' => 'Expense added successfully.'];
            header('Location: expenses.php');
            exit;
        } catch (PDOException $exception) {
            error_log('SLEFAS expense insert failed: ' . $exception->getMessage());
            $errors[] = 'The expense could not be saved. Please review the details and try again.';
        }
    }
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
    <title>Add Expense | SLEFAS</title>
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
                <a class="nav-link" href="expenses.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16M4 12h16M4 18.5h16"/><circle cx="7" cy="5.5" r="1"/><circle cx="7" cy="12" r="1"/><circle cx="7" cy="18.5" r="1"/></svg>
                    <span>My Expenses</span>
                </a>
                <a class="nav-link active" href="add-expense.php" aria-current="page">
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
                    <span class="avatar avatar-small"><?= addExpenseEscape($avatarInitials ?: 'S') ?></span>
                    <span class="sidebar-user-copy"><strong><?= addExpenseEscape($fullName) ?></strong><small>Student account</small></span>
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
                    <div class="header-user"><span class="avatar"><?= addExpenseEscape($avatarInitials ?: 'S') ?></span><span class="header-user-name"><?= addExpenseEscape($fullName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content expenses-content">
                <section class="page-heading">
                    <div>
                        <p class="eyebrow">KEEP YOUR RECORDS CURRENT</p>
                        <h1>Add an expense</h1>
                        <p class="page-subtitle">Record a purchase and keep your spending picture up to date.</p>
                    </div>
                    <a class="secondary-button heading-secondary-button" href="expenses.php">Back to expenses</a>
                </section>

                <?php if ($errors): ?>
                    <div class="expense-message message-error" role="alert" aria-live="polite">
                        <strong>Please check the following:</strong>
                        <ul>
                            <?php foreach (array_unique($errors) as $error): ?>
                                <li><?= addExpenseEscape($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="add-expense-layout">
                    <section class="panel add-expense-panel" aria-labelledby="add-expense-title">
                        <div class="section-heading add-form-heading">
                            <div><p class="eyebrow">EXPENSE DETAILS</p><h2 id="add-expense-title">What did you spend on?</h2></div>
                            <span class="form-step">01 <span>/</span> 01</span>
                        </div>
                        <?php if (!$categories): ?>
                            <div class="expense-message message-error" role="alert">No expense categories are available right now, so an expense cannot be recorded.</div>
                        <?php else: ?>
                            <form action="add-expense.php" method="post" id="add-expense-form">
                                <input type="hidden" name="csrf_token" value="<?= addExpenseEscape($csrfToken) ?>">
                                <div class="edit-form-grid add-form-grid">
                                    <div class="form-field form-field-wide">
                                        <label for="item-name">Item name</label>
                                        <input id="item-name" name="item_name" type="text" maxlength="150" value="<?= addExpenseEscape($formValues['item_name']) ?>" placeholder="e.g. Weekly groceries" required autofocus>
                                    </div>
                                    <div class="form-field">
                                        <label for="category-id">Category</label>
                                        <select id="category-id" name="category_id" required>
                                            <option value="">Choose a category</option>
                                            <?php foreach ($categories as $category): ?>
                                                <option value="<?= (int) $category['category_id'] ?>" <?= $formValues['category_id'] === (string) $category['category_id'] ? 'selected' : '' ?>><?= addExpenseEscape($category['category_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-field">
                                        <label for="expense-date">Date</label>
                                        <input id="expense-date" name="expense_date" type="date" value="<?= addExpenseEscape($formValues['expense_date']) ?>" required>
                                    </div>
                                    <div class="form-field">
                                        <label for="quantity">Quantity</label>
                                        <input id="quantity" name="quantity" type="number" min="0.01" max="99999999.99" step="0.01" value="<?= addExpenseEscape($formValues['quantity']) ?>" required data-total-quantity>
                                    </div>
                                    <div class="form-field">
                                        <label for="unit-price">Unit price <span class="field-unit">(GH₵)</span></label>
                                        <input id="unit-price" name="unit_price" type="number" min="0" max="9999999999.99" step="0.01" value="<?= addExpenseEscape($formValues['unit_price']) ?>" placeholder="0.00" required data-total-price>
                                    </div>
                                    <div class="form-field">
                                        <label for="unit-of-measure">Unit of measure <span class="optional-label">Optional</span></label>
                                        <input id="unit-of-measure" name="unit_of_measure" type="text" maxlength="30" value="<?= addExpenseEscape($formValues['unit_of_measure']) ?>" placeholder="e.g. items, kg">
                                    </div>
                                    <div class="form-field form-field-wide">
                                        <label for="description">Description <span class="optional-label">Optional</span></label>
                                        <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Add a note about this expense"><?= addExpenseEscape($formValues['description']) ?></textarea>
                                    </div>
                                </div>

                                <div class="calculated-total add-calculated-total">
                                    <span><span class="total-label">Calculated total</span><small>Quantity × unit price. The database calculates the saved total.</small></span>
                                    <strong id="add-total-preview">GH₵0.00</strong>
                                </div>
                                <div class="add-form-actions">
                                    <a class="secondary-button" href="expenses.php">Cancel</a>
                                    <button class="primary-button" type="submit" id="add-expense-submit">
                                        <span>Save expense</span>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </section>
                    <aside class="panel expense-tip-panel">
                        <span class="tip-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M12 3.5a7 7 0 0 0-4.4 12.45c.8.65 1.4 1.5 1.5 2.55h5.8c.1-1.05.7-1.9 1.5-2.55A7 7 0 0 0 12 3.5Z"/><path d="M9.5 21h5M10 18.5h4M12 7v4l2.5 1.5"/></svg>
                        </span>
                        <p class="eyebrow">A QUICK TIP</p>
                        <h2>Small details make a difference.</h2>
                        <p>Use a clear item name and the right category to make your expense history easier to search and understand.</p>
                        <div class="tip-divider"></div>
                        <p class="tip-note">The total is calculated from quantity and unit price when you save. It cannot be entered or edited directly.</p>
                    </aside>
                </div>
                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Built for better financial wellbeing.</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
