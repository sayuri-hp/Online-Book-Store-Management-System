document.addEventListener('DOMContentLoaded', () => {
    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const mainNav = document.getElementById('mainNav');

    if (mobileMenuBtn && mainNav) {
        mobileMenuBtn.addEventListener('click', () => {
            const isOpen = mainNav.classList.toggle('open');
            mobileMenuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    const cartBadge = document.getElementById('navCartCount');
    const toastContainer = document.getElementById('toastContainer');

    function showToast(message) {
        if (!toastContainer) return;
        const toast = document.createElement('div');
        toast.className = 'toast-item';
        toast.innerHTML = `<span>${message}</span><a href="cart.php" style="color:#f5c518;font-weight:700;text-decoration:underline;">View Cart</a>`;
        toastContainer.appendChild(toast);
        setTimeout(() => {
            toast.remove();
        }, 3200);
    }

    document.querySelectorAll('.js-add-to-cart').forEach((btn) => {
        btn.addEventListener('click', async (event) => {
            event.preventDefault();
            const bookId = Number(btn.getAttribute('data-book-id') || 0);
            const qtyInput = document.getElementById('detailQuantity');
            const quantity = qtyInput ? Math.max(1, Number(qtyInput.value || 1)) : 1;
            if (!bookId) return;

            btn.disabled = true;
            try {
                const response = await fetch('api/cart.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'add', book_id: bookId, quantity }),
                });
                const data = await response.json();
                if (data.ok && data.cart) {
                    if (cartBadge) {
                        cartBadge.textContent = String(data.cart.count);
                    }
                    showToast(data.message || 'Book added to cart.');
                }
            } catch (err) {
                console.error('Cart error:', err);
            } finally {
                btn.disabled = false;
            }
        });
    });

    // Interactive hero dots (preserves exact screenshot state on default active dot)
    const heroDots = document.querySelectorAll('.hero-dot');
    const heroTitle = document.getElementById('heroTitle');
    const heroSubtitle = document.getElementById('heroSubtitle');
    const heroSlides = [
        {
            title: 'Discover Your<br>Next Favorite Book',
            subtitle: 'Shop, Read, and Explore a World of Knowledge Online.',
        },
        {
            title: 'Curated Bestsellers<br>& Timeless Classics',
            subtitle: 'Handpicked fiction, finance, science, and self-growth titles.',
        },
        {
            title: 'Discover Your<br>Next Favorite Book',
            subtitle: 'Shop, Read, and Explore a World of Knowledge Online.',
        },
        {
            title: 'Fast & Reliable<br>Online Book Ordering',
            subtitle: 'Browse categories, track orders, and manage your library effortlessly.',
        },
        {
            title: 'Build Your Personal<br>Reading Collection',
            subtitle: 'Exclusive reads and everyday essentials delivered to your door.',
        },
    ];

    heroDots.forEach((dot, idx) => {
        dot.addEventListener('click', () => {
            heroDots.forEach((d) => d.classList.remove('active'));
            dot.classList.add('active');
            const slide = heroSlides[idx];
            if (slide && heroTitle && heroSubtitle) {
                heroTitle.innerHTML = slide.title;
                heroSubtitle.textContent = slide.subtitle;
            }
        });
    });
});
