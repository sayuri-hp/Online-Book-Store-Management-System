<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/paymongo.php';
require_once __DIR__ . '/includes/payments.php';

$pdo = get_db();
restore_remembered_session($pdo);

$currentUser = get_logged_in_user();
$cartData = get_cart_items_detailed($pdo);
$shippingFee = 50.00;
$subtotal = (float)$cartData['subtotal'];
$totalAmount = $subtotal + ($cartData['count'] > 0 ? $shippingFee : 0.0);

// Auto-fill customer information from logged-in user account
$userRecord = null;
if ($currentUser) {
    $uStmt = $pdo->prepare('SELECT id, full_name, email, contact_number FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([(int)$currentUser['id']]);
    $userRecord = $uStmt->fetch() ?: $currentUser;
}

$fullName = trim((string)($_POST['customer_name'] ?? ($userRecord['full_name'] ?? '')));
$email = trim((string)($_POST['customer_email'] ?? ($userRecord['email'] ?? '')));
$contactNumber = trim((string)($_POST['contact_number'] ?? ($userRecord['contact_number'] ?? '')));
$addressLine = trim((string)($_POST['address_line'] ?? ''));
$barangay = trim((string)($_POST['barangay'] ?? ''));
$city = trim((string)($_POST['city'] ?? ''));
$province = trim((string)($_POST['province'] ?? ''));
$provinceCode = trim((string)($_POST['province_code'] ?? ''));
$cityCode = trim((string)($_POST['city_code'] ?? ''));
$barangayCode = trim((string)($_POST['barangay_code'] ?? ''));
$paymentMethod = trim((string)($_POST['payment_method'] ?? 'Cash on Delivery'));

$errorMessage = '';
$confirmedReceipt = null;

if (isset($_GET['payment_cancelled'])) {
    $errorMessage = 'Your online payment was cancelled or not completed. Your shopping cart has been preserved so you can retry or choose Cash on Delivery.';
} elseif (isset($_GET['payment_error'])) {
    $errorMessage = 'Payment Notice: ' . trim((string)$_GET['payment_error']);
}

if (isset($_GET['confirmed']) && isset($_SESSION['last_order_receipt'])) {
    $confirmedReceipt = $_SESSION['last_order_receipt'];
}

$isRealGateway = is_real_gateway_configured();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // 1. Mandatory server-side authentication check: Guests must sign in before placing an order
    if ($currentUser === null) {
        header('Location: login.php?auth_required=1&next=checkout.php');
        exit;
    }

    // 2. Validate session role: Admin accounts cannot place customer orders
    if (($currentUser['role'] ?? '') === 'admin') {
        $errorMessage = 'Admin accounts cannot place customer orders. Please sign in with a customer account to checkout.';
    } else {
        $csrf = (string)($_POST['csrf_token'] ?? '');
        $submittedToken = (string)($_POST['checkout_token'] ?? '');
        $expectedToken = (string)($_SESSION['checkout_token'] ?? '');

        if (!verify_csrf_token($csrf)) {
            $errorMessage = 'Security token expired. Please refresh and try again.';
        } elseif ($expectedToken === '' || !hash_equals($expectedToken, $submittedToken)) {
            $errorMessage = 'This order was already submitted or your checkout session expired. Please review your cart before submitting again.';
        } elseif (empty($cartData['items'])) {
            $errorMessage = 'Your shopping cart is empty. Please add books before placing an order.';
        } elseif (mb_strlen($fullName) < 2) {
            $errorMessage = 'Please enter your full name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Please enter a valid email address.';
        } else {
            $digits = preg_replace('/\D+/', '', $contactNumber) ?? '';
            if ($contactNumber === '' || strlen($digits) < 7 || strlen($digits) > 15 || !preg_match('/^[0-9+\-\s()]{7,20}$/', $contactNumber)) {
                $errorMessage = 'Please enter a valid contact number (7 to 15 digits).';
            } elseif (mb_strlen($addressLine) < 4 || mb_strlen($city) < 2 || mb_strlen($province) < 2 || mb_strlen($barangay) < 1) {
                $errorMessage = 'Please complete your Address, Province, City / Municipality, and Barangay.';
            } else {
                $validMethods = ['Cash on Delivery', 'Credit/Debit Card', 'GCash', 'Maya'];
                if (!in_array($paymentMethod, $validMethods, true)) {
                    $errorMessage = 'Please select a valid payment method.';
                }

                // Strict Server-Side Validation for Each Selected Payment Method
                $cardInput = null;
                $gcashInput = null;
                $mayaInput = null;

                if ($errorMessage === '') {
                    if ($paymentMethod === 'Credit/Debit Card' && !$isRealGateway) {
                        $cardInput = validate_card_input(
                            (string)($_POST['card_name'] ?? ''),
                            (string)($_POST['card_number'] ?? ''),
                            (string)($_POST['card_expiry'] ?? ''),
                            (string)($_POST['card_cvv'] ?? '')
                        );
                        if (!$cardInput['ok']) {
                            $errorMessage = $cardInput['error'];
                        }
                    } elseif ($paymentMethod === 'GCash' && !$isRealGateway) {
                        $gcashInput = validate_gcash_input((string)($_POST['gcash_number'] ?? ''));
                        if (!$gcashInput['ok']) {
                            $errorMessage = $gcashInput['error'];
                        }
                    } elseif ($paymentMethod === 'Maya' && !$isRealGateway) {
                        $mayaOption = (string)($_POST['maya_option'] ?? 'mobile');
                        $mayaNumber = (string)($_POST['maya_number'] ?? '');
                        $mayaInput = validate_maya_input($mayaOption, $mayaNumber);
                        if (!$mayaInput['ok']) {
                            $errorMessage = $mayaInput['error'];
                        }
                    }
                }

                // If user's account contact number is empty, save the contact number they provided
                if ($errorMessage === '' && empty($userRecord['contact_number']) && $contactNumber !== '') {
                    $updUser = $pdo->prepare('UPDATE users SET contact_number = ? WHERE id = ?');
                    $updUser->execute([$contactNumber, (int)$currentUser['id']]);
                }

            if ($errorMessage === '') {
                $fullDeliveryAddress = $addressLine . ', Brgy. ' . $barangay . ', ' . $city . ', ' . $province;

                $pdo->beginTransaction();
                try {
                    // Re-verify authoritative prices & stock inside transaction
                    $bookQuery = $pdo->prepare('SELECT id, title, price, stock, cover_image FROM books WHERE id = ? LIMIT 1');
                    $verifiedItems = [];
                    $serverSubtotal = 0.0;

                    foreach ($cartData['items'] as $cartItem) {
                        $bookId = (int)$cartItem['id'];
                        $qty = max(1, (int)$cartItem['quantity']);
                        $bookQuery->execute([$bookId]);
                        $dbBook = $bookQuery->fetch();
                        if (!$dbBook) {
                            throw new RuntimeException('One of the books in your cart is no longer available.');
                        }
                        if ((int)$dbBook['stock'] < $qty) {
                            throw new RuntimeException('Insufficient stock for "' . $dbBook['title'] . '" (only ' . (int)$dbBook['stock'] . ' left).');
                        }
                        $unitPrice = (float)$dbBook['price'];
                        $lineTotal = $unitPrice * $qty;
                        $serverSubtotal += $lineTotal;
                        $verifiedItems[] = [
                            'id' => $bookId,
                            'title' => (string)$dbBook['title'],
                            'cover_image' => (string)$dbBook['cover_image'],
                            'quantity' => $qty,
                            'unit_price' => $unitPrice,
                            'line_total' => $lineTotal,
                        ];
                    }

                    $serverTotal = $serverSubtotal + $shippingFee;
                    $orderRef = 'OBS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

                    if ($paymentMethod === 'Cash on Delivery') {
                        $orderStatus = 'Pending';
                        $paymentStatus = 'Unpaid';
                    } elseif ($isRealGateway) {
                        $orderStatus = 'Pending';
                        $paymentStatus = 'Awaiting Payment';
                    } else {
                        // Fully Validated Test Mode Transaction
                        $orderStatus = 'Processing';
                        $paymentStatus = 'Paid';
                    }

                    $orderStmt = $pdo->prepare('
                        INSERT INTO orders (
                            order_reference, user_id, customer_name, customer_email, contact_number,
                            shipping_address, barangay, city, province, subtotal, shipping_fee, total_amount,
                            payment_method, payment_status, status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ');
                    $orderStmt->execute([
                        $orderRef,
                        $currentUser ? (int)$currentUser['id'] : null,
                        $fullName,
                        $email,
                        $contactNumber,
                        $fullDeliveryAddress,
                        $barangay,
                        $city,
                        $province,
                        $serverSubtotal,
                        $shippingFee,
                        $serverTotal,
                        $paymentMethod,
                        $paymentStatus,
                        $orderStatus,
                    ]);
                    $orderId = (int)$pdo->lastInsertId();

                    $itemStmt = $pdo->prepare('INSERT INTO order_items (order_id, book_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
                    $stockStmt = $pdo->prepare('UPDATE books SET stock = stock - ? WHERE id = ? AND stock >= ?');

                    foreach ($verifiedItems as $vItem) {
                        $itemStmt->execute([$orderId, $vItem['id'], $vItem['quantity'], $vItem['unit_price']]);
                        $stockStmt->execute([$vItem['quantity'], $vItem['id'], $vItem['quantity']]);
                        if ($stockStmt->rowCount() === 0) {
                            throw new RuntimeException('Stock update failed for "' . $vItem['title'] . '". Please try again.');
                        }
                    }

                    $pdo->commit();

                    if ($paymentMethod !== 'Cash on Delivery') {
                        if ($isRealGateway) {
                            // PayMongo Hosted Checkout Session (Live or Test Secret Key)
                            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                                || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
                                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
                            $scheme = $isHttps ? 'https' : 'http';
                            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                            $appDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
                            if ($appDir === '.' || $appDir === '/') {
                                $appDir = '';
                            }
                            $baseUrl = $scheme . '://' . $host . $appDir;

                            $successUrl = $baseUrl . '/payment_callback.php?session_id={CHECKOUT_SESSION_ID}&ref=' . urlencode($orderRef);
                            $cancelUrl = $baseUrl . '/checkout.php?payment_cancelled=1&ref=' . urlencode($orderRef);

                            $orderRecord = [
                                'order_reference' => $orderRef,
                                'customer_name' => $fullName,
                                'customer_email' => $email,
                                'contact_number' => $contactNumber,
                                'shipping_address' => $fullDeliveryAddress,
                                'city' => $city,
                                'province' => $province,
                            ];

                            $checkoutRes = paymongo_create_checkout_session(
                                $orderRecord,
                                $verifiedItems,
                                $shippingFee,
                                $successUrl,
                                $cancelUrl,
                                $paymentMethod
                            );

                            if ($checkoutRes['ok'] && !empty($checkoutRes['checkout_url'])) {
                                $upStmt = $pdo->prepare('UPDATE orders SET payment_reference = ? WHERE id = ?');
                                $upStmt->execute([$checkoutRes['session_id'], $orderId]);
                                header('Location: ' . $checkoutRes['checkout_url']);
                                exit;
                            } else {
                                // Revert stock if checkout session failed
                                $revertStock = $pdo->prepare('UPDATE books SET stock = stock + ? WHERE id = ?');
                                foreach ($verifiedItems as $vItem) {
                                    $revertStock->execute([$vItem['quantity'], $vItem['id']]);
                                }
                                $delStmt = $pdo->prepare("UPDATE orders SET status = 'Cancelled', payment_status = 'Failed' WHERE id = ?");
                                $delStmt->execute([$orderId]);
                                $errorMessage = 'Online payment session initialization failed. ' . h($checkoutRes['error'] ?? 'Please retry or choose Cash on Delivery.');
                            }
                        } else {
                            // TEST / SIMULATED MODE: Completely functional without requiring live API keys
                            unset($_SESSION['checkout_token']);
                            $_SESSION['cart'] = [];

                            $payRef = '';
                            $paymentDetails = [];
                            $recordMethod = $paymentMethod;

                            if ($paymentMethod === 'Credit/Debit Card' && $cardInput) {
                                $payRef = generate_payment_reference('Credit/Debit Card', $orderRef);
                                $recordMethod = 'Credit / Debit Card (' . $cardInput['brand'] . ')';
                                $paymentDetails = [
                                    'mode' => 'TEST_MODE',
                                    'gateway' => 'Simulated Card Gateway (3D Secure Test)',
                                    'card_brand' => $cardInput['brand'],
                                    'cardholder_name' => $cardInput['holder'],
                                    'masked_card' => $cardInput['masked'],
                                    'last4' => $cardInput['last4'],
                                    'authorized_at' => date('Y-m-d H:i:s'),
                                ];
                            } elseif ($paymentMethod === 'GCash' && $gcashInput) {
                                $payRef = generate_payment_reference('GCash', $orderRef);
                                $recordMethod = 'GCash';
                                $paymentDetails = [
                                    'mode' => 'TEST_MODE',
                                    'gateway' => 'Simulated GCash Wallet',
                                    'gcash_number' => $gcashInput['masked'],
                                    'authorized_at' => date('Y-m-d H:i:s'),
                                ];
                            } elseif ($paymentMethod === 'Maya' && $mayaInput) {
                                $payRef = generate_payment_reference('Maya', $orderRef);
                                $recordMethod = 'Maya';
                                $paymentDetails = [
                                    'mode' => 'TEST_MODE',
                                    'gateway' => 'Simulated Maya Wallet',
                                    'maya_option' => $mayaInput['option'],
                                    'account' => $mayaInput['masked'],
                                    'authorized_at' => date('Y-m-d H:i:s'),
                                ];
                            }

                            // Record verified payment record in payments table and update order status
                            record_payment_status(
                                $pdo,
                                $orderId,
                                (int)$currentUser['id'],
                                $recordMethod,
                                $payRef,
                                $serverTotal,
                                'Paid',
                                'Processing',
                                $paymentDetails
                            );

                            add_notification(
                                $pdo,
                                null,
                                'order',
                                'New Order ' . $orderRef,
                                'Order ' . $orderRef . ' placed by ' . $fullName . ' via ' . $recordMethod . ' Test Mode (' . format_peso($serverTotal) . ').',
                                'admin.php?tab=orders&view_order_id=' . $orderId
                            );

                            $_SESSION['last_order_receipt'] = [
                                'order_id' => $orderId,
                                'order_reference' => $orderRef,
                                'customer_name' => $fullName,
                                'customer_email' => $email,
                                'contact_number' => $contactNumber,
                                'shipping_address' => $fullDeliveryAddress,
                                'barangay' => $barangay,
                                'city' => $city,
                                'province' => $province,
                                'items' => $verifiedItems,
                                'subtotal' => $serverSubtotal,
                                'shipping_fee' => $shippingFee,
                                'total_amount' => $serverTotal,
                                'payment_method' => $recordMethod,
                                'payment_status' => 'Paid',
                                'payment_reference' => $payRef,
                                'payment_details' => $paymentDetails,
                                'status' => 'Processing',
                                'created_at' => date('Y-m-d H:i:s'),
                            ];

                            header('Location: checkout.php?confirmed=1&ref=' . urlencode($orderRef) . '&paid=1');
                            exit;
                        }
                    } else {
                        // Cash on Delivery
                        unset($_SESSION['checkout_token']);
                        $_SESSION['cart'] = [];

                        record_payment($pdo, $orderId, (int)$currentUser['id'], 'Cash on Delivery', 'COD-' . $orderRef, $serverTotal, 'Pending', ['mode' => 'COD']);

                        add_notification($pdo, null, 'order', 'New Order ' . $orderRef, 'Order ' . $orderRef . ' placed by ' . $fullName . ' via Cash on Delivery (' . format_peso($serverTotal) . ').', 'admin.php?tab=orders&view_order_id=' . $orderId);

                        $_SESSION['last_order_receipt'] = [
                            'order_id' => $orderId,
                            'order_reference' => $orderRef,
                            'customer_name' => $fullName,
                            'customer_email' => $email,
                            'contact_number' => $contactNumber,
                            'shipping_address' => $fullDeliveryAddress,
                            'barangay' => $barangay,
                            'city' => $city,
                            'province' => $province,
                            'items' => $verifiedItems,
                            'subtotal' => $serverSubtotal,
                            'shipping_fee' => $shippingFee,
                            'total_amount' => $serverTotal,
                            'payment_method' => $paymentMethod,
                            'payment_status' => $paymentStatus,
                            'status' => $orderStatus,
                            'created_at' => date('Y-m-d H:i:s'),
                        ];

                        header('Location: checkout.php?confirmed=1&ref=' . urlencode($orderRef));
                        exit;
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMessage = $e instanceof RuntimeException
                        ? $e->getMessage()
                        : 'Unable to complete your order right now. Please try again.';
                }
            }
        }
        }
    }
}

// Generate fresh idempotency token whenever checkout form is active
if ($confirmedReceipt === null && !empty($cartData['items'])) {
    $_SESSION['checkout_token'] = bin2hex(random_bytes(24));
}

$cartCount = get_cart_count();
$profileHref = 'login.php';
if ($currentUser) {
    $profileHref = ($currentUser['role'] === 'admin') ? 'admin.php' : 'customer_dashboard.php';
}

$onlineConfigured = is_online_payment_configured();
$testCardRef = generate_payment_reference('Credit/Debit Card', 'OBS-' . date('Ymd'));
$testGcashRef = generate_payment_reference('GCash', 'OBS-' . date('Ymd'));
$testMayaRef = generate_payment_reference('Maya', 'OBS-' . date('Ymd'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Online Books Store Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/checkout.css?v=1.0">
</head>
<body class="checkout-page">

    <!-- Dark Navy Blue Header -->
    <header class="chk-header">
        <div class="chk-nav-container">
            <a href="index.php" class="chk-brand" aria-label="Online Books Store Management System Home">
                <span class="chk-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 12C6 9.79086 7.79086 8 10 8H24C28.4183 8 32 11.5817 32 16V48C28.5 45 23.5 43.5 18 43.5H10C7.79086 43.5 6 41.7091 6 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                        <path d="M58 12C58 9.79086 56.2091 8 54 8H40C35.5817 8 32 11.5817 32 16V48C35.5 45 40.5 43.5 46 43.5H54C56.2091 43.5 58 41.7091 58 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                        <path d="M12 16.5C15.5 15 20.5 15.2 25 17.5M12 24.5C15.5 23 20.5 23.2 25 25.5M12 32.5C15.5 31 20.5 31.2 25 33.5" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                        <path d="M52 16.5C48.5 15 43.5 15.2 39 17.5M52 24.5C48.5 23 43.5 23.2 39 25.5M52 32.5C48.5 31 43.5 31.2 39 33.5" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                        <path d="M3 15V45.5C3 47.433 4.567 49 6.5 49H23.5C27 49 29.8 50.5 32 52.5C34.2 50.5 37 49 40.5 49H57.5C59.433 49 61 47.433 61 45.5V15" stroke="#f5c518" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="chk-brand-text">
                    <span>Online Books Store</span>
                    <span>Management System</span>
                </span>
            </a>

            <div class="chk-nav-actions">
                <div class="chk-search-wrap">
                    <form action="shop.php" method="get" class="chk-search-form" id="chkSearchForm" role="search">
                        <input type="search" name="q" placeholder="Search books..." aria-label="Search books" class="chk-search-input">
                    </form>
                    <button type="button" class="chk-search-toggle" id="chkSearchToggle" aria-label="Search books">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="7.5"></circle>
                            <line x1="16.5" y1="16.5" x2="21" y2="21"></line>
                        </svg>
                    </button>
                </div>

                <a href="cart.php" class="chk-cart-link" aria-label="Shopping Cart">
                    <svg viewBox="0 0 28 26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M2 3H5.5L8.5 17.5H22.5L25.5 7H6.8"></path>
                        <circle cx="10.5" cy="22" r="1.8" fill="currentColor" stroke="none"></circle>
                        <circle cx="20.5" cy="22" r="1.8" fill="currentColor" stroke="none"></circle>
                    </svg>
                    <span class="chk-cart-badge" id="navCartCount"><?= $cartCount ?></span>
                </a>

                <a href="<?= h($profileHref) ?>" class="chk-profile-link" aria-label="<?= $currentUser ? h($currentUser['full_name']) . ' Account' : 'Sign In' ?>" title="<?= $currentUser ? h($currentUser['full_name']) : 'Sign In / Profile' ?>">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <circle cx="12" cy="8.5" r="3.6"></circle>
                        <path d="M5.2 19.2C5.9 15.9 8.6 14 12 14C15.4 14 18.1 15.9 18.8 19.2C17 20.6 14.6 21.4 12 21.4C9.4 21.4 7 20.6 5.2 19.2Z"></path>
                    </svg>
                </a>
            </div>
        </div>
    </header>

    <main class="chk-main">
        <?php if ($confirmedReceipt !== null): ?>
            <!-- ORDER CONFIRMATION VIEW -->
            <div class="chk-receipt-card" role="status">
                <span class="chk-receipt-badge">&#10003; Order Placed Successfully</span>
                <h1 class="chk-page-title" style="margin-bottom:6px;">Thank You for Your Order!</h1>
                <p style="margin:0;color:var(--chk-text-muted);">
                    Your order has been saved and inventory has been updated. Keep your reference number for delivery tracking.
                </p>

                <div class="chk-receipt-grid">
                    <div class="chk-receipt-box">
                        <small>Order Reference Number</small>
                        <strong><?= h((string)$confirmedReceipt['order_reference']) ?></strong>
                    </div>
                    <div class="chk-receipt-box">
                        <small>Order ID &amp; Date</small>
                        <strong>#<?= (int)$confirmedReceipt['order_id'] ?> &bull; <?= h((string)$confirmedReceipt['created_at']) ?></strong>
                    </div>
                    <div class="chk-receipt-box">
                        <small>Customer Details</small>
                        <strong><?= h((string)$confirmedReceipt['customer_name']) ?></strong><br>
                        <span><?= h((string)$confirmedReceipt['customer_email']) ?> &bull; <?= h((string)$confirmedReceipt['contact_number']) ?></span>
                    </div>
                    <div class="chk-receipt-box">
                        <small>Delivery Address &amp; Payment Method</small>
                        <strong><?= h((string)$confirmedReceipt['shipping_address']) ?></strong><br>
                        <div style="margin-top:4px;">
                            <strong><?= h((string)$confirmedReceipt['payment_method']) ?></strong>
                            &bull; Status: <span class="chk-status-pill <?= ($confirmedReceipt['payment_status'] ?? '') === 'Paid' ? 'paid' : 'pending' ?>" style="font-size:11px;"><?= h((string)($confirmedReceipt['payment_status'] ?? 'Unpaid')) ?></span>
                        </div>
                        <?php if (!empty($confirmedReceipt['payment_reference'])): ?>
                            <div style="margin-top:2px;font-size:12px;color:#64748b;">
                                Payment Reference: <strong style="color:#1e293b;"><?= h((string)$confirmedReceipt['payment_reference']) ?></strong>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($confirmedReceipt['payment_details']['masked_card'])): ?>
                            <div style="margin-top:2px;font-size:12px;color:#64748b;">
                                Card: <strong style="color:#1e293b;"><?= h((string)$confirmedReceipt['payment_details']['masked_card']) ?></strong> (<?= h((string)($confirmedReceipt['payment_details']['card_brand'] ?? 'Card')) ?>)
                            </div>
                        <?php elseif (!empty($confirmedReceipt['payment_details']['gcash_number'])): ?>
                            <div style="margin-top:2px;font-size:12px;color:#64748b;">
                                GCash Account: <strong style="color:#1e293b;"><?= h((string)$confirmedReceipt['payment_details']['gcash_number']) ?></strong>
                            </div>
                        <?php elseif (!empty($confirmedReceipt['payment_details']['account'])): ?>
                            <div style="margin-top:2px;font-size:12px;color:#64748b;">
                                Maya Account: <strong style="color:#1e293b;"><?= h((string)$confirmedReceipt['payment_details']['account']) ?></strong>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($confirmedReceipt['payment_details']['mode']) && $confirmedReceipt['payment_details']['mode'] === 'TEST_MODE'): ?>
                            <span class="chk-badge-sim" style="margin-top:4px;display:inline-block;">Test Sandbox Mode (Validated)</span>
                        <?php endif; ?>
                    </div>
                </div>

                <h2 class="chk-card-heading" style="margin-bottom:12px;">Purchased Books</h2>
                <div class="chk-summary-items">
                    <?php foreach ($confirmedReceipt['items'] as $item): ?>
                        <div class="chk-summary-item">
                            <div class="chk-item-left">
                                <img src="<?= h((string)$item['cover_image']) ?>" alt="<?= h((string)$item['title']) ?>" class="chk-item-cover">
                                <div>
                                    <p class="chk-item-title"><?= h((string)$item['title']) ?></p>
                                    <div class="chk-item-meta">
                                        Qty: <?= (int)$item['quantity'] ?> &times; <?= h(format_peso((float)$item['unit_price'])) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="chk-item-price"><?= h(format_peso((float)$item['line_total'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="chk-summary-rows">
                    <div class="chk-summary-row">
                        <span>Subtotal</span>
                        <strong><?= h(format_peso((float)$confirmedReceipt['subtotal'])) ?></strong>
                    </div>
                    <div class="chk-summary-row">
                        <span>Shipping Fee</span>
                        <strong><?= h(format_peso((float)$confirmedReceipt['shipping_fee'])) ?></strong>
                    </div>
                </div>
                <div class="chk-total-row">
                    <span>Total Paid</span>
                    <span><?= h(format_peso((float)$confirmedReceipt['total_amount'])) ?></span>
                </div>

                <div class="chk-btn-row">
                    <a href="shop.php" class="chk-btn-gold-sm">Continue Shopping &rarr;</a>
                    <a href="<?= $currentUser ? 'customer_dashboard.php' : 'index.php' ?>" class="chk-btn-navy">
                        <?= $currentUser ? 'View Order History' : 'Back to Homepage' ?>
                    </a>
                </div>
            </div>

        <?php elseif (empty($cartData['items'])): ?>
            <!-- EMPTY CART STATE -->
            <div class="chk-title-row">
                <h1 class="chk-page-title">Checkout</h1>
                <a href="shop.php" class="chk-back-cart">&larr; Browse Books</a>
            </div>
            <div class="chk-card" style="text-align:center;padding:48px 24px;">
                <h2 style="margin:0 0 8px;">Your shopping cart is empty</h2>
                <p style="color:var(--chk-text-muted);margin:0 0 22px;">Add books to your shopping cart before proceeding to checkout.</p>
                <a href="shop.php" class="chk-btn-gold-sm">Shop Books &rarr;</a>
            </div>

        <?php else: ?>
            <!-- ACTIVE TWO-COLUMN CHECKOUT PAGE -->
            <div class="chk-title-row">
                <h1 class="chk-page-title">Checkout</h1>
                <a href="cart.php" class="chk-back-cart">&larr; Back to Shopping Cart</a>
            </div>

            <?php if ($currentUser === null): ?>
                <!-- GUEST AUTHENTICATION BANNER -->
                <div class="chk-auth-banner" role="alert">
                    <div class="chk-auth-banner-left">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/>
                        </svg>
                        <div>
                            <strong>Please sign in to your account before placing an order.</strong>
                            <p>You can review your items below. Sign in to your existing account or register a new customer account to place your order.</p>
                        </div>
                    </div>
                    <div class="chk-auth-banner-actions">
                        <a href="login.php?auth_required=1&next=checkout.php" class="chk-auth-btn-signin">Sign In</a>
                        <a href="register.php?next=checkout.php" class="chk-auth-btn-register">Register</a>
                    </div>
                </div>
            <?php elseif ($currentUser['role'] === 'admin'): ?>
                <!-- ADMIN DETECTED WARNING -->
                <div class="chk-admin-warning" role="alert">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
                    </svg>
                    <div>
                        <strong>Admin Account Detected:</strong> Administrator accounts cannot place customer orders.
                        <a href="admin.php" style="color:#991b1b;font-weight:700;margin-left:8px;text-decoration:underline;">Go to Admin Panel &rarr;</a>
                        or <a href="login.php?switch=1&next=checkout.php" style="color:#991b1b;font-weight:700;margin-left:4px;text-decoration:underline;">Switch Account</a>.
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="chk-alert chk-alert-error" role="alert"><?= h($errorMessage) ?></div>
            <?php endif; ?>

            <form method="post" action="checkout.php" id="checkoutForm" class="chk-grid" novalidate>
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="checkout_token" value="<?= h((string)($_SESSION['checkout_token'] ?? '')) ?>">

                <!-- LEFT SIDE: CUSTOMER INFORMATION & DELIVERY ADDRESS -->
                <div class="chk-card">
                    <h2 class="chk-section-head">
                        <span class="chk-step-badge" aria-hidden="true">1</span>
                        <span>Customer Information</span>
                    </h2>

                    <?php if ($currentUser && $currentUser['role'] === 'customer'): ?>
                        <div class="chk-logged-in-badge">
                            <div class="chk-logged-in-avatar" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="currentColor" width="20" height="20">
                                    <circle cx="12" cy="8.5" r="3.6"></circle>
                                    <path d="M5.2 19.2C5.9 15.9 8.6 14 12 14C15.4 14 18.1 15.9 18.8 19.2C17 20.6 14.6 21.4 12 21.4C9.4 21.4 7 20.6 5.2 19.2Z"></path>
                                </svg>
                            </div>
                            <div class="chk-logged-in-info">
                                <span>Signed in as <strong><?= h((string)$currentUser['full_name']) ?></strong></span>
                                <small><?= h((string)$currentUser['email']) ?> &bull; Customer Account &bull; <a href="login.php?switch=1&next=checkout.php" style="color:#0863d5;text-decoration:underline;">Switch Account</a></small>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="chk-field-stack">
                        <input
                            type="text"
                            name="customer_name"
                            class="chk-input"
                            placeholder="Full Name"
                            value="<?= h($fullName) ?>"
                            required
                            autocomplete="name"
                        >
                        <input
                            type="email"
                            name="customer_email"
                            class="chk-input"
                            placeholder="Email Address"
                            value="<?= h($email) ?>"
                            required
                            autocomplete="email"
                        >
                        <input
                            type="tel"
                            name="contact_number"
                            class="chk-input"
                            placeholder="Contact Number"
                            value="<?= h($contactNumber) ?>"
                            required
                            autocomplete="tel"
                        >
                    </div>

                    <h2 class="chk-section-head chk-section-spacer">
                        <span class="chk-step-badge" aria-hidden="true">2</span>
                        <span>Delivery Address</span>
                    </h2>

                    <div class="chk-field-stack">
                        <div class="chk-field-group">
                            <label class="chk-field-label" for="addressLineInput">House / Building / Street Address <span class="chk-req">*</span></label>
                            <input
                                type="text"
                                id="addressLineInput"
                                name="address_line"
                                class="chk-input"
                                placeholder="e.g. 123 Rizal Street, Apt 4B"
                                value="<?= h($addressLine) ?>"
                                required
                                autocomplete="street-address"
                            >
                        </div>

                        <!-- PROVINCE SEARCHABLE DROPDOWN -->
                        <div class="chk-field-group">
                            <label class="chk-field-label" for="provinceInput">Province <span class="chk-req">*</span></label>
                            <div class="psgc-dropdown-wrap" id="provinceDropdownWrap">
                                <div class="psgc-control">
                                    <input
                                        type="text"
                                        id="provinceInput"
                                        class="chk-input psgc-search-input"
                                        placeholder="Search or select Province..."
                                        autocomplete="off"
                                        aria-autocomplete="list"
                                        aria-expanded="false"
                                        aria-haspopup="listbox"
                                        role="combobox"
                                    >
                                    <div class="psgc-loader" aria-hidden="true"></div>
                                    <div class="psgc-arrow" aria-label="Open Province options">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                    </div>
                                </div>
                                <input type="hidden" name="province" id="provinceValue" value="<?= h($province) ?>">
                                <input type="hidden" name="province_code" id="provinceCode" value="<?= h($provinceCode) ?>">
                                <div class="psgc-menu" id="provinceMenu" style="display: none;">
                                    <ul class="psgc-options" id="provinceOptions" role="listbox"></ul>
                                </div>
                            </div>
                        </div>

                        <!-- CITY / MUNICIPALITY SEARCHABLE DROPDOWN -->
                        <div class="chk-field-group">
                            <label class="chk-field-label" for="cityInput">City / Municipality <span class="chk-req">*</span></label>
                            <div class="psgc-dropdown-wrap" id="cityDropdownWrap">
                                <div class="psgc-control">
                                    <input
                                        type="text"
                                        id="cityInput"
                                        class="chk-input psgc-search-input is-disabled"
                                        placeholder="Select Province first..."
                                        autocomplete="off"
                                        aria-autocomplete="list"
                                        aria-expanded="false"
                                        aria-haspopup="listbox"
                                        role="combobox"
                                        disabled
                                    >
                                    <div class="psgc-loader" aria-hidden="true"></div>
                                    <div class="psgc-arrow" aria-label="Open City options">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                    </div>
                                </div>
                                <input type="hidden" name="city" id="cityValue" value="<?= h($city) ?>">
                                <input type="hidden" name="city_code" id="cityCode" value="<?= h($cityCode) ?>">
                                <div class="psgc-menu" id="cityMenu" style="display: none;">
                                    <ul class="psgc-options" id="cityOptions" role="listbox"></ul>
                                </div>
                            </div>
                        </div>

                        <!-- BARANGAY SEARCHABLE DROPDOWN -->
                        <div class="chk-field-group">
                            <label class="chk-field-label" for="barangayInput">Barangay <span class="chk-req">*</span></label>
                            <div class="psgc-dropdown-wrap" id="barangayDropdownWrap">
                                <div class="psgc-control">
                                    <input
                                        type="text"
                                        id="barangayInput"
                                        class="chk-input psgc-search-input is-disabled"
                                        placeholder="Select City / Municipality first..."
                                        autocomplete="off"
                                        aria-autocomplete="list"
                                        aria-expanded="false"
                                        aria-haspopup="listbox"
                                        role="combobox"
                                        disabled
                                    >
                                    <div class="psgc-loader" aria-hidden="true"></div>
                                    <div class="psgc-arrow" aria-label="Open Barangay options">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                    </div>
                                </div>
                                <input type="hidden" name="barangay" id="barangayValue" value="<?= h($barangay) ?>">
                                <input type="hidden" name="barangay_code" id="barangayCode" value="<?= h($barangayCode) ?>">
                                <div class="psgc-menu" id="barangayMenu" style="display: none;">
                                    <ul class="psgc-options" id="barangayOptions" role="listbox"></ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- RIGHT SIDE: ORDER SUMMARY, PAYMENT METHOD, PLACE ORDER -->
                <div class="chk-right-col">
                    <!-- Order Summary Card -->
                    <section class="chk-card" aria-label="Order Summary">
                        <h2 class="chk-card-heading">Order Summary</h2>

                        <div class="chk-summary-items">
                            <?php foreach ($cartData['items'] as $item): ?>
                                <div class="chk-summary-item">
                                    <div class="chk-item-left">
                                        <img
                                            src="<?= h((string)$item['cover_image']) ?>"
                                            alt="<?= h((string)$item['title']) ?>"
                                            class="chk-item-cover"
                                        >
                                        <div>
                                            <p class="chk-item-title"><?= h((string)$item['title']) ?></p>
                                            <div class="chk-item-meta">
                                                Qty: <?= (int)$item['quantity'] ?>
                                                <?php if ((int)$item['quantity'] > 1): ?>
                                                    &middot; <?= h(format_peso((float)$item['price'])) ?> each
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="chk-item-price"><?= h(format_peso((float)$item['line_total'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="chk-summary-rows">
                            <div class="chk-summary-row">
                                <span>Subtotal</span>
                                <strong><?= h(format_peso($subtotal)) ?></strong>
                            </div>
                            <div class="chk-summary-row">
                                <span>Shipping</span>
                                <strong><?= h(format_peso($shippingFee)) ?></strong>
                            </div>
                        </div>

                        <div class="chk-total-row">
                            <span>Total</span>
                            <span><?= h(format_peso($totalAmount)) ?></span>
                        </div>
                    </section>

                    <!-- Payment Method Card -->
                    <?php
                    $testCardRef = generate_payment_reference('Credit/Debit Card', 'OBS-' . date('Ymd'));
                    $testGcashRef = generate_payment_reference('GCash', 'OBS-' . date('Ymd'));
                    $testMayaRef = generate_payment_reference('Maya', 'OBS-' . date('Ymd'));
                    ?>
                    <section class="chk-card" aria-label="Payment Method">
                        <h2 class="chk-card-heading">Payment Method</h2>
                        <p style="margin:0 0 16px;font-size:0.88rem;color:var(--chk-text-muted);">
                            Choose how you would like to pay for your books. All transactions are securely processed.
                        </p>

                        <div class="chk-payment-list">
                            <!-- 1. Credit / Debit Card -->
                            <label class="chk-payment-card <?= $paymentMethod === 'Credit/Debit Card' ? 'is-selected' : '' ?>" id="cardPaymentCard">
                                <div class="chk-pay-header">
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value="Credit/Debit Card"
                                        class="chk-pay-radio js-payment-radio"
                                        <?= $paymentMethod === 'Credit/Debit Card' ? 'checked' : '' ?>
                                    >
                                    <div class="chk-pay-info">
                                        <div class="chk-pay-title-wrap">
                                            <span class="chk-pay-title">Credit / Debit Card</span>
                                            <?php if ($isRealGateway): ?>
                                                <span class="chk-pay-avail-badge">Verified Gateway</span>
                                            <?php else: ?>
                                                <span class="chk-pay-avail-badge chk-pay-testmode-badge">Functional &bull; Test Mode</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="chk-pay-sub">Visa &bull; Mastercard (3D Secure &bull; PCI-DSS)</span>
                                    </div>
                                    <div class="chk-pay-logos" aria-label="Visa and Mastercard accepted">
                                        <!-- Visa SVG Logo -->
                                        <svg class="chk-card-brand-logo" id="visaLogoSvg" viewBox="0 0 40 26" fill="none" xmlns="http://www.w3.org/2000/svg" title="Visa">
                                            <rect width="40" height="26" rx="4" fill="#0E4595"/>
                                            <path d="M15.5 18L17.2 7.5H19.7L18 18H15.5Z" fill="white"/>
                                            <path d="M24.8 7.7C24.3 7.5 23.4 7.3 22.3 7.3C19.6 7.3 17.7 8.7 17.7 10.7C17.7 12.2 19.1 13 20.1 13.5C21.2 14 21.6 14.3 21.6 14.9C21.6 15.7 20.6 16.1 19.7 16.1C18.4 16.1 17.6 15.9 16.6 15.4L16.1 15.2L15.6 17.6C16.3 17.9 17.6 18.2 19 18.2C21.9 18.2 23.8 16.8 23.8 14.6C23.8 12.9 22.6 12.1 21.2 11.4C20.3 10.9 19.8 10.6 19.8 10C19.8 9.4 20.5 8.9 21.7 8.9C22.7 8.9 23.4 9.1 24 9.3L24.3 9.5L24.8 7.7Z" fill="white"/>
                                            <path d="M27.2 15.2C27.5 14.4 28.5 11.7 28.5 11.7C28.5 11.7 28.7 11.2 28.9 10.6L29.1 11.7C29.1 11.7 29.7 14.6 29.9 15.2H27.2ZM31.3 7.5H29.4C28.8 7.5 28.3 7.7 28.1 8.2L24.2 18H26.8L27.3 16.6H30.5L30.8 18H33.1L31.3 7.5Z" fill="white"/>
                                            <path d="M13.8 7.5H11.3L7.8 15.6C7.7 15.9 7.5 16.2 7.2 16.3C6.6 16.8 5.6 17.3 4.6 17.6L4.7 18H8.8C9.5 18 10 17.5 10.2 16.7L11.2 11.6L13.8 7.5Z" fill="white"/>
                                        </svg>
                                        <!-- Mastercard SVG Logo -->
                                        <svg class="chk-card-brand-logo" id="mcLogoSvg" viewBox="0 0 40 26" fill="none" xmlns="http://www.w3.org/2000/svg" title="Mastercard">
                                            <rect width="40" height="26" rx="4" fill="#0A1826"/>
                                            <circle cx="15.5" cy="13" r="7.5" fill="#EB001B"/>
                                            <circle cx="24.5" cy="13" r="7.5" fill="#F79E1B"/>
                                            <path d="M20 7.3A7.47 7.47 0 0 0 17.2 13 7.47 7.47 0 0 0 20 18.7 7.47 7.47 0 0 0 22.8 13 7.47 7.47 0 0 0 20 7.3z" fill="#FF5F00"/>
                                        </svg>
                                    </div>
                                </div>
                                <div class="chk-pay-instruction">
                                    <?php if ($isRealGateway): ?>
                                        Pay securely with your Visa or Mastercard. Processed via PayMongo PCI-DSS compliant checkout with 3D Secure verification. No raw card numbers are stored.
                                    <?php else: ?>
                                        Pay securely with your Visa or Mastercard. Interactive card processing with 3D Secure OTP simulation. All cards are validated before checkout.
                                    <?php endif; ?>
                                </div>

                                <!-- Dynamic Expandable Card Fields Interface -->
                                <div class="chk-pay-subpanel" id="cardSubpanel">
                                    <?php if (!$isRealGateway): ?>
                                        <div class="chk-testmode-box">
                                            <div class="chk-testmode-box-top">
                                                <span class="chk-testmode-pill">Interactive Test Mode</span>
                                                <span>No real card will be charged</span>
                                            </div>
                                            <div class="chk-test-cards-hint">
                                                Test Cards:
                                                <button type="button" class="chk-btn-test-fill" onclick="fillTestCard('visa')">Auto-fill Visa (4242...4242)</button>
                                                <button type="button" class="chk-btn-test-fill" onclick="fillTestCard('mastercard')">Auto-fill Mastercard (5555...4444)</button>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <div class="chk-subpanel-group">
                                        <label class="chk-subpanel-label" for="cardName">
                                            <span>Cardholder Name <span class="req">*</span></span>
                                        </label>
                                        <input
                                            type="text"
                                            name="card_name"
                                            id="cardName"
                                            class="chk-subpanel-input"
                                            placeholder="e.g. Juan Dela Cruz"
                                            autocomplete="cc-name"
                                            value="<?= h((string)($_POST['card_name'] ?? $fullName)) ?>"
                                        >
                                        <div class="chk-subpanel-error" id="cardNameError">Please enter the cardholder name.</div>
                                    </div>

                                    <div class="chk-subpanel-group">
                                        <label class="chk-subpanel-label" for="cardNumber">
                                            <span>Card Number <span class="req">*</span></span>
                                            <span class="chk-card-indicator" id="cardBrandIndicator">
                                                <span class="chk-card-indicator-badge visa" id="cardBadgeVisa">VISA</span>
                                                <span class="chk-card-indicator-badge mc" id="cardBadgeMc">MASTERCARD</span>
                                            </span>
                                        </label>
                                        <div class="chk-input-card-wrap">
                                            <input
                                                type="text"
                                                name="card_number"
                                                id="cardNumber"
                                                class="chk-subpanel-input"
                                                placeholder="4000 0000 0000 0001"
                                                maxlength="19"
                                                autocomplete="cc-number"
                                                value="<?= h((string)($_POST['card_number'] ?? '')) ?>"
                                            >
                                        </div>
                                        <div class="chk-subpanel-error" id="cardNumberError">Please enter a valid Visa or Mastercard number.</div>
                                    </div>

                                    <div class="chk-subpanel-grid-2">
                                        <div class="chk-subpanel-group">
                                            <label class="chk-subpanel-label" for="cardExpiry">
                                                <span>Expiration Date <span class="req">*</span></span>
                                            </label>
                                            <input
                                                type="text"
                                                name="card_expiry"
                                                id="cardExpiry"
                                                class="chk-subpanel-input"
                                                placeholder="MM/YY (e.g. 12/28)"
                                                maxlength="5"
                                                autocomplete="cc-exp"
                                                value="<?= h((string)($_POST['card_expiry'] ?? '')) ?>"
                                            >
                                            <div class="chk-subpanel-error" id="cardExpiryError">Enter MM/YY (future date).</div>
                                        </div>
                                        <div class="chk-subpanel-group">
                                            <label class="chk-subpanel-label" for="cardCvv">
                                                <span>CVV / CVC <span class="req">*</span></span>
                                                <small style="color:#64748b;font-weight:400;">3 digits</small>
                                            </label>
                                            <input
                                                type="password"
                                                name="card_cvv"
                                                id="cardCvv"
                                                class="chk-subpanel-input"
                                                placeholder="&bull;&bull;&bull;"
                                                maxlength="4"
                                                autocomplete="cc-csc"
                                                value="<?= h((string)($_POST['card_cvv'] ?? '')) ?>"
                                            >
                                            <div class="chk-subpanel-error" id="cardCvvError">Enter 3 or 4-digit CVV.</div>
                                        </div>
                                    </div>

                                    <div class="chk-security-note">
                                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#16a34a" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                        <span>256-bit SSL encrypted. CVV and raw card details are never stored in our database.</span>
                                    </div>
                                </div>
                            </label>

                            <!-- 2. GCash -->
                            <label class="chk-payment-card <?= $paymentMethod === 'GCash' ? 'is-selected' : '' ?>" id="gcashPaymentCard">
                                <div class="chk-pay-header">
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value="GCash"
                                        class="chk-pay-radio js-payment-radio"
                                        <?= $paymentMethod === 'GCash' ? 'checked' : '' ?>
                                    >
                                    <div class="chk-pay-info">
                                        <div class="chk-pay-title-wrap">
                                            <span class="chk-pay-title">GCash</span>
                                            <?php if ($isRealGateway): ?>
                                                <span class="chk-pay-avail-badge">Verified Gateway</span>
                                            <?php else: ?>
                                                <span class="chk-pay-avail-badge chk-pay-testmode-badge">Functional &bull; Test Mode</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="chk-pay-sub">Fast &amp; secure mobile wallet payment</span>
                                    </div>
                                    <div class="chk-pay-logos" aria-label="GCash logo">
                                        <!-- Official GCash Vector Badge -->
                                        <svg class="chk-brand-logo-full" viewBox="0 0 74 26" fill="none" xmlns="http://www.w3.org/2000/svg" title="GCash">
                                            <rect width="74" height="26" rx="4" fill="#007DFE"/>
                                            <circle cx="14" cy="13" r="8" fill="white"/>
                                            <circle cx="14" cy="13" r="5.2" fill="#007DFE"/>
                                            <rect x="14" y="11.4" width="4.8" height="3.2" fill="#007DFE"/>
                                            <rect x="16.2" y="11.4" width="2.6" height="5.5" fill="white"/>
                                            <text x="26" y="17.5" fill="white" font-family="'Inter', -apple-system, sans-serif" font-weight="800" font-size="12" letter-spacing="0.2">GCash</text>
                                        </svg>
                                    </div>
                                </div>
                                <div class="chk-pay-instruction">
                                    <?php if ($isRealGateway): ?>
                                        Pay instantly with your GCash balance. You will be redirected to the secure GCash login portal to authorize payment via SMS OTP.
                                    <?php else: ?>
                                        Pay instantly with your GCash e-wallet. Interactive mobile number validation and simulated SMS OTP verification.
                                    <?php endif; ?>
                                </div>

                                <!-- Dynamic GCash Payment Interface -->
                                <div class="chk-pay-subpanel" id="gcashSubpanel">
                                    <div class="chk-wallet-summary-card">
                                        <span class="chk-wallet-lbl">Amount to Pay:</span>
                                        <span class="chk-wallet-val amount"><?= h(format_peso($totalAmount)) ?></span>
                                        <span class="chk-wallet-lbl">Payment Reference:</span>
                                        <span class="chk-wallet-val"><code><?= h($testGcashRef) ?></code></span>
                                        <span class="chk-wallet-lbl">Payment Status:</span>
                                        <span class="chk-wallet-val"><span class="chk-status-pill pending">Pending Authorization</span></span>
                                    </div>

                                    <?php
                                    $defaultGcashPhone = (string)($_POST['gcash_number'] ?? $contactNumber);
                                    $defaultGcashPhone = preg_replace('/^\+?63/', '0', $defaultGcashPhone);
                                    ?>
                                    <div class="chk-subpanel-group">
                                        <label class="chk-subpanel-label" for="gcashNumber">
                                            <span>GCash Mobile Number <span class="req">*</span></span>
                                            <small style="color:#64748b;font-weight:400;">11 digits (09XXXXXXXXX)</small>
                                        </label>
                                        <input
                                            type="tel"
                                            name="gcash_number"
                                            id="gcashNumber"
                                            class="chk-subpanel-input"
                                            placeholder="0917 123 4567"
                                            maxlength="13"
                                            autocomplete="tel"
                                            value="<?= h($defaultGcashPhone) ?>"
                                        >
                                        <div class="chk-subpanel-error" id="gcashNumberError">Please enter a valid 11-digit GCash mobile number (09XXXXXXXXX).</div>
                                    </div>

                                    <div class="chk-security-note">
                                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#007DFE" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                        <span>Simulated Payment Mode for Development: Unpaid transactions will NOT be marked as paid until authorized.</span>
                                    </div>
                                </div>
                            </label>

                            <!-- 3. Maya -->
                            <label class="chk-payment-card <?= $paymentMethod === 'Maya' ? 'is-selected' : '' ?>" id="mayaPaymentCard">
                                <div class="chk-pay-header">
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value="Maya"
                                        class="chk-pay-radio js-payment-radio"
                                        <?= $paymentMethod === 'Maya' ? 'checked' : '' ?>
                                    >
                                    <div class="chk-pay-info">
                                        <div class="chk-pay-title-wrap">
                                            <span class="chk-pay-title">Maya</span>
                                            <?php if ($isRealGateway): ?>
                                                <span class="chk-pay-avail-badge">Verified Gateway</span>
                                            <?php else: ?>
                                                <span class="chk-pay-avail-badge chk-pay-testmode-badge">Functional &bull; Test Mode</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="chk-pay-sub">Maya e-wallet &bull; Maya QR payment</span>
                                    </div>
                                    <div class="chk-pay-logos" aria-label="Maya logo">
                                        <!-- Official Maya Vector Badge -->
                                        <svg class="chk-brand-logo-full" viewBox="0 0 74 26" fill="none" xmlns="http://www.w3.org/2000/svg" title="Maya">
                                            <rect width="74" height="26" rx="4" fill="#061F2D"/>
                                            <text x="12" y="18" fill="#00D639" font-family="'Inter', -apple-system, sans-serif" font-weight="900" font-size="14.5" letter-spacing="-0.5">maya</text>
                                        </svg>
                                    </div>
                                </div>
                                <div class="chk-pay-instruction">
                                    <?php if ($isRealGateway): ?>
                                        Pay seamlessly with Maya. You will be redirected to Maya's payment portal to complete your transaction with biometric or OTP authentication.
                                    <?php else: ?>
                                        Pay seamlessly with your Maya account or Maya QR code. Interactive simulated checkout with MPIN authorization.
                                    <?php endif; ?>
                                </div>

                                <!-- Dynamic Maya Payment Interface -->
                                <div class="chk-pay-subpanel" id="mayaSubpanel">
                                    <div class="chk-wallet-summary-card">
                                        <span class="chk-wallet-lbl">Amount to Pay:</span>
                                        <span class="chk-wallet-val amount"><?= h(format_peso($totalAmount)) ?></span>
                                        <span class="chk-wallet-lbl">Payment Reference:</span>
                                        <span class="chk-wallet-val"><code><?= h($testMayaRef) ?></code></span>
                                        <span class="chk-wallet-lbl">Payment Status:</span>
                                        <span class="chk-wallet-val"><span class="chk-status-pill pending">Pending Authorization</span></span>
                                    </div>

                                    <div class="chk-maya-tabs">
                                        <button type="button" class="chk-maya-tab-btn is-active" id="mayaTabMobile" onclick="switchMayaTab('mobile')">
                                            Maya Mobile Number
                                        </button>
                                        <button type="button" class="chk-maya-tab-btn" id="mayaTabQr" onclick="switchMayaTab('qr')">
                                            Maya Scan to Pay (QR)
                                        </button>
                                    </div>
                                    <input type="hidden" name="maya_option" id="mayaOption" value="mobile">

                                    <div id="mayaMobileSection" class="chk-subpanel-group">
                                        <?php
                                        $defaultMayaPhone = (string)($_POST['maya_number'] ?? $contactNumber);
                                        $defaultMayaPhone = preg_replace('/^\+?63/', '0', $defaultMayaPhone);
                                        ?>
                                        <label class="chk-subpanel-label" for="mayaNumber">
                                            <span>Maya Registered Mobile Number <span class="req">*</span></span>
                                            <small style="color:#64748b;font-weight:400;">11 digits (09XXXXXXXXX)</small>
                                        </label>
                                        <input
                                            type="tel"
                                            name="maya_number"
                                            id="mayaNumber"
                                            class="chk-subpanel-input"
                                            placeholder="0918 123 4567"
                                            maxlength="13"
                                            autocomplete="tel"
                                            value="<?= h($defaultMayaPhone) ?>"
                                        >
                                        <div class="chk-subpanel-error" id="mayaNumberError">Please enter a valid 11-digit Maya mobile number.</div>
                                    </div>

                                    <div id="mayaQrSection" class="chk-maya-qr-wrap" style="display:none;">
                                        <!-- Crisp Maya SVG QR Code Simulator -->
                                        <svg class="chk-maya-qr-svg" viewBox="0 0 160 160" width="140" height="140" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect width="160" height="160" rx="10" fill="white"/>
                                            <!-- Top-left locator -->
                                            <rect x="14" y="14" width="40" height="40" rx="6" fill="#061F2D"/>
                                            <rect x="22" y="22" width="24" height="24" rx="3" fill="white"/>
                                            <rect x="28" y="28" width="12" height="12" rx="2" fill="#00D639"/>
                                            <!-- Top-right locator -->
                                            <rect x="106" y="14" width="40" height="40" rx="6" fill="#061F2D"/>
                                            <rect x="114" y="22" width="24" height="24" rx="3" fill="white"/>
                                            <rect x="120" y="28" width="12" height="12" rx="2" fill="#00D639"/>
                                            <!-- Bottom-left locator -->
                                            <rect x="14" y="106" width="40" height="40" rx="6" fill="#061F2D"/>
                                            <rect x="22" y="114" width="24" height="24" rx="3" fill="white"/>
                                            <rect x="28" y="120" width="12" height="12" rx="2" fill="#00D639"/>
                                            <!-- Data patterns -->
                                            <rect x="62" y="16" width="12" height="12" fill="#061F2D"/>
                                            <rect x="80" y="16" width="16" height="8" fill="#061F2D"/>
                                            <rect x="62" y="36" width="20" height="10" fill="#00D639"/>
                                            <rect x="62" y="52" width="36" height="8" fill="#061F2D"/>
                                            <rect x="16" y="62" width="18" height="12" fill="#061F2D"/>
                                            <rect x="42" y="62" width="12" height="26" fill="#061F2D"/>
                                            <rect x="106" y="62" width="20" height="12" fill="#061F2D"/>
                                            <rect x="132" y="62" width="14" height="24" fill="#00D639"/>
                                            <rect x="16" y="82" width="20" height="12" fill="#00D639"/>
                                            <rect x="62" y="68" width="36" height="24" rx="4" fill="#061F2D"/>
                                            <text x="68" y="84" fill="#00D639" font-family="'Inter', sans-serif" font-weight="900" font-size="11">maya</text>
                                            <rect x="62" y="100" width="14" height="20" fill="#061F2D"/>
                                            <rect x="82" y="100" width="18" height="12" fill="#00D639"/>
                                            <rect x="106" y="94" width="20" height="16" fill="#061F2D"/>
                                            <rect x="132" y="94" width="14" height="12" fill="#061F2D"/>
                                            <rect x="62" y="128" width="36" height="18" fill="#061F2D"/>
                                            <rect x="106" y="118" width="40" height="14" fill="#00D639"/>
                                            <rect x="106" y="138" width="26" height="8" fill="#061F2D"/>
                                        </svg>
                                        <div style="font-size:0.82rem;font-weight:700;color:#061F2D;">Scan QR using the Maya App</div>
                                        <div style="font-size:0.75rem;color:#64748b;margin-top:2px;">Amount: <strong><?= h(format_peso($totalAmount)) ?></strong> &bull; Ref: <?= h($testMayaRef) ?></div>
                                    </div>

                                    <div class="chk-security-note">
                                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#00D639" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                        <span>Simulated Maya Sandbox: Real payments are not faked. Transaction must be confirmed to proceed.</span>
                                    </div>
                                </div>
                            </label>

                            <!-- 4. Cash on Delivery -->
                            <label class="chk-payment-card <?= ($paymentMethod === 'Cash on Delivery' || !in_array($paymentMethod, ['Credit/Debit Card', 'GCash', 'Maya'], true)) ? 'is-selected' : '' ?>" id="codPaymentCard">
                                <div class="chk-pay-header">
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value="Cash on Delivery"
                                        class="chk-pay-radio js-payment-radio"
                                        <?= ($paymentMethod === 'Cash on Delivery' || !in_array($paymentMethod, ['Credit/Debit Card', 'GCash', 'Maya'], true)) ? 'checked' : '' ?>
                                    >
                                    <div class="chk-pay-info">
                                        <div class="chk-pay-title-wrap">
                                            <span class="chk-pay-title">Cash on Delivery (COD)</span>
                                            <span class="chk-pay-avail-badge">Always Available</span>
                                        </div>
                                        <span class="chk-pay-sub">Pay when you receive your order</span>
                                    </div>
                                    <div class="chk-pay-logos" aria-label="Cash on Delivery icon">
                                        <span class="chk-cod-icon-badge">
                                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#D5910F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <rect x="2" y="6" width="20" height="12" rx="2"></rect>
                                                <circle cx="12" cy="12" r="2"></circle>
                                                <path d="M6 12h.01M18 12h.01"></path>
                                            </svg>
                                        </span>
                                    </div>
                                </div>
                                <div class="chk-pay-instruction">
                                    Pay with cash directly to the courier upon delivery of your books. Please prepare the exact amount of <strong><?= h(format_peso($totalAmount)) ?></strong> for a quick handover.
                                </div>
                            </label>
                        </div>

                        <!-- System Gateway Notice Banner -->
                        <?php if ($isRealGateway): ?>
                            <div class="chk-gateway-notice visible" id="onlinePaymentNotice" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46;">
                                <strong style="display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:13px;">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                                    PayMongo Gateway Connected <?= paymongo_is_test_mode() ? '<span style="background:#fef3c7;color:#92400e;padding:1px 6px;border-radius:4px;font-size:11px;font-weight:700;">TEST KEYS</span>' : '<span style="background:#dcfce7;color:#15803d;padding:1px 6px;border-radius:4px;font-size:11px;font-weight:700;">LIVE</span>' ?>
                                </strong>
                                Supports verified real transactions for <strong>Credit/Debit Cards</strong>, <strong>GCash</strong>, and <strong>Maya</strong>.
                            </div>
                        <?php else: ?>
                            <div class="chk-gateway-notice visible" id="onlinePaymentNotice" style="background:#fffdf5;border-color:#fde68a;color:#92400e;">
                                <strong style="display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:13px;">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
                                    Payment Sandbox Active &bull; Test Mode Enabled
                                </strong>
                                All payment methods (<strong>Credit/Debit Card</strong>, <strong>GCash</strong>, <strong>Maya</strong>) are fully functional. Complete transactions using interactive simulation without real monetary charges.
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- Place Order Button -->
                    <?php if ($currentUser === null): ?>
                        <button type="submit" class="chk-place-order-btn chk-place-order-btn-guest" id="placeOrderBtn" title="Please sign in to your account before placing an order">
                            <span>Sign In to Place Order</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                    <?php elseif ($currentUser['role'] === 'admin'): ?>
                        <button type="button" class="chk-place-order-btn" id="placeOrderBtn" disabled style="opacity:0.6;cursor:not-allowed;" title="Admin accounts cannot place customer orders">
                            <span>Admin Cannot Place Order</span>
                        </button>
                    <?php else: ?>
                        <button type="submit" class="chk-place-order-btn" id="placeOrderBtn">
                            <span id="placeOrderBtnText">Place Order (COD)</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Hidden inputs to track verified simulated authorization status -->
                <input type="hidden" name="card_auth_confirmed" id="cardAuthConfirmed" value="0">
                <input type="hidden" name="gcash_auth_confirmed" id="gcashAuthConfirmed" value="0">
                <input type="hidden" name="maya_auth_confirmed" id="mayaAuthConfirmed" value="0">
            </form>
        <?php endif; ?>
    </main>

    <!-- ========================================================================= -->
    <!-- INTERACTIVE SIMULATION MODALS (Card 3DS, GCash, Maya)                    -->
    <!-- ========================================================================= -->

    <!-- 1. Card 3D Secure Simulation Modal -->
    <div class="chk-modal-backdrop" id="card3dsModal" role="dialog" aria-modal="true" aria-labelledby="card3dsTitle">
        <div class="chk-modal-dialog">
            <div class="chk-modal-header card-theme">
                <h3 class="chk-modal-title" id="card3dsTitle">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                    <span>3D Secure Verification (Test Sandbox)</span>
                </h3>
                <button type="button" class="chk-modal-close" onclick="closePaymentModal('card3dsModal')" aria-label="Close">&times;</button>
            </div>
            <div class="chk-modal-body">
                <span class="chk-modal-badge">Simulated Bank Authentication</span>
                <div class="chk-modal-amount-box">
                    <div class="chk-modal-amount-lbl">Transaction Amount</div>
                    <div class="chk-modal-amount-val"><?= h(format_peso($totalAmount)) ?></div>
                </div>
                <div class="chk-modal-details-list">
                    <div class="chk-modal-details-row">
                        <span>Merchant:</span>
                        <strong>Online Books Store</strong>
                    </div>
                    <div class="chk-modal-details-row">
                        <span>Card:</span>
                        <strong id="cardModalCardMasked">Visa &bull;&bull;&bull;&bull; 0001</strong>
                    </div>
                    <div class="chk-modal-details-row">
                        <span>Cardholder:</span>
                        <strong id="cardModalHolderName"><?= h($fullName) ?></strong>
                    </div>
                </div>

                <div class="chk-modal-otp-wrap">
                    <label class="chk-subpanel-label" for="cardOtpInput">
                        <span>Enter One-Time PIN (OTP) <span class="req">*</span></span>
                        <small style="color:#64748b;font-weight:400;">Test Code: <strong>123456</strong></small>
                    </label>
                    <input type="text" id="cardOtpInput" class="chk-modal-otp-input" value="123456" maxlength="6" autocomplete="one-time-code">
                </div>

                <div class="chk-modal-actions">
                    <button type="button" class="chk-modal-btn-confirm card-btn" id="cardConfirmAuthBtn" onclick="confirmCardPayment()">
                        Authorize &amp; Complete Payment (<?= h(format_peso($totalAmount)) ?>)
                    </button>
                    <button type="button" class="chk-modal-btn-cancel" onclick="cancelPaymentSimulation('Card payment cancelled. No charge was made.')">
                        Cancel Payment
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. GCash Simulation Modal -->
    <div class="chk-modal-backdrop" id="gcashModal" role="dialog" aria-modal="true" aria-labelledby="gcashModalTitle">
        <div class="chk-modal-dialog">
            <div class="chk-modal-header gcash-theme">
                <h3 class="chk-modal-title" id="gcashModalTitle">
                    <svg viewBox="0 0 74 26" width="60" height="20" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="14" cy="13" r="8" fill="white"/>
                        <circle cx="14" cy="13" r="5.2" fill="#007DFE"/>
                        <rect x="14" y="11.4" width="4.8" height="3.2" fill="#007DFE"/>
                        <rect x="16.2" y="11.4" width="2.6" height="5.5" fill="white"/>
                        <text x="26" y="17.5" fill="white" font-family="'Inter', sans-serif" font-weight="800" font-size="12">GCash</text>
                    </svg>
                    <span>Checkout Simulation</span>
                </h3>
                <button type="button" class="chk-modal-close" onclick="closePaymentModal('gcashModal')" aria-label="Close">&times;</button>
            </div>
            <div class="chk-modal-body">
                <span class="chk-modal-badge" style="background:#e0f2fe;color:#0369a1;border-color:#bae6fd;">Development Sandbox &bull; Requires Authorization</span>
                <div class="chk-modal-amount-box">
                    <div class="chk-modal-amount-lbl">Amount to Pay</div>
                    <div class="chk-modal-amount-val" style="color:#007DFE;"><?= h(format_peso($totalAmount)) ?></div>
                </div>
                <div class="chk-modal-details-list">
                    <div class="chk-modal-details-row">
                        <span>Merchant:</span>
                        <strong>Online Books Store System</strong>
                    </div>
                    <div class="chk-modal-details-row">
                        <span>GCash Mobile:</span>
                        <strong id="gcashModalPhone">0917 &bull;&bull;&bull; &bull;&bull;67</strong>
                    </div>
                    <div class="chk-modal-details-row">
                        <span>Payment Reference:</span>
                        <strong><?= h($testGcashRef) ?></strong>
                    </div>
                </div>

                <div class="chk-modal-otp-wrap">
                    <label class="chk-subpanel-label" for="gcashOtpInput">
                        <span>Enter 6-digit SMS OTP <span class="req">*</span></span>
                        <small style="color:#64748b;font-weight:400;">Test OTP: <strong>123456</strong></small>
                    </label>
                    <input type="text" id="gcashOtpInput" class="chk-modal-otp-input" value="123456" maxlength="6" autocomplete="one-time-code">
                </div>

                <div class="chk-modal-actions">
                    <button type="button" class="chk-modal-btn-confirm gcash-btn" id="gcashConfirmAuthBtn" onclick="confirmGcashPayment()">
                        Authorize GCash Payment (<?= h(format_peso($totalAmount)) ?>)
                    </button>
                    <button type="button" class="chk-modal-btn-cancel" onclick="cancelPaymentSimulation('GCash transaction was cancelled by user. No deduction was made.')">
                        Cancel / Reject Payment
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Maya Simulation Modal -->
    <div class="chk-modal-backdrop" id="mayaModal" role="dialog" aria-modal="true" aria-labelledby="mayaModalTitle">
        <div class="chk-modal-dialog">
            <div class="chk-modal-header maya-theme">
                <h3 class="chk-modal-title" id="mayaModalTitle">
                    <span style="color:#00D639;font-weight:900;letter-spacing:-0.5px;">maya</span>
                    <span style="font-size:0.92rem;margin-left:4px;">Checkout Simulation</span>
                </h3>
                <button type="button" class="chk-modal-close" onclick="closePaymentModal('mayaModal')" aria-label="Close">&times;</button>
            </div>
            <div class="chk-modal-body">
                <span class="chk-modal-badge" style="background:#f0fdf4;color:#166534;border-color:#bbf7d0;">Test Mode &bull; Real payments are not faked</span>
                <div class="chk-modal-amount-box">
                    <div class="chk-modal-amount-lbl">Total to Pay</div>
                    <div class="chk-modal-amount-val" style="color:#047857;"><?= h(format_peso($totalAmount)) ?></div>
                </div>
                <div class="chk-modal-details-list">
                    <div class="chk-modal-details-row">
                        <span>Merchant:</span>
                        <strong>Online Books Store System</strong>
                    </div>
                    <div class="chk-modal-details-row">
                        <span>Maya Option:</span>
                        <strong id="mayaModalOptionLabel">Maya Mobile Account</strong>
                    </div>
                    <div class="chk-modal-details-row">
                        <span>Account / Ref:</span>
                        <strong id="mayaModalAccount"><?= h($testMayaRef) ?></strong>
                    </div>
                </div>

                <div class="chk-modal-otp-wrap">
                    <label class="chk-subpanel-label" for="mayaOtpInput">
                        <span>Enter Maya 6-Digit MPIN / Code <span class="req">*</span></span>
                        <small style="color:#64748b;font-weight:400;">Test Code: <strong>123456</strong></small>
                    </label>
                    <input type="password" id="mayaOtpInput" class="chk-modal-otp-input" value="123456" maxlength="6">
                </div>

                <div class="chk-modal-actions">
                    <button type="button" class="chk-modal-btn-confirm maya-btn" id="mayaConfirmAuthBtn" onclick="confirmMayaPayment()">
                        Authorize Maya Payment (<?= h(format_peso($totalAmount)) ?>)
                    </button>
                    <button type="button" class="chk-modal-btn-cancel" onclick="cancelPaymentSimulation('Maya transaction was cancelled by user. No charge was processed.')">
                        Cancel Transaction
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Client-Side JavaScript for Real-Time Validation, Formatting, and Simulation -->
    <script>
        // Global helper to switch Maya tabs
        window.switchMayaTab = function(tab) {
            const optInput = document.getElementById('mayaOption');
            const tabMobile = document.getElementById('mayaTabMobile');
            const tabQr = document.getElementById('mayaTabQr');
            const secMobile = document.getElementById('mayaMobileSection');
            const secQr = document.getElementById('mayaQrSection');

            if (tab === 'qr') {
                if (optInput) optInput.value = 'qr';
                tabMobile?.classList.remove('is-active');
                tabQr?.classList.add('is-active');
                if (secMobile) secMobile.style.display = 'none';
                if (secQr) secQr.style.display = 'block';
            } else {
                if (optInput) optInput.value = 'mobile';
                tabQr?.classList.remove('is-active');
                tabMobile?.classList.add('is-active');
                if (secQr) secQr.style.display = 'none';
                if (secMobile) secMobile.style.display = 'block';
            }
        };

        // Quick test card autofill helper
        window.fillTestCard = function(brand) {
            const cardName = document.getElementById('cardName');
            const cardNum = document.getElementById('cardNumber');
            const cardExp = document.getElementById('cardExpiry');
            const cardCvv = document.getElementById('cardCvv');

            if (cardName && !cardName.value) cardName.value = 'Juan Dela Cruz';
            if (cardExp) cardExp.value = '12/28';
            if (cardCvv) cardCvv.value = '123';

            if (brand === 'mastercard') {
                if (cardNum) cardNum.value = '5555 5555 5555 4444';
            } else {
                if (cardNum) cardNum.value = '4242 4242 4242 4242';
            }
            if (cardNum) cardNum.dispatchEvent(new Event('input'));
        };

        // Modal helper functions
        window.openPaymentModal = function(id) {
            const el = document.getElementById(id);
            if (el) el.classList.add('is-open');
        };

        window.closePaymentModal = function(id) {
            const el = document.getElementById(id);
            if (el) el.classList.remove('is-open');
            const placeOrderBtn = document.getElementById('placeOrderBtn');
            if (placeOrderBtn) {
                placeOrderBtn.disabled = false;
            }
        };

        window.cancelPaymentSimulation = function(msg) {
            document.querySelectorAll('.chk-modal-backdrop').forEach(m => m.classList.remove('is-open'));
            const placeOrderBtn = document.getElementById('placeOrderBtn');
            if (placeOrderBtn) {
                placeOrderBtn.disabled = false;
            }
            alert(msg || 'Payment simulation cancelled. Your cart has been preserved.');
        };

        window.confirmCardPayment = function() {
            const authInput = document.getElementById('cardAuthConfirmed');
            if (authInput) authInput.value = '1';
            const btn = document.getElementById('cardConfirmAuthBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Processing Payment...';
            }
            document.getElementById('checkoutForm')?.submit();
        };

        window.confirmGcashPayment = function() {
            const authInput = document.getElementById('gcashAuthConfirmed');
            if (authInput) authInput.value = '1';
            const btn = document.getElementById('gcashConfirmAuthBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Authorizing GCash...';
            }
            document.getElementById('checkoutForm')?.submit();
        };

        window.confirmMayaPayment = function() {
            const authInput = document.getElementById('mayaAuthConfirmed');
            if (authInput) authInput.value = '1';
            const btn = document.getElementById('mayaConfirmAuthBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Authorizing Maya...';
            }
            document.getElementById('checkoutForm')?.submit();
        };

        document.addEventListener('DOMContentLoaded', () => {
            const isGuest = <?= $currentUser === null ? 'true' : 'false' ?>;
            const isAdmin = <?= ($currentUser !== null && $currentUser['role'] === 'admin') ? 'true' : 'false' ?>;
            const isRealGateway = <?= $isRealGateway ? 'true' : 'false' ?>;
            const totalFormatted = <?= json_encode(format_peso($totalAmount)) ?>;

            // Search bar toggle in header
            const searchToggle = document.getElementById('chkSearchToggle');
            const searchForm = document.getElementById('chkSearchForm');
            const searchInput = searchForm?.querySelector('input');

            searchToggle?.addEventListener('click', () => {
                if (searchForm?.classList.contains('open') && searchInput?.value.trim() !== '') {
                    searchForm.submit();
                    return;
                }
                const opened = searchForm?.classList.toggle('open');
                if (opened) searchInput?.focus();
            });

            // Card inputs formatting & Luhn check
            const cardNumInput = document.getElementById('cardNumber');
            const cardExpInput = document.getElementById('cardExpiry');
            const cardCvvInput = document.getElementById('cardCvv');
            const badgeVisa = document.getElementById('cardBadgeVisa');
            const badgeMc = document.getElementById('cardBadgeMc');

            // Luhn algorithm in JS
            function checkLuhn(val) {
                let s = 0;
                let alt = false;
                for (let i = val.length - 1; i >= 0; i--) {
                    let d = parseInt(val.charAt(i), 10);
                    if (alt) {
                        d *= 2;
                        if (d > 9) d -= 9;
                    }
                    s += d;
                    alt = !alt;
                }
                return (s % 10) === 0;
            }

            cardNumInput?.addEventListener('input', (e) => {
                let v = e.target.value.replace(/\D+/g, '');
                if (v.length > 16) v = v.slice(0, 16);
                
                // Format in groups of 4
                let formatted = v.match(/.{1,4}/g)?.join(' ') || v;
                e.target.value = formatted;

                // Detect card brand
                if (badgeVisa) badgeVisa.style.display = 'none';
                if (badgeMc) badgeMc.style.display = 'none';

                if (v.startsWith('4')) {
                    if (badgeVisa) badgeVisa.style.display = 'inline-block';
                } else if (/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d{2}|27[01]\d|2720)/.test(v)) {
                    if (badgeMc) badgeMc.style.display = 'inline-block';
                }
            });

            cardExpInput?.addEventListener('input', (e) => {
                let v = e.target.value.replace(/\D+/g, '');
                if (v.length >= 2) {
                    let m = parseInt(v.slice(0, 2), 10);
                    if (m > 12) m = 12;
                    if (m === 0) m = 1;
                    const mm = m < 10 ? '0' + m : '' + m;
                    v = mm + (v.length > 2 ? '/' + v.slice(2, 4) : '/');
                }
                e.target.value = v;
            });

            cardCvvInput?.addEventListener('input', (e) => {
                e.target.value = e.target.value.replace(/\D+/g, '').slice(0, 4);
            });

            // GCash and Maya number formatting
            const gcashInput = document.getElementById('gcashNumber');
            gcashInput?.addEventListener('input', (e) => {
                let v = e.target.value.replace(/\D+/g, '');
                if (v.length > 11) v = v.slice(0, 11);
                e.target.value = v;
            });

            const mayaInput = document.getElementById('mayaNumber');
            mayaInput?.addEventListener('input', (e) => {
                let v = e.target.value.replace(/\D+/g, '');
                if (v.length > 11) v = v.slice(0, 11);
                e.target.value = v;
            });

            // Payment radio change & dynamic button label update
            const paymentRadios = document.querySelectorAll('.js-payment-radio');
            const placeOrderBtn = document.getElementById('placeOrderBtn');

            const updatePaymentUI = () => {
                const selected = document.querySelector('.js-payment-radio:checked');
                const selectedVal = selected ? selected.value : 'Cash on Delivery';

                document.querySelectorAll('.chk-payment-card').forEach(card => {
                    const r = card.querySelector('.js-payment-radio');
                    if (r && r.checked) {
                        card.classList.add('is-selected');
                    } else {
                        card.classList.remove('is-selected');
                    }
                });

                if (placeOrderBtn && !isGuest && !isAdmin) {
                    const textEl = document.getElementById('placeOrderBtnText') || placeOrderBtn.querySelector('span:first-child');
                    if (textEl) {
                        if (selectedVal === 'Credit/Debit Card') {
                            textEl.textContent = 'Pay ' + totalFormatted + ' with Card';
                        } else if (selectedVal === 'GCash') {
                            textEl.textContent = 'Proceed with GCash (' + totalFormatted + ')';
                        } else if (selectedVal === 'Maya') {
                            textEl.textContent = 'Proceed with Maya (' + totalFormatted + ')';
                        } else {
                            textEl.textContent = 'Place Order (COD)';
                        }
                    }
                }
            };

            paymentRadios.forEach(radio => radio.addEventListener('change', updatePaymentUI));
            updatePaymentUI();

            // Client-side Validation Helper
            function validateSelectedPayment(method) {
                let isValid = true;

                // Clear prior errors
                document.querySelectorAll('.chk-subpanel-error').forEach(el => el.classList.remove('visible'));
                document.querySelectorAll('.chk-subpanel-input').forEach(el => el.classList.remove('is-invalid'));

                if (method === 'Credit/Debit Card' && !isRealGateway) {
                    const name = document.getElementById('cardName');
                    const num = document.getElementById('cardNumber');
                    const exp = document.getElementById('cardExpiry');
                    const cvv = document.getElementById('cardCvv');

                    if (!name || name.value.trim().length < 3) {
                        isValid = false;
                        name?.classList.add('is-invalid');
                        document.getElementById('cardNameError')?.classList.add('visible');
                    }

                    const rawNum = (num?.value || '').replace(/\D+/g, '');
                    if (rawNum.length < 13 || rawNum.length > 19 || !checkLuhn(rawNum)) {
                        isValid = false;
                        num?.classList.add('is-invalid');
                        document.getElementById('cardNumberError')?.classList.add('visible');
                    }

                    const rawExp = (exp?.value || '').trim();
                    const expMatch = rawExp.match(/^(0[1-9]|1[0-2])\/([0-9]{2})$/);
                    if (!expMatch) {
                        isValid = false;
                        exp?.classList.add('is-invalid');
                        document.getElementById('cardExpiryError')?.classList.add('visible');
                    } else {
                        const m = parseInt(expMatch[1], 10);
                        const y = 2000 + parseInt(expMatch[2], 10);
                        const now = new Date();
                        const curY = now.getFullYear();
                        const curM = now.getMonth() + 1;
                        if (y < curY || (y === curY && m < curM)) {
                            isValid = false;
                            exp?.classList.add('is-invalid');
                            document.getElementById('cardExpiryError')?.classList.add('visible');
                        }
                    }

                    const rawCvv = (cvv?.value || '').trim();
                    if (!/^\d{3,4}$/.test(rawCvv)) {
                        isValid = false;
                        cvv?.classList.add('is-invalid');
                        document.getElementById('cardCvvError')?.classList.add('visible');
                    }
                } else if (method === 'GCash' && !isRealGateway) {
                    const phone = (gcashInput?.value || '').replace(/\D+/g, '');
                    if (!/^09\d{9}$/.test(phone)) {
                        isValid = false;
                        gcashInput?.classList.add('is-invalid');
                        document.getElementById('gcashNumberError')?.classList.add('visible');
                    }
                } else if (method === 'Maya' && !isRealGateway) {
                    const opt = document.getElementById('mayaOption')?.value || 'mobile';
                    if (opt === 'mobile') {
                        const phone = (mayaInput?.value || '').replace(/\D+/g, '');
                        if (!/^09\d{9}$/.test(phone)) {
                            isValid = false;
                            mayaInput?.classList.add('is-invalid');
                            document.getElementById('mayaNumberError')?.classList.add('visible');
                        }
                    }
                }

                return isValid;
            }

            // Checkout form submit interception
            const checkoutForm = document.getElementById('checkoutForm');
            let isSubmitting = false;

            checkoutForm?.addEventListener('submit', (e) => {
                if (isGuest) {
                    e.preventDefault();
                    window.location.href = 'login.php?auth_required=1&next=checkout.php';
                    return;
                }
                if (isAdmin) {
                    e.preventDefault();
                    alert('Admin accounts cannot place customer orders. Please sign in with a customer account.');
                    return;
                }
                if (isSubmitting) {
                    e.preventDefault();
                    return;
                }

                // Check standard address & customer validation
                if (!checkoutForm.checkValidity()) {
                    return;
                }
                const provVal = (document.getElementById('provinceValue')?.value || '').trim();
                const cityVal = (document.getElementById('cityValue')?.value || '').trim();
                const brgyVal = (document.getElementById('barangayValue')?.value || '').trim();
                if (!provVal || !cityVal || !brgyVal) {
                    alert('Please select your Province, City / Municipality, and Barangay.');
                    e.preventDefault();
                    return;
                }

                const selectedRadio = document.querySelector('.js-payment-radio:checked');
                const selectedMethod = selectedRadio ? selectedRadio.value : 'Cash on Delivery';

                // Validate payment inputs
                if (!validateSelectedPayment(selectedMethod)) {
                    e.preventDefault();
                    return;
                }

                // If COD: allow immediate standard submit
                if (selectedMethod === 'Cash on Delivery' || isRealGateway) {
                    isSubmitting = true;
                    if (placeOrderBtn) {
                        placeOrderBtn.disabled = true;
                        placeOrderBtn.innerHTML = '<span>Processing Order...</span>';
                    }
                    return;
                }

                // Test Mode: Trigger Interactive Simulation Modals
                const cardConfirmed = document.getElementById('cardAuthConfirmed')?.value === '1';
                const gcashConfirmed = document.getElementById('gcashAuthConfirmed')?.value === '1';
                const mayaConfirmed = document.getElementById('mayaAuthConfirmed')?.value === '1';

                if (selectedMethod === 'Credit/Debit Card' && !cardConfirmed) {
                    e.preventDefault();
                    const numVal = (cardNumInput?.value || '').replace(/\D+/g, '');
                    const last4 = numVal.slice(-4) || '0001';
                    const brand = numVal.startsWith('4') ? 'Visa' : 'Mastercard';
                    const holder = document.getElementById('cardName')?.value || 'Cardholder';
                    
                    const modalMasked = document.getElementById('cardModalCardMasked');
                    if (modalMasked) modalMasked.textContent = brand + ' •••• ' + last4;
                    const modalHolder = document.getElementById('cardModalHolderName');
                    if (modalHolder) modalHolder.textContent = holder;

                    openPaymentModal('card3dsModal');
                    return;
                }

                if (selectedMethod === 'GCash' && !gcashConfirmed) {
                    e.preventDefault();
                    const pVal = (gcashInput?.value || '').replace(/\D+/g, '');
                    const maskedP = pVal.length === 11 ? (pVal.slice(0, 4) + ' ••• ••' + pVal.slice(-2)) : pVal;
                    const modalPhone = document.getElementById('gcashModalPhone');
                    if (modalPhone) modalPhone.textContent = maskedP;

                    openPaymentModal('gcashModal');
                    return;
                }

                if (selectedMethod === 'Maya' && !mayaConfirmed) {
                    e.preventDefault();
                    const opt = document.getElementById('mayaOption')?.value || 'mobile';
                    const optLabel = document.getElementById('mayaModalOptionLabel');
                    const optAcc = document.getElementById('mayaModalAccount');

                    if (opt === 'qr') {
                        if (optLabel) optLabel.textContent = 'Maya Dynamic QR';
                        if (optAcc) optAcc.textContent = 'Dynamic QR Scan Verified';
                    } else {
                        const pVal = (mayaInput?.value || '').replace(/\D+/g, '');
                        const maskedP = pVal.length === 11 ? (pVal.slice(0, 4) + ' ••• ••' + pVal.slice(-2)) : pVal;
                        if (optLabel) optLabel.textContent = 'Maya Mobile Account';
                        if (optAcc) optAcc.textContent = maskedP;
                    }

                    openPaymentModal('mayaModal');
                    return;
                }

                isSubmitting = true;
                if (placeOrderBtn) {
                    placeOrderBtn.disabled = true;
                    placeOrderBtn.innerHTML = '<span>Completing Order...</span>';
                }
            });
        });
    </script>
    <script src="assets/js/psgc-address.js?v=1.1"></script>
</body>
</html>
