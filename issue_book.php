<?php
$pageTitle = "Issue a Book";
require_once "header.php";
require_once "mail_helper.php";

$message = "";
$messageType = "";

// Handle Book Issue
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_issue"])) {
    $student_id = filter_input(INPUT_POST, "student_id", FILTER_VALIDATE_INT);
    $book_id = filter_input(INPUT_POST, "book_id", FILTER_VALIDATE_INT);
    $issue_date = trim($_POST["issue_date"] ?? "");
    $due_date = trim($_POST["due_date"] ?? "");
    $send_email = isset($_POST["send_email"]);

    $validIssueDate = DateTime::createFromFormat("!Y-m-d", $issue_date);
    $validDueDate = DateTime::createFromFormat("!Y-m-d", $due_date);

    if (
        !$student_id || !$book_id ||
        !$validIssueDate || $validIssueDate->format("Y-m-d") !== $issue_date ||
        !$validDueDate || $validDueDate->format("Y-m-d") !== $due_date
    ) {
        $message = "Please select a valid student, book, and valid dates.";
        $messageType = "danger";
    } elseif ($due_date < $issue_date) {
        $message = "The due date cannot be earlier than the issue date.";
        $messageType = "danger";
    } else {
        $conn->begin_transaction();

        try {
            // Verify student exists
            $stmt = $conn->prepare("SELECT student_id, name, email FROM students WHERE student_id = ?");
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$student) {
                throw new Exception("Selected student was not found.");
            }

            // Reserve one copy
            $stmt = $conn->prepare("UPDATE books SET available_copies = available_copies - 1 WHERE book_id = ? AND available_copies > 0");
            $stmt->bind_param("i", $book_id);
            $stmt->execute();
            $reserved = $stmt->affected_rows;
            $stmt->close();

            if ($reserved !== 1) {
                throw new Exception("This book is unavailable or has no copies remaining.");
            }

            // Create issue record
            $stmt = $conn->prepare("
                INSERT INTO issued_books (student_id, book_id, issue_date, due_date, status)
                VALUES (?, ?, ?, ?, 'Issued')
            ");
            $stmt->bind_param("iiss", $student_id, $book_id, $issue_date, $due_date);
            if (!$stmt->execute()) {
                throw new Exception("Could not record book issue: " . $stmt->error);
            }
            $issueId = $conn->insert_id;
            $stmt->close();

            $conn->commit();

            $emailNotice = "";
            if ($send_email) {
                if (!empty($student['email'])) {
                    $emailRes = sendIssueNotification($conn, $issueId);
                    if ($emailRes['success']) {
                        $emailNotice = " 📧 Issue confirmation email delivered to " . htmlspecialchars($student['email']) . ".";
                    } else {
                        $emailNotice = " ⚠️ (Email delivery note: " . htmlspecialchars($emailRes['message']) . ")";
                    }
                } else {
                    $emailNotice = " ℹ️ (Student has no email registered; notification skipped).";
                }
            }

            $message = "Book issued successfully to <strong>" . htmlspecialchars($student['name']) . "</strong>!" . $emailNotice;
            $messageType = "success";

        } catch (Throwable $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $messageType = "danger";
        }
    }
}

// Fetch Students with email status
$students = $conn->query("SELECT student_id, name, roll_no, email FROM students ORDER BY name ASC");

// Fetch Available Books
$books = $conn->query("SELECT book_id, title, author, available_copies, category FROM books WHERE available_copies > 0 ORDER BY title ASC");

