<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$bookId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('
    SELECT b.*, c.name AS category_name, c.slug AS category_slug
    FROM books b
    JOIN categories c ON b.category_id = c.id
    WHERE b.id = ?
');
$stmt->execute([$bookId]);
$book = $stmt->fetch();

if (!$book) {
    header('Location: shop.php');
    exit;
}

$pageTitle = $book['title'] . ' - Online Books Store Management System';
$activePage = 'shop';

require_once __DIR__ . '/includes/header.php';

$relStmt = $pdo->prepare('SELECT * FROM books WHERE id != ? ORDER BY is_featured DESC, rating DESC LIMIT 4');
$relStmt->execute([$bookId]);
$relatedBooks = $relStmt->fetchAll();
?>

<main class="page-main">
    <div class="section-container">
        <p style="margin:0 0 18px;font-size:14px;color:var(--slate-500);">
            <a href="index.php">Home</a> /
            <a href="shop.php?category=<?= urlencode((string)$book['category_slug']) ?>"><?= h((string)$book['category_name']) ?></a> /
            <strong style="color:var(--navy-900);"><?= h((string)$book['title']) ?></strong>
        </p>

        <div class="book-detail-layout">
            <div class="book-detail-cover">
                <img src="<?= h((string)$book['cover_image']) ?>" alt="<?= h((string)$book['title']) ?> cover">
            </div>

            <div>
                <span class="category-pill"><?= h((string)$book['category_name']) ?></span>
                <h1 style="margin:12px 0 6px;font-family:'Playfair Display',Georgia,serif;font-size:2.2rem;color:var(--navy-900);">
                    <?= h((string)$book['title']) ?>
                </h1>
                <p style="margin:0 0 14px;font-size:1.05rem;color:var(--slate-700);">
                    by <strong><?= h((string)$book['author']) ?></strong>
                </p>

                <div style="display:flex;align-items:center;gap:12px;margin-bottom:18px;">
                    <?= render_star_rating((float)$book['rating']) ?>
                    <strong><?= number_format((float)$book['rating'], 1) ?></strong>
                    <span style="color:var(--slate-500);font-size:14px;">(<?= number_format((int)$book['reviews_count']) ?> reader reviews)</span>
                </div>

                <div style="font-size:2rem;font-weight:800;color:var(--navy-900);margin-bottom:18px;">
                    <?= h(format_peso((float)$book['price'])) ?>
                </div>

                <p style="color:var(--slate-700);line-height:1.7;margin:0 0 22px;">
                    <?= h((string)$book['description']) ?>
                </p>

                <div class="meta-grid">
                    <div class="meta-box">
                        <small>ISBN-13</small>
                        <strong><?= h((string)$book['isbn']) ?></strong>
                    </div>
                    <div class="meta-box">
                        <small>Pages / Year</small>
                        <strong><?= (int)$book['pages'] ?> pgs &bull; <?= (int)$book['published_year'] ?></strong>
                    </div>
                    <div class="meta-box">
                        <small>Availability</small>
                        <strong style="color:<?= (int)$book['stock'] > 0 ? 'var(--emerald-600)' : 'var(--red-600)' ?>;">
                            <?= (int)$book['stock'] > 0 ? (int)$book['stock'] . ' in stock' : 'Out of Stock' ?>
                        </strong>
                    </div>
                </div>

                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin-top:24px;">
                    <label for="detailQuantity" style="font-weight:600;font-size:14px;">Qty:</label>
                    <input
                        id="detailQuantity"
                        type="number"
                        min="1"
                        max="<?= max(1, (int)$book['stock']) ?>"
                        value="1"
                        class="form-control"
                        style="width:86px;"
                    >
                    <button
                        type="button"
                        class="btn-gold js-add-to-cart"
                        data-book-id="<?= (int)$book['id'] ?>"
                        style="padding:12px 28px;font-size:15px;"
                    >
                        Add to Shopping Cart
                    </button>
                    <a href="cart.php" class="btn-outline-navy">Go to Cart</a>
                </div>
            </div>
        </div>

        <section style="margin-top:44px;">
            <h2 style="margin:0 0 18px;font-size:1.5rem;color:var(--navy-900);">You May Also Like</h2>
            <div class="books-grid-4">
                <?php foreach ($relatedBooks as $rel): ?>
                    <article class="book-card">
                        <a href="book.php?id=<?= (int)$rel['id'] ?>" class="book-cover-frame">
                            <img src="<?= h((string)$rel['cover_image']) ?>" alt="<?= h((string)$rel['title']) ?> cover" class="book-cover-img">
                        </a>
                        <div class="book-card-body">
                            <div class="book-card-title-wrap">
                                <h3 class="book-card-title"><a href="book.php?id=<?= (int)$rel['id'] ?>"><?= h((string)$rel['title']) ?></a></h3>
                                <span class="book-card-author"><?= h((string)$rel['author']) ?></span>
                            </div>
                            <div class="book-card-footer">
                                <div class="book-price-rating">
                                    <div class="book-price"><?= h(format_peso((float)$rel['price'])) ?></div>
                                    <div class="book-rating">
                                        <?= render_star_rating((float)$rel['rating']) ?>
                                        <span><?= number_format((float)$rel['rating'], 1) ?></span>
                                    </div>
                                </div>
                                <button type="button" class="btn-card-cart js-add-to-cart" data-book-id="<?= (int)$rel['id'] ?>" aria-label="Add <?= h((string)$rel['title']) ?> to cart">
                                    <svg viewBox="0 0 26 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 3H5.2L7.9 15.8H20.8L23.4 6.5H6.3"></path>
                                        <circle cx="9.8" cy="20.2" r="1.7" fill="currentColor" stroke="none"></circle>
                                        <circle cx="19.2" cy="20.2" r="1.7" fill="currentColor" stroke="none"></circle>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
