<?php

function slefasPasswordRecoveryBaseUrl(): string
{
    $baseUrl = getenv('SLEFAS_BASE_URL');
    if ($baseUrl === false || trim($baseUrl) === '') {
        throw new RuntimeException('SLEFAS_BASE_URL is not configured.');
    }

    $baseUrl = rtrim(trim($baseUrl), '/');
    $parts = parse_url($baseUrl);
    if (
        filter_var($baseUrl, FILTER_VALIDATE_URL) === false
        || !is_array($parts)
        || !isset($parts['scheme'], $parts['host'])
        || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['query'])
        || isset($parts['fragment'])
    ) {
        throw new RuntimeException('SLEFAS_BASE_URL is invalid.');
    }

    $host = strtolower(trim($parts['host'], '[]'));
    $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    if (strtolower($parts['scheme']) !== 'https' && !$isLocalHost) {
        throw new RuntimeException('Password-reset links require HTTPS outside localhost.');
    }

    return $baseUrl;
}

function slefasCreatePasswordRecoveryMailer(): \PHPMailer\PHPMailer\PHPMailer
{
    $autoloadPath = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        throw new RuntimeException('PHPMailer is not installed.');
    }
    require_once $autoloadPath;

    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        throw new RuntimeException('PHPMailer could not be loaded.');
    }

    $host = getenv('SLEFAS_SMTP_HOST');
    $fromEmail = getenv('SLEFAS_SMTP_FROM_EMAIL');
    if ($host === false || trim($host) === '' || $fromEmail === false || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('SMTP host or sender address is not configured.');
    }

    $portValue = getenv('SLEFAS_SMTP_PORT');
    $port = $portValue === false || $portValue === '' ? 587 : filter_var($portValue, FILTER_VALIDATE_INT);
    if (!is_int($port) || $port < 1 || $port > 65535) {
        throw new RuntimeException('SMTP port is invalid.');
    }

    $username = getenv('SLEFAS_SMTP_USERNAME');
    $password = getenv('SLEFAS_SMTP_PASSWORD');
    $username = $username === false ? '' : $username;
    $password = $password === false ? '' : $password;
    if (($username === '') !== ($password === '')) {
        throw new RuntimeException('Both SMTP username and password must be configured together.');
    }

    $encryption = getenv('SLEFAS_SMTP_ENCRYPTION');
    $encryption = $encryption === false ? 'tls' : strtolower(trim($encryption));
    $host = trim($host);
    $hostForCheck = strtolower(trim($host, '[]'));
    $isLocalHost = in_array($hostForCheck, ['localhost', '127.0.0.1', '::1'], true);
    if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
        throw new RuntimeException('SMTP encryption mode is invalid.');
    }
    if ($encryption === 'none' && (!$isLocalHost || $username !== '' || $password !== '')) {
        throw new RuntimeException('Unencrypted SMTP is permitted only for unauthenticated localhost delivery.');
    }

    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->Port = $port;
    $mailer->SMTPAuth = $username !== '';
    $mailer->Username = $username;
    $mailer->Password = $password;
    $mailer->Timeout = 10;
    $mailer->SMTPDebug = 0;
    $mailer->CharSet = 'UTF-8';
    $mailer->SMTPAutoTLS = $encryption === 'tls';
    if ($encryption === 'tls') {
        $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    } elseif ($encryption === 'ssl') {
        $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    }

    $fromName = getenv('SLEFAS_SMTP_FROM_NAME');
    try {
        $mailer->setFrom(trim($fromEmail), $fromName === false || trim($fromName) === '' ? 'SLEFAS' : trim($fromName));
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        throw new RuntimeException('The configured sender address is invalid.', 0, $exception);
    }

    return $mailer;
}

function slefasSendPasswordRecoveryEmail(
    \PHPMailer\PHPMailer\PHPMailer $mailer,
    string $recipientEmail,
    string $resetToken,
    string $baseUrl
): void {
    $resetUrl = rtrim($baseUrl, '/') . '/reset-password.php#token=' . rawurlencode($resetToken);
    try {
        $mailer->clearAddresses();
        $mailer->addAddress($recipientEmail);
        $mailer->Subject = 'Reset your SLEFAS password';
        $mailer->isHTML(false);
        $mailer->Body = "A password reset was requested for your SLEFAS account.\n\n"
            . "Open this link to choose a new password. It can be used once and expires in 30 minutes:\n"
            . $resetUrl . "\n\n"
            . "If you did not request this change, you can ignore this email.";

        if (!$mailer->send()) {
            throw new RuntimeException('Password recovery email delivery failed.');
        }
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        throw new RuntimeException('Password recovery email delivery failed.', 0, $exception);
    }
}
