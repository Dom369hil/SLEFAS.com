<?php

require_once __DIR__ . '/includes/auth.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['password_recovery_csrf_token'])) {
    $_SESSION['password_recovery_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$resetToken = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resetToken = isset($_POST['reset_token']) && is_string($_POST['reset_token'])
        ? $_POST['reset_token']
        : '';
    $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password'])
        ? $_POST['new_password']
        : '';
    $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';
    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        !isset($_SESSION['password_recovery_csrf_token'])
        || !is_string($_SESSION['password_recovery_csrf_token'])
        || !hash_equals($_SESSION['password_recovery_csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    } elseif (strlen($resetToken) !== 64 || preg_match('/\A[a-f0-9]{64}\z/', $resetToken) !== 1) {
        $errors[] = 'This reset link is invalid or expired. Request a new one.';
    } else {
        $passwordCharacters = strlen($newPassword) <= 72
            ? preg_match_all('/./us', $newPassword)
            : false;
        if (strlen($newPassword) > 72 || strlen($confirmPassword) > 72) {
            $errors[] = 'Password must be at least 8 characters and no more than 72 bytes.';
        } elseif ($passwordCharacters === false) {
            $errors[] = 'Enter a password using valid text characters.';
        } elseif ($passwordCharacters < 8) {
            $errors[] = 'Password must be at least 8 characters and no more than 72 bytes.';
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = 'The passwords do not match.';
        }

        if (!$errors) {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if ($passwordHash === false) {
                $errors[] = 'Your password could not be updated. Please try again.';
            } else {
                require_once __DIR__ . '/config/database.php';
                $tokenHash = hash('sha256', $resetToken);

                try {
                    $pdo->beginTransaction();
                    $tokenQuery = $pdo->prepare(
                        'SELECT token_id, user_id
                         FROM password_reset_tokens
                         WHERE token_hash = :token_hash
                           AND used_at IS NULL
                           AND expires_at > CURRENT_TIMESTAMP
                         LIMIT 1
                         FOR UPDATE'
                    );
                    $tokenQuery->execute(['token_hash' => $tokenHash]);
                    $tokenRecord = $tokenQuery->fetch(PDO::FETCH_ASSOC);

                    if (!$tokenRecord) {
                        $pdo->rollBack();
                        $errors[] = 'This reset link is invalid or expired. Request a new one.';
                    } else {
                        $updatePassword = $pdo->prepare(
                            'UPDATE users
                             SET password_hash = :password_hash
                             WHERE user_id = :user_id'
                        );
                        $updatePassword->execute([
                            'password_hash' => $passwordHash,
                            'user_id' => (int) $tokenRecord['user_id'],
                        ]);
                        if ($updatePassword->rowCount() !== 1) {
                            throw new RuntimeException('The account password was not updated.');
                        }

                        $markTokenUsed = $pdo->prepare(
                            'UPDATE password_reset_tokens
                             SET used_at = CURRENT_TIMESTAMP
                             WHERE token_id = :token_id
                               AND used_at IS NULL
                               AND expires_at > CURRENT_TIMESTAMP'
                        );
                        $markTokenUsed->execute(['token_id' => (int) $tokenRecord['token_id']]);
                        if ($markTokenUsed->rowCount() !== 1) {
                            throw new RuntimeException('The reset token could not be consumed.');
                        }

                        $invalidateOtherTokens = $pdo->prepare(
                            'UPDATE password_reset_tokens
                             SET used_at = CURRENT_TIMESTAMP
                             WHERE user_id = :user_id
                               AND used_at IS NULL'
                        );
                        $invalidateOtherTokens->execute(['user_id' => (int) $tokenRecord['user_id']]);
                        $pdo->commit();
                        $success = true;
                    }
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('SLEFAS password reset database operation failed: ' . $exception->getMessage());
                    $errors[] = 'Your password could not be updated. Request a new reset link or try again later.';
                } catch (RuntimeException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('SLEFAS password reset transaction could not be completed.');
                    $errors[] = 'Your password could not be updated. Request a new reset link or try again later.';
                }
            }
        }
    }

    if ($success) {
        slefasEndSession();
        slefasStartSession();
        $_SESSION['auth_notice'] = 'Your password has been reset. Sign in with your new password.';
        header('Location: login.php');
        exit;
    }
}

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
    <title>Reset password | SLEFAS</title>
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
                <h1>Choose a new password.</h1>
                <p class="welcome-description">Create a new password for your SLEFAS account. You will need to sign in again after it is changed.</p>
                <div class="welcome-note">
                    <span class="note-icon" aria-hidden="true">↗</span>
                    <p>Use at least 8 characters. Your reset link can only be used once.</p>
                </div>
            </div>
            <p class="panel-footer">A smarter way to manage student living expenses.</p>
        </section>

        <section class="form-panel" aria-labelledby="reset-title">
            <div class="form-topbar">
                <span class="mobile-brand"><img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS"></span>
                <button class="theme-toggle" type="button" id="theme-toggle" aria-label="Switch to dark mode" aria-pressed="false">
                    <span class="theme-icon" aria-hidden="true">☾</span>
                    <span class="theme-label">Dark mode</span>
                </button>
            </div>

            <div class="form-content">
                <p class="eyebrow">PASSWORD HELP</p>
                <h2 id="reset-title">Set a new password</h2>
                <p class="form-intro">Choose a password you have not used for this account before.</p>

                <?php if ($errors): ?>
                    <div class="message message-error" role="alert" aria-live="polite">
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <p class="recovery-link-error" id="reset-link-error" role="status" hidden>This reset link is missing or invalid. Request a new one.</p>

                <form action="reset-password.php" method="post" id="reset-form" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['password_recovery_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="reset_token" id="reset-token" value="<?= htmlspecialchars($resetToken, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="field">
                        <label for="new-password">New Password</label>
                        <div class="password-control">
                            <input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                            <button class="visibility-toggle" type="button" data-password-toggle="new-password" aria-label="Show new password" aria-pressed="false">Show</button>
                        </div>
                    </div>

                    <div class="field">
                        <label for="confirm-password">Confirm New Password</label>
                        <div class="password-control">
                            <input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                            <button class="visibility-toggle" type="button" data-password-toggle="confirm-password" aria-label="Show confirmed password" aria-pressed="false">Show</button>
                        </div>
                    </div>

                    <button class="submit-button" type="submit" id="reset-submit">
                        <span>Reset Password</span>
                        <span aria-hidden="true">→</span>
                    </button>
                </form>

                <p class="sign-in-prompt"><a href="login.php">Return to Login</a></p>
            </div>
        </section>
    </main>
</body>
</html>
