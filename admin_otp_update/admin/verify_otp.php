<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../includes/otp.php';

$otp = $_SESSION['otp'] ?? null;
if (!$otp) { header('Location: ../login.php'); exit; }
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $row = csrf_ok() ? otp_check($conn, $otp['id'], trim($_POST['code'] ?? ''), $otp['purpose']) : null;
    if (!$row) {
        $error = 'Wrong or expired code.';
    } else {
        unset($_SESSION['otp']);
        session_regenerate_id(true);
        if ($otp['purpose'] === 'login') {
            $_SESSION['otp_passed'] = (int)$row['admin_id'];
        } elseif (!main_admin_exists($conn)) {
            $d = json_decode($row['payload'], true);
            $s = $conn->prepare("INSERT INTO admins (username,password,email,org_id) VALUES (?,?,?,NULL)");
            $s->bind_param('sss', $d['username'], $d['hash'], $row['email']); $s->execute();
            send_mail($row['email'], 'Main Admin account created', 'Your Main Admin account is now active.');
        }
        header('Location: ../login.php'); exit;
    }
}
page('Check your email', $error,
    field('code', 'If the details are valid, a 6-digit code was sent', 'text',
          "inputmode='numeric' maxlength='6' autocomplete='one-time-code'"),
    'Verify', "<a href='../login.php'>Back to login</a>");
