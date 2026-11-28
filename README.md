# Online Book Store Management System

A web-based commercial application designed to centralize and automate bookstore retail operations, digital catalog browsing, shopping cart fulfillment, interactive Philippine Standard Geographic Code (PSGC) address validation, multi-channel payment processing, live 6-stage order tracking, and administrative business analytics.

---

## 1. Project Overview

The **Online Book Store Management System** delivers a robust, secure, and responsive platform with separate, role-protected portals for **Customers** and **Administrators**:

- **Customer Storefront & Modules:**
  - Catalog browsing, real-time search (by Title, Author, Category, ISBN), genre filtering, and price sorting.
  - Comprehensive book details view with ratings, stock indicators, and synopsis.
  - Interactive shopping cart retaining items across guest and authenticated sessions.
  - **Mandatory Customer Login:** Enforced before order placement with server-side validation and clear notification (`Please sign in to your account before placing an order.`).
  - **PSGC Delivery Address Selection:** Searchable, cascading dropdowns for Philippine Province, City/Municipality, and Barangay.
  - **Multi-Option Payment Selection:** Clickable cards with official brand assets for Credit/Debit Cards (Visa/Mastercard), GCash, Maya, and Cash on Delivery (COD).
  - **Customer Dashboard:** Real-time 6-stage order tracking (Placed $\rightarrow$ Confirmed $\rightarrow$ Processing $\rightarrow$ Shipped $\rightarrow$ Out for Delivery $\rightarrow$ Delivered), profile management with custom avatar picture upload, itemized order history, wishlist favorites, address book, payment transaction receipts, notifications, and password updates.

- **Administrator Portal:**
  - **Executive Dashboard:** Live metrics (Total Books, Categories, Customers, Orders, and Total Sales), dynamic monthly SVG sales line chart, recent orders table, top selling books, and low-stock alerts.
  - **Book Management:** Full CRUD operations, cover art file uploads (`uploads/covers/`), ISBN, pricing in PHP, and homepage featured showcase toggles.
  - **Category Management:** Genre taxonomy, custom color accents, and book count counters.
  - **Customer Management:** Account directory, lifetime orders count, total spent, and Active/Suspended status toggling.
  - **Order Management:** Status filtering (Pending, Confirmed, Processing, Shipped, Delivered, Cancelled) with one-click Confirm/Reject actions and automatic stock restoration upon cancellation.
  - **Inventory Management:** Real-time warehouse stock tracking with instant $+10$, $+25$, $+50$ replenishment buttons and negative stock prevention.
  - **Sales & Reports:** Revenue summaries, best-selling product rankings, average order value, and clean print/export formatting (`window.print()`).
  - **Payment Management:** Audit log of all transactions, PayMongo session references, and payment status verification.
  - **Notifications:** Administrative alerts for orders, payments, low stock warnings, and registrations with *Mark All as Read*.
  - **Admin Profile & Password:** Secure account settings with profile picture upload and BCRYPT password updates.

---

## 2. Technologies Used

- **Server-Side Language:** Native PHP 8.x (Session management, PDO prepared statements, BCRYPT password hashing, CSRF validation, secure file uploads)
- **Database Engine:** MySQL 8.x / MariaDB (InnoDB, Foreign Key Constraints, Transactions) with SQLite dynamic fallback
- **Frontend Presentation:** HTML5, CSS3, JavaScript (Vanilla ES6+), Google Fonts (Inter)
- **Design System:** Custom Responsive Corporate Palette — Navy Blue (`#071B40`, `#0B213F`), Gold (`#FFC629`, `#D5910F`), Cream (`#FAF6EE`), and White
- **Geographic Data Standards:** Philippine Standard Geographic Code (PSGC) API with local fallback
- **Payment Processing:** Cash on Delivery (COD) and PayMongo Hosted Checkout API integration (Card, GCash, Maya)

---

## 3. Final Folder Structure

