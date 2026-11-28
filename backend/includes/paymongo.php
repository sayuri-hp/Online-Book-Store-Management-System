<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/**
 * PayMongo API helper library for Online Books Store Management System.
 * Supports Checkout Sessions (GCash, Maya, Cards), Payment Verification,
 * and Webhook handling in both Test and Live modes.
 */

if (!defined('PAYMONGO_API_BASE_URL')) {
    define('PAYMONGO_API_BASE_URL', 'https://api.paymongo.com/v1');
}

/**
 * Check if the active PayMongo configuration is in Test Mode.
 */
function paymongo_is_test_mode(): bool
{
    return str_starts_with(PAYMONGO_SECRET_KEY, 'sk_test_') || PAYMONGO_ENVIRONMENT === 'test';
}

/**
 * Low-level HTTP client for PayMongo API using cURL.
 *
 * @param string $endpoint API path relative to /v1 (e.g. '/checkout_sessions')
 * @param string $method HTTP method (GET, POST, etc.)
 * @param array|null $payload Optional JSON-serializable request body
 * @return array ['ok' => bool, 'status' => int, 'data' => ?array, 'error' => ?string]
 */
function paymongo_request(string $endpoint, string $method = 'GET', ?array $payload = null): array
{
    if (!is_online_payment_configured()) {
        return [
            'ok' => false,
            'status' => 0,
            'data' => null,
            'error' => 'PayMongo Secret Key is not configured in includes/config.php or .env file.',
        ];
    }

    $url = PAYMONGO_API_BASE_URL . '/' . ltrim($endpoint, '/');
    $ch = curl_init($url);

    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'Authorization: Basic ' . base64_encode(PAYMONGO_SECRET_KEY . ':'),
    ];

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $method = strtoupper($method);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_SLASHES));
        }
    } elseif ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_SLASHES));
        }
    }

    $rawResponse = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($rawResponse === false) {
        return [
            'ok' => false,
            'status' => $httpCode,
            'data' => null,
            'error' => 'cURL error connecting to PayMongo: ' . $curlError,
        ];
    }

    $decoded = json_decode($rawResponse, true);
    if ($httpCode >= 200 && $httpCode < 300) {
        return [
            'ok' => true,
            'status' => $httpCode,
            'data' => $decoded,
            'error' => null,
        ];
    }

    // Extract error description from PayMongo error structure
    $errorMessage = 'PayMongo request failed with HTTP status ' . $httpCode . '.';
    if (is_array($decoded) && !empty($decoded['errors']) && is_array($decoded['errors'])) {
        $firstErr = $decoded['errors'][0];
        $detail = $firstErr['detail'] ?? ($firstErr['code'] ?? 'Unknown error');
        $errorMessage = 'PayMongo: ' . $detail;
    }

    return [
        'ok' => false,
        'status' => $httpCode,
        'data' => $decoded,
        'error' => $errorMessage,
    ];
}

/**
 * Create a PayMongo Hosted Checkout Session for an order.
 * Enables GCash, Maya, Card, Direct Online Banking, and BillEase.
 *
 * @param array $order Order record details from checkout
 * @param array $items Array of cart items (title, quantity, price, cover_image)
 * @param float $shippingFee Shipping fee in PHP
 * @param string $successUrl Return URL after successful payment
 * @param string $cancelUrl Return URL if customer cancels payment
 * @param string $selectedMethod Payment method to be pre-selected (e.g., 'gcash', 'paymaya')
 * @return array ['ok' => bool, 'checkout_url' => ?string, 'session_id' => ?string, 'error' => ?string]
 */
function paymongo_create_checkout_session(
    array $order,
    array $items,
    float $shippingFee,
    string $successUrl,
    string $cancelUrl,
    string $selectedMethod = ''
): array {
    $lineItems = [];

    foreach ($items as $item) {
        $unitAmountCentavos = (int)round(((float)$item['unit_price']) * 100);
        $lineItem = [
            'name' => mb_substr((string)$item['title'], 0, 100),
            'quantity' => max(1, (int)$item['quantity']),
            'amount' => $unitAmountCentavos,
            'currency' => 'PHP',
        ];

        // Only attach image if it is an absolute HTTP/HTTPS URL
        $cover = (string)($item['cover_image'] ?? '');
        if (str_starts_with($cover, 'http://') || str_starts_with($cover, 'https://')) {
            $lineItem['images'] = [$cover];
        }

        $lineItems[] = $lineItem;
    }

    if ($shippingFee > 0) {
        $lineItems[] = [
            'name' => 'Standard Shipping Fee',
            'quantity' => 1,
            'amount' => (int)round($shippingFee * 100),
            'currency' => 'PHP',
        ];
    }

    // Normalize phone number for billing
    $cleanPhone = preg_replace('/[^\d+]/', '', (string)$order['contact_number']) ?? '';
    if (str_starts_with($cleanPhone, '0')) {
        $cleanPhone = '+63' . substr($cleanPhone, 1);
    } elseif (!str_starts_with($cleanPhone, '+') && strlen($cleanPhone) === 10) {
        $cleanPhone = '+63' . $cleanPhone;
    }

    $billing = [
        'name' => (string)$order['customer_name'],
        'email' => (string)$order['customer_email'],
        'phone' => $cleanPhone !== '' ? $cleanPhone : '+639170000000',
        'address' => [
            'line1' => mb_substr((string)($order['shipping_address'] ?? 'Philippines'), 0, 100),
            'city' => mb_substr((string)($order['city'] ?? 'Metro Manila'), 0, 50),
            'state' => mb_substr((string)($order['province'] ?? 'Metro Manila'), 0, 50),
            'country' => 'PH',
            'postal_code' => '1000',
        ],
    ];

    $paymentMethodTypes = match ($selectedMethod) {
        'GCash' => ['gcash'],
        'Maya' => ['paymaya'],
        'Credit/Debit Card' => ['card'],
        default => ['gcash', 'paymaya', 'card'],
    };

    $payload = [
        'data' => [
            'attributes' => [
                'billing' => $billing,
                'send_email_receipt' => true,
                'show_description' => true,
                'show_line_items' => true,
                'description' => 'Online Books Store - Order Ref #' . $order['order_reference'],
                'line_items' => $lineItems,
                'payment_method_types' => $paymentMethodTypes,
                'reference_number' => (string)$order['order_reference'],
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ],
        ],
    ];

    $res = paymongo_request('/checkout_sessions', 'POST', $payload);

    if (!$res['ok']) {
        return [
            'ok' => false,
            'checkout_url' => null,
            'session_id' => null,
            'error' => $res['error'] ?? 'Could not initialize PayMongo Checkout session.',
        ];
    }

    $sessionData = $res['data']['data'] ?? [];
    $sessionId = $sessionData['id'] ?? null;
    $checkoutUrl = $sessionData['attributes']['checkout_url'] ?? null;

    if (!$sessionId || !$checkoutUrl) {
        return [
            'ok' => false,
            'checkout_url' => null,
            'session_id' => null,
            'error' => 'PayMongo did not return a valid checkout URL or session ID.',
        ];
    }

    return [
        'ok' => true,
        'checkout_url' => $checkoutUrl,
        'session_id' => $sessionId,
        'data' => $sessionData,
        'error' => null,
    ];
}

