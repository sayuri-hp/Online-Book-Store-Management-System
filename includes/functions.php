<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function format_peso(float $amount): string
{
    return '₱' . number_format($amount, 2);
}

function truncate_card_title(string $title, int $maxLen = 33): string
{
    if (mb_strlen($title) <= $maxLen) {
        return $title;
    }
    return rtrim(mb_substr($title, 0, $maxLen - 3)) . '...';
}

function get_cart(): array
{
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    return $_SESSION['cart'];
}

function get_cart_count(): int
{
    $total = 0;
    foreach (get_cart() as $qty) {
        $total += (int)$qty;
    }
    return $total;
}

function get_cart_items_detailed(PDO $pdo): array
{
    $cart = get_cart();
    if (empty($cart)) {
        return ['items' => [], 'subtotal' => 0.0, 'count' => 0];
    }

    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT b.*, c.name AS category_name FROM books b JOIN categories c ON b.category_id = c.id WHERE b.id IN ($placeholders)");
    $stmt->execute($ids);
    $rows = $stmt->fetchAll();

    $items = [];
    $subtotal = 0.0;
    $count = 0;
    foreach ($rows as $row) {
        $bookId = (int)$row['id'];
        $qty = max(1, (int)($cart[$bookId] ?? 0));
        $lineTotal = (float)$row['price'] * $qty;
        $subtotal += $lineTotal;
        $count += $qty;
        $row['quantity'] = $qty;
        $row['line_total'] = $lineTotal;
        $items[] = $row;
    }

    return ['items' => $items, 'subtotal' => $subtotal, 'count' => $count];
}

