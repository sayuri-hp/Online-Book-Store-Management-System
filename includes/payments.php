<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/paymongo.php';

/**
 * Payment processing and validation library for Online Book Store.
 * Supports:
 * - Credit / Debit Card (Visa, Mastercard) with Luhn algorithm and 3DS verification
 * - GCash (Philippine e-wallet with mobile verification and reference tracking)
 * - Maya (Maya account & Maya QR dynamic payment simulation)
 * - Cash on Delivery (COD)
 *
 * Secure Architecture:
 * - Never stores card CVV or full raw card numbers in the database.
 * - Enforces server-side amount calculation and idempotency.
 * - Integrates PayMongo live/test gateway when valid keys are configured.
 * - Provides a fully labeled and functional Test / Simulated Mode when keys are unconfigured.
 */

/**
 * Check if a genuine PayMongo API Secret Key is configured and ready for live/test API calls.
 */
function is_real_gateway_configured(): bool
{
    $key = PAYMONGO_SECRET_KEY;
    if ($key === '' || $key === 'sk_test_YOUR_PAYMONGO_SECRET_KEY_HERE' || $key === 'sk_live_YOUR_PAYMONGO_SECRET_KEY_HERE') {
        return false;
    }
    return str_starts_with($key, 'sk_test_') || str_starts_with($key, 'sk_live_');
}

/**
 * Standard Luhn checksum algorithm for card number validation.
 */
function validate_luhn_checksum(string $digits): bool
{
    if (!ctype_digit($digits) || strlen($digits) < 13 || strlen($digits) > 19) {
        return false;
    }

    $sum = 0;
    $alt = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $n = (int)$digits[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
        $alt = !$alt;
    }
    return ($sum % 10) === 0;
}

/**
 * Detect card brand: Visa, Mastercard, or generic Credit/Debit Card.
 */
function detect_card_brand(string $cleanNumber): string
{
    if (str_starts_with($cleanNumber, '4')) {
        return 'Visa';
    }
    $firstTwo = (int)substr($cleanNumber, 0, 2);
    $firstFour = (int)substr($cleanNumber, 0, 4);
    if (($firstTwo >= 51 && $firstTwo <= 55) || ($firstFour >= 2221 && $firstFour <= 2720)) {
        return 'Mastercard';
    }
    return 'Credit / Debit Card';
}

/**
 * Mask card number securely for receipt and database audit logs.
 * Example: 4111 1111 1111 1111 -> •••• •••• •••• 1111
 */
function mask_card_number(string $cleanNumber): string
{
    $last4 = substr($cleanNumber, -4);
    return '•••• •••• •••• ' . $last4;
}

/**
 * Validate Credit / Debit Card inputs on server side.
 * Never logs or stores CVV.
 *
 * @return array ['ok' => bool, 'error' => ?string, 'brand' => string, 'masked' => string, 'last4' => string, 'holder' => string]
 */
