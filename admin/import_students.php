<?php
// Main Admin only: create student accounts from the official student list (CSV).
require __DIR__ . '/../db.php';
require __DIR__ . '/../includes/otp.php';

if (($_SESSION['usertype'] ?? '') !== 'admin' || !empty($_SESSION['org_id'])) {
    header('Location: ../login.php'); exit;
}

$error = ''; $created = 0; $skipped = []; $done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Session expired. Refresh and try again.';
    } elseif (empty($_FILES['csv']['tmp_name']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK || $_FILES['csv']['size'] > 1048576) {
        $error = 'Choose a .csv file smaller than 1 MB.';
    } else {
        $fh = fopen($_FILES['csv']['tmp_name'], 'r');
        $head = fgetcsv($fh) ?: [];
        $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $head);
        if (array_diff(['student_id', 'full_name', 'email', 'course', 'section'], $head)) {
            $error = 'The first row must contain: student_id, full_name, email, course, section (age is optional).';
        } else {
            $courses = [];
            foreach ($conn->query("SELECT course_code FROM course_groups") as $r) $courses[strtoupper($r['course_code'])] = true;
            // Nobody knows this password, so imported accounts cannot be logged into until activated.
            $unusable = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO students (student_id, full_name, email, course, section, age, password, is_verified, is_activated) VALUES (?,?,?,?,?,?,?,1,0)");
            $line = 1;
            while (($row = fgetcsv($fh)) !== false && $line < 5001) {
                $line++;
                if (count(array_filter($row, 'strlen')) === 0) continue;
                $d = [];
                foreach ($head as $i => $h) $d[$h] = trim($row[$i] ?? '');
                $id = $d['student_id']; $name = $d['full_name']; $email = strtolower($d['email']);
                $course = strtoupper($d['course']); $section = $d['section'];
                $age = ($d['age'] ?? '') !== '' ? (int)$d['age'] : null;

                if (!preg_match('/^[A-Za-z0-9]{1,8}$/', $id))           { $skipped[] = "Row $line: invalid student ID"; continue; }
                if ($name === '' || strlen($name) > 100)                { $skipped[] = "Row $line ($id): missing or too long name"; continue; }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL))         { $skipped[] = "Row $line ($id): invalid email"; continue; }
                if (!isset($courses[$course]))                          { $skipped[] = "Row $line ($id): unknown course '$course'"; continue; }
                if ($section === '' || strlen($section) > 20)           { $skipped[] = "Row $line ($id): invalid section"; continue; }

                try {
                    $stmt->bind_param('sssssis', $id, $name, $email, $course, $section, $age, $unusable);
                    $stmt->execute();
                    $created++;
                } catch (mysqli_sql_exception $e) {
                    $skipped[] = "Row $line ($id): " . ((int)$e->getCode() === 1062 ? 'student ID or email already exists' : 'could not be saved');
                }
            }
        }
        fclose($fh);
        $done = ($error === '');
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Import Students</title>
<link rel="stylesheet" href="../css/admin_auth.css">
<style>input[type=file]{height:auto;padding:10px}.skip{font-size:12px;color:#991b1b;max-height:200px;overflow:auto;padding-left:18px}</style>
</head><body>
<div class="card">
  <h1>Import Students</h1>
  <p class="subtitle">Upload the official student list. Students activate their own account with a code sent to their school email.</p>
  <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($done): ?>
    <div class="info"><strong><?= (int)$created ?></strong> account(s) created. <strong><?= count($skipped) ?></strong> skipped.</div>
    <?php if ($skipped): ?><ul class="skip"><?php foreach (array_slice($skipped, 0, 100) as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php endif; ?>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <div class="field field-gap"><label for="csv">CSV file (student_id, full_name, email, course, section, age)</label>
    <input type="file" id="csv" name="csv" accept=".csv" required></div>
    <button class="btn-primary">Create accounts</button>
  </form>
  <p class="login-line"><a href="dashboard.php">Back to dashboard</a></p>
</div></body></html>