// Fetch Issued Books
$issuedBooks = $conn->query("
    SELECT ib.issue_id, s.name AS student_name, s.roll_no, s.email,
           b.title AS book_title, ib.issue_date, ib.due_date,
           DATEDIFF(ib.due_date, CURDATE()) AS days_left,
           DATEDIFF(CURDATE(), ib.due_date) AS overdue_days
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    WHERE ib.status = 'Issued'
    ORDER BY ib.issue_id DESC
");

$settings = getEmailSettings($conn);
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>📖</span> Issue a Book</h1>
        <p>Assign books to registered students and optionally dispatch instant Gmail notifications with due dates.</p>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : '⚠️' ?></span>
        <div><?= $message ?></div>
    </div>
<?php endif; ?>

<!-- Issue Form Card -->
<div class="content-card">
    <div class="card-header">
        <h2><span>📝</span> Issue Form Details</h2>
    </div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="action_issue" value="1">
            <div class="form-grid">
                
                <div class="form-group">
                    <label class="form-label">Select Student <span class="required">*</span></label>
                    <select name="student_id" class="form-control" required>
                        <option value="">-- Choose Student --</option>
                        <?php while ($s = $students->fetch_assoc()): ?>
                            <option value="<?= (int)$s["student_id"] ?>">
                                <?= htmlspecialchars($s["name"]) ?>
                                <?php if (!empty($s["roll_no"])): ?> (<?= htmlspecialchars($s["roll_no"]) ?>)<?php endif; ?>
                                <?= !empty($s["email"]) ? "✉️" : "(No email)" ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Select Book <span class="required">*</span></label>
                    <select name="book_id" class="form-control" required>
                        <option value="">-- Choose Book (In Stock Only) --</option>
                        <?php while ($b = $books->fetch_assoc()): ?>
                            <option value="<?= (int)$b["book_id"] ?>">
                                <?= htmlspecialchars($b["title"]) ?> 
                                (<?= htmlspecialchars($b["category"] ?? "General") ?> — <?= (int)$b["available_copies"] ?> available)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Issue Date <span class="required">*</span></label>
                    <input type="date" name="issue_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Return Due Date <span class="required">*</span></label>
                    <input type="date" name="due_date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
                    <div class="form-hint">Default circulation period: 14 days</div>
                </div>

            </div>

            <!-- Email Notification Checkbox -->
            <label class="toggle-switch-container" style="margin-top: 10px; max-width: 600px;">
                <input type="checkbox" name="send_email" value="1" <?= !empty($settings['notify_on_issue']) ? 'checked' : '' ?>>
                <div>
                    <div class="toggle-label-title">📧 Send Automated Gmail Confirmation to Student</div>
                    <div class="toggle-label-desc">Emails the student an official issue receipt with the due date and library guidelines.</div>
                </div>
            </label>

            <div style="margin-top: 24px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    <span>📖</span> Confirm & Issue Book
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Currently Issued Books Table -->
<div class="content-card">
    <div class="card-header">
        <div>
            <h2><span>📋</span> Currently Issued Books (Circulating)</h2>
            <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                All active borrowings currently checked out from the library.
            </p>
        </div>
        <div class="search-box">
            <span class="search-icon">🔍</span>
            <input type="text" class="form-control" placeholder="Search issued books..." data-search-table="issuedTable">
        </div>
    </div>

    <div class="table-responsive">
        <table class="custom-table" id="issuedTable">
            <thead>
                <tr>
                    <th>Issue ID</th>
                    <th>Student Name</th>
                    <th>Book Title</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Deadline Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($issuedBooks && $issuedBooks->num_rows > 0): ?>
                    <?php while ($row = $issuedBooks->fetch_assoc()): ?>
                        <?php 
                            $isOverdue = ($row["days_left"] < 0);
                        ?>
                        <tr>
                            <td>#<?= (int)$row["issue_id"] ?></td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                <div class="table-subtext">
                                    Roll: <?= htmlspecialchars($row["roll_no"] ?? "N/A") ?> • <?= htmlspecialchars($row["email"] ?? "No email") ?>
                                </div>
                            </td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($row["book_title"]) ?></div>
                            </td>
                            <td><?= date('M d, Y', strtotime($row["issue_date"])) ?></td>
                            <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                            <td>
                                <?php if ($isOverdue): ?>
                                    <span class="badge badge-danger">
                                        ⚠️ Overdue by <?= (int)$row["overdue_days"] ?> days
                                    </span>
                                <?php elseif ($row["days_left"] == 0): ?>
                                    <span class="badge badge-warning">Due Today</span>
                                <?php else: ?>
                                    <span class="badge badge-success">
                                        <?= (int)$row["days_left"] ?> days left
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px; align-items: center;">
                                    <form method="post" action="return_book.php" onsubmit="return confirm('Process return for this book?');" style="display:inline;">
                                        <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            ↩️ Return
                                        </button>
                                    </form>

                                    <?php if ($isOverdue && !empty($row["email"])): ?>
                                        <form method="post" action="notifications.php" style="display:inline;">
                                            <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                            <button type="submit" name="action_send_overdue" class="btn btn-sm btn-danger" title="Send Overdue Notice">
                                                📧 Alert
                                            </button>
                                        </form>
                                    <?php elseif (!empty($row["email"])): ?>
                                        <form method="post" action="notifications.php" style="display:inline;">
                                            <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                            <button type="submit" name="action_send_reminder" class="btn btn-sm btn-secondary" title="Send Friendly Reminder">
                                                ⏰ Remind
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
                            <div class="empty-state-icon">📚</div>
                            <h4>No Books Currently Issued</h4>
                            <p>Use the form above to issue books to registered students.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "footer.php"; ?>
