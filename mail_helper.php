<?php
require_once "db.php";
require_once "gmail_mailer.php";

/**
 * Fetch current email & Gmail settings (with Render/cloud environment variable fallback)
 */
function getEmailSettings($conn) {
    $row = null;
    $res = $conn->query("SELECT * FROM email_settings WHERE id = 1");
    if ($res && $fetched = $res->fetch_assoc()) {
        $row = $fetched;
    }

    if (!$row) {
        $row = [
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => 587,
            'smtp_secure' => 'tls',
            'smtp_user' => '',
            'smtp_pass' => '',
            'sender_name' => 'Library Management System',
            'sender_email' => '',
            'brevo_api_key' => '',
            'apps_script_url' => '',
            'notifications_enabled' => 1,
            'notify_on_issue' => 1,
            'notify_on_return' => 1,
            'notify_on_overdue' => 1
        ];
    }

    // Apply environment variable fallbacks when database fields are not yet configured
    $envUser = getenv('SMTP_USERNAME') ?: (getenv('SMTP_USER') ?: '');
    $envPass = getenv('SMTP_PASSWORD') ?: (getenv('SMTP_PASS') ?: '');
    $envHost = getenv('SMTP_HOST') ?: '';
    $envPort = getenv('SMTP_PORT') ?: '';
    $envSecure = getenv('SMTP_SECURE') ?: '';
    $envSenderEmail = getenv('SENDER_EMAIL') ?: '';
    $envSenderName = getenv('SENDER_NAME') ?: '';
    $envBrevoKey = getenv('BREVO_API_KEY') ?: '';

    if (empty($row['smtp_user']) && $envUser !== '') {
        $row['smtp_user'] = trim($envUser);
        if ($envHost !== '') $row['smtp_host'] = trim($envHost);
        if ($envPort !== '') $row['smtp_port'] = (int)$envPort;
        if ($envSecure !== '') $row['smtp_secure'] = trim($envSecure);
    }
    if (empty($row['smtp_pass']) && $envPass !== '') {
        $row['smtp_pass'] = trim($envPass);
    }
    if (empty($row['sender_email'])) {
        $row['sender_email'] = $envSenderEmail !== '' ? trim($envSenderEmail) : ($row['smtp_user'] ?? '');
    }
    if ($envSenderName !== '' && (empty($row['sender_name']) || $row['sender_name'] === 'Library Management System')) {
        $row['sender_name'] = trim($envSenderName);
    }
    if (empty($row['brevo_api_key']) && $envBrevoKey !== '') {
        $row['brevo_api_key'] = trim($envBrevoKey);
    }
    $envAppsScriptUrl = getenv('APPS_SCRIPT_URL') ?: '';
    if (empty($row['apps_script_url']) && $envAppsScriptUrl !== '') {
        $row['apps_script_url'] = trim($envAppsScriptUrl);
    }

    return $row;
}

/**
 * Instantiate configured mailer (Apps Script / Brevo HTTPS API if configured, else SMTP)
 */
function createLibraryMailer($settings) {
    return new GmailMailer(
        $settings['smtp_host'] ?? 'smtp.gmail.com',
        $settings['smtp_port'] ?? 587,
        $settings['smtp_secure'] ?? 'tls',
        $settings['smtp_user'] ?? '',
        $settings['smtp_pass'] ?? '',
        $settings['sender_email'] ?? '',
        $settings['sender_name'] ?? 'Library Management System',
        20,
        $settings['brevo_api_key'] ?? '',
        $settings['apps_script_url'] ?? ''
    );
}

/**
 * Log notification outcome into notification_logs table
 */
