<?php
$pageTitle = "Gmail Notifications & SMTP Engine";
require_once "header.php";
require_once "mail_helper.php";

$message = "";
$messageType = "";

// Handle Settings Update
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_save_settings"])) {
    $smtp_host = trim($_POST["smtp_host"] ?? "smtp.gmail.com");
    $smtp_port = (int)($_POST["smtp_port"] ?? 587);
    $smtp_secure = trim($_POST["smtp_secure"] ?? "tls");
    $smtp_user = trim($_POST["smtp_user"] ?? "");
    $smtp_pass = trim($_POST["smtp_pass"] ?? "");
    $sender_name = trim($_POST["sender_name"] ?? "Library Management System");
    $sender_email = trim($_POST["sender_email"] ?? $smtp_user);
    $brevo_api_key = trim($_POST["brevo_api_key"] ?? "");

    $notifications_enabled = isset($_POST["notifications_enabled"]) ? 1 : 0;
    $notify_on_issue = isset($_POST["notify_on_issue"]) ? 1 : 0;
    $notify_on_return = isset($_POST["notify_on_return"]) ? 1 : 0;
    $notify_on_overdue = isset($_POST["notify_on_overdue"]) ? 1 : 0;

    $stmt = $conn->prepare("
        UPDATE email_settings
        SET smtp_host = ?, smtp_port = ?, smtp_secure = ?, smtp_user = ?, smtp_pass = ?,
            sender_name = ?, sender_email = ?, brevo_api_key = ?, notifications_enabled = ?,
            notify_on_issue = ?, notify_on_return = ?, notify_on_overdue = ?
        WHERE id = 1
    ");
    $stmt->bind_param(
        "sissssssiiii",
        $smtp_host, $smtp_port, $smtp_secure, $smtp_user, $smtp_pass,
        $sender_name, $sender_email, $brevo_api_key, $notifications_enabled,
        $notify_on_issue, $notify_on_return, $notify_on_overdue
    );

    if ($stmt->execute()) {
        $message = "Gmail SMTP configuration updated successfully!";
        $messageType = "success";
    } else {
        $message = "Failed to update email settings: " . $stmt->error;
        $messageType = "danger";
    }
    $stmt->close();
}

// Handle Test Email
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_test_email"])) {
    $test_email = trim($_POST["test_email"] ?? "");
    if (!filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid test recipient email address.";
        $messageType = "danger";
    } else {
        $res = sendTestNotification($conn, $test_email);
        $message = $res['message'];
        $messageType = $res['success'] ? "success" : "danger";
    }
}

// Handle Single Overdue Email
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_send_overdue"])) {
    $issue_id = (int)($_POST["issue_id"] ?? 0);
    if ($issue_id > 0) {
        $res = sendOverdueNotification($conn, $issue_id);
        $message = $res['message'];
        $messageType = $res['success'] ? "success" : "danger";
    }
}

// Handle Single Reminder Email
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_send_reminder"])) {
    $issue_id = (int)($_POST["issue_id"] ?? 0);
    if ($issue_id > 0) {
        $res = sendDueReminderNotification($conn, $issue_id);
        $message = $res['message'];
        $messageType = $res['success'] ? "success" : "danger";
    }
}

// Handle Bulk Overdue Alert
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_bulk_overdue"])) {
    $overdueIssues = $conn->query("
        SELECT ib.issue_id, s.name, s.email
        FROM issued_books ib
        JOIN students s ON ib.student_id = s.student_id
        WHERE ib.status = 'Issued' AND ib.due_date < CURDATE() AND s.email IS NOT NULL AND s.email != ''
    ");
    
    $sentCount = 0;
    $failedCount = 0;
    while ($row = $overdueIssues->fetch_assoc()) {
        $res = sendOverdueNotification($conn, $row['issue_id']);
        if ($res['success']) {
            $sentCount++;
        } else {
            $failedCount++;
        }
    }

    if ($sentCount > 0 || $failedCount > 0) {
        $message = "Batch notification completed: {$sentCount} overdue alert(s) sent successfully. {$failedCount} failed.";
        $messageType = ($failedCount === 0) ? "success" : "warning";
    } else {
        $message = "No overdue students with registered email addresses found.";
        $messageType = "info";
    }
}

