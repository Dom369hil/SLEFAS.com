<?php

require_once __DIR__ . '/../includes/auth.php';
slefasEndSession();
header('Location: ../login.php');
exit;