<?php

require_once __DIR__ . '/config/session.php';

if (empty($_SESSION['registration_csrf_token'])) {
    $_SESSION['registration_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$fullName = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = isset($_POST['full_name']) && is_string($_POST['full_name'])
        ? trim($_POST['full_name'])
        : '';
    $username = isset($_POST['new_username']) && is_string($_POST['new_username'])
        ? trim($_POST['new_username'])
        : '';
    $email = isset($_POST['email']) && is_string($_POST['email'])
        ? trim($_POST['email'])
        : '';
    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';
    $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';
    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['registration_csrf_token'], $csrfToken)) {
        $errors[] = 'Your session expired. Please submit the form again.';
    }

    if (preg_match('/\A.{1,100}\z/us', $fullName) !== 1) {
        $errors[] = 'Enter your full name (up to 100 characters).';
    }

    if (!preg_match('/\A[A-Za-z0-9_]{3,30}\z/', $username)) {
        $errors[] = 'Username must be 3–30 characters and use only letters, numbers, and underscores.';
    } elseif (strcasecmp($username, 'root') === 0) {
        $errors[] = 'The username "root" is reserved for the XAMPP database connection. Choose a different SLEFAS username.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = 'Enter a valid email address (up to 150 characters).';
    }

    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = 'Password must be at least 8 characters and no more than 72 bytes.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'The passwords do not match.';
    }

    if (!$errors) {
        require_once "config/database.php";

        try {
            $duplicateCheck = $pdo->prepare(
                'SELECT username, email FROM users
                 WHERE username = :username OR email = :email'
            );
            $duplicateCheck->execute([
                'username' => $username,
                'email' => $email,
            ]);

            foreach ($duplicateCheck->fetchAll(PDO::FETCH_ASSOC) as $existingUser) {
                if (strcasecmp($existingUser['username'], $username) === 0) {
                    $errors[] = 'That username is already in use.';
                }
                if (strcasecmp($existingUser['email'], $email) === 0) {
                    $errors[] = 'That email address is already registered.';
                }
            }

            if (!$errors) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $insertUser = $pdo->prepare(
                    "INSERT INTO users
                        (full_name, username, email, password_hash, role, account_status, created_at)
                     VALUES
                        (:full_name, :username, :email, :password_hash, 'student', 'active', CURRENT_TIMESTAMP)"
                );
                $insertUser->execute([
                    'full_name' => $fullName,
                    'username' => $username,
                    'email' => $email,
                    'password_hash' => $passwordHash,
                ]);
            }
        } catch (PDOException $exception) {
            if (isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1062) {
                $errors[] = 'That username or email address is already registered.';
            } else {
                error_log('Student registration database error: ' . $exception->getMessage());
                $errors[] = 'Registration could not be completed. Please try again later.';
            }
        }

        if (!$errors) {
            $_SESSION['registration_success'] = 'Account created for "' . $username . '". Sign in with this SLEFAS username and the password you chose.';
            unset($_SESSION['registration_csrf_token']);
            header('Location: login.php');
            exit;
        }
    }
}

$escapedFullName = htmlspecialchars($fullName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$escapedUsername = htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
    <title>Create your account | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/register.css">
    <link rel="stylesheet" href="assets/css/buttons.css">
    <link rel="stylesheet" href="assets/css/logo.css">
    <script src="assets/js/logo-switcher.js" defer></script>
</head>
<body>
    <main class="registration-layout">
        <section class="welcome-panel" aria-label="About SLEFAS">
            <a class="brand" href="index.php" aria-label="SLEFAS home">
                <img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-dark-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" data-logo-fixed="dark" width="2000" height="568" alt="SLEFAS">
            </a>
            <div class="welcome-copy">
                <p class="eyebrow">STUDENT FINANCIAL WELLNESS</p>
                <h1>Make every<br>expense count.</h1>
                <p class="welcome-description">Understand your spending, build healthy habits, and make more confident decisions about student life.</p>
                <div class="welcome-note">
                    <span class="note-icon" aria-hidden="true">↗</span>
                    <p>A clearer picture of your finances starts here.</p>
                </div>
            </div>
            <p class="panel-footer">A smarter way to manage student living expenses.</p>
        </section>

        <section class="form-panel" aria-labelledby="registration-title">
            <div class="form-topbar">
                <span class="mobile-brand"><img class="slefas-logo brand-logo" src="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS"></span>
                <button class="theme-toggle" type="button" id="theme-toggle" aria-label="Switch to dark mode" aria-pressed="false">
                    <span class="theme-icon" aria-hidden="true">☾</span>
                    <span class="theme-label">Dark mode</span>
                </button>
            </div>

            <div class="form-content">
                <p class="eyebrow">GET STARTED</p>
                <h2 id="registration-title">Create your account</h2>
                <p class="form-intro">Join SLEFAS and take control of your student finances.</p>

                <?php if ($errors): ?>
                    <div class="message message-error" role="alert" aria-live="polite">
                        <strong>Please check the following:</strong>
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="register.php" method="post" id="registration-form" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['registration_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="field">
                        <label for="full_name">Full name</label>
                        <input id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" placeholder="e.g. Alex Morgan" value="<?= $escapedFullName ?>" required>
                    </div>

                    <div class="field">
                        <label for="new_username">SLEFAS username</label>
                        <input id="new_username" name="new_username" type="text" autocomplete="off" minlength="3" maxlength="30" pattern="[A-Za-z0-9_]{3,30}" placeholder="Choose a username" value="<?= $escapedUsername ?>" required>
                        <span class="field-hint">Choose 3–30 letters, numbers, or underscores. This is separate from the XAMPP database username (often root).</span>
                    </div>

                    <div class="field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" autocomplete="email" maxlength="150" placeholder="you@example.com" value="<?= $escapedEmail ?>" required>
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <div class="password-control">
                            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" placeholder="At least 8 characters" required>
                            <button class="visibility-toggle" type="button" data-password-target="password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        <span class="field-hint">Use at least 8 characters.</span>
                    </div>

                    <div class="field">
                        <label for="confirm_password">Confirm password</label>
                        <div class="password-control">
                            <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" maxlength="72" placeholder="Enter your password again" required>
                            <button class="visibility-toggle" type="button" data-password-target="confirm_password" aria-label="Show confirmation password" aria-pressed="false">Show</button>
                        </div>
                    </div>

                    <button class="submit-button" type="submit" id="submit-button">
                        <span>Create account</span>
                        <span aria-hidden="true">→</span>
                    </button>
                </form>

                <p class="sign-in-prompt">Already have an account? <a href="login.php">Sign in</a></p>
                <p class="privacy-note">Your account is created with student access.</p>
            </div>
        </section>
    </main>
    <script src="assets/js/register.js" defer></script>
</body>
</html>