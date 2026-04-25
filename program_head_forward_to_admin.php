<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

$deptId = (int)$_SESSION['department_id'];
$phId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: program_head_dashboard.php');
    exit;
}

$submissionId = (int)($_POST['submission_id'] ?? 0);
$submissionType = $_POST['submission_type'] ?? '';

if (!$submissionId || !in_array($submissionType, ['department', 'ph'])) {
    header('Location: program_head_dashboard.php?error=' . urlencode('Invalid request.'));
    exit;
}

if ($submissionType === 'department') {
    // Verify the submission belongs to this department and is approved by PH
    $check = $pdo->prepare("
        SELECT d.id FROM documents d
        JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        WHERE d.id = ? AND dr.department_id = ? AND d.status = 'approved_program_head'
    ");
    $check->execute([$submissionId, $deptId]);
    
    if (!$check->fetch()) {
        header('Location: program_head_dashboard.php?error=' . urlencode('Submission not found or not approved by you.'));
        exit;
    }
    
    // Update status to pending_admin
    $stmt = $pdo->prepare("UPDATE documents SET status = 'pending_admin', reviewed_by_program_head = ?, reviewed_at_program_head = NOW() WHERE id = ?");
    $stmt->execute([$phId, $submissionId]);
    
    // Get submission details for notification
    $subStmt = $pdo->prepare("
        SELECT d.*, u.name AS teacher_name, u.email AS teacher_email, tr.teacher_id, dr.category, dr.document_type
        FROM documents d
        JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        JOIN users u ON tr.teacher_id = u.id
        WHERE d.id = ?
    ");
    $subStmt->execute([$submissionId]);
    $sub = $subStmt->fetch();
    
    if ($sub) {
        // Notify teacher
        createNotification(
            $pdo,
            $sub['teacher_id'],
            'Submission Forwarded to Admin',
            "Your submission for {$sub['category']} - {$sub['document_type']} has been forwarded by the Program Head to Admin for final review.",
            'info',
            $submissionId
        );
        
        // Notify admins
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($admins as $admin) {
            createNotification(
                $pdo,
                $admin['id'],
                'New Document for Admin Review',
                "Program Head has forwarded a document for final review: \"{$sub['category']} - {$sub['document_type']}\" from {$sub['teacher_name']}.",
                'info',
                $submissionId
            );
        }
        
        // Email notification
        try {
            require_once 'send_email.php';
            $teacher = getUserById($pdo, $sub['teacher_id']);
            if ($teacher) {
                sendEmail(
                    $teacher['email'],
                    'Submission Forwarded to Admin',
                    "Your submission for {$sub['category']} - {$sub['document_type']} has been forwarded by the Program Head to Admin for final review."
                );
            }
        } catch (Exception $e) {
            // Email failed, continue
        }
    }
    
    logAudit($pdo, 'ph_forward_to_admin', "PH forwarded document $submissionId to admin", 'document', $submissionId);
    header('Location: program_head_dashboard.php?msg=' . urlencode('Document forwarded to Admin for final review.'));

} else {
    // PH-created requirements
    $check = $pdo->prepare("
        SELECT pd.id FROM ph_documents pd
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        WHERE pd.id = ? AND phr.created_by = ? AND phr.department_id = ? AND pd.status = 'approved_program_head'
    ");
    $check->execute([$submissionId, $phId, $deptId]);
    
    if (!$check->fetch()) {
        header('Location: program_head_dashboard.php?error=' . urlencode('Submission not found or not approved by you.'));
        exit;
    }
    
    // Update status to pending_admin
    $stmt = $pdo->prepare("UPDATE ph_documents SET status = 'pending_admin', reviewed_by_program_head = ?, reviewed_at_program_head = NOW() WHERE id = ?");
    $stmt->execute([$phId, $submissionId]);
    
    // Get submission details for notification
    $subStmt = $pdo->prepare("
        SELECT pd.*, u.name AS teacher_name, u.email AS teacher_email, tpr.teacher_id, phr.title
        FROM ph_documents pd
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        JOIN users u ON tpr.teacher_id = u.id
        WHERE pd.id = ?
    ");
    $subStmt->execute([$submissionId]);
    $sub = $subStmt->fetch();
    
    if ($sub) {
        // Notify teacher
        createNotification(
            $pdo,
            $sub['teacher_id'],
            'PH Requirement Forwarded to Admin',
            "Your submission for '{$sub['title']}' has been forwarded by the Program Head to Admin for final review.",
            'info',
            $submissionId
        );
        
        // Notify admins
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($admins as $admin) {
            createNotification(
                $pdo,
                $admin['id'],
                'New PH Document for Admin Review',
                "Program Head has forwarded a document for final review: \"{$sub['title']}\" from {$sub['teacher_name']}.",
                'info',
                $submissionId
            );
        }
        
        // Email notification
        try {
            require_once 'send_email.php';
            $teacher = getUserById($pdo, $sub['teacher_id']);
            if ($teacher) {
                sendEmail(
                    $teacher['email'],
                    'PH Requirement Forwarded to Admin',
                    "Your submission for '{$sub['title']}' has been forwarded by the Program Head to Admin for final review."
                );
            }
        } catch (Exception $e) {
            // Email failed, continue
        }
    }
    
    logAudit($pdo, 'ph_forward_to_admin', "PH forwarded ph_document $submissionId to admin", 'ph_document', $submissionId);
    header('Location: program_head_dashboard.php?msg=' . urlencode('Document forwarded to Admin for final review.'));
}
exit;