function get_featured_books(PDO $pdo, int $limit = 5): array
{
    $stmt = $pdo->prepare('
        SELECT b.*, c.name AS category_name, c.slug AS category_slug
        FROM books b
        JOIN categories c ON b.category_id = c.id
        WHERE b.is_featured = 1
        ORDER BY b.featured_order ASC, b.id ASC
        LIMIT ?
    ');
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function get_all_categories(PDO $pdo): array
{
    return $pdo->query('
        SELECT c.*, COUNT(b.id) AS book_count
        FROM categories c
        LEFT JOIN books b ON b.category_id = c.id
        GROUP BY c.id
        ORDER BY c.id ASC
    ')->fetchAll();
}

function search_books(PDO $pdo, string $query = '', string $categorySlug = '', string $sort = 'featured'): array
{
    $sql = '
        SELECT b.*, c.name AS category_name, c.slug AS category_slug
        FROM books b
        JOIN categories c ON b.category_id = c.id
        WHERE 1=1
    ';
    $params = [];

    if ($query !== '') {
        $sql .= ' AND (b.title LIKE ? OR b.author LIKE ? OR c.name LIKE ? OR b.isbn LIKE ?)';
        $like = '%' . $query . '%';
        array_push($params, $like, $like, $like, $like);
    }

    if ($categorySlug !== '') {
        $sql .= ' AND c.slug = ?';
        $params[] = $categorySlug;
    }

    switch ($sort) {
        case 'price_asc':
            $sql .= ' ORDER BY b.price ASC';
            break;
        case 'price_desc':
            $sql .= ' ORDER BY b.price DESC';
            break;
        case 'rating':
            $sql .= ' ORDER BY b.rating DESC, b.reviews_count DESC';
            break;
        case 'title':
            $sql .= ' ORDER BY b.title ASC';
            break;
        default:
            $sql .= ' ORDER BY b.is_featured DESC, b.featured_order ASC, b.id ASC';
            break;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_logged_in_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function render_star_rating(float $rating): string
{
    $fullStars = (int)floor($rating);
    $hasHalf = ($rating - $fullStars) >= 0.4;
    $html = '<span class="stars-group" aria-label="Rated ' . h((string)$rating) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        if ($i <= $fullStars) {
            $html .= '<svg class="star-icon star-filled" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.367 2.447a1 1 0 00-.364 1.118l1.286 3.957c.3.921-.755 1.688-1.54 1.118l-3.367-2.447a1 1 0 00-1.176 0l-3.367 2.447c-.784.57-1.838-.197-1.539-1.118l1.286-3.957a1 1 0 00-.364-1.118L2.063 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.286-3.957z"/></svg>';
        } elseif ($hasHalf && $i === $fullStars + 1) {
            $uid = 'halfStar' . uniqid();
            $html .= '<svg class="star-icon" viewBox="0 0 20 20" aria-hidden="true"><defs><linearGradient id="' . $uid . '"><stop offset="70%" stop-color="#f59e0b"/><stop offset="70%" stop-color="#e2e8f0"/></linearGradient></defs><path fill="url(#' . $uid . ')" d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.367 2.447a1 1 0 00-.364 1.118l1.286 3.957c.3.921-.755 1.688-1.54 1.118l-3.367-2.447a1 1 0 00-1.176 0l-3.367 2.447c-.784.57-1.838-.197-1.539-1.118l1.286-3.957a1 1 0 00-.364-1.118L2.063 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.286-3.957z"/></svg>';
        } else {
            $html .= '<svg class="star-icon star-empty" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.367 2.447a1 1 0 00-.364 1.118l1.286 3.957c.3.921-.755 1.688-1.54 1.118l-3.367-2.447a1 1 0 00-1.176 0l-3.367 2.447c-.784.57-1.838-.197-1.539-1.118l1.286-3.957a1 1 0 00-.364-1.118L2.063 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.286-3.957z"/></svg>';
        }
    }
    $html .= '</span>';
    return $html;
}

function add_notification(PDO $pdo, ?int $userId, string $type, string $title, string $message, ?string $link = null): bool
{
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, type, title, message, link, is_read) VALUES (?, ?, ?, ?, ?, 0)');
    return $stmt->execute([$userId, $type, $title, $message, $link]);
}

function record_payment(
    PDO $pdo,
    int $orderId,
    ?int $userId,
    string $method,
    string $ref,
    float $amount,
    string $status = 'Paid',
    ?array $details = null
): int {
    $detailJson = $details ? json_encode($details, JSON_UNESCAPED_SLASHES) : null;
    $stmt = $pdo->prepare('
        INSERT INTO payments (order_id, user_id, payment_method, payment_reference, amount, status, payment_details)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$orderId, $userId, $method, $ref, $amount, $status, $detailJson]);
    return (int)$pdo->lastInsertId();
}

function get_user_wishlist_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM wishlists WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function get_unread_notifications_count(PDO $pdo, ?int $userId): int
{
    if ($userId === null) {
        // Admin notifications: user_id IS NULL
        $stmt = $pdo->query('SELECT COUNT(*) FROM notifications WHERE user_id IS NULL AND is_read = 0');
        return (int)$stmt->fetchColumn();
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE (user_id = ? OR user_id IS NULL) AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function resolve_order_id_from_notif(array $notif, PDO $pdo): int
{
    $link = (string)($notif['link'] ?? '');
    if (preg_match('/(?:view_order_id|order_id)=(\d+)/', $link, $m)) {
        return (int)$m[1];
    }
    $text = ($notif['title'] ?? '') . ' ' . ($notif['message'] ?? '');
    if (preg_match('/(OBS-[0-9A-Za-z\-]+|ORD-[0-9A-Za-z\-]+)/i', $text, $m)) {
        $stmt = $pdo->prepare('SELECT id FROM orders WHERE order_reference = ? LIMIT 1');
        $stmt->execute([$m[1]]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
    }
    return 0;
}

function get_full_order_details(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return null;
    }

    $ref = !empty($order['order_reference']) ? $order['order_reference'] : ('ORD-' . str_pad((string)$order['id'], 6, '0', STR_PAD_LEFT));
    $orderDate = !empty($order['created_at']) ? date('F d, Y', strtotime($order['created_at'])) : 'N/A';
    $orderTime = !empty($order['created_at']) ? date('h:i A', strtotime($order['created_at'])) : 'N/A';
    $rawStatus = (string)($order['status'] ?? 'Pending');

    // Customer Information
    $customerName = (string)($order['customer_name'] ?? 'Guest Customer');
    $customerEmail = (string)($order['customer_email'] ?? 'N/A');
    $contactNumber = (string)($order['contact_number'] ?? 'N/A');

    $street = trim((string)($order['shipping_address'] ?? ''));
    $brgy = trim((string)($order['barangay'] ?? ''));
    $city = trim((string)($order['city'] ?? ''));
    $prov = trim((string)($order['province'] ?? ''));

    $parts = [];
    if ($street !== '') $parts[] = $street;
    if ($brgy !== '' && !str_contains($street, $brgy)) $parts[] = $brgy;
    if ($city !== '' && !str_contains($street, $city)) $parts[] = $city;
    if ($prov !== '' && !str_contains($street, $prov)) $parts[] = $prov;
    $completeAddress = !empty($parts) ? implode(', ', $parts) : ($street ?: 'Standard Shipping Address');

    // Order Items
    $itemsStmt = $pdo->prepare('
        SELECT oi.*, b.title, b.author, b.cover_image, b.price as catalog_price
        FROM order_items oi
        LEFT JOIN books b ON b.id = oi.book_id
        WHERE oi.order_id = ?
        ORDER BY oi.id ASC
    ');
    $itemsStmt->execute([$orderId]);
    $rawItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    $calculatedSubtotal = 0.0;
    foreach ($rawItems as $it) {
        $qty = (int)$it['quantity'];
        $unitPrice = (float)$it['unit_price'];
        $subtotal = $qty * $unitPrice;
        $calculatedSubtotal += $subtotal;
        $items[] = [
            'id' => (int)$it['id'],
            'book_id' => (int)$it['book_id'],
            'title' => (string)($it['title'] ?? ('Book #' . $it['book_id'])),
            'author' => (string)($it['author'] ?? ''),
            'cover_image' => !empty($it['cover_image']) ? $it['cover_image'] : 'assets/images/covers/deep-work.svg',
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'formatted_unit_price' => format_peso($unitPrice),
            'subtotal' => $subtotal,
            'formatted_subtotal' => format_peso($subtotal),
        ];
    }

    // Payment Information
    $payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
    $payStmt->execute([$orderId]);
    $payRow = $payStmt->fetch(PDO::FETCH_ASSOC);

    $paymentMethod = $payRow['payment_method'] ?? $order['payment_method'] ?? 'Cash on Delivery';
    $paymentRef = $payRow['payment_reference'] ?? $order['payment_reference'] ?? '';
    if (empty($paymentRef)) {
        $paymentRef = 'COD-' . $ref;
    }
    $paymentAmount = (float)($payRow['amount'] ?? $order['total_amount'] ?? 0);
    $paymentStatus = (string)($payRow['status'] ?? $order['payment_status'] ?? 'Unpaid');
    $paymentDateRaw = !empty($payRow['created_at']) ? $payRow['created_at'] : (!empty($order['payment_paid_at']) ? $order['payment_paid_at'] : $order['created_at']);
    $paymentDate = !empty($paymentDateRaw) ? date('M d, Y h:i A', strtotime($paymentDateRaw)) : 'N/A';

    $paymentDetailsRaw = $payRow['payment_details'] ?? $order['payment_details'] ?? null;
    $paymentDetails = [];
    if (!empty($paymentDetailsRaw)) {
        $paymentDetails = is_string($paymentDetailsRaw) ? json_decode($paymentDetailsRaw, true) : $paymentDetailsRaw;
    }

    // Order Summary
    $subtotal = (float)($order['subtotal'] > 0 ? $order['subtotal'] : $calculatedSubtotal);
    $shippingFee = (float)($order['shipping_fee'] ?? 50.0);
    $grandTotal = (float)($order['total_amount'] > 0 ? $order['total_amount'] : ($subtotal + $shippingFee));
    $discount = 0.0;

    return [
        'order' => [
            'id' => (int)$order['id'],
            'reference' => $ref,
            'date' => $orderDate,
            'time' => $orderTime,
            'status' => $rawStatus,
            'raw_created_at' => $order['created_at'],
        ],
        'customer' => [
            'name' => $customerName,
            'email' => $customerEmail,
            'contact' => $contactNumber,
            'address' => $completeAddress,
        ],
        'items' => $items,
        'payment' => [
            'method' => $paymentMethod,
            'reference' => $paymentRef,
            'amount' => $paymentAmount,
            'formatted_amount' => format_peso($paymentAmount),
            'status' => $paymentStatus,
            'transaction_date' => $paymentDate,
            'details' => $paymentDetails,
        ],
        'summary' => [
            'subtotal' => $subtotal,
            'formatted_subtotal' => format_peso($subtotal),
            'shipping_fee' => $shippingFee,
            'formatted_shipping_fee' => format_peso($shippingFee),
            'discount' => $discount,
            'formatted_discount' => format_peso($discount),
            'grand_total' => $grandTotal,
            'formatted_grand_total' => format_peso($grandTotal),
        ],
    ];
}