function logNotification($conn, $toEmail, $toName, $subject, $type, $status, $error = null) {
    $stmt = $conn->prepare("
        INSERT INTO notification_logs (recipient_email, recipient_name, subject, notification_type, status, error_message)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    if ($stmt) {
        $stmt->bind_param("ssssss", $toEmail, $toName, $subject, $type, $status, $error);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Professional HTML Email Wrapper Template
 */
function wrapInHtmlTemplate($title, $badgeText, $badgeColor, $innerContent, $senderName) {
    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$title}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; -webkit-font-smoothing: antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f1f5f9; padding: 30px 15px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" max-width="600" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.06); border: 1px solid #e2e8f0;">
                    
                    <!-- Header -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); padding: 30px; text-align: center;">
                            <div style="font-size: 32px; line-height: 1; margin-bottom: 8px;">📚</div>
                            <h1 style="color: #ffffff; margin: 0; font-size: 22px; font-weight: 700; letter-spacing: -0.5px;">{$senderName}</h1>
                            <p style="color: #94a3b8; margin: 6px 0 0; font-size: 13px; text-transform: uppercase; letter-spacing: 1px;">Circulation & Notification Desk</p>
                        </td>
                    </tr>

                    <!-- Status Pill & Title -->
                    <tr>
                        <td style="padding: 28px 30px 12px; text-align: center;">
                            <span style="display: inline-block; padding: 5px 14px; font-size: 12px; font-weight: 600; border-radius: 20px; background-color: {$badgeColor}; color: #ffffff; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px;">
                                {$badgeText}
                            </span>
                            <h2 style="color: #0f172a; margin: 0; font-size: 20px; font-weight: 700;">{$title}</h2>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding: 10px 30px 30px; color: #334155; font-size: 15px; line-height: 1.6;">
                            {$innerContent}
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #f8fafc; padding: 22px 30px; text-align: center; border-top: 1px solid #e2e8f0;">
                            <p style="margin: 0; color: #64748b; font-size: 12px; line-height: 1.5;">
                                This is an automated email from the <strong>{$senderName}</strong>.<br>
                                Please visit the library circulation desk during working hours (9:00 AM - 5:00 PM) for any assistance.
                            </p>
                            <p style="margin: 10px 0 0; color: #94a3b8; font-size: 11px;">
                                Library Management System © 2026 • Powered by Gmail Notification Engine
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

/**
 * Send Gmail Notification when a book is issued
 */
function sendIssueNotification($conn, $issueId) {
    $settings = getEmailSettings($conn);
    if (empty($settings['notifications_enabled']) || empty($settings['notify_on_issue'])) {
        return ['success' => false, 'message' => 'Notifications disabled in settings.'];
    }

    $sql = "
        SELECT ib.issue_id, ib.issue_date, ib.due_date,
               s.name AS student_name, s.email AS student_email, s.roll_no,
               b.title AS book_title, b.author AS book_author, b.category
        FROM issued_books ib
        JOIN students s ON ib.student_id = s.student_id
        JOIN books b ON ib.book_id = b.book_id
        WHERE ib.issue_id = ?
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $issueId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data || empty($data['student_email'])) {
        return ['success' => false, 'message' => 'Student has no registered email address.'];
    }

    $studentName = htmlspecialchars($data['student_name']);
    $bookTitle = htmlspecialchars($data['book_title']);
    $bookAuthor = htmlspecialchars($data['book_author'] ?? 'Unknown');
    $issueDate = date('F j, Y', strtotime($data['issue_date']));
    $dueDate = date('F j, Y', strtotime($data['due_date']));

    $content = <<<HTML
<p>Hello <strong>{$studentName}</strong>,</p>
<p>This is to confirm that the book titled below has been issued to your library account:</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; margin: 18px 0; padding: 15px;">
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px; width: 35%;">Book Title:</td>
        <td style="padding: 6px 0; color: #0f172a; font-size: 14px; font-weight: 600;">{$bookTitle}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Author:</td>
        <td style="padding: 6px 0; color: #334155; font-size: 14px;">{$bookAuthor}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Date of Issue:</td>
        <td style="padding: 6px 0; color: #334155; font-size: 14px;">{$issueDate}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Return Due Date:</td>
        <td style="padding: 6px 0; color: #dc2626; font-size: 15px; font-weight: 700;">{$dueDate}</td>
    </tr>
</table>

<div style="background-color: #eff6ff; border-left: 4px solid #3b82f6; padding: 14px; border-radius: 4px; margin: 20px 0;">
    <strong style="color: #1e40af; font-size: 13px; display: block; margin-bottom: 4px;">📌 Important Library Rules:</strong>
    <ul style="margin: 0; padding-left: 18px; color: #1e3a8a; font-size: 13px;">
        <li>Please return the book on or before <strong>{$dueDate}</strong>.</li>
        <li>An overdue fine of <strong>₹5.00 per day</strong> applies to late returns.</li>
        <li>Ensure the book is kept clean and free from any markings.</li>
    </ul>
</div>

<p style="margin-top: 20px;">Happy Reading!</p>
HTML;

    $subject = "📚 Book Issued: {$data['book_title']} - Library Management";
    $html = wrapInHtmlTemplate("Book Issue Receipt", "Issued Successfully", "#10b981", $content, $settings['sender_name']);

    $mailer = createLibraryMailer($settings);

    $sent = $mailer->send($data['student_email'], $data['student_name'], $subject, $html);
    $status = $sent ? 'Sent' : 'Failed';
    $err = $sent ? null : $mailer->getLastError();

    logNotification($conn, $data['student_email'], $data['student_name'], $subject, 'Book Issued', $status, $err);

    return ['success' => $sent, 'message' => $sent ? 'Gmail issue notification sent!' : $err];
}

/**
 * Send Gmail Notification when a book is returned
 */
function sendReturnNotification($conn, $issueId, $fineAmount = 0) {
    $settings = getEmailSettings($conn);
    if (empty($settings['notifications_enabled']) || empty($settings['notify_on_return'])) {
        return ['success' => false, 'message' => 'Return notifications disabled.'];
    }

    $sql = "
        SELECT ib.issue_id, ib.issue_date, ib.due_date, ib.return_date,
               s.name AS student_name, s.email AS student_email,
               b.title AS book_title
        FROM issued_books ib
        JOIN students s ON ib.student_id = s.student_id
        JOIN books b ON ib.book_id = b.book_id
        WHERE ib.issue_id = ?
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $issueId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data || empty($data['student_email'])) {
        return ['success' => false, 'message' => 'No student email found.'];
    }

    $studentName = htmlspecialchars($data['student_name']);
    $bookTitle = htmlspecialchars($data['book_title']);
    $returnDate = date('F j, Y');
    $dueDate = date('F j, Y', strtotime($data['due_date']));

    $fineText = "";
    if ($fineAmount > 0) {
        $fineFmt = number_format($fineAmount, 2);
        $fineText = <<<HTML
<div style="background-color: #fef2f2; border-left: 4px solid #ef4444; padding: 14px; border-radius: 4px; margin: 20px 0;">
    <strong style="color: #991b1b; font-size: 14px; display: block;">⚠️ Overdue Fine Notice:</strong>
    <p style="margin: 4px 0 0; color: #b91c1c; font-size: 13px;">
        This book was returned after the due date ({$dueDate}).<br>
        A fine of <strong>₹{$fineFmt}</strong> has been logged to your account. Please clear your fine at the library circulation desk.
    </p>
</div>
HTML;
    } else {
        $fineText = <<<HTML
<div style="background-color: #ecfdf5; border-left: 4px solid #10b981; padding: 14px; border-radius: 4px; margin: 20px 0;">
    <p style="margin: 0; color: #065f46; font-size: 13px; font-weight: 600;">
        ✅ Thank you for returning the book on time! No fine incurred.
    </p>
</div>
HTML;
    }

    $content = <<<HTML
<p>Hello <strong>{$studentName}</strong>,</p>
<p>We confirm that the following book has been successfully received back at the library:</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; margin: 18px 0; padding: 15px;">
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px; width: 35%;">Book Title:</td>
        <td style="padding: 6px 0; color: #0f172a; font-size: 14px; font-weight: 600;">{$bookTitle}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Date Returned:</td>
        <td style="padding: 6px 0; color: #0f172a; font-size: 14px;">{$returnDate}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Original Due Date:</td>
        <td style="padding: 6px 0; color: #334155; font-size: 14px;">{$dueDate}</td>
    </tr>
</table>

{$fineText}

<p style="margin-top: 20px;">Thank you for using the library services!</p>
HTML;

    $subject = "↩️ Book Returned: {$data['book_title']} - Return Receipt";
    $html = wrapInHtmlTemplate("Return Confirmation", "Returned", "#3b82f6", $content, $settings['sender_name']);

    $mailer = createLibraryMailer($settings);

    $sent = $mailer->send($data['student_email'], $data['student_name'], $subject, $html);
    $status = $sent ? 'Sent' : 'Failed';
    $err = $sent ? null : $mailer->getLastError();

    logNotification($conn, $data['student_email'], $data['student_name'], $subject, 'Book Returned', $status, $err);

    return ['success' => $sent, 'message' => $sent ? 'Return receipt sent via Gmail!' : $err];
}

