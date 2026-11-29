<?php
$pageTitle = "Return a Book";
require_once "header.php";
require_once "mail_helper.php";

$message = "";
$messageType = "";

// Display messages from redirect
if (isset($_SESSION["return_message"])) {
    $message = $_SESSION["return_message"];
    $messageType = $_SESSION["return_message_type"] ?? "success";
    unset($_SESSION["return_message"], $_SESSION["return_message_type"]);
}

// Process book return
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $issue_id = filter_input(INPUT_POST, "issue_id", FILTER_VALIDATE_INT);
    $send_receipt = isset($_POST["send_receipt"]) ? true : true; // Default to sending if email exists

    if (!$issue_id || $issue_id <= 0) {
        $_SESSION["return_message"] = "Invalid issue record ID.";
        $_SESSION["return_message_type"] = "danger";
        header("Location: return_book.php");
        exit();
    }

    try {
        $conn->begin_transaction();

        // Find the issue record
        $stmt = $conn->prepare("
            SELECT issue_id, book_id, student_id, due_date, status
            FROM issued_books
            WHERE issue_id = ?
            FOR UPDATE
        ");
        $stmt->bind_param("i", $issue_id);
        $stmt->execute();
        $issue = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$issue) {
            throw new Exception("Issue record not found.");
        }

        if ($issue["status"] !== "Issued") {
            throw new Exception("This book has already been returned.");
        }

        // Calculate late days
        $today = new DateTime("today");
        $dueDate = new DateTime($issue["due_date"]);
        $lateDays = 0;

        if ($today > $dueDate) {
            $lateDays = (int)$dueDate->diff($today)->days;
        }

        // Fine: ₹5 per overdue day
        $fineAmount = $lateDays * 5;

        // Mark book as returned
        $stmt = $conn->prepare("
            UPDATE issued_books
            SET return_date = CURDATE(), status = 'Returned'
            WHERE issue_id = ? AND status = 'Issued'
        ");
        $stmt->bind_param("i", $issue_id);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            throw new Exception("Could not complete return status update.");
        }
        $stmt->close();

        // Increment available book copies
        $book_id = (int)$issue["book_id"];
        $stmt = $conn->prepare("
            UPDATE books
            SET available_copies = available_copies + 1
            WHERE book_id = ?
        ");
        $stmt->bind_param("i", $book_id);
        $stmt->execute();
        $stmt->close();

        // Insert fine if overdue
        if ($fineAmount > 0) {
            $stmt = $conn->prepare("
                INSERT INTO fines (issue_id, amount, paid_status)
                VALUES (?, ?, 'Unpaid')
            ");
            $stmt->bind_param("id", $issue_id, $fineAmount);
            $stmt->execute();
            $stmt->close();
        }

        $conn->commit();

        // Send return receipt via Gmail
        $emailNotice = "";
        $emailRes = sendReturnNotification($conn, $issue_id, $fineAmount);
        if ($emailRes['success']) {
            $emailNotice = " 📧 Return receipt sent to student via Gmail.";
        } else {
            $emailNotice = " ⚠️ (Email delivery note: " . htmlspecialchars($emailRes['message']) . ")";
        }

        if ($fineAmount > 0) {
            $_SESSION["return_message"] = "Book returned successfully! Overdue by <strong>{$lateDays} day(s)</strong>. Fine accrued: <strong>₹" . number_format($fineAmount, 2) . "</strong> (Unpaid)." . $emailNotice;
            $_SESSION["return_message_type"] = "warning";
        } else {
            $_SESSION["return_message"] = "Book returned successfully on time! No fine applicable." . $emailNotice;
            $_SESSION["return_message_type"] = "success";
        }

    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION["return_message"] = $e->getMessage();
        $_SESSION["return_message_type"] = "danger";
    }

    header("Location: return_book.php");
    exit();
}

// Fetch currently issued books
$sql = "
    SELECT ib.issue_id, s.name AS student_name, s.roll_no, s.email,
           b.title AS book_title, ib.issue_date, ib.due_date,
           DATEDIFF(CURDATE(), ib.due_date) AS overdue_days
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    WHERE ib.status = 'Issued'
    ORDER BY ib.due_date ASC
";
$result = $conn->query($sql);
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>↩️</span> Return a Book</h1>
        <p>Process book returns, calculate fines automatically, restore inventory, and send email receipts.</p>
    </div>
    <div class="page-header-actions">
        <span class="badge badge-primary" style="font-size: 13px; padding: 6px 12px;">
            Fine Policy: ₹5.00 / overdue day
        </span>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : (($messageType === 'warning') ? '⚠️' : '❌') ?></span>
        <div><?= $message ?></div>
    </div>
<?php endif; ?>

<div class="content-card">
    <div class="card-header">
        <div>
            <h2><span>📋</span> Active Checkouts Eligible for Return</h2>
            <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                Confirming a return immediately restores the copy to stock and generates receipts.
            </p>
        </div>
        <div class="search-box">
            <span class="search-icon">🔍</span>
            <input type="text" class="form-control" placeholder="Search by student, book..." data-search-table="returnTable">
        </div>
    </div>

    <div class="table-responsive">
        <table class="custom-table" id="returnTable">
            <thead>
                <tr>
                    <th>Issue ID</th>
                    <th>Student Name</th>
                    <th>Book Title</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Fine Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <?php 
                            $overdueDays = max(0, (int)$row["overdue_days"]);
                            $estimatedFine = $overdueDays * 5;
                        ?>
                        <tr>
                            <td>#<?= (int)$row["issue_id"] ?></td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                <div class="table-subtext">Roll: <?= htmlspecialchars($row["roll_no"] ?? "N/A") ?> • <?= htmlspecialchars($row["email"] ?? "No email") ?></div>
                            </td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($row["book_title"]) ?></div>
                            </td>
                            <td><?= date('M d, Y', strtotime($row["issue_date"])) ?></td>
                            <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                            <td>
                                <?php if ($overdueDays > 0): ?>
                                    <span class="badge badge-danger">
                                        Overdue (<?= $overdueDays ?>d) • ₹<?= number_format($estimatedFine, 2) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-success">On Schedule (₹0.00)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="return_book.php" onsubmit="return confirm('Confirm return for <?= htmlspecialchars(addslashes($row['book_title'])) ?>?');">
                                    <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                    <button type="submit" class="btn btn-sm btn-success">
                                        ↩️ Process Return
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr class="empty-row">
                        <td colspan="7" class="empty-state">
                            <div class="empty-state-icon">🎉</div>
                            <h4>No Books Currently Issued</h4>
                            <p>All library items are currently stored safely on the shelves.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "footer.php"; ?>
