<?php

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/includes/login-rate-limit.php';

if (empty($_SESSION['login_csrf_token'])) {
    $_SESSION['login_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$identifier = '';
$notice = '';

function slefasLoginLockoutMessage(int $retryAfter): string
{
    $minutes = max(1, (int) ceil($retryAfter / 60));
    return 'Too many failed attempts. Try again in '
        . $minutes . ' ' . ($minutes === 1 ? 'minute.' : 'minutes.');
}

function slefasRecordFailedLoginAttempt(string $identifier, string $clientIp, array &$errors): void
{
    try {
        $retryAfter = slefasRecordLoginFailure($identifier, $clientIp);
        $errors[] = $retryAfter > 0
            ? slefasLoginLockoutMessage($retryAfter)
            : 'Incorrect username/email or password.';
    } catch (RuntimeException $exception) {
        error_log('SLEFAS login rate-limit storage error: ' . $exception->getMessage());
        $errors[] = 'Sign-in is temporarily unavailable. Please try again later.';
    }
}

if (isset($_SESSION['auth_notice']) && is_string($_SESSION['auth_notice'])) {
    $notice = $_SESSION['auth_notice'];
    unset($_SESSION['auth_notice']);
} elseif (isset($_SESSION['registration_success']) && is_string($_SESSION['registration_success'])) {
    $notice = $_SESSION['registration_success'];
    unset($_SESSION['registration_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = isset($_POST['login_identifier']) && is_string($_POST['login_identifier'])
        ? trim($_POST['login_identifier'])
        : '';
    $postedPassword = isset($_POST['password']) && is_string($_POST['password'])
        ? (string) $_POST['password']
        : '';
    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    $clientIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
        ? $_SERVER['REMOTE_ADDR']
        : 'unknown';

    if (!hash_equals($_SESSION['login_csrf_token'], $csrfToken)) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    } elseif ($identifier === '' || $postedPassword === '') {
        $errors[] = 'Enter your username or email address and password.';
    } elseif (strlen($identifier) > 254) {
        $errors[] = 'Incorrect username/email or password.';
    } else {
        try {
            $retryAfter = slefasLoginRetryAfter($identifier, $clientIp);
        } catch (RuntimeException $exception) {
            error_log('SLEFAS login rate-limit storage error: ' . $exception->getMessage());
            $errors[] = 'Sign-in is temporarily unavailable. Please try again later.';
            $retryAfter = 0;
        }

        if (!$errors && $retryAfter > 0) {
            $errors[] = slefasLoginLockoutMessage($retryAfter);
        } elseif (!$errors && strlen($postedPassword) > 1024) {
            slefasRecordFailedLoginAttempt($identifier, $clientIp, $errors);
        } elseif (!$errors) {
            require_once __DIR__ . '/config/database.php';

            try {
                $accountQuery = $pdo->prepare(
                    'SELECT user_id, full_name, password_hash, role, account_status
                     FROM users
                     WHERE username = :username OR email = :email
                     LIMIT 1'
                );
                $accountQuery->execute([
                    'username' => $identifier,
                    'email' => $identifier,
                ]);
                $account = $accountQuery->fetch(PDO::FETCH_ASSOC);

                $passwordHash = $account
                    ? $account['password_hash']
                    : '$2y$12$C4J5f1JtqbwC56NDNyKmuOlmBeQoMKJ2tBzcWIX/jKWyyFur.IoEi';
                $passwordMatches = password_verify($postedPassword, $passwordHash);

                if (!$account || !$passwordMatches) {
                    slefasRecordFailedLoginAttempt($identifier, $clientIp, $errors);
                } elseif ($account['account_status'] !== 'active') {
                    $errors[] = 'Your account is not active. Please contact your SLEFAS administrator for assistance.';
                } elseif (!in_array($account['role'], ['student', 'admin'], true)) {
                    slefasRecordFailedLoginAttempt($identifier, $clientIp, $errors);
                } elseif (!session_regenerate_id(true)) {
                    error_log('Student Living Expenses & Financial Analysis System: session ID regeneration failed during login.');
                    $errors[] = 'Sign-in could not be completed securely. Please try again.';
                } else {
                    try {
                        slefasResetLoginFailures($identifier, $clientIp);
                    } catch (RuntimeException $exception) {
                        error_log('SLEFAS login rate-limit storage error: ' . $exception->getMessage());
                        $errors[] = 'Sign-in is temporarily unavailable. Please try again later.';
                    }

                    if (!$errors) {
                        $_SESSION['user_id'] = (int) $account['user_id'];
                        $_SESSION['full_name'] = $account['full_name'];
                        $_SESSION['role'] = $account['role'];
                        $_SESSION['password_hash_fingerprint'] = hash('sha256', $account['password_hash']);
                        $_SESSION['last_activity'] = time();
                        unset($_SESSION['login_csrf_token']);

                        if ($account['role'] === 'student') {
                            header('Location: student/dashboard.php');
                        } else {
                            header('Location: admin/dashboard.php');
                        }
                        exit;
                    }
                }
            } catch (PDOException $exception) {
                error_log('SLEFAS login database error: ' . $exception->getMessage());
                $errors[] = 'Sign-in is temporarily unavailable. Please try again later.';
            }
        }
    }
}

$escapedIdentifier = htmlspecialchars($identifier, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F8F7F4">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/images/logo/favicon-16x16.png" data-favicon-light="assets/images/logo/favicon-16x16.png" data-favicon-dark="assets/images/logo/favicon-dark-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/logo/favicon-32x32.png" data-favicon-light="assets/images/logo/favicon-32x32.png" data-favicon-dark="assets/images/logo/favicon-dark-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/logo/apple-touch-icon.png">
    <title>Sign in | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/register.css">
    <link rel="stylesheet" href="assets/css/login.css">
    <link rel="stylesheet" href="assets/css/buttons.css">
    <link rel="stylesheet" href="assets/css/logo.css">
    <script src="assets/js/logo-switcher.js" defer></script>
</head>
<body>
    <main class="registration-layout login-layout">
        <section class="welcome-panel" aria-label="About SLEFAS">
            <a class="brand" href="index.php" aria-label="SLEFAS home">
                <img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-dark-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" data-logo-fixed="dark" width="2000" height="568" alt="SLEFAS">
            </a>
            <div class="welcome-copy">
                <p class="eyebrow">STUDENT FINANCIAL WELLNESS</p>
                <h1>Your finances,<br>in focus.</h1>
                <p class="welcome-description">Pick up where you left off. Sign in to review your spending and keep your financial goals on track.</p>
                <div class="welcome-note">
                    <span class="note-icon" aria-hidden="true">↗</span>
                    <p>Clear insights for more confident decisions.</p>
                </div>
            </div>
            <p class="panel-footer">A smarter way to manage student living expenses.</p>
        </section>

        <section class="form-panel" aria-labelledby="login-title">
            <div class="form-topbar">
                <span class="mobile-brand"><img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS"></span>
                <button class="theme-toggle" type="button" id="theme-toggle" aria-label="Switch to dark mode" aria-pressed="false">
                    <span class="theme-icon" aria-hidden="true">☾</span>
                    <span class="theme-label">Dark mode</span>
                </button>
            </div>

            <div class="form-content">
                <p class="eyebrow">WELCOME BACK</p>
                <h2 id="login-title">Sign in to SLEFAS</h2>
                <p class="form-intro">Enter your account details to continue.</p>

                <?php if ($notice !== ''): ?>
                    <div class="message message-info" role="status">
                        <?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="message message-error" role="alert" aria-live="polite">
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="post" id="login-form" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['login_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="field">
                        <label for="login_identifier">SLEFAS username or email address</label>
                        <input id="login_identifier" name="login_identifier" type="text" autocomplete="off" maxlength="254" placeholder="Enter your SLEFAS username or email" value="<?= $escapedIdentifier ?>" required autofocus>
                        <span class="field-hint">Use the account you registered here, not the XAMPP/MySQL username (often root).</span>
                    </div>

                    <div class="field">
                        <div class="label-row">
                            <label for="password">Password</label>
                            <a class="forgot-link" href="forgot-password.php">Forgot password?</a>
                        </div>
                        <div class="password-control">
                            <input id="password" name="password" type="password" autocomplete="current-password" required>
                            <button class="visibility-toggle" type="button" id="password-toggle" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                    </div>

                    <button class="submit-button" type="submit" id="submit-button">
                        <span>Sign in</span>
                        <span aria-hidden="true">→</span>
                    </button>
                </form>

                <p class="sign-in-prompt">New to SLEFAS? <a href="register.php">Create a student account</a></p>
                <p class="privacy-note">Your account access is determined securely from your profile.</p>
            </div>
        </section>
    </main>
    <script src="assets/js/login.js" defer></script>
</body>
</html>
