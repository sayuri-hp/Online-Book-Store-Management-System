<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
$sessionUser = require_customer($pdo);

if ($sessionUser['role'] === 'admin' && !isset($_GET['view'])) {
    header('Location: admin.php');
    exit;
}

$userId = (int)$sessionUser['id'];
$uStmt = $pdo->prepare('SELECT id, full_name, email, contact_number, profile_image, role, created_at FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$userId]);
$customer = $uStmt->fetch();
if (!$customer) {
    logout_user($pdo);
    header('Location: login.php');
    exit;
}

$allowedTabs = [
    'dashboard',
    'profile',
    'orders',
    'track',
    'wishlist',
    'addresses',
    'payments',
    'notifications',
    'password',
];

$activeTab = (string)($_GET['tab'] ?? $_POST['tab'] ?? 'dashboard');
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'dashboard';
}

$flashSuccess = '';
$flashError = '';

if (isset($_GET['welcome'])) {
    $flashSuccess = 'Welcome to your Online Books Store Customer Dashboard!';
}

// -----------------------------------------------------------------------------
// POST ACTIONS HANDLER
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!verify_csrf_token($csrf)) {
        $flashError = 'Security token expired. Please refresh and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        // 1. My Profile Update (with Profile Picture Upload)
        if ($action === 'update_profile') {
            $activeTab = 'profile';
            $newName = trim((string)($_POST['full_name'] ?? ''));
            $newEmail = trim((string)($_POST['email'] ?? ''));
            $newPhone = trim((string)($_POST['contact_number'] ?? ''));
            $digits = preg_replace('/\D+/', '', $newPhone) ?? '';

            if (mb_strlen($newName) < 2) {
                $flashError = 'Full name must be at least 2 characters.';
            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Please enter a valid email address.';
            } elseif ($newPhone !== '' && (strlen($digits) < 7 || strlen($digits) > 15 || !preg_match('/^[0-9+\-\s()]{7,20}$/', $newPhone))) {
                $flashError = 'Please enter a valid contact number (7 to 15 digits).';
            } else {
                $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ? LIMIT 1');
                $dup->execute([$newEmail, $userId]);
                if ($dup->fetch()) {
                    $flashError = 'That email address is already registered to another account.';
                } else {
                    $avatarPath = (string)($customer['profile_image'] ?? '');
                    // Handle Profile Image Upload
                    if (!empty($_FILES['profile_photo']['name']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
                        $fileSize = (int)($_FILES['profile_photo']['size'] ?? 0);
                        if ($fileSize > 5 * 1024 * 1024) {
                            $flashError = 'Profile image size must not exceed 5MB.';
                        } else {
                            $tmp = $_FILES['profile_photo']['tmp_name'];
                            $finfo = finfo_open(FILEINFO_MIME_TYPE);
                            $mime = finfo_file($finfo, $tmp);
                            finfo_close($finfo);
                            $allowedMimes = [
                                'image/jpeg' => 'jpg',
                                'image/jpg'  => 'jpg',
                                'image/png'  => 'png',
                                'image/webp' => 'webp',
                            ];
                            if (isset($allowedMimes[$mime])) {
                                $ext = $allowedMimes[$mime];
                                $uniqueId = bin2hex(random_bytes(4));
                                $filename = 'avatar_' . $userId . '_' . time() . '_' . $uniqueId . '.' . $ext;
                                $destDir = __DIR__ . '/uploads/avatars';
                                if (!is_dir($destDir)) {
                                    mkdir($destDir, 0775, true);
                                }
                                $dest = $destDir . '/' . $filename;
                                if (move_uploaded_file($tmp, $dest)) {
                                    // Remove old uploaded avatar file if it was a user upload
                                    if ($avatarPath !== '' && file_exists(__DIR__ . '/' . $avatarPath) && str_starts_with($avatarPath, 'uploads/avatars/')) {
                                        @unlink(__DIR__ . '/' . $avatarPath);
                                    }
                                    $avatarPath = 'uploads/avatars/' . $filename;
                                }
                            } else {
                                $flashError = 'Invalid image format. Allowed formats: JPG, JPEG, PNG, WEBP.';
                            }
                        }
                    }

                    if ($flashError === '') {
                        $upd = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, contact_number = ?, profile_image = ? WHERE id = ?');
                        $upd->execute([$newName, $newEmail, $newPhone, $avatarPath, $userId]);
                        $customer['full_name'] = $newName;
                        $customer['email'] = $newEmail;
                        $customer['contact_number'] = $newPhone;
                        $customer['profile_image'] = $avatarPath;
                        set_user_session($customer);
                        $flashSuccess = 'Your profile information has been updated successfully.';
                    }
                }
            }
        }

        // 2. Change Password
        elseif ($action === 'change_password') {
            $activeTab = 'password';
            $currentPw = (string)($_POST['current_password'] ?? '');
            $newPw = (string)($_POST['new_password'] ?? '');
            $confirmPw = (string)($_POST['confirm_password'] ?? '');

            $pwStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $pwStmt->execute([$userId]);
            $currentHash = (string)$pwStmt->fetchColumn();

            if (!password_verify($currentPw, $currentHash)) {
                $flashError = 'Your current password is incorrect.';
            } elseif (strlen($newPw) < 6) {
                $flashError = 'New password must be at least 6 characters long.';
            } elseif ($newPw !== $confirmPw) {
                $flashError = 'New password and confirmation do not match.';
            } else {
                $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $upd->execute([password_hash($newPw, PASSWORD_DEFAULT), $userId]);
                $flashSuccess = 'Your password has been changed securely.';
            }
        }

        // 3. Add Saved Address
        elseif ($action === 'add_address') {
            $activeTab = 'addresses';
            $recipient = trim((string)($_POST['recipient_name'] ?? ''));
            $phone = trim((string)($_POST['contact_number'] ?? ''));
            $addrLine = trim((string)($_POST['address_line'] ?? ''));
            $province = trim((string)($_POST['province'] ?? ''));
            $city = trim((string)($_POST['city'] ?? ''));
            $barangay = trim((string)($_POST['barangay'] ?? ''));
            $isDefault = isset($_POST['is_default']) ? 1 : 0;

            if ($recipient === '' || $addrLine === '' || $province === '' || $city === '' || $barangay === '') {
                $flashError = 'Please complete all address fields including Province, City, and Barangay.';
            } else {
                if ($isDefault === 1) {
                    $pdo->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
                }
                $ins = $pdo->prepare('
                    INSERT INTO user_addresses (user_id, recipient_name, contact_number, address_line, province, city, barangay, is_default)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $ins->execute([$userId, $recipient, $phone, $addrLine, $province, $city, $barangay, $isDefault]);
                $flashSuccess = 'New delivery address added successfully.';
            }
        }

        // 4. Delete Saved Address
        elseif ($action === 'delete_address') {
            $activeTab = 'addresses';
            $addrId = (int)($_POST['address_id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM user_addresses WHERE id = ? AND user_id = ?');
            $del->execute([$addrId, $userId]);
            $flashSuccess = 'Address removed from your account.';
        }

        // 5. Set Default Address
        elseif ($action === 'set_default_address') {
            $activeTab = 'addresses';
            $addrId = (int)($_POST['address_id'] ?? 0);
            $pdo->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?')->execute([$addrId, $userId]);
            $flashSuccess = 'Default delivery address updated.';
        }

        // 6. Wishlist Actions
        elseif ($action === 'add_to_wishlist') {
            $bookId = (int)($_POST['book_id'] ?? 0);
            if ($bookId > 0) {
                $insIgnore = (DB_DRIVER === 'mysql') ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
                $pdo->prepare("$insIgnore INTO wishlists (user_id, book_id) VALUES (?, ?)")->execute([$userId, $bookId]);
                $flashSuccess = 'Book saved to your wishlist!';
            }
        } elseif ($action === 'remove_from_wishlist') {
            $activeTab = 'wishlist';
            $bookId = (int)($_POST['book_id'] ?? 0);
            $pdo->prepare('DELETE FROM wishlists WHERE user_id = ? AND book_id = ?')->execute([$userId, $bookId]);
            $flashSuccess = 'Book removed from wishlist.';
        } elseif ($action === 'move_wishlist_to_cart') {
            $activeTab = 'wishlist';
            $bookId = (int)($_POST['book_id'] ?? 0);
            if ($bookId > 0) {
                if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
                    $_SESSION['cart'] = [];
                }
                $_SESSION['cart'][$bookId] = ($_SESSION['cart'][$bookId] ?? 0) + 1;
                $pdo->prepare('DELETE FROM wishlists WHERE user_id = ? AND book_id = ?')->execute([$userId, $bookId]);
                $flashSuccess = 'Book moved from wishlist to your shopping cart!';
            }
        }

        // 7. Notification Actions
        elseif ($action === 'mark_all_notifications_read') {
            $activeTab = 'notifications';
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? OR user_id IS NULL')->execute([$userId]);
            $flashSuccess = 'All notifications marked as read.';
        }
    }
}

// -----------------------------------------------------------------------------
// HELPER FUNCTIONS & DATA RETRIEVAL
// -----------------------------------------------------------------------------
if (!function_exists('customer_status_badge')) {
    function customer_status_badge(string $rawStatus): array
    {
        $st = strtolower(trim($rawStatus));
        if ($st === 'pending' || $st === 'confirmed') {
            return ['label' => 'Pending', 'class' => 'badge-pending'];
        }
        if ($st === 'processing') {
            return ['label' => 'Processing', 'class' => 'badge-processing'];
        }
        if ($st === 'shipped') {
            return ['label' => 'Shipped', 'class' => 'badge-shipped'];
        }
        if ($st === 'delivered') {
            return ['label' => 'Delivered', 'class' => 'badge-delivered'];
        }
        if ($st === 'cancelled' || $st === 'canceled') {
            return ['label' => 'Cancelled', 'class' => 'badge-cancelled'];
        }
        return ['label' => ucfirst($rawStatus), 'class' => 'badge-pending'];
    }
}

if (!function_exists('format_cust_order_ref')) {
    function format_cust_order_ref(array $order): string
    {
        $ref = trim((string)($order['order_reference'] ?? ''));
        if ($ref !== '') {
            return str_starts_with($ref, '#') ? $ref : '#' . $ref;
        }
        return '#ORD-' . str_pad((string)$order['id'], 6, '0', STR_PAD_LEFT);
    }
}

// Retrieve customer statistics strictly by authenticated user_id
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN LOWER(status) IN ('pending', 'confirmed') THEN 1 ELSE 0 END), 0) AS pending_orders,
        COALESCE(SUM(CASE WHEN LOWER(status) = 'processing' THEN 1 ELSE 0 END), 0) AS processing_orders,
        COALESCE(SUM(CASE WHEN LOWER(status) = 'shipped' THEN 1 ELSE 0 END), 0) AS shipped_orders,
        COALESCE(SUM(CASE WHEN LOWER(status) = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered_orders,
        COALESCE(SUM(CASE WHEN LOWER(status) != 'cancelled' THEN total_amount ELSE 0 END), 0) AS total_spent
    FROM orders
    WHERE user_id = ?
");
$statsStmt->execute([$userId]);
$stats = $statsStmt->fetch() ?: [
    'total_orders' => 0,
    'pending_orders' => 0,
    'processing_orders' => 0,
    'shipped_orders' => 0,
    'delivered_orders' => 0,
    'total_spent' => 0.0,
];

// Orders query (isolated to current customer)
$ordersStmt = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC');
$ordersStmt->execute([$userId]);
$allOrders = $ordersStmt->fetchAll();
$recentOrders = array_slice($allOrders, 0, 3);

// Retrieve items for My Orders and Track view
$itemsByOrder = [];
if (!empty($allOrders)) {
    $orderIds = array_map(static fn(array $o): int => (int)$o['id'], $allOrders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare("
        SELECT oi.order_id, oi.quantity, oi.unit_price, b.title, b.cover_image
        FROM order_items oi
        JOIN books b ON b.id = oi.book_id
        WHERE oi.order_id IN ($placeholders)
    ");
    $itemsStmt->execute($orderIds);
    foreach ($itemsStmt->fetchAll() as $row) {
        $itemsByOrder[(int)$row['order_id']][] = $row;
    }
}

// Recommended books for Customer Dashboard
$recBooksStmt = $pdo->query('
    SELECT b.*, c.name AS category_name
    FROM books b
    JOIN categories c ON c.id = b.category_id
    WHERE b.stock > 0
    ORDER BY b.rating DESC, b.reviews_count DESC
    LIMIT 4
');
$recommendedBooks = $recBooksStmt->fetchAll();

// Wishlist books query
$wishlistStmt = $pdo->prepare('
    SELECT w.id AS wishlist_id, w.created_at AS wished_at, b.*, c.name AS category_name
    FROM wishlists w
    JOIN books b ON b.id = w.book_id
    JOIN categories c ON c.id = b.category_id
    WHERE w.user_id = ?
    ORDER BY w.id DESC
');
$wishlistStmt->execute([$userId]);
$wishlistItems = $wishlistStmt->fetchAll();

// Customer Addresses query
$addrStmt = $pdo->prepare('SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
$addrStmt->execute([$userId]);
$userAddresses = $addrStmt->fetchAll();

// Customer Payment History query
$payStmt = $pdo->prepare('
    SELECT p.*, o.order_reference
    FROM payments p
    LEFT JOIN orders o ON o.id = p.order_id
    WHERE p.user_id = ? OR o.user_id = ?
    ORDER BY p.id DESC
');
$payStmt->execute([$userId, $userId]);
$paymentRecords = $payStmt->fetchAll();

if (empty($paymentRecords) && !empty($allOrders)) {
    // Populate view from orders if payments table was just introduced
    foreach ($allOrders as $ord) {
        $paymentRecords[] = [
            'id' => (int)$ord['id'],
            'order_reference' => (string)($ord['order_reference'] ?? ('ORD-' . $ord['id'])),
            'payment_reference' => (string)($ord['payment_reference'] ?? ('REF-' . $ord['id'])),
            'payment_method' => (string)$ord['payment_method'],
            'amount' => (float)$ord['total_amount'],
            'status' => (string)($ord['payment_status'] ?? 'Paid'),
            'created_at' => (string)$ord['created_at'],
        ];
    }
}

// Customer Notifications query
$notifStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? OR user_id IS NULL ORDER BY id DESC LIMIT 25');
$notifStmt->execute([$userId]);
$notifications = $notifStmt->fetchAll();
$unreadNotifsCount = get_unread_notifications_count($pdo, $userId);

// Track order lookup
$trackQuery = trim((string)($_GET['ref'] ?? ''));
$trackedOrder = null;
$trackSearched = $trackQuery !== '';
if ($activeTab === 'track' && $trackSearched) {
    $cleanRef = ltrim($trackQuery, '#');
    foreach ($allOrders as $ord) {
        $ordRef = trim((string)($ord['order_reference'] ?? ''));
        $fallbackRef = 'ORD-' . str_pad((string)$ord['id'], 6, '0', STR_PAD_LEFT);
        if (
            ($ordRef !== '' && strcasecmp(ltrim($ordRef, '#'), $cleanRef) === 0)
            || strcasecmp($fallbackRef, $cleanRef) === 0
            || (string)$ord['id'] === $cleanRef
        ) {
            $trackedOrder = $ord;
            break;
        }
    }
}

$cartCount = get_cart_count();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard - Online Books Store Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=2.2">
    <link rel="stylesheet" href="assets/css/checkout.css?v=2.2">
</head>
<body class="cust-dash-body">

    <!-- FULL-WIDTH TOP HEADER (DARK NAVY #071B40) -->
    <header class="cust-top-header">
        <div class="cust-header-left">
            <button type="button" class="cust-mobile-menu-btn" id="custSidebarToggle" aria-label="Toggle navigation menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>

            <!-- Gold Open-Book Logo -->
            <a href="index.php" class="cust-brand-link" title="Online Books Store Home">
                <span class="cust-gold-logo" aria-hidden="true">
                    <svg viewBox="0 0 64 54" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 10C6 7.8 7.8 6 10 6H25C29.4 6 32 9.6 32 14V46C28.5 43 23.5 41.5 18 41.5H10C7.8 41.5 6 39.7 6 37.5V10Z" stroke="#FFC629" stroke-width="4.2" stroke-linejoin="round"/>
                        <path d="M58 10C58 7.8 56.2 6 54 6H39C34.6 6 32 9.6 32 14V46C35.5 43 40.5 41.5 46 41.5H54C56.2 41.5 58 39.7 58 37.5V10Z" stroke="#FFC629" stroke-width="4.2" stroke-linejoin="round"/>
                        <path d="M12 15C15.5 13.5 20.5 13.7 25 16M12 22.5C15.5 21 20.5 21.2 25 23.5M12 30C15.5 28.5 20.5 28.7 25 31" stroke="#FFC629" stroke-width="2.6" stroke-linecap="round"/>
                        <path d="M52 15C48.5 13.5 43.5 13.7 39 16M52 22.5C48.5 21 43.5 21.2 39 23.5M52 30C48.5 28.5 43.5 28.7 39 31" stroke="#FFC629" stroke-width="2.6" stroke-linecap="round"/>
                        <path d="M3 14V43.5C3 45.4 4.6 47 6.5 47H24C27.2 47 30 48.5 32 50.5C34 48.5 36.8 47 40 47H57.5C59.4 47 61 45.4 61 43.5V14" stroke="#FFC629" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>

                <!-- Vertical White Divider -->
                <span class="cust-brand-divider" aria-hidden="true"></span>

                <!-- Text Branding -->
                <div class="cust-brand-text">
                    <span class="cust-title-primary">Online Books Store</span>
                    <span class="cust-title-sub">Management System</span>
                </div>
            </a>
        </div>

        <div class="cust-header-right">
            <!-- Language Translation Icon -->
            <button type="button" class="cust-hdr-icon-btn" aria-label="Translate Language" title="English / Filipino">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 5h7M9 3v2c0 3.5-1.5 6.5-5 8.5M5 9c1.5 1.5 3 3.5 4 5M12 20l5-11 5 11M14 16h6"/>
                </svg>
            </button>

            <!-- Shopping Cart Icon with Red Count Badge -->
            <a href="cart.php" class="cust-hdr-cart-link" aria-label="Shopping Cart">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="21" r="1"></circle>
                    <circle cx="20" cy="21" r="1"></circle>
                    <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                </svg>
                <span class="cust-hdr-badge"><?= $cartCount > 0 ? $cartCount : 0 ?></span>
            </a>

            <!-- Customer Profile Avatar Icon -->
            <a href="customer_dashboard.php?tab=profile" class="cust-hdr-avatar-link" aria-label="My Profile" title="<?= h((string)$customer['full_name']) ?>">
                <?php if (!empty($customer['profile_image']) && file_exists(__DIR__ . '/' . $customer['profile_image'])): ?>
                    <img src="<?= h($customer['profile_image']) ?>" alt="Avatar" class="cust-avatar-img">
                <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 3c1.66 0 3 1.34 3 3s-1.34 3-3 3-3-1.34-3-3 1.34-3 3-3zm0 14.2c-2.5 0-4.71-1.28-6-3.22.03-1.99 4-3.08 6-3.08 1.99 0 5.97 1.09 6 3.08-1.29 1.94-3.5 3.22-6 3.22z"/>
                    </svg>
                <?php endif; ?>
            </a>
        </div>
    </header>

    <div class="cust-dash-layout">
        <!-- LEFT SIDEBAR (DARK NAVY #071B40) -->
        <aside class="cust-sidebar" id="custSidebar">
            <!-- Customer Avatar & Info -->
            <div class="cust-user-profile">
                <div class="cust-avatar-container">
                    <div class="cust-avatar-circle">
                        <?php if (!empty($customer['profile_image']) && file_exists(__DIR__ . '/' . $customer['profile_image'])): ?>
                            <img src="<?= h($customer['profile_image']) ?>" alt="Avatar" class="cust-avatar-img">
                        <?php else: ?>
                            <!-- Vector illustration avatar of customer -->
                            <svg viewBox="0 0 80 80" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="40" cy="40" r="40" fill="#E2E8F0"/>
                                <path d="M14 74C16 57 26 50 40 50C54 50 64 57 66 74" fill="#0A1D37"/>
                                <path d="M33 50L40 60L47 50L44 47L40 53L36 47L33 50Z" fill="#FFFFFF"/>
                                <rect x="35" y="42" width="10" height="9" fill="#E8B598"/>
                                <ellipse cx="40" cy="31" rx="14" ry="16" fill="#F4C7AE"/>
                                <path d="M25 28C24 20 28 14 40 14C52 14 56 20 55 28C53 23 50 20 40 20C30 20 27 23 25 28Z" fill="#1E293B"/>
                                <path d="M26 26C26 20 30 16 38 15C47 14 54 18 54 25C51 23 48 22 41 22C33 22 29 24 26 26Z" fill="#0F172A"/>
                                <ellipse cx="35" cy="30" rx="1.6" ry="2" fill="#0F172A"/>
                                <ellipse cx="45" cy="30" rx="1.6" ry="2" fill="#0F172A"/>
                                <path d="M32 26C34 25 37 25 38 26" stroke="#0F172A" stroke-width="1.2" stroke-linecap="round"/>
                                <path d="M42 26C43 25 46 25 48 26" stroke="#0F172A" stroke-width="1.2" stroke-linecap="round"/>
                                <path d="M37 38C38.5 40 41.5 40 43 38" stroke="#D97706" stroke-width="1.2" stroke-linecap="round"/>
                            </svg>
                        <?php endif; ?>
                    </div>
                    <?php if ($unreadNotifsCount > 0): ?>
                        <span class="cust-avatar-red-dot" title="<?= $unreadNotifsCount ?> unread notifications"><?= $unreadNotifsCount ?></span>
                    <?php endif; ?>
                </div>
                <h3 class="cust-user-fullname"><?= h((string)$customer['full_name']) ?></h3>
                <span class="cust-user-roletag">Customer</span>
            </div>

            <!-- Navigation Menu -->
            <nav class="cust-nav" aria-label="Customer Dashboard Navigation">
                <ul class="cust-nav-list">
                    <li>
                        <a href="customer_dashboard.php?tab=dashboard" class="cust-nav-item <?= $activeTab === 'dashboard' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9.5z"></path>
                                <polyline points="9 21 9 12 15 12 15 21"></polyline>
                            </svg>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=profile" class="cust-nav-item <?= $activeTab === 'profile' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                                <circle cx="12" cy="15" r="2"></circle>
                            </svg>
                            <span>My Profile</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=orders" class="cust-nav-item <?= $activeTab === 'orders' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                                <line x1="3" y1="6" x2="21" y2="6"></line>
                                <path d="M16 10a4 4 0 0 1-8 0"></path>
                            </svg>
                            <span>My Orders</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=track" class="cust-nav-item <?= $activeTab === 'track' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2a8 8 0 0 0-8 8c0 5.25 8 12 8 12s8-6.75 8-12a8 8 0 0 0-8-8z"></path>
                                <circle cx="12" cy="10" r="3"></circle>
                            </svg>
                            <span>Track Orders</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=wishlist" class="cust-nav-item <?= $activeTab === 'wishlist' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                            </svg>
                            <span>Wishlist (<?= count($wishlistItems) ?>)</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=addresses" class="cust-nav-item <?= $activeTab === 'addresses' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                                <polyline points="9 22 9 12 15 12 15 22"></polyline>
                            </svg>
                            <span>My Addresses</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=payments" class="cust-nav-item <?= $activeTab === 'payments' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="4" width="20" height="16" rx="3"></rect>
                                <line x1="2" y1="10" x2="22" y2="10"></line>
                            </svg>
                            <span>Payment History</span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=notifications" class="cust-nav-item <?= $activeTab === 'notifications' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                            </svg>
                            <span>Notifications <?php if ($unreadNotifsCount > 0): ?><small style="background:#ef4444;color:#fff;padding:1px 6px;border-radius:10px;font-size:11px;margin-left:4px;"><?= $unreadNotifsCount ?></small><?php endif; ?></span>
                        </a>
                    </li>
                    <li>
                        <a href="customer_dashboard.php?tab=password" class="cust-nav-item <?= $activeTab === 'password' ? 'is-active' : '' ?>">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 2l-2 2m-1.5 1.5L16 7l-2-2-1.5 1.5M10.5 13.5a4.5 4.5 0 1 1-6.36-6.36 4.5 4.5 0 0 1 6.36 6.36z"></path>
                                <line x1="10.5" y1="13.5" x2="19.5" y2="22.5"></line>
                            </svg>
                            <span>Change Password</span>
                        </a>
                    </li>
                    <li>
                        <a href="logout.php" class="cust-nav-item">
                            <svg class="cust-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                <polyline points="16 17 21 12 16 7"></polyline>
                                <line x1="21" y1="12" x2="9" y2="12"></line>
                            </svg>
                            <span>Logout</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </aside>

        <!-- MAIN CONTENT AREA (LIGHT BACKGROUND #F7F8FC) -->
        <main class="cust-main-content">
            <?php if ($flashSuccess !== ''): ?>
                <div class="cust-alert cust-alert-success"><?= h($flashSuccess) ?></div>
            <?php endif; ?>
            <?php if ($flashError !== ''): ?>
                <div class="cust-alert cust-alert-error"><?= h($flashError) ?></div>
            <?php endif; ?>

            <?php if ($activeTab === 'dashboard'): ?>
                <h1 class="cust-page-heading">My Dashboard</h1>

                <!-- FOUR STATISTIC CARDS (1 ROW ON DESKTOP - MATCHING SCREENSHOT 1) -->
                <section class="cust-stats-row" aria-label="Customer Summary Statistics">
                    <!-- CARD 1: Total Orders -->
                    <div class="cust-stat-card border-blue">
                        <div class="cust-stat-info">
                            <span class="cust-stat-title">Total Orders</span>
                            <span class="cust-stat-number"><?= (int)$stats['total_orders'] ?></span>
                        </div>
                        <div class="cust-stat-icon-wrap icon-blue">
                            <svg viewBox="0 0 24 24" fill="none" stroke="#38BDF8" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="9" cy="21" r="1.5"></circle>
                                <circle cx="20" cy="21" r="1.5"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                        </div>
                    </div>

                    <!-- CARD 2: Pending Orders -->
                    <div class="cust-stat-card border-orange">
                        <div class="cust-stat-info">
                            <span class="cust-stat-title">Pending Orders</span>
                            <span class="cust-stat-number num-orange"><?= (int)$stats['pending_orders'] ?></span>
                        </div>
                        <div class="cust-stat-icon-wrap icon-orange">
                            <svg viewBox="0 0 24 24" fill="none" stroke="#FF8A00" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="12 6 12 12 16 14"></polyline>
                            </svg>
                        </div>
                    </div>

                    <!-- CARD 3: Delivered Orders -->
                    <div class="cust-stat-card border-green">
                        <div class="cust-stat-info">
                            <span class="cust-stat-title">Delivered Orders</span>
                            <span class="cust-stat-number"><?= (int)$stats['delivered_orders'] ?></span>
                        </div>
                        <div class="cust-stat-icon-wrap icon-green">
                            <svg viewBox="0 0 24 24" fill="none" stroke="#16B96A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                <polyline points="22 4 12 14.01 9 11.01"></polyline>
                            </svg>
                        </div>
                    </div>

                    <!-- CARD 4: Total Spent -->
                    <div class="cust-stat-card border-purple">
                        <div class="cust-stat-info">
                            <span class="cust-stat-title">Total Spent</span>
                            <span class="cust-stat-number num-currency"><?= h(format_peso((float)$stats['total_spent'])) ?></span>
                        </div>
                        <div class="cust-stat-icon-wrap icon-purple">
                            <svg viewBox="0 0 24 24" fill="none" stroke="#9365F5" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="4" width="20" height="16" rx="3"></rect>
                                <line x1="2" y1="9" x2="22" y2="9"></line>
                                <circle cx="16.5" cy="14.5" r="1.5" fill="#9365F5"></circle>
                            </svg>
                        </div>
                    </div>
                </section>

                <!-- TWO COLUMNS: RECENT ORDERS (LEFT) & PROMOTIONAL BANNER (RIGHT) -->
                <section class="cust-content-grid">
                    <!-- LEFT: RECENT ORDERS CARD -->
                    <div class="cust-recent-orders-card">
                        <div class="cust-card-header">
                            <h2 class="cust-card-title">Recent Orders</h2>
                            <a href="customer_dashboard.php?tab=orders" class="cust-view-all-link">View All &rarr;</a>
                        </div>

                        <?php if (empty($recentOrders)): ?>
                            <div class="cust-empty-orders">
                                <p>You have not placed any orders yet.</p>
                                <a href="shop.php" class="cust-btn-yellow">Browse Catalog &rarr;</a>
                            </div>
                        <?php else: ?>
                            <div class="cust-orders-list">
                                <?php foreach ($recentOrders as $idx => $ord): ?>
                                    <?php
                                        $badge = customer_status_badge((string)$ord['status']);
                                        $ref = format_cust_order_ref($ord);
                                    ?>
                                    <div class="cust-order-row <?= $idx > 0 ? 'has-divider' : '' ?>">
                                        <span class="cust-order-id"><?= h($ref) ?></span>
                                        <span class="cust-order-amount"><?= h(format_peso((float)$ord['total_amount'])) ?></span>
                                        <span class="cust-status-badge <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- RIGHT: PROMOTIONAL BOOKSTORE BANNER -->
                    <aside
                        class="cust-promo-banner"
                        style="background-image: url('assets/images/promo-reading.jpg');"
                        aria-label="Promotional bookstore banner"
                    >
                        <div class="cust-promo-overlay" aria-hidden="true"></div>
                        <div class="cust-promo-text-wrap">
                            <h2 class="cust-promo-h1">Read More<br>Dream Bigger</h2>
                            <p class="cust-promo-sub">with Our Books</p>
                            <a href="shop.php" class="cust-promo-btn-yellow">
                                <span>Shop Now &rarr;</span>
                            </a>
                        </div>
                    </aside>
                </section>

                <!-- RECOMMENDED BOOKS SECTION -->
                <section class="cust-rec-section">
                    <div class="cust-rec-head">
                        <h2 class="cust-rec-title">Recommended for You</h2>
                        <a href="shop.php" class="cust-view-all-link">Explore More Books &rarr;</a>
                    </div>
                    <div class="cust-rec-grid">
                        <?php foreach ($recommendedBooks as $rBook): ?>
                            <div class="cust-rec-card">
                                <div>
                                    <img src="<?= h((string)$rBook['cover_image']) ?>" alt="<?= h((string)$rBook['title']) ?>" class="cust-rec-cover">
                                    <h3 class="cust-rec-book-title" title="<?= h((string)$rBook['title']) ?>"><?= h((string)$rBook['title']) ?></h3>
                                    <div class="cust-rec-book-author"><?= h((string)$rBook['author']) ?></div>
                                </div>
                                <div class="cust-rec-price-row">
                                    <div class="cust-rec-price"><?= h(format_peso((float)$rBook['price'])) ?></div>
                                    <div class="cust-rec-actions">
                                        <form method="post" action="cart.php" style="display:inline;">
                                            <input type="hidden" name="action" value="add">
                                            <input type="hidden" name="book_id" value="<?= (int)$rBook['id'] ?>">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="cust-btn-cart-sm" title="Add to Cart">Add +</button>
                                        </form>
                                        <form method="post" action="customer_dashboard.php" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="add_to_wishlist">
                                            <input type="hidden" name="book_id" value="<?= (int)$rBook['id'] ?>">
                                            <button type="submit" class="cust-btn-wish-sm" title="Save to Wishlist">&hearts;</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

            <?php elseif ($activeTab === 'orders'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">My Orders</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card">
                    <?php if (empty($allOrders)): ?>
                        <div class="cust-empty-orders">
                            <p>You have no orders on record yet.</p>
                            <a href="shop.php" class="cust-btn-yellow">Start Shopping &rarr;</a>
                        </div>
                    <?php else: ?>
                        <div class="cust-table-responsive">
                            <table class="cust-data-table">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Date</th>
                                        <th>Items</th>
                                        <th>Payment</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allOrders as $ord): ?>
                                        <?php
                                            $ref = format_cust_order_ref($ord);
                                            $badge = customer_status_badge((string)$ord['status']);
                                            $items = $itemsByOrder[(int)$ord['id']] ?? [];
                                        ?>
                                        <tr>
                                            <td><strong><?= h($ref) ?></strong></td>
                                            <td><?= h(date('M d, Y', strtotime((string)$ord['created_at']))) ?></td>
                                            <td>
                                                <?php if (empty($items)): ?>
                                                    <span>Standard Order</span>
                                                <?php else: ?>
                                                    <?php foreach ($items as $it): ?>
                                                        <div style="font-size:13px;color:#334155;"><?= h((string)$it['title']) ?> &times; <?= (int)$it['quantity'] ?></div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div><?= h((string)$ord['payment_method']) ?></div>
                                                <?php if (!empty($ord['payment_status'])): ?>
                                                    <?php
                                                    $ordPayStyle = match (strtolower((string)$ord['payment_status'])) {
                                                        'paid' => 'background:#dcfce7;color:#15803d;',
                                                        'processing' => 'background:#dbeafe;color:#1d4ed8;',
                                                        'failed', 'cancelled' => 'background:#fee2e2;color:#b91c1c;',
                                                        default => 'background:#fef3c7;color:#b45309;',
                                                    };
                                                    ?>
                                                    <small style="display:inline-block;padding:1px 6px;border-radius:4px;font-size:11px;font-weight:600;margin-top:2px;<?= $ordPayStyle ?>">
                                                        <?= h((string)$ord['payment_status']) ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= h(format_peso((float)$ord['total_amount'])) ?></strong></td>
                                            <td><span class="cust-status-badge <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span></td>
                                            <td>
                                                <a href="customer_dashboard.php?tab=track&ref=<?= urlencode(ltrim($ref, '#')) ?>" class="cust-table-link">Track Order &rarr;</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($activeTab === 'profile'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">My Profile</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card" style="max-width:680px;">
                    <h2 class="cust-card-title" style="margin-bottom:18px;">Account Details</h2>
                    <form method="post" action="customer_dashboard.php?tab=profile" class="cust-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="update_profile">
                        <input type="hidden" name="tab" value="profile">

                        <!-- Profile Picture Upload -->
                        <div class="cust-form-group">
                            <label>Profile Picture</label>
                            <div style="display:flex;align-items:center;gap:20px;margin-top:6px;">
                                <div style="width:96px;height:96px;max-width:100px;max-height:100px;border-radius:50%;overflow:hidden;background:#e2e8f0;flex-shrink:0;box-shadow:0 3px 12px rgba(0,0,0,0.15);">
                                    <?php if (!empty($customer['profile_image']) && file_exists(__DIR__ . '/' . $customer['profile_image'])): ?>
                                        <img src="<?= h($customer['profile_image']) ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">
                                    <?php else: ?>
                                        <svg viewBox="0 0 24 24" fill="#94a3b8" style="width:100%;height:100%;"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" style="font-size:13px;">
                                    <small style="display:block;color:#64748b;margin-top:4px;">JPG, JPEG, PNG, or WEBP (Max 5MB &bull; 100x100 preview).</small>
                                </div>
                            </div>
                        </div>

                        <div class="cust-form-group">
                            <label for="profFullName">Full Name</label>
                            <input id="profFullName" type="text" name="full_name" class="cust-input" value="<?= h((string)$customer['full_name']) ?>" required>
                        </div>
                        <div class="cust-form-group">
                            <label for="profEmail">Email Address</label>
                            <input id="profEmail" type="email" name="email" class="cust-input" value="<?= h((string)$customer['email']) ?>" required>
                        </div>
                        <div class="cust-form-group">
                            <label for="profPhone">Contact Number</label>
                            <input id="profPhone" type="tel" name="contact_number" class="cust-input" value="<?= h((string)($customer['contact_number'] ?? '')) ?>" placeholder="0917-123-4567">
                        </div>
                        <div class="cust-form-group">
                            <label>Account Role</label>
                            <input type="text" class="cust-input" value="Customer" disabled style="background:#f1f5f9;cursor:not-allowed;">
                        </div>
                        <div class="cust-form-group">
                            <label>Member Since</label>
                            <input type="text" class="cust-input" value="<?= h(date('F d, Y', strtotime((string)$customer['created_at']))) ?>" disabled style="background:#f1f5f9;cursor:not-allowed;">
                        </div>
                        <div>
                            <button type="submit" class="cust-btn-primary">Save Profile Changes</button>
                        </div>
                    </form>
                </div>

            <?php elseif ($activeTab === 'track'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">Track Orders</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card" style="max-width:760px;">
                    <h2 class="cust-card-title" style="margin-bottom:14px;">Live Shipment & Delivery Tracking</h2>
                    <form method="get" action="customer_dashboard.php" class="cust-track-form">
                        <input type="hidden" name="tab" value="track">
                        <input
                            type="text"
                            name="ref"
                            class="cust-input"
                            style="flex:1;min-width:240px;"
                            value="<?= h($trackQuery) ?>"
                            placeholder="Enter Order Reference (e.g. OBS-20261128-ABC)"
                            required
                        >
                        <button type="submit" class="cust-btn-primary">Track Status</button>
                    </form>

                    <?php if ($trackSearched && $trackedOrder === null): ?>
                        <div class="cust-alert cust-alert-error" style="margin-top:20px;">
                            No order found matching "<strong><?= h($trackQuery) ?></strong>" under your account.
                        </div>
                    <?php elseif ($trackedOrder !== null): ?>
                        <?php
                            $badge = customer_status_badge((string)$trackedOrder['status']);
                            $stepMap = [
                                'pending' => 1,
                                'confirmed' => 2,
                                'processing' => 3,
                                'shipped' => 4,
                                'out for delivery' => 5,
                                'delivered' => 6,
                            ];
                            $currStep = $stepMap[strtolower((string)$trackedOrder['status'])] ?? 2;
                            $stepsList = [
                                1 => 'Placed',
                                2 => 'Confirmed',
                                3 => 'Processing',
                                4 => 'Shipped',
                                5 => 'Out for Delivery',
                                6 => 'Delivered',
                            ];
                        ?>
                        <div class="cust-track-result" style="margin-top:24px;border-top:1px solid #EEF2F6;padding-top:20px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                                <div>
                                    <h3 style="margin:0;font-size:1.15rem;color:#10264C;"><?= h(format_cust_order_ref($trackedOrder)) ?></h3>
                                    <small style="color:#64748B;">Placed on <?= h((string)$trackedOrder['created_at']) ?></small>
                                </div>
                                <span class="cust-status-badge <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span>
                            </div>

                            <!-- 6-STEP TIMELINE -->
                            <div class="cust-progress-steps" style="margin:26px 0;display:flex;justify-content:space-between;">
                                <?php foreach ($stepsList as $num => $stepLabel): ?>
                                    <?php
                                        $cls = '';
                                        if ($num < $currStep) {
                                            $cls = 'step-done';
                                        } elseif ($num === $currStep) {
                                            $cls = 'step-active';
                                        }
                                    ?>
                                    <div class="cust-step <?= $cls ?>" style="text-align:center;flex:1;">
                                        <div class="step-circle" style="margin:0 auto 6px;"><?= $num ?></div>
                                        <div class="step-label" style="font-size:12px;"><?= $stepLabel ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div style="background:#F8FAFC;padding:18px;border-radius:10px;font-size:14px;color:#334155;line-height:1.7;">
                                <div><strong>Delivery Address:</strong> <?= h((string)$trackedOrder['shipping_address']) ?></div>
                                <div><strong>Payment Method:</strong> <?= h((string)$trackedOrder['payment_method']) ?> <?php if (!empty($trackedOrder['payment_status'])): ?>&bull; Status: <strong style="color:<?= $trackedOrder['payment_status'] === 'Paid' ? '#16a34a' : '#d97706' ?>;"><?= h((string)$trackedOrder['payment_status']) ?></strong><?php endif; ?></div>
                                <div><strong>Total Amount:</strong> <?= h(format_peso((float)$trackedOrder['total_amount'])) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($activeTab === 'wishlist'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">My Wishlist (<?= count($wishlistItems) ?>)</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card">
                    <?php if (empty($wishlistItems)): ?>
                        <div class="cust-empty-orders">
                            <p>Your wishlist is currently empty. Discover titles you love and save them here.</p>
                            <a href="shop.php" class="cust-btn-yellow">Browse Catalog &rarr;</a>
                        </div>
                    <?php else: ?>
                        <div class="cust-wishlist-grid">
                            <?php foreach ($wishlistItems as $wItem): ?>
                                <div class="cust-wishlist-card">
                                    <img src="<?= h((string)$wItem['cover_image']) ?>" alt="<?= h((string)$wItem['title']) ?>" class="cust-wishlist-cover">
                                    <h3 class="cust-rec-book-title"><?= h((string)$wItem['title']) ?></h3>
                                    <div class="cust-rec-book-author"><?= h((string)$wItem['author']) ?></div>
                                    <div class="cust-rec-price"><?= h(format_peso((float)$wItem['price'])) ?></div>
                                    <div class="cust-wishlist-btn-row">
                                        <form method="post" action="customer_dashboard.php?tab=wishlist" style="flex:1;">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="move_wishlist_to_cart">
                                            <input type="hidden" name="book_id" value="<?= (int)$wItem['id'] ?>">
                                            <button type="submit" class="btn-primary" style="width:100%;">Move to Cart</button>
                                        </form>
                                        <form method="post" action="customer_dashboard.php?tab=wishlist">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="remove_from_wishlist">
                                            <input type="hidden" name="book_id" value="<?= (int)$wItem['id'] ?>">
                                            <button type="submit" class="btn-danger" title="Remove from Wishlist">&times;</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($activeTab === 'addresses'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">My Addresses</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                        <h2 class="cust-card-title" style="margin:0;">Saved Delivery Locations</h2>
                        <button type="button" class="cust-btn-primary" id="btnToggleNewAddr">+ Add New Address</button>
                    </div>

                    <!-- Add Address Form (Toggled) -->
                    <div id="newAddressForm" style="display:none;background:#f8fafc;padding:24px;border-radius:12px;margin-bottom:24px;border:1px solid #e2e8f0;">
                        <h3 style="margin-top:0;margin-bottom:16px;color:#0b213f;">Add New Philippine Delivery Address</h3>
                        <form method="post" action="customer_dashboard.php?tab=addresses" class="cust-form">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="add_address">
                            <input type="hidden" name="tab" value="addresses">

                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                                <div class="cust-form-group">
                                    <label>Recipient Name *</label>
                                    <input type="text" name="recipient_name" class="cust-input" required value="<?= h((string)$customer['full_name']) ?>">
                                </div>
                                <div class="cust-form-group">
                                    <label>Contact Phone Number *</label>
                                    <input type="tel" name="contact_number" class="cust-input" required value="<?= h((string)$customer['contact_number']) ?>">
                                </div>
                            </div>

                            <div class="cust-form-group">
                                <label>House / Building / Street Address *</label>
                                <input type="text" name="address_line" class="cust-input" placeholder="e.g. 123 Rizal Street, Unit 4B" required>
                            </div>

                            <!-- PSGC Address Fields -->
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;">
                                <div class="chk-field-group">
                                    <label class="chk-field-label">Province *</label>
                                    <div class="psgc-dropdown-wrap" id="provinceDropdownWrap">
                                        <div class="psgc-control">
                                            <input type="text" id="provinceInput" class="chk-input psgc-search-input" placeholder="Select Province..." autocomplete="off">
                                            <div class="psgc-loader"></div>
                                            <div class="psgc-arrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg></div>
                                        </div>
                                        <input type="hidden" name="province" id="provinceValue" required>
                                        <input type="hidden" name="province_code" id="provinceCode">
                                        <div class="psgc-menu" id="provinceMenu" style="display:none;"><ul class="psgc-options" id="provinceOptions"></ul></div>
                                    </div>
                                </div>

                                <div class="chk-field-group">
                                    <label class="chk-field-label">City / Municipality *</label>
                                    <div class="psgc-dropdown-wrap" id="cityDropdownWrap">
                                        <div class="psgc-control">
                                            <input type="text" id="cityInput" class="chk-input psgc-search-input is-disabled" placeholder="Select Province first..." autocomplete="off" disabled>
                                            <div class="psgc-loader"></div>
                                            <div class="psgc-arrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg></div>
                                        </div>
                                        <input type="hidden" name="city" id="cityValue" required>
                                        <input type="hidden" name="city_code" id="cityCode">
                                        <div class="psgc-menu" id="cityMenu" style="display:none;"><ul class="psgc-options" id="cityOptions"></ul></div>
                                    </div>
                                </div>

                                <div class="chk-field-group">
                                    <label class="chk-field-label">Barangay *</label>
                                    <div class="psgc-dropdown-wrap" id="barangayDropdownWrap">
                                        <div class="psgc-control">
                                            <input type="text" id="barangayInput" class="chk-input psgc-search-input is-disabled" placeholder="Select City first..." autocomplete="off" disabled>
                                            <div class="psgc-loader"></div>
                                            <div class="psgc-arrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg></div>
                                        </div>
                                        <input type="hidden" name="barangay" id="barangayValue" required>
                                        <input type="hidden" name="barangay_code" id="barangayCode">
                                        <div class="psgc-menu" id="barangayMenu" style="display:none;"><ul class="psgc-options" id="barangayOptions"></ul></div>
                                    </div>
                                </div>
                            </div>

                            <div style="margin-top:14px;">
                                <label style="display:flex;align-items:center;gap:8px;font-size:14px;cursor:pointer;">
                                    <input type="checkbox" name="is_default" value="1">
                                    <span>Set as my default delivery address</span>
                                </label>
                            </div>

                            <div style="margin-top:18px;display:flex;gap:10px;">
                                <button type="submit" class="cust-btn-primary">Save Delivery Address</button>
                                <button type="button" class="btn-outline-navy" id="btnCancelNewAddr" style="padding:10px 18px;border-radius:6px;border:1px solid #cbd5e1;background:#fff;cursor:pointer;">Cancel</button>
                            </div>
                        </form>
                    </div>

                    <?php if (empty($userAddresses)): ?>
                        <div class="cust-empty-orders">
                            <p>No saved addresses yet. Add your home or office address for faster checkout.</p>
                        </div>
                    <?php else: ?>
                        <div class="cust-address-grid">
                            <?php foreach ($userAddresses as $addr): ?>
                                <div class="cust-address-card <?= $addr['is_default'] ? 'is-default' : '' ?>">
                                    <?php if ($addr['is_default']): ?>
                                        <span class="cust-default-pill">Default Address</span>
                                    <?php endif; ?>
                                    <h4 style="margin:0 0 6px;color:#0b213f;font-size:1.05rem;"><?= h((string)$addr['recipient_name']) ?></h4>
                                    <div style="font-size:13px;color:#64748b;margin-bottom:10px;"><?= h((string)$addr['contact_number']) ?></div>
                                    <p style="font-size:14px;color:#334155;line-height:1.5;margin:0 0 16px;">
                                        <?= h((string)$addr['address_line']) ?><br>
                                        Brgy. <?= h((string)$addr['barangay']) ?>, <?= h((string)$addr['city']) ?><br>
                                        <?= h((string)$addr['province']) ?>
                                    </p>
                                    <div style="display:flex;gap:8px;align-items:center;border-top:1px solid #e2e8f0;padding-top:12px;">
                                        <?php if (!$addr['is_default']): ?>
                                            <form method="post" action="customer_dashboard.php?tab=addresses" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="set_default_address">
                                                <input type="hidden" name="address_id" value="<?= (int)$addr['id'] ?>">
                                                <button type="submit" style="background:#f1f5f9;border:1px solid #cbd5e1;padding:6px 12px;border-radius:6px;font-size:12px;cursor:pointer;">Set as Default</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="customer_dashboard.php?tab=addresses" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_address">
                                            <input type="hidden" name="address_id" value="<?= (int)$addr['id'] ?>">
                                            <button type="submit" style="background:#fee2e2;color:#b91c1c;border:none;padding:6px 12px;border-radius:6px;font-size:12px;cursor:pointer;" onclick="return confirm('Delete this address?');">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($activeTab === 'payments'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">Payment History</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card">
                    <h2 class="cust-card-title" style="margin-bottom:18px;">Transaction &amp; Gateway Records</h2>
                    <?php if (empty($paymentRecords)): ?>
                        <div class="cust-empty-orders">
                            <p>No payment transactions recorded for your account yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="cust-table-responsive">
                            <table class="cust-data-table">
                                <thead>
                                    <tr>
                                        <th>Payment Ref</th>
                                        <th>Order Ref</th>
                                        <th>Method</th>
                                        <th>Amount</th>
                                        <th>Payment Status</th>
                                        <th>Date &amp; Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($paymentRecords as $pay): ?>
                                        <tr>
                                            <td><code style="font-size:12px;color:#0863d5;"><?= h((string)$pay['payment_reference']) ?></code></td>
                                            <td><strong><?= h((string)$pay['order_reference']) ?></strong></td>
                                            <td><?= h((string)$pay['payment_method']) ?></td>
                                            <td><strong><?= h(format_peso((float)$pay['amount'])) ?></strong></td>
                                            <td>
                                                <?php
                                                $payBadgeClass = match (strtolower((string)$pay['status'])) {
                                                    'paid' => 'badge-delivered',
                                                    'processing' => 'badge-processing',
                                                    'failed', 'cancelled' => 'badge-cancelled',
                                                    default => 'badge-pending',
                                                };
                                                ?>
                                                <span class="cust-status-badge <?= $payBadgeClass ?>">
                                                    <?= h((string)$pay['status']) ?>
                                                </span>
                                            </td>
                                            <td><?= h(date('M d, Y h:i A', strtotime((string)$pay['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($activeTab === 'notifications'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">Notifications</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                        <h2 class="cust-card-title" style="margin:0;">Recent Updates &amp; Alerts</h2>
                        <?php if ($unreadNotifsCount > 0): ?>
                            <form method="post" action="customer_dashboard.php?tab=notifications">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="mark_all_notifications_read">
                                <button type="submit" style="background:#f1f5f9;border:1px solid #cbd5e1;padding:6px 14px;border-radius:6px;font-size:13px;cursor:pointer;">Mark All as Read</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($notifications)): ?>
                        <div class="cust-empty-orders">
                            <p>You have no notifications at this time.</p>
                        </div>
                    <?php else: ?>
                        <div style="border:1px solid #eef2f6;border-radius:10px;overflow:hidden;">
                            <?php foreach ($notifications as $notif): ?>
                                <div class="cust-notif-item <?= !$notif['is_read'] ? 'is-unread' : '' ?>">
                                    <div class="cust-notif-icon">
                                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                                    </div>
                                    <div style="flex:1;">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                                            <strong style="color:#0b213f;font-size:0.95rem;"><?= h((string)$notif['title']) ?></strong>
                                            <small style="color:#94a3b8;font-size:0.8rem;"><?= h(date('M d, Y h:i A', strtotime((string)$notif['created_at']))) ?></small>
                                        </div>
                                        <p style="margin:0;color:#475569;font-size:0.88rem;line-height:1.45;"><?= h((string)$notif['message']) ?></p>
                                        <?php if (!empty($notif['link'])): ?>
                                            <a href="<?= h($notif['link']) ?>" style="display:inline-block;margin-top:6px;font-size:13px;color:#0863d5;font-weight:600;">View Details &rarr;</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($activeTab === 'password'): ?>
                <div class="cust-subpage-header">
                    <h1 class="cust-page-heading">Change Password</h1>
                    <a href="customer_dashboard.php?tab=dashboard" class="cust-back-link">&larr; Back to Dashboard</a>
                </div>

                <div class="cust-white-card" style="max-width:540px;">
                    <h2 class="cust-card-title" style="margin-bottom:18px;">Update Account Password</h2>
                    <form method="post" action="customer_dashboard.php?tab=password" class="cust-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="tab" value="password">

                        <div class="cust-form-group">
                            <label for="custCurPw">Current Password</label>
                            <input id="custCurPw" type="password" name="current_password" class="cust-input" required>
                        </div>
                        <div class="cust-form-group">
                            <label for="custNewPw">New Password (minimum 6 characters)</label>
                            <input id="custNewPw" type="password" name="new_password" class="cust-input" minlength="6" required>
                        </div>
                        <div class="cust-form-group">
                            <label for="custConfPw">Confirm New Password</label>
                            <input id="custConfPw" type="password" name="confirm_password" class="cust-input" minlength="6" required>
                        </div>
                        <div>
                            <button type="submit" class="cust-btn-primary">Update Password</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script src="assets/js/psgc-address.js?v=2.0"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const toggleBtn = document.getElementById('custSidebarToggle');
            const sidebar = document.getElementById('custSidebar');
            toggleBtn?.addEventListener('click', () => {
                sidebar?.classList.toggle('is-open');
            });

            // Toggle Add Address Form
            const btnToggleNewAddr = document.getElementById('btnToggleNewAddr');
            const btnCancelNewAddr = document.getElementById('btnCancelNewAddr');
            const newAddressForm = document.getElementById('newAddressForm');

            btnToggleNewAddr?.addEventListener('click', () => {
                if (newAddressForm) {
                    const isHidden = newAddressForm.style.display === 'none';
                    newAddressForm.style.display = isHidden ? 'block' : 'none';
                    if (isHidden) {
                        newAddressForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }
            });

            btnCancelNewAddr?.addEventListener('click', () => {
                if (newAddressForm) {
                    newAddressForm.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>