```
ONLINE_BOOK_STORE/
│
├── frontend/                     # Presentation assets and client-side code
│   ├── assets/
│   │   ├── css/                  # Stylesheets (style.css, checkout.css, dashboard.css, admin_dashboard.css)
│   │   ├── js/                   # Client scripts (app.js, psgc-address.js)
│   │   └── images/               # Vectors, brand logos, fallback covers
│   └── uploads/                  # User uploads (uploads/covers/, uploads/avatars/)
│
├── backend/                      # Server-side business logic and configuration
│   ├── includes/
│   │   ├── auth.php              # Session management, RBAC guards, CSRF tokens
│   │   ├── config.php            # Environment loader and database connection constants
│   │   ├── db.php                # Centralized PDO database singleton and schema migrations
│   │   ├── functions.php         # Utility helpers, cart logic, notification recorders
│   │   ├── header.php            # Storefront navigation and responsive header
│   │   ├── footer.php            # Storefront footer and links
│   │   └── paymongo.php          # PayMongo API client and webhook verification
│   ├── api/                      # REST endpoints for PSGC address proxying and cart operations
│   └── data/                     # Local session and database fallback storage
│
├── database/                     # Authoritative single consolidated database SQL
│   └── Database.sql              # Single consolidated MySQL database dump (online_bookstore)
│
├── documentation/                # Complete academic project documentation
│   ├── Online_Book_Store_Documentation.docx   # Fully formatted, editable Word documentation
│   └── Online_Book_Store_Documentation.pdf    # Print-ready submission PDF
│
├── screenshots/                  # Real system screenshots captured from Chrome
│   ├── customer/                 # 17 customer and public module screenshots
│   ├── admin/                    # 12 administrator console screenshots
│   └── database/                 # MySQL tables overview and high-resolution ERD diagram
│
├── index.php                     # Storefront public homepage
├── shop.php                      # Catalog browsing, filtering, and search
├── book.php                      # Book overview and details
├── cart.php                      # Shopping cart management
├── checkout.php                  # Checkout with PSGC addresses & payment selection
├── login.php                     # Customer and Administrator authentication
├── register.php                  # New customer registration
├── customer_dashboard.php        # Customer portal (10 modules)
├── admin.php                     # Administrator executive console (12 modules)
├── payment_callback.php          # PayMongo redirect handler
├── paymongo_webhook.php          # Secure server-to-server webhook handler
├── README.md                     # Setup, running, and architecture guide
└── .gitignore                    # Version control exclusions
```

---

## 4. Single Centralized Database Configuration

- **Database Name:** `online_bookstore`
- **SQL Dump File:** `database/Database.sql`
- **Centralized Database Connection:** Managed by `backend/includes/db.php` (`get_db()` PDO singleton).
- Both Customer and Administrator portals connect to the exact same MySQL database instance.

### MySQL Schema Highlights (9 Normalized Tables)
1. `users`: Customer and administrator authentication, roles, contact numbers, and profile avatars.
2. `categories`: Book genre classifications with custom color accents and slug routing.
3. `books`: Book catalog, ISBN, PHP prices, stock count, ratings, and featured flags.
4. `orders`: Order headers with PSGC shipping addresses, totals, statuses, and payment methods.
5. `order_items`: Line items linking orders to books with unit prices and quantities.
6. `user_addresses`: Customer address book with default address flags and PSGC codes.
7. `wishlists`: Customer book favorites with unique user-book constraint.
8. `notifications`: In-app alerts for orders, payments, stock alerts, and customer activity.
9. `payments`: Payment transaction logs, gateway references, and audit records.

---

## 5. Profile Picture Specifications

- **Sidebar Avatar:** Exactly **70x70px**, circular (`border-radius: 50%`), `object-fit: cover`, `overflow: hidden`.
- **Profile Preview:** Maximum **100x100px** (rendered at 96x96px), circular, subtle shadow.
- **Top Header Avatar:** Exactly **40x40px**, circular (`border-radius: 50%`), `object-fit: cover`.
- **Upload Validation:** Strict MIME-type checking (`image/jpeg`, `image/png`, `image/webp` via `finfo_file`), 5MB maximum file size, cryptographically randomized unique filenames, stored securely in `uploads/avatars/`.

---

## 6. XAMPP Setup & Running Instructions

### Step 1: Launch XAMPP Services
1. Open the **XAMPP Control Panel**.
2. Click **Start** for **Apache** (runs on Port `80`).
3. Click **Start** for **MySQL** (runs on Port `3306`).

### Step 2: Import Database in phpMyAdmin
1. Open Google Chrome and visit `http://localhost/phpmyadmin/`.
2. Click **Databases** tab.
3. Enter database name: `online_bookstore` with collation `utf8mb4_unicode_ci` and click **Create**.
4. Select `online_bookstore` on the left sidebar.
5. Click the **Import** tab at the top.
6. Click **Choose File** and select `database/Database.sql` from your project folder:
   `c:\xampp\htdocs\mysystem\ONLINE_BOOK_STORE\database\Database.sql`
7. Click **Import** at the bottom.

### Step 3: Verified Google Chrome Localhost URLs