/**
 * Send Overdue Warning Email to student
 */
function sendOverdueNotification($conn, $issueId) {
    $settings = getEmailSettings($conn);

    $sql = "
        SELECT ib.issue_id, ib.issue_date, ib.due_date,
               DATEDIFF(CURDATE(), ib.due_date) AS overdue_days,
               DATEDIFF(CURDATE(), ib.due_date) * 5 AS calculated_fine,
               s.name AS student_name, s.email AS student_email, s.roll_no,
               b.title AS book_title, b.author AS book_author
        FROM issued_books ib
        JOIN students s ON ib.student_id = s.student_id
        JOIN books b ON ib.book_id = b.book_id
        WHERE ib.issue_id = ? AND ib.status = 'Issued'
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $issueId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data || empty($data['student_email'])) {
        return ['success' => false, 'message' => 'No student email or book record found.'];
    }

    $studentName = htmlspecialchars($data['student_name']);
    $bookTitle = htmlspecialchars($data['book_title']);
    $dueDate = date('F j, Y', strtotime($data['due_date']));
    $overdueDays = max(1, (int)$data['overdue_days']);
    $fineAmount = number_format(max(5, (float)$data['calculated_fine']), 2);

    $content = <<<HTML
<p>Dear <strong>{$studentName}</strong>,</p>
<p style="color: #b91c1c; font-weight: 600;">
    This is an urgent notice that the library book borrowed by you is now overdue.
