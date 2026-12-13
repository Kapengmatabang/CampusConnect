<?php
// STUDENT LOGIN ONLY. Admins log in at admin/login.php
session_start();

ini_set('display_errors', 0);
error_reporting(E_ALL);

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

require __DIR__ . '/db.php';
if ($conn->connect_error) die("DB failed");
$error = "";
$submitted = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $submitted = true;
    $userid   = trim($_POST['userid'] ?? '');
    $password = trim($_POST['userpassword'] ?? '');

    if (empty($userid) || empty($password)) {
        $error = "Please fill all fields.";
    } else {
        $stmt = $conn->prepare("SELECT * FROM students WHERE student_id=?");
        $stmt->bind_param("s", $userid);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res->num_rows === 1) {
            $user = $res->fetch_assoc();

            if ((int)($user['is_activated'] ?? 1) === 0) {
                $error = "This account is not activated yet. Use \"Activate your account\" below.";
            } elseif (password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user'] = $user['student_id'];
                $_SESSION['usertype'] = 'student';
                $_SESSION['username'] = $user['full_name'];

                header("Location: student/dashboard.php");
                exit();
            } else {
                $error = "Wrong password.";
            }
        } else {
            $error = "Account not found.";
        }
        $stmt->close();
    }

    // POST/REDIRECT/GET: refreshing never asks to resubmit the form
    if ($error) {
        $_SESSION['login_error'] = $error;
        header("Location: login.php");
        exit();
    }
}

if (empty($error) && isset($_SESSION['login_error'])) {
    $error = $_SESSION['login_error'];
    $submitted = true;
    unset($_SESSION['login_error']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Login</title>
<link rel="icon" type="image/png" href="img/favicon.png">
<link rel="stylesheet" href="css/login.css">
<link rel="stylesheet" href="css/login-mobile.css">
</head>

<body>

<a href="index.html" class="back-btn" id="backBtn">
    <svg viewBox="0 0 24 24">
        <path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    Back
</a>

<a href="index.html">
<img src="img/cclogo.png" class="logo" alt="Campus Connect">
</a>

<div class="container">

<h2>Welcome Back</h2>
<p class="sub">Student login</p>

<?php if (isset($_GET['activated'])): ?>
<div class="alert success">Password saved. You can now log in.</div>
<?php endif; ?>

<?php if ($submitted && $error): ?>
<div class="alert error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="POST">

<div class="input-group">
<input type="text" name="userid" id="userid" placeholder="Student ID" required>
</div>

<div class="input-group">
<input type="password" id="password" name="userpassword" placeholder="Password" required>
</div>

<div class="show-pass" style="font-size:12px; margin-bottom:15px;">
<input type="checkbox" onclick="togglePassword()"> Show Password
</div>

<input type="submit" value="Login" class="login-btn" id="loginBtn">

<p class="extra-links" style="margin-top:15px; font-size:13px;">
First time here? <a href="student/activate.php">Activate your account</a>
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
    <?php if (($_GET['action'] ?? '') === 'logout'): ?>
    return;
    <?php endif; ?>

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
