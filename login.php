<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
restore_remembered_session($pdo);

$nextParam = trim((string)($_GET['next'] ?? $_POST['next'] ?? ''));

$existingUser = get_logged_in_user();
if ($existingUser !== null && !isset($_GET['switch'])) {
    if ($existingUser['role'] === 'admin') {
        header('Location: admin.php');
    } else {
        $target = ($nextParam !== '' && str_ends_with($nextParam, '.php') && $nextParam !== 'admin.php') ? $nextParam : 'customer_dashboard.php';
        header('Location: ' . $target);
    }
    exit;
}

$selectedRole = ($_POST['login_role'] ?? $_GET['role'] ?? 'customer') === 'admin' ? 'admin' : 'customer';
$enteredEmail = trim((string)($_POST['email'] ?? ''));
$rememberChecked = isset($_POST['remember_me']);
$errorMessage = '';
$infoMessage = '';
$successMessage = '';

if (isset($_GET['auth_required'])) {
    $infoMessage = 'Please sign in to your account before placing an order.';
} elseif (isset($_GET['registered'])) {
    $successMessage = 'Registration successful! Please sign in with your new customer account.';
    if ($enteredEmail === '' && isset($_GET['email'])) {
        $enteredEmail = trim((string)$_GET['email']);
    }
} elseif (isset($_GET['reset'])) {
    $successMessage = 'Your password has been updated. Please sign in with your new password.';
} elseif (isset($_GET['logged_out'])) {
    $infoMessage = 'You have been signed out safely.';
} elseif (isset($_GET['google_error'])) {
    $errorMessage = (string)$_GET['google_error'];
} elseif (isset($_GET['error'])) {
    $errorMessage = (string)$_GET['error'];
}

// Google OAuth Initiation
if (isset($_GET['google_auth'])) {
    if (is_google_oauth_configured()) {
        $next = trim((string)($_GET['next'] ?? ''));
        $authUrl = get_google_auth_url($next);
        header('Location: ' . $authUrl);
        exit;
    }
    $infoMessage = 'Google Sign-In is temporarily unavailable. Please sign in using your email and password, or create a free customer account.';
}

// Handle Google OAuth Callback if redirected to login.php
if (isset($_GET['code']) && isset($_GET['state'])) {
    $result = handle_google_oauth_callback($pdo, (string)$_GET['code'], (string)$_GET['state']);
    if ($result['ok']) {
        $user = $result['user'];
        $next = trim((string)($_SESSION['google_oauth_next'] ?? ''));
        unset($_SESSION['google_oauth_next']);
        if ($user['role'] === 'admin') {
            header('Location: ' . ($next ?: 'admin.php'));
            exit;
        }
        header('Location: ' . ($next ?: 'customer_dashboard.php?welcome=1'));
        exit;
    }
    $errorMessage = (string)$result['error'];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!verify_csrf_token($csrf)) {
        $errorMessage = 'Security token expired. Please refresh and try again.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $result = authenticate_user($pdo, $enteredEmail, $password, $selectedRole, $rememberChecked);
        if ($result['ok']) {
            $user = $result['user'];
            $next = trim((string)($_POST['next'] ?? $_GET['next'] ?? ''));
            if ($user['role'] === 'admin') {
                $target = ($next !== '' && str_ends_with($next, '.php')) ? $next : 'admin.php';
                header('Location: ' . $target);
                exit;
            }
            $target = ($next !== '' && str_ends_with($next, '.php') && $next !== 'admin.php') ? $next : 'customer_dashboard.php';
            header('Location: ' . $target);
            exit;
        }
        $errorMessage = (string)$result['error'];
    }
}

