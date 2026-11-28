<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/paymongo.php';

$pdo = get_db();
restore_remembered_session($pdo);

$sessionId = trim((string)($_GET['session_id'] ?? ''));
$orderRef = trim((string)($_GET['ref'] ?? ''));

if ($sessionId === '' || $orderRef === '') {
    header('Location: checkout.php?payment_error=' . urlencode('Missing payment session or reference number.'));
    exit;
}

// Fetch the order from the database
$stmt = $pdo->prepare('SELECT * FROM orders WHERE order_reference = ? LIMIT 1');
$stmt->execute([$orderRef]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: checkout.php?payment_error=' . urlencode('Order not found for reference: ' . $orderRef));
    exit;
}

// If order is already paid, redirect straight to confirmation receipt
if (($order['payment_status'] ?? '') === 'Paid') {
    $_SESSION['cart'] = [];
    header('Location: checkout.php?confirmed=1&ref=' . urlencode($orderRef) . '&paid=1');
    exit;
}

// Query PayMongo API for Checkout Session status
$sessionRes = paymongo_get_checkout_session($sessionId);

if (!$sessionRes['ok'] || empty($sessionRes['data']['data'])) {
    $err = $sessionRes['error'] ?? 'Could not verify payment session with PayMongo.';
    header('Location: checkout.php?payment_error=' . urlencode($err) . '&ref=' . urlencode($orderRef));
    exit;
}

$attributes = $sessionRes['data']['data']['attributes'] ?? [];
$payments = $attributes['payments'] ?? [];
$isPaid = false;
$paymentId = null;
$paymentMethodType = 'online';
$paymentDetails = [];

// Check if any payment attached to this session is successfully paid
foreach ($payments as $p) {
    $pAttr = $p['attributes'] ?? [];
    if (($pAttr['status'] ?? '') === 'paid') {
        $isPaid = true;
        $paymentId = (string)($p['id'] ?? $sessionId);
        $paymentMethodType = (string)($pAttr['source']['type'] ?? ($attributes['payment_method_used'] ?? 'online'));
        $paymentDetails = [
            'payment_id' => $paymentId,
            'amount' => ((float)($pAttr['amount'] ?? 0)) / 100,
            'currency' => $pAttr['currency'] ?? 'PHP',
            'fee' => ((float)($pAttr['fee'] ?? 0)) / 100,
            'net_amount' => ((float)($pAttr['net_amount'] ?? 0)) / 100,
            'source' => $pAttr['source'] ?? [],
            'verified_at' => date('Y-m-d H:i:s'),
        ];
        break;
    }
}

// Fallback check on payment_intent status if payments array was delayed
if (!$isPaid && isset($attributes['payment_intent']['attributes']['status'])) {
    $piStatus = $attributes['payment_intent']['attributes']['status'];
    if ($piStatus === 'succeeded') {
        $isPaid = true;
        $paymentId = (string)($attributes['payment_intent']['id'] ?? $sessionId);
        $paymentMethodType = (string)($attributes['payment_method_used'] ?? 'online');
        $paymentDetails = [
            'payment_intent_id' => $paymentId,
            'verified_at' => date('Y-m-d H:i:s'),
        ];
    }
}

if ($isPaid) {
    // Mark order as paid in MySQL/SQLite
    paymongo_mark_order_paid($pdo, $orderRef, $paymentId ?: $sessionId, $paymentMethodType, $paymentDetails);

    // Clear cart and prepare receipt session
    $_SESSION['cart'] = [];
    unset($_SESSION['checkout_token']);

    // Fetch verified order items
    $itemStmt = $pdo->prepare('
        SELECT oi.*, b.title, b.cover_image
        FROM order_items oi
        JOIN books b ON b.id = oi.book_id
        WHERE oi.order_id = ?
    ');
    $itemStmt->execute([(int)$order['id']]);
    $items = $itemStmt->fetchAll();

    $_SESSION['last_order_receipt'] = [
        'order_id' => (int)$order['id'],
        'order_reference' => $orderRef,
        'customer_name' => (string)$order['customer_name'],
        'customer_email' => (string)$order['customer_email'],
        'contact_number' => (string)$order['contact_number'],
        'shipping_address' => (string)$order['shipping_address'],
        'barangay' => (string)($order['barangay'] ?? ''),
        'city' => (string)($order['city'] ?? ''),
        'province' => (string)($order['province'] ?? ''),
        'items' => array_map(function ($it) {
            return [
                'id' => (int)$it['book_id'],
                'title' => (string)$it['title'],
                'cover_image' => (string)$it['cover_image'],
                'quantity' => (int)$it['quantity'],
                'unit_price' => (float)$it['unit_price'],
                'line_total' => ((float)$it['unit_price']) * ((int)$it['quantity']),
            ];
        }, $items),
        'subtotal' => (float)$order['subtotal'],
        'shipping_fee' => (float)$order['shipping_fee'],
        'total_amount' => (float)$order['total_amount'],
        'payment_method' => 'Online Payment (' . strtoupper($paymentMethodType) . ')',
        'payment_status' => 'Paid',
        'payment_reference' => $paymentId ?: $sessionId,
        'status' => 'Processing',
        'created_at' => (string)$order['created_at'],
    ];

    header('Location: checkout.php?confirmed=1&ref=' . urlencode($orderRef) . '&paid=1');
    exit;
}

// If payment was not completed
header('Location: checkout.php?payment_cancelled=1&ref=' . urlencode($orderRef));
exit;