- **Storefront Homepage:**
  ```
  http://localhost/mysystem/ONLINE_BOOK_STORE/index.php
  ```
- **Customer Login:**
  ```
  http://localhost/mysystem/ONLINE_BOOK_STORE/login.php
  ```
- **Customer Dashboard:**
  ```
  http://localhost/mysystem/ONLINE_BOOK_STORE/customer_dashboard.php
  ```
- **Administrator Login:**
  ```
  http://localhost/mysystem/ONLINE_BOOK_STORE/login.php?role=admin
  ```
- **Administrator Dashboard:**
  ```
  http://localhost/mysystem/ONLINE_BOOK_STORE/admin.php
  ```

---

## 7. How to Run Using Built-in PHP Server in VS Code (Alternative)

If you are running the project directly in VS Code terminal:

```powershell
# 1. Open Terminal in VS Code and navigate to the project directory:
cd c:\xampp\htdocs\mysystem\ONLINE_BOOK_STORE

# 2. Start the PHP development server on port 8000:
php -S 127.0.0.1:8000
```

Then open Google Chrome and navigate to:
```
http://127.0.0.1:8000/index.php
```

---

## 8. Existing Account Credentials (PRESERVED)

All existing user records and credentials have been strictly preserved:

### Administrator Account
- **Role:** Administrator (`admin`)
- **Email:** `admin@bookstore.com`
- **Password:** `admin123`
- **Access URL:** `http://localhost/mysystem/ONLINE_BOOK_STORE/login.php?role=admin`
- **Authorized Area:** Admin Dashboard (`admin.php`)

### Customer Accounts
- **Account 1 (Default Customer):**
  - **Role:** Customer (`customer`)
  - **Email:** `reader@bookstore.com`
  - **Password:** `reader123`
  - **Authorized Area:** Storefront, Shopping Cart, Checkout, Customer Dashboard (`customer_dashboard.php`)
- **Account 2 (Registered Customer):**
  - **Role:** Customer (`customer`)
  - **Email:** `sayuri5@gmail.com`
  - **Password:** Registered customer password

---

## 9. Verification & Automated Test Results (36/36 PASSED)

The system has been verified through an automated HTTP test suite covering all modules:

| # | Test Case Description | Verified Result |
|---|---|---|
| 1 | Public Homepage (`index.php`) | **PASS (200 OK)** |
| 2 | Shop Catalog Browsing & Search (`shop.php`) | **PASS (200 OK)** |
| 3 | Book Details View (`book.php?id=1`) | **PASS (200 OK)** |
| 4 | Categories Page (`categories.php`) | **PASS (200 OK)** |
| 5 | Guest Add Book to Cart (`cart.php`) | **PASS (200 OK)** |
| 6 | Shopping Cart Display (`cart.php`) | **PASS (200 OK)** |
| 7 | Guest Checkout Blocking & Mandatory Login Banner | **PASS (200 OK)** |
| 8 | Customer Login Form (`login.php`) | **PASS (200 OK)** |
| 9 | Customer Registration Form (`register.php`) | **PASS (200 OK)** |
| 10 | Admin Login Switcher Tab (`login.php?role=admin`) | **PASS (200 OK)** |
| 11 | Customer Authentication POST (`reader@bookstore.com`) | **PASS (Authenticated)** |
| 12 | Cart Item Preservation After Login | **PASS (Items Retained)** |
| 13 | Customer Dashboard Overview (Real DB Statistics) | **PASS (200 OK)** |
| 14 | Customer My Profile Tab (Avatar Display & Edit) | **PASS (200 OK)** |
| 15 | Customer My Orders Tab (Itemized Orders) | **PASS (200 OK)** |
| 16 | Customer Track Orders Tab (6-Stage Tracker) | **PASS (200 OK)** |
| 17 | Customer Wishlist Tab (Add / Remove / Move to Cart) | **PASS (200 OK)** |
| 18 | Customer Addresses Tab (PSGC Dropdowns & CRUD) | **PASS (200 OK)** |
| 19 | Customer Payment History (Transaction Audit) | **PASS (200 OK)** |
| 20 | Customer Notifications (Read / Unread) | **PASS (200 OK)** |
| 21 | Customer Change Password Module | **PASS (200 OK)** |
| 22 | Server-Side RBAC Guard (Customer Blocked from Admin) | **PASS (403 Forbidden)** |
| 23 | Customer Logout Module (`logout.php`) | **PASS (Session Destroyed)** |
| 24 | Admin Authentication POST (`admin@bookstore.com`) | **PASS (Authenticated)** |
| 25 | Admin Dashboard Overview (Live Stats & SVG Chart) | **PASS (200 OK)** |
| 26 | Admin Book Management CRUD & Cover Art Upload | **PASS (200 OK)** |
| 27 | Admin Category Management CRUD | **PASS (200 OK)** |
| 28 | Admin Customer Management & Order History | **PASS (200 OK)** |
| 29 | Admin Order Management (Confirm / Reject / Status) | **PASS (200 OK)** |
| 30 | Admin Inventory Management & Stock Alerts | **PASS (200 OK)** |
| 31 | Admin Sales & Reports (Daily/Monthly/Yearly Export) | **PASS (200 OK)** |
| 32 | Admin Payment Management & Transaction References | **PASS (200 OK)** |
| 33 | Admin Notifications Alert Center | **PASS (200 OK)** |
| 34 | Admin Profile Tab (Avatar Upload & Preview) | **PASS (200 OK)** |
| 35 | Admin Change Password Module | **PASS (200 OK)** |
| 36 | Admin Logout Module (`logout.php`) | **PASS (Session Destroyed)** |

