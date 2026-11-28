<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();

// 1. Check if user cancelled or Google reported an authorization error
if (isset($_GET['error'])) {
    $err = trim((string)$_GET['error']);
    header('Location: login.php?google_error=' . urlencode('Google Sign-In was cancelled or access was denied (' . $err . ').'));
    exit;
}

$code = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));

if ($code === '' || $state === '') {
    header('Location: login.php?google_error=' . urlencode('Missing Google authorization code or state parameter.'));
    exit;
}

// 2. Process OAuth callback and authenticate or auto-register customer
$result = handle_google_oauth_callback($pdo, $code, $state);

if (!$result['ok']) {
    header('Location: login.php?google_error=' . urlencode($result['error']));
    exit;
}

$user = $result['user'];
$next = trim((string)($_SESSION['google_oauth_next'] ?? ''));
unset($_SESSION['google_oauth_next']);

// 3. Redirect to appropriate dashboard
if ($user['role'] === 'admin') {
    $target = ($next !== '' && str_ends_with($next, '.php')) ? $next : 'admin.php';
    header('Location: ' . $target);
    exit;
}

$target = ($next !== '' && str_ends_with($next, '.php') && $next !== 'admin.php') ? $next : 'customer_dashboard.php?welcome=1';
header('Location: ' . $target);
exit;