/**
 * Retrieve a PayMongo Checkout Session by its ID.
 */
function paymongo_get_checkout_session(string $sessionId): array
{
    return paymongo_request('/checkout_sessions/' . urlencode($sessionId), 'GET');
}

/**
 * Retrieve a PayMongo Payment by its ID.
 */
function paymongo_get_payment(string $paymentId): array
{
    return paymongo_request('/payments/' . urlencode($paymentId), 'GET');
}

/**
 * Verify Webhook Signature sent in the 'Paymongo-Signature' HTTP header.
 */
function paymongo_verify_webhook_signature(string $payload, string $signatureHeader, string $webhookSecret): bool
{
    if ($webhookSecret === '' || $signatureHeader === '') {
        return false;
    }

    // Format: t=TIMESTAMP,te=TEST_SIGNATURE,li=LIVE_SIGNATURE
    $parts = explode(',', $signatureHeader);
    $timestamp = null;
    $signatures = [];

    foreach ($parts as $part) {
        $sub = explode('=', trim($part), 2);
        if (count($sub) === 2) {
            $k = trim($sub[0]);
            $v = trim($sub[1]);
            if ($k === 't') {
                $timestamp = $v;
            } else {
                $signatures[$k] = $v;
            }
        }
    }

    if (!$timestamp) {
        return false;
    }

    $signedPayload = $timestamp . '.' . $payload;
    $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);

    // Check test signature or live signature depending on mode
    $checkKey = paymongo_is_test_mode() ? 'te' : 'li';
    if (isset($signatures[$checkKey]) && hash_equals($expectedSignature, $signatures[$checkKey])) {
        return true;
    }

    // Fallback: check either te or li if matching
    foreach ($signatures as $sig) {
        if (hash_equals($expectedSignature, $sig)) {
            return true;
        }
    }

    return false;
}

/**
 * Update the order in MySQL or SQLite database to status 'Processing' / 'Paid'.
 */
function paymongo_mark_order_paid(
    PDO $pdo,
    string $orderReference,
    string $paymentReference,
    string $paymentMethodType,
    ?array $details = null
): bool {
    $detailJson = $details ? json_encode($details, JSON_UNESCAPED_SLASHES) : null;
    $methodLabel = 'Online Payment (' . strtoupper($paymentMethodType) . ')';

    $stmt = $pdo->prepare('
        UPDATE orders
        SET payment_status = \'Paid\',
            payment_reference = ?,
            payment_paid_at = CURRENT_TIMESTAMP,
            payment_method = ?,
            payment_details = ?,
            status = CASE WHEN status = \'Pending\' THEN \'Processing\' ELSE status END
        WHERE order_reference = ?
    ');

    $updated = $stmt->execute([
        $paymentReference,
        $methodLabel,
        $detailJson,
        $orderReference,
    ]);

    if (!$updated) {
        return false;
    }

    $orderStmt = $pdo->prepare('SELECT id, user_id, total_amount FROM orders WHERE order_reference = ? LIMIT 1');
    $orderStmt->execute([$orderReference]);
    $order = $orderStmt->fetch();

    if (!$order) {
        return false;
    }

    $existsStmt = $pdo->prepare('SELECT id FROM payments WHERE payment_reference = ? LIMIT 1');
    $existsStmt->execute([$paymentReference]);
    if (!$existsStmt->fetch()) {
        $paymentStmt = $pdo->prepare('INSERT INTO payments (order_id, user_id, payment_method, payment_reference, amount, status, payment_details) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $paymentStmt->execute([
            (int)$order['id'],
            isset($order['user_id']) ? (int)$order['user_id'] : null,
            $methodLabel,
            $paymentReference,
            (float)$order['total_amount'],
            'Paid',
            $detailJson,
        ]);
    }

    return true;
}
