<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

// --- DATABASE MIGRATION: Add requirement_type columns ---
try {
    $pdo->exec("ALTER TABLE `teacher_requirements` ADD COLUMN `requirement_type` enum('admin_requirement','program_head_requirement') NOT NULL DEFAULT 'admin_requirement'");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `teacher_ph_requirements` ADD COLUMN `requirement_type` enum('admin_requirement','program_head_requirement') NOT NULL DEFAULT 'program_head_requirement'");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_requirements` ADD COLUMN `assigned` tinyint(1) NOT NULL DEFAULT 0");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_requirements` ADD COLUMN `assigned_at` timestamp NULL DEFAULT NULL");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_requirements` ADD COLUMN `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_requirements` ADD COLUMN `deadline` date DEFAULT NULL");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `admin_comment` text DEFAULT NULL");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_by_admin` int(11) DEFAULT NULL");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_at_admin` timestamp NULL DEFAULT NULL");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE `ph_documents` MODIFY COLUMN `status` enum('pending_program_head','approved_program_head','rejected_program_head','pending_admin','approved_admin','rejected_admin') NOT NULL DEFAULT 'pending_program_head'");
} catch (Exception $e) {}

$deptId = (int) $_SESSION['department_id'];
$phId   = (int) $_SESSION['user_id'];
$error  = '';
$success = '';

$phUploadDir = UPLOAD_PATH . 'ph_requirements' . DIRECTORY_SEPARATOR;
if (!is_dir($phUploadDir)) {
    mkdir($phUploadDir, 0755, true);
}

