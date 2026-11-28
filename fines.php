<?php
$pageTitle = "Fine & Overdue Management";
require_once "header.php";
require_once "mail_helper.php";

$message = "";
$messageType = "";

// Mark fine as paid
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_pay_fine"])) {
    $fine_id = filter_input(INPUT_POST, "fine_id", FILTER_VALIDATE_INT);

    if (!$fine_id || $fine_id <= 0) {
        $message = "Invalid fine ID.";
        $messageType = "danger";
    } else {
        $stmt = $conn->prepare("
            UPDATE fines
            SET paid_status = 'Paid', paid_date = NOW()
            WHERE fine_id = ? AND paid_status = 'Unpaid'
        ");
        $stmt->bind_param("i", $fine_id);
        $stmt->execute();

        if ($stmt->affected_rows === 1) {
            $message = "Fine marked as Paid successfully!";
            $messageType = "success";
        } else {
            $message = "Fine was already marked as paid or record was not found.";
            $messageType = "warning";
        }
        $stmt->close();
    }
}

// Stats
$totalUnpaidFine = $conn->query("SELECT SUM(amount) AS total FROM fines WHERE paid_status = 'Unpaid'")->fetch_assoc()["total"] ?? 0;
$totalPaidFine = $conn->query("SELECT SUM(amount) AS total FROM fines WHERE paid_status = 'Paid'")->fetch_assoc()["total"] ?? 0;
$unpaidRecordsCount = $conn->query("SELECT COUNT(*) AS total FROM fines WHERE paid_status = 'Unpaid'")->fetch_assoc()["total"] ?? 0;

// Currently overdue books
$overdueSql = "
    SELECT
        ib.issue_id,
        s.student_id,
        s.name AS student_name,
        s.roll_no,
        s.email,
        b.title AS book_title,
        ib.issue_date,
        ib.due_date,
        DATEDIFF(CURDATE(), ib.due_date) AS overdue_days,
        DATEDIFF(CURDATE(), ib.due_date) * 5 AS current_fine
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    WHERE ib.status = 'Issued'
      AND ib.due_date < CURDATE()
    ORDER BY ib.due_date ASC
";
$overdueResult = $conn->query($overdueSql);

// Fine records for returned books
$finesSql = "
    SELECT
        f.fine_id,
        s.name AS student_name,
        s.roll_no,
        s.email,
        b.title AS book_title,
        ib.due_date,
        ib.return_date,
        f.amount,
        f.paid_status,
        f.paid_date
    FROM fines f
    JOIN issued_books ib ON f.issue_id = ib.issue_id
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    ORDER BY f.fine_id DESC
";
$finesResult = $conn->query($finesSql);
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>💰</span> Fine & Overdue Management</h1>
        <p>Monitor late returns, calculate overdue charges (₹5.00/day), record fine settlements, and send payment notices.</p>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : '⚠️' ?></span>
        <div><?= htmlspecialchars($message) ?></div>
    </div>
<?php endif; ?>

<!-- Summary Cards -->
<div class="stats-grid">
    <div class="stat-card rose">
        <div class="stat-info">
            <h3>Outstanding Fines</h3>
            <div class="stat-number">₹<?= number_format((float)$totalUnpaidFine, 2) ?></div>
            <div class="stat-sub"><?= $unpaidRecordsCount ?> unpaid fine record(s) pending collection</div>
        </div>
        <div class="stat-icon">⏳</div>
    </div>

    <div class="stat-card emerald">
        <div class="stat-info">
            <h3>Total Collected</h3>
            <div class="stat-number">₹<?= number_format((float)$totalPaidFine, 2) ?></div>
            <div class="stat-sub">Settled fine payments to date</div>
        </div>
        <div class="stat-icon">💵</div>
    </div>

    <div class="stat-card amber">
        <div class="stat-info">
            <h3>Currently Overdue</h3>
            <div class="stat-number"><?= $overdueResult->num_rows ?></div>
            <div class="stat-sub">Books not yet returned past due date</div>
        </div>
        <div class="stat-icon">⚠️</div>
    </div>
</div>

