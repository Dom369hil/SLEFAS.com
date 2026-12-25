<?php

const SLEFAS_LOGIN_MAX_FAILURES = 5;
const SLEFAS_LOGIN_WINDOW_SECONDS = 900;
const SLEFAS_LOGIN_LOCKOUT_SECONDS = 900;

function slefasLoginRateLimitKey(string $identifier, string $clientIp, string $scope = 'login'): string
{
    $normalizedIdentifier = trim($identifier);
    if (function_exists('mb_strtolower')) {
        $normalizedIdentifier = mb_strtolower($normalizedIdentifier, 'UTF-8');
    } else {
        $normalizedIdentifier = strtolower($normalizedIdentifier);
    }

    $packedIp = filter_var($clientIp, FILTER_VALIDATE_IP) !== false
        ? inet_pton($clientIp)
        : false;
    $normalizedIp = $packedIp === false ? 'unknown' : bin2hex($packedIp);

    $keyInput = $normalizedIdentifier . "\0" . $normalizedIp;
    if ($scope !== 'login') {
        $keyInput = $scope . "\0" . $keyInput;
    }

    return 'k' . hash('sha256', $keyInput);
}

function slefasOpenLoginRateLimitStore()
{
    $projectRoot = realpath(__DIR__ . '/..');
    if ($projectRoot === false) {
        throw new RuntimeException('Could not resolve the SLEFAS project directory.');
    }

    $directory = rtrim(sys_get_temp_dir(), '\\/')
        . DIRECTORY_SEPARATOR
        . 'slefas-login-limits-' . substr(hash('sha256', $projectRoot), 0, 16);
    if (is_link($directory)) {
        throw new RuntimeException('The login rate-limit directory must not be a symbolic link.');
    }

    $previousUmask = umask(0077);
    try {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the login rate-limit directory.');
        }

        if (is_link($directory) || !is_writable($directory)) {
            throw new RuntimeException('The login rate-limit directory is not safely writable.');
        }
        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($directory, 0700)) {
            throw new RuntimeException('Could not secure the login rate-limit directory.');
        }

        $path = $directory . DIRECTORY_SEPARATOR . 'attempts.json';
        if (is_link($path)) {
            throw new RuntimeException('The login rate-limit store must not be a symbolic link.');
        }

        $handle = fopen($path, 'c+');
    } finally {
        umask($previousUmask);
    }

    if ($handle === false) {
        throw new RuntimeException('Could not open the login rate-limit store.');
    }

    if (DIRECTORY_SEPARATOR !== '\\' && !chmod($path, 0600)) {
        fclose($handle);
        throw new RuntimeException('Could not secure the login rate-limit store.');
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        throw new RuntimeException('Could not lock the login rate-limit store.');
    }

    return $handle;
}

