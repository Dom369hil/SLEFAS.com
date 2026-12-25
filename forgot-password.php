<?php

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/includes/login-rate-limit.php';
require_once __DIR__ . '/includes/password-recovery-mailer.php';

if (empty($_SESSION['password_recovery_csrf_token'])) {
    $_SESSION['password_recovery_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$email = '';
$notice = '';
$genericResponse = 'If an account exists with that email address, the reset request has been received. If no reset email arrives, contact the SLEFAS administrator.';

if (isset($_SESSION['password_recovery_notice']) && is_string($_SESSION['password_recovery_notice'])) {
    $notice = $_SESSION['password_recovery_notice'];
    unset($_SESSION['password_recovery_notice']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) && is_string($_POST['email'])
        ? trim($_POST['email'])
        : '';
    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    $clientIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
        ? $_SERVER['REMOTE_ADDR']
        : 'unknown';

    if (
        !isset($_SESSION['password_recovery_csrf_token'])
        || !is_string($_SESSION['password_recovery_csrf_token'])
        || !hash_equals($_SESSION['password_recovery_csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    } else {
        $validEmail = strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

        try {
            $ipRetryAfter = slefasPasswordRecoveryIpRetryAfter($clientIp);
            $emailRetryAfter = $validEmail
                ? slefasPasswordRecoveryRetryAfter($email, $clientIp)
                : 0;

            if ($ipRetryAfter > 0 || $emailRetryAfter > 0) {
                $notice = $genericResponse;
            } else {
                slefasRecordPasswordRecoveryIpRequest($clientIp);
                if ($validEmail) {
                    slefasRecordPasswordRecoveryRequest($email, $clientIp);

                    try {
                        $baseUrl = slefasPasswordRecoveryBaseUrl();
                        $mailer = slefasCreatePasswordRecoveryMailer();
                        require_once __DIR__ . '/config/database.php';

                        $accountQuery = $pdo->prepare(
                            'SELECT user_id, email
                             FROM users
                             WHERE email = :email
                             LIMIT 1'
                        );
                        $accountQuery->execute(['email' => $email]);
                        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);

                        if ($account) {
                            $token = bin2hex(random_bytes(32));
                            $tokenHash = hash('sha256', $token);
                            $tokenId = 0;

                            $pdo->beginTransaction();
                            try {
                                $invalidateTokens = $pdo->prepare(
                                    'UPDATE password_reset_tokens
                                     SET used_at = CURRENT_TIMESTAMP
                                     WHERE user_id = :user_id
                                       AND used_at IS NULL'
                                );
                                $invalidateTokens->execute(['user_id' => (int) $account['user_id']]);

                                $insertToken = $pdo->prepare(
                                    'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                                     VALUES (:user_id, :token_hash, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 30 MINUTE))'
                                );
                                $insertToken->execute([
                                    'user_id' => (int) $account['user_id'],
                                    'token_hash' => $tokenHash,
                                ]);
                                $tokenId = (int) $pdo->lastInsertId();
                                $pdo->commit();
                            } catch (PDOException $exception) {
                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }
                                throw $exception;
                            }

                            try {
                                slefasSendPasswordRecoveryEmail($mailer, $account['email'], $token, $baseUrl);
                            } catch (RuntimeException $exception) {
                                error_log('SLEFAS password recovery email delivery failed.');
                                try {
                                    $invalidateFailedDelivery = $pdo->prepare(
                                        'UPDATE password_reset_tokens
                                         SET used_at = CURRENT_TIMESTAMP
                                         WHERE token_id = :token_id
                                           AND used_at IS NULL'
                                    );
                                    $invalidateFailedDelivery->execute(['token_id' => $tokenId]);
                                } catch (PDOException $cleanupException) {
                                    error_log('SLEFAS could not invalidate an undelivered password-reset token.');
                                }
                            }
                        }
                    } catch (PDOException $exception) {
                        error_log('SLEFAS password recovery database operation failed: ' . $exception->getMessage());
                        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    } catch (RuntimeException $exception) {
                        error_log('SLEFAS password recovery is unavailable due to mail configuration.');
                        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    } catch (Exception $exception) {
                        error_log('SLEFAS password recovery could not generate a secure token.');
                        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    }

                    $notice = $genericResponse;
                } else {
                    $errors[] = 'Enter a valid email address.';
                }
            }
        } catch (RuntimeException $exception) {
            error_log('SLEFAS password recovery rate limiting is unavailable.');
            $notice = $genericResponse;
        }

        if ($notice !== '') {
            $_SESSION['password_recovery_notice'] = $notice;
            header('Location: forgot-password.php');
            exit;
        }
    }
}

$escapedEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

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
    <meta name="referrer" content="no-referrer">
    <title>Forgot password | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/register.css">
    <link rel="stylesheet" href="assets/css/login.css">
    <link rel="stylesheet" href="assets/css/password-recovery.css">
    <link rel="stylesheet" href="assets/css/buttons.css">
    <link rel="stylesheet" href="assets/css/logo.css">
    <script src="assets/js/logo-switcher.js" defer></script>
    <script src="assets/js/password-recovery.js" defer></script>
</head>
<body>
    <main class="registration-layout login-layout recovery-layout">
        <section class="welcome-panel" aria-label="About SLEFAS">
            <a class="brand" href="index.php" aria-label="SLEFAS home">
                <img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-dark-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" data-logo-fixed="dark" width="2000" height="568" alt="SLEFAS">
            </a>
            <div class="welcome-copy">
                <p class="eyebrow">ACCOUNT RECOVERY</p>
                <h1>Back to your financial goals.</h1>
                <p class="welcome-description">Request a secure, one-time link to choose a new password for your SLEFAS account.</p>
                <div class="welcome-note">
                    <span class="note-icon" aria-hidden="true">↗</span>
                    <p>Reset links expire after 30 minutes and can only be used once.</p>
                </div>
            </div>
            <p class="panel-footer">A smarter way to manage student living expenses.</p>
        </section>

        <section class="form-panel" aria-labelledby="recovery-title">
            <div class="form-topbar">
                <span class="mobile-brand"><img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS"></span>
                <button class="theme-toggle" type="button" id="theme-toggle" aria-label="Switch to dark mode" aria-pressed="false">
                    <span class="theme-icon" aria-hidden="true">☾</span>
                    <span class="theme-label">Dark mode</span>
                </button>
            </div>

            <div class="form-content">
                <p class="eyebrow">PASSWORD HELP</p>
                <h2 id="recovery-title">Forgot your password?</h2>
                <p class="form-intro">Enter the email address associated with your account.</p>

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

                <form action="forgot-password.php" method="post" id="recovery-form" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['password_recovery_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" autocomplete="email" maxlength="150" placeholder="name@example.com" value="<?= $escapedEmail ?>" required>
                    </div>
                    <button class="submit-button" type="submit" id="recovery-submit">
                        <span>Send reset link</span>
                        <span aria-hidden="true">→</span>
                    </button>
                </form>

                <p class="sign-in-prompt"><a href="login.php">Return to Login</a></p>
            </div>
        </section>
    </main>
</body>
</html>
