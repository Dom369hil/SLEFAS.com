<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$csrfSessionKey = 'profile_csrf_token';
if (empty($_SESSION[$csrfSessionKey]) || !is_string($_SESSION[$csrfSessionKey])) {
    $_SESSION[$csrfSessionKey] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION[$csrfSessionKey];
$errors = [];
$successMessage = '';
$databaseError = false;
$activeForm = '';
$postedFullName = '';
$postedUsername = '';
$postedEmail = '';
$profile = false;
$unreadNotifications = 0;

function profileEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function profileInitials($name)
{
    $nameParts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$nameParts) {
        return 'S';
    }

    $initials = mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($nameParts) > 1) {
        $initials .= mb_strtoupper(
            mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8'),
            'UTF-8'
        );
    }

    return $initials;
}

try {
    $profileQuery = $pdo->prepare(
        'SELECT user_id, full_name, username, email, password_hash,
                role, account_status, created_at
         FROM users
         WHERE user_id = :user_id
           AND role = :role
         LIMIT 1'
    );
    $profileQuery->execute([
        'user_id' => $userId,
        'role' => 'student',
    ]);
    $profile = $profileQuery->fetch(PDO::FETCH_ASSOC);

    if (!$profile) {
        slefasRedirectToLogin('Your account could not be verified. Please sign in again.');
    }

    $unreadQuery = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
           AND status = 'unread'"
    );
    $unreadQuery->execute(['user_id' => $userId]);
    $unreadNotifications = (int) $unreadQuery->fetchColumn();
} catch (PDOException $exception) {
    error_log('SLEFAS profile load failed: ' . $exception->getMessage());
    $databaseError = true;
    $errors[] = 'Profile information could not be loaded. Please try again later.';
}