function validate_card_input(string $name, string $number, string $expiry, string $cvv): array
{
    $name = trim($name);
    if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
        return ['ok' => false, 'error' => 'Please enter the Cardholder Name as shown on the card (3-100 characters).', 'brand' => '', 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    $cleanNumber = preg_replace('/\D+/', '', $number) ?? '';
    if (strlen($cleanNumber) < 13 || strlen($cleanNumber) > 19) {
        return ['ok' => false, 'error' => 'Please enter a valid card number (13 to 19 digits).', 'brand' => '', 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    if (!validate_luhn_checksum($cleanNumber)) {
        return ['ok' => false, 'error' => 'Invalid card number checksum. Please check the card number and try again.', 'brand' => '', 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    $brand = detect_card_brand($cleanNumber);
    if ($brand !== 'Visa' && $brand !== 'Mastercard') {
        return ['ok' => false, 'error' => 'Only Visa and Mastercard cards are supported at this time.', 'brand' => $brand, 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    $cleanExpiry = trim($expiry);
    if (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2}|[0-9]{4})$/', $cleanExpiry, $expMatch)) {
        return ['ok' => false, 'error' => 'Please enter a valid card expiration date in MM/YY format (e.g. 12/28).', 'brand' => $brand, 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    $month = (int)$expMatch[1];
    $yearRaw = (int)$expMatch[2];
    $year = $yearRaw < 100 ? (2000 + $yearRaw) : $yearRaw;
    $currentYear = (int)date('Y');
    $currentMonth = (int)date('n');

    if ($year < $currentYear || ($year === $currentYear && $month < $currentMonth)) {
        return ['ok' => false, 'error' => 'Card has expired. Please use a card with a future expiration date.', 'brand' => $brand, 'masked' => '', 'last4' => '', 'holder' => ''];
    }
    if ($year > $currentYear + 20) {
        return ['ok' => false, 'error' => 'Card expiration year is too far in the future.', 'brand' => $brand, 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    $cleanCvv = trim($cvv);
    if (!preg_match('/^[0-9]{3,4}$/', $cleanCvv)) {
        return ['ok' => false, 'error' => 'Please enter a valid 3 or 4-digit CVV / CVC security code.', 'brand' => $brand, 'masked' => '', 'last4' => '', 'holder' => ''];
    }

    $masked = mask_card_number($cleanNumber);
    $last4 = substr($cleanNumber, -4);

    return [
        'ok' => true,
        'error' => null,
        'brand' => $brand,
        'masked' => $masked,
        'last4' => $last4,
        'holder' => $name,
    ];
}

/**
 * Validate GCash mobile number input.
 * Normalizes to standard 11-digit Philippine mobile format (09XXXXXXXXX).
 *
 * @return array ['ok' => bool, 'error' => ?string, 'phone' => string, 'masked' => string]
 */
function validate_gcash_input(string $mobileNumber): array
{
    $clean = preg_replace('/\D+/', '', $mobileNumber) ?? '';
    if (str_starts_with($clean, '63') && strlen($clean) === 12) {
        $clean = '0' . substr($clean, 2);
    }
    if (!str_starts_with($clean, '09') || strlen($clean) !== 11) {
        return [
            'ok' => false,
            'error' => 'Please enter a valid 11-digit GCash mobile number (e.g. 0917 123 4567).',
            'phone' => '',
            'masked' => '',
        ];
    }

    $masked = substr($clean, 0, 4) . ' ••• ••' . substr($clean, -2);
    return [
        'ok' => true,
        'error' => null,
        'phone' => $clean,
        'masked' => $masked,
    ];
}

/**
 * Validate Maya payment input (Mobile Number or Dynamic QR).
 *
 * @return array ['ok' => bool, 'error' => ?string, 'option' => string, 'account' => string, 'masked' => string]
 */
function validate_maya_input(string $option, string $mobileNumber = ''): array
{
    $option = in_array($option, ['mobile', 'qr'], true) ? $option : 'mobile';

    if ($option === 'qr') {
        return [
            'ok' => true,
            'error' => null,
            'option' => 'qr',
            'account' => 'Maya Dynamic QR',
            'masked' => 'Maya Dynamic QR Code Scan',
        ];
    }

    $clean = preg_replace('/\D+/', '', $mobileNumber) ?? '';
    if (str_starts_with($clean, '63') && strlen($clean) === 12) {
        $clean = '0' . substr($clean, 2);
    }
    if (!str_starts_with($clean, '09') || strlen($clean) !== 11) {
        return [
            'ok' => false,
            'error' => 'Please enter a valid 11-digit Maya registered mobile number (e.g. 0918 123 4567).',
            'option' => 'mobile',
            'account' => '',
            'masked' => '',
        ];
    }

    $masked = substr($clean, 0, 4) . ' ••• ••' . substr($clean, -2);
    return [
        'ok' => true,
        'error' => null,
        'option' => 'mobile',
        'account' => $clean,
        'masked' => $masked,
    ];
}

/**
 * Generate a unique, professional payment reference code.
 */
function generate_payment_reference(string $method, string $orderRef): string
{
    $prefix = match ($method) {
        'Credit/Debit Card' => 'CARD',
        'GCash' => 'GCASH',
        'Maya' => 'MAYA',
        default => 'COD',
    };
    $rand = strtoupper(bin2hex(random_bytes(2)));
    return $prefix . '-TEST-' . substr(preg_replace('/[^0-9A-Z]/', '', $orderRef), -8) . '-' . $rand;
}

/**
 * Save or update payment transaction record in existing database schema.
 * Supports statuses: 'Pending', 'Processing', 'Paid', 'Failed', 'Cancelled'.
 */
function record_payment_status(
    PDO $pdo,
    int $orderId,
    ?int $userId,
    string $method,
    string $reference,
    float $amount,
    string $paymentStatus = 'Paid',
    string $orderStatus = 'Processing',
    ?array $details = null
): int {
    $detailJson = $details ? json_encode($details, JSON_UNESCAPED_SLASHES) : null;

    // Update order row
    $paidAtSql = ($paymentStatus === 'Paid') ? 'CURRENT_TIMESTAMP' : 'NULL';
    $orderUpd = $pdo->prepare("
        UPDATE orders
        SET payment_method = ?,
            payment_status = ?,
            payment_reference = ?,
            payment_paid_at = " . ($paymentStatus === 'Paid' ? 'CURRENT_TIMESTAMP' : 'payment_paid_at') . ",
            payment_details = ?,
            status = ?
        WHERE id = ?
    ");
    $orderUpd->execute([
        $method,
        $paymentStatus,
        $reference,
        $detailJson,
        $orderStatus,
        $orderId,
    ]);

    // Check if a payment record already exists for this order & reference
    $chk = $pdo->prepare('SELECT id FROM payments WHERE order_id = ? AND payment_reference = ? LIMIT 1');
    $chk->execute([$orderId, $reference]);
    $existing = $chk->fetch();

    if ($existing) {
        $payId = (int)$existing['id'];
        $updPay = $pdo->prepare('UPDATE payments SET status = ?, amount = ?, payment_details = ? WHERE id = ?');
        $updPay->execute([$paymentStatus, $amount, $detailJson, $payId]);
        return $payId;
    }

    // Insert new payment record
    $ins = $pdo->prepare('
        INSERT INTO payments (order_id, user_id, payment_method, payment_reference, amount, status, payment_details)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $ins->execute([
        $orderId,
        $userId,
        $method,
        $reference,
        $amount,
        $paymentStatus,
        $detailJson,
    ]);
    return (int)$pdo->lastInsertId();
}
