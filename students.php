<?php
$pageTitle = "Manage Students";
require_once "header.php";

$message = "";
$messageType = "";

// Handle query string notifications
if (isset($_GET["updated"])) {
    $message = "Student record updated successfully!";
    $messageType = "success";
} elseif (isset($_GET["deleted"])) {
    $message = "Student record deleted successfully!";
    $messageType = "success";
} elseif (isset($_GET["error"]) && $_GET["error"] === "has_issues") {
    $message = "This student cannot be deleted because they have active or past book borrowing records.";
    $messageType = "danger";
} elseif (isset($_GET["error"]) && $_GET["error"] === "not_found") {
    $message = "Student not found or already deleted.";
    $messageType = "warning";
}

// Add student
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_add_student"])) {
    $name = trim($_POST["name"] ?? "");
    $roll_no = trim($_POST["roll_no"] ?? "");
    $course = trim($_POST["course"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    if ($name === "" || $course === "") {
        $message = "Student name and course are required fields.";
        $messageType = "danger";
    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "danger";
    } else {
        $sql = "INSERT INTO students (name, roll_no, course, email, phone)
                VALUES (?, NULLIF(?, ''), ?, NULLIF(?, ''), NULLIF(?, ''))";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssss", $name, $roll_no, $course, $email, $phone);

        if ($stmt->execute()) {
            $message = "Student '<strong>" . htmlspecialchars($name) . "</strong>' added successfully!";
            $messageType = "success";
        } else {
            $message = "Could not add student. Check whether the roll number or email is already registered.";
            $messageType = "danger";
        }
        $stmt->close();
    }
}

// Fetch all students
$result = $conn->query("
    SELECT s.*, 
           (SELECT COUNT(*) FROM issued_books ib WHERE ib.student_id = s.student_id AND ib.status = 'Issued') AS active_borrows
    FROM students s
    ORDER BY s.student_id DESC
");
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>👩‍🎓</span> Manage Students</h1>
        <p>Register student cardholders, manage contact information, and ensure valid emails for Gmail alerts.</p>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : '⚠️' ?></span>
        <div><?= $message ?></div>
    </div>
<?php endif; ?>

<!-- Add Student Form Card -->
<div class="content-card">
    <div class="card-header">
        <h2><span>➕</span> Register New Student Cardholder</h2>
    </div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="action_add_student" value="1">
            <div class="form-grid">
                
                <div class="form-group">
                    <label class="form-label">Full Name <span class="required">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Aarav Sharma" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Roll Number</label>
                    <input type="text" name="roll_no" class="form-control" placeholder="e.g. CS2026-001">
                </div>

                <div class="form-group">
                    <label class="form-label">Course / Program <span class="required">*</span></label>
                    <select name="course" class="form-control" required>
                        <option value="">-- Select Course --</option>
                        <option value="FY B.Sc. Computer Science">FY B.Sc. Computer Science</option>
                        <option value="SY B.Sc. Computer Science">SY B.Sc. Computer Science</option>
                        <option value="TY B.Sc. Computer Science">TY B.Sc. Computer Science</option>
                        <option value="BCA">BCA</option>
                        <option value="MCA">MCA</option>
                        <option value="BBA">BBA</option>
                        <option value="MBA">MBA</option>
                        <option value="B.Com">B.Com</option>
                        <option value="B.A.">B.A.</option>
                        <option value="B.Sc.">B.Sc.</option>
                        <option value="M.Sc.">M.Sc.</option>
                        <option value="Engineering">Engineering</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Email Address (For Gmail Alerts)</label>
                    <input type="email" name="email" class="form-control" placeholder="student@example.com">
                    <div class="form-hint">Book issue receipts & overdue warnings will be delivered here</div>
                </div>

                <div class="form-group">
                    <label class="form-label">Contact Phone</label>
                    <input type="tel" name="phone" class="form-control" placeholder="+91 98765 43210">
                </div>

            </div>

            <div style="margin-top: 20px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    <span>➕</span> Register Student
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Registered Students Table -->
<div class="content-card">
    <div class="card-header">
        <div>
            <h2><span>📋</span> Registered Students Directory</h2>
            <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                Showing all enrolled student members in the library registry.
            </p>
        </div>
        <div class="search-box">
            <span class="search-icon">🔍</span>
            <input type="text" class="form-control" placeholder="Search by name, roll no, email..." data-search-table="studentsTable">
        </div>
    </div>

    <div class="table-responsive">
        <table class="custom-table" id="studentsTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Student Name</th>
                    <th>Roll Number</th>
                    <th>Course</th>
                    <th>Email Address</th>
                    <th>Phone</th>
                    <th>Active Borrows</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($student = $result->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$student["student_id"] ?></td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($student["name"]) ?></div>
                            </td>
                            <td><?= htmlspecialchars($student["roll_no"] ?? "N/A") ?></td>
                            <td>
                                <span class="badge badge-neutral"><?= htmlspecialchars($student["course"] ?? "") ?></span>
                            </td>
                            <td>
                                <?php if (!empty($student["email"])): ?>
                                    <span style="color: #2563eb; font-weight: 500;">✉️ <?= htmlspecialchars($student["email"]) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-warning">No email</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($student["phone"] ?? "—") ?></td>
                            <td>
                                <?php if ($student["active_borrows"] > 0): ?>
                                    <span class="badge badge-primary"><?= (int)$student["active_borrows"] ?> book(s)</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">0 active</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px; align-items: center;">
                                    <a class="btn btn-sm btn-secondary" href="edit_student.php?id=<?= (int)$student["student_id"] ?>" title="Edit Student">
                                        ✏️ Edit
                                    </a>

                                    <form method="post" action="delete_student.php" onsubmit="return confirm('Are you sure you want to delete this student record?');" style="display:inline;">
                                        <input type="hidden" name="id" value="<?= (int)$student["student_id"] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete Student">
                                            🗑️
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr class="empty-row">
                        <td colspan="8" class="empty-state">
                            <div class="empty-state-icon">👩‍🎓</div>
                            <h4>No Students Registered</h4>
                            <p>Add student cardholders using the registration form above.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "footer.php"; ?>
