<?php
require_once "db.php";

$username = "admin";
$passwordRaw = "Admin@123";
$password = password_hash($passwordRaw, PASSWORD_DEFAULT);

$sql = "INSERT INTO admins (username, password, email) 
        VALUES (?, ?, 'admin@library.com') 
        ON DUPLICATE KEY UPDATE password = VALUES(password)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $username, $password);
$success = $stmt->execute();
$error = $stmt->error;
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create / Reset Admin Account</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
<div class="login-card">
    <div class="login-logo">
        <div class="icon">🛡️</div>
        <h1>Admin Account Setup</h1>
        <p>LibriFlow Security & Credentials</p>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <span class="alert-icon">✅</span>
            <div>Admin account created / reset successfully!</div>
        </div>

        <div class="demo-credentials-box">
            <div style="font-weight: 700; margin-bottom: 4px;">Credentials Confirmed:</div>
            <div>Username: <strong><?= htmlspecialchars($username) ?></strong></div>
            <div>Password: <strong><?= htmlspecialchars($passwordRaw) ?></strong></div>
        </div>

        <a href="index.php" class="btn btn-primary btn-lg" style="width: 100%; text-decoration: none; text-align: center;">
            Go to Login Page →
        </a>
    <?php else: ?>
        <div class="alert alert-danger">
            <span class="alert-icon">❌</span>
            <div>Error creating admin: <?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
