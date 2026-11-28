-- Online Book Store Management System Consolidated Database
-- Database: online_bookstore
-- Consolidated and Verified: 2026-11-28

CREATE DATABASE IF NOT EXISTS `online_bookstore` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `online_bookstore`;

-- Online Book Store Management System Database Dump
-- Database: online_bookstore
-- Generated: 2026-11-28 06:57:54

SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `books`;
CREATE TABLE `books` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `author` varchar(180) NOT NULL,
  `show_author_on_card` tinyint(1) NOT NULL DEFAULT 0,
  `category_id` int(10) unsigned NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `rating` decimal(3,1) NOT NULL DEFAULT 4.8,
  `reviews_count` int(11) NOT NULL DEFAULT 120,
  `stock` int(11) NOT NULL DEFAULT 25,
  `isbn` varchar(32) NOT NULL,
  `pages` int(11) NOT NULL DEFAULT 320,
  `published_year` int(11) NOT NULL DEFAULT 2020,
  `cover_image` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `featured_order` int(11) NOT NULL DEFAULT 99,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `books_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('1', 'Atomic Habits', 'James Clear', '0', '1', '499.00', '4.8', '1840', '42', '978-0735211292', '320', '2018', 'assets/images/covers/atomic-habits.jpg', 'No matter your goals, Atomic Habits offers a proven framework for improving every day. James Clear reveals practical strategies that teach you how to form good habits, break bad ones, and master the tiny behaviors that lead to remarkable results.', '1', '1');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('2', 'The Psychology of Money', 'Morgan Housel', '0', '2', '399.00', '4.8', '1490', '35', '978-0857197689', '256', '2020', 'assets/images/covers/psychology-of-money.jpg', 'Doing well with money isn\'t necessarily about what you know—it\'s about how you behave. Morgan Housel shares 19 short stories exploring the strange ways people think about money and teaches you how to make better sense of one of life\'s most important topics.', '1', '2');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('3', 'Dune', 'Frank Herbert', '1', '3', '599.00', '4.8', '2150', '27', '978-0441172719', '688', '1965', 'assets/images/covers/dune.jpg', 'Set on the desert planet Arrakis, Dune is the story of the boy Paul Atreides, heir to a noble family tasked with ruling an inhospitable world where the only thing of value is the \"spice\" melange—a drug capable of extending life and enhancing consciousness.', '1', '3');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('4', 'Harry Potter and the Sorcerer\'s Stone', 'J.K. Rowling', '0', '3', '499.00', '4.8', '3420', '50', '978-0590353427', '309', '1997', 'assets/images/covers/harry-potter.jpg', 'Harry Potter has never even heard of Hogwarts when the letters start dropping on the doormat at number four, Privet Drive. Rescued by a giant, Harry is whisked away into a world of magic, friendship, and ancient secrets.', '1', '4');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('5', 'To Kill a Mockingbird', 'Harper Lee', '0', '4', '450.00', '4.7', '2780', '31', '978-0061120084', '336', '1960', 'assets/images/covers/to-kill-a-mockingbird.jpg', 'Compassionate, dramatic, and deeply moving, Harper Lee\'s Pulitzer Prize-winning masterwork examines human dignity, courage, and justice through the eyes of young Scout Finch in Depression-era Alabama.', '1', '5');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('6', 'Deep Work', 'Cal Newport', '1', '1', '429.00', '4.7', '980', '24', '978-1455586691', '304', '2016', 'assets/images/covers/deep-work.svg', 'Deep work is the ability to focus without distraction on a cognitively demanding task. Cal Newport presents a rigorous training regimen to cultivate deep focus in an increasingly distracted world.', '0', '6');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('7', 'Sapiens: A Brief History of Humankind', 'Yuval Noah Harari', '1', '5', '549.00', '4.8', '1930', '19', '978-0062316097', '464', '2015', 'assets/images/covers/sapiens.jpg', 'From a renowned historian comes a groundbreaking narrative of humanity\'s creation and evolution—exploring how biology and history have defined us and enhanced our understanding of what it means to be human.', '0', '7');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('8', '1984', 'George Orwell', '1', '4', '349.00', '4.8', '2640', '38', '978-0451524935', '328', '1949', 'assets/images/covers/1984.svg', 'Among the seminal texts of the twentieth century, Nineteen Eighty-Four is a rare work that grows more haunting as its futuristic purgatory becomes more real.', '0', '8');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('9', 'Clean Code', 'Robert C. Martin', '1', '6', '649.00', '4.7', '1120', '22', '978-0132350884', '464', '2008', 'assets/images/covers/clean-code.jpg', 'Even bad code can function. But if code isn\'t clean, it can bring a development organization to its knees. This handbook teaches software craftsmanship through principles, patterns, and real case studies.', '0', '9');
INSERT INTO `books` (`id`, `title`, `author`, `show_author_on_card`, `category_id`, `price`, `rating`, `reviews_count`, `stock`, `isbn`, `pages`, `published_year`, `cover_image`, `description`, `is_featured`, `featured_order`) VALUES ('10', 'The Great Gatsby', 'F. Scott Fitzgerald', '1', '4', '329.00', '4.6', '1750', '29', '978-0743273565', '180', '1925', 'assets/images/covers/great-gatsby.svg', 'The exemplary novel of the Jazz Age, F. Scott Fitzgerald\'s The Great Gatsby is an unforgettable portrait of ambition, illusion, and the American Dream in 1920s Long Island.', '0', '10');

DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `description` text NOT NULL,
  `accent_color` varchar(20) NOT NULL DEFAULT '#0c2340',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `accent_color`) VALUES ('1', 'Self-Help & Productivity', 'self-help', 'Practical frameworks for building lasting habits, focus, and personal mastery.', '#d99b16');
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `accent_color`) VALUES ('2', 'Finance & Business', 'finance-business', 'Timeless insights on wealth, investing psychology, leadership, and strategy.', '#0c2340');
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `accent_color`) VALUES ('3', 'Sci-Fi & Fantasy', 'sci-fi-fantasy', 'Immersive worlds, epic sagas, and speculative adventures beyond imagination.', '#b45309');
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `accent_color`) VALUES ('4', 'Classic Literature', 'classic-literature', 'Enduring literary masterpieces that shaped generations of readers.', '#14532d');
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `accent_color`) VALUES ('5', 'History & Science', 'history-science', 'Deep explorations of human civilization, discovery, and the natural universe.', '#1e3a8a');
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `accent_color`) VALUES ('6', 'Technology & Coding', 'technology-coding', 'Essential engineering manuals for software craft, architecture, and systems.', '#0f766e');

DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE `contact_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `email` varchar(190) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'system',
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `notifications` (`id`, `user_id`, `type`, `title`, `message`, `link`, `is_read`, `created_at`) VALUES ('1', NULL, 'order', 'New Order OBS-20261128-60C2CC', 'Order OBS-20261128-60C2CC placed by Sayuri via Cash on Delivery (₱649.00).', 'admin.php?tab=orders', '0', '2026-11-28 13:49:09');

DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `book_id` int(10) unsigned NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `book_id` (`book_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('1', '1', '1', '1', '499.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('2', '2', '1', '1', '949.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('3', '3', '1', '1', '449.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('4', '4', '1', '1', '1250.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('5', '5', '1', '1', '2400.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('6', '6', '1', '1', '4200.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('7', '7', '1', '1', '3800.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('8', '8', '1', '1', '5100.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('9', '9', '1', '1', '4300.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('10', '10', '1', '1', '4600.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('11', '11', '1', '1', '6200.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('12', '12', '1', '1', '5800.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('13', '13', '1', '1', '5400.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('14', '14', '1', '1', '4900.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('15', '15', '1', '1', '6100.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('16', '16', '2', '1', '399.00');
INSERT INTO `order_items` (`id`, `order_id`, `book_id`, `quantity`, `unit_price`) VALUES ('17', '17', '3', '1', '599.00');

DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_reference` varchar(40) DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `customer_name` varchar(150) NOT NULL,
  `customer_email` varchar(190) NOT NULL,
  `contact_number` varchar(30) NOT NULL DEFAULT '',
  `shipping_address` text NOT NULL,
  `barangay` varchar(120) NOT NULL DEFAULT '',
  `city` varchar(120) NOT NULL DEFAULT '',
  `province` varchar(120) NOT NULL DEFAULT '',
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `shipping_fee` decimal(10,2) NOT NULL DEFAULT 50.00,
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(80) NOT NULL,
  `payment_status` varchar(40) NOT NULL DEFAULT 'Unpaid',
  `payment_reference` varchar(150) DEFAULT NULL,
  `payment_paid_at` datetime DEFAULT NULL,
  `payment_details` text DEFAULT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'Confirmed',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('1', 'ORD-20250415', '1', 'Juan Dela Cruz', 'reader@bookstore.com', '0917-123-4567', '123 Rizal Ave, Sampaloc, Manila', '', 'Manila', 'Metro Manila', '499.00', '50.00', '549.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Pending', '2025-04-15 10:30:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('2', 'ORD-20250414', '1', 'Juan Dela Cruz', 'reader@bookstore.com', '0917-123-4567', '123 Rizal Ave, Sampaloc, Manila', '', 'Manila', 'Metro Manila', '949.00', '50.00', '999.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-04-14 14:15:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('3', 'ORD-20250413', '1', 'Juan Dela Cruz', 'reader@bookstore.com', '0917-123-4567', '123 Rizal Ave, Sampaloc, Manila', '', 'Manila', 'Metro Manila', '449.00', '50.00', '499.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-04-13 09:00:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('4', 'ORD-20250110', NULL, 'Maria Santos', 'maria@example.com', '0918-222-3344', 'Quezon City', '', 'Quezon City', 'Metro Manila', '1250.00', '50.00', '1300.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-01-10 11:00:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('5', 'ORD-20250125', NULL, 'Carlos Reyes', 'carlos@example.com', '0919-333-4455', 'Makati City', '', 'Makati City', 'Metro Manila', '2400.00', '50.00', '2450.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-01-25 15:20:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('6', 'ORD-20250212', NULL, 'Elena Gomez', 'elena@example.com', '0920-444-5566', 'Pasig City', '', 'Pasig City', 'Metro Manila', '4200.00', '50.00', '4250.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-02-12 16:40:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('7', 'ORD-20250228', NULL, 'Mark Bautista', 'mark@example.com', '0921-555-6677', 'Mandaluyong', '', 'Mandaluyong', 'Metro Manila', '3800.00', '50.00', '3850.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-02-28 13:10:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('8', 'ORD-20250315', NULL, 'Patricia Tan', 'patricia@example.com', '0922-666-7788', 'Taguig City', '', 'Taguig City', 'Metro Manila', '5100.00', '50.00', '5150.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-03-15 10:00:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('9', 'ORD-20250329', NULL, 'Grace Lim', 'grace@example.com', '0923-777-8899', 'San Juan', '', 'San Juan', 'Metro Manila', '4300.00', '50.00', '4350.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-03-29 18:30:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('10', 'ORD-20250405', NULL, 'David Aquino', 'david@example.com', '0924-888-9900', 'Alabang, Muntinlupa', '', 'Muntinlupa', 'Metro Manila', '4600.00', '50.00', '4650.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-04-05 14:00:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('11', 'ORD-20250510', NULL, 'Sophia Ramos', 'sophia@example.com', '0925-999-0011', 'Cebu City', '', 'Cebu City', 'Cebu', '6200.00', '50.00', '6250.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-05-10 11:25:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('12', 'ORD-20250522', NULL, 'Kenneth Dizon', 'kenneth@example.com', '0926-000-1122', 'Davao City', '', 'Davao City', 'Davao del Sur', '5800.00', '50.00', '5850.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-05-22 17:00:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('13', 'ORD-20250614', NULL, 'Angela Castro', 'angela@example.com', '0927-111-2233', 'Baguio City', '', 'Baguio City', 'Benguet', '5400.00', '50.00', '5450.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-06-14 12:45:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('14', 'ORD-20250718', NULL, 'Brian Mendoza', 'brian@example.com', '0928-222-3344', 'Iloilo City', '', 'Iloilo City', 'Iloilo', '4900.00', '50.00', '4950.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-07-18 15:50:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('15', 'ORD-20250811', NULL, 'Joy Villanueva', 'joy@example.com', '0929-333-4455', 'Angeles City', '', 'Angeles City', 'Pampanga', '6100.00', '50.00', '6150.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Delivered', '2025-08-11 09:30:00');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('16', 'OBS-20261128-BA60E6', NULL, 'Sayuri', 'garcia5@gmail.com', '09794864843', 'Purok 2 Baranggay nangan, Brgy. Nangan, Governor Generoso, Davao Oriental', 'Nangan', 'Governor Generoso', 'Davao Oriental', '399.00', '50.00', '449.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Pending', '2026-11-28 12:52:04');
INSERT INTO `orders` (`id`, `order_reference`, `user_id`, `customer_name`, `customer_email`, `contact_number`, `shipping_address`, `barangay`, `city`, `province`, `subtotal`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `payment_reference`, `payment_paid_at`, `payment_details`, `status`, `created_at`) VALUES ('17', 'OBS-20261128-60C2CC', '3', 'Sayuri', 'sayuri5@gmail.com', '09794864843', 'Purok 2 Baranggay nangan, Brgy. Bucac, City of Bayugan, Agusan Del Sur', 'Bucac', 'City of Bayugan', 'Agusan Del Sur', '599.00', '50.00', '649.00', 'Cash on Delivery', 'Unpaid', NULL, NULL, NULL, 'Pending', '2026-11-28 13:49:09');

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `token_hash` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `password_resets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `payment_method` varchar(80) NOT NULL,
  `payment_reference` varchar(150) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'Paid',
  `payment_details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `payments` (`id`, `order_id`, `user_id`, `payment_method`, `payment_reference`, `amount`, `status`, `payment_details`, `created_at`) VALUES ('1', '17', '3', 'Cash on Delivery', 'COD-OBS-20261128-60C2CC', '649.00', 'Pending', '{\"mode\":\"COD\"}', '2026-11-28 13:49:09');

DROP TABLE IF EXISTS `remember_tokens`;
CREATE TABLE `remember_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `selector` varchar(64) NOT NULL,
  `token_hash` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `selector` (`selector`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `remember_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `user_addresses`;
CREATE TABLE `user_addresses` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `recipient_name` varchar(150) NOT NULL,
  `contact_number` varchar(30) NOT NULL,
  `address_line` text NOT NULL,
  `barangay` varchar(120) NOT NULL,
  `city` varchar(120) NOT NULL,
  `province` varchar(120) NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `user_addresses_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(190) NOT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(30) NOT NULL DEFAULT 'customer',
  `status` varchar(30) NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `full_name`, `email`, `contact_number`, `profile_image`, `password_hash`, `role`, `status`, `created_at`) VALUES ('1', 'Juan Dela Cruz', 'reader@bookstore.com', NULL, NULL, '$2y$10$iLEyGdvTy3wN.xHVnC/rz.wEMQshbDyuKAZDgErwpjWugcaqBkLFe', 'customer', 'active', '2026-11-28 12:24:04');
INSERT INTO `users` (`id`, `full_name`, `email`, `contact_number`, `profile_image`, `password_hash`, `role`, `status`, `created_at`) VALUES ('2', 'Store Manager', 'admin@bookstore.com', NULL, NULL, '$2y$10$qZ.0wdQingA00x5GLT6MmuxkuZCQvY4a3DkEyuGPWvbXj5.4PITa2', 'admin', 'active', '2026-11-28 12:24:04');
INSERT INTO `users` (`id`, `full_name`, `email`, `contact_number`, `profile_image`, `password_hash`, `role`, `status`, `created_at`) VALUES ('3', 'Sayuri', 'sayuri5@gmail.com', '09794864843', 'uploads/avatars/avatar_3_1795845037.png', '$2y$10$ltnzMc/TzMWkHQLV865mcuFUa9wAhDFPbcGw9GS30wmZOH8R8fBD.', 'customer', 'active', '2026-11-28 12:57:47');

DROP TABLE IF EXISTS `wishlists`;
CREATE TABLE `wishlists` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `book_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_book` (`user_id`,`book_id`),
  KEY `book_id` (`book_id`),
  CONSTRAINT `wishlists_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `wishlists_ibfk_2` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS=1;
