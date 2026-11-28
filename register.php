<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
restore_remembered_session($pdo);

$nextParam = trim((string)($_GET['next'] ?? $_POST['next'] ?? ''));

$existingUser = get_logged_in_user();
if ($existingUser !== null) {
    if ($existingUser['role'] === 'admin') {
        header('Location: admin.php');
    } else {
        $target = ($nextParam !== '' && str_ends_with($nextParam, '.php') && $nextParam !== 'admin.php') ? $nextParam : 'customer_dashboard.php';
        header('Location: ' . $target);
    }
    exit;
}

$fullName = trim((string)($_POST['full_name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$contactNumber = trim((string)($_POST['contact_number'] ?? ''));
$errorMessage = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf_token((string)($_POST['csrf_token'] ?? ''))) {
        $errorMessage = 'Security token expired. Please refresh the page and try again.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $result = register_customer($pdo, $fullName, $email, $contactNumber, $password, $confirm, false);
        if ($result['ok']) {
            $redir = 'login.php?registered=1&email=' . urlencode($email);
            if ($nextParam !== '') {
                $redir .= '&next=' . urlencode($nextParam);
            }
            header('Location: ' . $redir);
            exit;
        }
        $errorMessage = (string)$result['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Your Account - Online Books Store Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/register.css?v=1.0">
</head>
<body class="register-page">

    <!-- Dark Navy Blue Header Navigation -->
    <header class="reg-header">
        <div class="reg-nav-container">
            <a href="index.php" class="reg-brand" aria-label="Online Books Store Management System Home">
                <span class="reg-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 12C6 9.79086 7.79086 8 10 8H24C28.4183 8 32 11.5817 32 16V48C28.5 45 23.5 43.5 18 43.5H10C7.79086 43.5 6 41.7091 6 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                        <path d="M58 12C58 9.79086 56.2091 8 54 8H40C35.5817 8 32 11.5817 32 16V48C35.5 45 40.5 43.5 46 43.5H54C56.2091 43.5 58 41.7091 58 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                        <path d="M12 16.5C15.5 15 20.5 15.2 25 17.5M12 24.5C15.5 23 20.5 23.2 25 25.5M12 32.5C15.5 31 20.5 31.2 25 33.5" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                        <path d="M52 16.5C48.5 15 43.5 15.2 39 17.5M52 24.5C48.5 23 43.5 23.2 39 25.5M52 32.5C48.5 31 43.5 31.2 39 33.5" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                        <path d="M3 15V45.5C3 47.433 4.567 49 6.5 49H23.5C27 49 29.8 50.5 32 52.5C34.2 50.5 37 49 40.5 49H57.5C59.433 49 61 47.433 61 45.5V15" stroke="#f5c518" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="reg-brand-text">
                    <span>Online Books Store</span>
                    <span>Management System</span>
                </span>
            </a>

            <button class="reg-mobile-btn" type="button" id="regMobileBtn" aria-label="Toggle navigation" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>

            <nav class="reg-nav-links" id="regNavLinks" aria-label="Primary Navigation">
                <a href="index.php" class="reg-nav-link">Home</a>
                <a href="shop.php" class="reg-nav-link">Shop Books</a>
                <a href="categories.php" class="reg-nav-link">Categories</a>
                <a href="about.php" class="reg-nav-link">About Us</a>
                <a href="contact.php" class="reg-nav-link">Contact Us</a>
            </nav>
        </div>
    </header>

    <!-- Split Layout: 46% Library Image / 54% Cream Registration Form -->
    <main class="reg-split">
        <!-- Left Side: Library Image with Open Book & Stacked Books -->
        <section class="reg-left-media" aria-label="Library Reading Scene">
            <img
                src="assets/images/hero-library.jpg"
                alt="Warm library bookshelves filled with books and green indoor plants"
                class="reg-library-photo"
            >
            <div class="reg-library-tint" aria-hidden="true"></div>
            <img
                src="assets/images/open-book-stack.svg"
                alt="Large open book resting on stacked hardcover books"
                class="reg-open-book-foreground"
            >
        </section>

        <!-- Right Side: Cream Registration Form -->
        <section class="reg-right-panel" aria-label="Create Account Form">
            <div class="reg-form-box">
                <h1 class="reg-title">Create Your Account</h1>
                <p class="reg-subtitle">Join our book community</p>

                <?php if ($errorMessage !== ''): ?>
                    <div class="reg-alert reg-alert-error" role="alert"><?= h($errorMessage) ?></div>
                <?php endif; ?>

                <form method="post" action="register.php" class="reg-form" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <?php if ($nextParam !== ''): ?>
                        <input type="hidden" name="next" value="<?= h($nextParam) ?>">
                    <?php endif; ?>

                    <!-- 1. Full Name -->
                    <div class="reg-input-wrap">
                        <span class="reg-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <circle cx="12" cy="8" r="4"></circle>
                                <path d="M4.5 20.2C5.3 16.5 8.2 14.5 12 14.5C15.8 14.5 18.7 16.5 19.5 20.2H4.5Z"></path>
                            </svg>
                        </span>
                        <input
                            type="text"
                            name="full_name"
                            class="reg-input"
                            placeholder="Full Name"
                            value="<?= h($fullName) ?>"
                            required
                            autocomplete="name"
                        >
                    </div>

                    <!-- 2. Email Address -->
                    <div class="reg-input-wrap">
                        <span class="reg-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M3 6.5C3 5.4 3.9 4.5 5 4.5H19C20.1 4.5 21 5.4 21 6.5V17.5C21 18.6 20.1 19.5 19 19.5H5C3.9 19.5 3 18.6 3 17.5V6.5ZM5.2 6.8L12 11.8L18.8 6.8H5.2ZM19 17.5V9.1L12.6 13.8C12.2 14.1 11.8 14.1 11.4 13.8L5 9.1V17.5H19Z"/>
                            </svg>
                        </span>
                        <input
                            type="email"
                            name="email"
                            class="reg-input"
                            placeholder="Email Address"
                            value="<?= h($email) ?>"
                            required
                            autocomplete="email"
                        >
                    </div>

                    <!-- 3. Contact Number -->
                    <div class="reg-input-wrap">
                        <span class="reg-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M6.62 10.79C8.06 13.62 10.38 15.94 13.21 17.38L15.41 15.18C15.69 14.9 16.08 14.82 16.43 14.93C17.55 15.3 18.76 15.5 20 15.5C20.55 15.5 21 15.95 21 16.5V20C21 20.55 20.55 21 20 21C10.61 21 3 13.39 3 4C3 3.45 3.45 3 4 3H7.5C8.05 3 8.5 3.45 8.5 4C8.5 5.25 8.7 6.45 9.07 7.57C9.18 7.92 9.1 8.31 8.82 8.59L6.62 10.79Z"/>
                            </svg>
                        </span>
                        <input
                            type="tel"
                            name="contact_number"
                            class="reg-input"
                            placeholder="Contact Number"
                            value="<?= h($contactNumber) ?>"
                            required
                            autocomplete="tel"
                        >
                    </div>

                    <!-- 4. Password -->
                    <div class="reg-input-wrap">
                        <span class="reg-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M7 10V7.8C7 4.9 9.2 2.8 12 2.8C14.8 2.8 17 4.9 17 7.8V10H18.2C19.2 10 20 10.8 20 11.8V19.2C20 20.2 19.2 21 18.2 21H5.8C4.8 21 4 20.2 4 19.2V11.8C4 10.8 4.8 10 5.8 10H7ZM9.2 10H14.8V7.8C14.8 6.2 13.6 5 12 5C10.4 5 9.2 6.2 9.2 7.8V10Z"/>
                            </svg>
                        </span>
                        <input
                            type="password"
                            name="password"
                            id="regPassword"
                            class="reg-input"
                            placeholder="Password"
                            minlength="6"
                            required
                            autocomplete="new-password"
                        >
                        <button type="button" class="reg-eye-btn js-toggle-pw" data-target="regPassword" aria-label="Show password" aria-pressed="false">
                            <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19C6.5 19 2.3 15 1 12C1.7 10.4 2.9 8.8 4.4 7.5"></path>
                                <path d="M9.9 5.2A10.4 10.4 0 0 1 12 5C17.5 5 21.7 9 23 12C22.4 13.4 21.4 14.8 20.1 16"></path>
                                <path d="M14.1 14.1A3 3 0 0 1 9.9 9.9"></path>
                                <line x1="2" y1="2" x2="22" y2="22"></line>
                            </svg>
                            <svg class="icon-eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
                                <path d="M1 12C2.5 8 6.8 5 12 5C17.2 5 21.5 8 23 12C21.5 16 17.2 19 12 19C6.8 19 2.5 16 1 12Z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>

                    <!-- 5. Confirm Password -->
                    <div class="reg-input-wrap">
                        <span class="reg-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M7 10V7.8C7 4.9 9.2 2.8 12 2.8C14.8 2.8 17 4.9 17 7.8V10H18.2C19.2 10 20 10.8 20 11.8V19.2C20 20.2 19.2 21 18.2 21H5.8C4.8 21 4 20.2 4 19.2V11.8C4 10.8 4.8 10 5.8 10H7ZM9.2 10H14.8V7.8C14.8 6.2 13.6 5 12 5C10.4 5 9.2 6.2 9.2 7.8V10Z"/>
                            </svg>
                        </span>
                        <input
                            type="password"
                            name="confirm_password"
                            id="regConfirmPassword"
                            class="reg-input"
                            placeholder="Confirm Password"
                            minlength="6"
                            required
                            autocomplete="new-password"
                        >
                        <button type="button" class="reg-eye-btn js-toggle-pw" data-target="regConfirmPassword" aria-label="Show confirm password" aria-pressed="false">
                            <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19C6.5 19 2.3 15 1 12C1.7 10.4 2.9 8.8 4.4 7.5"></path>
                                <path d="M9.9 5.2A10.4 10.4 0 0 1 12 5C17.5 5 21.7 9 23 12C22.4 13.4 21.4 14.8 20.1 16"></path>
                                <path d="M14.1 14.1A3 3 0 0 1 9.9 9.9"></path>
                                <line x1="2" y1="2" x2="22" y2="22"></line>
                            </svg>
                            <svg class="icon-eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
                                <path d="M1 12C2.5 8 6.8 5 12 5C17.2 5 21.5 8 23 12C21.5 16 17.2 19 12 19C6.8 19 2.5 16 1 12Z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>

                    <!-- Register Account Button -->
                    <button type="submit" class="reg-submit-btn">Register Account</button>
                </form>

                <p class="reg-login-prompt">
                    Already have an account? <a href="login.php<?= $nextParam !== '' ? '?next=' . urlencode($nextParam) : '' ?>">Login here</a>.
                </p>
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const mobileBtn = document.getElementById('regMobileBtn');
            const navLinks = document.getElementById('regNavLinks');
            mobileBtn?.addEventListener('click', () => {
                const open = navLinks.classList.toggle('open');
                mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });

            document.querySelectorAll('.js-toggle-pw').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const input = document.getElementById(btn.getAttribute('data-target') || '');
                    if (!input) return;
                    const isVisible = input.type === 'text';
                    input.type = isVisible ? 'password' : 'text';
                    btn.setAttribute('aria-pressed', isVisible ? 'false' : 'true');
                    const offIcon = btn.querySelector('.icon-eye-off');
                    const onIcon = btn.querySelector('.icon-eye-on');
                    if (offIcon && onIcon) {
                        offIcon.style.display = isVisible ? 'block' : 'none';
                        onIcon.style.display = isVisible ? 'none' : 'block';
                    }
                });
            });
        });
    </script>
</body>
</html>
