
<?php

// ========================================
// DATABASE CONFIGURATION
// ========================================

$host     = getenv("DB_HOST") ?: "localhost";
$username = getenv("DB_USER") ?: "root";
$password = getenv("DB_PASS") !== false ? getenv("DB_PASS") : "";
$database = getenv("DB_NAME") ?: "library_management";
$port     = getenv("DB_PORT") ? (int)getenv("DB_PORT") : 3306;

$conn = mysqli_init();

$useSSL = (
    getenv("DB_SSL") === "true" ||
    getenv("DB_SSL") === "1"
);

if ($useSSL) {

    $flags = MYSQLI_CLIENT_SSL;

    if (defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
        $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
    }

    $conn->ssl_set(NULL, NULL, NULL, NULL, NULL);

    $conn->real_connect(
        $host,
        $username,
        $password,
        $database,
        $port,
        NULL,
        $flags
    );

} else {

    $conn->real_connect(
        $host,
        $username,
        $password,
        $database,
        $port
    );

}

// ========================================
// CHECK CONNECTION
// ========================================

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");


// ========================================
// CREATE EMAIL SETTINGS TABLE
// ========================================

$createEmailSettingsTable = "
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
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

$conn->query($createEmailSettingsTable);


// ========================================
// INSERT DEFAULT EMAIL SETTINGS
// ========================================

$conn->query("
INSERT IGNORE INTO `email_settings`
(
    `id`,
    `smtp_host`,
    `smtp_port`,
    `smtp_secure`,
    `sender_name`,
    `notifications_enabled`,
    `notify_on_issue`,
    `notify_on_return`,
    `notify_on_overdue`
)
VALUES
(
    1,
    'smtp.gmail.com',
    587,
    'tls',
    'Library Management System',
    1,
    1,
    1,
    1
)
");


// ========================================
// CREATE NOTIFICATION LOGS TABLE
// ========================================

$createLogsTable = "
CREATE TABLE IF NOT EXISTS `notification_logs` (
    `log_id` INT AUTO_INCREMENT PRIMARY KEY,
    `recipient_email` VARCHAR(150) NOT NULL,
    `recipient_name` VARCHAR(150) DEFAULT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `notification_type` VARCHAR(50) NOT NULL,
    `status` ENUM('Sent', 'Failed', 'Pending')
        NOT NULL DEFAULT 'Sent',
    `error_message` TEXT DEFAULT NULL,
    `sent_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

$conn->query($createLogsTable);

// No closing PHP tag
