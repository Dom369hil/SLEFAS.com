<?php

require_once __DIR__ . '/includes/auth.php';

$account = slefasRequireAuthentication();

header('Location: ' . slefasDashboardPath($account['role']));
exit;