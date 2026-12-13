<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../includes/otp.php';

if (isset($_GET['restart'])) unset($_SESSION['reset']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Session expired. Refresh and try again.';
    } elseif (!isset($_SESSION['reset'])) {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $s = $conn->prepare("SELECT id FROM admins WHERE email=?");
        $s->bind_param('s', $email); $s->execute();
        $a = $s->get_result()->fetch_assoc();
        // same screen whether or not the email exists
        $_SESSION['reset'] = $a ? (int)otp_start($conn, 'reset', $email, (int)$a['id']) : 0;
    } else {
        $p = $_POST['password'] ?? '';
        if (strlen($p) < 8 || $p !== ($_POST['confirm_password'] ?? '')) {
            $error = 'Passwords must match and have at least 8 characters.';
        } elseif (!($row = otp_check($conn, $_SESSION['reset'], trim($_POST['code'] ?? ''), 'reset'))) {
            $error = 'Wrong or expired code.';
        } else {
            $hash = password_hash($p, PASSWORD_DEFAULT);
            $s = $conn->prepare("UPDATE admins SET password=? WHERE id=?");
            $s->bind_param('si', $hash, $row['admin_id']); $s->execute();
            send_mail($row['email'], 'Your password was changed',
                "Your admin password was just changed.\nIf this was not you, contact your system administrator now.");
            unset($_SESSION['reset']);
            header('Location: ../login.php'); exit;
        }
    }
}
if (!isset($_SESSION['reset'])) {
    page('Reset password', $error, field('email', 'Admin email', 'email'), 'Send code',
        "<a href='../login.php'>Back to login</a>");
} else {
    page('Set a new password', $error,
        field('code', 'Code from your email (if the account exists)', 'text', "inputmode='numeric' maxlength='6'")
        . field('password', 'New password', 'password') . field('confirm_password', 'Confirm password', 'password'),
        'Change password', "<a href='?restart=1'>Start over</a>");
}
