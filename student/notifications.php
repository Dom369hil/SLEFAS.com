<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Student';

function notificationsEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function notificationsDateTime($value)
{
    $timestamp = strtotime((string) $value);

    return $timestamp === false
        ? (string) $value
        : date('M j, Y · g:i A', $timestamp);
}

function notificationsIsoDateTime($value)
{
    $timestamp = strtotime((string) $value);

    return $timestamp === false ? '' : date('c', $timestamp);
}

function notificationsKind($type)
{
    switch (strtolower((string) $type)) {
        case 'budget_reminder':
            return ['class' => 'budget-reminder', 'label' => 'Budget reminder', 'icon' => 'calendar'];
        case 'budget_approaching':
        case 'budget_warning':
        case 'budget_approaching_limit':
            return ['class' => 'budget-approaching', 'label' => 'Budget approaching', 'icon' => 'chart'];
        case 'budget_exceeded':
            return ['class' => 'budget-exceeded', 'label' => 'Budget exceeded', 'icon' => 'alert'];
        case 'expense':
        case 'expense_update':
        case 'expense_added':
        case 'expense_updated':
            return ['class' => 'expense-update', 'label' => 'Expense update', 'icon' => 'receipt'];
        case 'general':
        case 'system':
        case 'system_update':
        default:
            return ['class' => 'system', 'label' => 'System notification', 'icon' => 'bell'];
    }
}

function notificationsIcon($icon)
{
    switch ($icon) {
        case 'calendar':
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16M8 14h3"/></svg>';
        case 'chart':
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg>';
        case 'alert':
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2.8 19h18.4L12 3Z"/><path d="M12 9v4M12 16.5h.01"/></svg>';
        case 'receipt':
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg>';
        case 'bell':
        default:
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>';
    }
}

$filterOptions = ['all', 'unread', 'read'];
$filter = isset($_GET['filter']) && is_string($_GET['filter'])
    ? $_GET['filter']
    : 'all';
if (!in_array($filter, $filterOptions, true)) {
    $filter = 'all';
}

