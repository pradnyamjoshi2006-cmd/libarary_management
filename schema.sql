-- ==============================================================
-- Library Management System Database Schema & Initial Data
-- Includes Gmail Notification Settings & Notification Logs
-- ==============================================================

CREATE DATABASE IF NOT EXISTS `library_management` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `library_management`;

-- -------------------------------------------------------------
-- 1. Admins Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
    `admin_id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `email` VARCHAR(150) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default Admin User: admin / Admin@123
INSERT INTO `admins` (`admin_id`, `username`, `password`, `email`)
VALUES (1, 'admin', '$2y$10$wE1.a17U8j367L/l93zWveoU9H2tEaJ1b.bS8pZ4mBw6i1.WpUf7S', 'admin@library.com')
ON DUPLICATE KEY UPDATE `username` = `username`;

-- -------------------------------------------------------------
-- 2. Students Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `students` (
    `student_id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `roll_no` VARCHAR(50) UNIQUE DEFAULT NULL,
    `course` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) DEFAULT NULL,
    `phone` VARCHAR(25) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample Students with realistic courses
INSERT INTO `students` (`name`, `roll_no`, `course`, `email`, `phone`) VALUES
('Aarav Sharma', 'CS2026-001', 'TY B.Sc. Computer Science', 'aarav.sharma@example.com', '+91 98765 43210'),
('Priya Patel', 'CS2026-015', 'SY B.Sc. Computer Science', 'priya.patel@example.com', '+91 98765 43211'),
('Rohan Gupta', 'BCA2026-042', 'BCA', 'rohan.gupta@example.com', '+91 98765 43212'),
('Ananya Deshmukh', 'CS2026-088', 'TY B.Sc. Computer Science', 'ananya.deshmukh@example.com', '+91 98765 43213'),
('Vikram Mehta', 'BBA2026-019', 'BBA', 'vikram.mehta@example.com', '+91 98765 43214')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- -------------------------------------------------------------
-- 3. Books Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `books` (
    `book_id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `author` VARCHAR(255) DEFAULT NULL,
    `category` VARCHAR(100) DEFAULT NULL,
    `barcode` VARCHAR(100) UNIQUE DEFAULT NULL,
    `total_copies` INT NOT NULL DEFAULT 1,
    `available_copies` INT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample Books
INSERT INTO `books` (`title`, `author`, `category`, `barcode`, `total_copies`, `available_copies`) VALUES
('Introduction to Algorithms', 'Thomas H. Cormen', 'Computer Science', '9780262033848', 5, 4),
('Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', 'Software Engineering', '9780132350884', 4, 3),
('Artificial Intelligence: A Modern Approach', 'Stuart Russell & Peter Norvig', 'AI & Machine Learning', '9780136042594', 3, 2),
('Database System Concepts', 'Abraham Silberschatz', 'Databases', '9780073523323', 6, 5),
('Modern Operating Systems', 'Andrew S. Tanenbaum', 'Systems', '9780133591620', 4, 3),
('The Pragmatic Programmer', 'David Thomas & Andrew Hunt', 'Software Engineering', '9780135957059', 5, 5),
('Designing Data-Intensive Applications', 'Martin Kleppmann', 'Architecture', '9781449373320', 3, 3)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

-- -------------------------------------------------------------
-- 4. Issued Books Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `issued_books` (
    `issue_id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `book_id` INT NOT NULL,
    `issue_date` DATE NOT NULL,
    `due_date` DATE NOT NULL,
    `return_date` DATE DEFAULT NULL,
    `status` ENUM('Issued', 'Returned') NOT NULL DEFAULT 'Issued',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_issued_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_issued_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`book_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample Issued Records (including one overdue for testing reminders)
INSERT INTO `issued_books` (`student_id`, `book_id`, `issue_date`, `due_date`, `return_date`, `status`) VALUES
(1, 1, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), NULL, 'Issued'),
(2, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL 9 DAY), NULL, 'Issued'),
(3, 3, DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'Returned'),
(4, 5, DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY), NULL, 'Issued')
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- -------------------------------------------------------------
-- 5. Fines Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fines` (
    `fine_id` INT AUTO_INCREMENT PRIMARY KEY,
    `issue_id` INT NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `paid_status` ENUM('Unpaid', 'Paid') NOT NULL DEFAULT 'Unpaid',
    `paid_date` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_fines_issue` FOREIGN KEY (`issue_id`) REFERENCES `issued_books` (`issue_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample Fine Record
INSERT INTO `fines` (`issue_id`, `amount`, `paid_status`, `paid_date`) VALUES
(3, 40.00, 'Unpaid', NULL)
ON DUPLICATE KEY UPDATE `amount` = VALUES(`amount`);

-- -------------------------------------------------------------
-- 6. Gmail & SMTP Email Settings Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `email_settings` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `smtp_host` VARCHAR(100) NOT NULL DEFAULT 'smtp.gmail.com',
    `smtp_port` INT NOT NULL DEFAULT 587,
    `smtp_secure` VARCHAR(10) NOT NULL DEFAULT 'tls',
    `smtp_user` VARCHAR(150) NOT NULL DEFAULT '',
    `smtp_pass` VARCHAR(255) NOT NULL DEFAULT '',
    `sender_name` VARCHAR(100) NOT NULL DEFAULT 'Library Management System',
    `sender_email` VARCHAR(150) NOT NULL DEFAULT '',
    `notifications_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `notify_on_issue` TINYINT(1) NOT NULL DEFAULT 1,
    `notify_on_return` TINYINT(1) NOT NULL DEFAULT 1,
    `notify_on_overdue` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert default email settings row
INSERT INTO `email_settings` (`id`, `smtp_host`, `smtp_port`, `smtp_secure`, `sender_name`, `notifications_enabled`, `notify_on_issue`, `notify_on_return`, `notify_on_overdue`)
VALUES (1, 'smtp.gmail.com', 587, 'tls', 'Library Management System', 1, 1, 1, 1)
ON DUPLICATE KEY UPDATE `id` = 1;

-- -------------------------------------------------------------
-- 7. Notification Logs Table
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notification_logs` (
    `log_id` INT AUTO_INCREMENT PRIMARY KEY,
    `recipient_email` VARCHAR(150) NOT NULL,
    `recipient_name` VARCHAR(150) DEFAULT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `notification_type` VARCHAR(50) NOT NULL,
    `status` ENUM('Sent', 'Failed', 'Pending') NOT NULL DEFAULT 'Sent',
    `error_message` TEXT DEFAULT NULL,
    `sent_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
