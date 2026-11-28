<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
$step = 'request';
$resetToken = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$generatedResetLink = '';
$errorMessage = '';
$infoMessage = '';

if ($resetToken !== '') {
    $step = 'reset';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf_token((string)($_POST['csrf_token'] ?? ''))) {
        $errorMessage = 'Security token expired. Please try again.';
    } else {
        $action = (string)($_POST['action'] ?? 'request');

        if ($action === 'request') {
            $email = trim((string)($_POST['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errorMessage = 'Please enter a valid email address.';
            } else {
                $stmt = $pdo->prepare('SELECT id, full_name FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                if ($user) {
                    $rawToken = bin2hex(random_bytes(20));
                    $tokenHash = hash('sha256', $rawToken);
                    $expiresAt = date('Y-m-d H:i:s', time() + 1800);

                    $ins = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, used) VALUES (?, ?, ?, 0)');
                    $ins->execute([(int)$user['id'], $tokenHash, $expiresAt]);

                    $generatedResetLink = 'forgot_password.php?token=' . urlencode($rawToken);
                }
                $infoMessage = 'If an account matches that email address, a secure password reset token has been generated (valid for 30 minutes).';
            }
        } elseif ($action === 'reset') {
            $step = 'reset';
            $newPass = (string)($_POST['password'] ?? '');
            $confirmPass = (string)($_POST['confirm_password'] ?? '');

            if (strlen($newPass) < 6) {
                $errorMessage = 'New password must be at least 6 characters long.';
            } elseif ($newPass !== $confirmPass) {
                $errorMessage = 'Passwords do not match.';
            } else {
                $tokenHash = hash('sha256', $resetToken);
                $stmt = $pdo->prepare('
                    SELECT id, user_id, expires_at, used
                    FROM password_resets
                    WHERE token_hash = ?
                    ORDER BY id DESC
                    LIMIT 1
                ');
                $stmt->execute([$tokenHash]);
                $resetRow = $stmt->fetch();

                if (!$resetRow || (int)$resetRow['used'] === 1 || strtotime((string)$resetRow['expires_at']) < time()) {
                    $errorMessage = 'This reset token is invalid or has expired. Please request a new reset.';
                } else {
                    $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                    $upd->execute([password_hash($newPass, PASSWORD_DEFAULT), (int)$resetRow['user_id']]);

                    $mark = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE id = ?');
                    $mark->execute([(int)$resetRow['id']]);

                    header('Location: login.php?reset=1');
                    exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Online Books Store Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css?v=1.1">
</head>
<body class="auth-page">
    <div class="auth-bg-wrap" aria-hidden="true">
        <img src="assets/images/hero-library.jpg" alt="" class="auth-bg-img">
        <div class="auth-bg-overlay"></div>
    </div>

    <div class="auth-bottom-wave" aria-hidden="true">
        <svg viewBox="0 0 1440 140" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M0,74 C180,124 380,124 620,66 C870,6 1160,12 1440,80 L1440,140 L0,140 Z" fill="#e6b328"/>
            <path d="M0,84 C180,132 380,132 620,76 C870,16 1160,22 1440,88 L1440,140 L0,140 Z" fill="#081c38"/>
        </svg>
    </div>

    <main class="auth-shell">
        <section class="auth-brand-col">
            <h2 class="auth-left-brand">Online Books Store<br>Management System</h2>
            <div class="gold-diamond-divider" aria-hidden="true">
                <span class="line"></span><span class="diamond"></span><span class="line right"></span>
            </div>
            <h1 class="auth-left-heading">Recover Your<br>Reader <span class="gold-word">Account.</span></h1>
            <p class="auth-left-subtitle">Reset your password securely and get back<br>to discovering your next great read.</p>
            <img src="assets/images/book-stack-kia.svg" alt="Stack of hardcover books labeled Knowledge, Inspiration, and Achievement" class="auth-book-stack">
        </section>

        <section class="auth-card-col">
            <div class="auth-card">
                <div class="auth-card-header">
                    <h2 class="auth-card-brand">Online Books Store<br>Management System</h2>
                    <div class="card-gold-divider" aria-hidden="true">
                        <span class="line"></span><span class="dot"></span><span class="line right"></span>
                    </div>
                    <h3 class="auth-card-title"><?= $step === 'reset' ? 'Set New Password' : 'Forgot Password' ?></h3>
                    <p class="auth-card-subtitle">
                        <?= $step === 'reset' ? 'Enter a strong new password below' : 'Enter your registered email address' ?>
                    </p>
                </div>

                <?php if ($errorMessage !== ''): ?>
                    <div class="auth-alert auth-alert-error" role="alert"><?= h($errorMessage) ?></div>
                <?php endif; ?>

                <?php if ($infoMessage !== ''): ?>
                    <div class="auth-alert auth-alert-success" role="status">
                        <?= h($infoMessage) ?>
                        <?php if ($generatedResetLink !== ''): ?>
                            <div style="margin-top:8px;">
                                <a href="<?= h($generatedResetLink) ?>" style="color:#0b213f;font-weight:700;text-decoration:underline;">
                                    Proceed to Reset Password &rarr;
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($step === 'request'): ?>
                    <form method="post" action="forgot_password.php" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="request">
                        <div class="input-icon-wrap">
                            <span class="input-icon-left" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M3 6.5C3 5.4 3.9 4.5 5 4.5H19C20.1 4.5 21 5.4 21 6.5V17.5C21 18.6 20.1 19.5 19 19.5H5C3.9 19.5 3 18.6 3 17.5V6.5ZM5.2 6.8L12 11.8L18.8 6.8H5.2ZM19 17.5V9.1L12.6 13.8C12.2 14.1 11.8 14.1 11.4 13.8L5 9.1V17.5H19Z"/>
                                </svg>
                            </span>
                            <input type="email" name="email" class="auth-input" placeholder="Registered Email Address" required>
                        </div>
                        <button type="submit" class="btn-signin">Request Password Reset</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="forgot_password.php" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="reset">
                        <input type="hidden" name="token" value="<?= h($resetToken) ?>">
                        <div class="input-icon-wrap">
                            <span class="input-icon-left" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M7 10V7.8C7 4.9 9.2 2.8 12 2.8C14.8 2.8 17 4.9 17 7.8V10H18.2C19.2 10 20 10.8 20 11.8V19.2C20 20.2 19.2 21 18.2 21H5.8C4.8 21 4 20.2 4 19.2V11.8C4 10.8 4.8 10 5.8 10H7Z"/>
                                </svg>
                            </span>
                            <input type="password" name="password" class="auth-input" placeholder="New Password (min. 6 chars)" minlength="6" required>
                        </div>
                        <div class="input-icon-wrap">
                            <span class="input-icon-left" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M7 10V7.8C7 4.9 9.2 2.8 12 2.8C14.8 2.8 17 4.9 17 7.8V10H18.2C19.2 10 20 10.8 20 11.8V19.2C20 20.2 19.2 21 18.2 21H5.8C4.8 21 4 20.2 4 19.2V11.8C4 10.8 4.8 10 5.8 10H7Z"/>
                                </svg>
                            </span>
                            <input type="password" name="confirm_password" class="auth-input" placeholder="Confirm New Password" minlength="6" required>
                        </div>
                        <button type="submit" class="btn-signin">Update Password</button>
                    </form>
                <?php endif; ?>

                <p class="auth-register-prompt">
                    Remembered your password? <a href="login.php">Sign In Here</a>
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
</body>
</html>
