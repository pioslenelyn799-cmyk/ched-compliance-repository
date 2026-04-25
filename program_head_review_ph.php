<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

// Run migrations for ph_documents table if needed
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `admin_comment` text DEFAULT NULL");
} catch (Exception $e) {
    // Column may already exist, ignore
}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_by_admin` int(11) DEFAULT NULL");
} catch (Exception $e) {
    // Column may already exist, ignore
}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_at_admin` timestamp NULL DEFAULT NULL");
} catch (Exception $e) {
    // Column may already exist, ignore
}
try {
    $pdo->exec("ALTER TABLE `ph_documents` MODIFY COLUMN `status` enum('pending_program_head','approved_program_head','rejected_program_head','pending_admin','approved_admin','rejected_admin') NOT NULL DEFAULT 'pending_program_head'");
} catch (Exception $e) {
    // May already have the new enum values, ignore
}

$deptId = (int)$_SESSION['department_id'];
$phId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: program_head_pending.php');
    exit;
}

// CSRF verification
requireCsrfToken();

$submissionId = (int)($_POST['submission_id'] ?? $_GET['id'] ?? 0);
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$comment = trim($_POST['comment'] ?? $_GET['comment'] ?? '');

if (!$submissionId || !in_array($action, ['approve', 'reject', 'modify'])) {
    header('Location: program_head_pending.php?error=' . urlencode('Invalid request.'));
    exit;
}

if ($action === 'reject' && empty($comment)) {
    header('Location: program_head_pending.php?error=' . urlencode('A reason is required when rejecting.'));
    exit;
}

// Verify the submission belongs to a requirement created by this PH and file exists
$check = $pdo->prepare("
    SELECT pd.id, pd.file_path, pd.title FROM ph_documents pd
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    WHERE pd.id = ? AND phr.created_by = ? AND phr.department_id = ?
");
$check->execute([$submissionId, $phId, $deptId]);
$doc = $check->fetch();
if (!$doc) {
    header('Location: program_head_pending.php?error=' . urlencode('Submission not found or access denied.'));
    exit;
}

// Check if file exists
$filePath = $doc['file_path'] ?? null;
$fullPath = !empty($filePath) ? UPLOAD_PATH . $filePath : null;
if (empty($filePath) || !file_exists($fullPath) || !is_file($fullPath)) {
    // Also delete any ph_repository entries referencing this document
    $pdo->prepare("DELETE FROM ph_repository WHERE ph_document_id = ?")->execute([$submissionId]);
    // Delete the record since file is missing
    $pdo->prepare("DELETE FROM ph_documents WHERE id = ?")->execute([$submissionId]);
    logAudit($pdo, 'cleanup_missing_file', "Deleted ph_document with missing file during PH review: {$doc['title']}", 'ph_documents', $submissionId);
    header('Location: program_head_pending.php?error=' . urlencode('Document file is missing and has been removed.'));
    exit;
}

// Pass department ID for access control
$success = programHeadReviewPH($pdo, $submissionId, $phId, $action, $comment, $deptId);

if ($success) {
    $msg = $action === 'approve' 
        ? 'Submission approved and stored in your Repository (not sent to Admin).' 
        : 'Submission rejected and returned to teacher.';
    header('Location: program_head_pending.php?msg=' . urlencode($msg));
} else {
    header('Location: program_head_pending.php?error=' . urlencode('Failed to process. Please try again or access was denied.'));
}
exit;