$requestedPage = isset($_GET['page']) && is_string($_GET['page'])
    ? filter_var($_GET['page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : 1;
$currentPage = $requestedPage === false ? 1 : (int) $requestedPage;
$pageSize = 20;
$csrfSessionKey = 'notifications_csrf_token';
if (empty($_SESSION[$csrfSessionKey]) || !is_string($_SESSION[$csrfSessionKey])) {
    $_SESSION[$csrfSessionKey] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION[$csrfSessionKey];
$errors = [];
$successMessage = '';
$databaseError = false;

if (
    isset($_SESSION['notifications_flash'])
    && is_array($_SESSION['notifications_flash'])
) {
    $successMessage = isset($_SESSION['notifications_flash']['success'])
        ? (string) $_SESSION['notifications_flash']['success']
        : '';
    unset($_SESSION['notifications_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? $_POST['action']
        : '';
    $postedFilter = isset($_POST['filter']) && is_string($_POST['filter'])
        ? $_POST['filter']
        : 'all';
    $redirectFilter = in_array($postedFilter, $filterOptions, true) ? $postedFilter : 'all';
    $actionMessage = '';

    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'mark_all_read') {
        try {
            $markAllRead = $pdo->prepare(
                "UPDATE notifications
                 SET status = 'read'
                 WHERE user_id = :user_id
                   AND status = 'unread'"
            );
            $markAllRead->execute(['user_id' => $userId]);
            $actionMessage = $markAllRead->rowCount() > 0
                ? 'All notifications have been marked as read.'
                : 'There are no unread notifications.';
        } catch (PDOException $exception) {
            error_log('SLEFAS mark-all-notifications action failed: ' . $exception->getMessage());
            $errors[] = 'Notifications could not be updated. Please try again later.';
        }
    } elseif (in_array($action, ['mark_read', 'mark_unread', 'delete'], true)) {
        $notificationIdValue = isset($_POST['notification_id']) && is_string($_POST['notification_id'])
            ? filter_var($_POST['notification_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($notificationIdValue === false) {
            $errors[] = 'Choose a valid notification.';
        } else {
            $notificationId = (int) $notificationIdValue;

            try {
                if ($action === 'delete') {
                    $deleteNotification = $pdo->prepare(
                        'DELETE FROM notifications
                         WHERE notification_id = :notification_id
                           AND user_id = :user_id'
                    );
                    $deleteNotification->execute([
                        'notification_id' => $notificationId,
                        'user_id' => $userId,
                    ]);
                    if ($deleteNotification->rowCount() !== 1) {
                        $errors[] = 'That notification could not be found.';
                    } else {
                        $actionMessage = 'Notification deleted.';
                    }
                } else {
                    $targetStatus = $action === 'mark_read' ? 'read' : 'unread';
                    $updateNotification = $pdo->prepare(
                        'UPDATE notifications
                         SET status = :status
                         WHERE notification_id = :notification_id
                           AND user_id = :user_id'
                    );
                    $updateNotification->execute([
                        'status' => $targetStatus,
                        'notification_id' => $notificationId,
                        'user_id' => $userId,
                    ]);

                    if ($updateNotification->rowCount() === 1) {
                        $actionMessage = $targetStatus === 'read'
                            ? 'Notification marked as read.'
                            : 'Notification marked as unread.';
                    } else {
                        $checkNotification = $pdo->prepare(
                            'SELECT status
                             FROM notifications
                             WHERE notification_id = :notification_id
                               AND user_id = :user_id'
                        );
                        $checkNotification->execute([
                            'notification_id' => $notificationId,
                            'user_id' => $userId,
                        ]);
                        $existingStatus = $checkNotification->fetchColumn();

                        if ($existingStatus === $targetStatus) {
                            $actionMessage = $targetStatus === 'read'
                                ? 'Notification is already marked as read.'
                                : 'Notification is already marked as unread.';
                        } else {
                            $errors[] = 'That notification could not be found.';
                        }
                    }
                }
            } catch (PDOException $exception) {
                error_log('SLEFAS notification action failed: ' . $exception->getMessage());
                $errors[] = 'That notification could not be updated. Please try again later.';
            }
        }
    } else {
        $errors[] = 'Choose a valid notification action.';
    }

    if ($actionMessage !== '' && !$errors) {
        $_SESSION[$csrfSessionKey] = bin2hex(random_bytes(32));
        $_SESSION['notifications_flash'] = ['success' => $actionMessage];
        header('Location: notifications.php?filter=' . rawurlencode($redirectFilter));
        exit;
    }
}

$notificationCounts = ['total' => 0, 'unread' => 0, 'read' => 0];
$filterCount = 0;
$totalPages = 1;
$notifications = [];

try {
    $countsQuery = $pdo->prepare(
        "SELECT COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN status = 'unread' THEN 1 ELSE 0 END), 0) AS unread_count,
                COALESCE(SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END), 0) AS read_count
         FROM notifications
         WHERE user_id = :user_id"
    );
    $countsQuery->execute(['user_id' => $userId]);
    $countRow = $countsQuery->fetch(PDO::FETCH_ASSOC);
    if ($countRow) {
        $notificationCounts = [
            'total' => (int) $countRow['total_count'],
            'unread' => (int) $countRow['unread_count'],
            'read' => (int) $countRow['read_count'],
        ];
    }

    $filterSql = $filter === 'all' ? '' : ' AND status = :status';
    $filterCountQuery = $pdo->prepare(
        'SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id' . $filterSql
    );
    $filterCountParameters = ['user_id' => $userId];
    if ($filter !== 'all') {
        $filterCountParameters['status'] = $filter;
    }
    $filterCountQuery->execute($filterCountParameters);
    $filterCount = (int) $filterCountQuery->fetchColumn();
    $totalPages = max(1, (int) ceil($filterCount / $pageSize));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $pageSize;

    $notificationQuery = $pdo->prepare(
        'SELECT notification_id, notification_type, message, status, created_at
         FROM notifications
         WHERE user_id = :user_id' . $filterSql . '
         ORDER BY created_at DESC, notification_id DESC
         LIMIT :page_size OFFSET :page_offset'
    );
    $notificationQuery->bindValue(':user_id', $userId, PDO::PARAM_INT);
    if ($filter !== 'all') {
        $notificationQuery->bindValue(':status', $filter, PDO::PARAM_STR);
    }
    $notificationQuery->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
    $notificationQuery->bindValue(':page_offset', $offset, PDO::PARAM_INT);
    $notificationQuery->execute();
    $notifications = $notificationQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('SLEFAS notifications page query failed: ' . $exception->getMessage());
    $databaseError = true;
    $errors[] = 'Notifications could not be loaded. Please try again later.';
}

$nameParts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);
$avatarInitials = '';
if ($nameParts) {
    $avatarInitials = mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($nameParts) > 1) {
        $avatarInitials .= mb_strtoupper(mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8'), 'UTF-8');
    }
}

$filterLabels = [
    'all' => ['label' => 'All notifications', 'count' => $notificationCounts['total']],
    'unread' => ['label' => 'Unread', 'count' => $notificationCounts['unread']],
    'read' => ['label' => 'Read', 'count' => $notificationCounts['read']],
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
    <title>Notifications | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/notifications.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/notifications.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Main navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>
            <p class="nav-caption">WORKSPACE</p>
            <nav class="main-nav">
                <a class="nav-link" href="dashboard.php"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg><span>Dashboard</span></a>
                <a class="nav-link" href="expenses.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16M4 12h16M4 18.5h16"/><circle cx="7" cy="5.5" r="1"/><circle cx="7" cy="12" r="1"/><circle cx="7" cy="18.5" r="1"/></svg><span>My Expenses</span></a>
                <a class="nav-link" href="add-expense.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v8M8 12h8"/></svg><span>Add Expense</span></a>
                <a class="nav-link" href="budget.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9.5M12 16V5.5M17.5 16v-4"/><path d="m5 7 6-3 5 4 3-2"/></svg><span>Budget Management</span></a>
                <a class="nav-link" href="analytics.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg><span>Financial Analytics</span></a>
                <a class="nav-link" href="reports.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg><span>Reports</span></a>
            </nav>
            <p class="nav-caption nav-caption-secondary">ACCOUNT</p>
            <nav class="main-nav">
                <a class="nav-link active" href="notifications.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span>Notifications</span><?php if ($notificationCounts['unread'] > 0): ?><span class="nav-count"><?= $notificationCounts['unread'] ?></span><?php endif; ?></a>
                <a class="nav-link" href="profile.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg><span>My Profile</span></a>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-user"><span class="avatar avatar-small"><?= notificationsEscape($avatarInitials ?: 'S') ?></span><span class="sidebar-user-copy"><strong><?= notificationsEscape($fullName) ?></strong><small>Student account</small></span></div>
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
                    <a class="icon-button notification-button" href="notifications.php" aria-label="View notifications"><?php if ($notificationCounts['unread'] > 0): ?><span class="notification-dot" aria-hidden="true"></span><?php endif; ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></a>
                    <div class="header-user"><span class="avatar"><?= notificationsEscape($avatarInitials ?: 'S') ?></span><span class="header-user-name"><?= notificationsEscape($fullName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content notifications-content">
                <section class="page-heading">
                    <div><p class="eyebrow">STAY UP TO DATE</p><h1>Notifications</h1><p class="page-subtitle">Review your account updates, expense activity, and budget reminders.</p></div>
                    <?php if ($notificationCounts['unread'] > 0 && !$databaseError): ?>
                        <form class="mark-all-form" method="post" action="notifications.php">
                            <input type="hidden" name="csrf_token" value="<?= notificationsEscape($csrfToken) ?>">
                            <input type="hidden" name="action" value="mark_all_read">
                            <input type="hidden" name="filter" value="<?= notificationsEscape($filter) ?>">
                            <button class="notification-button-secondary" type="submit">Mark all as read</button>
                        </form>
                    <?php endif; ?>
                </section>

                <?php if ($successMessage !== ''): ?><div class="notifications-flash success" role="status"><?= notificationsEscape($successMessage) ?></div><?php endif; ?>
                <?php if ($errors): ?><div class="notifications-flash error" role="alert"><?php foreach (array_unique($errors) as $error): ?><p><?= notificationsEscape($error) ?></p><?php endforeach; ?></div><?php endif; ?>

                <?php if ($databaseError): ?>
                    <section class="panel notifications-load-error" role="alert">
                        <span class="notifications-empty-icon" aria-hidden="true"><?= notificationsIcon('alert') ?></span>
                        <h2>Notifications are unavailable</h2>
                        <p>Please refresh this page in a moment. Your notifications have not been changed.</p>
                    </section>
                <?php else: ?>
                    <section class="notifications-summary" aria-label="Notification summary">
                        <article class="summary-card">
                            <div class="notifications-summary-top"><span class="summary-label">Total notifications</span><span class="notifications-summary-icon"><?= notificationsIcon('bell') ?></span></div>
                            <strong class="summary-value"><?= number_format($notificationCounts['total']) ?></strong>
                            <span class="summary-footnote">All account updates</span>
                        </article>
                        <article class="summary-card notifications-unread-card">
                            <div class="notifications-summary-top"><span class="summary-label">Unread</span><span class="notifications-summary-icon"><?= notificationsIcon('alert') ?></span></div>
                            <strong class="summary-value"><?= number_format($notificationCounts['unread']) ?></strong>
                            <span class="summary-footnote">Needs your attention</span>
                        </article>
                        <article class="summary-card">
                            <div class="notifications-summary-top"><span class="summary-label">Read</span><span class="notifications-summary-icon"><?= notificationsIcon('receipt') ?></span></div>
                            <strong class="summary-value"><?= number_format($notificationCounts['read']) ?></strong>
                            <span class="summary-footnote">Already reviewed</span>
                        </article>
                    </section>

                    <section class="panel notifications-panel" aria-labelledby="notification-list-title">
                        <div class="notifications-toolbar">
                            <div>
                                <p class="eyebrow">YOUR ACTIVITY</p>
                                <h2 id="notification-list-title">Notification inbox</h2>
                                <p class="notifications-subtitle"><?= number_format($filterCount) ?> <?= $filterCount === 1 ? 'notification' : 'notifications' ?> shown</p>
                            </div>
                            <nav class="notification-filters" aria-label="Filter notifications">
                                <?php foreach ($filterLabels as $filterKey => $filterLabel): ?>
                                    <a class="notification-filter<?= $filter === $filterKey ? ' is-active' : '' ?>" href="notifications.php?filter=<?= notificationsEscape($filterKey) ?>"<?= $filter === $filterKey ? ' aria-current="page"' : '' ?>>
                                        <?= notificationsEscape($filterLabel['label']) ?><span><?= number_format($filterLabel['count']) ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </nav>
                        </div>

                        <?php if ($notifications): ?>
                            <div class="notifications-list">
                                <?php foreach ($notifications as $notification): ?>
                                    <?php
                                    $kind = notificationsKind($notification['notification_type']);
                                    $isUnread = $notification['status'] === 'unread';
                                    ?>
                                    <article class="notifications-entry<?= $isUnread ? ' is-unread' : '' ?>">
                                        <span class="notifications-entry-icon type-<?= notificationsEscape($kind['class']) ?>"><?= notificationsIcon($kind['icon']) ?></span>
                                        <div class="notifications-entry-content">
                                            <div class="notifications-entry-heading">
                                                <span class="notification-type type-label-<?= notificationsEscape($kind['class']) ?>"><?= notificationsEscape($kind['label']) ?></span>
                                                <span class="notification-status<?= $isUnread ? ' status-unread' : ' status-read' ?>"><span aria-hidden="true"></span><?= $isUnread ? 'Unread' : 'Read' ?></span>
                                            </div>
                                            <p class="notifications-message"><?= nl2br(notificationsEscape($notification['message']), false) ?></p>
                                            <time class="notifications-time" datetime="<?= notificationsEscape(notificationsIsoDateTime($notification['created_at'])) ?>"><?= notificationsEscape(notificationsDateTime($notification['created_at'])) ?></time>
                                        </div>
                                        <div class="notifications-entry-actions">
                                            <form method="post" action="notifications.php" class="notification-action-form">
                                                <input type="hidden" name="csrf_token" value="<?= notificationsEscape($csrfToken) ?>">
                                                <input type="hidden" name="filter" value="<?= notificationsEscape($filter) ?>">
                                                <input type="hidden" name="notification_id" value="<?= (int) $notification['notification_id'] ?>">
                                                <input type="hidden" name="action" value="<?= $isUnread ? 'mark_read' : 'mark_unread' ?>">
                                                <button class="notification-action-button" type="submit" aria-label="<?= $isUnread ? 'Mark notification as read' : 'Mark notification as unread' ?>"><?= $isUnread ? 'Mark read' : 'Mark unread' ?></button>
                                            </form>
                                            <form method="post" action="notifications.php" class="notification-action-form" data-confirm="Delete this notification? This cannot be undone.">
                                                <input type="hidden" name="csrf_token" value="<?= notificationsEscape($csrfToken) ?>">
                                                <input type="hidden" name="filter" value="<?= notificationsEscape($filter) ?>">
                                                <input type="hidden" name="notification_id" value="<?= (int) $notification['notification_id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button class="notification-delete-button" type="submit" aria-label="Delete notification"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5.5 7l1 13h11l1-13M9 7V4h6v3"/></svg></button>
                                            </form>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($totalPages > 1): ?>
                                <nav class="notifications-pagination" aria-label="Notification pages">
                                    <span>Page <?= $currentPage ?> of <?= $totalPages ?></span>
                                    <div>
                                        <?php if ($currentPage > 1): ?><a href="notifications.php?filter=<?= notificationsEscape($filter) ?>&amp;page=<?= $currentPage - 1 ?>">Previous</a><?php endif; ?>
                                        <?php if ($currentPage < $totalPages): ?><a href="notifications.php?filter=<?= notificationsEscape($filter) ?>&amp;page=<?= $currentPage + 1 ?>">Next</a><?php endif; ?>
                                    </div>
                                </nav>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="notifications-empty">
                                <span class="notifications-empty-icon" aria-hidden="true"><?= notificationsIcon('bell') ?></span>
                                <h3><?= $filter === 'all' ? 'You’re all caught up' : 'No ' . notificationsEscape($filter) . ' notifications' ?></h3>
                                <p><?= $filter === 'all' ? 'New account updates and budget reminders will appear here.' : 'Try another filter to see more of your notifications.' ?></p>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Budget reminders require the scheduled task to be configured.</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