function deleteRequirementFile($filename) {
    if ($filename) {
        $path = UPLOAD_PATH . 'ph_requirements/' . $filename;
        if (file_exists($path)) {
            unlink($path);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $action = $_POST['action'];

    if ($action === 'create_requirement') {
        $reqTitle = trim($_POST['req_title'] ?? '');
        $reqDesc  = trim($_POST['req_description'] ?? '');
        $reqDeadline = !empty($_POST['req_deadline']) ? $_POST['req_deadline'] : null;
        
        // Validate deadline - must be in the future if provided
        if ($reqDeadline) {
            $deadlineDate = strtotime($reqDeadline);
            $todayDate = strtotime(date('Y-m-d'));
            if ($deadlineDate < $todayDate) {
                $error = 'Deadline must be a future date.';
            }
        }
        
        if (empty($reqTitle)) { $error = 'Requirement title is required.'; } 
        else {
            $filename = null; $filePath = null;
            if (!empty($_FILES['req_file']['name'])) {
                $file = $_FILES['req_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ALLOWED_EXTENSIONS)) { $error = 'Invalid file type.'; } 
                elseif ($file['size'] > MAX_FILE_SIZE) { $error = 'File too large.'; } 
                else {
                    $filename = $phId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $filePath = 'ph_requirements/' . $filename;
                    move_uploaded_file($file['tmp_name'], $phUploadDir . $filename);
                }
            }
            if (empty($error)) {
                $stmt = $pdo->prepare("INSERT INTO ph_requirements (department_id, created_by, title, description, filename, file_path, created_at, deadline) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)");
                $stmt->execute([$deptId, $phId, $reqTitle, $reqDesc, $filename, $filePath, $reqDeadline]);
                logAudit($pdo, 'create_ph_requirement', "PH created: $reqTitle" . ($reqDeadline ? " (Deadline: $reqDeadline)" : ""), 'ph_requirement', $pdo->lastInsertId());
                $success = "Requirement created successfully.";
            }
        }
    }

    if ($action === 'update_requirement') {
        $reqId = (int)$_POST['req_id'];
        $reqTitle = trim($_POST['req_title'] ?? '');
        $reqDesc = trim($_POST['req_description'] ?? '');
        $reqDeadline = isset($_POST['req_deadline']) ? ($_POST['req_deadline'] ?: null) : null;
        
        // Validate deadline if provided
        if ($reqDeadline) {
            $deadlineTimestamp = strtotime($reqDeadline);
            if ($deadlineTimestamp <= time()) {
                $error = 'Deadline must be a future date and time.';
            }
        }
        
        $check = $pdo->prepare("SELECT id, filename FROM ph_requirements WHERE id = ? AND department_id = ? AND created_by = ?");
        $check->execute([$reqId, $deptId, $phId]);
        $old = $check->fetch();
        if ($old && !empty($reqTitle) && empty($error)) {
            $filename = $old['filename'];
            $filePath = $old['filename'] ? ('ph_requirements/' . $old['filename']) : null;
            if (!empty($_FILES['req_file']['name'])) {
                $file = $_FILES['req_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ALLOWED_EXTENSIONS)) {
                    $newFilename = $phId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (move_uploaded_file($file['tmp_name'], $phUploadDir . $newFilename)) {
                        if ($old['filename']) deleteRequirementFile($old['filename']);
                        $filename = $newFilename; $filePath = 'ph_requirements/' . $newFilename;
                    }
                }
            }
            $pdo->prepare("UPDATE ph_requirements SET title = ?, description = ?, filename = ?, file_path = ?, deadline = ? WHERE id = ?")
                ->execute([$reqTitle, $reqDesc, $filename, $filePath, $reqDeadline, $reqId]);
            $success = "Requirement updated.";
        }
    }

    if ($action === 'delete_requirement') {
        $reqId = (int)$_POST['req_id'];
        $check = $pdo->prepare("SELECT id, title, filename FROM ph_requirements WHERE id = ? AND department_id = ? AND created_by = ?");
        $check->execute([$reqId, $deptId, $phId]);
        $req = $check->fetch();
        if ($req) {
            $pdo->beginTransaction();
            try {
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
                $pdo->prepare("UPDATE ph_documents SET teacher_ph_requirement_id = NULL WHERE teacher_ph_requirement_id IN (SELECT id FROM teacher_ph_requirements WHERE ph_requirement_id = ?)")->execute([$reqId]);
                $pdo->prepare("DELETE FROM teacher_ph_requirements WHERE ph_requirement_id = ?")->execute([$reqId]);
                $pdo->prepare("DELETE FROM ph_requirements WHERE id = ?")->execute([$reqId]);
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                $pdo->commit();
                if ($req['filename']) deleteRequirementFile($req['filename']);
                $success = "Requirement deleted. Associated documents remain in the repository.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                $error = "Failed to delete requirement: " . $e->getMessage();
            }
        }
    }

    if ($action === 'assign_ph_req') {
        $phReqId = (int)$_POST['ph_req_id'];
        $teacherIds = $_POST['teacher_ids'] ?? [];
        
        if ($phReqId && !empty($teacherIds)) {
            $checkReq = $pdo->prepare("SELECT title, assigned FROM ph_requirements WHERE id = ? AND department_id = ? AND created_by = ?");
            $checkReq->execute([$phReqId, $deptId, $phId]);
            $phReq = $checkReq->fetch();
            
            if ($phReq) {
                // Check which teachers are already assigned
                $assignedTeachers = $pdo->prepare("SELECT teacher_id FROM teacher_ph_requirements WHERE ph_requirement_id = ?");
                $assignedTeachers->execute([$phReqId]);
                $alreadyAssigned = array_column($assignedTeachers->fetchAll(), 'teacher_id');
                
                $newlyAssigned = 0;
                $skippedAlreadyAssigned = 0;
                $assignedTeacherNames = [];
                
                foreach ($teacherIds as $tid) {
                    $tid = (int)$tid;
                    
                    // Check if assignment already exists
                    if (in_array($tid, $alreadyAssigned)) {
                        $skippedAlreadyAssigned++;
                        continue;
                    }
                    
                    // Insert new assignment with requirement_type = 'program_head_requirement'
                    $insertStmt = $pdo->prepare("INSERT INTO teacher_ph_requirements (teacher_id, ph_requirement_id, assigned_at, requirement_type) VALUES (?, ?, NOW(), 'program_head_requirement')");
                    $insertStmt->execute([$tid, $phReqId]);
                    $newlyAssigned++;
                    
                    // Send notification to teacher
                    sendTemplateToTeacher($pdo, $tid, $phReqId, $phReq['title']);
                    
                    // Get teacher name for message
                    $tName = $pdo->prepare("SELECT name FROM users WHERE id = ?");
                    $tName->execute([$tid]);
                    $assignedTeacherNames[] = $tName->fetchColumn();
                }
                
                // Build success message
                if ($newlyAssigned > 0) {
                    // Update requirement assignment status
                    $pdo->prepare("UPDATE ph_requirements SET assigned = 1, assigned_at = NOW() WHERE id = ?")->execute([$phReqId]);
                    
                    $msg = "Requirement '{$phReq['title']}' assigned to $newlyAssigned teacher(s): " . implode(', ', $assignedTeacherNames);
                    if ($skippedAlreadyAssigned > 0) {
                        $msg .= " ($skippedAlreadyAssigned already assigned - skipped)";
                    }
                    $success = $msg;
                } else {
                    $success = "All selected teachers are already assigned to this requirement. No new assignments made.";
                }
            } else {
                $error = "Requirement not found or you don't have permission to assign it.";
            }
        } else {
            $error = "Please select a requirement and at least one teacher.";
        }
    }

    if ($action === 'unassign_ph_req') {
        $phReqId = (int)$_POST['ph_req_id'];
        $pdo->prepare("DELETE FROM teacher_ph_requirements WHERE ph_requirement_id = ?")->execute([$phReqId]);
        $pdo->prepare("UPDATE ph_requirements SET assigned = 0, assigned_at = NULL WHERE id = ?")->execute([$phReqId]);
        $success = "Requirement unassigned from all teachers.";
    }

    if ($action === 'direct_upload') {
        $title = trim($_POST['upload_title'] ?? '');
        $description = trim($_POST['upload_description'] ?? '');
        if (!empty($title) && !empty($_FILES['upload_file']['name'])) {
            $result = uploadPHDocumentDirect($pdo, $phId, $deptId, $_FILES['upload_file'], $title, isset($_POST['auto_forward']), $description);
            if ($result === true) $success = "Document uploaded successfully.";
            else $error = $result;
        }
    }
    
    // Handle resubmission of rejected document (kept for when used in dashboard)
    if ($action === 'resubmit_document') {
        $docId = (int)($_POST['doc_id'] ?? 0);
        $newTitle = trim($_POST['resubmit_title'] ?? '');
        $newDescription = trim($_POST['resubmit_description'] ?? '');
        
        if ($docId > 0 && !empty($newTitle) && !empty($_FILES['resubmit_file']['name'])) {
            // Get existing document info
            $docCheck = $pdo->prepare("SELECT d.*, pr.id as repo_id FROM documents d 
                LEFT JOIN ph_repository pr ON pr.document_id = d.id 
                WHERE d.id = ? AND d.uploaded_by = ? AND d.status = 'pending_program_head'");
            $docCheck->execute([$docId, $phId]);
            $existingDoc = $docCheck->fetch();
            
            if ($existingDoc) {
                // Handle file upload
                $file = $_FILES['resubmit_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                
                if (!in_array($ext, ALLOWED_EXTENSIONS)) {
                    $error = 'Invalid file type. Allowed: PDF, DOC, DOCX.';
                } elseif ($file['size'] > MAX_FILE_SIZE) {
                    $error = 'File too large (max 100 MB).';
                } else {
                    $uploadDir = UPLOAD_PATH . 'ph_direct' . DIRECTORY_SEPARATOR;
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    
                    $newFilename = $phId . '_direct_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $filePath = 'ph_direct/' . $newFilename;
                    
                    if (move_uploaded_file($file['tmp_name'], $uploadDir . $newFilename)) {
                        // Delete old file
                        if ($existingDoc['file_path'] && file_exists(UPLOAD_PATH . $existingDoc['file_path'])) {
                            unlink(UPLOAD_PATH . $existingDoc['file_path']);
                        }
                        
                        // Update document
                        $pdo->prepare("UPDATE documents SET title = ?, filename = ?, file_path = ?, description = ?, upload_date = NOW() WHERE id = ?")
                            ->execute([$newTitle, $newFilename, $filePath, $newDescription, $docId]);
                        
                        // Auto-forward to admin if checkbox checked
                        if (isset($_POST['resubmit_auto_forward'])) {
                            $pdo->prepare("UPDATE documents SET status = 'pending_admin' WHERE id = ?")->execute([$docId]);
                            if ($existingDoc['repo_id']) {
                                $pdo->prepare("UPDATE ph_repository SET forwarded_to_admin = 1, forwarded_at = NOW() WHERE id = ?")
                                    ->execute([$existingDoc['repo_id']]);
                            }
                            $success = "Document resubmitted and forwarded to Admin for review.";
                        } else {
                            $success = "Document updated. You can review it before forwarding to Admin.";
                        }
                        
                        logAudit($pdo, 'ph_document_resubmitted', "PH resubmitted document: $newTitle (Doc ID: $docId)", 'document', $docId);
                    } else {
                        $error = 'Failed to upload the new file.';
                    }
                }
            } else {
                $error = 'Document not found or cannot be edited.';
            }
        } else {
            $error = 'Please provide all required fields.';
        }
    }
}

$allTeachers = $pdo->prepare("SELECT id, name, email FROM users WHERE role = 'teacher' AND department_id = ? ORDER BY name");
$allTeachers->execute([$deptId]);
$allTeachers = $allTeachers->fetchAll();

$phRequirements = $pdo->prepare("
    SELECT pr.*, 
           (SELECT COUNT(*) FROM teacher_ph_requirements tpr WHERE tpr.ph_requirement_id = pr.id) as assigned_count,
           (SELECT COUNT(DISTINCT tpr2.teacher_id) 
             FROM teacher_ph_requirements tpr2
             JOIN ph_documents pd ON pd.teacher_ph_requirement_id = tpr2.id AND pd.status IN ('approved_program_head', 'approved_admin')
             WHERE tpr2.ph_requirement_id = pr.id) as completed_count
    FROM ph_requirements pr 
    WHERE pr.department_id = ? AND pr.created_by = ? 
    ORDER BY pr.created_at DESC
");
$phRequirements->execute([$deptId, $phId]);
$phRequirements = $phRequirements->fetchAll();

// Separate requirements for display vs assignment
$assignableRequirements = array_filter($phRequirements, function($req) {
    // Only show requirements that are not yet assigned (assigned = 0)
    return $req['assigned'] == 0;
});
$assignableRequirements = array_values($assignableRequirements); // Re-index array

// Get already assigned teacher IDs for each assignable requirement
$assignedTeachersMap = [];
foreach ($assignableRequirements as $req) {
    $stmt = $pdo->prepare("
        SELECT teacher_id FROM teacher_ph_requirements 
        WHERE ph_requirement_id = ?
    ");
    $stmt->execute([$req['id']]);
    $assignedTeachersMap[$req['id']] = array_column($stmt->fetchAll(), 'teacher_id');
}

$pageTitle = 'Management Hub';
include 'includes/header.php';
?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap');

    :root {
        --primary: #4f46e5;
        --primary-dark: #4338ca;
        --primary-light: #eef2ff;
        --success: #10b981;
        --success-light: #d1fae5;
        --warning: #f59e0b;
        --warning-light: #fef3c7;
        --danger: #ef4444;
        --danger-light: #fee2e2;
        --info: #3b82f6;
        --info-light: #dbeafe;
        --gray-50: #f9fafb;
        --gray-100: #f3f4f6;
        --gray-200: #e5e7eb;
        --gray-300: #d1d5db;
        --gray-600: #4b5563;
        --gray-700: #374151;
        --gray-800: #1f2937;
        --gray-900: #111827;
        --white: #ffffff;
        --border: #e5e7eb;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    body {
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        font-family: 'Inter', sans-serif;
        color: var(--gray-800);
        font-size: 0.9375rem;
    }

    .dashboard-container {
        max-width: 1440px;
        margin: 0 auto;
        padding: -1.5rem;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    /* Cards */
    .card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
        overflow: hidden;
        transition: var(--transition);
        box-shadow: var(--shadow-sm);
        margin-bottom: 1.5rem;
    }

    .card:hover {
        box-shadow: var(--shadow-md);
    }

    .card-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        background: var(--white);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .card-header h3 {
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .card-body {
        padding: 1.5rem;
    }

    /* Form elements */
    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .form-input,
    .form-select {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        font-family: inherit;
        font-size: 0.9375rem;
        transition: var(--transition);
        background: var(--white);
    }

    .form-input:focus,
    .form-select:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px var(--primary-light);
    }

    textarea.form-input {
        resize: vertical;
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.625rem 1.25rem;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid transparent;
        text-decoration: none;
        line-height: 1.5;
    }

    .btn-sm {
        padding: 0.5rem 1rem;
        font-size: 0.8125rem;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }
    .btn-primary:hover {
        background: var(--primary-dark);
        transform: translateY(-1px);
    }

    .btn-success {
        background: var(--success);
        color: white;
    }
    .btn-success:hover {
        background: #0e9f6e;
        transform: translateY(-1px);
    }

    .btn-danger {
        background: var(--danger-light);
        color: var(--danger);
    }
    .btn-danger:hover {
        background: #fecaca;
    }

    .btn-outline {
        background: transparent;
        border-color: var(--gray-300);
        color: var(--gray-700);
    }
    .btn-outline:hover {
        border-color: var(--primary);
        color: var(--primary);
        background: var(--primary-light);
    }

    /* Alerts */
    .alert {
        padding: 1rem 1.25rem;
        border-radius: var(--radius-md);
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.875rem;
        border-left: 4px solid;
        margin-bottom: 1.5rem;
    }
    .alert-success {
        background: var(--success-light);
        color: #0b6b4c;
        border-left-color: var(--success);
    }
    .alert-error {
        background: var(--danger-light);
        color: #b91c1c;
        border-left-color: var(--danger);
    }

    /* Requirement items */
    .requirements-list {
        max-height: 560px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .requirement-item {
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        padding: 1.25rem;
        transition: all 0.2s;
    }

    .requirement-item:hover {
        border-color: var(--primary);
        background: #fefefe;
        box-shadow: var(--shadow-sm);
    }

    .req-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
    }

    .req-title {
        font-weight: 700;
        color: var(--gray-900);
        font-size: 1rem;
    }

    .req-meta {
        font-size: 0.8125rem;
        color: var(--gray-500);
        margin-top: 0.5rem;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
    }

    .status-badge {
        font-size: 0.75rem;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-weight: 600;
        display: inline-block;
    }

    .status-assigned {
        background: var(--success-light);
        color: #0b6b4c;
    }

    .status-unassigned {
        background: var(--gray-100);
        color: var(--gray-600);
    }
    
    .status-completed {
        background: var(--success-light);
        color: #0b6b4c;
    }
    
    .status-in-progress {
        background: var(--warning-light);
        color: #b45309;
    }

    /* Teacher list */
    .teacher-list-box {
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        max-height: 320px;
        overflow-y: auto;
        background: var(--white);
    }

    .teacher-check-item {
        display: flex;
        align-items: center;
        padding: 0.75rem 1rem;
        cursor: pointer;
        transition: background 0.2s;
        border-bottom: 1px solid var(--gray-100);
    }

    .teacher-check-item:last-child {
        border-bottom: none;
    }

    .teacher-check-item:hover {
        background: var(--gray-50);
    }

    .teacher-check-item input {
        margin-right: 0.75rem;
        width: 1.125rem;
        height: 1.125rem;
        accent-color: var(--primary);
    }

    /* Grid */
    .grid {
        display: grid;
        grid-template-columns: repeat(12, 1fr);
        gap: 1.5rem;
    }

    /* Responsive */
    @media (max-width: 1024px) {
        .grid {
            display: flex;
            flex-direction: column;
        }
        .dashboard-container {
            padding: 1rem;
        }
    }
</style>

<div class="dashboard-container">
    <?php if ($error): ?>
        <div class="alert alert-error">
            <span>⚠️</span> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success">
            <span>✓</span> <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <div class="grid">
        <!-- Create Requirement Card -->
        <div class="card" style="grid-column: span 6;">
            <div class="card-header" style="background: var(--primary-light);">
                <h3>📝 PH Requirement</h3>
                <span class="status-badge" style="background: var(--info-light); color: #1e40af; font-size: 0.7rem;"></span>
            </div>
            <div class="card-body">
                
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create_requirement">
                    <div class="form-group">
                        <label class="form-label">Title</label>
                        <input type="text" name="req_title" class="form-input" placeholder="e.g., SY 2024-2025 Syllabus" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Instructions / Description</label>
                        <textarea name="req_description" class="form-input" rows="3" placeholder="Additional details for teachers..."></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Deadline </label>
                        <input type="date" name="req_deadline" class="form-input">
                        
                    </div>
                    <div class="form-group">
                        <label class="form-label">Template / Guide File (Optional)</label>
                        <input type="file" name="req_file" class="form-input">
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: 100%;">Create PH Requirement</button>
                </form>
            </div>
        </div>

        <!-- Quick Direct Upload Card -->
        <div class="card" style="grid-column: span 6;">
            <div class="card-header">
                <h3>📤 Quick Direct Upload</h3>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="direct_upload">
                    <div class="form-group">
                        <label class="form-label">Document Title</label>
                        <input type="text" name="upload_title" class="form-input" placeholder="Enter document name..." required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Select File</label>
                        <input type="file" name="upload_file" class="form-input" required>
                    </div>
                    <div class="form-group" style="display: flex; align-items: center; gap: 0.5rem;">
                        <input type="checkbox" name="auto_forward" id="af" checked>
                        <label for="af" class="form-label" style="margin: 0;">Automatically forward to Admin</label>
                    </div>
                    <button type="submit" class="btn btn-outline" style="width: 100%;">Direct Upload to Repository</button>
                </form>
            </div>
        </div>

        <!-- Your Requirements Card -->
        <div class="card" style="grid-column: span 7;">
            <div class="card-header" style="background: var(--info-light);">
                <h3>📋 Your Requirements</h3>
                <span class="status-badge status-assigned" style="font-size: 0.7rem;"></span>
            </div>
            <div class="card-body">
               
                <div class="requirements-list">
                    <?php if (empty($phRequirements)): ?>
                        <p style="text-align: center; color: var(--gray-500); padding: 2rem;">No requirements found.</p>
                    <?php else: ?>
                        <?php foreach ($phRequirements as $req): 
                            $isCompleted = $req['assigned_count'] > 0 && $req['completed_count'] >= $req['assigned_count'];
                            $isAssigned = $req['assigned_count'] > 0;
                        ?>
                            <div class="requirement-item" style="<?= $isCompleted ? 'border-left: 4px solid var(--success); background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%);' : '' ?>">
                                <div class="req-header">
                                    <div>
                                        <div class="req-title">
                                            <?= htmlspecialchars($req['title']) ?>
                                            <?php if (!empty($req['filename'])): ?>
                                                <span class="status-badge" style="background: var(--primary-light); color: var(--primary-dark); font-size: 0.7rem; margin-left: 0.5rem;">📎 Has Attachment</span>
                                                <button type="button" class="btn btn-outline btn-sm view-btn" data-id="<?= $req['id'] ?>" data-type="ph_requirement" data-title="<?= htmlspecialchars($req['filename'] ?? $req['title']) ?>" style="padding: 0.25rem 0.5rem; font-size: 0.75rem; margin-left: 0.5rem;">👁️ View</button>
                                            <?php endif; ?>
                                            <?php if ($isCompleted): ?>
                                                <span style="color: var(--success); margin-left: 0.5rem;">✓</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($req['description'])): ?>
                                            <div style="margin-top: 0.5rem; color: var(--gray-600); font-size: 0.875rem; line-height: 1.4;">
                                                <?= htmlspecialchars($req['description']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="req-meta">
                                            Created: <?php
                                                $createdAt = $req['created_at'] ?? null;
                                                if (!empty($createdAt) && strtotime($createdAt)) {
                                                    $date = strtotime($createdAt);
                                                    $now = time();
                                                    $diff = $now - $date;
                                                    if ($diff < 60) {
                                                        echo 'Just now';
                                                    } elseif ($diff < 3600) {
                                                        echo floor($diff / 60) . ' min ago';
                                                    } elseif ($diff < 86400 && date('Y-m-d', $date) === date('Y-m-d', $now)) {
                                                        echo 'Today at ' . date('g:i a', $date);
                                                    } else {
                                                        echo date('M d, Y', $date);
                                                    }
                                                } else {
                                                    echo date('M d, Y'); // Use current date for new requirements
                                                }
                                            ?>
                                            &nbsp;•&nbsp;
                                            <?php if (!empty($req['deadline'])): ?>
                                                <?php 
                                                    $deadlineTs = strtotime($req['deadline']);
                                                    $nowTs = time();
                                                    $isOverdue = $deadlineTs < $nowTs && !$isCompleted;
                                                ?>
                                                <span class="status-badge" style="background: <?= $isOverdue ? 'var(--danger-light)' : 'var(--warning-light)' ?>; color: <?= $isOverdue ? '#b91c1c' : '#b45309' ?>;">
                                                    ⏰ Due: <?= date('M d, Y', $deadlineTs) ?>
                                                </span>
                                                &nbsp;•&nbsp;
                                            <?php endif; ?>
                                            <?php if ($isCompleted): ?>
                                                <span class="status-badge" style="background: var(--success-light); color: #0b6b4c;">
                                                    ✓ Completed (<?= $req['completed_count'] ?>/<?= $req['assigned_count'] ?>)
                                                </span>
                                            <?php elseif ($isAssigned): ?>
                                                <span class="status-badge" style="background: var(--warning-light); color: #b45309;">
                                                    In Progress (<?= $req['completed_count'] ?>/<?= $req['assigned_count'] ?>)
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge status-unassigned">Not Assigned</span>
                                            <?php endif; ?>
                                            &nbsp;•&nbsp;
                                            <span class="status-badge" style="background: var(--info-light); color: #1e40af;">PH Created</span>
                                        </div>
                                    </div>
                                    <div style="display: flex; gap: 0.5rem;">
                                        <?php if (!$isCompleted): ?>
                                            <button onclick="toggleEdit(<?= $req['id'] ?>)" class="btn btn-outline btn-sm" title="Edit">✏️</button>
                                        <?php endif; ?>
                                        <form method="POST" onsubmit="return confirm('Delete this requirement?');" style="display: inline;">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_requirement">
                                            <input type="hidden" name="req_id" value="<?= $req['id'] ?>">
                                            <button class="btn btn-danger btn-sm" title="Delete">🗑️</button>
                                        </form>
                                    </div>
                                </div>
                                
                                <?php if (!$isCompleted): ?>
                                <div id="edit_<?= $req['id'] ?>" style="display: none; margin-top: 1rem; padding-top: 1rem; border-top: 1px dashed var(--border);">
                                    <form method="POST" enctype="multipart/form-data">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="update_requirement">
                                        <input type="hidden" name="req_id" value="<?= $req['id'] ?>">
                                        <div class="form-group">
                                            <input type="text" name="req_title" class="form-input" value="<?= htmlspecialchars($req['title']) ?>" required>
                                        </div>
                                        <div class="form-group">
                                            <textarea name="req_description" class="form-input" rows="2"><?= htmlspecialchars($req['description']) ?></textarea>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Deadline</label>
                                            <input type="date" name="req_deadline" class="form-input" value="<?= $req['deadline'] ? date('Y-m-d', strtotime($req['deadline'])) : '' ?>">
                                            <small style="color: var(--gray-500); font-size: 0.75rem;">Leave empty to remove deadline</small>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Replace file (optional)</label>
                                            <input type="file" name="req_file" class="form-input">
                                        </div>
                                        <div style="display: flex; gap: 0.5rem;">
                                            <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                            <button type="button" onclick="toggleEdit(<?= $req['id'] ?>)" class="btn btn-outline btn-sm">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Assign to Teachers Card -->
        <div class="card" style="grid-column: span 5;">
            <div class="card-header" style="background: var(--success-light);">
                <h3>👥 Assign PH Requirements </h3>
                <span class="status-badge status-assigned" style="font-size: 0.7rem;"></span>
            </div>
            <div class="card-body">
                
                <?php if (empty($assignableRequirements)): ?>
                    <div style="text-align: center; padding: 2rem; color: var(--gray-500);">
                        <div style="font-size: 2rem; margin-bottom: 0.5rem;">✓</div>
                        <p style="margin: 0;">All requirements have been assigned.</p>
                    </div>
                <?php else: ?>
                    <form method="POST">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="assign_ph_req">
                        <div class="form-group">
                            <label class="form-label">Step 1: Select PH Requirement</label>
                            <select name="ph_req_id" class="form-select" required>
                                <option value="">-- Choose Requirement --</option>
                                <?php foreach ($assignableRequirements as $r): ?>
                                    <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Step 2: Choose Teachers</label>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                                <span style="font-size: 0.8125rem; color: var(--gray-500);">Select faculty members</span>
                                <label style="font-size: 0.8125rem; color: var(--primary); cursor: pointer;">
                                    <input type="checkbox" id="selectAll"> Select All
                                </label>
                            </div>
                            <div class="teacher-list-box" id="teacherListBox">
                                <?php foreach ($allTeachers as $t): ?>
                                    <label class="teacher-check-item teacher-item" data-teacher-id="<?= $t['id'] ?>">
                                        <input type="checkbox" name="teacher_ids[]" value="<?= $t['id'] ?>" class="teacher-cb">
                                        <span><?= htmlspecialchars($t['name']) ?></span>
                                        <span class="already-assigned-tag" style="display: none; font-size: 0.7rem; color: var(--success); margin-left: auto;">✓ Already Assigned</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div id="assignmentStatus" style="margin-top: 0.75rem; font-size: 0.8125rem; color: var(--gray-600);">
                                Select a requirement to see assignment status
                            </div>
                        </div>

                        <div style="display: flex; flex-direction: column; gap: 1rem; margin-top: 1.5rem;">
                            <button type="submit" class="btn btn-success">🚀 Distribute Requirement</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- File View Modal -->
<div id="fileViewModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;" onclick="if(event.target === this) closeFileModal()">
    <div style="background: white; border-radius: 0.75rem; max-width: 90%; max-height: 90%; width: 800px; display: flex; flex-direction: column; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);" onclick="event.stopPropagation()">
        <div style="padding: 1rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center;">
            <h4 style="margin: 0; font-weight: 600;">📄 View Attachment</h4>
            <button onclick="closeFileModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--gray-600);">&times;</button>
        </div>
        <div style="padding: 1.5rem; flex: 1; overflow: auto; text-align: center;">
            <div id="filePreviewContent"></div>
        </div>
    </div>
</div>

<script>
    // Assigned teachers data - maps requirement ID to array of teacher IDs
    const assignedTeachersMap = <?= json_encode($assignedTeachersMap) ?>;
    const uploadPath = 'uploads/';
    
    function viewFile(reqId, filename) {
        if (typeof openDocumentViewer === 'function') {
            openDocumentViewer(reqId, filename, 'ph_requirement', '');
        } else {
            const modal = document.getElementById('fileViewModal');
            const content = document.getElementById('filePreviewContent');
            const ext = filename.split('.').pop().toLowerCase();
            content.innerHTML = '<p>Loading...</p>';
            modal.style.display = 'flex';
            
            const fullPath = 'uploads/ph_requirements/' + filename;
            
            if (['pdf'].includes(ext)) {
                content.innerHTML = `<iframe src="${fullPath}" style="width: 100%; height: 600px; border: none;"></iframe>`;
            } else if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) {
                content.innerHTML = `<img src="${fullPath}" style="max-width: 100%; max-height: 600px;">`;
            } else if (['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'].includes(ext)) {
                content.innerHTML = `<iframe src="https://docs.google.com/viewer?url=${encodeURIComponent(window.location.origin + window.location.pathname.replace(/[^/]+$/, '') + fullPath)}&embedded=true" style="width: 100%; height: 600px; border: none;"></iframe>`;
            } else {
                content.innerHTML = `<div style="padding: 2rem;"><p>Preview not available for this file type.</p><a href="${fullPath}" download class="btn btn-primary">Download File</a></div>`;
            }
        }
    }
    
    function closeFileModal() {
        document.getElementById('fileViewModal').style.display = 'none';
    }
    
    function toggleEdit(id) {
        const form = document.getElementById('edit_' + id);
        if (form) form.style.display = form.style.display === 'none' ? 'block' : 'none';
    }
    
    function updateTeacherList(reqId) {
        const teacherItems = document.querySelectorAll('.teacher-item');
        const statusDiv = document.getElementById('assignmentStatus');
        const selectAllCheckbox = document.getElementById('selectAll');
        let assignedCount = 0;
        
        teacherItems.forEach(item => {
            const teacherId = parseInt(item.dataset.teacherId);
            const checkbox = item.querySelector('.teacher-cb');
            const tag = item.querySelector('.already-assigned-tag');
            
            // Check if teacher is already assigned to this requirement
            if (reqId && assignedTeachersMap[reqId] && assignedTeachersMap[reqId].includes(teacherId)) {
                item.style.opacity = '0.6';
                item.style.background = 'var(--success-light)';
                checkbox.disabled = true;
                checkbox.checked = false;
                tag.style.display = 'inline-flex';
                assignedCount++;
            } else {
                item.style.opacity = '1';
                item.style.background = '';
                checkbox.disabled = false;
                tag.style.display = 'none';
            }
        });
        
        // Update status message
        if (reqId) {
            const totalTeachers = teacherItems.length;
            const availableTeachers = totalTeachers - assignedCount;
            if (assignedCount > 0) {
                statusDiv.innerHTML = `<span style="color: var(--success);">✓ ${assignedCount} teacher(s) already assigned</span> - ${availableTeachers} available for selection`;
            } else {
                statusDiv.textContent = `All ${totalTeachers} teachers are available for assignment`;
            }
        } else {
            statusDiv.textContent = 'Select a requirement to see assignment status';
        }
        
        // Update select all to only select available checkboxes
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                if (this.checked) {
                    // Only check enabled checkboxes
                    document.querySelectorAll('.teacher-cb:not(:disabled)').forEach(cb => cb.checked = true);
                } else {
                    document.querySelectorAll('.teacher-cb').forEach(cb => cb.checked = false);
                }
            });
        }
    }
    
    // Listen for requirement selection changes
    document.querySelector('select[name="ph_req_id"]').addEventListener('change', function() {
        updateTeacherList(this.value);
    });
    
    // Initialize on page load if a requirement is pre-selected
    document.addEventListener('DOMContentLoaded', function() {
        const reqSelect = document.querySelector('select[name="ph_req_id"]');
        if (reqSelect && reqSelect.value) {
            updateTeacherList(reqSelect.value);
        }
    });
</script>

<?php include 'includes/footer.php'; ?>
