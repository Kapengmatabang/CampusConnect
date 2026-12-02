<?php
session_start();

// ============================================================
// SETTINGS
// The setup key is NOT written in this file anymore (this file is on
// GitHub, so anything written here is public to whoever can see the repo).
// Set it as an environment variable instead:
//   Render: Environment -> ADMIN_SETUP_KEY = (your secret key)
// ============================================================
$setupKeyConfigured = getenv('ADMIN_SETUP_KEY') ?: '';

// Set to false on the live site (true shows technical errors to visitors).
define('DEBUG', false);

ini_set('display_errors', DEBUG ? 1 : 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("X-Robots-Tag: noindex, nofollow");

// DATABASE (same settings as login.php)
require __DIR__ . '/db.php';
require_once __DIR__ . '/includes/rate_limit.php';
$conn->set_charset("utf8mb4");

$error = "";

// CSRF
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];


// ============================================================
// HANDLE FORM
// ============================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $setupKey = $_POST['setup_key'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {

        $error = "Your session expired. Please refresh the page and try again.";

    } elseif ($setupKeyConfigured === '') {

        $error = "Admin registration is turned off. Set the ADMIN_SETUP_KEY environment variable first.";

    } elseif (login_is_blocked($conn, 'setup', 'setup-key')) {

        // limit is kept in the database, so clearing cookies does not reset it
        $error = "Too many wrong keys. Please wait " . LOGIN_WINDOW_MINUTES . " minutes and try again.";

    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {

        $error = "Username must be 3-60 characters: letters, numbers, dots, underscores or hyphens.";

    } elseif (!hash_equals($setupKeyConfigured, $setupKey)) {

        login_record_failure($conn, 'setup', 'setup-key');
        $error = "Invalid setup key.";

    } elseif (strlen($password) < 8) {

        $error = "Password must be at least 8 characters.";

    } elseif ($password !== $confirm) {

        $error = "Passwords do not match.";

    } else {

        try {

            $stmt = $conn->prepare("SELECT id FROM admins WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if ($exists) {

                $error = "That username is already taken.";

            } else {

                $hash = password_hash($password, PASSWORD_DEFAULT);

                // org_id = NULL  ->  Main Admin (sees everything)
                $stmt = $conn->prepare(
                    "INSERT INTO admins (username, password, org_id) VALUES (?, ?, NULL)"
                );
                $stmt->bind_param("ss", $username, $hash);
                $stmt->execute();
                $stmt->close();

                login_clear($conn, 'setup', 'setup-key');
                $_SESSION['csrf'] = bin2hex(random_bytes(32));

                // admins now log in on their own page
                header("Location: admin/login.php");
                exit();
            }

        } catch (mysqli_sql_exception $e) {

            if ((int)$e->getCode() === 1062) {
                $error = "That username is already taken.";
            } else {
                $error = DEBUG
                    ? "Database error: " . $e->getMessage()
                    : "Something went wrong. Please try again.";
            }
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

<style>
    *, *::before, *::after { box-sizing: border-box; }

    html, body { margin: 0; padding: 0; }

    body {
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        color: #0f172a;
        background:
            radial-gradient(circle at 100% 100%, rgba(34, 197, 94, .08), transparent 40%),
            #ffffff;
        min-height: 100vh;
        display: flex;
        justify-content: center;
        align-items: flex-start;
        padding: 40px 16px;
    }

    /* ---------- BACK BUTTON ---------- */
    .back-btn {
        position: fixed;
        top: 14px;
        left: 14px;
        z-index: 10;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 44px;
        padding: 0 16px 0 10px;
        font-size: 15px;
        font-weight: 600;
        color: #047857;
        text-decoration: none;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        border-radius: 999px;
        transition: background .15s;
    }

    .back-btn:hover { background: #d1fae5; }

    .back-btn:focus-visible {
        outline: 3px solid #f5a623;
        outline-offset: 2px;
    }

    .back-btn svg {
        width: 20px;
        height: 20px;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .card {
        width: 100%;
        max-width: 472px;
        margin-top: 44px;              /* room for the back button */
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 24px;
        box-shadow: 0 10px 40px rgba(15, 23, 42, .08);
        padding: 40px 26px 28px;
    }

    h1 {
        margin: 0 0 12px;
        text-align: center;
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
    }

    .subtitle {
        margin: 0 0 18px;
        text-align: center;
        font-size: 13px;
        color: #64748b;
    }

    .info {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #14532d;
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 12px;
        line-height: 1.45;
        margin-bottom: 18px;
    }

    .info strong { color: #166534; }

    .alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 13px;
        margin-bottom: 16px;
    }

    label {
        display: block;
        font-size: 12px;
        color: #475569;
        margin: 0 0 6px;
    }

    input[type="text"],
    input[type="password"] {
        width: 100%;
        height: 44px;
        padding: 0 14px;
        font-size: 16px;               /* 16px also stops iOS zoom-on-tap */
        font-family: inherit;
        color: #0f172a;
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        outline: none;
        transition: border-color .15s, box-shadow .15s, background .15s;
    }

    input::placeholder { color: #94a3b8; }

    input:focus {
        background: #ffffff;
        border-color: #22c55e;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, .18);
    }

    .field { margin-bottom: 4px; }

    .hint {
        font-size: 11px;
        color: #64748b;
        margin: 6px 0 14px;
    }

    .field-gap { margin-bottom: 14px; }

    .btn-primary {
        width: 100%;
        height: 46px;
        margin-top: 6px;
        border: none;
        border-radius: 999px;
        font-size: 15px;
        font-weight: 700;
        font-family: inherit;
        color: #ffffff;
        cursor: pointer;
        background: linear-gradient(90deg, #22c55e, #16a34a);
        transition: filter .15s, transform .05s;
    }

    .btn-primary:hover { filter: brightness(1.05); }
    .btn-primary:active { transform: translateY(1px); }
    .btn-primary:disabled { opacity: .7; cursor: not-allowed; }

    .login-line {
        text-align: center;
        font-size: 13px;
        margin: 14px 0;
    }

    .login-line a,
    .link-green {
        color: #059669;
        text-decoration: none;
    }

    .login-line a:hover { text-decoration: underline; }

    .btn-switch {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        min-height: 44px;
        border-radius: 999px;
        border: 1px solid #a7f3d0;
        background: #ecfdf5;
        color: #047857;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: background .15s;
    }

    .btn-switch:hover { background: #d1fae5; }

    .btn-switch svg {
        width: 16px;
        height: 16px;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
</style>
</head>

<body>

<a href="index.html" class="back-btn" id="backBtn">
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M15 18l-6-6 6-6"/>
    </svg>
    Back
</a>

<div class="card">

    <h1>Admin Registration</h1>

    <p class="subtitle">Restricted registration for the platform's main admin.</p>

    <div class="info">
        This page creates the <strong>Main Admin</strong> account.
        Organization Admin accounts are created from the admin dashboard.
    </div>

    <?php if ($error): ?>
        <div class="alert-error" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off" id="signupForm">

        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">

        <div class="field">
            <label for="username">Username</label>
            <input type="text" id="username" name="username"
                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                   autocomplete="username" required>
        </div>
        <div class="hint">Letters, numbers, dots, underscores, or hyphens — whatever you want.</div>

        <div class="field">
            <label for="setup_key">Setup Key</label>
            <input type="password" id="setup_key" name="setup_key"
                   placeholder="Required to register as Main Admin" required>
        </div>
        <div class="hint">Ask whoever manages the server for this key.</div>

        <div class="field field-gap">
            <label for="password">Password</label>
            <input type="password" id="password" name="password"
                   placeholder="At least 8 characters" autocomplete="new-password" required>
        </div>

        <div class="field field-gap">
            <label for="confirm_password">Confirm Password</label>
            <input type="password" id="confirm_password" name="confirm_password"
                   placeholder="Repeat password" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn-primary" id="submitBtn">Create Account</button>

    </form>

    <p class="login-line">
        Already have an account? <a href="admin/login.php">Login</a>
    </p>

    <a href="signup.php" class="btn-switch">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M17 3l4 4-4 4"/>
            <path d="M21 7H9"/>
            <path d="M7 21l-4-4 4-4"/>
            <path d="M3 17h12"/>
        </svg>
        Switch to Student Registration
    </a>

</div>

<script>
document.getElementById("signupForm").addEventListener("submit", function () {
    var btn = document.getElementById("submitBtn");
    btn.disabled = true;
    btn.textContent = "Creating...";
});

// BACK BUTTON: go back if the previous page is on our site,
// otherwise the normal link to index.html is followed.
document.getElementById("backBtn").addEventListener("click", function (e) {
    var cameFromSameSite =
        document.referrer && document.referrer.indexOf(window.location.host) !== -1;
    if (cameFromSameSite && window.history.length > 1) {
        e.preventDefault();
        window.history.back();
    }
});
</script>

</body>
</html>