if (
    isset($_SESSION['profile_flash'])
    && is_array($_SESSION['profile_flash'])
) {
    $successMessage = isset($_SESSION['profile_flash']['success'])
        ? (string) $_SESSION['profile_flash']['success']
        : '';
    unset($_SESSION['profile_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$databaseError && $profile) {
    $postedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? $_POST['action']
        : '';

    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your session expired. Refresh the page and submit again.';
    } elseif ($action === 'update_profile') {
        $activeForm = 'profile';
        $postedFullName = isset($_POST['full_name']) && is_string($_POST['full_name'])
            ? trim($_POST['full_name'])
            : '';
        $postedUsername = isset($_POST['username']) && is_string($_POST['username'])
            ? trim($_POST['username'])
            : '';
        $postedEmail = isset($_POST['email']) && is_string($_POST['email'])
            ? trim($_POST['email'])
            : '';

        if ($postedFullName === '' || mb_strlen($postedFullName, 'UTF-8') > 100) {
            $errors[] = 'Enter your full name using no more than 100 characters.';
        }
        if (
            mb_strlen($postedUsername, 'UTF-8') < 3
            || mb_strlen($postedUsername, 'UTF-8') > 50
            || !preg_match('/\A[a-zA-Z0-9._-]+\z/', $postedUsername)
        ) {
            $errors[] = 'Username must be 3–50 characters and use only letters, numbers, periods, underscores, or hyphens.';
        }
        if (
            $postedEmail === ''
            || mb_strlen($postedEmail, 'UTF-8') > 150
            || filter_var($postedEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $errors[] = 'Enter a valid email address using no more than 150 characters.';
        }

        if (!$errors) {
            try {
                $duplicateQuery = $pdo->prepare(
                    'SELECT username, email
                     FROM users
                     WHERE user_id <> :user_id
                       AND (username = :username OR email = :email)'
                );
                $duplicateQuery->execute([
                    'user_id' => $userId,
                    'username' => $postedUsername,
                    'email' => $postedEmail,
                ]);
                $duplicates = $duplicateQuery->fetchAll(PDO::FETCH_ASSOC);
                $usernameTaken = false;
                $emailTaken = false;
                foreach ($duplicates as $duplicate) {
                    if (strcasecmp((string) $duplicate['username'], $postedUsername) === 0) {
                        $usernameTaken = true;
                    }
                    if (strcasecmp((string) $duplicate['email'], $postedEmail) === 0) {
                        $emailTaken = true;
                    }
                }

                if ($usernameTaken) {
                    $errors[] = 'That username is already in use. Choose another one.';
                }
                if ($emailTaken) {
                    $errors[] = 'That email address is already in use. Choose another one.';
                }

                if (!$errors) {
                    $updateProfile = $pdo->prepare(
                        'UPDATE users
                         SET full_name = :full_name,
                             username = :username,
                             email = :email
                         WHERE user_id = :user_id
                           AND role = :role'
                    );
                    $updateProfile->execute([
                        'full_name' => $postedFullName,
                        'username' => $postedUsername,
                        'email' => $postedEmail,
                        'user_id' => $userId,
                        'role' => 'student',
                    ]);

                    $_SESSION['full_name'] = $postedFullName;
                    $_SESSION[$csrfSessionKey] = bin2hex(random_bytes(32));
                    $_SESSION['profile_flash'] = ['success' => 'Your profile has been updated.'];
                    header('Location: profile.php');
                    exit;
                }
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $errors[] = 'That username or email address is already in use. Choose another one.';
                } else {
                    error_log('SLEFAS profile update failed: ' . $exception->getMessage());
                    $errors[] = 'Your profile could not be updated. Please try again later.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $activeForm = 'password';
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password'])
            ? $_POST['current_password']
            : '';
        $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password'])
            ? $_POST['new_password']
            : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
            ? $_POST['confirm_password']
            : '';

        if ($currentPassword === '') {
            $errors[] = 'Enter your current password.';
        }
        if (strlen($newPassword) < 8) {
            $errors[] = 'Your new password must be at least 8 characters long.';
        }
        if (strlen($newPassword) > 4096) {
            $errors[] = 'Your new password is too long.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'The new password and confirmation do not match.';
        }
        if (!$errors && !password_verify($currentPassword, (string) $profile['password_hash'])) {
            $errors[] = 'Your current password is incorrect.';
        }

        if (!$errors) {
            try {
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                if ($passwordHash === false) {
                    throw new RuntimeException('Password hashing failed.');
                }

                $updatePassword = $pdo->prepare(
                    'UPDATE users
                     SET password_hash = :password_hash
                     WHERE user_id = :user_id
                       AND role = :role'
                );
                $updatePassword->execute([
                    'password_hash' => $passwordHash,
                    'user_id' => $userId,
                    'role' => 'student',
                ]);

                $_SESSION[$csrfSessionKey] = bin2hex(random_bytes(32));
                $_SESSION['profile_flash'] = ['success' => 'Your password has been changed successfully.'];
                header('Location: profile.php');
                exit;
            } catch (PDOException $exception) {
                error_log('SLEFAS password change failed: ' . $exception->getMessage());
                $errors[] = 'Your password could not be changed. Please try again later.';
            } catch (RuntimeException $exception) {
                error_log('SLEFAS password hashing failed: ' . $exception->getMessage());
                $errors[] = 'Your password could not be changed. Please try again later.';
            }
        }
    } else {
        $errors[] = 'Choose a valid profile action.';
    }
}

if ($profile) {
    if ($activeForm !== 'profile') {
        $postedFullName = (string) $profile['full_name'];
        $postedUsername = (string) $profile['username'];
        $postedEmail = (string) $profile['email'];
    }
    $fullName = $activeForm === 'profile' ? $postedFullName : (string) $profile['full_name'];
    $avatarInitials = profileInitials($fullName);
}

$accountCreated = '';
if ($profile) {
    $createdTimestamp = strtotime((string) $profile['created_at']);
    $accountCreated = $createdTimestamp === false
        ? (string) $profile['created_at']
        : date('F j, Y', $createdTimestamp);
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
    <title>My Profile | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/profile.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/profile.js" defer></script>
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
                <a class="nav-link" href="notifications.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span>Notifications</span><?php if ($unreadNotifications > 0): ?><span class="nav-count"><?= $unreadNotifications ?></span><?php endif; ?></a>
                <a class="nav-link active" href="profile.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg><span>My Profile</span></a>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-user"><span class="avatar avatar-small"><?= profileEscape(isset($avatarInitials) ? $avatarInitials : 'S') ?></span><span class="sidebar-user-copy"><strong><?= profileEscape(isset($fullName) ? $fullName : 'Student') ?></strong><small>Student account</small></span></div>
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
                    <a class="icon-button notification-button" href="notifications.php" aria-label="View notifications"><?php if ($unreadNotifications > 0): ?><span class="notification-dot" aria-hidden="true"></span><?php endif; ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></a>
                    <div class="header-user"><span class="avatar"><?= profileEscape(isset($avatarInitials) ? $avatarInitials : 'S') ?></span><span class="header-user-name"><?= profileEscape(isset($fullName) ? $fullName : 'Student') ?></span></div>
                </div>
            </header>

            <div class="dashboard-content profile-content">
                <section class="page-heading">
                    <div><p class="eyebrow">ACCOUNT SETTINGS</p><h1>My Profile</h1><p class="page-subtitle">Manage your account details and keep your sign-in secure.</p></div>
                </section>

                <?php if ($successMessage !== ''): ?><div class="profile-feedback success" role="status"><?= profileEscape($successMessage) ?></div><?php endif; ?>
                <?php if ($errors): ?><div class="profile-feedback error" role="alert"><?php foreach (array_unique($errors) as $error): ?><p><?= profileEscape($error) ?></p><?php endforeach; ?></div><?php endif; ?>

                <?php if ($databaseError || !$profile): ?>
                    <section class="panel profile-load-error" role="alert">
                        <span class="profile-error-mark" aria-hidden="true">!</span>
                        <h2>Profile is unavailable</h2>
                        <p>Please refresh this page in a moment. Your account information has not been changed.</p>
                    </section>
                <?php else: ?>
                    <section class="profile-identity panel" aria-label="Account overview">
                        <span class="profile-avatar"><?= profileEscape($avatarInitials) ?></span>
                        <div class="profile-identity-copy">
                            <p class="eyebrow">STUDENT ACCOUNT</p>
                            <h2><?= profileEscape($profile['full_name']) ?></h2>
                            <p>@<?= profileEscape($profile['username']) ?></p>
                        </div>
                        <div class="profile-badges">
                            <span class="profile-badge role-badge"><?= profileEscape(ucfirst((string) $profile['role'])) ?></span>
                            <span class="profile-badge status-badge status-<?= profileEscape(strtolower((string) $profile['account_status'])) ?>"><span aria-hidden="true"></span><?= profileEscape(ucfirst((string) $profile['account_status'])) ?></span>
                        </div>
                    </section>

                    <div class="profile-grid">
                        <section class="panel profile-section" aria-labelledby="personal-info-title">
                            <div class="profile-section-heading">
                                <span class="profile-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg></span>
                                <div><p class="eyebrow">YOUR DETAILS</p><h2 id="personal-info-title">Personal information</h2><p>Update the name and contact details on your account.</p></div>
                            </div>
                            <form id="profile-form" class="profile-form" method="post" action="profile.php" novalidate>
                                <input type="hidden" name="csrf_token" value="<?= profileEscape($csrfToken) ?>">
                                <input type="hidden" name="action" value="update_profile">
                                <div class="profile-field">
                                    <label for="full-name">Full name</label>
                                    <input id="full-name" name="full_name" type="text" maxlength="100" autocomplete="name" value="<?= profileEscape($postedFullName) ?>" required>
                                    <span class="field-error" data-error-for="full_name"></span>
                                </div>
                                <div class="profile-field">
                                    <label for="username">Username</label>
                                    <input id="username" name="username" type="text" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="username" value="<?= profileEscape($postedUsername) ?>" required>
                                    <span class="field-hint">3–50 letters, numbers, periods, underscores, or hyphens.</span>
                                    <span class="field-error" data-error-for="username"></span>
                                </div>
                                <div class="profile-field">
                                    <label for="email">Email address</label>
                                    <input id="email" name="email" type="email" maxlength="150" autocomplete="email" value="<?= profileEscape($postedEmail) ?>" required>
                                    <span class="field-error" data-error-for="email"></span>
                                </div>
                                <div class="profile-form-actions">
                                    <button class="profile-submit-button" type="submit">Save changes</button>
                                </div>
                            </form>
                        </section>

                        <aside class="panel account-details-panel" aria-labelledby="account-details-title">
                            <div class="profile-section-heading">
                                <span class="profile-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16M8 14h3"/></svg></span>
                                <div><p class="eyebrow">ACCOUNT OVERVIEW</p><h2 id="account-details-title">Account details</h2></div>
                            </div>
                            <dl class="account-details-list">
                                <div><dt>Account created</dt><dd><?= profileEscape($accountCreated) ?></dd></div>
                                <div><dt>Account role</dt><dd><span class="profile-badge role-badge"><?= profileEscape(ucfirst((string) $profile['role'])) ?></span></dd></div>
                                <div><dt>Account status</dt><dd><span class="profile-badge status-badge status-<?= profileEscape(strtolower((string) $profile['account_status'])) ?>"><span aria-hidden="true"></span><?= profileEscape(ucfirst((string) $profile['account_status'])) ?></span></dd></div>
                            </dl>
                            <div class="account-details-note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 6v5c0 5 3.4 8.5 8 10 4.6-1.5 8-5 8-10V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg><p>Your role and account status are managed by SLEFAS and cannot be changed here.</p></div>
                        </aside>
                    </div>

                    <section class="panel password-section" aria-labelledby="password-title">
                        <div class="profile-section-heading">
                            <span class="profile-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></span>
                            <div><p class="eyebrow">ACCOUNT SECURITY</p><h2 id="password-title">Change password</h2><p>Use your current password to confirm this change.</p></div>
                        </div>
                        <form id="password-form" class="password-form" method="post" action="profile.php" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= profileEscape($csrfToken) ?>">
                            <input type="hidden" name="action" value="change_password">
                            <div class="profile-field password-field">
                                <label for="current-password">Current password</label>
                                <div class="password-input-wrap"><input id="current-password" name="current_password" type="password" autocomplete="current-password" required><button class="password-visibility" type="button" aria-label="Show current password" aria-pressed="false">Show</button></div>
                                <span class="field-error" data-error-for="current_password"></span>
                            </div>
                            <div class="profile-field password-field">
                                <label for="new-password">New password</label>
                                <div class="password-input-wrap"><input id="new-password" name="new_password" type="password" minlength="8" maxlength="4096" autocomplete="new-password" required><button class="password-visibility" type="button" aria-label="Show new password" aria-pressed="false">Show</button></div>
                                <span class="field-hint">Use at least 8 characters.</span>
                                <span class="field-error" data-error-for="new_password"></span>
                            </div>
                            <div class="profile-field password-field">
                                <label for="confirm-password">Confirm new password</label>
                                <div class="password-input-wrap"><input id="confirm-password" name="confirm_password" type="password" minlength="8" maxlength="4096" autocomplete="new-password" required aria-describedby="password-match-feedback"><button class="password-visibility" type="button" aria-label="Show password confirmation" aria-pressed="false">Show</button></div>
                                <span id="password-match-feedback" class="password-match-feedback" aria-live="polite"></span>
                                <span class="field-error" data-error-for="confirm_password"></span>
                            </div>
                            <div class="profile-form-actions">
                                <button class="profile-submit-button" type="submit">Update password</button>
                            </div>
                        </form>
                    </section>
                <?php endif; ?>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Manage your personal information securely.</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
