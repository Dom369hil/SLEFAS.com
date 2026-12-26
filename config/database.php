<?php

$databaseUrl = getenv('DATABASE_URL');

if ($databaseUrl !== false && trim($databaseUrl) !== '') {
    $databaseConfig = parse_url($databaseUrl);
    $dbPort = $databaseConfig['port'] ?? 3306;

    if (
        $databaseConfig === false
        || strtolower($databaseConfig['scheme'] ?? '') !== 'mysql'
        || empty($databaseConfig['host'])
        || !array_key_exists('user', $databaseConfig)
        || empty($databaseConfig['path'])
        || filter_var($dbPort, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]) === false
    ) {
        error_log('SLEFAS DATABASE_URL is invalid or incomplete.');
        http_response_code(500);
        exit('Database connection failed. Please try again later.');
    }

    $dbHost = $databaseConfig['host'];
    $dbPort = (int) $dbPort;
    $dbName = rawurldecode(ltrim($databaseConfig['path'], '/'));
    $dbUsername = rawurldecode($databaseConfig['user']);
    $dbPassword = rawurldecode($databaseConfig['pass'] ?? '');

    if ($dbName === '') {
        error_log('SLEFAS DATABASE_URL is missing a database name.');
        http_response_code(500);
        exit('Database connection failed. Please try again later.');
    }
} else {
    $dbHost = getenv('SLEFAS_DB_HOST');
    $dbName = getenv('SLEFAS_DB_NAME');
    $dbUsername = getenv('SLEFAS_DB_USERNAME');
    $dbPassword = getenv('SLEFAS_DB_PASSWORD');
    $dbPort = getenv('SLEFAS_DB_PORT');

    $dbHost = $dbHost === false || trim($dbHost) === '' ? 'localhost' : trim($dbHost);
    $dbName = $dbName === false || trim($dbName) === '' ? 'slefas_db' : trim($dbName);
    $dbUsername = $dbUsername === false || trim($dbUsername) === '' ? 'root' : trim($dbUsername);
    $dbPassword = $dbPassword === false ? '' : $dbPassword;
    $dbPort = filter_var($dbPort, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $dbPort = $dbPort === false ? 3306 : $dbPort;
}

try {
    $pdo = new PDO(
        "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4",
        $dbUsername,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $exception) {
    error_log('SLEFAS database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Database connection failed. Please try again later.');
}

?>