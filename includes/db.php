<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    // Detect serverless environment (Vercel, AWS Lambda, etc.) where project root is read-only
    $isServerless = !empty($_ENV['VERCEL']) || !empty($_SERVER['VERCEL']) || getenv('VERCEL') || !empty($_ENV['AWS_LAMBDA_FUNCTION_NAME']);
    if ($isServerless) {
        $sessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sessions';
    } else {
        $sessionDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sessions';
    }
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0777, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'),
    ]);
    session_start();
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_DRIVER === 'mysql' || DB_DRIVER === 'auto') {
        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 4,
            ];
            // Support SSL verification options for Cloud MySQL (TiDB Cloud, Aiven, Railway, etc.)
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }

            // Connect directly to the target database
            try {
                $pdo = new PDO(
                    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                    DB_USER,
                    DB_PASS,
                    $options
                );
            } catch (Throwable $dbErr) {
                // If direct DB connection failed on localhost, try creating the DB
                if (DB_HOST === '127.0.0.1' || DB_HOST === 'localhost') {
                    $serverPdo = new PDO(
                        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
                        DB_USER,
                        DB_PASS,
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]
                    );
                    $serverPdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $pdo = new PDO(
                        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                        DB_USER,
                        DB_PASS,
                        $options
                    );
                } else {
                    throw $dbErr;
                }
            }

            initialize_schema($pdo, 'mysql');
            if ((int)$pdo->query('SELECT COUNT(*) FROM books')->fetchColumn() === 0) {
                seed_initial_data($pdo, 'mysql');
            }
            return $pdo;
        } catch (Throwable $e) {
            if (DB_DRIVER === 'mysql') {
                throw $e;
            }
        }
    }

    $isServerless = !empty($_ENV['VERCEL']) || !empty($_SERVER['VERCEL']) || getenv('VERCEL') || !empty($_ENV['AWS_LAMBDA_FUNCTION_NAME']);
    if ($isServerless) {
        $dataDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bookstore_data';
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0777, true);
        }
        $dbPath = $dataDir . DIRECTORY_SEPARATOR . 'bookstore.sqlite';
        $sourceDb = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'bookstore.sqlite';
        if (!file_exists($sourceDb)) {
            $sourceDb = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'bookstore.sqlite';
        }
        if ((!file_exists($dbPath) || filesize($dbPath) === 0) && file_exists($sourceDb) && filesize($sourceDb) > 0) {
            @copy($sourceDb, $dbPath);
        }
    } else {
        $dataDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        $dbPath = $dataDir . DIRECTORY_SEPARATOR . 'bookstore.sqlite';
    }

    $isNew = !file_exists($dbPath) || filesize($dbPath) === 0;

    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    initialize_schema($pdo, 'sqlite');
    if ($isNew || (int)$pdo->query('SELECT COUNT(*) FROM books')->fetchColumn() === 0) {
        seed_initial_data($pdo, 'sqlite');
    }

    return $pdo;
}

