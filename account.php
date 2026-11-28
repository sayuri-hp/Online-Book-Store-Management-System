<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
restore_remembered_session($pdo);

if (isset($_GET['logout'])) {
    logout_user($pdo);
    header('Location: login.php?logged_out=1');
    exit;
}

$currentUser = get_logged_in_user();
if (!$currentUser) {
    header('Location: login.php');
    exit;
}

if ($currentUser['role'] === 'admin') {
    header('Location: admin.php');
    exit;
}

header('Location: customer_dashboard.php');
exit;
