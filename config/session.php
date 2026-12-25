<?php

function slefasStartSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    $httpsActive = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $cookieParameters = session_get_cookie_params();

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookieParameters['path'] !== '' ? $cookieParameters['path'] : '/',
        'domain' => $cookieParameters['domain'],
        'secure' => $httpsActive,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        error_log('SLEFAS could not start a secure session.');
        http_response_code(500);
        exit('Unable to start a secure session.');
    }
}

slefasStartSession();
