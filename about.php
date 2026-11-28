<?php
declare(strict_types=1);

$pageTitle = 'About Us - Online Books Store Management System';
$activePage = 'about';

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="section-container">
        <h1>About Online Books Store Management System</h1>
        <p>Connecting curious minds with curated bestsellers, timeless literature, and modern inventory management.</p>
    </div>
</section>

<main class="page-main">
    <div class="section-container">
        <div class="two-col-grid">
            <div class="panel-card">
                <span class="category-pill">Our Mission</span>
                <h2 style="margin:12px 0;">A World of Knowledge, Effortlessly Managed</h2>
                <p style="color:var(--slate-700);line-height:1.7;">
                    The Online Books Store Management System combines a warm, welcoming reader storefront with an organized inventory, ordering, and category management engine. Whether you are building habits with James Clear, exploring behavioral finance with Morgan Housel, or traveling to Arrakis with Frank Herbert, every title is curated for quality and clarity.
                </p>
                <div style="margin-top:20px;display:flex;gap:12px;flex-wrap:wrap;">
                    <a href="shop.php" class="btn-gold">Shop Books &rarr;</a>
                    <a href="categories.php" class="btn-outline-navy">Explore Categories</a>
                </div>
            </div>

            <div class="panel-card">
                <span class="category-pill">Platform Highlights</span>
                <h2 style="margin:12px 0;">Built for Readers &amp; Storekeepers</h2>
                <ul style="color:var(--slate-700);line-height:1.9;padding-left:18px;margin:0;">
                    <li><strong>Smart Catalog Search:</strong> Instant search across titles, authors, categories, and ISBNs.</li>
                    <li><strong>Seamless Shopping Cart:</strong> Live cart count updates, flexible quantities, and instant checkout.</li>
                    <li><strong>Reader Accounts:</strong> Track your order history and manage deliveries effortlessly.</li>
                    <li><strong>Store Inventory Control:</strong> Real-time stock updates, featured book curation, and order fulfillment.</li>
                </ul>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
