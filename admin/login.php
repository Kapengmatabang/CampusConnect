<?php
// ADMIN LOGIN ONLY (password + emailed code). Students use ../login.php
session_start();

ini_set('display_errors', 0);
error_reporting(E_ALL);

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("X-Robots-Tag: noindex, nofollow");

require __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/otp.php';
if ($conn->connect_error) die("DB failed");
$error = "";
$submitted = false;

// Starts the real admin session. Runs ONLY after the password AND the
// emailed code were both correct.
function finish_admin_login($admin) {
    session_regenerate_id(true);
    $_SESSION['user'] = $admin['id'];
    $_SESSION['usertype'] = 'admin';
    $_SESSION['username'] = $admin['username'];
    // org_id is NULL for the Main Admin, or an organization's id for an org admin
    $_SESSION['org_id'] = $admin['org_id'];

    header("Location: " . (empty($admin['org_id']) ? "dashboard.php" : "org_dashboard.php"));
    exit();
}

// Coming back from verify_otp.php with a correct code
if (!empty($_SESSION['otp_passed'])) {
    $aid = (int)$_SESSION['otp_passed'];
    unset($_SESSION['otp_passed']);
    $s = $conn->prepare("SELECT * FROM admins WHERE id=?");
    $s->bind_param("i", $aid);
    $s->execute();
    $adm = $s->get_result()->fetch_assoc();
    $s->close();
    if ($adm) finish_admin_login($adm);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $submitted = true;
    $userid   = trim($_POST['userid'] ?? '');
    $password = trim($_POST['userpassword'] ?? '');

    if (empty($userid) || empty($password)) {
        $error = "Please fill all fields.";
    } else {
        $stmt = $conn->prepare("SELECT * FROM admins WHERE username=?");
        $stmt->bind_param("s", $userid);
        $stmt->execute();
        $res = $stmt->get_result();
        $admin = ($res->num_rows === 1) ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($admin && password_verify($password, $admin['password'])) {
            // Password is right, but NOT logged in yet: email a 6-digit code first.
            $adminEmail = $admin['email'] ?? '';
            if ($adminEmail === '') {
                $error = "This admin account has no email yet. Ask the Main Admin to add one.";
            } else {
                $otpId = otp_start($conn, 'login', $adminEmail, (int)$admin['id']);
                if ($otpId) {
                    $_SESSION['otp'] = ['id' => $otpId, 'purpose' => 'login'];
                    header("Location: verify_otp.php");
                    exit();
                }
                $error = "Could not send the code. Wait a minute and try again.";
            }
        } else {
            // one message for both cases, so nobody can tell which usernames exist
            $error = "Invalid username or password.";
        }
    }

    if ($error) {
        $_SESSION['admin_login_error'] = $error;
        header("Location: login.php");
        exit();
    }
}

if (empty($error) && isset($_SESSION['admin_login_error'])) {
    $error = $_SESSION['admin_login_error'];
    $submitted = true;
    unset($_SESSION['admin_login_error']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin Login</title>
<link rel="icon" type="image/png" href="../img/favicon.png">
<link rel="stylesheet" href="../css/login.css">
<link rel="stylesheet" href="../css/login-mobile.css">
</head>

<body>

<a href="../index.html" class="back-btn" id="backBtn">
    <svg viewBox="0 0 24 24">
        <path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    Back
</a>

<a href="../index.html">
<img src="../img/cclogo.png" class="logo" alt="Campus Connect">
</a>

<div class="container">

<h2>Admin Login</h2>
<p class="sub">Authorized personnel only</p>

<?php if ($submitted && $error): ?>
<div class="alert error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="POST">

<div class="input-group">
<input type="text" name="userid" placeholder="Admin Username" autocomplete="username" required>
</div>

<div class="input-group">
<input type="password" id="password" name="userpassword" placeholder="Password" autocomplete="current-password" required>
</div>

<div class="show-pass" style="font-size:12px; margin-bottom:15px;">
<input type="checkbox" onclick="togglePassword()"> Show Password
</div>

<input type="submit" value="Login" class="login-btn" id="loginBtn">

<p class="extra-links" style="margin-top:15px; font-size:13px;">
Forgot your password? <a href="forgot_password.php">Reset it</a>
</p>

<p class="extra-links" style="margin-top:8px; font-size:12px; color:#9ca3af;">
Student? <a href="../login.php">Student login</a>
</p>

</form>

</div>

<script>
function togglePassword(){
    let x = document.getElementById("password");
    x.type = x.type === "password" ? "text" : "password";
}

document.querySelector("form").addEventListener("submit", function(){
    document.getElementById("loginBtn").value = "Logging in...";
});

document.getElementById("backBtn")?.addEventListener("click", function (e) {
    const cameFromSameSite =
        document.referrer && document.referrer.indexOf(window.location.host) !== -1;
    if (cameFromSameSite && window.history.length > 1) {
        e.preventDefault();
        window.history.back();
    }
});
</script>

</body>
</html>
