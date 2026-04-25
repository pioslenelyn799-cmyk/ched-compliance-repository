<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF verification
    requireCsrfToken();

    $submissionId = (int)($_POST['submission_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $comment = trim($_POST['comment'] ?? '');
    $redirect = $_POST['redirect'] ?? 'admin_submissions.php';
    $docSource = $_POST['doc_source'] ?? 'document';

    if (!$submissionId || !$action) {
        header('Location: ' . $redirect . '?error=' . urlencode('Invalid request.'));
        exit;
    }

    if (!in_array($action, ['approve', 'reject'])) {
        header('Location: ' . $redirect . '?error=' . urlencode('Invalid action.'));
        exit;
    }

    $current_user_id = $_SESSION['user_id'];
    $current_time = date('Y-m-d H:i:s');

    try {
        $pdo->beginTransaction();

        if ($docSource === 'ph_document') {
            // Handle PH document review
            $stmt = $pdo->prepare("SELECT * FROM ph_documents WHERE id = ?");
            $stmt->execute([$submissionId]);
            $document = $stmt->fetch();

            if (!$document) {
                $pdo->rollBack();
                header('Location: ' . $redirect . '?error=' . urlencode('Submission not found.'));
                exit;
            }

            // Check if file exists
            $filePath = $document['file_path'] ?? null;
            $fullPath = !empty($filePath) ? UPLOAD_PATH . $filePath : null;
            if (empty($filePath) || !file_exists($fullPath) || !is_file($fullPath)) {
                // Delete the record since file is missing
                $pdo->prepare("DELETE FROM ph_documents WHERE id = ?")->execute([$submissionId]);
                logAudit($pdo, 'cleanup_missing_file', "Deleted ph_document with missing file during review: {$document['title']}", 'ph_documents', $submissionId);
                $pdo->commit();
                header('Location: ' . $redirect . '?error=' . urlencode('Document file is missing and has been removed.'));
                exit;
            }

            // Check if status allows admin review
            if (!in_array($document['status'], ['pending_admin', 'pending_program_head'])) {
                $pdo->rollBack();
                header('Location: ' . $redirect . '?error=' . urlencode('This submission is not awaiting Admin review.'));
                exit;
            }

            // Update ph_documents table
            $newStatus = ($action === 'approve') ? 'approved_admin' : 'rejected_admin';
            $stmt = $pdo->prepare("
                UPDATE ph_documents
                SET status = ?,
                    reviewed_by_admin = ?,
                    reviewed_at_admin = ?,
                    admin_comment = ?
                WHERE id = ?
            ");
            $result = $stmt->execute([$newStatus, $current_user_id, $current_time, $comment, $submissionId]);

            if (!$result) {
                throw new Exception("Failed to update PH document");
            }

            // Archive previous versions if approving
            if ($action === 'approve' && !empty($document['teacher_ph_requirement_id'])) {
                $stmt = $pdo->prepare("
                    UPDATE ph_documents
                    SET archived = 1
                    WHERE teacher_ph_requirement_id = ?
                    AND id != ?
                    AND status != 'approved_admin'
                ");
                $stmt->execute([$document['teacher_ph_requirement_id'], $submissionId]);
            }

            // Log the action
            $action_type = $action === 'approve' ? 'approve_document_admin' : 'reject_document_admin';
            $log_message = ucfirst($action) . ' PH document ID ' . $submissionId . ' - ' . $document['title'];
            logAudit($pdo, $action_type, $log_message, 'ph_document', $submissionId);

        } else {
            // Handle regular document review
            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ?");
            $stmt->execute([$submissionId]);
            $document = $stmt->fetch();

            if (!$document) {
                $pdo->rollBack();
                header('Location: ' . $redirect . '?error=' . urlencode('Submission not found.'));
                exit;
            }

            // Check if file exists
            $filePath = $document['file_path'] ?? null;
            $fullPath = !empty($filePath) ? UPLOAD_PATH . $filePath : null;
            if (empty($filePath) || !file_exists($fullPath) || !is_file($fullPath)) {
                // Delete the record since file is missing
                $pdo->prepare("DELETE FROM documents WHERE id = ?")->execute([$submissionId]);
                logAudit($pdo, 'cleanup_missing_file', "Deleted document with missing file during review: {$document['title']}", 'documents', $submissionId);
                $pdo->commit();
                header('Location: ' . $redirect . '?error=' . urlencode('Document file is missing and has been removed.'));
                exit;
            }

            if ($document['status'] === 'rejected_program_head') {
                $pdo->rollBack();
                header('Location: ' . $redirect . '?error=' . urlencode('This submission was rejected by the Program Head and cannot be overridden.'));
                exit;
            }

            // Check if status allows admin review
            if (!in_array($document['status'], ['pending_admin', 'pending_program_head'])) {
                $pdo->rollBack();
                header('Location: ' . $redirect . '?error=' . urlencode('This submission is not awaiting Admin review.'));
                exit;
            }

            // Update documents table
            $newStatus = ($action === 'approve') ? 'approved_admin' : 'rejected_admin';
            $stmt = $pdo->prepare("
                UPDATE documents
                SET status = ?,
                    reviewed_by_admin = ?,
                    reviewed_at_admin = ?,
                    admin_comment = ?
                WHERE id = ?
            ");
            $result = $stmt->execute([$newStatus, $current_user_id, $current_time, $comment, $submissionId]);

            if (!$result) {
                throw new Exception("Failed to update document");
            }

            // Archive previous versions if approving
            if ($action === 'approve' && !empty($document['teacher_requirement_id'])) {
                $stmt = $pdo->prepare("
                    UPDATE documents
                    SET archived = 1
                    WHERE teacher_requirement_id = ?
                    AND id != ?
                    AND status != 'approved_admin'
                ");
                $stmt->execute([$document['teacher_requirement_id'], $submissionId]);
            }

            // Log the action
            $action_type = $action === 'approve' ? 'approve_document_admin' : 'reject_document_admin';
            $log_message = ucfirst($action) . ' document ID ' . $submissionId . ' - ' . $document['title'];
            logAudit($pdo, $action_type, $log_message, 'document', $submissionId);
        }

        $pdo->commit();

        $msg = $action === 'approve' ? 'Document approved successfully.' : 'Document rejected.';
        header('Location: ' . sanitize($redirect) . '?msg=' . urlencode($msg));
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Admin review error: " . $e->getMessage());
        header('Location: ' . sanitize($redirect) . '?error=' . urlencode('Error processing request: ' . $e->getMessage()));
        exit;
    }
}

header('Location: admin_submissions.php');
exit;