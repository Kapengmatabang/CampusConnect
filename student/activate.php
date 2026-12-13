<?php
// Students activate a pre-created account (or reset a forgotten password)
// with a code sent to the email registered for their student ID.
require __DIR__ . '/../db.php';
require __DIR__ . '/../includes/otp.php';

if (isset($_GET['restart'])) unset($_SESSION['activate']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Session expired. Refresh and try again.';
    } elseif (!isset($_SESSION['activate'])) {
        $sid = trim($_POST['student_id'] ?? '');
        $s = $conn->prepare("SELECT student_id, email FROM students WHERE student_id=?");
        $s->bind_param('s', $sid); $s->execute();
        $st = $s->get_result()->fetch_assoc();
        // same screen whether or not the ID exists
        $_SESSION['activate'] = $st
            ? (int)otp_start($conn, 'activate', strtolower($st['email']), 0, ['student_id' => $st['student_id']])
            : 0;
    } else {
        $p = $_POST['password'] ?? '';
        if (strlen($p) < 8 || $p !== ($_POST['confirm_password'] ?? '')) {
            $error = 'Passwords must match and have at least 8 characters.';
        } elseif (!($row = otp_check($conn, $_SESSION['activate'], trim($_POST['code'] ?? ''), 'activate'))) {
            $error = 'Wrong or expired code.';
        } else {
            $sid = json_decode($row['payload'], true)['student_id'];
            $hash = password_hash($p, PASSWORD_DEFAULT);
            $s = $conn->prepare("UPDATE students SET password=?, is_activated=1 WHERE student_id=?");
            $s->bind_param('ss', $hash, $sid); $s->execute();
            send_mail($row['email'], 'Your password was set',
                "The password for your student account was just set or changed.\nIf this was not you, contact your administrator now.");
            unset($_SESSION['activate']);
            header('Location: ../login.php?activated=1'); exit;
        }
    }
}

if (!isset($_SESSION['activate'])) {
    page('Activate your account', $error,
        field('student_id', 'Student ID', 'text', "maxlength='8' autocomplete='username'"),
        'Send code to my school email',
        "<a href='../login.php'>Back to login</a>");
} else {
    page('Set your password', $error,
        field('code', 'If the ID exists, a code was sent to its school email', 'text', "inputmode='numeric' maxlength='6' autocomplete='one-time-code'")
        . field('password', 'New password (at least 8 characters)', 'password', "autocomplete='new-password'")
        . field('confirm_password', 'Confirm password', 'password', "autocomplete='new-password'"),
        'Save password', "<a href='?restart=1'>Start over</a>");
}
