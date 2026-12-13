<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['usertype'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

require __DIR__ . '/../db.php';
if ($conn->connect_error) die("DB Error");

$scopedOrgId  = $_SESSION['org_id'] ?? null;
$isSuperAdmin = empty($scopedOrgId);

function requireSuperAdmin($isSuperAdmin) {
    if (!$isSuperAdmin) {
        http_response_code(403);
        die("Access denied: this action is restricted to the super admin.");
    }
}

function redirectIfNotSuperAdmin($isSuperAdmin, $redirectTo = 'applications.php') {
    if (!$isSuperAdmin) {
        header("Location: $redirectTo");
        exit();
    }
}

function requireOrgAccessToApplication($conn, $applicationId, $scopedOrgId, $isSuperAdmin) {
    if ($isSuperAdmin) return; // super admin can act on any application

    $stmt = $conn->prepare("SELECT org_id FROM applications WHERE application_id = ?");
    $stmt->bind_param("i", $applicationId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || (int)$row['org_id'] !== (int)$scopedOrgId) {
        http_response_code(403);
        die("Access denied: this application does not belong to your organization.");
    }
}