<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add' || $action === 'add_to_cart') {
        $bookId = (int)($_POST['book_id'] ?? 0);
        $qty = max(1, (int)($_POST['quantity'] ?? 1));
        if ($bookId > 0) {
            $stmt = $pdo->prepare('SELECT id, title, stock FROM books WHERE id = ?');
            $stmt->execute([$bookId]);
            $b = $stmt->fetch();
            if ($b) {
                if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
                    $_SESSION['cart'] = [];
                }
                $current = (int)($_SESSION['cart'][$bookId] ?? 0);
                $_SESSION['cart'][$bookId] = min((int)$b['stock'], $current + $qty);
                $flashSuccess = 'Book "' . $b['title'] . '" added to your cart.';
            }
        }
    } elseif ($action === 'update_qty') {
        $bookId = (int)($_POST['book_id'] ?? 0);
        $qty = (int)($_POST['quantity'] ?? 1);
        if ($bookId > 0) {
            if ($qty <= 0) {
                unset($_SESSION['cart'][$bookId]);
            } else {
                $_SESSION['cart'][$bookId] = $qty;
            }
            $flashSuccess = 'Shopping cart updated.';
        }
    } elseif ($action === 'remove_item') {
        $bookId = (int)($_POST['book_id'] ?? 0);
        unset($_SESSION['cart'][$bookId]);
        $flashSuccess = 'Item removed from cart.';
    } elseif ($action === 'checkout') {
        $cartData = get_cart_items_detailed($pdo);
        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $customerEmail = trim((string)($_POST['customer_email'] ?? ''));
        $address = trim((string)($_POST['shipping_address'] ?? ''));
        $paymentMethod = trim((string)($_POST['payment_method'] ?? 'Cash on Delivery'));

        if (empty($cartData['items'])) {
            $flashError = 'Your cart is empty. Add books before checking out.';
        } elseif ($customerName === '' || $customerEmail === '' || $address === '') {
            $flashError = 'Please complete your name, email, and shipping address.';
        } else {
            $shippingFee = $cartData['subtotal'] >= 1000 ? 0.0 : 75.0;
            $totalAmount = $cartData['subtotal'] + $shippingFee;
            $user = get_logged_in_user();

            $pdo->beginTransaction();
            try {
                $orderStmt = $pdo->prepare('
                    INSERT INTO orders (user_id, customer_name, customer_email, shipping_address, payment_method, total_amount, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ');
                $orderStmt->execute([
                    $user ? (int)$user['id'] : null,
                    $customerName,
                    $customerEmail,
                    $address,
                    $paymentMethod,
                    $totalAmount,
                    'Confirmed',
                ]);
                $orderId = (int)$pdo->lastInsertId();

                $itemStmt = $pdo->prepare('INSERT INTO order_items (order_id, book_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
                $stockStmt = $pdo->prepare('UPDATE books SET stock = MAX(0, stock - ?) WHERE id = ?');

                foreach ($cartData['items'] as $item) {
                    $itemStmt->execute([$orderId, (int)$item['id'], (int)$item['quantity'], (float)$item['price']]);
                    $stockStmt->execute([(int)$item['quantity'], (int)$item['id']]);
                }

                $pdo->commit();
                $_SESSION['cart'] = [];
                $flashSuccess = 'Order #' . $orderId . ' confirmed! Thank you for shopping with Online Books Store Management System.';
            } catch (Throwable $e) {
                $pdo->rollBack();
                $flashError = 'Could not place order. Please try again.';
            }
        }
    }
}

$pageTitle = 'Shopping Cart - Online Books Store Management System';
$activePage = 'cart';
require_once __DIR__ . '/includes/header.php';

$cartData = get_cart_items_detailed($pdo);
$subtotal = $cartData['subtotal'];
$shipping = empty($cartData['items']) ? 0.0 : 50.0;
$grandTotal = $subtotal + $shipping;
$currentUser = get_logged_in_user();
?>

<section class="page-banner">
    <div class="section-container">
        <h1>Your Shopping Cart</h1>
        <p>Review your selected books, adjust quantities, and complete your order securely.</p>
    </div>
</section>

<main class="page-main">
    <div class="section-container">
        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= h($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= h($flashError) ?></div>
        <?php endif; ?>

        <?php if (empty($cartData['items'])): ?>
            <div class="panel-card" style="text-align:center;padding:54px 24px;">
                <h2 style="margin-top:0;color:var(--navy-900);">Your cart is currently empty</h2>
                <p style="color:var(--slate-500);margin-bottom:22px;">Explore our featured bestsellers and curated categories to add books to your cart.</p>
                <a href="shop.php" class="btn-gold">Browse Books &rarr;</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <div class="panel-card">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Book</th>
                                <th>Price</th>
                                <th>Quantity</th>
                                <th>Total</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cartData['items'] as $item): ?>
                                <tr>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:14px;">
                                            <img src="<?= h((string)$item['cover_image']) ?>" alt="<?= h((string)$item['title']) ?>" style="width:52px;height:74px;object-fit:cover;border-radius:4px;box-shadow:0 2px 6px rgba(0,0,0,.15);">
                                            <div>
                                                <a href="book.php?id=<?= (int)$item['id'] ?>" style="font-weight:700;color:var(--navy-900);"><?= h((string)$item['title']) ?></a>
                                                <div style="font-size:13px;color:var(--slate-500);"><?= h((string)$item['author']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?= h(format_peso((float)$item['price'])) ?></td>
                                    <td>
                                        <form method="post" action="cart.php" style="display:flex;align-items:center;gap:6px;">
                                            <input type="hidden" name="action" value="update_qty">
                                            <input type="hidden" name="book_id" value="<?= (int)$item['id'] ?>">
                                            <input type="number" name="quantity" min="1" max="<?= max(1, (int)$item['stock']) ?>" value="<?= (int)$item['quantity'] ?>" class="form-control" style="width:72px;height:34px;">
                                            <button type="submit" class="btn-outline-navy" style="padding:6px 10px;font-size:12px;">Update</button>
                                        </form>
                                    </td>
                                    <td><strong><?= h(format_peso((float)$item['line_total'])) ?></strong></td>
                                    <td>
                                        <form method="post" action="cart.php">
                                            <input type="hidden" name="action" value="remove_item">
                                            <input type="hidden" name="book_id" value="<?= (int)$item['id'] ?>">
                                            <button type="submit" class="btn-outline-navy" style="padding:6px 10px;font-size:12px;border-color:#dc2626;color:#dc2626;">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="panel-card">
                    <h2 style="margin-top:0;font-size:1.3rem;">Order Summary</h2>
                    <div style="display:flex;justify-content:space-between;margin-bottom:10px;font-size:14px;">
                        <span>Subtotal (<?= (int)$cartData['count'] ?> items)</span>
                        <strong><?= h(format_peso($subtotal)) ?></strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-bottom:14px;font-size:14px;">
                        <span>Shipping Fee</span>
                        <strong><?= $shipping === 0.0 ? 'FREE' : h(format_peso($shipping)) ?></strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:12px 0;border-top:1px solid var(--slate-200);border-bottom:1px solid var(--slate-200);font-size:1.15rem;margin-bottom:18px;">
                        <strong>Total</strong>
                        <strong><?= h(format_peso($grandTotal)) ?></strong>
                    </div>

                    <a href="checkout.php" class="btn-gold" style="width:100%;padding:13px;font-size:15px;margin-bottom:10px;">
                        Proceed to Checkout &rarr;
                    </a>
                    <a href="shop.php" class="btn-outline-navy" style="width:100%;padding:10px;font-size:14px;">
                        &larr; Continue Shopping
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
