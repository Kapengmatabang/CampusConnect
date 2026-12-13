<?php
// Shared by admin_signup.php, admin/verify_otp.php and admin/forgot_password.php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
function csrf_ok() { return hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? ''); }

// Brevo HTTP API (works on Render free, where SMTP ports are blocked)
function send_mail($to, $subject, $text) {
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'timeout' => 10, 'ignore_errors' => true,
        'header' => "api-key: " . getenv('BREVO_API_KEY') . "\r\nContent-Type: application/json\r\n",
        'content' => json_encode([
            'sender' => ['name' => 'Admin Security', 'email' => getenv('MAIL_FROM')],
            'to' => [['email' => $to]], 'subject' => $subject, 'textContent' => $text,
        ]),
    ]]);
    $res = @file_get_contents('https://api.brevo.com/v3/smtp/email', false, $ctx);
    $ok = $res !== false && preg_match('/ 20[01] /', ($http_response_header[0] ?? '') . ' ');
    if (!$ok) error_log("Mail failed: " . $res);
    return $ok;
}

// Creates and emails a 6-digit code. Returns its row id, or false.
function otp_start($conn, $purpose, $email, $adminId = 0, $payload = []) {
    $conn->query("DELETE FROM auth_codes WHERE created_at < NOW() - INTERVAL 1 DAY");

    // max 1 code per minute and 5 per hour, so guessing cannot be repeated endlessly
    $s = $conn->prepare("SELECT COUNT(*), COALESCE(SUM(created_at > NOW() - INTERVAL 1 MINUTE),0)
        FROM auth_codes WHERE email=? AND purpose=? AND created_at > NOW() - INTERVAL 1 HOUR");
    $s->bind_param('ss', $email, $purpose); $s->execute();
    [$hour, $minute] = $s->get_result()->fetch_row();
    if ($hour >= 5 || $minute > 0) return false;

    // older codes stop working
    $s = $conn->prepare("UPDATE auth_codes SET expires_at=NOW() WHERE email=? AND purpose=?");
    $s->bind_param('ss', $email, $purpose); $s->execute();

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $json = json_encode($payload);
    $s = $conn->prepare("INSERT INTO auth_codes (purpose,email,admin_id,code_hash,payload,expires_at)
        VALUES (?,?,?,?,?, NOW() + INTERVAL 10 MINUTE)");
    $s->bind_param('ssiss', $purpose, $email, $adminId, $hash, $json); $s->execute();
    $id = $conn->insert_id;

    $what = ['signup' => 'create the Main Admin account', 'login' => 'sign in',
             'reset' => 'CHANGE YOUR PASSWORD'][$purpose];
    $sent = send_mail($email, $purpose === 'reset' ? 'Password change requested' : 'Your verification code',
        "A request was made to $what.\n\nCode: $code\n\nIt expires in 10 minutes. Do not share it.\n"
        . "If this was not you, ignore this email and check your account security.");
    return $sent ? $id : false;
}

// Returns the code's row if correct (single use, 5 tries), else null.
function otp_check($conn, $id, $code, $purpose) {
    $s = $conn->prepare("UPDATE auth_codes SET attempts=attempts+1
        WHERE id=? AND purpose=? AND attempts<5 AND expires_at>NOW()");
    $s->bind_param('is', $id, $purpose); $s->execute();
    if ($s->affected_rows !== 1) return null;
    $s = $conn->prepare("SELECT * FROM auth_codes WHERE id=?");
    $s->bind_param('i', $id); $s->execute();
    $row = $s->get_result()->fetch_assoc();
    if (!$row || !password_verify($code, $row['code_hash'])) return null;
    $s = $conn->prepare("UPDATE auth_codes SET expires_at=NOW(), attempts=5 WHERE id=?");
    $s->bind_param('i', $id); $s->execute();
    return $row;
}

function main_admin_exists($conn) {
    return $conn->query("SELECT 1 FROM admins WHERE org_id IS NULL LIMIT 1")->num_rows > 0;
}

function field($name, $label, $type, $extra = '') {
    return "<div class='field field-gap'><label for='$name'>$label</label>
        <input type='$type' id='$name' name='$name' required $extra></div>";
}

function page($title, $error, $fields, $button, $link) {
    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <title>" . e($title) . "</title><link rel='stylesheet' href='../css/admin_auth.css'></head><body>
    <div class='card'><h1>" . e($title) . "</h1>"
    . ($error ? "<div class='alert-error' role='alert'>" . e($error) . "</div>" : '')
    . "<form method='POST'><input type='hidden' name='csrf' value='" . e($_SESSION['csrf']) . "'>
    $fields<button class='btn-primary'>" . e($button) . "</button></form>
    <p class='login-line'>$link</p></div></body></html>";
}
