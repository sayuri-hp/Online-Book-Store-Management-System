<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    if (!is_string($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string)$_SESSION['csrf_token'], $token);
}

function set_user_session(array $user): void
{
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'full_name' => (string)$user['full_name'],
        'email' => (string)$user['email'],
        'contact_number' => (string)($user['contact_number'] ?? ''),
        'profile_image' => (string)($user['profile_image'] ?? ''),
        'role' => (string)$user['role'],
    ];
}

function issue_remember_token(PDO $pdo, int $userId): void
{
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(24));
    $tokenHash = hash('sha256', $validator);
    $expiresAt = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 30);

    $stmt = $pdo->prepare('INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([$userId, $selector, $tokenHash, $expiresAt]);

    setcookie('bookstore_remember', $selector . ':' . $validator, [
        'expires' => time() + 60 * 60 * 24 * 30,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function restore_remembered_session(PDO $pdo): void
{
    if (get_logged_in_user() !== null) {
        return;
    }

    $cookie = (string)($_COOKIE['bookstore_remember'] ?? '');
    if ($cookie === '' || !str_contains($cookie, ':')) {
        return;
    }

    [$selector, $validator] = explode(':', $cookie, 2);
    if ($selector === '' || $validator === '') {
        return;
    }

    $stmt = $pdo->prepare('
        SELECT rt.id AS token_id, rt.token_hash, rt.expires_at, u.id, u.full_name, u.email, u.contact_number, u.role
        FROM remember_tokens rt
        JOIN users u ON u.id = rt.user_id
        WHERE rt.selector = ?
        LIMIT 1
    ');
    $stmt->execute([$selector]);
    $row = $stmt->fetch();

    if (!$row) {
        return;
    }

    if (strtotime((string)$row['expires_at']) < time() || !hash_equals((string)$row['token_hash'], hash('sha256', $validator))) {
        $del = $pdo->prepare('DELETE FROM remember_tokens WHERE id = ?');
        $del->execute([(int)$row['token_id']]);
        setcookie('bookstore_remember', '', ['expires' => time() - 3600, 'path' => '/']);
        return;
    }

    set_user_session($row);
}

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function authenticate_user(PDO $pdo, string $email, string $password, string $expectedRole = 'customer', bool $rememberMe = false): array
{
    $email = normalize_email($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if ($password === '') {
        return ['ok' => false, 'error' => 'Please enter your password.'];
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid email address or password.'];
    }

    $status = strtolower(trim((string)($user['status'] ?? 'active')));
    if ($status !== '' && $status !== 'active') {
        return ['ok' => false, 'error' => 'This account is currently inactive. Please contact the administrator.'];
    }

    $actualRole = strtolower(trim((string)$user['role']));
    $expectedRole = strtolower(trim($expectedRole));
    if ($expectedRole === 'admin' && $actualRole !== 'admin') {
        return ['ok' => false, 'error' => 'Access denied: this account does not have administrator privileges. Select User Login instead.'];
    }
    if ($expectedRole === 'customer' && $actualRole !== 'customer') {
        return ['ok' => false, 'error' => 'This is an administrator account. Please switch to Admin Login to continue.'];
    }

    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $rehash = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $rehash->execute([password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
    }

    set_user_session($user);
    if ($rememberMe) {
        issue_remember_token($pdo, (int)$user['id']);
    }

    return ['ok' => true, 'user' => get_logged_in_user()];
}

function register_customer(
    PDO $pdo,
    string $fullName,
    string $email,
    string $contactNumber,
    string $password,
    string $confirmPassword,
    bool $autoLogin = false
): array {
    $fullName = trim($fullName);
    $email = normalize_email($email);
    $contactNumber = trim($contactNumber);
    $digitsOnly = preg_replace('/\D+/', '', $contactNumber) ?? '';

    if (mb_strlen($fullName) < 2) {
        return ['ok' => false, 'error' => 'Please enter your full name (at least 2 characters).'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if ($contactNumber === '' || strlen($digitsOnly) < 7 || strlen($digitsOnly) > 15 || !preg_match('/^[0-9+\-\s()]{7,20}$/', $contactNumber)) {
        return ['ok' => false, 'error' => 'Please enter a valid contact number (7 to 15 digits).'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'error' => 'Password must be at least 6 characters long.'];
    }
    if ($password !== $confirmPassword) {
        return ['ok' => false, 'error' => 'Passwords do not match.'];
    }

    $exists = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
    $exists->execute([$email]);
    if ($exists->fetch()) {
        return ['ok' => false, 'error' => 'An account with this email address is already registered.'];
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (full_name, email, contact_number, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$fullName, $email, $contactNumber, $hash, 'customer']);

    $userId = (int)$pdo->lastInsertId();
    $user = [
        'id' => $userId,
        'full_name' => $fullName,
        'email' => $email,
        'contact_number' => $contactNumber,
        'role' => 'customer',
    ];
    if ($autoLogin) {
        set_user_session($user);
    }

    return ['ok' => true, 'user' => $user];
}

function logout_user(PDO $pdo): void
{
    $cookie = (string)($_COOKIE['bookstore_remember'] ?? '');
    if ($cookie !== '' && str_contains($cookie, ':')) {
        [$selector] = explode(':', $cookie, 2);
        if ($selector !== '') {
            $del = $pdo->prepare('DELETE FROM remember_tokens WHERE selector = ?');
            $del->execute([$selector]);
        }
    }
    setcookie('bookstore_remember', '', ['expires' => time() - 3600, 'path' => '/']);
    unset($_SESSION['user']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function require_login(PDO $pdo, string $roleHint = 'customer'): array
{
    restore_remembered_session($pdo);
    $user = get_logged_in_user();
    if (!$user) {
        $next = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'customer_dashboard.php'));
        header('Location: login.php?role=' . urlencode($roleHint) . '&next=' . urlencode($next));
        exit;
    }

    $sessionRole = strtolower(trim((string)($user['role'] ?? '')));
    $roleHint = strtolower(trim($roleHint));
    if ($roleHint === 'customer' && $sessionRole !== 'customer') {
        header('Location: admin.php');
        exit;
    }
    if ($roleHint === 'admin' && $sessionRole !== 'admin') {
        http_response_code(403);
        header('Location: customer_dashboard.php');
        exit;
    }
    return $user;
}

function require_customer(PDO $pdo): array
{
    return require_login($pdo, 'customer');
}

function is_admin_user(?array $user): bool
{
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function get_effective_google_redirect_uri(): string
{
    if (defined('GOOGLE_REDIRECT_URI') && GOOGLE_REDIRECT_URI !== '') {
        return GOOGLE_REDIRECT_URI;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if ($scriptDir === '' || $scriptDir === '.' || $scriptDir === '/') {
        return "{$scheme}://{$host}/google_callback.php";
    }
    return "{$scheme}://{$host}{$scriptDir}/google_callback.php";
}

function get_google_auth_url(string $next = ''): string
{
    $state = bin2hex(random_bytes(16));
    $_SESSION['google_oauth_state'] = $state;
    if ($next !== '') {
        $_SESSION['google_oauth_next'] = $next;
    }

    $params = [
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => get_effective_google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'prompt' => 'select_account',
    ];

    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
}

function handle_google_oauth_callback(PDO $pdo, string $code, string $state): array
{
    // 1. Verify CSRF state token
    $expectedState = (string)($_SESSION['google_oauth_state'] ?? '');
    unset($_SESSION['google_oauth_state']);

    if ($expectedState === '' || !hash_equals($expectedState, $state)) {
        return ['ok' => false, 'error' => 'Security state validation failed. Please try signing in with Google again.'];
    }

    if (!is_google_oauth_configured()) {
        return ['ok' => false, 'error' => 'Google OAuth is not configured in includes/config.php.'];
    }

    $redirectUri = get_effective_google_redirect_uri();

    // 2. Exchange authorization code for tokens via Google Token Endpoint
    $tokenEndpoint = 'https://oauth2.googleapis.com/token';
    $tokenParams = [
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => $redirectUri,
        'grant_type' => 'authorization_code',
    ];

    $tokenResponse = null;

    if (extension_loaded('curl')) {
        $ch = curl_init($tokenEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($tokenParams),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $tokenResponse = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($tokenResponse === false) {
            return ['ok' => false, 'error' => 'Connection to Google OAuth token endpoint failed: ' . $curlError];
        }
    } else {
        $opts = [
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => http_build_query($tokenParams),
                'timeout' => 15,
            ],
        ];
        $tokenResponse = @file_get_contents($tokenEndpoint, false, stream_context_create($opts));
        if ($tokenResponse === false) {
            return ['ok' => false, 'error' => 'Unable to connect to Google OAuth server.'];
        }
    }

    $tokenData = json_decode((string)$tokenResponse, true);
    if (!is_array($tokenData) || empty($tokenData['access_token'])) {
        $errDescription = $tokenData['error_description'] ?? ($tokenData['error'] ?? 'Token exchange failed.');
        return ['ok' => false, 'error' => 'Google authentication error: ' . $errDescription];
    }

    $accessToken = (string)$tokenData['access_token'];

    // 3. Fetch user profile from Google UserInfo API
    $userInfoEndpoint = 'https://www.googleapis.com/oauth2/v3/userinfo';
    $userInfoResponse = null;

    if (extension_loaded('curl')) {
        $ch = curl_init($userInfoEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $userInfoResponse = curl_exec($ch);
        curl_close($ch);
    } else {
        $opts = [
            'http' => [
                'method' => 'GET',
                'header' => "Authorization: Bearer {$accessToken}\r\n",
                'timeout' => 15,
            ],
        ];
        $userInfoResponse = @file_get_contents($userInfoEndpoint, false, stream_context_create($opts));
    }

    $userInfo = is_string($userInfoResponse) ? json_decode($userInfoResponse, true) : null;
    $googleEmail = trim((string)($userInfo['email'] ?? ''));

    // Fallback: parse id_token payload if userinfo endpoint returned empty
    if ($googleEmail === '' && !empty($tokenData['id_token'])) {
        $parts = explode('.', (string)$tokenData['id_token']);
        if (count($parts) >= 2) {
            $payloadJson = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1]));
            $payload = json_decode($payloadJson, true);
            if (is_array($payload) && !empty($payload['email'])) {
                $googleEmail = trim((string)$payload['email']);
                if (empty($userInfo['name']) && !empty($payload['name'])) {
                    $userInfo = ['name' => $payload['name'], 'email' => $googleEmail];
                }
            }
        }
    }

    if ($googleEmail === '' || !filter_var($googleEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Could not retrieve a verified email address from your Google account.'];
    }

    $fullName = trim((string)($userInfo['name'] ?? ''));
    if ($fullName === '') {
        $parts = explode('@', $googleEmail);
        $fullName = ucwords(str_replace(['.', '_', '-'], ' ', $parts[0]));
    }

    // 4. Authenticate or Auto-Register Customer in Database
    $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
    $stmt->execute([$googleEmail]);
    $existingUser = $stmt->fetch();

    if ($existingUser) {
        // User already exists: update name if previously empty, set session
        if (empty($existingUser['full_name']) && $fullName !== '') {
            $upd = $pdo->prepare('UPDATE users SET full_name = ? WHERE id = ?');
            $upd->execute([$fullName, (int)$existingUser['id']]);
            $existingUser['full_name'] = $fullName;
        }
        set_user_session($existingUser);
        return ['ok' => true, 'user' => $existingUser, 'is_new' => false];
    }

    // User is new: register as a customer
    $tempPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (full_name, email, contact_number, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $ins->execute([$fullName, $googleEmail, '', $tempPassword, 'customer']);

    $newId = (int)$pdo->lastInsertId();
    $newUser = [
        'id' => $newId,
        'full_name' => $fullName,
        'email' => $googleEmail,
        'contact_number' => '',
        'role' => 'customer',
    ];
    set_user_session($newUser);

    return ['ok' => true, 'user' => $newUser, 'is_new' => true];
}