function slefasUpdateLoginRateLimit(
    string $identifier,
    string $clientIp,
    string $operation,
    string $scope = 'login'
): int
{
    if (!in_array($operation, ['check', 'fail', 'reset'], true)) {
        throw new InvalidArgumentException('Invalid login rate-limit operation.');
    }
    if (!in_array($scope, ['login', 'password-recovery-email', 'password-recovery-ip'], true)) {
        throw new InvalidArgumentException('Invalid rate-limit scope.');
    }

    $key = slefasLoginRateLimitKey($identifier, $clientIp, $scope);
    $handle = slefasOpenLoginRateLimitStore();

    try {
        $fileInfo = fstat($handle);
        if ($fileInfo === false || $fileInfo['size'] > 1048576) {
            throw new RuntimeException('The login rate-limit store is unavailable.');
        }

        if (!rewind($handle)) {
            throw new RuntimeException('Could not read the login rate-limit store.');
        }

        $contents = stream_get_contents($handle);
        if ($contents === false) {
            throw new RuntimeException('Could not read the login rate-limit store.');
        }

        $state = [];
        if ($contents !== '') {
            $decodedState = json_decode($contents, true);
            if (!is_array($decodedState) || json_last_error() !== JSON_ERROR_NONE) {
                throw new RuntimeException('The login rate-limit store contains invalid data.');
            }
            $state = $decodedState;
        }

        $now = time();
        foreach ($state as $storedKey => $record) {
            if (
                !is_string($storedKey)
                || !preg_match('/\Ak[a-f0-9]{64}\z/', $storedKey)
                || !is_array($record)
                || !isset($record['window_started'], $record['failures'], $record['locked_until'])
                || !is_int($record['window_started'])
                || !is_int($record['failures'])
                || !is_int($record['locked_until'])
            ) {
                throw new RuntimeException('The login rate-limit store contains invalid data.');
            }

            $expiresAt = $record['locked_until'] > 0
                ? $record['locked_until']
                : $record['window_started'] + SLEFAS_LOGIN_WINDOW_SECONDS;
            if ($expiresAt <= $now) {
                unset($state[$storedKey]);
            }
        }

        $retryAfter = 0;
        if ($operation === 'reset') {
            unset($state[$key]);
        } elseif ($operation === 'check') {
            if (isset($state[$key]) && $state[$key]['locked_until'] > $now) {
                $retryAfter = $state[$key]['locked_until'] - $now;
            }
        } else {
            $record = $state[$key] ?? [
                'window_started' => $now,
                'failures' => 0,
                'locked_until' => 0,
            ];

            if ($record['locked_until'] > $now) {
                $retryAfter = $record['locked_until'] - $now;
            } else {
                if ($now - $record['window_started'] >= SLEFAS_LOGIN_WINDOW_SECONDS) {
                    $record = [
                        'window_started' => $now,
                        'failures' => 0,
                        'locked_until' => 0,
                    ];
                }

                $record['failures']++;
                if ($record['failures'] >= SLEFAS_LOGIN_MAX_FAILURES) {
                    $record['locked_until'] = $now + SLEFAS_LOGIN_LOCKOUT_SECONDS;
                    $retryAfter = SLEFAS_LOGIN_LOCKOUT_SECONDS;
                }
                $state[$key] = $record;
            }
        }

        $encodedState = json_encode($state);
        if ($encodedState === false) {
            throw new RuntimeException('Could not encode the login rate-limit store.');
        }

        if (!rewind($handle) || !ftruncate($handle, 0)) {
            throw new RuntimeException('Could not update the login rate-limit store.');
        }

        $remaining = $encodedState;
        while ($remaining !== '') {
            $written = fwrite($handle, $remaining);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Could not update the login rate-limit store.');
            }
            $remaining = substr($remaining, $written);
        }

        if (!fflush($handle)) {
            throw new RuntimeException('Could not flush the login rate-limit store.');
        }

        return $retryAfter;
    } finally {
        fclose($handle);
    }
}

function slefasLoginRetryAfter(string $identifier, string $clientIp): int
{
    return slefasUpdateLoginRateLimit($identifier, $clientIp, 'check');
}

function slefasRecordLoginFailure(string $identifier, string $clientIp): int
{
    return slefasUpdateLoginRateLimit($identifier, $clientIp, 'fail');
}

function slefasResetLoginFailures(string $identifier, string $clientIp): void
{
    slefasUpdateLoginRateLimit($identifier, $clientIp, 'reset');
}

function slefasPasswordRecoveryRetryAfter(string $email, string $clientIp): int
{
    return slefasUpdateLoginRateLimit($email, $clientIp, 'check', 'password-recovery-email');
}

function slefasRecordPasswordRecoveryRequest(string $email, string $clientIp): int
{
    return slefasUpdateLoginRateLimit($email, $clientIp, 'fail', 'password-recovery-email');
}

function slefasPasswordRecoveryIpRetryAfter(string $clientIp): int
{
    return slefasUpdateLoginRateLimit('password-recovery-ip', $clientIp, 'check', 'password-recovery-ip');
}

function slefasRecordPasswordRecoveryIpRequest(string $clientIp): int
{
    return slefasUpdateLoginRateLimit('password-recovery-ip', $clientIp, 'fail', 'password-recovery-ip');
}
