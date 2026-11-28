<?php
declare(strict_types=1);

$pageTitle = 'Shop Books - Online Books Store Management System';
$activePage = 'shop';

require_once __DIR__ . '/includes/header.php';

$q = trim((string)($_GET['q'] ?? ''));
$categorySlug = trim((string)($_GET['category'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'featured'));

$categories = get_all_categories($pdo);
$books = search_books($pdo, $q, $categorySlug, $sort);
?>

<section class="page-banner">
    <div class="section-container">
        <h1>Shop Books</h1>
        <p>Browse our complete collection of bestsellers, timeless classics, finance guides, and technical essentials.</p>
    </div>
</section>

<main class="page-main">
    <div class="section-container">
        <form action="shop.php" method="get" class="toolbar-card">
            <div class="filter-group">
                <input
                    type="text"
                    name="q"
                    value="<?= h($q) ?>"
                    placeholder="Search title, author, or ISBN..."
                    class="form-control"
                    style="min-width:240px;"
                >
                <select name="category" class="form-control" aria-label="Filter by category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= h((string)$cat['slug']) ?>" <?= $categorySlug === $cat['slug'] ? 'selected' : '' ?>>
                            <?= h((string)$cat['name']) ?> (<?= (int)$cat['book_count'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="sort" class="form-control" aria-label="Sort books">
                    <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Sort: Featured</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                    <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Highest Rated</option>
                    <option value="title" <?= $sort === 'title' ? 'selected' : '' ?>>Title (A-Z)</option>
                </select>
            </div>
            <div class="filter-group">
                <button type="submit" class="btn-navy">Apply Filters</button>
                <?php if ($q !== '' || $categorySlug !== '' || $sort !== 'featured'): ?>
                    <a href="shop.php" class="btn-outline-navy">Reset</a>
                <?php endif; ?>
            </div>
        </form>

        <p style="margin:0 0 18px;font-size:14px;color:var(--slate-700);">
            Showing <strong><?= count($books) ?></strong> book<?= count($books) === 1 ? '' : 's' ?>
            <?php if ($q !== ''): ?> matching "<strong><?= h($q) ?></strong>"<?php endif; ?>
        </p>

        <?php if (empty($books)): ?>
            <div class="panel-card" style="text-align:center;padding:48px 24px;">
                <h2 style="margin-top:0;">No matching books found</h2>
                <p style="color:var(--slate-500);margin-bottom:20px;">Try clearing your search filter or exploring another category.</p>
                <a href="shop.php" class="btn-gold">Browse All Books</a>
            </div>
        <?php else: ?>
            <div class="books-grid-4">
                <?php foreach ($books as $book): ?>
                    <article class="book-card">
                        <a href="book.php?id=<?= (int)$book['id'] ?>" class="book-cover-frame">
                            <img src="<?= h((string)$book['cover_image']) ?>" alt="<?= h((string)$book['title']) ?> cover" class="book-cover-img">
                        </a>
                        <div class="book-card-body">
                            <div class="book-card-title-wrap">
                                <h3 class="book-card-title">
                                    <a href="book.php?id=<?= (int)$book['id'] ?>"><?= h((string)$book['title']) ?></a>
                                </h3>
                                <span class="book-card-author"><?= h((string)$book['author']) ?></span>
                            </div>
                            <div class="book-card-footer">
                                <div class="book-price-rating">
                                    <div class="book-price"><?= h(format_peso((float)$book['price'])) ?></div>
                                    <div class="book-rating">
                                        <?= render_star_rating((float)$book['rating']) ?>
                                        <span><?= number_format((float)$book['rating'], 1) ?></span>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="btn-card-cart js-add-to-cart"
                                    data-book-id="<?= (int)$book['id'] ?>"
                                    aria-label="Add <?= h((string)$book['title']) ?> to cart"
                                    title="Add to Cart"
                                >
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
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
