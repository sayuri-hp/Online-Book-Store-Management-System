<?php
declare(strict_types=1);

$pageTitle = 'Online Books Store Management System';
$activePage = 'home';
$bodyClass = 'home-page';

require_once __DIR__ . '/includes/header.php';

$featuredBooks = get_featured_books($pdo, 5);
?>

<main>
    <!-- Hero Section -->
    <section class="hero-section" aria-label="Featured Bookstore Hero">
        <img
            src="assets/images/hero-library.jpg"
            alt="Cozy library bookshelves with stacked hardcover books and Good Books Good Mood mug"
            class="hero-bg-image"
        >
        <div class="hero-overlay" aria-hidden="true"></div>

        <div class="hero-container">
            <div class="hero-content">
                <h1 class="hero-title" id="heroTitle">
                    Discover Your<br>Next Favorite Book
                </h1>
                <p class="hero-subtitle" id="heroSubtitle">
                    Shop, Read, and Explore a World of Knowledge Online.
                </p>
                <div class="hero-buttons">
                    <a href="shop.php" class="btn-hero-primary">
                        <span>Shop Now</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="categories.php" class="btn-hero-secondary">
                        Explore Collection
                    </a>
                </div>
            </div>
        </div>

        <!-- Curved White Bottom Arch Transition -->
        <div class="hero-arch-wrap" aria-hidden="true">
            <svg class="hero-arch-svg" viewBox="0 0 1440 48" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M0,48 C420,4 1020,4 1440,48 L1440,48 L0,48 Z" fill="#ffffff"/>
            </svg>
        </div>

        <!-- 5 Carousel Indicator Dots -->
        <div class="hero-dots" role="tablist" aria-label="Hero Highlights">
            <button type="button" class="hero-dot dot-gold-sm" aria-label="Highlight 1"></button>
            <button type="button" class="hero-dot dot-gold-md" aria-label="Highlight 2"></button>
            <button type="button" class="hero-dot dot-gold-lg active" aria-label="Highlight 3"></button>
            <button type="button" class="hero-dot" aria-label="Highlight 4"></button>
            <button type="button" class="hero-dot" aria-label="Highlight 5"></button>
        </div>
    </section>

    <!-- Featured Books Section -->
    <section class="featured-section" aria-labelledby="featuredBooksHeading">
        <div class="section-container">
            <div class="section-header-bar">
                <div class="section-title-decorator">
                    <span class="gold-line-left" aria-hidden="true"></span>
                    <h2 id="featuredBooksHeading" class="section-heading">Featured Books</h2>
                    <span class="gold-line-right" aria-hidden="true"></span>
                </div>
                <a href="shop.php" class="view-all-link">
                    <span>View All</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            <div class="books-grid-5">
                <?php foreach ($featuredBooks as $book): ?>
                    <?php
                        $cardTitle = truncate_card_title((string)$book['title'], 34);
                        $showAuthor = (int)$book['show_author_on_card'] === 1;
                    ?>
                    <article class="book-card">
                        <a href="book.php?id=<?= (int)$book['id'] ?>" class="book-cover-frame" title="<?= h((string)$book['title']) ?>">
                            <img
                                src="<?= h((string)$book['cover_image']) ?>"
                                alt="<?= h((string)$book['title']) ?> cover"
                                class="book-cover-img"
                                loading="eager"
                            >
                        </a>

                        <div class="book-card-body">
                            <div class="book-card-title-wrap">
                                <h3 class="book-card-title">
                                    <a href="book.php?id=<?= (int)$book['id'] ?>" title="<?= h((string)$book['title']) ?>">
                                        <?= h($cardTitle) ?>
                                    </a>
                                </h3>
                                <?php if ($showAuthor): ?>
                                    <span class="book-card-author"><?= h((string)$book['author']) ?></span>
                                <?php endif; ?>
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
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
