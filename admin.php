<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/paymongo.php';

$pdo = get_db();
restore_remembered_session($pdo);
$currentUser = get_logged_in_user();

if (!$currentUser) {
    header('Location: login.php?role=admin&next=admin.php');
    exit;
}

$isAuthorizedAdmin = is_admin_user($currentUser);
if (!$isAuthorizedAdmin) {
    http_response_code(403);
    header('Location: customer_dashboard.php');
    exit;
}

// -----------------------------------------------------------------------------
// AJAX ENDPOINTS: Order Details Retrieval & Modal Actions
// -----------------------------------------------------------------------------
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_order_details') {
    header('Content-Type: application/json; charset=utf-8');
    $orderId = (int)($_GET['order_id'] ?? 0);
    if ($orderId <= 0 && !empty($_GET['order_ref'])) {
        $st = $pdo->prepare('SELECT id FROM orders WHERE order_reference = ? LIMIT 1');
        $st->execute([trim((string)$_GET['order_ref'])]);
        $orderId = (int)$st->fetchColumn();
    }

    if ($orderId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid or missing Order ID.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $details = get_full_order_details($pdo, $orderId);
    if (!$details) {
        echo json_encode(['success' => false, 'error' => 'Order #' . $orderId . ' was not found in the database.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => true, 'data' => $details], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (isset($_POST['ajax']) && $_POST['ajax'] === 'update_order_status_modal') {
    header('Content-Type: application/json; charset=utf-8');
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!verify_csrf_token($csrf)) {
        echo json_encode(['success' => false, 'error' => 'Security token expired. Please refresh the page.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $orderId = (int)($_POST['order_id'] ?? 0);
    $actionType = (string)($_POST['action_type'] ?? 'update_status');
    $status = trim((string)($_POST['status'] ?? ''));

    if ($orderId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid Order ID provided.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($actionType === 'confirm_order') {
        $status = 'Confirmed';
    } elseif ($actionType === 'mark_processing') {
        $status = 'Processing';
    } elseif ($actionType === 'mark_completed') {
        $status = 'Delivered';
    } elseif ($actionType === 'cancel_order') {
        $status = 'Cancelled';
    }

    $validStatuses = ['Pending', 'Confirmed', 'Processing', 'Shipped', 'Out for Delivery', 'Delivered', 'Cancelled'];
    if (!in_array($status, $validStatuses, true)) {
        echo json_encode(['success' => false, 'error' => 'Invalid order status selected.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Revert inventory stock if cancelling
    if ($status === 'Cancelled') {
        $curQ = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
        $curQ->execute([$orderId]);
        $curStatus = (string)$curQ->fetchColumn();
        if ($curStatus !== 'Cancelled') {
            $itemsQ = $pdo->prepare('SELECT book_id, quantity FROM order_items WHERE order_id = ?');
            $itemsQ->execute([$orderId]);
            $items = $itemsQ->fetchAll();

            $updStock = $pdo->prepare('UPDATE books SET stock = stock + ? WHERE id = ?');
            foreach ($items as $it) {
                $updStock->execute([(int)$it['quantity'], (int)$it['book_id']]);
            }
        }
    }

    $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
    $stmt->execute([$status, $orderId]);

    // Send customer notification
    $ordQ = $pdo->prepare('SELECT user_id, order_reference FROM orders WHERE id = ? LIMIT 1');
    $ordQ->execute([$orderId]);
    $ordRow = $ordQ->fetch();
    if ($ordRow && !empty($ordRow['user_id'])) {
        $notifMsg = match ($status) {
            'Confirmed' => 'Your order ' . $ordRow['order_reference'] . ' has been confirmed by our staff and is being prepared.',
            'Cancelled' => 'Your order ' . $ordRow['order_reference'] . ' was cancelled. Reserved inventory has been restored.',
            'Delivered' => 'Your order ' . $ordRow['order_reference'] . ' has been marked as completed/delivered. Thank you!',
            default => 'Your order ' . $ordRow['order_reference'] . ' status has been updated to ' . $status . '.',
        };
        add_notification($pdo, (int)$ordRow['user_id'], 'order', 'Order Status Update', $notifMsg, 'customer_dashboard.php?tab=track');
    }

    $updatedDetails = get_full_order_details($pdo, $orderId);
    echo json_encode([
        'success' => true,
        'message' => 'Order #' . $orderId . ' status successfully updated to ' . $status . '.',
        'data' => $updatedDetails,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$allowedTabs = [
    'dashboard',
    'books',
    'categories',
    'customers',
    'orders',
    'inventory',
    'reports',
    'payments',
    'notifications',
    'profile',
    'change_password',
];

$activeTab = (string)($_GET['tab'] ?? $_POST['tab'] ?? 'dashboard');
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'dashboard';
}

$flashSuccess = '';
$flashError = '';

// Helper for file uploads
if (!function_exists('handle_cover_upload')) {
    function handle_cover_upload(array $file): ?string
    {
        if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!isset($allowedMimes[$mime])) {
            return null;
        }

        $ext = $allowedMimes[$mime];
        $targetDir = __DIR__ . '/uploads/covers';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $fileName = 'cover_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetPath = $targetDir . '/' . $fileName;

        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            return 'uploads/covers/' . $fileName;
        }

        return null;
    }
}

// -----------------------------------------------------------------------------
// POST ACTION PROCESSING
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $isAuthorizedAdmin) {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!verify_csrf_token($csrf)) {
        $flashError = 'Security token expired. Please refresh and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        // 1. Book Management Actions
        if ($action === 'add_book') {
            $activeTab = 'books';
            $title = trim((string)($_POST['title'] ?? ''));
            $author = trim((string)($_POST['author'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 1);
            $price = max(1.0, (float)($_POST['price'] ?? 299));
            $stock = max(0, (int)($_POST['stock'] ?? 10));
            $isbn = trim((string)($_POST['isbn'] ?? '978-0000000000'));
            $description = trim((string)($_POST['description'] ?? ''));
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

            $uploadedCover = isset($_FILES['cover_file']) ? handle_cover_upload($_FILES['cover_file']) : null;
            $cover = $uploadedCover ?: trim((string)($_POST['cover_image'] ?? 'assets/images/covers/deep-work.svg'));

            if ($title === '' || $author === '') {
                $flashError = 'Title and author are required.';
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO books (title, author, show_author_on_card, category_id, price, rating, reviews_count, stock, isbn, cover_image, description, is_featured, featured_order)
                    VALUES (?, ?, 1, ?, ?, 4.8, 15, ?, ?, ?, ?, ?, 50)
                ');
                $stmt->execute([$title, $author, $categoryId, $price, $stock, $isbn, $cover, $description, $isFeatured]);
                $flashSuccess = 'Book "' . $title . '" was added to the catalog successfully.';
            }
        } elseif ($action === 'update_book') {
            $activeTab = 'books';
            $bookId = (int)($_POST['book_id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $author = trim((string)($_POST['author'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $price = max(1.0, (float)($_POST['price'] ?? 0));
            $stock = max(0, (int)($_POST['stock'] ?? 0));
            $isbn = trim((string)($_POST['isbn'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

            $uploadedCover = isset($_FILES['cover_file']) ? handle_cover_upload($_FILES['cover_file']) : null;

            if ($title !== '' && $author !== '') {
                if ($uploadedCover) {
                    $stmt = $pdo->prepare('UPDATE books SET title = ?, author = ?, category_id = ?, price = ?, stock = ?, isbn = ?, description = ?, is_featured = ?, cover_image = ? WHERE id = ?');
                    $stmt->execute([$title, $author, $categoryId, $price, $stock, $isbn, $description, $isFeatured, $uploadedCover, $bookId]);
                } else {
                    $stmt = $pdo->prepare('UPDATE books SET title = ?, author = ?, category_id = ?, price = ?, stock = ?, isbn = ?, description = ?, is_featured = ? WHERE id = ?');
                    $stmt->execute([$title, $author, $categoryId, $price, $stock, $isbn, $description, $isFeatured, $bookId]);
                }
                $flashSuccess = 'Book #' . $bookId . ' updated successfully.';
            } else {
                $flashError = 'Title and author cannot be empty.';
            }
        } elseif ($action === 'delete_book') {
            $activeTab = 'books';
            $bookId = (int)($_POST['book_id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM books WHERE id = ?');
            $stmt->execute([$bookId]);
            $flashSuccess = 'Book was removed from the catalog.';
        }

        // 2. Category Management Actions
        elseif ($action === 'add_category') {
            $activeTab = 'categories';
            $catName = trim((string)($_POST['name'] ?? ''));
            $catSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $catName) ?? ''));
            $catDesc = trim((string)($_POST['description'] ?? ''));
            $accent = trim((string)($_POST['accent_color'] ?? '#0863D5'));

            if ($catName === '') {
                $flashError = 'Category name is required.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO categories (name, slug, description, accent_color) VALUES (?, ?, ?, ?)');
                $stmt->execute([$catName, $catSlug, $catDesc, $accent]);
                $flashSuccess = 'Category "' . $catName . '" created successfully.';
            }
        } elseif ($action === 'update_category') {
            $activeTab = 'categories';
            $catId = (int)($_POST['category_id'] ?? 0);
            $catName = trim((string)($_POST['name'] ?? ''));
            $catDesc = trim((string)($_POST['description'] ?? ''));
            $accent = trim((string)($_POST['accent_color'] ?? '#0863D5'));

            if ($catName === '' || $catId <= 0) {
                $flashError = 'Valid category name is required.';
            } else {
                $stmt = $pdo->prepare('UPDATE categories SET name = ?, description = ?, accent_color = ? WHERE id = ?');
                $stmt->execute([$catName, $catDesc, $accent, $catId]);
                $flashSuccess = 'Category updated successfully.';
            }
        } elseif ($action === 'delete_category') {
            $activeTab = 'categories';
            $catId = (int)($_POST['category_id'] ?? 0);
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM books WHERE category_id = ?');
            $cntStmt->execute([$catId]);
            if ((int)$cntStmt->fetchColumn() > 0) {
                $flashError = 'Cannot delete category with associated books. Please reassign the books first.';
            } else {
                $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
                $stmt->execute([$catId]);
                $flashSuccess = 'Category removed successfully.';
            }
        }

        // 3. Customer Management Actions
        elseif ($action === 'toggle_customer_status') {
            $activeTab = 'customers';
            $userId = (int)($_POST['user_id'] ?? 0);
            $newStatus = trim((string)($_POST['status'] ?? 'active'));
            if ($userId > 0) {
                $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'customer'");
                $stmt->execute([$newStatus, $userId]);
                $flashSuccess = 'Customer account status updated to ' . ucfirst($newStatus) . '.';
            }
        }

        // 4. Order Management Actions
        elseif ($action === 'update_order_status') {
            $activeTab = (string)($_POST['tab'] ?? 'orders');
            $orderId = (int)($_POST['order_id'] ?? 0);
            $status = trim((string)($_POST['status'] ?? 'Pending'));

            // Revert stock on cancellation if not already cancelled
            if ($status === 'Cancelled') {
                $curQ = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
                $curQ->execute([$orderId]);
                $curStatus = (string)$curQ->fetchColumn();
                if ($curStatus !== 'Cancelled') {
                    $itemsQ = $pdo->prepare('SELECT book_id, quantity FROM order_items WHERE order_id = ?');
                    $itemsQ->execute([$orderId]);
                    $items = $itemsQ->fetchAll();

                    $updStock = $pdo->prepare('UPDATE books SET stock = stock + ? WHERE id = ?');
                    foreach ($items as $it) {
                        $updStock->execute([(int)$it['quantity'], (int)$it['book_id']]);
                    }
                }
            }

            $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
            $stmt->execute([$status, $orderId]);

            // Notify customer if customer account exists
            $ordQ = $pdo->prepare('SELECT user_id, order_reference FROM orders WHERE id = ? LIMIT 1');
            $ordQ->execute([$orderId]);
            $ordRow = $ordQ->fetch();
            if ($ordRow && !empty($ordRow['user_id'])) {
                add_notification($pdo, (int)$ordRow['user_id'], 'order', 'Order Status Update', 'Your order ' . $ordRow['order_reference'] . ' has been updated to ' . $status . '.', 'customer_dashboard.php?tab=track');
            }

            $flashSuccess = 'Order #' . $orderId . ' status updated to ' . $status . '.';
        } elseif ($action === 'confirm_order') {
            $activeTab = (string)($_POST['tab'] ?? 'orders');
            $orderId = (int)($_POST['order_id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE orders SET status = 'Confirmed' WHERE id = ?");
            $stmt->execute([$orderId]);

            $ordQ = $pdo->prepare('SELECT user_id, order_reference FROM orders WHERE id = ? LIMIT 1');
            $ordQ->execute([$orderId]);
            $ordRow = $ordQ->fetch();
            if ($ordRow && !empty($ordRow['user_id'])) {
                add_notification($pdo, (int)$ordRow['user_id'], 'order', 'Order Confirmed', 'Your order ' . $ordRow['order_reference'] . ' has been confirmed by our staff and is being prepared.', 'customer_dashboard.php?tab=track');
            }

            $flashSuccess = 'Order #' . $orderId . ' confirmed successfully.';
        } elseif ($action === 'reject_order' || $action === 'cancel_order') {
            $activeTab = (string)($_POST['tab'] ?? 'orders');
            $orderId = (int)($_POST['order_id'] ?? 0);

            // Revert stock on cancellation
            $itemsQ = $pdo->prepare('SELECT book_id, quantity FROM order_items WHERE order_id = ?');
            $itemsQ->execute([$orderId]);
            $items = $itemsQ->fetchAll();

            $updStock = $pdo->prepare('UPDATE books SET stock = stock + ? WHERE id = ?');
            foreach ($items as $it) {
                $updStock->execute([(int)$it['quantity'], (int)$it['book_id']]);
            }

            $stmt = $pdo->prepare("UPDATE orders SET status = 'Cancelled' WHERE id = ?");
            $stmt->execute([$orderId]);

            $ordQ = $pdo->prepare('SELECT user_id, order_reference FROM orders WHERE id = ? LIMIT 1');
            $ordQ->execute([$orderId]);
            $ordRow = $ordQ->fetch();
            if ($ordRow && !empty($ordRow['user_id'])) {
                add_notification($pdo, (int)$ordRow['user_id'], 'order', 'Order Cancelled', 'Your order ' . $ordRow['order_reference'] . ' was rejected/cancelled. Reserved inventory has been restored.', 'customer_dashboard.php?tab=orders');
            }

            $flashSuccess = 'Order #' . $orderId . ' was cancelled and inventory restored.';
        }

        // 5. Inventory Quick Adjustment
        elseif ($action === 'quick_stock_adjust') {
            $activeTab = 'inventory';
            $bookId = (int)($_POST['book_id'] ?? 0);
            $delta = (int)($_POST['stock_delta'] ?? 0);
            $stmt = $pdo->prepare('UPDATE books SET stock = MAX(0, stock + ?) WHERE id = ?');
            $stmt->execute([$delta, $bookId]);
            $flashSuccess = 'Stock updated for book #ID ' . $bookId . '.';
        } elseif ($action === 'set_exact_stock') {
            $activeTab = 'inventory';
            $bookId = (int)($_POST['book_id'] ?? 0);
            $newStock = max(0, (int)($_POST['exact_stock'] ?? 0));
            $stmt = $pdo->prepare('UPDATE books SET stock = ? WHERE id = ?');
            $stmt->execute([$newStock, $bookId]);
            $flashSuccess = 'Stock set to ' . $newStock . ' units.';
        }

        // 6. Payment Verification
        elseif ($action === 'verify_payment') {
            $activeTab = 'payments';
            $orderId = (int)($_POST['order_id'] ?? 0);
            $ref = trim((string)($_POST['payment_reference'] ?? ''));

            if ($ref !== '' && str_starts_with($ref, 'cs_')) {
                $sessionRes = paymongo_get_checkout_session($ref);
                if ($sessionRes['ok']) {
                    $attributes = $sessionRes['data']['data']['attributes'] ?? [];
                    $payments = $attributes['payments'] ?? [];
                    $isPaid = false;
                    foreach ($payments as $p) {
                        if (($p['attributes']['status'] ?? '') === 'paid') {
                            $isPaid = true;
                            break;
                        }
                    }
                    if ($isPaid) {
                        $upd = $pdo->prepare("UPDATE orders SET payment_status = 'Paid' WHERE id = ?");
                        $upd->execute([$orderId]);
                        $updPay = $pdo->prepare("UPDATE payments SET status = 'Paid' WHERE order_id = ?");
                        $updPay->execute([$orderId]);
                        $flashSuccess = 'PayMongo payment verified successfully: Paid.';
                    } else {
                        $flashError = 'PayMongo session status: ' . ($attributes['status'] ?? 'Unpaid') . '.';
                    }
                } else {
                    $flashError = 'Gateway check failed: ' . ($sessionRes['error'] ?? 'Unknown error');
                }
            } else {
                // COD manual status toggle
                $newStatus = trim((string)($_POST['payment_status'] ?? 'Paid'));
                $upd = $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?');
                $upd->execute([$newStatus, $orderId]);
                $updPay = $pdo->prepare('UPDATE payments SET status = ? WHERE order_id = ?');
                $updPay->execute([$newStatus, $orderId]);
                $flashSuccess = 'Payment status marked as ' . $newStatus . '.';
            }
        }

        // 7. Notifications
        elseif ($action === 'mark_all_notifications_read') {
            $activeTab = 'notifications';
            $pdo->query('UPDATE notifications SET is_read = 1 WHERE user_id IS NULL');
            $flashSuccess = 'All administrative notifications marked as read.';
        }

        // 8. Admin Profile Update
        elseif ($action === 'update_profile') {
            $activeTab = 'profile';
            $name = trim((string)($_POST['full_name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $contact = trim((string)($_POST['contact_number'] ?? ''));
            $adminAvatarPath = (string)($currentUser['profile_image'] ?? '');

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Please provide a valid name and email address.';
            } else {
                // Check if email already in use by someone else
                $chkEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
                $chkEmail->execute([$email, (int)$currentUser['id']]);
                if ($chkEmail->fetch()) {
                    $flashError = 'That email address is already registered to another account.';
                } else {
                    // Safe avatar upload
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
                                $filename = 'avatar_' . (int)$currentUser['id'] . '_' . time() . '_' . $uniqueId . '.' . $ext;
                                $destDir = __DIR__ . '/uploads/avatars';
                                if (!is_dir($destDir)) {
                                    mkdir($destDir, 0775, true);
                                }
                                $dest = $destDir . '/' . $filename;
                                if (move_uploaded_file($tmp, $dest)) {
                                    if ($adminAvatarPath !== '' && file_exists(__DIR__ . '/' . $adminAvatarPath) && str_starts_with($adminAvatarPath, 'uploads/avatars/')) {
                                        @unlink(__DIR__ . '/' . $adminAvatarPath);
                                    }
                                    $adminAvatarPath = 'uploads/avatars/' . $filename;
                                }
                            } else {
                                $flashError = 'Invalid image format. Allowed formats: JPG, JPEG, PNG, WEBP.';
                            }
                        }
                    }

                    if ($flashError === '') {
                        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, contact_number = ?, profile_image = ? WHERE id = ?');
                        $stmt->execute([$name, $email, $contact, $adminAvatarPath, (int)$currentUser['id']]);
                        $currentUser['full_name'] = $name;
                        $currentUser['email'] = $email;
                        $currentUser['contact_number'] = $contact;
                        $currentUser['profile_image'] = $adminAvatarPath;
                        set_user_session($currentUser);
                        $flashSuccess = 'Admin profile updated successfully.';
                    }
                }
            }
        }

        // 9. Change Password
        elseif ($action === 'change_password') {
            $activeTab = 'change_password';
            $currentPw = (string)($_POST['current_password'] ?? '');
            $newPw = (string)($_POST['new_password'] ?? '');
            $confirmPw = (string)($_POST['confirm_password'] ?? '');

            $pwStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $pwStmt->execute([(int)$currentUser['id']]);
            $currentHash = (string)$pwStmt->fetchColumn();

            if (!password_verify($currentPw, $currentHash)) {
                $flashError = 'Current administrator password is incorrect.';
            } elseif (strlen($newPw) < 6) {
                $flashError = 'New password must be at least 6 characters.';
            } elseif ($newPw !== $confirmPw) {
                $flashError = 'Passwords do not match.';
            } else {
                $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $upd->execute([password_hash($newPw, PASSWORD_DEFAULT), (int)$currentUser['id']]);
                $flashSuccess = 'Admin password updated securely.';
            }
        }
    }
}

// Format badges
if (!function_exists('admin_status_badge')) {
    function admin_status_badge(string $rawStatus): array
    {
        $st = strtolower(trim($rawStatus));
        if ($st === 'pending') return ['label' => 'Pending', 'class' => 'badge-pending'];
        if ($st === 'confirmed') return ['label' => 'Confirmed', 'class' => 'badge-processing'];
        if ($st === 'processing') return ['label' => 'Processing', 'class' => 'badge-processing'];
        if ($st === 'shipped') return ['label' => 'Shipped', 'class' => 'badge-shipped'];
        if ($st === 'out for delivery') return ['label' => 'Out for Delivery', 'class' => 'badge-shipped'];
        if ($st === 'delivered') return ['label' => 'Delivered', 'class' => 'badge-delivered'];
        if ($st === 'cancelled' || $st === 'canceled') return ['label' => 'Cancelled', 'class' => 'badge-cancelled'];
        return ['label' => ucfirst($rawStatus), 'class' => 'badge-pending'];
    }
}

if (!function_exists('format_admin_order_ref')) {
    function format_admin_order_ref(array $order): string
    {
        $ref = trim((string)($order['order_reference'] ?? ''));
        if ($ref !== '') {
            return str_starts_with($ref, '#') ? $ref : '#' . $ref;
        }
        return '#ORD-' . str_pad((string)$order['id'], 6, '0', STR_PAD_LEFT);
    }
}

// -----------------------------------------------------------------------------
// DYNAMIC DATABASE METRICS
// -----------------------------------------------------------------------------
$totalBooks = (int)$pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
$totalCategories = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$totalOrders = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$totalSales = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE LOWER(status) != 'cancelled'")->fetchColumn();

// Status counts
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE LOWER(status) IN ('pending', 'confirmed')")->fetchColumn();
$processingCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE LOWER(status) = 'processing'")->fetchColumn();
$shippedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE LOWER(status) IN ('shipped', 'out for delivery')")->fetchColumn();
$deliveredCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE LOWER(status) = 'delivered'")->fetchColumn();
$lowStockCount = (int)$pdo->query('SELECT COUNT(*) FROM books WHERE stock <= 10')->fetchColumn();
$unreadAdminNotifications = get_unread_notifications_count($pdo, null);

// Recent Orders
$recentOrders = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 5')->fetchAll();

// Best Sellers for Overview & Reports
$bestSellers = $pdo->query('
    SELECT b.id, b.title, b.author, b.cover_image, b.price, b.stock, c.name AS category_name,
           COALESCE(SUM(oi.quantity), 0) AS units_sold,
           COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_revenue
    FROM books b
    JOIN categories c ON c.id = b.category_id
    LEFT JOIN order_items oi ON oi.book_id = b.id
    GROUP BY b.id
    ORDER BY units_sold DESC, b.id ASC
    LIMIT 6
')->fetchAll();

// Low Stock Alerts for Overview & Inventory
$lowStockBooks = $pdo->query('
    SELECT b.*, c.name AS category_name
    FROM books b
    JOIN categories c ON c.id = b.category_id
    WHERE b.stock <= 10
    ORDER BY b.stock ASC
    LIMIT 10
')->fetchAll();

// -----------------------------------------------------------------------------
// DYNAMIC MONTHLY SALES DATA FOR LINE CHART (Jan - Aug)
// -----------------------------------------------------------------------------
$driverName = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$isSqlite = $driverName === 'sqlite';

if ($isSqlite) {
    $monthlyQuery = "
        SELECT
            CAST(strftime('%m', created_at) AS INTEGER) AS month_num,
            COALESCE(SUM(total_amount), 0) AS total_amount,
            COUNT(*) AS order_count
        FROM orders
        WHERE LOWER(status) != 'cancelled'
        GROUP BY month_num
        ORDER BY month_num ASC
    ";
} else {
    $monthlyQuery = "
        SELECT
            MONTH(created_at) AS month_num,
            COALESCE(SUM(total_amount), 0) AS total_amount,
            COUNT(*) AS order_count
        FROM orders
        WHERE LOWER(status) != 'cancelled'
        GROUP BY month_num
        ORDER BY month_num ASC
    ";
}

$monthlyRows = $pdo->query($monthlyQuery)->fetchAll();
$monthlySalesMap = [];
foreach ($monthlyRows as $row) {
    $m = (int)$row['month_num'];
    $monthlySalesMap[$m] = (float)$row['total_amount'];
}

$chartMonths = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug'];
$chartData = [];
$maxMonthlyAmount = 0.0;
foreach ($chartMonths as $mNum => $mLabel) {
    $val = $monthlySalesMap[$mNum] ?? 0.0;
    if ($val > $maxMonthlyAmount) {
        $maxMonthlyAmount = $val;
    }
    $chartData[] = ['month' => $mLabel, 'amount' => $val];
}

$chartMaxY = 50;
if ($maxMonthlyAmount > 50000) {
    $chartMaxY = (int)ceil($maxMonthlyAmount / 10000) * 10;
}

$chartW = 540;
$chartH = 180;
$plotX = 40;
$plotY = 15;
$plotW = $chartW - $plotX - 15;
$plotH = $chartH - $plotY - 30;

$pointCoords = [];
$numPoints = count($chartData);
for ($i = 0; $i < $numPoints; $i++) {
    $x = $plotX + ($i / max(1, $numPoints - 1)) * $plotW;
    $scaledVal = $chartData[$i]['amount'] / 1000.0;
    if ($scaledVal > $chartMaxY) {
        $scaledVal = $chartMaxY;
    }
    $y = $plotY + $plotH - (($scaledVal / $chartMaxY) * $plotH);
    $pointCoords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'val' => $chartData[$i]['amount'], 'month' => $chartData[$i]['month']];
}

$polylinePoints = implode(' ', array_map(fn($p) => "{$p['x']},{$p['y']}", $pointCoords));
$firstPoint = $pointCoords[0] ?? ['x' => $plotX, 'y' => $plotY + $plotH];
$lastPoint = $pointCoords[count($pointCoords) - 1] ?? ['x' => $plotX + $plotW, 'y' => $plotY + $plotH];
$polygonPoints = "{$firstPoint['x']}," . ($plotY + $plotH) . " {$polylinePoints} {$lastPoint['x']}," . ($plotY + $plotH);

// Data queries for subpages
$searchQ = trim((string)($_GET['q'] ?? ''));
$filterCat = trim((string)($_GET['cat'] ?? ''));
$sortOpt = trim((string)($_GET['sort'] ?? 'title'));

$allBooks = ($activeTab === 'books' || $activeTab === 'inventory') ? search_books($pdo, $searchQ, $filterCat, $sortOpt) : [];
$allCategories = ($activeTab === 'categories' || $activeTab === 'books') ? get_all_categories($pdo) : [];

// Orders query with optional filter
$orderStatusFilter = trim((string)($_GET['status'] ?? ''));
if ($activeTab === 'orders') {
    if ($orderStatusFilter !== '') {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE LOWER(status) = LOWER(?) ORDER BY id DESC');
        $stmt->execute([$orderStatusFilter]);
        $allOrders = $stmt->fetchAll();
    } else {
        $allOrders = $pdo->query('SELECT * FROM orders ORDER BY id DESC')->fetchAll();
    }
} else {
    $allOrders = [];
}

// Customers query
$customerSearch = trim((string)($_GET['c_search'] ?? ''));
if ($activeTab === 'customers') {
    $cSql = "
        SELECT u.*, COUNT(o.id) AS order_count, COALESCE(SUM(o.total_amount), 0) AS total_spent
        FROM users u
        LEFT JOIN orders o ON o.user_id = u.id
        WHERE u.role = 'customer'
    ";
    if ($customerSearch !== '') {
        $cSql .= " AND (u.full_name LIKE " . $pdo->quote('%' . $customerSearch . '%') . " OR u.email LIKE " . $pdo->quote('%' . $customerSearch . '%') . " OR u.contact_number LIKE " . $pdo->quote('%' . $customerSearch . '%') . ")";
    }
    $cSql .= " GROUP BY u.id ORDER BY u.id DESC";
    $allCustomers = $pdo->query($cSql)->fetchAll();
} else {
    $allCustomers = [];
}

// Payments query
$allPayments = [];
$totalOnlineCollected = 0.0;
$totalCodCollected = 0.0;
$totalPendingPayment = 0.0;
if ($activeTab === 'payments') {
    $allPayments = $pdo->query('
        SELECT o.id AS order_id, o.order_reference, o.customer_name, o.customer_email,
               o.payment_method, o.payment_status, o.payment_reference, o.total_amount,
               o.created_at, p.id AS payment_id, p.status AS pay_status
        FROM orders o
        LEFT JOIN payments p ON p.order_id = o.id
        ORDER BY o.id DESC
    ')->fetchAll();

    foreach ($allPayments as $pRow) {
        $amt = (float)$pRow['total_amount'];
        $m = strtolower((string)$pRow['payment_method']);
        $st = strtolower((string)$pRow['payment_status']);
        if ($st === 'paid') {
            if ($m === 'cash on delivery') {
                $totalCodCollected += $amt;
            } else {
                $totalOnlineCollected += $amt;
            }
        } else {
            $totalPendingPayment += $amt;
        }
    }
}

// Notifications query
$adminNotifications = ($activeTab === 'notifications') ? $pdo->query('
    SELECT * FROM notifications
    WHERE user_id IS NULL
    ORDER BY id DESC
    LIMIT 100
')->fetchAll() : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Online Books Store Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/admin_dashboard.css?v=2.0">
</head>
<body class="admin-body">

    <!-- ACCESS DENIED FOR NON-ADMIN USERS -->
    <?php if (!$isAuthorizedAdmin): ?>
        <div style="min-height:100vh;display:flex;align-items:center;justify-content:center;background:#F7F8FC;padding:20px;">
            <div style="background:#FFF;padding:36px;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,0.08);max-width:500px;text-align:center;">
                <h2 style="color:#DC2626;margin-bottom:12px;">Access Denied (403)</h2>
                <p style="color:#64748B;margin-bottom:24px;">Your account (<?= h((string)$currentUser['email']) ?>) does not have administrator privileges.</p>
                <a href="customer_dashboard.php" style="background:#0863D5;color:#FFF;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;">Go to Customer Dashboard</a>
            </div>
        </div>
        <?php exit; ?>
    <?php endif; ?>

    <div class="admin-layout">
        <!-- ====================================================================
             A. ADMIN SIDEBAR (12 Exact Items in Required Order)
             ==================================================================== -->
        <aside class="admin-sidebar" id="adminSidebar">
            <!-- Sidebar Header: Gold open-book logo, Admin Panel, Book Store Admin -->
            <div class="admin-sidebar-header">
                <a href="admin.php?tab=dashboard" class="admin-sidebar-brand">
                    <span class="admin-gold-book-logo" aria-hidden="true">
                        <svg viewBox="0 0 64 54" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 10C6 7.8 7.8 6 10 6H25C29.4 6 32 9.6 32 14V46C28.5 43 23.5 41.5 18 41.5H10C7.8 41.5 6 39.7 6 37.5V10Z" stroke="#FFC629" stroke-width="4.2" stroke-linejoin="round"/>
                            <path d="M58 10C58 7.8 56.2 6 54 6H39C34.6 6 32 9.6 32 14V46C35.5 43 40.5 41.5 46 41.5H54C56.2 41.5 58 39.7 58 37.5V10Z" stroke="#FFC629" stroke-width="4.2" stroke-linejoin="round"/>
                            <path d="M12 15C15.5 13.5 20.5 13.7 25 16M12 22.5C15.5 21 20.5 21.2 25 23.5M12 30C15.5 28.5 20.5 28.7 25 31" stroke="#FFC629" stroke-width="2.6" stroke-linecap="round"/>
                            <path d="M52 15C48.5 13.5 43.5 13.7 39 16M52 22.5C48.5 21 43.5 21.2 39 23.5M52 30C48.5 28.5 43.5 28.7 39 31" stroke="#FFC629" stroke-width="2.6" stroke-linecap="round"/>
                            <path d="M3 14V43.5C3 45.4 4.6 47 6.5 47H24C27.2 47 30 48.5 32 50.5C34 48.5 36.8 47 40 47H57.5C59.4 47 61 45.4 61 43.5V14" stroke="#FFC629" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <div class="admin-brand-info">
                        <span class="admin-brand-title">Admin Panel</span>
                        <span class="admin-brand-subtitle">Book Store Admin</span>
                    </div>
                </a>
            </div>

            <!-- Thin horizontal divider line -->
            <div class="admin-sidebar-divider"></div>

            <!-- Navigation Menu in Exact Specified Order -->
            <nav class="admin-nav" aria-label="Admin Navigation Menu">
                <ul class="admin-nav-list">
                    <!-- 1. Dashboard -->
                    <li>
                        <a href="admin.php?tab=dashboard" class="admin-nav-link <?= $activeTab === 'dashboard' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9.5z"></path>
                                <polyline points="9 21 9 12 15 12 15 21"></polyline>
                            </svg>
                            <span>Dashboard</span>
                        </a>
                    </li>

                    <!-- 2. Book Management -->
                    <li>
                        <a href="admin.php?tab=books" class="admin-nav-link <?= $activeTab === 'books' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                                <line x1="8" y1="7" x2="16" y2="7"></line>
                                <line x1="8" y1="11" x2="14" y2="11"></line>
                            </svg>
                            <span>Book Management</span>
                        </a>
                    </li>

                    <!-- 3. Category Management -->
                    <li>
                        <a href="admin.php?tab=categories" class="admin-nav-link <?= $activeTab === 'categories' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7" rx="1.5"></rect>
                                <rect x="14" y="3" width="7" height="7" rx="1.5"></rect>
                                <rect x="14" y="14" width="7" height="7" rx="1.5"></rect>
                                <rect x="3" y="14" width="7" height="7" rx="1.5"></rect>
                            </svg>
                            <span>Category Management</span>
                        </a>
                    </li>

                    <!-- 4. Customer Management -->
                    <li>
                        <a href="admin.php?tab=customers" class="admin-nav-link <?= $activeTab === 'customers' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                            <span>Customer Management</span>
                        </a>
                    </li>

                    <!-- 5. Order Management -->
                    <li>
                        <a href="admin.php?tab=orders" class="admin-nav-link <?= $activeTab === 'orders' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                                <line x1="3" y1="6" x2="21" y2="6"></line>
                                <path d="M16 10a4 4 0 0 1-8 0"></path>
                            </svg>
                            <span>Order Management</span>
                        </a>
                    </li>

                    <!-- 6. Inventory Management -->
                    <li>
                        <a href="admin.php?tab=inventory" class="admin-nav-link <?= $activeTab === 'inventory' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect>
                                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                            </svg>
                            <span>Inventory Management</span>
                        </a>
                    </li>

                    <!-- 7. Sales & Reports -->
                    <li>
                        <a href="admin.php?tab=reports" class="admin-nav-link <?= $activeTab === 'reports' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
                                <polyline points="17 6 23 6 23 12"></polyline>
                            </svg>
                            <span>Sales &amp; Reports</span>
                        </a>
                    </li>

                    <!-- 8. Payment Management -->
                    <li>
                        <a href="admin.php?tab=payments" class="admin-nav-link <?= $activeTab === 'payments' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                                <line x1="1" y1="10" x2="23" y2="10"></line>
                            </svg>
                            <span>Payment Management</span>
                        </a>
                    </li>

                    <!-- 9. Notifications -->
                    <li>
                        <a href="admin.php?tab=notifications" class="admin-nav-link <?= $activeTab === 'notifications' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                            </svg>
                            <span>Notifications</span>
                            <?php if ($unreadAdminNotifications > 0): ?>
                                <span class="admin-sidebar-badge"><?= $unreadAdminNotifications ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- 10. Admin Profile -->
                    <li>
                        <a href="admin.php?tab=profile" class="admin-nav-link <?= $activeTab === 'profile' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Admin Profile</span>
                        </a>
                    </li>

                    <!-- 11. Change Password -->
                    <li>
                        <a href="admin.php?tab=change_password" class="admin-nav-link <?= $activeTab === 'change_password' ? 'is-active' : '' ?>">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                            <span>Change Password</span>
                        </a>
                    </li>

                    <!-- 12. Logout -->
                    <li>
                        <a href="logout.php" class="admin-nav-link">
                            <svg class="admin-nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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

        <!-- ====================================================================
             MAIN AREA (Header + Subpage Content)
             ==================================================================== -->
        <div class="admin-main-wrap">
            <!-- ADMIN HEADER -->
            <header class="admin-header">
                <button type="button" class="admin-mobile-toggle" id="adminSidebarToggle" aria-label="Toggle navigation">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>

                <div class="admin-header-left">
                    <a href="shop.php" target="_blank" class="admin-storefront-link" title="Open Public Book Storefront">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                        <span>View Bookstore</span>
                    </a>
                </div>

                <div class="admin-header-right">
                    <!-- Notification Bell Icon with Red Badge -->
                    <a href="admin.php?tab=notifications" class="admin-bell-wrap" title="<?= $unreadAdminNotifications ?> Unread Notifications">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                        <?php if ($unreadAdminNotifications > 0): ?>
                            <span class="admin-bell-badge"><?= $unreadAdminNotifications ?></span>
                        <?php endif; ?>
                    </a>

                    <!-- Vertical Divider -->
                    <span class="admin-header-divider" aria-hidden="true"></span>

                    <!-- Admin Profile / Avatar + Text "Admin" -->
                    <a href="admin.php?tab=profile" class="admin-profile-pill">
                        <span class="admin-avatar-circle" style="width:40px;height:40px;border-radius:50%;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;background:#0c2340;border:1.5px solid var(--admin-gold);">
                            <?php if (!empty($currentUser['profile_image']) && file_exists(__DIR__ . '/' . $currentUser['profile_image'])): ?>
                                <img src="<?= h($currentUser['profile_image']) ?>" alt="Admin" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">
                            <?php else: ?>
                                <svg viewBox="0 0 24 24" fill="currentColor" style="width:20px;height:20px;color:#fff;">
                                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                </svg>
                            <?php endif; ?>
                        </span>
                        <span class="admin-avatar-label"><?= h((string)($currentUser['full_name'] ?: 'Admin')) ?></span>
                    </a>
                </div>
            </header>

            <!-- Alerts -->
            <?php if ($flashSuccess !== ''): ?>
                <div class="admin-alert admin-alert-success"><?= h($flashSuccess) ?></div>
            <?php endif; ?>
            <?php if ($flashError !== ''): ?>
                <div class="admin-alert admin-alert-error"><?= h($flashError) ?></div>
            <?php endif; ?>

            <!-- ================================================================
                 TAB 1: DASHBOARD OVERVIEW
                 ================================================================ -->
            <?php if ($activeTab === 'dashboard'): ?>
                <div class="admin-dashboard-content">
                    <h1 class="admin-page-title">Dashboard Overview</h1>

                    <!-- FOUR PRIMARY STATISTIC CARDS -->
                    <section class="admin-stats-row" aria-label="Store Statistics Overview">
                        <!-- CARD 1: Total Books -->
                        <a href="admin.php?tab=books" class="admin-stat-card">
                            <div class="admin-stat-icon-circle icon-blue">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#0863D5" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                                </svg>
                            </div>
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Total Books</span>
                                <span class="admin-stat-val"><?= number_format($totalBooks) ?></span>
                            </div>
                            <span class="admin-stat-arrow" aria-hidden="true">&rarr;</span>
                        </a>

                        <!-- CARD 2: Total Customers -->
                        <a href="admin.php?tab=customers" class="admin-stat-card">
                            <div class="admin-stat-icon-circle icon-orange">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#FF8A00" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="9" cy="7" r="4"></circle>
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                                </svg>
                            </div>
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Total Customers</span>
                                <span class="admin-stat-val"><?= number_format($totalCustomers) ?></span>
                            </div>
                            <span class="admin-stat-arrow" aria-hidden="true">&rarr;</span>
                        </a>

                        <!-- CARD 3: Total Orders -->
                        <a href="admin.php?tab=orders" class="admin-stat-card">
                            <div class="admin-stat-icon-circle icon-green">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#16B96A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                                    <line x1="3" y1="6" x2="21" y2="6"></line>
                                    <path d="M16 10a4 4 0 0 1-8 0"></path>
                                </svg>
                            </div>
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Total Orders</span>
                                <span class="admin-stat-val"><?= number_format($totalOrders) ?></span>
                            </div>
                            <span class="admin-stat-arrow" aria-hidden="true">&rarr;</span>
                        </a>

                        <!-- CARD 4: Total Sales -->
                        <a href="admin.php?tab=reports" class="admin-stat-card">
                            <div class="admin-stat-icon-circle icon-orange">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#FF8A00" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="9" cy="21" r="1.5"></circle>
                                    <circle cx="20" cy="21" r="1.5"></circle>
                                    <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                                </svg>
                            </div>
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Total Sales</span>
                                <span class="admin-stat-val num-sales"><?= h(format_peso($totalSales)) ?></span>
                            </div>
                        </a>
                    </section>

                    <!-- SECONDARY STATUS STRIP -->
                    <div class="admin-quick-strip">
                        <div class="admin-strip-pill">
                            <span>Pending Orders</span>
                            <strong><?= $pendingCount ?></strong>
                        </div>
                        <div class="admin-strip-pill">
                            <span>Processing Orders</span>
                            <strong><?= $processingCount ?></strong>
                        </div>
                        <div class="admin-strip-pill">
                            <span>Delivered Orders</span>
                            <strong><?= $deliveredCount ?></strong>
                        </div>
                        <div class="admin-strip-pill <?= $lowStockCount > 0 ? 'is-warning' : '' ?>">
                            <span>Low Stock Alerts</span>
                            <strong><?= $lowStockCount ?></strong>
                        </div>
                        <div class="admin-strip-pill">
                            <span>Book Categories</span>
                            <strong><?= $totalCategories ?></strong>
                        </div>
                    </div>

                    <!-- TWO CARDS: SALES OVERVIEW & RECENT ORDERS -->
                    <section class="admin-content-grid">
                        <!-- SALES OVERVIEW CHART -->
                        <div class="admin-chart-card">
                            <h2 class="admin-card-title">Sales Overview</h2>

                            <div class="admin-chart-wrap">
                                <svg class="admin-chart-svg" viewBox="0 0 <?= $chartW ?> <?= $chartH ?>" preserveAspectRatio="none">
                                    <defs>
                                        <linearGradient id="adminSalesGradient" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stop-color="#0863D5" stop-opacity="0.30"/>
                                            <stop offset="100%" stop-color="#0863D5" stop-opacity="0.02"/>
                                        </linearGradient>
                                    </defs>

                                    <?php for ($step = 0; $step <= 5; $step++): ?>
                                        <?php
                                            $yVal = ($step * 10);
                                            $currY = $plotY + $plotH - (($step / 5) * $plotH);
                                        ?>
                                        <line x1="<?= $plotX ?>" y1="<?= $currY ?>" x2="<?= $plotX + $plotW ?>" y2="<?= $currY ?>" stroke="#EEF2F6" stroke-width="1.2" />
                                        <text x="<?= $plotX - 10 ?>" y="<?= $currY + 4 ?>" text-anchor="end" font-size="11.5" font-family="Inter, sans-serif" fill="#64748B"><?= $yVal ?></text>
                                    <?php endfor; ?>

                                    <polygon points="<?= $polygonPoints ?>" fill="url(#adminSalesGradient)" />
                                    <polyline points="<?= $polylinePoints ?>" fill="none" stroke="#0863D5" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" />

                                    <?php foreach ($pointCoords as $pt): ?>
                                        <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4.5" fill="#0863D5" stroke="#FFFFFF" stroke-width="2" />
                                        <title><?= $pt['month'] ?>: <?= h(format_peso((float)$pt['val'])) ?></title>
                                    <?php endforeach; ?>

                                    <?php foreach ($pointCoords as $pt): ?>
                                        <text x="<?= $pt['x'] ?>" y="<?= $chartH - 8 ?>" text-anchor="middle" font-size="12" font-family="Inter, sans-serif" font-weight="500" fill="#10264C"><?= $pt['month'] ?></text>
                                    <?php endforeach; ?>
                                </svg>
                            </div>
                        </div>

                        <!-- RECENT ORDERS -->
                        <div class="admin-recent-card">
                            <div class="admin-card-header">
                                <h2 class="admin-card-title">Recent Orders</h2>
                                <a href="admin.php?tab=orders" class="admin-view-all-link">View All &rarr;</a>
                            </div>

                            <?php if (empty($recentOrders)): ?>
                                <div style="text-align:center;padding:36px 0;color:#64748B;">
                                    <p>No recent orders recorded.</p>
                                </div>
                            <?php else: ?>
                                <div class="admin-recent-list">
                                    <?php foreach ($recentOrders as $ord): ?>
                                        <?php
                                            $ref = format_admin_order_ref($ord);
                                            $badge = admin_status_badge((string)$ord['status']);
                                        ?>
                                        <div class="admin-recent-row">
                                            <div style="display:flex;align-items:center;gap:10px;">
                                                <span class="admin-order-ref"><?= h($ref) ?></span>
                                                <button type="button" class="admin-btn-view-order js-view-order-details" data-order-id="<?= (int)$ord['id'] ?>" title="View Order Details">View Details &rarr;</button>
                                            </div>
                                            <span class="admin-order-amt"><?= h(format_peso((float)$ord['total_amount'])) ?></span>
                                            <span class="admin-badge <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>

                    <!-- TWO MORE SECTIONS: BEST SELLERS & LOW STOCK ALERTS -->
                    <section class="admin-content-grid" style="margin-top:24px;">
                        <!-- BEST SELLERS -->
                        <div class="admin-card">
                            <div class="admin-card-header">
                                <h2 class="admin-card-title">Top Selling Titles</h2>
                                <a href="admin.php?tab=reports" class="admin-view-all-link">View Report &rarr;</a>
                            </div>
                            <div class="admin-table-scroll">
                                <table class="admin-table">
                                    <thead>
                                        <tr>
                                            <th>Book</th>
                                            <th>Units Sold</th>
                                            <th>Revenue</th>
                                            <th>In Stock</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($bestSellers as $bs): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= h((string)$bs['title']) ?></strong><br>
                                                    <small style="color:#64748b;"><?= h((string)$bs['author']) ?></small>
                                                </td>
                                                <td><span class="admin-badge badge-delivered"><?= (int)$bs['units_sold'] ?> sold</span></td>
                                                <td><strong><?= h(format_peso((float)$bs['total_revenue'])) ?></strong></td>
                                                <td><?= (int)$bs['stock'] ?> units</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- LOW STOCK ALERTS -->
                        <div class="admin-card">
                            <div class="admin-card-header">
                                <h2 class="admin-card-title">Low Stock Alerts (&le; 10 Units)</h2>
                                <a href="admin.php?tab=inventory" class="admin-view-all-link">Manage Stock &rarr;</a>
                            </div>
                            <?php if (empty($lowStockBooks)): ?>
                                <p style="padding:20px;color:#16a34a;font-weight:600;">&check; All book titles have sufficient inventory levels.</p>
                            <?php else: ?>
                                <div class="admin-table-scroll">
                                    <table class="admin-table">
                                        <thead>
                                            <tr>
                                                <th>Title</th>
                                                <th>Stock</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($lowStockBooks as $ls): ?>
                                                <tr>
                                                    <td><strong><?= h((string)$ls['title']) ?></strong></td>
                                                    <td>
                                                        <span class="admin-badge badge-cancelled"><?= (int)$ls['stock'] ?> left</span>
                                                    </td>
                                                    <td>
                                                        <form method="post" action="admin.php" style="display:inline-block;">
                                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="quick_stock_adjust">
                                                            <input type="hidden" name="tab" value="dashboard">
                                                            <input type="hidden" name="book_id" value="<?= (int)$ls['id'] ?>">
                                                            <button type="submit" name="stock_delta" value="25" class="admin-btn-sm">+25 Stock</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>

            <!-- ================================================================
                 TAB 2: BOOK MANAGEMENT
                 ================================================================ -->
            <?php elseif ($activeTab === 'books'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Book Management</h1>
                            <p class="admin-subpage-desc">Add, edit, upload covers, configure pricing, stock, and featured titles in catalog.</p>
                        </div>
                        <a href="#addNewBookForm" class="admin-btn-primary">+ Add New Book</a>
                    </div>

                    <!-- Search & Filter Bar -->
                    <div class="admin-filter-bar">
                        <form method="get" action="admin.php" class="admin-filter-form">
                            <input type="hidden" name="tab" value="books">
                            <input type="text" name="q" value="<?= h($searchQ) ?>" placeholder="Search by title, author, ISBN..." class="admin-input-search">
                            <select name="cat" class="admin-select-filter">
                                <option value="">All Categories</option>
                                <?php foreach ($allCategories as $c): ?>
                                    <option value="<?= h((string)$c['slug']) ?>" <?= $filterCat === $c['slug'] ? 'selected' : '' ?>><?= h((string)$c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="sort" class="admin-select-filter">
                                <option value="title" <?= $sortOpt === 'title' ? 'selected' : '' ?>>Sort by Title</option>
                                <option value="price_asc" <?= $sortOpt === 'price_asc' ? 'selected' : '' ?>>Price (Low &rarr; High)</option>
                                <option value="price_desc" <?= $sortOpt === 'price_desc' ? 'selected' : '' ?>>Price (High &rarr; Low)</option>
                                <option value="rating" <?= $sortOpt === 'rating' ? 'selected' : '' ?>>Highest Rated</option>
                            </select>
                            <button type="submit" class="admin-btn-secondary">Filter</button>
                            <?php if ($searchQ !== '' || $filterCat !== ''): ?>
                                <a href="admin.php?tab=books" class="admin-btn-clear">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <!-- Books Table -->
                    <div class="admin-card">
                        <div class="admin-table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Cover</th>
                                        <th>Title &amp; Author</th>
                                        <th>Category</th>
                                        <th>Price (₱)</th>
                                        <th>Stock</th>
                                        <th>Featured</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allBooks as $b): ?>
                                        <tr>
                                            <td>
                                                <img src="<?= h((string)$b['cover_image']) ?>" alt="Cover" class="admin-table-cover">
                                            </td>
                                            <td>
                                                <strong><?= h((string)$b['title']) ?></strong><br>
                                                <small style="color:#64748B;"><?= h((string)$b['author']) ?> &bull; ISBN: <?= h((string)$b['isbn']) ?></small>
                                            </td>
                                            <td><span class="admin-cat-pill"><?= h((string)$b['category_name']) ?></span></td>
                                            <form method="post" action="admin.php">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="update_book">
                                                <input type="hidden" name="tab" value="books">
                                                <input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>">
                                                <input type="hidden" name="title" value="<?= h((string)$b['title']) ?>">
                                                <input type="hidden" name="author" value="<?= h((string)$b['author']) ?>">
                                                <input type="hidden" name="category_id" value="<?= (int)$b['category_id'] ?>">
                                                <input type="hidden" name="isbn" value="<?= h((string)$b['isbn']) ?>">
                                                <input type="hidden" name="description" value="<?= h((string)$b['description']) ?>">
                                                <td><input type="number" step="0.01" name="price" value="<?= h((string)$b['price']) ?>" class="admin-inline-input" style="width:90px;"></td>
                                                <td><input type="number" name="stock" value="<?= (int)$b['stock'] ?>" class="admin-inline-input" style="width:75px;"></td>
                                                <td><input type="checkbox" name="is_featured" value="1" <?= (int)$b['is_featured'] === 1 ? 'checked' : '' ?>></td>
                                                <td style="display:flex;gap:6px;align-items:center;">
                                                    <button type="submit" class="admin-btn-sm" title="Quick Save Changes">Save</button>
                                            </form>
                                            <form method="post" action="admin.php" onsubmit="return confirm('Are you sure you want to delete &quot;<?= h(addslashes((string)$b['title'])) ?>&quot;?');">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_book">
                                                <input type="hidden" name="tab" value="books">
                                                <input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>">
                                                <button type="submit" class="admin-btn-del" title="Delete Book">&times;</button>
                                            </form>
                                                </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Add New Book Form -->
                    <div class="admin-card" id="addNewBookForm" style="margin-top:24px;">
                        <h2 class="admin-card-title" style="margin-bottom:16px;">Add New Book to Catalog</h2>
                        <form method="post" action="admin.php" enctype="multipart/form-data" class="admin-form-grid">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="add_book">
                            <input type="hidden" name="tab" value="books">

                            <div class="admin-field">
                                <label>Book Title <span style="color:#dc2626;">*</span></label>
                                <input type="text" name="title" required placeholder="e.g. Clean Architecture" class="admin-input">
                            </div>
                            <div class="admin-field">
                                <label>Author <span style="color:#dc2626;">*</span></label>
                                <input type="text" name="author" required placeholder="e.g. Robert C. Martin" class="admin-input">
                            </div>
                            <div class="admin-field">
                                <label>Category</label>
                                <select name="category_id" class="admin-input">
                                    <?php foreach ($allCategories as $cat): ?>
                                        <option value="<?= (int)$cat['id'] ?>"><?= h((string)$cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="admin-field">
                                <label>Price (PHP ₱) <span style="color:#dc2626;">*</span></label>
                                <input type="number" step="0.01" name="price" value="499.00" required class="admin-input">
                            </div>
                            <div class="admin-field">
                                <label>Initial Warehouse Stock <span style="color:#dc2626;">*</span></label>
                                <input type="number" name="stock" value="25" required class="admin-input">
                            </div>
                            <div class="admin-field">
                                <label>ISBN-13</label>
                                <input type="text" name="isbn" value="978-0134494166" class="admin-input">
                            </div>
                            <div class="admin-field">
                                <label>Upload Book Cover Image</label>
                                <input type="file" name="cover_file" accept="image/jpeg,image/png,image/webp,image/svg+xml" class="admin-input">
                            </div>
                            <div class="admin-field">
                                <label>Or Fallback Cover Image Path</label>
                                <input type="text" name="cover_image" value="assets/images/covers/deep-work.svg" class="admin-input">
                            </div>
                            <div class="admin-field" style="grid-column: 1 / -1;">
                                <label>Book Synopsis &amp; Description</label>
                                <textarea name="description" rows="3" class="admin-input" placeholder="Detailed book synopsis..."></textarea>
                            </div>
                            <div class="admin-field" style="grid-column: 1 / -1; display:flex; align-items:center; gap:8px;">
                                <input type="checkbox" name="is_featured" value="1" id="addBookFeatured">
                                <label for="addBookFeatured" style="font-size:14px;font-weight:600;cursor:pointer;">Feature this title on homepage showcase</label>
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <button type="submit" class="admin-btn-primary">+ Add Book to Store</button>
                            </div>
                        </form>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 3: CATEGORY MANAGEMENT
                 ================================================================ -->
            <?php elseif ($activeTab === 'categories'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Category Management</h1>
                            <p class="admin-subpage-desc">Organize store collections, genres, topics, and color badges.</p>
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:24px;">
                        <div class="admin-card">
                            <h2 class="admin-card-title" style="margin-bottom:16px;">Active Categories (<?= count($allCategories) ?>)</h2>
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Slug</th>
                                        <th>Books Count</th>
                                        <th>Accent</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allCategories as $c): ?>
                                        <tr>
                                            <td><strong><?= h((string)$c['name']) ?></strong></td>
                                            <td><code><?= h((string)$c['slug']) ?></code></td>
                                            <td><strong><?= (int)($c['book_count'] ?? 0) ?></strong> titles</td>
                                            <td>
                                                <span style="display:inline-block;width:20px;height:20px;border-radius:4px;background:<?= h((string)$c['accent_color']) ?>;vertical-align:middle;"></span>
                                            </td>
                                            <td>
                                                <form method="post" action="admin.php" onsubmit="return confirm('Delete category &quot;<?= h(addslashes((string)$c['name'])) ?>&quot;?');">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete_category">
                                                    <input type="hidden" name="tab" value="categories">
                                                    <input type="hidden" name="category_id" value="<?= (int)$c['id'] ?>">
                                                    <button type="submit" class="admin-btn-del" title="Delete Category">&times;</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="admin-card">
                            <h2 class="admin-card-title" style="margin-bottom:16px;">Create Category</h2>
                            <form method="post" action="admin.php" style="display:flex;flex-direction:column;gap:14px;">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="add_category">
                                <input type="hidden" name="tab" value="categories">

                                <div>
                                    <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Category Name</label>
                                    <input type="text" name="name" required placeholder="e.g. Manga &amp; Graphic Novels" class="admin-input">
                                </div>
                                <div>
                                    <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Description</label>
                                    <textarea name="description" rows="3" placeholder="Category summary..." class="admin-input"></textarea>
                                </div>
                                <div>
                                    <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Accent Color</label>
                                    <input type="color" name="accent_color" value="#0863D5" style="width:100%;height:38px;padding:2px;border:1px solid #CBD5E1;border-radius:8px;">
                                </div>
                                <button type="submit" class="admin-btn-primary">+ Add Category</button>
                            </form>
                        </div>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 4: CUSTOMER MANAGEMENT
                 ================================================================ -->
            <?php elseif ($activeTab === 'customers'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Customer Management</h1>
                            <p class="admin-subpage-desc">View registered customer profiles, lifetime spending, order history, and account status.</p>
                        </div>
                    </div>

                    <div class="admin-filter-bar">
                        <form method="get" action="admin.php" class="admin-filter-form">
                            <input type="hidden" name="tab" value="customers">
                            <input type="text" name="c_search" value="<?= h($customerSearch) ?>" placeholder="Search customer by name, email, or contact..." class="admin-input-search">
                            <button type="submit" class="admin-btn-secondary">Search</button>
                            <?php if ($customerSearch !== ''): ?>
                                <a href="admin.php?tab=customers" class="admin-btn-clear">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="admin-card">
                        <div class="admin-table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Customer ID</th>
                                        <th>Full Name</th>
                                        <th>Email Address</th>
                                        <th>Contact Number</th>
                                        <th>Orders</th>
                                        <th>Total Spent</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allCustomers as $cust): ?>
                                        <?php $cStatus = strtolower((string)($cust['status'] ?? 'active')); ?>
                                        <tr>
                                            <td>#CUST-<?= str_pad((string)$cust['id'], 4, '0', STR_PAD_LEFT) ?></td>
                                            <td><strong><?= h((string)$cust['full_name']) ?></strong></td>
                                            <td><?= h((string)$cust['email']) ?></td>
                                            <td><?= h((string)($cust['contact_number'] ?: '—')) ?></td>
                                            <td><span class="admin-badge badge-pending"><?= (int)$cust['order_count'] ?> Orders</span></td>
                                            <td><strong><?= h(format_peso((float)$cust['total_spent'])) ?></strong></td>
                                            <td>
                                                <span class="admin-badge <?= $cStatus === 'active' ? 'badge-delivered' : 'badge-cancelled' ?>">
                                                    <?= ucfirst($cStatus) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form method="post" action="admin.php" style="display:inline-block;">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="toggle_customer_status">
                                                    <input type="hidden" name="tab" value="customers">
                                                    <input type="hidden" name="user_id" value="<?= (int)$cust['id'] ?>">
                                                    <input type="hidden" name="status" value="<?= $cStatus === 'active' ? 'suspended' : 'active' ?>">
                                                    <button type="submit" class="admin-btn-sm" style="background:<?= $cStatus === 'active' ? '#ef4444' : '#16a34a' ?>;color:#fff;">
                                                        <?= $cStatus === 'active' ? 'Suspend' : 'Activate' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 5: ORDER MANAGEMENT
                 ================================================================ -->
            <?php elseif ($activeTab === 'orders'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Order Management</h1>
                            <p class="admin-subpage-desc">Review customer purchases, confirm/reject orders, and track fulfillment status.</p>
                        </div>
                    </div>

                    <!-- Status Filters -->
                    <div class="admin-tab-strip">
                        <a href="admin.php?tab=orders" class="admin-pill-link <?= $orderStatusFilter === '' ? 'is-active' : '' ?>">All Orders (<?= $totalOrders ?>)</a>
                        <a href="admin.php?tab=orders&status=pending" class="admin-pill-link <?= strtolower($orderStatusFilter) === 'pending' ? 'is-active' : '' ?>">Pending</a>
                        <a href="admin.php?tab=orders&status=confirmed" class="admin-pill-link <?= strtolower($orderStatusFilter) === 'confirmed' ? 'is-active' : '' ?>">Confirmed</a>
                        <a href="admin.php?tab=orders&status=processing" class="admin-pill-link <?= strtolower($orderStatusFilter) === 'processing' ? 'is-active' : '' ?>">Processing</a>
                        <a href="admin.php?tab=orders&status=shipped" class="admin-pill-link <?= strtolower($orderStatusFilter) === 'shipped' ? 'is-active' : '' ?>">Shipped</a>
                        <a href="admin.php?tab=orders&status=delivered" class="admin-pill-link <?= strtolower($orderStatusFilter) === 'delivered' ? 'is-active' : '' ?>">Delivered</a>
                        <a href="admin.php?tab=orders&status=cancelled" class="admin-pill-link <?= strtolower($orderStatusFilter) === 'cancelled' ? 'is-active' : '' ?>">Cancelled</a>
                    </div>

                    <div class="admin-card">
                        <div class="admin-table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Date</th>
                                        <th>Customer</th>
                                        <th>Shipping Address</th>
                                        <th>Payment</th>
                                        <th>Total</th>
                                        <th>Order Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allOrders as $ord): ?>
                                        <?php
                                            $ref = format_admin_order_ref($ord);
                                            $badge = admin_status_badge((string)$ord['status']);
                                        ?>
                                        <tr>
                                            <td><strong><?= h($ref) ?></strong></td>
                                            <td><?= h(date('M d, Y', strtotime((string)$ord['created_at']))) ?></td>
                                            <td>
                                                <strong><?= h((string)$ord['customer_name']) ?></strong><br>
                                                <small style="color:#64748B;"><?= h((string)$ord['customer_email']) ?></small>
                                            </td>
                                            <td style="max-width:200px;font-size:12.5px;color:#475569;"><?= h((string)$ord['shipping_address']) ?></td>
                                            <td>
                                                <div><?= h((string)$ord['payment_method']) ?></div>
                                                <?php
                                                $ordPayBg = match (strtolower((string)($ord['payment_status'] ?? 'unpaid'))) {
                                                    'paid' => 'background:#dcfce7;color:#15803d;',
                                                    'processing' => 'background:#dbeafe;color:#1d4ed8;',
                                                    'failed', 'cancelled' => 'background:#fee2e2;color:#b91c1c;',
                                                    default => 'background:#fef3c7;color:#b45309;',
                                                };
                                                ?>
                                                <small style="display:inline-block;padding:2px 6px;border-radius:4px;font-size:11px;font-weight:700;margin-top:2px;<?= $ordPayBg ?>">
                                                    <?= h((string)($ord['payment_status'] ?? 'Unpaid')) ?>
                                                </small>
                                            </td>
                                            <td><strong><?= h(format_peso((float)$ord['total_amount'])) ?></strong></td>
                                            <td><span class="admin-badge <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span></td>
                                            <td>
                                                <div style="display:flex;flex-direction:column;gap:6px;">
                                                    <button type="button" class="admin-btn-sm js-view-order-details" data-order-id="<?= (int)$ord['id'] ?>" style="background:#0863d5;color:#fff;border:none;padding:5px 8px;border-radius:6px;cursor:pointer;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:4px;width:100%;">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                        View Details
                                                    </button>
                                                    <form method="post" action="admin.php" style="display:flex;gap:4px;">
                                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="update_order_status">
                                                        <input type="hidden" name="tab" value="orders">
                                                        <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                                                        <select name="status" class="admin-inline-input" style="height:30px;font-size:11.5px;">
                                                            <?php foreach (['Pending', 'Confirmed', 'Processing', 'Shipped', 'Out for Delivery', 'Delivered', 'Cancelled'] as $stOpt): ?>
                                                                <option value="<?= $stOpt ?>" <?= $ord['status'] === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="admin-btn-sm">Set</button>
                                                    </form>
                                                    <?php if (strtolower((string)$ord['status']) === 'pending'): ?>
                                                        <form method="post" action="admin.php">
                                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="confirm_order">
                                                            <input type="hidden" name="tab" value="orders">
                                                            <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                                                            <button type="submit" class="admin-btn-sm" style="background:#16a34a;color:#fff;width:100%;">Confirm</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 6: INVENTORY MANAGEMENT
                 ================================================================ -->
            <?php elseif ($activeTab === 'inventory'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Inventory Management</h1>
                            <p class="admin-subpage-desc">Track real-time warehouse stock, prevent overselling, and quickly replenish book quantities.</p>
                        </div>
                    </div>

                    <!-- Inventory Summary Cards -->
                    <div class="admin-stats-row" style="margin-bottom:20px;">
                        <div class="admin-stat-card">
                            <div class="admin-stat-icon-circle icon-blue">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#0863D5" stroke-width="2.2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                            </div>
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Catalog Titles</span>
                                <span class="admin-stat-val"><?= number_format($totalBooks) ?></span>
                            </div>
                        </div>
                        <div class="admin-stat-card">
                            <div class="admin-stat-icon-circle icon-orange">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#FF8A00" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            </div>
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Low Stock (&le; 10 Units)</span>
                                <span class="admin-stat-val"><?= number_format($lowStockCount) ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="admin-card">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Cover</th>
                                    <th>Book Title</th>
                                    <th>Category</th>
                                    <th>Stock Level</th>
                                    <th>Status</th>
                                    <th>Quick Replenishment</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allBooks as $b): ?>
                                    <?php
                                        $stock = (int)$b['stock'];
                                        $isLow = $stock <= 10;
                                        $isOut = $stock === 0;
                                    ?>
                                    <tr>
                                        <td><img src="<?= h((string)$b['cover_image']) ?>" class="admin-table-cover" alt="Cover"></td>
                                        <td>
                                            <strong><?= h((string)$b['title']) ?></strong><br>
                                            <small style="color:#64748B;"><?= h((string)$b['author']) ?></small>
                                        </td>
                                        <td><?= h((string)$b['category_name']) ?></td>
                                        <td><strong><?= $stock ?></strong> units</td>
                                        <td>
                                            <?php if ($isOut): ?>
                                                <span class="admin-badge badge-cancelled">Out of Stock</span>
                                            <?php elseif ($isLow): ?>
                                                <span class="admin-badge badge-pending">Low Stock (&le;10)</span>
                                            <?php else: ?>
                                                <span class="admin-badge badge-delivered">In Stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="post" action="admin.php" style="display:flex;gap:4px;align-items:center;">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="quick_stock_adjust">
                                                <input type="hidden" name="tab" value="inventory">
                                                <input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>">
                                                <button type="submit" name="stock_delta" value="10" class="admin-btn-sm">+10</button>
                                                <button type="submit" name="stock_delta" value="25" class="admin-btn-sm">+25</button>
                                                <button type="submit" name="stock_delta" value="50" class="admin-btn-sm">+50</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 7: SALES & REPORTS
                 ================================================================ -->
            <?php elseif ($activeTab === 'reports'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Sales &amp; Financial Reports</h1>
                            <p class="admin-subpage-desc">Comprehensive store analytics, revenue performance, and best selling product rankings.</p>
                        </div>
                        <div style="display:flex;gap:8px;">
                            <button type="button" onclick="window.print()" class="admin-btn-secondary">&#128438; Print Report</button>
                        </div>
                    </div>

                    <!-- Metrics Grid -->
                    <div class="admin-stats-row" style="margin-bottom:24px;">
                        <div class="admin-stat-card">
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Total Store Sales</span>
                                <span class="admin-stat-val num-sales"><?= h(format_peso($totalSales)) ?></span>
                            </div>
                        </div>
                        <div class="admin-stat-card">
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Total Completed Orders</span>
                                <span class="admin-stat-val"><?= number_format($totalOrders) ?></span>
                            </div>
                        </div>
                        <div class="admin-stat-card">
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Average Order Value</span>
                                <span class="admin-stat-val"><?= h(format_peso($totalOrders > 0 ? $totalSales / $totalOrders : 0)) ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Top Sellers & Monthly Breakdown -->
                    <div style="display:grid;grid-template-columns:1.3fr 1fr;gap:24px;">
                        <div class="admin-card">
                            <h2 class="admin-card-title" style="margin-bottom:16px;">Best Selling Books</h2>
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Book Title</th>
                                        <th>Category</th>
                                        <th>Units Sold</th>
                                        <th>Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bestSellers as $bs): ?>
                                        <tr>
                                            <td><strong><?= h((string)$bs['title']) ?></strong></td>
                                            <td><?= h((string)$bs['category_name']) ?></td>
                                            <td><span class="admin-badge badge-delivered"><?= (int)$bs['units_sold'] ?> sold</span></td>
                                            <td><strong><?= h(format_peso((float)$bs['total_revenue'])) ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="admin-card">
                            <h2 class="admin-card-title" style="margin-bottom:16px;">Monthly Revenue (PHP)</h2>
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Month</th>
                                        <th>Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($chartData as $cd): ?>
                                        <tr>
                                            <td><strong><?= $cd['month'] ?></strong></td>
                                            <td><strong><?= h(format_peso((float)$cd['amount'])) ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 8: PAYMENT MANAGEMENT
                 ================================================================ -->
            <?php elseif ($activeTab === 'payments'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Payment Management</h1>
                            <p class="admin-subpage-desc">Track customer transactions, payment references, payment methods, and verify gateway transactions.</p>
                        </div>
                    </div>

                    <!-- Summary Cards -->
                    <div class="admin-stats-row" style="margin-bottom:24px;">
                        <div class="admin-stat-card">
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Online Payments (Paid)</span>
                                <span class="admin-stat-val num-sales"><?= h(format_peso($totalOnlineCollected)) ?></span>
                            </div>
                        </div>
                        <div class="admin-stat-card">
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Cash on Delivery (Paid)</span>
                                <span class="admin-stat-val num-sales"><?= h(format_peso($totalCodCollected)) ?></span>
                            </div>
                        </div>
                        <div class="admin-stat-card">
                            <div class="admin-stat-text">
                                <span class="admin-stat-label">Pending / Unpaid Orders</span>
                                <span class="admin-stat-val" style="color:#d97706;"><?= h(format_peso($totalPendingPayment)) ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="admin-card">
                        <div class="admin-table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Order Ref</th>
                                        <th>Customer</th>
                                        <th>Method</th>
                                        <th>Payment Ref / Session</th>
                                        <th>Amount</th>
                                        <th>Payment Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allPayments as $pay): ?>
                                        <tr>
                                            <td><strong><?= h(format_admin_order_ref($pay)) ?></strong></td>
                                            <td>
                                                <strong><?= h((string)$pay['customer_name']) ?></strong><br>
                                                <small style="color:#64748b;"><?= h((string)$pay['customer_email']) ?></small>
                                            </td>
                                            <td><strong><?= h((string)$pay['payment_method']) ?></strong></td>
                                            <td>
                                                <code style="font-size:11px;"><?= h((string)($pay['payment_reference'] ?: 'None')) ?></code>
                                            </td>
                                            <td><strong><?= h(format_peso((float)$pay['total_amount'])) ?></strong></td>
                                            <td>
                                                <?php
                                                $payStatusClass = match (strtolower((string)($pay['payment_status'] ?? 'unpaid'))) {
                                                    'paid' => 'badge-delivered',
                                                    'processing' => 'badge-processing',
                                                    'failed', 'cancelled' => 'badge-cancelled',
                                                    default => 'badge-pending',
                                                };
                                                ?>
                                                <span class="admin-badge <?= $payStatusClass ?>">
                                                    <?= h((string)($pay['payment_status'] ?? 'Unpaid')) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form method="post" action="admin.php" style="display:flex;gap:4px;">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="verify_payment">
                                                    <input type="hidden" name="tab" value="payments">
                                                    <input type="hidden" name="order_id" value="<?= (int)$pay['order_id'] ?>">
                                                    <input type="hidden" name="payment_reference" value="<?= h((string)$pay['payment_reference']) ?>">
                                                    <?php if (($pay['payment_status'] ?? '') !== 'Paid'): ?>
                                                        <button type="submit" name="payment_status" value="Paid" class="admin-btn-sm" style="background:#16a34a;color:#fff;">Mark Paid</button>
                                                    <?php else: ?>
                                                        <button type="submit" name="payment_status" value="Unpaid" class="admin-btn-sm" style="background:#f59e0b;color:#fff;">Mark Unpaid</button>
                                                    <?php endif; ?>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 9: NOTIFICATIONS
                 ================================================================ -->
            <?php elseif ($activeTab === 'notifications'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Store Notifications</h1>
                            <p class="admin-subpage-desc">Real-time alerts for incoming orders, payments, inventory alerts, and customer activity.</p>
                        </div>
                        <?php if ($unreadAdminNotifications > 0): ?>
                            <form method="post" action="admin.php">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="mark_all_notifications_read">
                                <input type="hidden" name="tab" value="notifications">
                                <button type="submit" class="admin-btn-secondary">Mark All as Read</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="admin-card">
                        <?php if (empty($adminNotifications)): ?>
                            <div style="text-align:center;padding:48px 24px;color:#64748B;">
                                <p style="font-size:16px;">No administrative notifications at this time.</p>
                            </div>
                        <?php else: ?>
                            <div class="admin-notifications-list">
                                <?php foreach ($adminNotifications as $notif): ?>
                                    <?php
                                        $notifOrderId = resolve_order_id_from_notif($notif, $pdo);
                                    ?>
                                    <div class="admin-notif-item <?= (int)$notif['is_read'] === 0 ? 'is-unread' : '' ?>">
                                        <div class="admin-notif-dot"></div>
                                        <div class="admin-notif-body">
                                            <div class="admin-notif-title-row">
                                                <strong><?= h((string)$notif['title']) ?></strong>
                                                <small style="color:#94a3b8;"><?= h((string)$notif['created_at']) ?></small>
                                            </div>
                                            <p class="admin-notif-msg"><?= h((string)$notif['message']) ?></p>
                                            <?php if ($notifOrderId > 0): ?>
                                                <a href="admin.php?tab=notifications&view_order_id=<?= $notifOrderId ?>" class="admin-notif-link js-view-order-details" data-order-id="<?= $notifOrderId ?>">View Details &rarr;</a>
                                            <?php elseif (!empty($notif['link'])): ?>
                                                <a href="<?= h((string)$notif['link']) ?>" class="admin-notif-link">View Details &rarr;</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 10: ADMIN PROFILE
                 ================================================================ -->
            <?php elseif ($activeTab === 'profile'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Admin Profile</h1>
                            <p class="admin-subpage-desc">Manage store administrator credentials, email, and contact information.</p>
                        </div>
                    </div>

                    <div class="admin-card" style="max-width:600px;">
                        <h2 class="admin-card-title" style="margin-bottom:16px;">Profile Information</h2>
                        <form method="post" action="admin.php" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:14px;">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_profile">
                            <input type="hidden" name="tab" value="profile">

                            <!-- Admin Profile Picture Upload & Preview -->
                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Profile Picture</label>
                                <div style="display:flex;align-items:center;gap:18px;">
                                    <div style="width:96px;height:96px;max-width:100px;max-height:100px;border-radius:50%;overflow:hidden;background:#e2e8f0;flex-shrink:0;box-shadow:0 3px 10px rgba(0,0,0,0.15);">
                                        <?php if (!empty($currentUser['profile_image']) && file_exists(__DIR__ . '/' . $currentUser['profile_image'])): ?>
                                            <img src="<?= h($currentUser['profile_image']) ?>" alt="Admin Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">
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

                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Administrator Name</label>
                                <input type="text" name="full_name" class="admin-input" value="<?= h((string)$currentUser['full_name']) ?>" required>
                            </div>
                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Admin Email Address</label>
                                <input type="email" name="email" class="admin-input" value="<?= h((string)$currentUser['email']) ?>" required>
                            </div>
                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Contact Number</label>
                                <input type="text" name="contact_number" class="admin-input" value="<?= h((string)($currentUser['contact_number'] ?? '')) ?>" placeholder="e.g. 09171234567">
                            </div>
                            <div>
                                <button type="submit" class="admin-btn-primary">Save Profile Changes</button>
                            </div>
                        </form>
                    </div>
                </div>

            <!-- ================================================================
                 TAB 11: CHANGE PASSWORD
                 ================================================================ -->
            <?php elseif ($activeTab === 'change_password'): ?>
                <div class="admin-subpage-wrap">
                    <div class="admin-subpage-head">
                        <div>
                            <h1 class="admin-page-title">Change Password</h1>
                            <p class="admin-subpage-desc">Update your administrator account password securely.</p>
                        </div>
                    </div>

                    <div class="admin-card" style="max-width:500px;">
                        <h2 class="admin-card-title" style="margin-bottom:16px;">Security &amp; Credentials</h2>
                        <form method="post" action="admin.php" style="display:flex;flex-direction:column;gap:14px;">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="change_password">
                            <input type="hidden" name="tab" value="change_password">

                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Current Password</label>
                                <input type="password" name="current_password" class="admin-input" required autocomplete="current-password">
                            </div>
                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">New Password (Min. 6 characters)</label>
                                <input type="password" name="new_password" class="admin-input" minlength="6" required autocomplete="new-password">
                            </div>
                            <div>
                                <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Confirm New Password</label>
                                <input type="password" name="confirm_password" class="admin-input" minlength="6" required autocomplete="new-password">
                            </div>
                            <div>
                                <button type="submit" class="admin-btn-primary">Update Password</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- =========================================================================
         ADMIN ORDER DETAILS MODAL
         ========================================================================= -->
    <div id="adminOrderModal" class="admin-modal-backdrop" aria-hidden="true" role="dialog" aria-labelledby="adminOrderModalTitle">
        <div class="admin-modal-dialog">
            <!-- MODAL HEADER -->
            <div class="admin-modal-header">
                <div class="admin-modal-header-left">
                    <div class="admin-modal-icon-badge">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                    </div>
                    <div>
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <h2 id="adminOrderModalTitle" class="admin-modal-title">Order #<span id="modalOrderRef">Loading...</span></h2>
                            <span id="modalStatusBadge" class="admin-badge badge-pending">Pending</span>
                        </div>
                        <p id="modalOrderTimestamp" class="admin-modal-subtitle">Retrieving order details...</p>
                    </div>
                </div>
                <button type="button" id="adminOrderModalClose" class="admin-modal-close" aria-label="Close Order Details">&times;</button>
            </div>

            <!-- MODAL BODY -->
            <div class="admin-modal-body">
                <!-- Loading State -->
                <div id="modalLoadingState" class="admin-modal-loading">
                    <div class="admin-modal-spinner"></div>
                    <p style="font-size:14px;font-weight:500;">Loading complete order information...</p>
                </div>

                <!-- Error State -->
                <div id="modalErrorState" class="admin-modal-error" style="display:none;">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <h3 style="margin:12px 0 6px 0;font-size:16px;color:#1e293b;">Unable to Load Order</h3>
                    <p id="modalErrorMessage" style="color:#64748b;font-size:13.5px;max-width:400px;margin-bottom:16px;">The requested order could not be found or a network error occurred.</p>
                    <button type="button" id="modalRetryBtn" class="admin-btn-secondary">Retry</button>
                </div>

                <!-- Content State -->
                <div id="modalContentState" class="admin-modal-content" style="display:none;">
                    
                    <!-- Action Flash Notice inside Modal -->
                    <div id="modalActionNotice" class="admin-modal-notice" style="display:none;"></div>

                    <!-- 2-COL GRID: CUSTOMER & PAYMENT -->
                    <div class="admin-modal-grid">
                        <!-- SECTION B: CUSTOMER INFORMATION -->
                        <div class="admin-modal-card">
                            <div class="admin-modal-card-head">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0863d5" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                <h3>Customer Information</h3>
                            </div>
                            <div class="admin-modal-card-body">
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Full Name:</span>
                                    <strong id="modalCustomerName" class="admin-detail-val">-</strong>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Email Address:</span>
                                    <span id="modalCustomerEmail" class="admin-detail-val">-</span>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Contact Number:</span>
                                    <span id="modalCustomerPhone" class="admin-detail-val">-</span>
                                </div>
                                <div class="admin-detail-row" style="align-items:flex-start;">
                                    <span class="admin-detail-label">Delivery Address:</span>
                                    <span id="modalCustomerAddress" class="admin-detail-val" style="line-height:1.45;">-</span>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION D: PAYMENT INFORMATION -->
                        <div class="admin-modal-card">
                            <div class="admin-modal-card-head">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#16b96a" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                                <h3>Payment Information</h3>
                            </div>
                            <div class="admin-modal-card-body">
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Payment Method:</span>
                                    <strong id="modalPaymentMethod" class="admin-detail-val">-</strong>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Payment Status:</span>
                                    <span id="modalPaymentStatus" class="admin-detail-val">-</span>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Reference No.:</span>
                                    <code id="modalPaymentRef" class="admin-detail-code">-</code>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Transaction Date:</span>
                                    <span id="modalPaymentDate" class="admin-detail-val">-</span>
                                </div>
                                <div class="admin-detail-row" id="modalPaymentDetailsRow" style="display:none;align-items:flex-start;">
                                    <span class="admin-detail-label">Gateway Details:</span>
                                    <span id="modalPaymentDetails" class="admin-detail-val" style="font-size:12px;color:#64748b;">-</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION C: ORDER ITEMS -->
                    <div class="admin-modal-card" style="margin-top:16px;">
                        <div class="admin-modal-card-head">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                            <h3>Purchased Books &amp; Items</h3>
                            <span id="modalItemsCount" class="admin-modal-pill" style="margin-left:auto;">0 Items</span>
                        </div>
                        <div class="admin-modal-table-wrap">
                            <table class="admin-modal-table">
                                <thead>
                                    <tr>
                                        <th style="width:55px;">Cover</th>
                                        <th>Book Details</th>
                                        <th style="text-align:center;width:75px;">Qty</th>
                                        <th style="text-align:right;width:110px;">Unit Price</th>
                                        <th style="text-align:right;width:120px;">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody id="modalItemsTableBody">
                                    <!-- Dynamic rows -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- 2-COL BOTTOM ROW: ADMIN ACTIONS & ORDER SUMMARY -->
                    <div class="admin-modal-grid" style="margin-top:16px;align-items:start;">
                        <!-- SECTION F: ADMIN ACTIONS -->
                        <div class="admin-modal-card">
                            <div class="admin-modal-card-head">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                <h3>Admin Order Actions</h3>
                            </div>
                            <div class="admin-modal-card-body">
                                <p style="font-size:12.5px;color:#64748b;margin-bottom:12px;">Quickly advance this order's status or cancel to restore inventory:</p>
                                
                                <!-- Quick Buttons -->
                                <div class="admin-modal-action-btns">
                                    <button type="button" class="admin-act-btn btn-act-confirm" id="modalBtnConfirm" title="Confirm this order">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        Confirm Order
                                    </button>
                                    <button type="button" class="admin-act-btn btn-act-processing" id="modalBtnProcessing" title="Mark order as processing">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                        Mark as Processing
                                    </button>
                                    <button type="button" class="admin-act-btn btn-act-complete" id="modalBtnComplete" title="Mark order as completed/delivered">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        Mark as Completed
                                    </button>
                                    <button type="button" class="admin-act-btn btn-act-cancel" id="modalBtnCancel" title="Cancel order and revert stock">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                                        Cancel Order
                                    </button>
                                </div>

                                <!-- Custom Status Dropdown Form -->
                                <div class="admin-modal-status-select-wrap">
                                    <label style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;display:block;">Or set custom status:</label>
                                    <div style="display:flex;gap:8px;">
                                        <select id="modalStatusSelect" class="admin-inline-input" style="flex:1;height:36px;font-size:13px;">
                                            <option value="Pending">Pending</option>
                                            <option value="Confirmed">Confirmed</option>
                                            <option value="Processing">Processing</option>
                                            <option value="Shipped">Shipped</option>
                                            <option value="Out for Delivery">Out for Delivery</option>
                                            <option value="Delivered">Delivered (Completed)</option>
                                            <option value="Cancelled">Cancelled</option>
                                        </select>
                                        <button type="button" id="modalBtnUpdateStatus" class="admin-btn-secondary" style="height:36px;padding:0 14px;">Update</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION E: ORDER SUMMARY -->
                        <div class="admin-modal-card">
                            <div class="admin-modal-card-head">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#071b40" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                                <h3>Order Financial Summary</h3>
                            </div>
                            <div class="admin-modal-card-body">
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Items Subtotal:</span>
                                    <span id="modalSummarySubtotal" class="admin-detail-val">₱0.00</span>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Shipping &amp; Handling:</span>
                                    <span id="modalSummaryShipping" class="admin-detail-val">₱0.00</span>
                                </div>
                                <div class="admin-detail-row">
                                    <span class="admin-detail-label">Discount Applied:</span>
                                    <span id="modalSummaryDiscount" class="admin-detail-val" style="color:#16b96a;">₱0.00</span>
                                </div>
                                <div class="admin-summary-total-row">
                                    <span>Grand Total:</span>
                                    <strong id="modalSummaryTotal">₱0.00</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- MODAL FOOTER -->
            <div class="admin-modal-footer">
                <button type="button" class="admin-btn-secondary" id="modalPrintBtn" style="display:inline-flex;align-items:center;gap:6px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                    Print Order Slip
                </button>
                <button type="button" class="admin-btn-primary" id="modalCloseBtn" style="padding:0 24px;">Close</button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Sidebar toggle for mobile
            const toggle = document.getElementById('adminSidebarToggle');
            const sidebar = document.getElementById('adminSidebar');
            toggle?.addEventListener('click', () => {
                sidebar?.classList.toggle('is-open');
            });

            // ORDER DETAILS MODAL CONTROLLER
            const modal = document.getElementById('adminOrderModal');
            const modalClose = document.getElementById('adminOrderModalClose');
            const modalFooterClose = document.getElementById('modalCloseBtn');
            const modalRetryBtn = document.getElementById('modalRetryBtn');
            const modalPrintBtn = document.getElementById('modalPrintBtn');

            const loadingState = document.getElementById('modalLoadingState');
            const errorState = document.getElementById('modalErrorState');
            const contentState = document.getElementById('modalContentState');
            const errorMessage = document.getElementById('modalErrorMessage');
            const actionNotice = document.getElementById('modalActionNotice');

            // Quick Action Buttons
            const btnConfirm = document.getElementById('modalBtnConfirm');
            const btnProcessing = document.getElementById('modalBtnProcessing');
            const btnComplete = document.getElementById('modalBtnComplete');
            const btnCancel = document.getElementById('modalBtnCancel');
            const btnUpdateStatus = document.getElementById('modalBtnUpdateStatus');
            const statusSelect = document.getElementById('modalStatusSelect');

            const csrfToken = '<?= h(csrf_token()) ?>';
            let currentOrderId = null;

            function escapeHtml(str) {
                if (!str) return '';
                const div = document.createElement('div');
                div.textContent = str;
                return div.innerHTML;
            }

            function getStatusBadgeInfo(status) {
                const s = (status || '').toLowerCase();
                if (s === 'delivered') return { class: 'badge-delivered', label: 'Delivered' };
                if (s === 'confirmed') return { class: 'badge-delivered', label: 'Confirmed' };
                if (s === 'processing') return { class: 'badge-shipped', label: 'Processing' };
                if (s === 'shipped') return { class: 'badge-shipped', label: 'Shipped' };
                if (s === 'out for delivery') return { class: 'badge-shipped', label: 'Out for Delivery' };
                if (s === 'cancelled') return { class: 'badge-cancelled', label: 'Cancelled' };
                return { class: 'badge-pending', label: status || 'Pending' };
            }

            function getPaymentBadgeHtml(status) {
                const s = (status || '').toLowerCase();
                let bg = 'background:#fef3c7;color:#b45309;';
                if (s === 'paid') bg = 'background:#dcfce7;color:#15803d;';
                else if (s === 'processing') bg = 'background:#dbeafe;color:#1d4ed8;';
                else if (s === 'failed' || s === 'cancelled') bg = 'background:#fee2e2;color:#b91c1c;';
                return `<span style="display:inline-block;padding:2px 8px;border-radius:4px;font-size:11.5px;font-weight:700;${bg}">${escapeHtml(status || 'Unpaid')}</span>`;
            }

            function showNotice(msg, isSuccess = true) {
                if (!actionNotice) return;
                actionNotice.textContent = msg;
                actionNotice.className = 'admin-modal-notice ' + (isSuccess ? 'is-success' : 'is-error');
                actionNotice.style.display = 'block';
                setTimeout(() => {
                    actionNotice.style.display = 'none';
                }, 6000);
            }

            window.openOrderModal = function(orderId) {
                if (!orderId || !modal) return;
                currentOrderId = parseInt(orderId, 10);

                // Show modal & prevent background scroll
                modal.classList.add('is-active');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';

                // Display loading state
                loadingState.style.display = 'flex';
                errorState.style.display = 'none';
                contentState.style.display = 'none';
                if (actionNotice) actionNotice.style.display = 'none';

                // Clear previous titles
                document.getElementById('modalOrderRef').textContent = '#' + currentOrderId;
                document.getElementById('modalOrderTimestamp').textContent = 'Loading order data...';

                // Fetch details
                fetch(`admin.php?ajax=get_order_details&order_id=${encodeURIComponent(currentOrderId)}`)
                    .then(r => r.json())
                    .then(res => {
                        if (!res || !res.success || !res.data) {
                            throw new Error(res?.error || 'Failed to retrieve order details.');
                        }
                        renderOrderDetails(res.data);
                    })
                    .catch(err => {
                        loadingState.style.display = 'none';
                        contentState.style.display = 'none';
                        errorState.style.display = 'flex';
                        errorMessage.textContent = err.message || 'Network error occurred while fetching order details.';
                    });
            };

            function renderOrderDetails(data) {
                const order = data.order || {};
                const cust = data.customer || {};
                const items = data.items || [];
                const pay = data.payment || {};
                const sum = data.summary || {};

                // A. ORDER INFORMATION
                document.getElementById('modalOrderRef').textContent = order.reference || ('#' + order.id);
                document.getElementById('modalOrderTimestamp').textContent = `Placed on ${order.date} at ${order.time}`;
                
                const badgeInfo = getStatusBadgeInfo(order.status);
                const badgeEl = document.getElementById('modalStatusBadge');
                badgeEl.className = 'admin-badge ' + badgeInfo.class;
                badgeEl.textContent = badgeInfo.label;

                // B. CUSTOMER INFORMATION
                document.getElementById('modalCustomerName').textContent = cust.name || 'Guest Customer';
                document.getElementById('modalCustomerEmail').textContent = cust.email || 'N/A';
                document.getElementById('modalCustomerPhone').textContent = cust.contact || 'N/A';
                document.getElementById('modalCustomerAddress').textContent = cust.address || 'Standard Delivery Address';

                // D. PAYMENT INFORMATION
                document.getElementById('modalPaymentMethod').textContent = pay.method || 'Cash on Delivery';
                document.getElementById('modalPaymentStatus').innerHTML = getPaymentBadgeHtml(pay.status);
                document.getElementById('modalPaymentRef').textContent = pay.reference || 'N/A';
                document.getElementById('modalPaymentDate').textContent = pay.transaction_date || order.date;

                const detRow = document.getElementById('modalPaymentDetailsRow');
                const detEl = document.getElementById('modalPaymentDetails');
                if (pay.details && Object.keys(pay.details).length > 0) {
                    const extraParts = [];
                    if (pay.details.mode) extraParts.push(`Mode: ${pay.details.mode}`);
                    if (pay.details.card_brand) extraParts.push(`Brand: ${pay.details.card_brand}`);
                    if (pay.details.masked_card) extraParts.push(`Card: ${pay.details.masked_card}`);
                    if (pay.details.gcash_number) extraParts.push(`GCash: ${pay.details.gcash_number}`);
                    if (pay.details.account) extraParts.push(`Account: ${pay.details.account}`);
                    detEl.textContent = extraParts.join(' • ');
                    detRow.style.display = 'flex';
                } else {
                    detRow.style.display = 'none';
                }

                // C. ORDER ITEMS
                document.getElementById('modalItemsCount').textContent = `${items.length} ${items.length === 1 ? 'Item' : 'Items'}`;
                const tbody = document.getElementById('modalItemsTableBody');
                tbody.innerHTML = '';

                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:20px;color:#94a3b8;">No items listed for this order.</td></tr>';
                } else {
                    items.forEach(it => {
                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td>
                                <img src="${escapeHtml(it.cover_image)}" alt="${escapeHtml(it.title)}" class="admin-modal-book-thumb" onerror="this.src='assets/images/covers/deep-work.svg'">
                            </td>
                            <td>
                                <strong style="color:#0f172a;display:block;font-size:13.5px;">${escapeHtml(it.title)}</strong>
                                <small style="color:#64748b;font-size:12px;">by ${escapeHtml(it.author || 'Author')}</small>
                            </td>
                            <td style="text-align:center;">
                                <span class="admin-modal-pill">${parseInt(it.quantity, 10)}</span>
                            </td>
                            <td style="text-align:right;color:#475569;font-weight:500;">
                                ${escapeHtml(it.formatted_unit_price)}
                            </td>
                            <td style="text-align:right;font-weight:700;color:#0f172a;">
                                ${escapeHtml(it.formatted_subtotal)}
                            </td>
                        `;
                        tbody.appendChild(tr);
                    });
                }

                // E. ORDER FINANCIAL SUMMARY
                document.getElementById('modalSummarySubtotal').textContent = sum.formatted_subtotal || '₱0.00';
                document.getElementById('modalSummaryShipping').textContent = sum.formatted_shipping_fee || '₱0.00';
                document.getElementById('modalSummaryDiscount').textContent = sum.formatted_discount || '₱0.00';
                document.getElementById('modalSummaryTotal').textContent = sum.formatted_grand_total || '₱0.00';

                // F. ADMIN ACTIONS
                statusSelect.value = order.status || 'Pending';
                
                // Adjust button disabled states
                const stLower = (order.status || '').toLowerCase();
                btnConfirm.disabled = (stLower === 'confirmed' || stLower === 'delivered' || stLower === 'cancelled');
                btnProcessing.disabled = (stLower === 'processing' || stLower === 'delivered' || stLower === 'cancelled');
                btnComplete.disabled = (stLower === 'delivered' || stLower === 'cancelled');
                btnCancel.disabled = (stLower === 'cancelled');

                loadingState.style.display = 'none';
                errorState.style.display = 'none';
                contentState.style.display = 'block';
            }

            function closeOrderModal() {
                if (!modal) return;
                modal.classList.remove('is-active');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                currentOrderId = null;
            }

            // Status Update AJAX Submission
            function submitModalStatusAction(actionType, explicitStatus = '') {
                if (!currentOrderId) return;

                const formData = new FormData();
                formData.append('ajax', 'update_order_status_modal');
                formData.append('csrf_token', csrfToken);
                formData.append('order_id', currentOrderId);
                formData.append('action_type', actionType);
                if (explicitStatus) {
                    formData.append('status', explicitStatus);
                }

                fetch('admin.php', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(res => {
                    if (!res || !res.success) {
                        throw new Error(res?.error || 'Failed to update order status.');
                    }
                    showNotice(res.message, true);
                    if (res.data) {
                        renderOrderDetails(res.data);
                    }
                })
                .catch(err => {
                    showNotice(err.message, false);
                });
            }

            // Quick button events
            btnConfirm?.addEventListener('click', () => submitModalStatusAction('confirm_order'));
            btnProcessing?.addEventListener('click', () => submitModalStatusAction('mark_processing'));
            btnComplete?.addEventListener('click', () => submitModalStatusAction('mark_completed'));
            btnCancel?.addEventListener('click', () => {
                if (confirm('Are you sure you want to cancel this order? This will cancel the order and return the purchased books into store inventory.')) {
                    submitModalStatusAction('cancel_order');
                }
            });
            btnUpdateStatus?.addEventListener('click', () => {
                const targetStatus = statusSelect.value;
                if (targetStatus === 'Cancelled' && !confirm('Are you sure you want to set status to Cancelled? Stock will be restored.')) {
                    return;
                }
                submitModalStatusAction('custom_update', targetStatus);
            });

            // Close events
            modalClose?.addEventListener('click', closeOrderModal);
            modalFooterClose?.addEventListener('click', closeOrderModal);
            modalRetryBtn?.addEventListener('click', () => {
                if (currentOrderId) openOrderModal(currentOrderId);
            });

            // Backdrop click closes
            modal?.addEventListener('click', (e) => {
                if (e.target === modal) closeOrderModal();
            });

            // Escape key closes
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modal.classList.contains('is-active')) {
                    closeOrderModal();
                }
            });

            // Print button handler
            modalPrintBtn?.addEventListener('click', () => {
                window.print();
            });

            // Delegate all .js-view-order-details clicks
            document.addEventListener('click', (e) => {
                const trigger = e.target.closest('.js-view-order-details');
                if (!trigger) return;

                e.preventDefault();
                const oid = trigger.getAttribute('data-order-id');
                if (oid) {
                    openOrderModal(oid);
                }
            });

            // Auto-open if view_order_id is in GET parameters
            const autoViewOrderId = <?= isset($_GET['view_order_id']) ? (int)$_GET['view_order_id'] : 0 ?>;
            if (autoViewOrderId > 0) {
                openOrderModal(autoViewOrderId);
            }
        });
    </script>
</body>
</html>
