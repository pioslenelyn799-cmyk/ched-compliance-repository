<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

// ============================================================================
// INITIALIZATION
// ============================================================================

$deptId = (int)$_SESSION['department_id'];
$userId = (int)$_SESSION['user_id'];

$error = '';
$success = '';

// ============================================================================
// FORM HANDLING
// ============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reqId = (int)($_POST['requirement_id'] ?? 0);

    // Assign Requirement to Teacher
    if ($action === 'assign') {
        $teacherId = (int)$_POST['teacher_id'];
        $deadline = !empty($_POST['deadline']) ? $_POST['deadline'] : null;

        if (!$teacherId || !$reqId) {
            $error = "Please select a teacher.";
        } else {
            // Check if already assigned or uploaded by PH
            $check = $pdo->prepare("SELECT 1 FROM teacher_requirements WHERE requirement_id = ?");
            $check->execute([$reqId]);
            if ($check->fetch()) {
                $error = "Already assigned to a teacher.";
            } else {
                // Check for PH upload
                $reqData = $pdo->prepare("SELECT category, document_type FROM department_requirements WHERE id = ?");
                $reqData->execute([$reqId]);
                $rd = $reqData->fetch();
                $checkPH = $pdo->prepare("SELECT 1 FROM documents WHERE department_id = ? AND category = ? AND document_type = ? AND teacher_requirement_id IS NULL");
                $checkPH->execute([$deptId, $rd['category'], $rd['document_type']]);
                if ($checkPH->fetch()) {
                    $error = "Cannot assign: You have already uploaded a document for this requirement.";
                } else {
                    if (assignRequirementToTeacher($pdo, $teacherId, $reqId, $userId, $deadline)) {
                        $success = "Requirement assigned to teacher.";
                    } else {
                        $error = "Failed to assign requirement.";
                    }
                }
            }
        }
    }
    
    // Upload Personal Document
    elseif ($action === 'upload_personal') {
        $comment = trim($_POST['comment'] ?? '');
        if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
            $error = "Please select a valid file.";
        } else {
            // Check if assigned to teacher
            $check = $pdo->prepare("SELECT 1 FROM teacher_requirements WHERE requirement_id = ?");
            $check->execute([$reqId]);
            if ($check->fetch()) {
                $error = "Cannot upload: This requirement is assigned to a teacher.";
            } else {
                $result = uploadDepartmentSubmission($pdo, $reqId, $userId, $_FILES['document_file'], $comment);
                if ($result === true) {
                    $success = "Document uploaded successfully and forwarded to Admin.";
                } else {
                    $error = $result;
                }
            }
        }
    }
    
    // Unassign Requirement from Teacher
    elseif ($action === 'unassign') {
        $trId = (int)$_POST['tr_id'];
        // Check if there are submissions
        $check = $pdo->prepare("SELECT 1 FROM documents WHERE teacher_requirement_id = ?");
        $check->execute([$trId]);
        if ($check->fetch()) {
            $error = "Cannot unassign: Teacher has already submitted a document.";
        } else {
            $pdo->prepare("DELETE FROM teacher_requirements WHERE id = ?")->execute([$trId]);
            logAudit($pdo, 'unassign', "Unassigned requirement (tr.id=$trId) to allow other paths", 'teacher_requirement', $trId);
            $success = "Assignment removed. You can now upload personally or re-assign.";
        }
    }
    
    // Remove Personal Upload
    elseif ($action === 'remove_personal') {
        // Find latest PH upload and delete (or archive)
        $reqData = $pdo->prepare("SELECT category, document_type FROM department_requirements WHERE id = ?");
        $reqData->execute([$reqId]);
        $rd = $reqData->fetch();
        
        $stmt = $pdo->prepare("SELECT id, status FROM documents WHERE department_id = ? AND category = ? AND document_type = ? AND teacher_requirement_id IS NULL ORDER BY version DESC LIMIT 1");
        $stmt->execute([$deptId, $rd['category'], $rd['document_type']]);
        $doc = $stmt->fetch();
        
        if ($doc) {
            if ($doc['status'] === 'approved_admin') {
                $error = "Cannot remove: Document has already been approved by Admin.";
            } else {
                $pdo->prepare("DELETE FROM documents WHERE id = ?")->execute([$doc['id']]);
                logAudit($pdo, 'remove_upload', "Removed personal upload for requirement $reqId", 'document', $doc['id']);
                $success = "Your upload has been removed. You can now assign to a teacher.";
            }
        } else {
            $error = "No personal upload found.";
        }
    }
    
    // NEW: Delete Requirement (and all associated data)
    elseif ($action === 'delete_requirement') {
        $reqId = (int)$_POST['requirement_id'];
        
        // Prevent deletion if there is an approved document for this requirement
        $checkApproved = $pdo->prepare("
            SELECT d.id FROM documents d
            JOIN department_requirements dr ON d.category = dr.category AND d.document_type = dr.document_type
            WHERE dr.id = ? AND d.department_id = ? AND d.status = 'approved_admin'
        ");
        $checkApproved->execute([$reqId, $deptId]);
        if ($checkApproved->fetch()) {
            $error = "Cannot delete: This requirement has an approved document.";
        } else {
            // Start transaction to ensure consistency
            $pdo->beginTransaction();
            try {
                // 1. Delete any teacher assignments (documents remain in repository - they are decoupled)
                $stmtTR = $pdo->prepare("DELETE FROM teacher_requirements WHERE requirement_id = ?");
                $stmtTR->execute([$reqId]);
                
                // 2. Delete the requirement itself
                $stmtReq = $pdo->prepare("DELETE FROM department_requirements WHERE id = ?");
                $stmtReq->execute([$reqId]);
                
                $pdo->commit();
                $success = "Requirement deleted. Associated documents remain in the repository.";
                
                // Refresh page to show updated list
                header("Location: " . $_SERVER['PHP_SELF']);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
}

// ============================================================================
// DATA QUERIES
// ============================================================================

// Fetch all requirements with assignment info
$stmt = $pdo->prepare("
    SELECT dr.*, tr.id as tr_id, tr.teacher_id, tr.deadline, u.name as teacher_name,
    (SELECT d.status FROM documents d 
     WHERE d.department_id = dr.department_id AND d.category = dr.category AND d.document_type = dr.document_type
     ORDER BY d.version DESC LIMIT 1) as current_status,
    (SELECT d.id FROM documents d 
     WHERE d.department_id = dr.department_id AND d.category = dr.category AND d.document_type = dr.document_type
     ORDER BY d.version DESC LIMIT 1) as doc_id,
    (SELECT d.teacher_requirement_id FROM documents d 
     WHERE d.department_id = dr.department_id AND d.category = dr.category AND d.document_type = dr.document_type
     ORDER BY d.version DESC LIMIT 1) as doc_tr_id
    FROM department_requirements dr
    LEFT JOIN teacher_requirements tr ON dr.id = tr.requirement_id
    LEFT JOIN users u ON tr.teacher_id = u.id
    WHERE dr.department_id = ?
    ORDER BY dr.category, dr.document_type
");
$stmt->execute([$deptId]);
$requirements = $stmt->fetchAll();

// Summary Statistics
$stats = [
    'approved' => 0,
    'pending' => 0,
    'rejected' => 0,
    'not_uploaded' => 0,
];
foreach ($requirements as $r) {
    if ($r['current_status'] === 'approved_admin') $stats['approved']++;
    elseif (in_array($r['current_status'], ['pending_program_head', 'pending_admin'])) $stats['pending']++;
    elseif (in_array($r['current_status'], ['rejected_program_head', 'rejected_admin'])) $stats['rejected']++;
    else $stats['not_uploaded']++;
}

// Get Teachers in Department
$teachers = getTeachersInDepartment($pdo, $deptId);

// Status Labels
$statusLabels = [
    'pending_program_head' => ['Pending DH Review', 'badge-pending-ph'],
    'pending_admin'        => ['Pending Admin', 'badge-pending-admin'],
    'approved_admin'       => ['Approved', 'badge-approved'],
    'rejected_program_head'=> ['Rejected by DH', 'badge-rejected'],
    'rejected_admin'       => ['Rejected by Admin', 'badge-rejected'],
    null                   => ['Not Uploaded', 'badge-pending']
];

$pageTitle = 'Department Requirements';

// ============================================================================
// PAGE STYLES
// ============================================================================

$extraStyles = "
<style>
    .dashboard-container {
        max-width: 1400px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    .alert {
        padding: 1rem 1.25rem;
        border-radius: 12px;
        margin-bottom: 1.5rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.85rem;
    }
    .alert svg { width: 18px; height: 18px; flex-shrink: 0; }
    .alert-success {
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
        color: #059669;
        border: 1px solid #a7f3d0;
    }
    .alert-danger {
        background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
        color: #dc2626;
        border: 1px solid #fecaca;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.25rem;
        margin-bottom: 2rem;
    }
    .stat-card {
        background: var(--white);
        border-radius: 16px;
        padding: 1.5rem;
        display: flex;
        align-items: center;
        gap: 1.25rem;
        border: 1px solid var(--border);
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .stat-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1);
    }
    .stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .stat-icon svg { width: 26px; height: 26px; }
    .stat-card h3 {
        font-size: 1.75rem;
        font-weight: 800;
        color: var(--gray-900);
        line-height: 1;
        margin: 0;
    }
    .stat-card p {
        font-size: 0.85rem;
        color: var(--text-light);
        font-weight: 500;
        margin: 0.25rem 0 0 0;
    }

    .card {
        background: var(--white);
        border-radius: 16px;
        border: 1px solid var(--border);
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        margin-bottom: 1.5rem;
    }
    .card-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: linear-gradient(to right, #f8fafc, #f1f5f9);
    }
    .card-header h3 {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-900);
        display: flex;
        align-items: center;
        gap: 0.6rem;
        margin: 0;
        letter-spacing: -0.01em;
    }
    .card-header h3 svg { width: 22px; height: 22px; color: var(--primary); }
    .card-content { padding: 1.5rem; flex: 1; }
    .card-content.no-padding { padding: 0 !important; }

    .table-responsive {
        width: 100%;
        overflow-x: auto;
    }
    .data-table {
        width: 100%;
        border-collapse: collapse;
        white-space: nowrap;
    }
    .data-table th {
        background: #f8fafc;
        padding: 0.875rem 1.25rem;
        text-align: left;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        color: var(--text-light);
        letter-spacing: 0.06em;
        border-bottom: 1px solid var(--border);
    }
    .data-table td {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--gray-100);
        vertical-align: middle;
        font-size: 0.9rem;
    }
    .data-table tbody tr { transition: all 0.15s ease; }
    .data-table tbody tr:hover {
        background: linear-gradient(to right, #f8fafc, #f0f9ff);
    }
    .data-table tbody tr:last-child td { border-bottom: none; }

    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.3rem 0.7rem;
        border-radius: 99px;
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .badge-pending {
        background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
        color: #64748b;
    }
    .badge-pending-ph {
        background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
        color: #d97706;
    }
    .badge-pending-admin {
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        color: #1d4ed8;
    }
    .badge-approved {
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
        color: #059669;
    }
    .badge-rejected {
        background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
        color: #dc2626;
    }

    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        padding: 0.55rem 1rem;
        border-radius: 10px;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1px solid transparent;
        text-decoration: none;
        line-height: 1;
    }
    .btn svg { width: 14px; height: 14px; }
    .btn-sm {
        padding: 0.4rem 0.75rem;
        font-size: 0.75rem;
        border-radius: 8px;
    }
    .btn-primary {
        background: linear-gradient(135deg, #2563eb 0%, #3b82f6 100%);
        color: white;
        box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2);
    }
    .btn-primary:hover {
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
    }
    .btn-secondary {
        background: var(--gray-50);
        color: var(--gray-700);
        border-color: var(--gray-200);
    }
    .btn-secondary:hover {
        background: var(--gray-100);
        border-color: var(--gray-300);
    }
    .btn-success {
        background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
        color: white;
        box-shadow: 0 2px 4px rgba(16, 185, 129, 0.2);
    }
    .btn-success:hover {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    }
    .btn-danger {
        background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
        color: white;
        box-shadow: 0 2px 4px rgba(239, 68, 68, 0.2);
    }
    .btn-danger:hover {
        background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
    }
    .btn-group {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }

    .empty-state {
        text-align: center;
        padding: 3.5rem 1.5rem;
        color: var(--text-light);
    }
    .empty-state svg { width: 56px; height: 56px; opacity: 0.4; margin-bottom: 1rem; }

    .form-group { margin-bottom: 1.25rem; }
    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        font-size: 0.85rem;
        color: var(--gray-700);
    }
    .form-control {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1.5px solid var(--gray-200);
        border-radius: 10px;
        font-family: inherit;
        font-size: 0.9rem;
        transition: all 0.2s;
        background: var(--white);
    }
    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        background: #f8fafc;
    }

    .modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2000;
        background: rgba(15, 23, 42, 0.5);
        backdrop-filter: blur(4px);
        align-items: center;
        justify-content: center;
        padding: 1.5rem;
    }
    .modal.show { display: flex; }
    .modal-content {
        background: var(--white);
        border-radius: 20px;
        width: 100%;
        max-width: 520px;
        box-shadow: 0 25px 50px -12px rgba(0,0,0,0.15);
        animation: modalSlideUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    }
    @keyframes modalSlideUp {
        from { transform: translateY(20px) scale(0.96); opacity: 0; }
        to { transform: translateY(0) scale(1); opacity: 1; }
    }
    .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .modal-header h3 {
        margin: 0;
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-900);
    }
    .modal-body { padding: 1.5rem; }
    .close-btn {
        background: none;
        border: none;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        color: var(--text-light);
        cursor: pointer;
        transition: all 0.15s;
    }
    .close-btn:hover {
        background: var(--gray-100);
        color: var(--text);
    }
    .close-btn svg { width: 18px; height: 18px; }

    .workflow-choice {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
        margin-top: 1rem;
    }
    .choice-card {
        border: 2px solid var(--gray-200);
        border-radius: 14px;
        padding: 1.5rem;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .choice-card:hover {
        border-color: var(--primary);
        background: var(--primary-light);
        transform: translateY(-2px);
    }
    .choice-card.selected {
        border-color: var(--primary);
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        outline: 2px solid var(--primary);
    }
    .choice-icon svg {
        width: 36px;
        height: 36px;
        margin-bottom: 0.5rem;
        display: block;
        margin-left: auto;
        margin-right: auto;
        color: var(--primary);
    }
    .choice-title {
        font-weight: 700;
        font-size: 1rem;
        margin-bottom: 0.25rem;
        display: block;
        color: var(--gray-900);
    }
    .choice-desc {
        font-size: 0.8rem;
        color: var(--text-light);
        display: block;
    }

    #uploadSection, #assignSection {
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 1px solid var(--gray-200);
    }

    .hidden { display: none; }
