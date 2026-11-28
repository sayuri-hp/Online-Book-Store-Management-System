<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$pdo = $pdo ?? get_db();
restore_remembered_session($pdo);
$pageTitle = $pageTitle ?? 'Online Books Store Management System';
$activePage = $activePage ?? 'home';
$searchQuery = $searchQuery ?? (string)($_GET['q'] ?? '');
$cartCount = get_cart_count();
$currentUser = get_logged_in_user();
$profileHref = 'login.php';
if ($currentUser) {
    $profileHref = ($currentUser['role'] === 'admin') ? 'admin.php' : 'customer_dashboard.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/styles.css?v=1.0">
</head>
<body class="<?= h($bodyClass ?? '') ?>">
<header class="site-header">
    <div class="nav-container">
        <a href="index.php" class="brand-logo" aria-label="Online Books Store Management System Home">
            <span class="brand-icon" aria-hidden="true">
                <svg viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M6 12C6 9.79086 7.79086 8 10 8H24C28.4183 8 32 11.5817 32 16V48C28.5 45 23.5 43.5 18 43.5H10C7.79086 43.5 6 41.7091 6 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                    <path d="M58 12C58 9.79086 56.2091 8 54 8H40C35.5817 8 32 11.5817 32 16V48C35.5 45 40.5 43.5 46 43.5H54C56.2091 43.5 58 41.7091 58 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                    <path d="M12 16.5C15.5 15 20.5 15.2 25 17.5M12 24.5C15.5 23 20.5 23.2 25 25.5M12 32.5C15.5 31 20.5 31.2 25 33.5" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                    <path d="M52 16.5C48.5 15 43.5 15.2 39 17.5M52 24.5C48.5 23 43.5 23.2 39 25.5M52 32.5C48.5 31 43.5 31.2 39 33.5" stroke="#f5c518" stroke-width="2.8" stroke-linecap="round"/>
                    <path d="M3 15V45.5C3 47.433 4.567 49 6.5 49H23.5C27 49 29.8 50.5 32 52.5C34.2 50.5 37 49 40.5 49H57.5C59.433 49 61 47.433 61 45.5V15" stroke="#f5c518" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            <span class="brand-text">
                <span>Online Books Store</span>
                <span>Management System</span>
            </span>
        </a>

        <button class="mobile-menu-btn" type="button" aria-label="Toggle navigation menu" aria-expanded="false" id="mobileMenuBtn">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
        </button>

        <nav class="main-nav" id="mainNav" aria-label="Primary Navigation">
            <a href="index.php" class="nav-link <?= $activePage === 'home' ? 'active' : '' ?>">Home</a>
            <a href="shop.php" class="nav-link <?= $activePage === 'shop' ? 'active' : '' ?>">Shop Books</a>
            <a href="categories.php" class="nav-link <?= $activePage === 'categories' ? 'active' : '' ?>">Categories</a>
            <a href="about.php" class="nav-link <?= $activePage === 'about' ? 'active' : '' ?>">About Us</a>
            <a href="contact.php" class="nav-link <?= $activePage === 'contact' ? 'active' : '' ?>">Contact Us</a>
        </nav>

        <div class="nav-actions">
            <form action="shop.php" method="get" class="nav-search-form" role="search">
                <input
                    type="search"
                    name="q"
                    value="<?= h($searchQuery) ?>"
                    placeholder="Search books..."
                    aria-label="Search books"
                    class="nav-search-input"
                >
                <button type="submit" class="nav-search-btn" aria-label="Search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="7.5"></circle>
                        <line x1="16.5" y1="16.5" x2="21" y2="21"></line>
                    </svg>
                </button>
            </form>

            <a href="cart.php" class="nav-cart-link" aria-label="Shopping Cart">
                <svg class="nav-cart-svg" viewBox="0 0 28 26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2 3H5.5L8.5 17.5H22.5L25.5 7H6.8"></path>
                    <circle cx="10.5" cy="22" r="1.8" fill="currentColor" stroke="none"></circle>
                    <circle cx="20.5" cy="22" r="1.8" fill="currentColor" stroke="none"></circle>
                </svg>
                <span class="cart-badge" id="navCartCount"><?= $cartCount ?></span>
            </a>

            <a href="<?= h($profileHref) ?>" class="nav-profile-link" aria-label="<?= $currentUser ? h($currentUser['full_name']) . ' Account' : 'Sign In' ?>" title="<?= $currentUser ? h($currentUser['full_name']) : 'Sign In / Register' ?>" style="width:40px;height:40px;border-radius:50%;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;">
                <?php if ($currentUser && !empty($currentUser['profile_image']) && file_exists(__DIR__ . '/../' . $currentUser['profile_image'])): ?>
                    <img src="<?= h($currentUser['profile_image']) ?>" alt="Avatar" style="width:40px;height:40px;border-radius:50%;object-fit:cover;display:block;">
                <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="width:24px;height:24px;">
                        <circle cx="12" cy="8.5" r="3.6"></circle>
                        <path d="M5.2 19.2C5.9 15.9 8.6 14 12 14C15.4 14 18.1 15.9 18.8 19.2C17 20.6 14.6 21.4 12 21.4C9.4 21.4 7 20.6 5.2 19.2Z"></path>
                    </svg>
                <?php endif; ?>
            </a>
        </div>
    </div>
</header>
<div id="toastContainer" class="toast-container" aria-live="polite"></div>