// Handle Custom Email
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_send_custom"])) {
    $custom_email = trim($_POST["custom_email"] ?? "");
    $custom_name = trim($_POST["custom_name"] ?? "Student");
    $custom_subject = trim($_POST["custom_subject"] ?? "");
    $custom_body = trim($_POST["custom_body"] ?? "");

    if (empty($custom_email) || empty($custom_subject) || empty($custom_body)) {
        $message = "Please complete all custom email fields (Recipient, Subject, Message).";
        $messageType = "danger";
    } else {
        $res = sendCustomNotification($conn, $custom_email, $custom_name, $custom_subject, $custom_body);
        $message = $res['message'];
        $messageType = $res['success'] ? "success" : "danger";
    }
}

// Fetch Settings
$settings = getEmailSettings($conn);

// Fetch KPI Stats
$statSent = $conn->query("SELECT COUNT(*) AS total FROM notification_logs WHERE status = 'Sent'")->fetch_assoc()["total"] ?? 0;
$statFailed = $conn->query("SELECT COUNT(*) AS total FROM notification_logs WHERE status = 'Failed'")->fetch_assoc()["total"] ?? 0;

// Fetch Overdue Books
$overdueResult = $conn->query("
    SELECT ib.issue_id, s.name AS student_name, s.email, s.roll_no,
           b.title AS book_title, ib.issue_date, ib.due_date,
           DATEDIFF(CURDATE(), ib.due_date) AS overdue_days,
           DATEDIFF(CURDATE(), ib.due_date) * 5 AS current_fine
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    WHERE ib.status = 'Issued' AND ib.due_date < CURDATE()
    ORDER BY ib.due_date ASC
");

// Fetch Due Soon Books (Due in next 3 days)
$dueSoonResult = $conn->query("
    SELECT ib.issue_id, s.name AS student_name, s.email, s.roll_no,
           b.title AS book_title, ib.due_date,
           DATEDIFF(ib.due_date, CURDATE()) AS days_left
    FROM issued_books ib
    JOIN students s ON ib.student_id = s.student_id
    JOIN books b ON ib.book_id = b.book_id
    WHERE ib.status = 'Issued' AND ib.due_date >= CURDATE() AND ib.due_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
    ORDER BY ib.due_date ASC
");

// Fetch Recent Logs
$logsResult = $conn->query("SELECT * FROM notification_logs ORDER BY log_id DESC LIMIT 50");

// Fetch Student List for Custom Email Dropdown
$studentsList = $conn->query("SELECT student_id, name, email, roll_no FROM students WHERE email IS NOT NULL AND email != '' ORDER BY name ASC");

$hasAppsScript = !empty($settings["apps_script_url"]);
$hasBrevoKey = !empty($settings["brevo_api_key"]);
$isSmtpConfigured = $hasAppsScript || $hasBrevoKey || (!empty($settings["smtp_user"]) && !empty($settings["smtp_pass"]));
$displaySender = !empty($settings["sender_email"]) ? $settings["sender_email"] : ($settings["smtp_user"] ?? "");
?>

<!-- Page Header -->
<div class="page-header">
    <div class="page-header-text">
        <h1><span>📧</span> Gmail Notification Engine</h1>
        <p>Send automated book issue receipts, return confirmations, and instant overdue warning alerts.</p>
    </div>
    <div class="page-header-actions">
        <?php if ($hasAppsScript): ?>
            <span class="badge badge-success" style="font-size: 13px; padding: 7px 14px;">
                ● Gmail Apps Script Relay Active
            </span>
        <?php elseif ($hasBrevoKey): ?>
            <span class="badge badge-success" style="font-size: 13px; padding: 7px 14px;">
                ● Brevo HTTPS API Active (<?= htmlspecialchars($displaySender ?: 'Configured') ?>)
            </span>
        <?php elseif ($isSmtpConfigured): ?>
            <span class="badge badge-success" style="font-size: 13px; padding: 7px 14px;">
                ● Gmail SMTP Connected (<?= htmlspecialchars($settings["smtp_user"]) ?>)
            </span>
        <?php else: ?>
            <span class="badge badge-warning" style="font-size: 13px; padding: 7px 14px;">
                ⚠️ Email Setup Incomplete
            </span>
        <?php endif; ?>
    </div>
</div>

<!-- Alert Message -->
<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : (($messageType === 'danger') ? '❌' : 'ℹ️') ?></span>
        <div><?= htmlspecialchars($message) ?></div>
    </div>
<?php endif; ?>

<!-- KPI Overview -->
<div class="stats-grid">
    <div class="stat-card emerald">
        <div class="stat-info">
            <h3>Emails Delivered</h3>
            <div class="stat-number"><?= $statSent ?></div>
            <div class="stat-sub">Lifetime notifications sent</div>
        </div>
        <div class="stat-icon">📨</div>
    </div>

    <div class="stat-card rose">
        <div class="stat-info">
            <h3>Pending Overdue</h3>
            <div class="stat-number"><?= $overdueResult->num_rows ?></div>
            <div class="stat-sub">Students awaiting late notices</div>
        </div>
        <div class="stat-icon">⚠️</div>
    </div>

    <div class="stat-card amber">
        <div class="stat-info">
            <h3>Due in 3 Days</h3>
            <div class="stat-number"><?= $dueSoonResult->num_rows ?></div>
            <div class="stat-sub">Upcoming return deadlines</div>
        </div>
        <div class="stat-icon">⏰</div>
    </div>

    <div class="stat-card blue">
        <div class="stat-info">
            <h3>Email Engine</h3>
            <div class="stat-number" style="font-size: 20px; margin-top: 6px;"><?= $hasAppsScript ? 'Apps Script' : ($hasBrevoKey ? 'Brevo API' : ($isSmtpConfigured ? 'SMTP Active' : 'Unset')) ?></div>
            <div class="stat-sub"><?= ($hasAppsScript || $hasBrevoKey) ? 'HTTPS Port 443 (Render Ready)' : htmlspecialchars($settings["smtp_host"]) ?></div>
        </div>
        <div class="stat-icon">⚙️</div>
    </div>
</div>

<!-- Tab Navigation -->
<div class="tabs-wrapper">
    <div class="nav-tabs">
        <button type="button" class="tab-btn active" data-tab="tab-overdue">
            <span>⚠️</span> Overdue & Due Reminders
            <?php if ($overdueResult->num_rows > 0): ?>
                <span class="badge badge-danger"><?= $overdueResult->num_rows ?></span>
            <?php endif; ?>
        </button>
        <button type="button" class="tab-btn" data-tab="tab-settings">
            <span>⚙️</span> Gmail SMTP Settings & Test
        </button>
        <button type="button" class="tab-btn" data-tab="tab-custom">
            <span>✉️</span> Compose Custom Email
        </button>
        <button type="button" class="tab-btn" data-tab="tab-logs">
            <span>📋</span> Notification Audit Logs
        </button>
    </div>

    <!-- TAB 1: Overdue Alerts & Due Reminders -->
    <div id="tab-overdue" class="tab-pane active">
        
        <!-- Overdue Section -->
        <div class="content-card">
            <div class="card-header">
                <div>
                    <h2><span>🚨</span> Students with Overdue Books</h2>
                    <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                        These students have passed their due dates. You can notify them individually or trigger a bulk alert.
                    </p>
                </div>
                <?php if ($overdueResult->num_rows > 0): ?>
                    <form method="post" onsubmit="return confirm('Send automated Gmail overdue warnings to ALL overdue students with email addresses?');">
                        <button type="submit" name="action_bulk_overdue" class="btn btn-danger">
                            🚀 Notify All Overdue Students (<?= $overdueResult->num_rows ?>)
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="custom-table" id="overdueTable">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Roll Number</th>
                            <th>Book Title</th>
                            <th>Due Date</th>
                            <th>Days Overdue</th>
                            <th>Accrued Fine</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($overdueResult->num_rows > 0): ?>
                            <?php while ($row = $overdueResult->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                        <div class="table-subtext">
                                            <?= !empty($row["email"]) ? htmlspecialchars($row["email"]) : '<span style="color: #ef4444;">No email registered</span>' ?>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($row["roll_no"] ?? "N/A") ?></td>
                                    <td><?= htmlspecialchars($row["book_title"]) ?></td>
                                    <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                                    <td>
                                        <span class="badge badge-danger">
                                            <?= (int)$row["overdue_days"] ?> days late
                                        </span>
                                    </td>
                                    <td>
                                        <strong style="color: #b91c1c;">₹<?= number_format((float)$row["current_fine"], 2) ?></strong>
                                    </td>
                                    <td>
                                        <?php if (!empty($row["email"])): ?>
                                            <form method="post" style="display:inline;">
                                                <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                                <button type="submit" name="action_send_overdue" class="btn btn-sm btn-danger">
                                                    📧 Send Gmail Alert
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <a href="edit_student.php?id=<?= (int)$row["student_id"] ?? '' ?>" class="btn btn-sm btn-secondary">
                                                + Add Email
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr class="empty-row">
                                <td colspan="7" class="empty-state">
                                    <div class="empty-state-icon">🎉</div>
                                    <h4>No Overdue Books</h4>
                                    <p>All issued library books are currently returned or on schedule!</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Due Soon Section -->
        <div class="content-card">
            <div class="card-header">
                <div>
                    <h2><span>⏰</span> Books Due in Next 3 Days (Friendly Reminders)</h2>
                    <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                        Send courtesy reminders before the due date so students can return or renew books in time.
                    </p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Book Title</th>
                            <th>Due Date</th>
                            <th>Time Remaining</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($dueSoonResult->num_rows > 0): ?>
                            <?php while ($row = $dueSoonResult->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div class="table-book-title"><?= htmlspecialchars($row["student_name"]) ?></div>
                                        <div class="table-subtext"><?= htmlspecialchars($row["email"] ?? "No email") ?></div>
                                    </td>
                                    <td><?= htmlspecialchars($row["book_title"]) ?></td>
                                    <td><?= date('M d, Y', strtotime($row["due_date"])) ?></td>
                                    <td>
                                        <span class="badge badge-warning">
                                            <?= ((int)$row["days_left"] === 0) ? "Due Today" : "Due in " . (int)$row["days_left"] . " day(s)" ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($row["email"])): ?>
                                            <form method="post" style="display:inline;">
                                                <input type="hidden" name="issue_id" value="<?= (int)$row["issue_id"] ?>">
                                                <button type="submit" name="action_send_reminder" class="btn btn-sm btn-warning">
                                                    ⏰ Send Reminder
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="badge badge-neutral">No Email</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr class="empty-row">
                                <td colspan="5" class="empty-state">
                                    <div class="empty-state-icon">📅</div>
                                    <h4>No Books Due Soon</h4>
                                    <p>No issued books have due dates within the next 3 days.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- TAB 2: Gmail SMTP Settings -->
    <div id="tab-settings" class="tab-pane">
        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
            
            <!-- Settings Form Card -->
            <div class="content-card">
                <div class="card-header">
                    <h2><span>⚙️</span> Gmail SMTP Server Configuration</h2>
                </div>
                <div class="card-body">
                    <form method="post">
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">SMTP Host <span class="required">*</span></label>
                                <input type="text" name="smtp_host" class="form-control" value="<?= htmlspecialchars($settings['smtp_host']) ?>" required>
                                <div class="form-hint">Default for Google: <code>smtp.gmail.com</code></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">SMTP Port <span class="required">*</span></label>
                                <input type="number" name="smtp_port" class="form-control" value="<?= (int)$settings['smtp_port'] ?>" required>
                                <div class="form-hint">Port <strong>587</strong> for TLS or <strong>465</strong> for SSL</div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Encryption Type</label>
                                <select name="smtp_secure" class="form-control">
                                    <option value="tls" <?= ($settings['smtp_secure'] === 'tls') ? 'selected' : '' ?>>TLS (Recommended - Port 587)</option>
                                    <option value="ssl" <?= ($settings['smtp_secure'] === 'ssl') ? 'selected' : '' ?>>SSL (Port 465)</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Sender Display Name</label>
                                <input type="text" name="sender_name" class="form-control" value="<?= htmlspecialchars($settings['sender_name']) ?>" required>
                                <div class="form-hint">e.g. <code>Central Library Desk</code></div>
                            </div>

                            <div class="form-group full-width">
                                <label class="form-label">Your Gmail Address (SMTP Username)</label>
                                <input type="email" name="smtp_user" class="form-control" placeholder="yourlibrary@gmail.com" value="<?= htmlspecialchars($settings['smtp_user']) ?>">
                                <div class="form-hint">The Gmail account from which library notifications will be sent</div>
                            </div>

                            <div class="form-group full-width">
                                <label class="form-label">Google 16-Character App Password</label>
                                <input type="password" name="smtp_pass" class="form-control" placeholder="e.g. abcd efgh ijkl mnop" value="<?= htmlspecialchars($settings['smtp_pass']) ?>">
                                <div class="form-hint">
                                    For direct SMTP (local/paid hosts). Note: Render Free tier blocks SMTP ports 465/587 — use Brevo API Key below instead.
                                </div>
                            </div>

                            <div class="form-group full-width">
                                <label class="form-label">Sender Email Address</label>
                                <input type="email" name="sender_email" class="form-control" placeholder="Leave empty to use Gmail address above" value="<?= htmlspecialchars($settings['sender_email']) ?>">
                            </div>

                            <div class="form-group full-width">
                                <label class="form-label">Brevo API Key (Recommended for Render Free Tier)</label>
                                <input type="password" name="brevo_api_key" class="form-control" placeholder="xkeysib-... (or set BREVO_API_KEY in Render Environment)" value="<?= htmlspecialchars($settings['brevo_api_key'] ?? '') ?>">
                                <div class="form-hint">
                                    Sends via HTTPS (Port 443) so it works on Render Free tier without blocked SMTP ports.
                                </div>
                            </div>
                        </div>

                        <h3 style="font-size: 15px; margin: 24px 0 12px; color: var(--text-primary);">Automated Event Triggers:</h3>

                        <label class="toggle-switch-container">
                            <input type="checkbox" name="notifications_enabled" value="1" <?= !empty($settings['notifications_enabled']) ? 'checked' : '' ?>>
                            <div>
                                <div class="toggle-label-title">Enable Gmail Notification Engine (Master Switch)</div>
                                <div class="toggle-label-desc">Allows the library system to deliver automated emails to students.</div>
                            </div>
                        </label>

                        <label class="toggle-switch-container">
                            <input type="checkbox" name="notify_on_issue" value="1" <?= !empty($settings['notify_on_issue']) ? 'checked' : '' ?>>
                            <div>
                                <div class="toggle-label-title">Send Email on Book Issue</div>
                                <div class="toggle-label-desc">Automatically emails the student a book issue receipt with the due date.</div>
                            </div>
                        </label>

                        <label class="toggle-switch-container">
                            <input type="checkbox" name="notify_on_return" value="1" <?= !empty($settings['notify_on_return']) ? 'checked' : '' ?>>
                            <div>
                                <div class="toggle-label-title">Send Email on Book Return</div>
                                <div class="toggle-label-desc">Automatically emails the return receipt and any fine details.</div>
                            </div>
                        </label>

                        <label class="toggle-switch-container">
                            <input type="checkbox" name="notify_on_overdue" value="1" <?= !empty($settings['notify_on_overdue']) ? 'checked' : '' ?>>
                            <div>
                                <div class="toggle-label-title">Enable Overdue Alerting Features</div>
                                <div class="toggle-label-desc">Allows one-click and bulk overdue warning dispatching.</div>
                            </div>
                        </label>

                        <div style="margin-top: 24px;">
                            <button type="submit" name="action_save_settings" class="btn btn-primary btn-lg">
                                💾 Save Gmail Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Test Connection & Guide Column -->
            <div>
                <!-- Test Email Card -->
                <div class="content-card">
                    <div class="card-header">
                        <h3><span>🧪</span> Test Gmail Connection</h3>
                    </div>
                    <div class="card-body">
                        <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 14px;">
                            Send a live test message to verify your Gmail credentials and network connectivity:
                        </p>
                        <form method="post">
                            <div class="form-group">
                                <label class="form-label">Send Test Email To:</label>
                                <input type="email" name="test_email" class="form-control" placeholder="your_personal@gmail.com" required>
                            </div>
                            <button type="submit" name="action_test_email" class="btn btn-success" style="width: 100%;">
                                Send Test Email Now
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Google App Password Quick Guide -->
                <div class="content-card" style="background: #f8fafc;">
                    <div class="card-header" style="background: #f1f5f9;">
                        <h3><span>🔑</span> Google App Password Guide</h3>
                    </div>
                    <div class="card-body" style="font-size: 13px; line-height: 1.6; color: #334155;">
                        <ol style="padding-left: 20px; margin: 0;">
                            <li style="margin-bottom: 8px;">
                                Open your <strong>Google Account</strong> &gt; <strong>Security</strong>.
                            </li>
                            <li style="margin-bottom: 8px;">
                                Ensure <strong>2-Step Verification</strong> is switched <strong>ON</strong>.
                            </li>
                            <li style="margin-bottom: 8px;">
                                Search for <strong>"App passwords"</strong> in the top search bar.
                            </li>
                            <li style="margin-bottom: 8px;">
                                Enter an App Name like <code>Library System</code> and click <strong>Create</strong>.
                            </li>
                            <li style="margin-bottom: 8px;">
                                Copy the <strong>16-letter code</strong> (e.g. <code>abcd efgh ijkl mnop</code>).
                            </li>
                            <li>
                                Paste it into the <em>Google 16-Character App Password</em> field on the left and click Save!
                            </li>
                        </ol>
                    </div>
                </div>

            </div>

        </div>
    </div>

    <!-- TAB 3: Compose Custom Email -->
    <div id="tab-custom" class="tab-pane">
        <div class="content-card" style="max-width: 800px; margin: 0 auto;">
            <div class="card-header">
                <h2><span>✉️</span> Send Custom Email Announcement</h2>
            </div>
            <div class="card-body">
                <form method="post">
                    <div class="form-group">
                        <label class="form-label">Select Registered Student (Optional Shortcut)</label>
                        <select id="studentSelect" class="form-control" onchange="fillStudentEmail(this)">
                            <option value="">-- Choose a student to auto-fill details --</option>
                            <?php while ($s = $studentsList->fetch_assoc()): ?>
                                <option value="<?= htmlspecialchars($s["email"]) ?>" data-name="<?= htmlspecialchars($s["name"]) ?>">
                                    <?= htmlspecialchars($s["name"]) ?> (<?= htmlspecialchars($s["email"]) ?> - Roll: <?= htmlspecialchars($s["roll_no"] ?? "N/A") ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Recipient Name <span class="required">*</span></label>
                            <input type="text" id="custom_name" name="custom_name" class="form-control" placeholder="e.g. Aarav Sharma" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Recipient Email Address <span class="required">*</span></label>
                            <input type="email" id="custom_email" name="custom_email" class="form-control" placeholder="student@example.com" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Subject Line <span class="required">*</span></label>
                        <input type="text" name="custom_subject" class="form-control" placeholder="e.g. Library Holiday Announcement / Important Notice" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Message Content <span class="required">*</span></label>
                        <textarea name="custom_body" class="form-control" rows="6" placeholder="Type your message here..." required></textarea>
                    </div>

                    <button type="submit" name="action_send_custom" class="btn btn-primary btn-lg">
                        🚀 Send Custom Email via Gmail
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- TAB 4: Notification Logs -->
    <div id="tab-logs" class="tab-pane">
        <div class="content-card">
            <div class="card-header">
                <h2><span>📋</span> Notification Delivery Audit Trail (Recent 50)</h2>
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" class="form-control" placeholder="Filter audit logs..." data-search-table="logsTable">
                </div>
            </div>

            <div class="table-responsive">
                <table class="custom-table" id="logsTable">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Recipient</th>
                            <th>Notification Type</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Diagnostic / Error Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logsResult && $logsResult->num_rows > 0): ?>
                            <?php while ($log = $logsResult->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('M d, Y H:i:s', strtotime($log['sent_at'])) ?></td>
                                    <td>
                                        <div class="table-book-title"><?= htmlspecialchars($log['recipient_name'] ?? 'Recipient') ?></div>
                                        <div class="table-subtext"><?= htmlspecialchars($log['recipient_email']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-primary"><?= htmlspecialchars($log['notification_type']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($log['subject']) ?></td>
                                    <td>
                                        <?php if ($log['status'] === 'Sent'): ?>
                                            <span class="badge badge-success">● Sent</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">● Failed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="max-width: 250px; font-size: 12px; color: var(--text-muted);">
                                        <?= !empty($log['error_message']) ? htmlspecialchars($log['error_message']) : '<span style="color: #10b981;">Delivered via SMTP 250 OK</span>' ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr class="empty-row">
                                <td colspan="6" class="empty-state">
                                    <div class="empty-state-icon">📋</div>
                                    <h4>No Notification Logs</h4>
                                    <p>No notifications have been dispatched yet.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<script>
function fillStudentEmail(select) {
    const selectedOption = select.options[select.selectedIndex];
    const email = selectedOption.value;
    const name = selectedOption.getAttribute('data-name');
    if (email) {
        document.getElementById('custom_email').value = email;
        document.getElementById('custom_name').value = name || '';
    }
}
</script>

<?php require_once "footer.php"; ?>
