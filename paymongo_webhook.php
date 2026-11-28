<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/paymongo.php';

$pdo = get_db();

// Only accept POST requests
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$rawPayload = file_get_contents('php://input');
if ($rawPayload === false || trim($rawPayload) === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Empty webhook payload']);
    exit;
}

// Verify webhook signature if secret is configured
$signatureHeader = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';
// Only process signed webhook events. Missing signing secret is a configuration issue, not an unsafe fallback.
if (PAYMONGO_WEBHOOK_SECRET === '') {
    http_response_code(503);
    echo json_encode(['error' => 'Payment webhook verification is not configured']);
    exit;
}
if (PAYMONGO_WEBHOOK_SECRET !== '') {
    if (!paymongo_verify_webhook_signature($rawPayload, $signatureHeader, PAYMONGO_WEBHOOK_SECRET)) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid webhook signature']);
        exit;
    }
}

$event = json_decode($rawPayload, true);
if (!is_array($event) || empty($event['data']['attributes']['type'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid event structure']);
    exit;
}

$eventType = (string)($event['data']['attributes']['type'] ?? '');
$eventData = $event['data']['attributes']['data'] ?? [];

$orderRef = null;
$paymentReference = null;
$paymentMethodType = 'online';
$details = [
    'event_id' => $event['data']['id'] ?? null,
    'event_type' => $eventType,
    'received_at' => date('Y-m-d H:i:s'),
];

if ($eventType === 'checkout_session.payment.paid') {
    // Checkout session payment paid event
    $attributes = $eventData['attributes'] ?? [];
    $orderRef = (string)($attributes['reference_number'] ?? '');
    $payments = $attributes['payments'] ?? [];
    if (!empty($payments)) {
        $p = $payments[0]['attributes'] ?? [];
        $paymentReference = (string)($payments[0]['id'] ?? ($eventData['id'] ?? ''));
        $paymentMethodType = (string)($p['source']['type'] ?? ($attributes['payment_method_used'] ?? 'online'));
        $details['payment_id'] = $paymentReference;
        $details['amount'] = ((float)($p['amount'] ?? 0)) / 100;
        $details['source'] = $p['source'] ?? [];
    } else {
        $paymentReference = (string)($eventData['id'] ?? '');
    }
} elseif ($eventType === 'payment.paid') {
    // Direct payment.paid event
    $attributes = $eventData['attributes'] ?? [];
    $paymentReference = (string)($eventData['id'] ?? '');
    $paymentMethodType = (string)($attributes['source']['type'] ?? 'online');
    $orderRef = (string)($attributes['description'] ?? '');
    // Attempt to extract order reference from description if present
    if (preg_match('/(OBS-[0-9A-Z\-]+)/', $orderRef, $matches)) {
        $orderRef = $matches[1];
    }
    $details['amount'] = ((float)($attributes['amount'] ?? 0)) / 100;
    $details['source'] = $attributes['source'] ?? [];
}

if ($orderRef && $paymentReference) {
    paymongo_mark_order_paid($pdo, $orderRef, $paymentReference, $paymentMethodType, $details);
}

http_response_code(200);
echo json_encode([
    'status' => 'success',
    'message' => 'Webhook received and processed',
    'order_reference' => $orderRef,
]);