<!-- SECTION 1: Currently Overdue Books -->
<div class="content-card">
    <div class="card-header">
        <div>
            <h2><span>⚠️</span> Currently Overdue Books (Active Checkouts)</h2>
            <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                Fines accrue daily at ₹5.00/day until the book is checked in at the desk.
            </p>
        </div>
        <?php if ($overdueResult->num_rows > 0): ?>
            <a href="notifications.php" class="btn btn-danger btn-sm">
                📧 Send Gmail Overdue Alerts
            </a>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Issue ID</th>
                    <th>Student Name</th>
                    <th>Book Title</th>
                    <th>Due Date</th>
                    <th>Overdue Days</th>
                    <th>Accumulated Fine</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($overdueResult && $overdueResult->num_rows > 0): ?>
                    <?php while ($row = $overdueResult->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["issue_id"] ?></td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                <div class="table-subtext">Roll: <?= htmlspecialchars($row["roll_no"] ?? "N/A") ?> • <?= htmlspecialchars($row["email"] ?? "No email") ?></div>
                            </td>
                            <td><?= htmlspecialchars($row["book_title"]) ?></td>
                            <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                            <td>
                                <span class="badge badge-danger">
                                    <?= (int)$row["overdue_days"] ?> day(s) late
                                </span>
                            </td>
                            <td>
                                <strong style="color: #b91c1c; font-size: 15px;">₹<?= number_format((float)$row["current_fine"], 2) ?></strong>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px;">
                                    <form method="post" action="return_book.php" onsubmit="return confirm('Process return for this book?');">
                                        <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            ↩️ Return
                                        </button>
                                    </form>

                                    <?php if (!empty($row["email"])): ?>
                                        <form method="post" action="notifications.php">
                                            <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                            <button type="submit" name="action_send_overdue" class="btn btn-sm btn-danger" title="Send Gmail Overdue Warning">
                                                📧 Alert
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr class="empty-row">
                        <td colspan="7" class="empty-state">
                            <div class="empty-state-icon">✅</div>
                            <h4>No Currently Overdue Books</h4>
                            <p>Every circulating library book is within its due date period.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- SECTION 2: Returned Books Fine Records -->
<div class="content-card">
    <div class="card-header">
        <div>
            <h2><span>📋</span> Returned Books — Fine Settlement Ledger</h2>
            <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                Historical fines generated upon late return of library books.
            </p>
        </div>
        <div class="search-box">
            <span class="search-icon">🔍</span>
            <input type="text" class="form-control" placeholder="Search fines ledger..." data-search-table="finesTable">
        </div>
    </div>

    <div class="table-responsive">
        <table class="custom-table" id="finesTable">
            <thead>
                <tr>
                    <th>Fine ID</th>
                    <th>Student Name</th>
                    <th>Book Title</th>
                    <th>Due Date</th>
                    <th>Return Date</th>
                    <th>Fine Amount</th>
                    <th>Payment Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($finesResult && $finesResult->num_rows > 0): ?>
                    <?php while ($row = $finesResult->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["fine_id"] ?></td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                <div class="table-subtext">Roll: <?= htmlspecialchars($row["roll_no"] ?? "N/A") ?></div>
                            </td>
                            <td><?= htmlspecialchars($row["book_title"]) ?></td>
                            <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                            <td><?= !empty($row["return_date"]) ? date('M d, Y', strtotime($row["return_date"])) : 'N/A' ?></td>
                            <td>
                                <strong>₹<?= number_format((float)$row["amount"], 2) ?></strong>
                            </td>
                            <td>
                                <?php if ($row["paid_status"] === "Paid"): ?>
                                    <span class="badge badge-success">● Paid</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">● Unpaid</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row["paid_status"] === "Unpaid"): ?>
                                    <form method="post" onsubmit="return confirm('Confirm receipt of ₹<?= number_format((float)$row['amount'], 2) ?> fine payment?');">
                                        <input type="hidden" name="action_pay_fine" value="1">
                                        <input type="hidden" name="fine_id" value="<?= (int)$row["fine_id"] ?>">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            Mark as Paid ✓
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 13px;">Settled</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr class="empty-row">
                        <td colspan="8" class="empty-state">
                            <div class="empty-state-icon">📋</div>
                            <h4>No Fine Records Found</h4>
                            <p>No late fee penalties have been logged on returned books.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "footer.php"; ?>
