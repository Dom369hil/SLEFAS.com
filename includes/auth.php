<?php

require_once __DIR__ . '/../config/session.php';

const SLEFAS_SESSION_IDLE_TIMEOUT = 1200;

function slefasLoginPath(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (strpos($scriptName, '/student/') !== false || strpos($scriptName, '/admin/') !== false) {
        return '../login.php';
    }

    return 'login.php';
}

function slefasDashboardPath(string $role): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $inStudentArea = strpos($scriptName, '/student/') !== false;
    $inAdminArea = strpos($scriptName, '/admin/') !== false;

    if ($inStudentArea) {
        return $role === 'student' ? 'dashboard.php' : '../admin/dashboard.php';
    }
    if ($inAdminArea) {
        return $role === 'admin' ? 'dashboard.php' : '../student/dashboard.php';
    }

    return $role === 'student' ? 'student/dashboard.php' : 'admin/dashboard.php';
}

function slefasEndSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        slefasStartSession();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookieParameters = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookieParameters['path'],
            'domain' => $cookieParameters['domain'],
            'secure' => $cookieParameters['secure'],
            'httponly' => $cookieParameters['httponly'],
            'samesite' => $cookieParameters['samesite'] ?? 'Lax',
        ]);
    }

    unset($_COOKIE[session_name()]);

    if (!session_destroy()) {
        error_log('SLEFAS could not destroy the active session.');
    }
    session_id('');
}

function slefasRedirectToLogin(?string $notice = null): void
{
    $loginPath = slefasLoginPath();
    slefasEndSession();

    if ($notice !== null) {
        slefasStartSession();
        $_SESSION['auth_notice'] = $notice;
    }

    header('Location: ' . $loginPath);
    exit;
}

function slefasRequireAuthentication(): array
{
    slefasStartSession();

    if (
        !isset($_SESSION['user_id'], $_SESSION['role'])
        || !is_numeric($_SESSION['user_id'])
        || (int) $_SESSION['user_id'] < 1
        || !in_array($_SESSION['role'], ['student', 'admin'], true)
    ) {
        slefasRedirectToLogin();
    }

    $now = time();
    if (isset($_SESSION['last_activity'])) {
        $lastActivity = $_SESSION['last_activity'];
        if (
            !is_int($lastActivity)
            || $lastActivity > $now
            || $now - $lastActivity > SLEFAS_SESSION_IDLE_TIMEOUT
        ) {
            slefasRedirectToLogin('Your session expired due to inactivity. Please sign in again.');
        }
    }

    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        require_once __DIR__ . '/../config/database.php';
    }

    try {
        $accountQuery = $pdo->prepare(
            'SELECT full_name, role, account_status, password_hash
             FROM users
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $accountQuery->execute(['user_id' => (int) $_SESSION['user_id']]);
        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        error_log('SLEFAS account verification database error: ' . $exception->getMessage());
        slefasRedirectToLogin('We could not verify your account. Please sign in again.');
    }

    if (!$account || $account['account_status'] !== 'active') {
        slefasRedirectToLogin('Your account is unavailable or inactive. Contact your SLEFAS administrator.');
    }

    if (!in_array($account['role'], ['student', 'admin'], true)) {
        slefasRedirectToLogin('Your account access is unavailable. Contact your SLEFAS administrator.');
    }

    if ($account['role'] !== $_SESSION['role']) {
        slefasRedirectToLogin('Your account access changed. Please sign in again.');
    }

    $passwordFingerprint = hash('sha256', $account['password_hash']);
    if (
        !isset($_SESSION['password_hash_fingerprint'])
        || !is_string($_SESSION['password_hash_fingerprint'])
        || !hash_equals($passwordFingerprint, $_SESSION['password_hash_fingerprint'])
    ) {
        slefasRedirectToLogin('Your password changed or your session needs renewal. Please sign in again.');
    }

    $_SESSION['full_name'] = $account['full_name'];
    $_SESSION['last_activity'] = $now;

    return $account;
}

function slefasRequireStudent(): array
{
    $account = slefasRequireAuthentication();
    if ($account['role'] !== 'student') {
        header('Location: ' . slefasDashboardPath($account['role']));
        exit;
    }

    return $account;
}

function slefasRequireAdministrator(): array
{
    $account = slefasRequireAuthentication();
    if ($account['role'] !== 'admin') {
        header('Location: ' . slefasDashboardPath($account['role']));
        exit;
    }

    return $account;
}
