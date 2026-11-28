<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if ($name === '' || $email === '' || $subject === '' || $message === '') {
        $flashError = 'Please complete all fields before submitting your message.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, $subject, $message]);
        $flashSuccess = 'Thank you, ' . $name . '! Your message has been received by our bookstore support team.';
    }
}

$pageTitle = 'Contact Us - Online Books Store Management System';
$activePage = 'contact';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="section-container">
        <h1>Contact Us</h1>
        <p>Have a question about an order, bulk academic requests, or book recommendations? Reach out anytime.</p>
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

        <div class="two-col-grid">
            <div class="panel-card">
                <h2 style="margin-top:0;">Send Us a Message</h2>
                <form method="post" action="contact.php" style="display:flex;flex-direction:column;gap:14px;">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Your Name</label>
                        <input type="text" name="name" required class="form-control" style="width:100%;" placeholder="Juan Dela Cruz">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Email Address</label>
                        <input type="email" name="email" required class="form-control" style="width:100%;" placeholder="you@example.com">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Subject</label>
                        <input type="text" name="subject" required class="form-control" style="width:100%;" placeholder="Order inquiry or book request">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Message</label>
                        <textarea name="message" rows="4" required class="form-control" style="width:100%;" placeholder="How can we help you today?"></textarea>
                    </div>
                    <button type="submit" class="btn-gold" style="padding:12px;">Send Message</button>
                </form>
            </div>

            <div class="panel-card">
                <span class="category-pill">Customer Support</span>
                <h2 style="margin:12px 0;">Bookstore Help Desk</h2>
                <p style="color:var(--slate-700);line-height:1.7;">
                    Our library &amp; bookstore team responds to inquiries within 24 hours. Whether you're tracking a shipment or requesting a rare edition, we're delighted to assist.
                </p>
                <div style="margin-top:20px;display:flex;flex-direction:column;gap:12px;">
                    <div class="meta-box">
                        <small>Email Support</small>
                        <strong>support@onlinebookstore.ph</strong>
                    </div>
                    <div class="meta-box">
                        <small>Operating Hours</small>
                        <strong>Monday – Saturday, 9:00 AM – 6:00 PM</strong>
                    </div>
                    <div class="meta-box">
                        <small>Storefront Location</small>
                        <strong>Manila Literary Hub, Metro Manila</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