$nextParam = trim((string)($_GET['next'] ?? $_POST['next'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Online Books Store Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css?v=1.1">
</head>
<body class="auth-page">

    <!-- Warm Library Background -->
    <div class="auth-bg-wrap" aria-hidden="true">
        <img src="assets/images/hero-library.jpg" alt="" class="auth-bg-img">
        <div class="auth-bg-overlay"></div>
    </div>

    <!-- Bottom Curved Dark Navy & Gold Wave -->
    <div class="auth-bottom-wave" aria-hidden="true">
        <svg viewBox="0 0 1440 140" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M0,74 C180,124 380,124 620,66 C870,6 1160,12 1440,80 L1440,140 L0,140 Z" fill="#e6b328"/>
            <path d="M0,84 C180,132 380,132 620,76 C870,16 1160,22 1440,88 L1440,140 L0,140 Z" fill="#081c38"/>
        </svg>
    </div>

    <main class="auth-shell">
        <!-- LEFT SIDE: BRANDING SECTION -->
        <section class="auth-brand-col" aria-label="Bookstore Branding">
            <svg class="auth-left-logo" viewBox="0 0 72 58" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M8 13C8 10.8 9.8 9 12 9H27C32 9 36 13 36 18V49C32 45.8 26.5 44 20.5 44H12C9.8 44 8 42.2 8 40V13Z" stroke="#f5c518" stroke-width="4.2" stroke-linejoin="round"/>
                <path d="M64 13C64 10.8 62.2 9 60 9H45C40 9 36 13 36 18V49C40 45.8 45.5 44 51.5 44H60C62.2 44 64 42.2 64 40V13Z" stroke="#f5c518" stroke-width="4.2" stroke-linejoin="round"/>
                <path d="M15 18C18.8 16.4 24 16.6 29 19M15 26C18.8 24.4 24 24.6 29 27M15 34C18.8 32.4 24 32.6 29 35" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                <path d="M57 18C53.2 16.4 48 16.6 43 19M57 26C53.2 24.4 48 24.6 43 27M57 34C53.2 32.4 48 32.6 43 35" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                <path d="M4 16V46.5C4 48.7 5.8 50.5 8 50.5H27C30.8 50.5 33.8 52 36 54.2C38.2 52 41.2 50.5 45 50.5H64C66.2 50.5 68 48.7 68 46.5V16" stroke="#f5c518" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>

            <h2 class="auth-left-brand">
                Online Books Store<br>
                Management System
            </h2>

            <div class="gold-diamond-divider" aria-hidden="true">
                <span class="line"></span>
                <span class="diamond"></span>
                <span class="line right"></span>
            </div>

            <h1 class="auth-left-heading">
                Discover Your<br>
                Next Favorite <span class="gold-word">Book.</span>
            </h1>

            <p class="auth-left-subtitle">
                Shop, Read, and Explore a<br>
                World of Knowledge Online.
            </p>

            <img
                src="assets/images/book-stack-kia.svg"
                alt="Stack of hardcover books labeled Knowledge, Inspiration, and Achievement"
                class="auth-book-stack"
            >
        </section>

        <!-- RIGHT SIDE: CREAM LOGIN CARD -->
        <section class="auth-card-col" aria-label="Login Form">
            <div class="auth-card">
                <div class="auth-card-header">
                    <svg class="auth-card-logo" viewBox="0 0 80 60" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M12 14C12 11.8 13.8 10 16 10H31C35.8 10 40 13.8 40 18.6V50C36 47 30.8 45.2 25 45.2H16C13.8 45.2 12 43.4 12 41.2V14Z" fill="#e8eaee" stroke="#0b213f" stroke-width="2.6"/>
                        <path d="M68 14C68 11.8 66.2 10 64 10H49C44.2 10 40 13.8 40 18.6V50C44 47 49.2 45.2 55 45.2H64C66.2 45.2 68 43.4 68 41.2V14Z" fill="#0b213f" stroke="#0b213f" stroke-width="2.6"/>
                        <path d="M7 18V47.5C7 49.4 8.6 51 10.5 51H31C34.8 51 37.8 52.4 40 54.6C42.2 52.4 45.2 51 49 51H69.5C71.4 51 73 49.4 73 47.5V18" stroke="#e5a916" stroke-width="4.2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M48 36C48 30 53 26 59 26C59 32 54 37 48 36Z" fill="#ffffff"/>
                        <path d="M47 37L56 29" stroke="#e5a916" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>

                    <h2 class="auth-card-brand">
                        Online Books Store<br>
                        Management System
                    </h2>

                    <div class="card-gold-divider" aria-hidden="true">
                        <span class="line"></span>
                        <span class="dot"></span>
                        <span class="line right"></span>
                    </div>

                    <h3 class="auth-card-title">Welcome Back!</h3>
                    <p class="auth-card-subtitle">Sign in to your account</p>
                </div>

                <?php if ($errorMessage !== ''): ?>
                    <div class="auth-alert auth-alert-error" role="alert"><?= h($errorMessage) ?></div>
                <?php endif; ?>

                <?php if ($successMessage !== ''): ?>
                    <div class="auth-alert auth-alert-success" role="status"><?= h($successMessage) ?></div>
                <?php endif; ?>

                <?php if ($infoMessage !== ''): ?>
                    <div class="auth-alert auth-alert-info" role="status"><?= h($infoMessage) ?></div>
                <?php endif; ?>

                <!-- Continue with Google -->
                <a href="login.php?google_auth=1<?= $nextParam !== '' ? '&next=' . urlencode($nextParam) : '' ?>" class="btn-google">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="#EA4335" d="M12 10.2v3.9h5.4c-.2 1.2-1.4 3.6-5.4 3.6-3.2 0-5.9-2.7-5.9-6s2.7-6 5.9-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.1 14.6 2.2 12 2.2 6.6 2.2 2.2 6.6 2.2 12s4.4 9.8 9.8 9.8c5.7 0 9.4-4 9.4-9.6 0-.6-.1-1.1-.2-1.6H12z"/>
                        <path fill="#34A853" d="M3.3 7.5l3.2 2.3C7.4 7.7 9.5 6.2 12 6.2c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.1 14.6 2.2 12 2.2 8.2 2.2 4.9 4.4 3.3 7.5z"/>
                        <path fill="#FBBC05" d="M12 21.8c2.6 0 4.8-.9 6.4-2.4l-3-2.5c-.8.6-1.9 1-3.4 1-2.6 0-4.8-1.7-5.6-4.1l-3.2 2.5c1.6 3.2 4.9 5.5 8.8 5.5z"/>
                        <path fill="#4285F4" d="M21.4 12.2c0-.7-.1-1.3-.2-2H12v3.9h5.4c-.3 1.4-1.1 2.4-2 3.1l3 2.5c1.8-1.6 3-4.1 3-7.5z"/>
                    </svg>
                    <span>Continue with Google</span>
                </a>

                <div class="auth-or-divider">OR</div>

                <!-- Login Form -->
                <form method="post" action="login.php" class="auth-form" id="loginForm" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="login_role" id="loginRoleInput" value="<?= h($selectedRole) ?>">
                    <?php if ($nextParam !== ''): ?>
                        <input type="hidden" name="next" value="<?= h($nextParam) ?>">
                    <?php endif; ?>

                    <!-- User Login / Admin Login Switcher -->
                    <div class="role-toggle-group" role="tablist" aria-label="Account Type">
                        <button
                            type="button"
                            class="role-toggle-btn <?= $selectedRole === 'customer' ? 'active' : '' ?>"
                            data-role="customer"
                            id="btnRoleUser"
                            role="tab"
                            aria-selected="<?= $selectedRole === 'customer' ? 'true' : 'false' ?>"
                        >
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <circle cx="12" cy="8" r="4"></circle>
                                <path d="M4.5 20.2C5.3 16.5 8.2 14.5 12 14.5C15.8 14.5 18.7 16.5 19.5 20.2H4.5Z"></path>
                            </svg>
                            <span>User Login</span>
                        </button>

                        <button
                            type="button"
                            class="role-toggle-btn <?= $selectedRole === 'admin' ? 'active' : '' ?>"
                            data-role="admin"
                            id="btnRoleAdmin"
                            role="tab"
                            aria-selected="<?= $selectedRole === 'admin' ? 'true' : 'false' ?>"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 2.8L19.5 6V11.8C19.5 16.5 16.3 20.4 12 21.8C7.7 20.4 4.5 16.5 4.5 11.8V6L12 2.8Z"></path>
                                <path d="M9.2 12.2L11.2 14.2L15.2 10.2"></path>
                            </svg>
                            <span>Admin Login</span>
                        </button>
                    </div>

                    <!-- Email Address -->
                    <div class="input-icon-wrap">
                        <span class="input-icon-left" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M3 6.5C3 5.4 3.9 4.5 5 4.5H19C20.1 4.5 21 5.4 21 6.5V17.5C21 18.6 20.1 19.5 19 19.5H5C3.9 19.5 3 18.6 3 17.5V6.5ZM5.2 6.8L12 11.8L18.8 6.8H5.2ZM19 17.5V9.1L12.6 13.8C12.2 14.1 11.8 14.1 11.4 13.8L5 9.1V17.5H19Z"/>
                            </svg>
                        </span>
                        <input
                            type="email"
                            name="email"
                            id="loginEmail"
                            class="auth-input"
                            placeholder="<?= $selectedRole === 'admin' ? 'Administrator Email Address' : 'Email Address' ?>"
                            value="<?= h($enteredEmail) ?>"
                            required
                            autocomplete="email"
                        >
                    </div>

                    <!-- Password -->
                    <div class="input-icon-wrap">
                        <span class="input-icon-left" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M7 10V7.8C7 4.9 9.2 2.8 12 2.8C14.8 2.8 17 4.9 17 7.8V10H18.2C19.2 10 20 10.8 20 11.8V19.2C20 20.2 19.2 21 18.2 21H5.8C4.8 21 4 20.2 4 19.2V11.8C4 10.8 4.8 10 5.8 10H7ZM9.2 10H14.8V7.8C14.8 6.2 13.6 5 12 5C10.4 5 9.2 6.2 9.2 7.8V10ZM12 13.8C11.1 13.8 10.4 14.5 10.4 15.4C10.4 16 10.7 16.5 11.2 16.8V18.3H12.8V16.8C13.3 16.5 13.6 16 13.6 15.4C13.6 14.5 12.9 13.8 12 13.8Z"/>
                            </svg>
                        </span>
                        <input
                            type="password"
                            name="password"
                            id="loginPassword"
                            class="auth-input"
                            placeholder="<?= $selectedRole === 'admin' ? 'Administrator Password' : 'Password' ?>"
                            required
                            autocomplete="current-password"
                        >
                        <button
                            type="button"
                            class="password-toggle-btn"
                            id="togglePasswordBtn"
                            aria-label="Show password"
                            aria-pressed="false"
                        >
                            <svg id="eyeOffIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19C6.5 19 2.3 15 1 12C1.7 10.4 2.9 8.8 4.4 7.5"></path>
                                <path d="M9.9 5.2A10.4 10.4 0 0 1 12 5C17.5 5 21.7 9 23 12C22.4 13.4 21.4 14.8 20.1 16"></path>
                                <path d="M14.1 14.1A3 3 0 0 1 9.9 9.9"></path>
                                <line x1="2" y1="2" x2="22" y2="22"></line>
                            </svg>
                            <svg id="eyeOnIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
                                <path d="M1 12C2.5 8 6.8 5 12 5C17.2 5 21.5 8 23 12C21.5 16 17.2 19 12 19C6.8 19 2.5 16 1 12Z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>

                    <!-- Remember Me & Forgot Password -->
                    <div class="auth-meta-row">
                        <label class="remember-label">
                            <input type="checkbox" name="remember_me" class="remember-checkbox" <?= $rememberChecked ? 'checked' : '' ?>>
                            <span>Remember Me</span>
                        </label>
                        <a href="forgot_password.php" class="forgot-link">Forgot Password?</a>
                    </div>

                    <!-- Sign In Button -->
                    <button type="submit" class="btn-signin" id="signInBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M15 3H19C20.1 3 21 3.9 21 5V19C21 20.1 20.1 21 19 21H15"></path>
                            <polyline points="10 17 15 12 10 7"></polyline>
                            <line x1="15" y1="12" x2="3" y2="12"></line>
                        </svg>
                        <span><?= $selectedRole === 'admin' ? 'Sign In as Admin' : 'Sign In' ?></span>
                    </button>

                    <p class="role-helper-note" id="roleHelperNote">
                        <?= $selectedRole === 'admin'
                            ? 'Signing in to the Store Administration Dashboard.'
                            : 'Signing in to your Customer Bookstore Account.' ?>
                    </p>
                </form>

                <p class="auth-register-prompt">
                    Don't have an account? <a href="register.php<?= $nextParam !== '' ? '?next=' . urlencode($nextParam) : '' ?>">Register Here</a>
                </p>

                <div class="back-home-divider">
                    <a href="index.php" class="back-home-link">
                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12 3L2.5 11.2H5.5V20.5H10.2V14.8H13.8V20.5H18.5V11.2H21.5L12 3Z"/>
                        </svg>
                        <span>Back to Home</span>
                    </a>
                </div>
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const roleInput = document.getElementById('loginRoleInput');
            const btnUser = document.getElementById('btnRoleUser');
            const btnAdmin = document.getElementById('btnRoleAdmin');
            const emailInput = document.getElementById('loginEmail');
            const passwordInput = document.getElementById('loginPassword');
            const signInSpan = document.querySelector('#signInBtn span');
            const roleHelper = document.getElementById('roleHelperNote');

            function setRole(role) {
                roleInput.value = role;
                const isAdmin = role === 'admin';
                btnUser.classList.toggle('active', !isAdmin);
                btnAdmin.classList.toggle('active', isAdmin);
                btnUser.setAttribute('aria-selected', isAdmin ? 'false' : 'true');
                btnAdmin.setAttribute('aria-selected', isAdmin ? 'true' : 'false');
                emailInput.placeholder = isAdmin ? 'Administrator Email Address' : 'Email Address';
                passwordInput.placeholder = isAdmin ? 'Administrator Password' : 'Password';
                if (signInSpan) {
                    signInSpan.textContent = isAdmin ? 'Sign In as Admin' : 'Sign In';
                }
                if (roleHelper) {
                    roleHelper.textContent = isAdmin
                        ? 'Signing in to the Store Administration Dashboard.'
                        : 'Signing in to your Customer Bookstore Account.';
                }
            }

            btnUser?.addEventListener('click', () => setRole('customer'));
            btnAdmin?.addEventListener('click', () => setRole('admin'));

            const toggleBtn = document.getElementById('togglePasswordBtn');
            const eyeOff = document.getElementById('eyeOffIcon');
            const eyeOn = document.getElementById('eyeOnIcon');

            toggleBtn?.addEventListener('click', () => {
                const showing = passwordInput.type === 'text';
                passwordInput.type = showing ? 'password' : 'text';
                toggleBtn.setAttribute('aria-pressed', showing ? 'false' : 'true');
                toggleBtn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
                if (eyeOff && eyeOn) {
                    eyeOff.style.display = showing ? 'block' : 'none';
                    eyeOn.style.display = showing ? 'none' : 'block';
                }
            });
        });
    </script>
</body>
</html>
