<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
logout_user($pdo);

header('Location: login.php?logged_out=1');
exit;