</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #fef2f2; border-radius: 8px; border: 1px solid #fecaca; margin: 18px 0; padding: 15px;">
    <tr>
        <td style="padding: 6px 0; color: #7f1d1d; font-size: 13px; width: 35%;">Book Title:</td>
        <td style="padding: 6px 0; color: #991b1b; font-size: 14px; font-weight: 700;">{$bookTitle}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #7f1d1d; font-size: 13px;">Due Date:</td>
        <td style="padding: 6px 0; color: #991b1b; font-size: 14px;">{$dueDate}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #7f1d1d; font-size: 13px;">Days Overdue:</td>
        <td style="padding: 6px 0; color: #dc2626; font-size: 14px; font-weight: 700;">{$overdueDays} day(s)</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #7f1d1d; font-size: 13px;">Current Fine Accrued:</td>
        <td style="padding: 6px 0; color: #b91c1c; font-size: 16px; font-weight: 800;">₹{$fineAmount}</td>
    </tr>
</table>

<div style="background-color: #fff7ed; border-left: 4px solid #f97316; padding: 14px; border-radius: 4px; margin: 20px 0;">
    <strong style="color: #9a3412; font-size: 13px; display: block; margin-bottom: 4px;">Action Required:</strong>
    <p style="margin: 0; color: #9a3412; font-size: 13px; line-height: 1.5;">
        Please return the book immediately to the library circulation desk to avoid further fine accumulation (₹5.00/day).
    </p>
</div>

<p style="margin-top: 20px;">If you have already returned this book today, please contact the librarian to update your record.</p>
HTML;

    $subject = "⚠️ URGENT: Overdue Book Notice - {$data['book_title']}";
    $html = wrapInHtmlTemplate("Overdue Book Notice", "Overdue Alert", "#ef4444", $content, $settings['sender_name']);

    $mailer = createLibraryMailer($settings);

    $sent = $mailer->send($data['student_email'], $data['student_name'], $subject, $html);
    $status = $sent ? 'Sent' : 'Failed';
    $err = $sent ? null : $mailer->getLastError();

    logNotification($conn, $data['student_email'], $data['student_name'], $subject, 'Overdue Alert', $status, $err);

    return ['success' => $sent, 'message' => $sent ? 'Overdue alert sent successfully!' : $err];
}

/**
 * Send Due Date Reminder (for books due in the next few days)
 */
function sendDueReminderNotification($conn, $issueId) {
    $settings = getEmailSettings($conn);

    $sql = "
        SELECT ib.issue_id, ib.due_date,
               DATEDIFF(ib.due_date, CURDATE()) AS days_left,
               s.name AS student_name, s.email AS student_email,
               b.title AS book_title
        FROM issued_books ib
        JOIN students s ON ib.student_id = s.student_id
        JOIN books b ON ib.book_id = b.book_id
        WHERE ib.issue_id = ? AND ib.status = 'Issued'
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $issueId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data || empty($data['student_email'])) {
        return ['success' => false, 'message' => 'No student email found.'];
    }

    $studentName = htmlspecialchars($data['student_name']);
    $bookTitle = htmlspecialchars($data['book_title']);
    $dueDate = date('F j, Y', strtotime($data['due_date']));
    $daysLeft = (int)$data['days_left'];
    $daysText = ($daysLeft <= 0) ? "today" : (($daysLeft === 1) ? "tomorrow" : "in {$daysLeft} days");

    $content = <<<HTML
<p>Hello <strong>{$studentName}</strong>,</p>
<p>This is a friendly reminder that your borrowed book is due <strong>{$daysText}</strong>:</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; margin: 18px 0; padding: 15px;">
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px; width: 35%;">Book Title:</td>
        <td style="padding: 6px 0; color: #0f172a; font-size: 14px; font-weight: 600;">{$bookTitle}</td>
    </tr>
    <tr>
        <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Due Date:</td>
        <td style="padding: 6px 0; color: #d97706; font-size: 15px; font-weight: 700;">{$dueDate} ({$daysText})</td>
    </tr>
