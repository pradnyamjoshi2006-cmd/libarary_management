<?php
$pageTitle = "Edit Student Profile";
require_once "header.php";

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: students.php");
    exit;
}

$id = (int)$_GET["id"];
$message = "";
$messageType = "";

// Fetch student details
$stmt = $conn->prepare("SELECT * FROM students WHERE student_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();
$stmt->close();

if (!$student) {
    header("Location: students.php?error=not_found");
    exit;
}

// Update student details
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $roll_no = trim($_POST["roll_no"] ?? "");
    $course = trim($_POST["course"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    if ($name === "" || $course === "") {
        $message = "Name and course are required fields.";
        $messageType = "danger";
    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "danger";
    } else {
        $sql = "UPDATE students
                SET name = ?,
                    roll_no = NULLIF(?, ''),
                    course = ?,
                    email = NULLIF(?, ''),
                    phone = NULLIF(?, '')
                WHERE student_id = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssi", $name, $roll_no, $course, $email, $phone, $id);

        if ($stmt->execute()) {
            $stmt->close();
            header("Location: students.php?updated=1");
            exit;
        } else {
            $message = "Update failed. Check whether the roll number or email is already in use.";
            $messageType = "danger";
            $stmt->close();
        }
    }

    $student["name"] = $name;
    $student["roll_no"] = $roll_no;
    $student["course"] = $course;
    $student["email"] = $email;
    $student["phone"] = $phone;
}
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>✏️</span> Edit Student Profile</h1>
        <p>Update contact information, roll number, or email address for <?= htmlspecialchars($student["name"]) ?>.</p>
    </div>
    <div class="page-header-actions">
        <a href="students.php" class="btn btn-secondary">
            ← Back to Students
        </a>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : '⚠️' ?></span>
        <div><?= htmlspecialchars($message) ?></div>
    </div>
<?php endif; ?>

<div class="content-card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h2><span>👤</span> Student Information (#<?= (int)$student["student_id"] ?>)</h2>
    </div>
    <div class="card-body">
        <form method="post">
            <div class="form-grid">
                
                <div class="form-group">
                    <label class="form-label">Full Name <span class="required">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($student["name"] ?? "") ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Roll Number</label>
                    <input type="text" name="roll_no" class="form-control" value="<?= htmlspecialchars($student["roll_no"] ?? "") ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Course / Program <span class="required">*</span></label>
                    <select name="course" class="form-control" required>
                        <option value="">-- Select Course --</option>
                        <?php
                        $courses = [
                            "FY B.Sc. Computer Science",
                            "SY B.Sc. Computer Science",
                            "TY B.Sc. Computer Science",
                            "BCA",
                            "MCA",
                            "BBA",
                            "MBA",
                            "B.Com",
                            "B.A.",
                            "B.Sc.",
                            "M.Sc.",
                            "Engineering",
                            "Other"
                        ];
                        foreach ($courses as $c):
                        ?>
                            <option value="<?= htmlspecialchars($c) ?>" <?= ($student["course"] === $c) ? "selected" : "" ?>>
                                <?= htmlspecialchars($c) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Email Address (For Gmail Alerts)</label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($student["email"] ?? "") ?>" placeholder="student@example.com">
                    <div class="form-hint">Crucial for automated Gmail notifications and receipts</div>
                </div>

                <div class="form-group">
                    <label class="form-label">Phone Number</label>
                    <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($student["phone"] ?? "") ?>">
                </div>

            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    💾 Save Changes
                </button>
                <a href="students.php" class="btn btn-secondary btn-lg">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once "footer.php"; ?>
