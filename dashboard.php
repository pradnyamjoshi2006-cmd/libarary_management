<?php
$pageTitle = "Library Dashboard";
require_once "header.php";
require_once "mail_helper.php";

// Fetch Stats
$totalBooks = $conn->query("SELECT COUNT(*) AS total FROM books")->fetch_assoc()["total"] ?? 0;
$totalCopies = $conn->query("SELECT SUM(total_copies) AS total, SUM(available_copies) AS avail FROM books")->fetch_assoc();
$availableCopies = $totalCopies["avail"] ?? 0;

$totalStudents = $conn->query("SELECT COUNT(*) AS total FROM students")->fetch_assoc()["total"] ?? 0;

$totalIssued = $conn->query("SELECT COUNT(*) AS total FROM issued_books WHERE status = 'Issued'")->fetch_assoc()["total"] ?? 0;

$totalOverdue = $conn->query("SELECT COUNT(*) AS total FROM issued_books WHERE status = 'Issued' AND due_date < CURDATE()")->fetch_assoc()["total"] ?? 0;

$totalUnpaidFineResult = $conn->query("SELECT SUM(amount) AS total FROM fines WHERE paid_status = 'Unpaid'");
$totalUnpaidFine = $totalUnpaidFineResult->fetch_assoc()["total"] ?? 0;

