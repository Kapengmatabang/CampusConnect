<?php
require __DIR__ . '/db.php';
require __DIR__ . '/includes/otp.php';
$conn->set_charset("utf8mb4");

// No setup key. Registration works only while there is no Main Admin,
// and only the ADMIN_EMAIL address can receive the code.
$closed = main_admin_exists($conn);
$error = $closed ? "Registration is closed. A Main Admin already exists." : "";

if (!$closed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $allowed  = strtolower(trim((string)getenv('ADMIN_EMAIL')));

    if (!csrf_ok()) {
        $error = "Your session expired. Please refresh the page and try again.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {
        $error = "Username must be 3-60 characters: letters, numbers, dots, underscores or hyphens.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($password !== ($_POST['confirm_password'] ?? '')) {
        $error = "Passwords do not match.";
    } else {
        $id = 0; // unapproved emails see the same next screen but get no code
        if ($allowed !== '' && hash_equals($allowed, $email)) {
            $id = otp_start($conn, 'signup', $email, 0,
                ['username' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
        }
        if ($id === false) {
            $error = "Could not send the code. Wait a minute and try again.";
        } else {
            $_SESSION['otp'] = ['id' => $id, 'purpose' => 'signup'];
            header("Location: admin/verify_otp.php");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin Registration</title>
<link rel="icon" type="image/png" href="img/favicon.png">
<link rel="stylesheet" href="css/admin_auth.css">
</head>
<body>
<a href="index.html" class="back-btn">&lsaquo; Back</a>
<div class="card">
    <h1>Admin Registration</h1>
    <p class="subtitle">Restricted registration for the platform's main admin.</p>
    <div class="info">This page creates the <strong>Main Admin</strong> account. We verify it with a code sent to the approved email.</div>

    <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$closed): ?>
    <form method="POST">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <?= field('username', 'Username', 'text', 'value="' . e($_POST['username'] ?? '') . '" autocomplete="username"') ?>
        <?= field('email', 'Email', 'email', 'value="' . e($_POST['email'] ?? '') . '" autocomplete="email"') ?>
        <?= field('password', 'Password (at least 8 characters)', 'password', 'autocomplete="new-password"') ?>
        <?= field('confirm_password', 'Confirm Password', 'password', 'autocomplete="new-password"') ?>
        <button type="submit" class="btn-primary">Send verification code</button>
    </form>
    <?php endif; ?>

    <p class="login-line">Already have an account? <a href="login.php">Login</a></p>
    <a href="signup.php" class="btn-switch">Switch to Student Registration</a>
</div>
</body>
</html>