</style>
";

include 'includes/header.php';
?>

<!-- ============================================================================
     MAIN CONTENT
     ============================================================================ -->

<div class="dashboard-container">
    
    <?php if ($error): ?>
        <div class="alert alert-danger">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <?= sanitize($error) ?>
        </div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <?= sanitize($success) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg>
                Requirements (<?= count($requirements) ?>)
            </h3>
            <small style="color:var(--text-light);">Choose to upload personally or assign to a teacher.</small>
        </div>
        <div class="card-content" style="padding:0;">
            <?php if (empty($requirements)): ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
                    <p>No requirements defined yet. Contact Admin.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Requirement</th>
                                <th>Type</th>
                                <th>Mandatory</th>
                                <th>Deadline</th>
                                <th>Assignment / Path</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requirements as $req): 
                                $sl = $statusLabels[$req['current_status']];
                                $isAssigned = !empty($req['tr_id']);
                                $isPHUpload = (!$isAssigned && $req['current_status']);
                                $expired = $req['expiration_date'] && strtotime($req['expiration_date']) < time();
                                // Determine if Manage button should be shown: all except approved_admin
                                $showManageBtn = ($req['current_status'] !== 'approved_admin');
                                $isRejected = in_array($req['current_status'], ['rejected_program_head', 'rejected_admin']);
                                $buttonLabel = $isRejected ? 'Upload' : 'Manage';
                            ?>
                                <tr>
                                    <td><strong><?= sanitize($req['category']) ?></strong></td>
                                    <td><?= sanitize($req['document_type']) ?></td>
                                    <td>
                                        <?= $req['mandatory'] ? '<span class="badge badge-rejected">Required</span>' : '<span class="badge badge-pending">Optional</span>' ?>
                                    </td>
                                    <td>
                                        <?php if ($req['expiration_date']): ?>
                                            <span class="<?= $expired ? 'text-danger' : '' ?>">
                                                <?= date('M j, Y', strtotime($req['expiration_date'])) ?>
                                            </span>
                                            <?php if ($expired): ?>
                                                <span class="badge badge-rejected" style="margin-left:0.5rem;">Expired</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isAssigned): ?>
                                            <div style="display:flex; align-items:center; gap:0.5rem;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                                <div>
                                                    <strong><?= sanitize($req['teacher_name']) ?></strong><br>
                                                    <small style="color:var(--text-light)">Teacher Assigned</small>
                                                </div>
                                            </div>
                                        <?php elseif ($isPHUpload): ?>
                                            <div style="display:flex; align-items:center; gap:0.5rem;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                                <div>
                                                    <strong>Program Head</strong><br>
                                                    <small style="color:var(--text-light)">Personal Upload</small>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <span style="color:var(--gray-400); font-style:italic;">Not Started</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= $sl[1] ?>"><?= $sl[0] ?></span></td>
                                    <td>
                                        <div class="btn-group">
                                            <?php if ($showManageBtn): ?>
                                                <button class="btn btn-sm btn-primary action-btn" 
                                                        data-id="<?= $req['id'] ?>" 
                                                        data-name="<?= sanitize($req['category'] . ' - ' . $req['document_type']) ?>"
                                                        data-assigned="<?= $isAssigned ? '1' : '0' ?>"
                                                        data-phupload="<?= $isPHUpload ? '1' : '0' ?>"
                                                        data-trid="<?= $req['tr_id'] ?? '' ?>"
                                                        data-rejected="<?= $isRejected ? '1' : '0' ?>">
                                                    <?= $buttonLabel ?>
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($req['doc_id']): ?>
                                                <button class="btn btn-sm btn-secondary view-btn" 
                                                        data-id="<?= $req['doc_id'] ?>" 
                                                        data-type="document"
                                                        data-title="<?= sanitize($req['category'] . ' - ' . $req['document_type']) ?>"
                                                        style="cursor:pointer;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    View
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div id="reqModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Manage Requirement</h3>
                <button class="close-btn" data-modal="reqModal" aria-label="Close modal">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="modal-body">
                <p id="modalReqName" style="font-weight:600; font-size:1.1rem; color:var(--primary); margin-bottom:1.5rem;"></p>
                
                <div id="workflowSelection">
                    <p style="margin-bottom:1rem; font-weight:500;">How would you like to handle this requirement?</p>
                    <div class="workflow-choice">
                        <div class="choice-card" id="choicePH" onclick="selectPath('ph')">
                            <span class="choice-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </span>
                            <span class="choice-title">Upload Personally</span>
                            <span class="choice-desc">You will upload the document yourself.</span>
                        </div>
                        <div class="choice-card" id="choiceTeacher" onclick="selectPath('teacher')">
                            <span class="choice-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            </span>
                            <span class="choice-title">Assign to Teacher</span>
                            <span class="choice-desc">Delegate this task to a faculty member.</span>
                        </div>
                    </div>
                </div>

                <div id="uploadSection" class="hidden">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_personal">
                        <input type="hidden" name="requirement_id" id="upload_req_id">
                        <div class="form-group">
                            <input type="file" name="document_file" class="form-control"
                                   accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif,.webp,.xls,.xlsx" required>
                        </div>
                        <div class="form-group">
                            <label>Comment (optional)</label>
                            <textarea name="comment" class="form-control" rows="2" placeholder="Notes for Admin..."></textarea>
                        </div>
                        <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
                            <button type="button" class="btn btn-secondary" onclick="resetModal()">Back</button>
                            <button type="submit" class="btn btn-primary">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                Complete Upload
                            </button>
                        </div>
                    </form>
                </div>

                <div id="assignSection" class="hidden">
                    <form method="POST">
                        <input type="hidden" name="action" value="assign">
                        <input type="hidden" name="requirement_id" id="assign_req_id">
                        <div class="form-group">
                            <label>Select Teacher *</label>
                            <select name="teacher_id" class="form-control" required>
                                <option value="">-- Select Teacher --</option>
                                <?php foreach ($teachers as $t): ?>
                                    <option value="<?= $t['id'] ?>"><?= sanitize($t['name']) ?> (<?= sanitize($t['email']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Deadline (Optional)</label>
                            <input type="date" name="deadline" class="form-control">
                        </div>
                        <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
                            <button type="button" class="btn btn-secondary" onclick="resetModal()">Back</button>
                            <button type="submit" class="btn btn-success">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                                Assign Now
                            </button>
                        </div>
                    </form>
                </div>

                <div id="activeStateSection" class="hidden" style="text-align:center; padding:1rem 0;">
                    <div id="activeInfo" style="margin-bottom:1.5rem; padding:1rem; background:var(--gray-50); border-radius:8px;"></div>
                    <form method="POST" id="resetForm">
                        <input type="hidden" name="requirement_id" id="active_req_id">
                        <input type="hidden" name="tr_id" id="active_tr_id">
                        <input type="hidden" name="action" id="active_action">
                        <button type="submit" 
                                id="resetBtn" 
                                class="btn btn-danger" 
                                onclick="return confirm('This will remove the current assignment/upload. Continue?')">
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// ============================================================================
// PAGE SCRIPTS
// ============================================================================
$extraScripts = <<<'JAVASCRIPT'
<script>
    const modal_req = document.getElementById('reqModal');
    const selection = document.getElementById('workflowSelection');
    const uploadSection = document.getElementById('uploadSection');
    const assignSection = document.getElementById('assignSection');
    const activeSection = document.getElementById('activeStateSection');

    // Action Button Handler
    document.querySelectorAll('.action-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            // Reset modal to clean state before showing
            resetModal();

            const id = this.dataset.id;
            const name = this.dataset.name;
            const assigned = this.dataset.assigned === '1';
            const phupload = this.dataset.phupload === '1';
            const trid = this.dataset.trid;
            const rejected = this.dataset.rejected === '1';

            document.getElementById('modalReqName').textContent = name;
            document.getElementById('upload_req_id').value = id;
            document.getElementById('assign_req_id').value = id;
            document.getElementById('active_req_id').value = id;
            document.getElementById('active_tr_id').value = trid || '';

            // If rejected, show upload section directly
            if (rejected) {
                selection.classList.add('hidden');
                assignSection.classList.add('hidden');
                activeSection.classList.add('hidden');
                uploadSection.classList.remove('hidden');
                document.getElementById('modalTitle').textContent = 'Re-upload Requirement';
            } 
            else if (assigned || phupload) {
                selection.classList.add('hidden');
                uploadSection.classList.add('hidden');
                assignSection.classList.add('hidden');
                activeSection.classList.remove('hidden');
                
                if (assigned) {
                    document.getElementById('activeInfo').innerHTML = '<strong>Status:</strong> Currently assigned to a teacher.';
                    document.getElementById('active_action').value = 'unassign';
                    document.getElementById('resetBtn').innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg> Remove Assignment';
                    document.getElementById('modalTitle').textContent = 'Manage Requirement';
                } else {
                    document.getElementById('activeInfo').innerHTML = '<strong>Status:</strong> You have uploaded a document personally.';
                    document.getElementById('active_action').value = 'remove_personal';
                    document.getElementById('resetBtn').innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg> Remove My Upload';
                    document.getElementById('modalTitle').textContent = 'Manage Requirement';
                }
            } 
            else {
                // No assignment, no upload: show workflow selection
                selection.classList.remove('hidden');
                uploadSection.classList.add('hidden');
                assignSection.classList.add('hidden');
                activeSection.classList.add('hidden');
                document.getElementById('modalTitle').textContent = 'Manage Requirement';
            }
            
            modal_req.classList.add('show');
            modal_req.style.display = 'flex';
        });
    });

    // Path Selection
    function selectPath(path) {
        selection.classList.add('hidden');
        if (path === 'ph') {
            uploadSection.classList.remove('hidden');
            document.getElementById('choicePH').classList.add('selected');
            document.getElementById('choiceTeacher').classList.remove('selected');
        } else {
            assignSection.classList.remove('hidden');
            document.getElementById('choiceTeacher').classList.add('selected');
            document.getElementById('choicePH').classList.remove('selected');
        }
    }

    // Reset Modal
    function resetModal() {
        selection.classList.remove('hidden');
        uploadSection.classList.add('hidden');
        assignSection.classList.add('hidden');
        activeSection.classList.add('hidden');
        document.getElementById('choicePH').classList.remove('selected');
        document.getElementById('choiceTeacher').classList.remove('selected');
        // Clear any file input or textarea values
        const fileInput = document.querySelector('#uploadSection input[type="file"]');
        if (fileInput) fileInput.value = '';
        const commentField = document.querySelector('#uploadSection textarea');
        if (commentField) commentField.value = '';
        const teacherSelect = document.querySelector('#assignSection select');
        if (teacherSelect) teacherSelect.value = '';
        const deadlineInput = document.querySelector('#assignSection input[type="date"]');
        if (deadlineInput) deadlineInput.value = '';
    }

    // Close Modal
    document.querySelectorAll('.close-btn[data-modal="reqModal"]').forEach(b => {
        b.addEventListener('click', () => {
            modal_req.classList.remove('show');
            setTimeout(() => modal_req.style.display = 'none', 300);
        });
    });

    // Optional: Click outside modal to close
    window.addEventListener('click', (e) => {
        if (e.target === modal_req) {
            modal_req.classList.remove('show');
            setTimeout(() => modal_req.style.display = 'none', 300);
        }
    });
</script>
JAVASCRIPT;

include 'includes/footer.php';
?>