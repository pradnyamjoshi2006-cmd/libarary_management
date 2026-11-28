
<?php
ob_start();

session_start();

require_once __DIR__ . "/db.php";

// Redirect if already logged in
if (isset($_SESSION["admin_id"])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";
$success = "";

if (isset($_GET["logout"])) {
    $success = "You have been safely signed out.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($username) || empty($password)) {

        $error = "Please enter both username and password.";

    } else {

        $sql = "SELECT admin_id, username, password FROM admins WHERE username = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $username);
        $stmt->execute();

        $result = $stmt->get_result();
        $admin = $result->fetch_assoc();

        $stmt->close();

        if ($admin && password_verify($password, $admin["password"])) {

            session_regenerate_id(true);

            $_SESSION["admin_id"] = $admin["admin_id"];
            $_SESSION["username"] = $admin["username"];

            header("Location: dashboard.php");
            exit();

        } else {

            $error = "Invalid username or password. Please try again.";

        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Login - LibriFlow Library System</title>

    <link rel="stylesheet" href="style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
</head>

<body class="login-page">

<div class="login-card">

    <div class="login-logo">
        <div class="icon">📚</div>
        <h1>LibriFlow</h1>
        <p>Smart Library & Automated Circulation Engine</p>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger">
            <span class="alert-icon">⚠️</span>
            <div><?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success">
            <span class="alert-icon">✅</span>
            <div><?= htmlspecialchars($success) ?></div>
        </div>
    <?php endif; ?>

    <div class="demo-credentials-box">
        <div style="font-weight: 700; margin-bottom: 3px;">
            🔑 Default Credentials
        </div>
        <div>Username: <strong>admin</strong></div>
        <div>Password: <strong>Admin@123</strong></div>
    </div>

    <form action="" method="post">

        <div class="form-group">
            <label class="form-label" for="username">Username</label>

            <input
                type="text"
                id="username"
                name="username"
                class="form-control"
                placeholder="e.g. admin"
                value="<?= htmlspecialchars($_POST['username'] ?? 'admin') ?>"
                required
                autofocus
            >
        </div>

        <div class="form-group" style="position: relative;">

            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 7px;">

                <label class="form-label" for="password" style="margin-bottom: 0;">
                    Password
                </label>

                <button
                    type="button"
                    id="togglePasswordBtn"
                    style="background: none; border: none; font-size: 12px; color: var(--primary); cursor: pointer; padding: 0;"
                >
                    Show Password
                </button>

            </div>

            <input
                type="password"
                id="password"
                name="password"
                class="form-control"
                placeholder="Enter password"
                required
            >

        </div>

        <button
            type="submit"
            class="btn btn-primary btn-lg"
            style="width: 100%; margin-top: 10px;"
        >
            Sign In to Dashboard →
        </button>

    </form>

    <div style="text-align: center; margin-top: 24px; font-size: 12px; color: var(--text-muted);">
        LibriFlow Library Management System © 2026<br>
        Equipped with Gmail SMTP Auto-Notifications
    </div>

</div>

<script>
document.getElementById('togglePasswordBtn').addEventListener('click', function() {

    const pwdInput = document.getElementById('password');

    if (pwdInput.type === 'password') {
        pwdInput.type = 'text';
        this.textContent = 'Hide Password';
    } else {
        pwdInput.type = 'password';
        this.textContent = 'Show Password';
    }

});
</script>

</body>
</html>