function initialize_schema(PDO $pdo, string $driver = 'sqlite'): void
{
    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS categories (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                slug VARCHAR(120) NOT NULL UNIQUE,
                description TEXT NOT NULL,
                accent_color VARCHAR(20) NOT NULL DEFAULT '#0c2340'
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS books (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                author VARCHAR(180) NOT NULL,
                show_author_on_card TINYINT(1) NOT NULL DEFAULT 0,
                category_id INT UNSIGNED NOT NULL,
                price DECIMAL(10, 2) NOT NULL,
                rating DECIMAL(3, 1) NOT NULL DEFAULT 4.8,
                reviews_count INT NOT NULL DEFAULT 120,
                stock INT NOT NULL DEFAULT 25,
                isbn VARCHAR(32) NOT NULL,
                pages INT NOT NULL DEFAULT 320,
                published_year INT NOT NULL DEFAULT 2020,
                cover_image VARCHAR(255) NOT NULL,
                description TEXT NOT NULL,
                is_featured TINYINT(1) NOT NULL DEFAULT 0,
                featured_order INT NOT NULL DEFAULT 99,
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                full_name VARCHAR(150) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                contact_number VARCHAR(30) NULL,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(30) NOT NULL DEFAULT 'customer',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS remember_tokens (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                selector VARCHAR(64) NOT NULL UNIQUE,
                token_hash VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS password_resets (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                token_hash VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS orders (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_reference VARCHAR(40) NULL,
                user_id INT UNSIGNED NULL,
                customer_name VARCHAR(150) NOT NULL,
                customer_email VARCHAR(190) NOT NULL,
                contact_number VARCHAR(30) NOT NULL DEFAULT '',
                shipping_address TEXT NOT NULL,
                city VARCHAR(120) NOT NULL DEFAULT '',
                province VARCHAR(120) NOT NULL DEFAULT '',
                subtotal DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
                shipping_fee DECIMAL(10, 2) NOT NULL DEFAULT 50.00,
                total_amount DECIMAL(10, 2) NOT NULL,
                payment_method VARCHAR(80) NOT NULL,
                payment_status VARCHAR(40) NOT NULL DEFAULT 'Unpaid',
                payment_reference VARCHAR(150) NULL,
                payment_paid_at DATETIME NULL,
                payment_details TEXT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'Confirmed',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS order_items (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL,
                book_id INT UNSIGNED NOT NULL,
                quantity INT NOT NULL,
                unit_price DECIMAL(10, 2) NOT NULL,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS contact_messages (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                email VARCHAR(190) NOT NULL,
                subject VARCHAR(200) NOT NULL,
                message TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS wishlists (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                book_id INT UNSIGNED NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_user_book (user_id, book_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS user_addresses (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                recipient_name VARCHAR(150) NOT NULL,
                contact_number VARCHAR(30) NOT NULL,
                address_line TEXT NOT NULL,
                barangay VARCHAR(120) NOT NULL,
                city VARCHAR(120) NOT NULL,
                province VARCHAR(120) NOT NULL,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS notifications (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NULL,
                type VARCHAR(50) NOT NULL DEFAULT 'system',
                title VARCHAR(200) NOT NULL,
                message TEXT NOT NULL,
                link VARCHAR(255) NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS payments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                payment_method VARCHAR(80) NOT NULL,
                payment_reference VARCHAR(150) NOT NULL,
                amount DECIMAL(10, 2) NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'Paid',
                payment_details TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
            ) ENGINE=InnoDB;
        ");

        $userColsToAdd = [
            'contact_number' => 'ALTER TABLE users ADD COLUMN contact_number VARCHAR(30) NULL AFTER email',
            'profile_image' => 'ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) NULL AFTER contact_number',
            'status' => "ALTER TABLE users ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'active' AFTER role",
        ];
        foreach ($userColsToAdd as $colName => $alterSql) {
            $colStmt = $pdo->query("SHOW COLUMNS FROM users LIKE '$colName'");
            if (!$colStmt->fetch()) {
                $pdo->exec($alterSql);
            }
        }
        $orderMigrations = [
            'order_reference' => 'ALTER TABLE orders ADD COLUMN order_reference VARCHAR(40) NULL AFTER id',
            'contact_number' => "ALTER TABLE orders ADD COLUMN contact_number VARCHAR(30) NOT NULL DEFAULT '' AFTER customer_email",
            'barangay' => "ALTER TABLE orders ADD COLUMN barangay VARCHAR(120) NOT NULL DEFAULT '' AFTER shipping_address",
            'city' => "ALTER TABLE orders ADD COLUMN city VARCHAR(120) NOT NULL DEFAULT '' AFTER barangay",
            'province' => "ALTER TABLE orders ADD COLUMN province VARCHAR(120) NOT NULL DEFAULT '' AFTER city",
            'subtotal' => 'ALTER TABLE orders ADD COLUMN subtotal DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER province',
            'shipping_fee' => 'ALTER TABLE orders ADD COLUMN shipping_fee DECIMAL(10, 2) NOT NULL DEFAULT 50.00 AFTER subtotal',
            'payment_status' => "ALTER TABLE orders ADD COLUMN payment_status VARCHAR(40) NOT NULL DEFAULT 'Unpaid' AFTER payment_method",
            'payment_reference' => 'ALTER TABLE orders ADD COLUMN payment_reference VARCHAR(150) NULL AFTER payment_status',
            'payment_paid_at' => 'ALTER TABLE orders ADD COLUMN payment_paid_at DATETIME NULL AFTER payment_reference',
            'payment_details' => 'ALTER TABLE orders ADD COLUMN payment_details TEXT NULL AFTER payment_paid_at',
        ];
        foreach ($orderMigrations as $colName => $alterSql) {
            $chk = $pdo->query("SHOW COLUMNS FROM orders LIKE '$colName'");
            if (!$chk->fetch()) {
                $pdo->exec($alterSql);
            }
        }
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            description TEXT NOT NULL,
            accent_color TEXT NOT NULL DEFAULT '#0c2340'
        );

        CREATE TABLE IF NOT EXISTS books (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            author TEXT NOT NULL,
            show_author_on_card INTEGER NOT NULL DEFAULT 0,
            category_id INTEGER NOT NULL,
            price REAL NOT NULL,
            rating REAL NOT NULL DEFAULT 4.8,
            reviews_count INTEGER NOT NULL DEFAULT 120,
            stock INTEGER NOT NULL DEFAULT 25,
            isbn TEXT NOT NULL,
            pages INTEGER NOT NULL DEFAULT 320,
            published_year INTEGER NOT NULL DEFAULT 2020,
            cover_image TEXT NOT NULL,
            description TEXT NOT NULL,
            is_featured INTEGER NOT NULL DEFAULT 0,
            featured_order INTEGER NOT NULL DEFAULT 99,
            FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            contact_number TEXT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'customer',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS remember_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            selector TEXT NOT NULL UNIQUE,
            token_hash TEXT NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL,
            expires_at DATETIME NOT NULL,
            used INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_reference TEXT NULL,
            user_id INTEGER NULL,
            customer_name TEXT NOT NULL,
            customer_email TEXT NOT NULL,
            contact_number TEXT NOT NULL DEFAULT '',
            shipping_address TEXT NOT NULL,
            city TEXT NOT NULL DEFAULT '',
            province TEXT NOT NULL DEFAULT '',
            subtotal REAL NOT NULL DEFAULT 0.0,
            shipping_fee REAL NOT NULL DEFAULT 50.0,
            total_amount REAL NOT NULL,
            payment_method TEXT NOT NULL,
            payment_status TEXT NOT NULL DEFAULT 'Unpaid',
            payment_reference TEXT NULL,
            payment_paid_at DATETIME NULL,
            payment_details TEXT NULL,
            status TEXT NOT NULL DEFAULT 'Confirmed',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            book_id INTEGER NOT NULL,
            quantity INTEGER NOT NULL,
            unit_price REAL NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS contact_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL,
            subject TEXT NOT NULL,
            message TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS wishlists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            book_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(user_id, book_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS user_addresses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            recipient_name TEXT NOT NULL,
            contact_number TEXT NOT NULL,
            address_line TEXT NOT NULL,
            barangay TEXT NOT NULL,
            city TEXT NOT NULL,
            province TEXT NOT NULL,
            is_default INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            type TEXT NOT NULL DEFAULT 'system',
            title TEXT NOT NULL,
            message TEXT NOT NULL,
            link TEXT NULL,
            is_read INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            user_id INTEGER NULL,
            payment_method TEXT NOT NULL,
            payment_reference TEXT NOT NULL,
            amount REAL NOT NULL,
            status TEXT NOT NULL DEFAULT 'Paid',
            payment_details TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        );
    ");

    // Safely migrate existing SQLite tables if new columns are missing
    $userCols = [];
    foreach ($pdo->query("PRAGMA table_info(users)")->fetchAll() as $col) {
        $userCols[(string)($col['name'] ?? '')] = true;
    }
    $sqliteUserMigrations = [
        'contact_number' => 'ALTER TABLE users ADD COLUMN contact_number TEXT NULL',
        'profile_image' => 'ALTER TABLE users ADD COLUMN profile_image TEXT NULL',
        'status' => "ALTER TABLE users ADD COLUMN status TEXT NOT NULL DEFAULT 'active'",
    ];
    foreach ($sqliteUserMigrations as $colName => $sql) {
        if (!isset($userCols[$colName])) {
            $pdo->exec($sql);
        }
    }

    $orderCols = [];
    foreach ($pdo->query("PRAGMA table_info(orders)")->fetchAll() as $col) {
        $orderCols[(string)($col['name'] ?? '')] = true;
    }
    $sqliteOrderMigrations = [
        'order_reference' => 'ALTER TABLE orders ADD COLUMN order_reference TEXT NULL',
        'contact_number' => "ALTER TABLE orders ADD COLUMN contact_number TEXT NOT NULL DEFAULT ''",
        'barangay' => "ALTER TABLE orders ADD COLUMN barangay TEXT NOT NULL DEFAULT ''",
        'city' => "ALTER TABLE orders ADD COLUMN city TEXT NOT NULL DEFAULT ''",
        'province' => "ALTER TABLE orders ADD COLUMN province TEXT NOT NULL DEFAULT ''",
        'subtotal' => 'ALTER TABLE orders ADD COLUMN subtotal REAL NOT NULL DEFAULT 0.0',
        'shipping_fee' => 'ALTER TABLE orders ADD COLUMN shipping_fee REAL NOT NULL DEFAULT 50.0',
        'payment_status' => "ALTER TABLE orders ADD COLUMN payment_status TEXT NOT NULL DEFAULT 'Unpaid'",
        'payment_reference' => 'ALTER TABLE orders ADD COLUMN payment_reference TEXT NULL',
        'payment_paid_at' => 'ALTER TABLE orders ADD COLUMN payment_paid_at DATETIME NULL',
        'payment_details' => 'ALTER TABLE orders ADD COLUMN payment_details TEXT NULL',
    ];
    foreach ($sqliteOrderMigrations as $colName => $sql) {
        if (!isset($orderCols[$colName])) {
            $pdo->exec($sql);
        }
    }
}

function seed_initial_data(PDO $pdo, string $driver = 'sqlite'): void
{
    $categories = [
        ['Self-Help & Productivity', 'self-help', 'Practical frameworks for building lasting habits, focus, and personal mastery.', '#d99b16'],
        ['Finance & Business', 'finance-business', 'Timeless insights on wealth, investing psychology, leadership, and strategy.', '#0c2340'],
        ['Sci-Fi & Fantasy', 'sci-fi-fantasy', 'Immersive worlds, epic sagas, and speculative adventures beyond imagination.', '#b45309'],
        ['Classic Literature', 'classic-literature', 'Enduring literary masterpieces that shaped generations of readers.', '#14532d'],
        ['History & Science', 'history-science', 'Deep explorations of human civilization, discovery, and the natural universe.', '#1e3a8a'],
        ['Technology & Coding', 'technology-coding', 'Essential engineering manuals for software craft, architecture, and systems.', '#0f766e'],
    ];

    $insertIgnore = $driver === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
    $catStmt = $pdo->prepare($insertIgnore . ' INTO categories (name, slug, description, accent_color) VALUES (?, ?, ?, ?)');
    foreach ($categories as $cat) {
        $catStmt->execute($cat);
    }

    $catIds = [];
    foreach ($pdo->query('SELECT id, slug FROM categories')->fetchAll() as $row) {
        $catIds[$row['slug']] = (int)$row['id'];
    }

    $books = [
        [
            'Atomic Habits',
            'James Clear',
            0,
            $catIds['self-help'],
            499.00,
            4.8,
            1840,
            42,
            '978-0735211292',
            320,
            2018,
            'assets/images/covers/atomic-habits.jpg',
            'No matter your goals, Atomic Habits offers a proven framework for improving every day. James Clear reveals practical strategies that teach you how to form good habits, break bad ones, and master the tiny behaviors that lead to remarkable results.',
            1,
            1,
        ],
        [
            'The Psychology of Money',
            'Morgan Housel',
            0,
            $catIds['finance-business'],
            399.00,
            4.8,
            1490,
            36,
            '978-0857197689',
            256,
            2020,
            'assets/images/covers/psychology-of-money.jpg',
            'Doing well with money isn\'t necessarily about what you know—it\'s about how you behave. Morgan Housel shares 19 short stories exploring the strange ways people think about money and teaches you how to make better sense of one of life\'s most important topics.',
            1,
            2,
        ],
        [
            'Dune',
            'Frank Herbert',
            1,
            $catIds['sci-fi-fantasy'],
            599.00,
            4.8,
            2150,
            28,
            '978-0441172719',
            688,
            1965,
            'assets/images/covers/dune.jpg',
            'Set on the desert planet Arrakis, Dune is the story of the boy Paul Atreides, heir to a noble family tasked with ruling an inhospitable world where the only thing of value is the "spice" melange—a drug capable of extending life and enhancing consciousness.',
            1,
            3,
        ],
        [
            'Harry Potter and the Sorcerer\'s Stone',
            'J.K. Rowling',
            0,
            $catIds['sci-fi-fantasy'],
            499.00,
            4.8,
            3420,
            50,
            '978-0590353427',
            309,
            1997,
            'assets/images/covers/harry-potter.jpg',
            'Harry Potter has never even heard of Hogwarts when the letters start dropping on the doormat at number four, Privet Drive. Rescued by a giant, Harry is whisked away into a world of magic, friendship, and ancient secrets.',
            1,
            4,
        ],
        [
            'To Kill a Mockingbird',
            'Harper Lee',
            0,
            $catIds['classic-literature'],
            450.00,
            4.7,
            2780,
            31,
            '978-0061120084',
            336,
            1960,
            'assets/images/covers/to-kill-a-mockingbird.jpg',
            'Compassionate, dramatic, and deeply moving, Harper Lee\'s Pulitzer Prize-winning masterwork examines human dignity, courage, and justice through the eyes of young Scout Finch in Depression-era Alabama.',
            1,
            5,
        ],
        [
            'Deep Work',
            'Cal Newport',
            1,
            $catIds['self-help'],
            429.00,
            4.7,
            980,
            24,
            '978-1455586691',
            304,
            2016,
            'assets/images/covers/deep-work.svg',
            'Deep work is the ability to focus without distraction on a cognitively demanding task. Cal Newport presents a rigorous training regimen to cultivate deep focus in an increasingly distracted world.',
            0,
            6,
        ],
        [
            'Sapiens: A Brief History of Humankind',
            'Yuval Noah Harari',
            1,
            $catIds['history-science'],
            549.00,
            4.8,
            1930,
            19,
            '978-0062316097',
            464,
            2015,
            'assets/images/covers/sapiens.jpg',
            'From a renowned historian comes a groundbreaking narrative of humanity\'s creation and evolution—exploring how biology and history have defined us and enhanced our understanding of what it means to be human.',
            0,
            7,
        ],
        [
            '1984',
            'George Orwell',
            1,
            $catIds['classic-literature'],
            349.00,
            4.8,
            2640,
            38,
            '978-0451524935',
            328,
            1949,
            'assets/images/covers/1984.svg',
            'Among the seminal texts of the twentieth century, Nineteen Eighty-Four is a rare work that grows more haunting as its futuristic purgatory becomes more real.',
            0,
            8,
        ],
        [
            'Clean Code',
            'Robert C. Martin',
            1,
            $catIds['technology-coding'],
            649.00,
            4.7,
            1120,
            22,
            '978-0132350884',
            464,
            2008,
            'assets/images/covers/clean-code.jpg',
            'Even bad code can function. But if code isn\'t clean, it can bring a development organization to its knees. This handbook teaches software craftsmanship through principles, patterns, and real case studies.',
            0,
            9,
        ],
        [
            'The Great Gatsby',
            'F. Scott Fitzgerald',
            1,
            $catIds['classic-literature'],
            329.00,
            4.6,
            1750,
            29,
            '978-0743273565',
            180,
            1925,
            'assets/images/covers/great-gatsby.svg',
            'The exemplary novel of the Jazz Age, F. Scott Fitzgerald\'s The Great Gatsby is an unforgettable portrait of ambition, illusion, and the American Dream in 1920s Long Island.',
            0,
            10,
        ],
    ];

    $bookStmt = $pdo->prepare('
        INSERT INTO books (
            title, author, show_author_on_card, category_id, price, rating,
            reviews_count, stock, isbn, pages, published_year, cover_image,
            description, is_featured, featured_order
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    foreach ($books as $book) {
        $bookStmt->execute($book);
    }

    $userStmt = $pdo->prepare($insertIgnore . ' INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)');
    $userStmt->execute(['Juan Dela Cruz', 'reader@bookstore.com', password_hash('reader123', PASSWORD_DEFAULT), 'customer']);
    $userStmt->execute(['Store Manager', 'admin@bookstore.com', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);

    // Seed realistic sample orders if orders table is empty
    $orderCount = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    if ($orderCount === 0) {
        $sampleOrders = [
            // Customer's 3 orders matching Reference 1
            [
                'ref' => 'ORD-20250415',
                'user_id' => 1,
                'name' => 'Juan Dela Cruz',
                'email' => 'reader@bookstore.com',
                'phone' => '0917-123-4567',
                'address' => '123 Rizal Ave, Sampaloc, Manila',
                'city' => 'Manila',
                'province' => 'Metro Manila',
                'subtotal' => 499.00,
                'shipping_fee' => 50.00,
                'total' => 549.00,
                'payment' => 'Cash on Delivery',
                'status' => 'Pending',
                'created_at' => '2025-04-15 10:30:00',
            ],
            [
                'ref' => 'ORD-20250414',
                'user_id' => 1,
                'name' => 'Juan Dela Cruz',
                'email' => 'reader@bookstore.com',
                'phone' => '0917-123-4567',
                'address' => '123 Rizal Ave, Sampaloc, Manila',
                'city' => 'Manila',
                'province' => 'Metro Manila',
                'subtotal' => 949.00,
                'shipping_fee' => 50.00,
                'total' => 999.00,
                'payment' => 'Cash on Delivery',
                'status' => 'Delivered',
                'created_at' => '2025-04-14 14:15:00',
            ],
            [
                'ref' => 'ORD-20250413',
                'user_id' => 1,
                'name' => 'Juan Dela Cruz',
                'email' => 'reader@bookstore.com',
                'phone' => '0917-123-4567',
                'address' => '123 Rizal Ave, Sampaloc, Manila',
                'city' => 'Manila',
                'province' => 'Metro Manila',
                'subtotal' => 449.00,
                'shipping_fee' => 50.00,
                'total' => 499.00,
                'payment' => 'Cash on Delivery',
                'status' => 'Delivered',
                'created_at' => '2025-04-13 09:00:00',
            ],
            // Additional historical orders across months for the Sales Overview chart (Jan - Aug)
            ['ref' => 'ORD-20250110', 'user_id' => null, 'name' => 'Maria Santos', 'email' => 'maria@example.com', 'phone' => '0918-222-3344', 'address' => 'Quezon City', 'city' => 'Quezon City', 'province' => 'Metro Manila', 'subtotal' => 1250.00, 'shipping_fee' => 50.00, 'total' => 1300.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-01-10 11:00:00'],
            ['ref' => 'ORD-20250125', 'user_id' => null, 'name' => 'Carlos Reyes', 'email' => 'carlos@example.com', 'phone' => '0919-333-4455', 'address' => 'Makati City', 'city' => 'Makati City', 'province' => 'Metro Manila', 'subtotal' => 2400.00, 'shipping_fee' => 50.00, 'total' => 2450.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-01-25 15:20:00'],
            ['ref' => 'ORD-20250212', 'user_id' => null, 'name' => 'Elena Gomez', 'email' => 'elena@example.com', 'phone' => '0920-444-5566', 'address' => 'Pasig City', 'city' => 'Pasig City', 'province' => 'Metro Manila', 'subtotal' => 4200.00, 'shipping_fee' => 50.00, 'total' => 4250.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-02-12 16:40:00'],
            ['ref' => 'ORD-20250228', 'user_id' => null, 'name' => 'Mark Bautista', 'email' => 'mark@example.com', 'phone' => '0921-555-6677', 'address' => 'Mandaluyong', 'city' => 'Mandaluyong', 'province' => 'Metro Manila', 'subtotal' => 3800.00, 'shipping_fee' => 50.00, 'total' => 3850.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-02-28 13:10:00'],
            ['ref' => 'ORD-20250315', 'user_id' => null, 'name' => 'Patricia Tan', 'email' => 'patricia@example.com', 'phone' => '0922-666-7788', 'address' => 'Taguig City', 'city' => 'Taguig City', 'province' => 'Metro Manila', 'subtotal' => 5100.00, 'shipping_fee' => 50.00, 'total' => 5150.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-03-15 10:00:00'],
            ['ref' => 'ORD-20250329', 'user_id' => null, 'name' => 'Grace Lim', 'email' => 'grace@example.com', 'phone' => '0923-777-8899', 'address' => 'San Juan', 'city' => 'San Juan', 'province' => 'Metro Manila', 'subtotal' => 4300.00, 'shipping_fee' => 50.00, 'total' => 4350.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-03-29 18:30:00'],
            ['ref' => 'ORD-20250405', 'user_id' => null, 'name' => 'David Aquino', 'email' => 'david@example.com', 'phone' => '0924-888-9900', 'address' => 'Alabang, Muntinlupa', 'city' => 'Muntinlupa', 'province' => 'Metro Manila', 'subtotal' => 4600.00, 'shipping_fee' => 50.00, 'total' => 4650.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-04-05 14:00:00'],
            ['ref' => 'ORD-20250510', 'user_id' => null, 'name' => 'Sophia Ramos', 'email' => 'sophia@example.com', 'phone' => '0925-999-0011', 'address' => 'Cebu City', 'city' => 'Cebu City', 'province' => 'Cebu', 'subtotal' => 6200.00, 'shipping_fee' => 50.00, 'total' => 6250.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-05-10 11:25:00'],
            ['ref' => 'ORD-20250522', 'user_id' => null, 'name' => 'Kenneth Dizon', 'email' => 'kenneth@example.com', 'phone' => '0926-000-1122', 'address' => 'Davao City', 'city' => 'Davao City', 'province' => 'Davao del Sur', 'subtotal' => 5800.00, 'shipping_fee' => 50.00, 'total' => 5850.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-05-22 17:00:00'],
            ['ref' => 'ORD-20250614', 'user_id' => null, 'name' => 'Angela Castro', 'email' => 'angela@example.com', 'phone' => '0927-111-2233', 'address' => 'Baguio City', 'city' => 'Baguio City', 'province' => 'Benguet', 'subtotal' => 5400.00, 'shipping_fee' => 50.00, 'total' => 5450.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-06-14 12:45:00'],
            ['ref' => 'ORD-20250718', 'user_id' => null, 'name' => 'Brian Mendoza', 'email' => 'brian@example.com', 'phone' => '0928-222-3344', 'address' => 'Iloilo City', 'city' => 'Iloilo City', 'province' => 'Iloilo', 'subtotal' => 4900.00, 'shipping_fee' => 50.00, 'total' => 4950.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-07-18 15:50:00'],
            ['ref' => 'ORD-20250811', 'user_id' => null, 'name' => 'Joy Villanueva', 'email' => 'joy@example.com', 'phone' => '0929-333-4455', 'address' => 'Angeles City', 'city' => 'Angeles City', 'province' => 'Pampanga', 'subtotal' => 6100.00, 'shipping_fee' => 50.00, 'total' => 6150.00, 'payment' => 'Cash on Delivery', 'status' => 'Delivered', 'created_at' => '2025-08-11 09:30:00'],
        ];

        $insOrder = $pdo->prepare('
            INSERT INTO orders (
                order_reference, user_id, customer_name, customer_email, contact_number,
                shipping_address, city, province, subtotal, shipping_fee, total_amount,
                payment_method, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $insItem = $pdo->prepare('INSERT INTO order_items (order_id, book_id, quantity, unit_price) VALUES (?, ?, ?, ?)');

        foreach ($sampleOrders as $so) {
            $insOrder->execute([
                $so['ref'],
                $so['user_id'],
                $so['name'],
                $so['email'],
                $so['phone'],
                $so['address'],
                $so['city'],
                $so['province'],
                $so['subtotal'],
                $so['shipping_fee'],
                $so['total'],
                $so['payment'],
                $so['status'],
                $so['created_at'],
            ]);
            $newOrdId = (int)$pdo->lastInsertId();
            $insItem->execute([$newOrdId, 1, 1, (float)$so['subtotal']]);
        }
    }
}