---

## 10. Security & Quality Assurance Standards

1. **Server-Side Authentication Guards:** All checkout submissions, customer dashboard tabs, and admin actions enforce server-side PHP session verification (`get_logged_in_user()`, `require_admin()`, `require_customer()`).
2. **Prepared SQL Statements:** 100% of database queries use PDO prepared statements with parameter binding to prevent SQL injection.
3. **Password Security:** Passwords hashed with standard `password_hash($pass, PASSWORD_BCRYPT)` and validated via `password_verify()`.
4. **CSRF Tokens:** All state-modifying POST forms require cryptographic CSRF token verification.
5. **Clean Payment Handling:** No raw card numbers or CVV are stored. When online payment credentials are not configured, clear, clean availability messages are shown and Cash on Delivery remains fully operational.

---

## 11. Vercel Deployment Guide (Free .vercel.app Domain)

The project is pre-configured for instant zero-downtime deployment on [Vercel](https://vercel.com) using `vercel.json` and the official serverless PHP runtime (`vercel-php@0.7.3`).

### Option A: Deploy via GitHub (Recommended - Free & Automated)
1. **Push your project to GitHub:**
   ```bash
   git init
   git add .
   git commit -m "Initial commit for Vercel deployment"
   git remote add origin https://github.com/YOUR_USERNAME/online-book-store.git
   git branch -M main
   git push -u origin main
   ```
2. **Import into Vercel:**
   - Go to [vercel.com](https://vercel.com) and log in with your GitHub account.
   - Click **"Add New..."** -> **"Project"**.
   - Select your `online-book-store` repository and click **"Import"**.
3. **Configure Environment Variables in Vercel:**
   - Under **Environment Variables**, add:
     - `APP_URL`: `https://YOUR-PROJECT.vercel.app`
     - `DB_DRIVER`: `mysql` (or `auto`)
     - `DB_HOST`: Host of your cloud database (e.g. from TiDB Cloud or Aiven)
     - `DB_PORT`: `3306` (or `4000` for TiDB)
     - `DB_NAME`: `online_bookstore`
     - `DB_USER`: Database username
     - `DB_PASS`: Database password
     - `PAYMONGO_ENVIRONMENT`: `test` (or `live`)
     - `PAYMONGO_SECRET_KEY`: `sk_test_...`
     - `PAYMONGO_PUBLIC_KEY`: `pk_test_...`
4. **Click "Deploy":**
   - Vercel will build and assign your free live domain: `https://your-project.vercel.app`.

### Option B: Deploy via Vercel CLI
1. Open PowerShell or Terminal in the project directory:
   ```powershell
   npx vercel
   ```
2. Follow the interactive prompts (Link to project, approve settings).
3. For production release:
   ```powershell
   npx vercel --prod
   ```

### Persistent Cloud Database Setup (Free Forever)
For serverless persistence on Vercel, connect a free Cloud MySQL provider:
1. **TiDB Cloud (Recommended):** [https://tidbcloud.com](https://tidbcloud.com) — Free 5GB Serverless MySQL cluster.
2. **Aiven for MySQL:** [https://aiven.io](https://aiven.io) — Free cloud tier.
3. **Railway:** [https://railway.app](https://railway.app) — Free trial MySQL.
- Once created, import `database/Database.sql` or let `includes/db.php` auto-initialize the tables!
