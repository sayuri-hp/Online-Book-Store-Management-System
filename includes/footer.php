<?php
declare(strict_types=1);
?>
<footer class="site-footer">
    <div class="footer-container">
        <div class="footer-brand">
            <div class="footer-logo-row">
                <span class="footer-icon" aria-hidden="true">
                    <svg viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 12C6 9.79086 7.79086 8 10 8H24C28.4183 8 32 11.5817 32 16V48C28.5 45 23.5 43.5 18 43.5H10C7.79086 43.5 6 41.7091 6 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                        <path d="M58 12C58 9.79086 56.2091 8 54 8H40C35.5817 8 32 11.5817 32 16V48C35.5 45 40.5 43.5 46 43.5H54C56.2091 43.5 58 41.7091 58 39.5V12Z" stroke="#f5c518" stroke-width="4" stroke-linejoin="round"/>
                    </svg>
                </span>
                <div>
                    <strong>Online Books Store</strong><br>
                    <span>Management System</span>
                </div>
            </div>
            <p class="footer-tagline">Curating timeless knowledge, modern bestsellers, and seamless online book management.</p>
        </div>

        <div class="footer-links">
            <h4>Explore</h4>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="shop.php">Shop Books</a></li>
                <li><a href="categories.php">Categories</a></li>
                <li><a href="about.php">About Us</a></li>
                <li><a href="contact.php">Contact Us</a></li>
            </ul>
        </div>

        <div class="footer-links">
            <h4>Customer Care</h4>
            <ul>
                <li><a href="cart.php">Shopping Cart</a></li>
                <li><a href="login.php">Sign In / Register</a></li>
                <li><a href="customer_dashboard.php">Customer Dashboard</a></li>
                <li><a href="admin.php">Store Management</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> Online Books Store Management System. All rights reserved.</p>
    </div>
</footer>

<script src="assets/js/app.js?v=1.0"></script>
</body>
</html>
