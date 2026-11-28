<?php
require_once "db.php";
require_once "mail_helper.php";

$settings = getEmailSettings($conn);
$hasOpenSSL = extension_loaded('openssl');
$hasSockets = function_exists('fsockopen') || function_exists('stream_socket_client');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System & Database Diagnostics - LibriFlow</title>
    <link rel="stylesheet" href="style.css">
</head>
<body style="padding: 40px 20px; background: #f8fafc;">
    <div style="max-width: 700px; margin: 0 auto;">
        
        <div class="content-card">
            <div class="card-header">
                <h2><span>🔍</span> System & Environment Diagnostics</h2>
                <a href="dashboard.php" class="btn btn-sm btn-secondary">Open Dashboard →</a>
            </div>
            <div class="card-body">
                
                <h3 style="font-size: 15px; margin-bottom: 12px; color: var(--text-primary);">1. MySQL Database</h3>
                <div style="background: #f1f5f9; padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 13px;">
                    <div>● <strong>Connection:</strong> <span style="color: #10b981; font-weight: 700;">Connected successfully!</span></div>
                    <div>● <strong>MySQL Host:</strong> <?= htmlspecialchars($host) ?> (Database: <code><?= htmlspecialchars($database) ?></code>)</div>
                    <div>● <strong>Server Info:</strong> <?= htmlspecialchars($conn->server_info) ?></div>
                </div>

                <h3 style="font-size: 15px; margin-bottom: 12px; color: var(--text-primary);">2. PHP Mailer Capabilities</h3>
                <div style="background: #f1f5f9; padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 13px;">
                    <div>● <strong>OpenSSL Extension:</strong> <?= $hasOpenSSL ? '<span style="color: #10b981; font-weight: 700;">Installed (Required for Gmail TLS/SSL)</span>' : '<span style="color: #ef4444; font-weight: 700;">Missing (Enable openssl in php.ini)</span>' ?></div>
                    <div>● <strong>Stream Socket Client:</strong> <?= $hasSockets ? '<span style="color: #10b981; font-weight: 700;">Available</span>' : '<span style="color: #ef4444; font-weight: 700;">Disabled</span>' ?></div>
                    <div>● <strong>Current SMTP Host:</strong> <?= htmlspecialchars($settings['smtp_host']) ?>:<?= (int)$settings['smtp_port'] ?> (<?= strtoupper($settings['smtp_secure']) ?>)</div>
                    <div>● <strong>Configured Gmail Account:</strong> <?= !empty($settings['smtp_user']) ? htmlspecialchars($settings['smtp_user']) : '<span style="color: #f59e0b;">Not configured yet (Go to Notifications -> Gmail SMTP Settings)</span>' ?></div>
                </div>

                <a href="notifications.php" class="btn btn-primary" style="margin-right: 10px;">
                    Configure Gmail SMTP →
                </a>
                <a href="index.php" class="btn btn-secondary">
                    Go to Login
                </a>
            </div>
        </div>

    </div>
</body>
</html>
