<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    echo json_encode([
        'ok' => true,
        'cart' => get_cart_items_detailed($pdo),
    ]);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '{}', true);
if (!is_array($payload) || empty($payload)) {
    $payload = $_POST;
}

$action = (string)($payload['action'] ?? 'add');
$bookId = (int)($payload['book_id'] ?? 0);
$quantity = max(1, (int)($payload['quantity'] ?? 1));

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($action === 'add' && $bookId > 0) {
    $stmt = $pdo->prepare('SELECT id, title, stock FROM books WHERE id = ?');
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();
    if (!$book) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Book not found.']);
        exit;
    }

    $current = (int)($_SESSION['cart'][$bookId] ?? 0);
    $newQty = min((int)$book['stock'], $current + $quantity);
    $_SESSION['cart'][$bookId] = max(1, $newQty);

    echo json_encode([
        'ok' => true,
        'message' => $book['title'] . ' added to your cart.',
        'cart' => get_cart_items_detailed($pdo),
    ]);
    exit;
}

if ($action === 'update' && $bookId > 0) {
    $qty = (int)($payload['quantity'] ?? 1);
    if ($qty <= 0) {
        unset($_SESSION['cart'][$bookId]);
    } else {
        $stmt = $pdo->prepare('SELECT stock FROM books WHERE id = ?');
        $stmt->execute([$bookId]);
        $stock = (int)($stmt->fetchColumn() ?: 99);
        $_SESSION['cart'][$bookId] = min($stock, $qty);
    }
    echo json_encode([
        'ok' => true,
        'cart' => get_cart_items_detailed($pdo),
    ]);
    exit;
}

if ($action === 'remove' && $bookId > 0) {
    unset($_SESSION['cart'][$bookId]);
    echo json_encode([
        'ok' => true,
        'cart' => get_cart_items_detailed($pdo),
    ]);
    exit;
}

if ($action === 'clear') {
    $_SESSION['cart'] = [];
    echo json_encode([
        'ok' => true,
        'cart' => get_cart_items_detailed($pdo),
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'message' => 'Invalid cart action.']);