</table>

<p>Please return or renew the book on or before the due date to avoid any late fees.</p>
HTML;

    $subject = "⏰ Reminder: Your book '{$data['book_title']}' is due {$daysText}";
    $html = wrapInHtmlTemplate("Upcoming Due Date Reminder", "Reminder", "#f59e0b", $content, $settings['sender_name']);

    $mailer = createLibraryMailer($settings);

    $sent = $mailer->send($data['student_email'], $data['student_name'], $subject, $html);
    $status = $sent ? 'Sent' : 'Failed';
    $err = $sent ? null : $mailer->getLastError();

    logNotification($conn, $data['student_email'], $data['student_name'], $subject, 'Due Reminder', $status, $err);

    return ['success' => $sent, 'message' => $sent ? 'Reminder sent successfully!' : $err];
}

/**
 * Send Custom Email / Announcement to student
 */
function sendCustomNotification($conn, $toEmail, $toName, $subject, $messageBody) {
    $settings = getEmailSettings($conn);

    $safeName = htmlspecialchars($toName);
    $safeBody = nl2br(htmlspecialchars($messageBody));

    $content = <<<HTML
<p>Hello <strong>{$safeName}</strong>,</p>
<div style="background-color: #f8fafc; border-left: 4px solid #6366f1; padding: 16px; border-radius: 4px; margin: 18px 0; font-size: 14px; line-height: 1.6; color: #1e293b;">
    {$safeBody}
</div>
<p>Best regards,<br><strong>{$settings['sender_name']}</strong></p>
HTML;

    $html = wrapInHtmlTemplate($subject, "Announcement", "#6366f1", $content, $settings['sender_name']);

    $mailer = createLibraryMailer($settings);

    $sent = $mailer->send($toEmail, $toName, $subject, $html);
    $status = $sent ? 'Sent' : 'Failed';
    $err = $sent ? null : $mailer->getLastError();

    logNotification($conn, $toEmail, $toName, $subject, 'Custom Notice', $status, $err);

    return ['success' => $sent, 'message' => $sent ? 'Custom email sent successfully!' : $err];
}

/**
 * Send Test Email from admin settings
 */
function sendTestNotification($conn, $testEmail) {
    $settings = getEmailSettings($conn);
    $time = date('Y-m-d H:i:s');
    $transportLabel = !empty($settings['apps_script_url'])
        ? "Google Apps Script (Gmail HTTPS)"
        : (!empty($settings['brevo_api_key'])
            ? "Brevo HTTPS API (Port 443)"
            : "{$settings['smtp_host']}:{$settings['smtp_port']} ({$settings['smtp_secure']})");
    $senderDisplay = !empty($settings['sender_email']) ? $settings['sender_email'] : ($settings['smtp_user'] ?? '');

    $content = <<<HTML
<div style="text-align: center; padding: 15px 0;">
    <div style="font-size: 42px; margin-bottom: 10px;">🎉</div>
    <h3 style="color: #0f172a; margin: 0 0 10px;">Email System Connected Successfully!</h3>
    <p style="color: #475569; font-size: 14px; max-width: 480px; margin: 0 auto 15px;">
        Your Library Management System is now fully configured to send automated notifications for book issues, returns, due reminders, and overdue alerts.
    </p>
    <div style="display: inline-block; background-color: #f1f5f9; padding: 10px 18px; border-radius: 6px; font-size: 13px; color: #334155; border: 1px solid #e2e8f0;">
        <strong>Verified At:</strong> {$time}<br>
        <strong>Delivery Method:</strong> {$transportLabel}<br>
        <strong>Sender:</strong> {$senderDisplay}
    </div>
</div>
HTML;

    $subject = "✅ Test Email: Gmail Notification System is Working!";
    $html = wrapInHtmlTemplate("Gmail Connection Verified", "System Test", "#10b981", $content, $settings['sender_name']);

    $mailer = createLibraryMailer($settings);

    $sent = $mailer->send($testEmail, "Library Admin", $subject, $html);
    $status = $sent ? 'Sent' : 'Failed';
    $err = $sent ? null : $mailer->getLastError();

    logNotification($conn, $testEmail, "Admin Test", $subject, 'Test Email', $status, $err);

    return ['success' => $sent, 'message' => $sent ? 'Test email sent successfully! Check your inbox.' : $err];
}