// Fetch Overdue Books for immediate attention
$overdueList = $conn->query("
    SELECT ib.issue_id, s.name AS student_name, s.email, s.roll_no,
           b.title AS book_title, ib.issue_date, ib.due_date,
           DATEDIFF(CURDATE(), ib.due_date) AS overdue_days,
           DATEDIFF(CURDATE(), ib.due_date) * 5 AS current_fine
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    WHERE ib.status = 'Issued' AND ib.due_date < CURDATE()
    ORDER BY ib.due_date ASC
    LIMIT 5
");

// Fetch Recent Issued Books
$recentIssues = $conn->query("
    SELECT ib.issue_id, s.name AS student_name, s.roll_no,
           b.title AS book_title, ib.issue_date, ib.due_date, ib.status
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    ORDER BY ib.issue_id DESC
    LIMIT 6
");

$settings = getEmailSettings($conn);
$isSmtpConfigured = !empty($settings["smtp_user"]) && !empty($settings["smtp_pass"]);
?>

<!-- Dashboard Hero Header -->
<div class="page-header">
    <div class="page-header-text">
        <h1><span>👋</span> Welcome back, <?= htmlspecialchars($_SESSION["username"]) ?>!</h1>
        <p>Institutional Library Management & Automated Circulation Dashboard • <?= date('l, F j, Y') ?></p>
    </div>
    <div class="page-header-actions">
        <a href="issue_book.php" class="btn btn-primary">
            <span>📖</span> Issue a Book
        </a>
        <a href="books.php" class="btn btn-secondary">
            <span>+</span> Add Book
        </a>
    </div>
</div>

<!-- KPI Stats Grid -->
<div class="stats-grid">
    <div class="stat-card blue">
        <div class="stat-info">
            <h3>Book Titles</h3>
            <div class="stat-number"><?= $totalBooks ?></div>
            <div class="stat-sub"><?= $availableCopies ?> copies currently available</div>
        </div>
        <div class="stat-icon">📚</div>
    </div>

    <div class="stat-card emerald">
        <div class="stat-info">
            <h3>Registered Students</h3>
            <div class="stat-number"><?= $totalStudents ?></div>
            <div class="stat-sub">Active library cardholders</div>
        </div>
        <div class="stat-icon">👩‍🎓</div>
    </div>

    <div class="stat-card indigo">
        <div class="stat-info">
            <h3>Books Issued</h3>
            <div class="stat-number"><?= $totalIssued ?></div>
            <div class="stat-sub">Circulating with students</div>
        </div>
        <div class="stat-icon">📖</div>
    </div>

    <div class="stat-card rose">
        <div class="stat-info">
            <h3>Overdue Books</h3>
            <div class="stat-number"><?= $totalOverdue ?></div>
            <div class="stat-sub"><?= ($totalOverdue > 0) ? 'Requires late fee notification' : 'All returns are on track' ?></div>
        </div>
        <div class="stat-icon">⚠️</div>
    </div>

    <div class="stat-card amber">
        <div class="stat-info">
            <h3>Unpaid Fines</h3>
            <div class="stat-number">₹<?= number_format((float)$totalUnpaidFine, 2) ?></div>
            <div class="stat-sub">From returned overdue books</div>
        </div>
        <div class="stat-icon">💰</div>
    </div>
</div>

<!-- Gmail Engine Status Banner -->
<div class="content-card" style="background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); color: white; border: none; margin-bottom: 28px;">
    <div class="card-body" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; border-radius: 12px; background: rgba(59, 130, 246, 0.2); border: 1px solid rgba(59, 130, 246, 0.4); display: flex; align-items: center; justify-content: center; font-size: 24px;">
                📧
            </div>
            <div>
                <h3 style="color: white; font-size: 17px; margin-bottom: 4px;">Gmail Notification Engine</h3>
                <p style="color: #94a3b8; font-size: 13px; margin: 0;">
                    <?php if ($isSmtpConfigured): ?>
                        Automated Gmail notifications are active using <strong><?= htmlspecialchars($settings["smtp_user"]) ?></strong> (Port <?= (int)$settings["smtp_port"] ?> <?= strtoupper($settings["smtp_secure"]) ?>).
                    <?php else: ?>
                        Configure your Gmail SMTP settings to send instant issue/return receipts and overdue alerts.
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div>
            <a href="notifications.php" class="btn btn-primary" style="background: #3b82f6;">
                <?= $isSmtpConfigured ? 'Manage Notifications & Logs →' : '⚙️ Setup Gmail SMTP Now' ?>
            </a>
        </div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
    
    <!-- Urgent Overdue Books Section -->
    <div class="content-card">
        <div class="card-header">
            <h2><span>🚨</span> Urgent: Overdue Books</h2>
            <?php if ($totalOverdue > 0): ?>
                <a href="notifications.php" class="btn btn-sm btn-danger">
                    Send All Alerts (<?= $totalOverdue ?>)
                </a>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Book</th>
                        <th>Due Date</th>
                        <th>Fine</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($overdueList && $overdueList->num_rows > 0): ?>
                        <?php while ($row = $overdueList->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                    <div class="table-subtext"><?= htmlspecialchars($row["roll_no"] ?? "") ?></div>
                                </td>
                                <td><?= htmlspecialchars($row["book_title"]) ?></td>
                                <td>
                                    <span class="badge badge-danger">
                                        <?= (int)$row["overdue_days"] ?>d late
                                    </span>
                                </td>
                                <td>
                                    <strong style="color: #b91c1c;">₹<?= number_format((float)$row["current_fine"], 2) ?></strong>
                                </td>
                                <td>
                                    <form method="post" action="notifications.php" style="display:inline;">
                                        <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                        <button type="submit" name="action_send_overdue" class="btn btn-sm btn-danger" title="Send Gmail Alert">
                                            📧 Alert
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr class="empty-row">
                            <td colspan="5" class="empty-state">
                                <div class="empty-state-icon">✅</div>
                                <h4>No Overdue Books</h4>
                                <p>All borrowed books are within their return due dates.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Checkouts Section -->
    <div class="content-card">
        <div class="card-header">
            <h2><span>📖</span> Recent Issued Books</h2>
            <a href="issue_book.php" class="btn btn-sm btn-secondary">
                View All
            </a>
        </div>

        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Book Title</th>
                        <th>Due Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentIssues && $recentIssues->num_rows > 0): ?>
                        <?php while ($row = $recentIssues->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                    <div class="table-subtext"><?= htmlspecialchars($row["roll_no"] ?? "") ?></div>
                                </td>
                                <td><?= htmlspecialchars($row["book_title"]) ?></td>
                                <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                                <td>
                                    <?php if ($row["status"] === 'Issued'): ?>
                                        <span class="badge badge-primary">Issued</span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Returned</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr class="empty-row">
                            <td colspan="4" class="empty-state">
                                <div class="empty-state-icon">📚</div>
                                <h4>No Recent Issues</h4>
                                <p>No books have been checked out yet.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php require_once "footer.php"; ?>
