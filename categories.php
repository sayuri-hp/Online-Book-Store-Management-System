<?php
declare(strict_types=1);

$pageTitle = 'Categories - Online Books Store Management System';
$activePage = 'categories';

require_once __DIR__ . '/includes/header.php';

$categories = get_all_categories($pdo);
?>

<section class="page-banner">
    <div class="section-container">
        <h1>Explore Book Categories</h1>
        <p>Find your next read by subject, from personal mastery and behavioral finance to epic science fiction and literary classics.</p>
    </div>
</section>

<main class="page-main">
    <div class="section-container">
        <div class="category-grid">
            <?php foreach ($categories as $cat): ?>
                <article class="category-card">
                    <span class="category-pill"><?= (int)$cat['book_count'] ?> Book<?= (int)$cat['book_count'] === 1 ? '' : 's' ?> Available</span>
                    <h2 style="margin:0;font-size:1.3rem;color:var(--navy-900);"><?= h((string)$cat['name']) ?></h2>
                    <p style="margin:0;color:var(--slate-700);font-size:14px;flex:1;"><?= h((string)$cat['description']) ?></p>
                    <div style="padding-top:8px;">
                        <a href="shop.php?category=<?= urlencode((string)$cat['slug']) ?>" class="btn-gold">
                            Browse Collection &rarr;
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
