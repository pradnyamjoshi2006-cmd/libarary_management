<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "db.php";

// Auth check
if (!isset($_SESSION["admin_id"])) {
    header("Location: index.php");
    exit();
}

// Get overdue count for the navbar badge
$navOverdueCount = 0;
$res = $conn->query("SELECT COUNT(*) AS total FROM issued_books WHERE status = 'Issued' AND due_date < CURDATE()");
if ($res && $row = $res->fetch_assoc()) {
    $navOverdueCount = (int)$row["total"];
}

// Current page detection
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . " - LibriFlow" : "LibriFlow - Modern Library Management" ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
</head>
<body>

<!-- Navigation Bar -->
<header class="app-navbar">
    <div class="nav-container">
        
        <!-- Brand -->
        <a href="dashboard.php" class="nav-brand">
            <div class="brand-icon">📚</div>
            <div>
                <span class="brand-text">LibriFlow</span>
                <span class="brand-badge">PRO</span>
            </div>
        </a>

        <!-- Mobile Menu Hamburger -->
        <button class="nav-mobile-toggle" id="navToggle" aria-label="Toggle navigation">
            ☰
        </button>

        <!-- Navigation Links -->
        <nav>
            <ul class="nav-links" id="navLinks">
                <li>
                    <a href="dashboard.php" class="nav-link <?= ($currentPage === 'dashboard.php') ? 'active' : '' ?>">
                        <span>📊</span> Dashboard
                    </a>
                </li>
                <li>
                    <a href="books.php" class="nav-link <?= ($currentPage === 'books.php' || $currentPage === 'edit_book.php') ? 'active' : '' ?>">
                        <span>📚</span> Books
                    </a>
                </li>
                <li>
                    <a href="students.php" class="nav-link <?= ($currentPage === 'students.php' || $currentPage === 'edit_student.php') ? 'active' : '' ?>">
                        <span>👩‍🎓</span> Students
                    </a>
                </li>
                <li>
                    <a href="issue_book.php" class="nav-link <?= ($currentPage === 'issue_book.php') ? 'active' : '' ?>">
                        <span>📖</span> Issue Book
                    </a>
                </li>
                <li>
                    <a href="return_book.php" class="nav-link <?= ($currentPage === 'return_book.php') ? 'active' : '' ?>">
                        <span>↩️</span> Return Book
                    </a>
                </li>
                <li>
                    <a href="fines.php" class="nav-link <?= ($currentPage === 'fines.php') ? 'active' : '' ?>">
                        <span>💰</span> Fines
                    </a>
                </li>
                <li>
                    <a href="notifications.php" class="nav-link <?= ($currentPage === 'notifications.php') ? 'active' : '' ?>">
                        <span>📧</span> Gmail Alerts
                        <?php if ($navOverdueCount > 0): ?>
                            <span class="badge-counter" title="<?= $navOverdueCount ?> Overdue Books"><?= $navOverdueCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </nav>

        <!-- User Profile & Logout -->
        <div class="nav-user">
            <div class="user-chip">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION["username"] ?? "A", 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION["username"] ?? "Admin") ?></span>
            </div>
            <a href="logout.php" class="btn-logout" title="Sign out of system">Logout 🚪</a>
        </div>

    </div>
</header>

<main class="main-content">
