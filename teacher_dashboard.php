<?php
define('CHED_APP', true);
require_once 'config.php';
requireTeacher();

$teacherId = (int) $_SESSION['user_id'];

// ========== AJAX HANDLERS ==========
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($isAjax) {
    header('Content-Type: application/json');

    $ajaxAction = $_POST['ajax_action'] ?? '';

    // AJAX: File upload handler
    if (!empty($_POST['ajax_upload'])) {
        $isPh = isset($_POST['is_ph_upload']) && $_POST['is_ph_upload'] === '1';

        if ($isPh) {
            $reqId = (int) ($_POST['ph_requirement_id'] ?? 0);
            $comment = trim($_POST['comment'] ?? '');

            if (!$reqId) {
                echo json_encode(['success' => false, 'message' => 'Invalid PH requirement.']);
                exit;
            }

            $check = $pdo->prepare("SELECT id FROM teacher_ph_requirements WHERE id=? AND teacher_id=?");
            $check->execute([$reqId, $teacherId]);
            if (!$check->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Invalid PH requirement.']);
                exit;
            }

            if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
                $uploadError = $_FILES['document_file']['error'] ?? UPLOAD_ERR_NO_FILE;
                $errorMsg = 'Please select a file to upload.';
                if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                    $errorMsg = 'File is too large. Maximum size is 100MB.';
                } elseif ($uploadError === UPLOAD_ERR_FORM_SIZE) {
                    $errorMsg = 'File exceeds the maximum allowed size.';
                }
                echo json_encode(['success' => false, 'message' => $errorMsg]);
                exit;
            }

            $result = uploadTeacherPHSubmission($pdo, $reqId, $teacherId, $_FILES['document_file'], $comment);
            if ($result === true) {
                echo json_encode(['success' => true, 'message' => 'File uploaded successfully! Your document is now pending review by the Program Head.']);
            } else {
                echo json_encode(['success' => false, 'message' => $result]);
            }
            exit;
        } else {
            $reqId = (int) ($_POST['requirement_id'] ?? 0);
            $comment = trim($_POST['comment'] ?? '');

            if (!$reqId) {
                echo json_encode(['success' => false, 'message' => 'Invalid requirement.']);
                exit;
            }

            // Verify the requirement exists and belongs to this teacher
            $check = $pdo->prepare("SELECT id, requirement_type FROM teacher_requirements WHERE id=? AND teacher_id=?");
            $check->execute([$reqId, $teacherId]);
            $reqData = $check->fetch();
            if (!$reqData) {
                echo json_encode(['success' => false, 'message' => 'Invalid requirement. This requirement is not assigned to you.']);
                exit;
            }

            if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
                $uploadError = $_FILES['document_file']['error'] ?? UPLOAD_ERR_NO_FILE;
                $errorMsg = 'Please select a file to upload.';
                if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                    $errorMsg = 'File is too large. Maximum size is 100MB.';
                } elseif ($uploadError === UPLOAD_ERR_FORM_SIZE) {
                    $errorMsg = 'File exceeds the maximum allowed size.';
                }
                echo json_encode(['success' => false, 'message' => $errorMsg]);
                exit;
            }

            $reqType = $reqData['requirement_type'] ?? 'admin_requirement';
            $result = uploadTeacherSubmission($pdo, $reqId, $teacherId, $_FILES['document_file'], $comment);
            if ($result === true) {
                $sourceLabel = 'PH';
                echo json_encode(['success' => true, 'message' => "File uploaded successfully! Your document is now pending review by the $sourceLabel."]);
            } else {
                echo json_encode(['success' => false, 'message' => $result]);
            }
            exit;
        }
    }

    // AJAX: Delete approved requirement
    if ($ajaxAction === 'delete_requirement') {
        // Validate CSRF token for AJAX
        $ajaxCsrf = $_POST['csrf_token'] ?? '';
        if (!verifyCsrfToken($ajaxCsrf)) {
            echo json_encode(['success' => false, 'message' => 'Invalid session. Please refresh and try again.']);
            exit;
        }

        $reqId = (int) ($_POST['requirement_id'] ?? 0);
        $isPh = !empty($_POST['is_ph_requirement']);

        if (!$reqId) {
            echo json_encode(['success' => false, 'message' => 'Invalid requirement ID.']);
            exit;
        }

        if ($isPh) {
            // Check if it's a PH requirement and is approved
            $check = $pdo->prepare("
                SELECT tpr.id 
                FROM teacher_ph_requirements tpr
                JOIN ph_documents pd ON pd.teacher_ph_requirement_id = tpr.id
                WHERE tpr.id = ? AND tpr.teacher_id = ?
                AND pd.status IN ('approved_admin', 'approved_program_head')
                ORDER BY pd.version DESC LIMIT 1
            ");
            $check->execute([$reqId, $teacherId]);

            if ($check->fetch()) {
                $pdo->prepare("DELETE FROM teacher_ph_requirements WHERE id = ? AND teacher_id = ?")->execute([$reqId, $teacherId]);
                logAudit($pdo, 'teacher_delete_requirement', "Teacher deleted PH requirement ID $reqId", 'teacher_ph_requirements', $reqId);
                echo json_encode(['success' => true, 'message' => 'Requirement removed from your dashboard.']);
                exit;
            } else {
                echo json_encode(['success' => false, 'message' => 'Only approved requirements can be removed.']);
                exit;
            }
        } else {
            // Check if it's approved first
            $checkReq = $pdo->prepare("
                SELECT tr.id 
                FROM teacher_requirements tr
                WHERE tr.id = ? AND tr.teacher_id = ?
                  AND (
                      SELECT status FROM documents 
                      WHERE teacher_requirement_id = tr.id 
                      ORDER BY version DESC LIMIT 1
                  ) IN ('approved_admin', 'approved_program_head')
            ");
            $checkReq->execute([$reqId, $teacherId]);

            if ($checkReq->fetch()) {
                $pdo->prepare("DELETE FROM teacher_requirements WHERE id = ? AND teacher_id = ?")->execute([$reqId, $teacherId]);
                logAudit($pdo, 'teacher_delete_requirement', "Teacher deleted requirement ID $reqId", 'teacher_requirements', $reqId);
                echo json_encode(['success' => true, 'message' => 'Requirement removed from your dashboard.']);
                exit;
            } else {
                echo json_encode(['success' => false, 'message' => 'Only approved requirements can be removed.']);
                exit;
            }
        }
    }

    exit;
}
// Use optimized functions for better performance
$progress = getTeacherProgress($pdo, $teacherId);
$requirements = getTeacherRequirementsOptimized($pdo, $teacherId);
$phRequirements = getTeacherPHRequirementsOptimized($pdo, $teacherId);

// Combine both types of requirements for display (department + PH requirements)
// Mark each with a source type for template rendering
foreach ($phRequirements as &$phReq) {
    $phReq['is_ph_requirement'] = true;
    $phReq['source'] = 'ph_document';
    $phReq['category'] = 'PH';  // Display category for PH requirements
    $phReq['document_type'] = $phReq['title'];  // Use title as document_type
    $phReq['mandatory'] = 1;
    $phReq['expiration_date'] = $phReq['deadline'] ?? null;
    // Add missing fields that template expects
    $phReq['latest_admin_comment'] = $phReq['latest_admin_comment'] ?? null;
    $phReq['latest_ph_comment'] = $phReq['latest_ph_comment'] ?? null;
    $phReq['latest_filename'] = $phReq['latest_filename'] ?? null;

    // Add template file info for PH requirements
    $phReq['template_filename'] = $phReq['ref_filename'] ?? null;
    $phReq['template_file_path'] = $phReq['ref_file_path'] ?? null;

    // Add source label for PH requirements
    $phReq['source_label'] = 'PH';
    $phReq['source_label_class'] = 'badge-info';

    // Add ph_requirement_id for viewer
    $phReq['ph_requirement_id'] = $phReq['id'];
}
unset($phReq); // Break the reference

// Prepare department requirements with source
foreach ($requirements as &$req) {
    $req['source'] = 'document';
    $req['is_ph_requirement'] = false;
    $req['template_filename'] = null;
    $req['template_file_path'] = null;

    // Add source label based on requirement_type
    if (isset($req['requirement_type']) && $req['requirement_type'] === 'program_head_requirement') {
        $req['source_label'] = 'PH';
        $req['source_label_class'] = 'badge-info';
    } else {
        $req['source_label'] = 'Admin';
        $req['source_label_class'] = 'badge-warning';
    }
}
unset($req); // Break the reference

// Merge both requirement arrays
$allRequirements = array_merge($requirements, $phRequirements);

// Separate requirements into categories for display
$completedRequirements = [];
$rejectedRequirements = [];
$pendingRequirements = [];
$notStartedRequirements = [];

foreach ($allRequirements as $req) {
    $status = $req['current_status'] ?? '';

    // Done/Completed: approved_program_head or approved_admin
    if (in_array($status, ['approved_program_head', 'approved_admin'])) {
        $completedRequirements[] = $req;
    }
    // Needs Correction/Rejected: rejected_program_head or rejected_admin
    elseif (in_array($status, ['rejected_program_head', 'rejected_admin'])) {
        $rejectedRequirements[] = $req;
    }
    // Pending Review: pending_program_head or pending_admin
    elseif (in_array($status, ['pending_program_head', 'pending_admin'])) {
        $pendingRequirements[] = $req;
    }
    // Not Started: no submission
    else {
        $notStartedRequirements[] = $req;
    }
}

// Handle upload for department requirements
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload']) && !empty($_POST['requirement_id'])) {
    $reqId = (int) $_POST['requirement_id'];
    $comment = trim($_POST['comment'] ?? '');

    // Verify requirement belongs to this teacher
    $check = $pdo->prepare("SELECT id FROM teacher_requirements WHERE id=? AND teacher_id=?");
    $check->execute([$reqId, $teacherId]);
    if (!$check->fetch()) {
        $error = 'Invalid requirement.';
    } elseif (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please select a file to upload.';
    } else {
        $result = uploadTeacherSubmission($pdo, $reqId, $teacherId, $_FILES['document_file'], $comment);
        if ($result === true) {
            $success = 'File uploaded successfully! Your document is now pending review by the Program Head.';
            $requirements = getTeacherRequirementsOptimized($pdo, $teacherId);
            $progress = getTeacherProgress($pdo, $teacherId);
        } else {
            $error = $result;
        }
    }
}

// Handle upload for PH requirements
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_ph']) && !empty($_POST['ph_requirement_id'])) {
    $phReqId = (int) $_POST['ph_requirement_id'];
    $comment = trim($_POST['comment'] ?? '');

    // Verify PH requirement belongs to this teacher
    $check = $pdo->prepare("SELECT id FROM teacher_ph_requirements WHERE id=? AND teacher_id=?");
    $check->execute([$phReqId, $teacherId]);
    if (!$check->fetch()) {
        $error = 'Invalid PH requirement.';
    } elseif (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please select a file to upload.';
    } else {
        $result = uploadTeacherPHSubmission($pdo, $phReqId, $teacherId, $_FILES['document_file'], $comment);
        if ($result === true) {
            $success = 'File uploaded successfully! Your document is now pending review by the Program Head.';
            $phRequirements = getTeacherPHRequirementsOptimized($pdo, $teacherId);
        } else {
            $error = $result;
        }
    }
}

// Refresh combined requirements array after any data changes
foreach ($phRequirements as &$phReq) {
    $phReq['is_ph_requirement'] = true;
    $phReq['category'] = 'PH';
    $phReq['document_type'] = $phReq['title'];
    $phReq['mandatory'] = 1;
    $phReq['expiration_date'] = $phReq['deadline'] ?? null;
    // Add missing fields that template expects
    $phReq['latest_admin_comment'] = $phReq['latest_admin_comment'] ?? null;
    $phReq['latest_ph_comment'] = $phReq['latest_ph_comment'] ?? null;
    $phReq['latest_filename'] = $phReq['latest_filename'] ?? null;

    // Add template file info for PH requirements
    $phReq['template_filename'] = $phReq['ref_filename'] ?? null;
    $phReq['template_file_path'] = $phReq['ref_file_path'] ?? null;

    // Add ph_requirement_id for viewer and upload
    $phReq['ph_requirement_id'] = $phReq['id'];
}
unset($phReq);
$allRequirements = array_merge($requirements, $phRequirements);

// Handle removal of approved requirement
if (isset($_GET['remove_requirement']) && is_numeric($_GET['remove_requirement'])) {
    $removeId = (int) $_GET['remove_requirement'];

    // Check if it's approved first
    $checkReq = $pdo->prepare("
        SELECT tr.id 
        FROM teacher_requirements tr
        WHERE tr.id = ? AND tr.teacher_id = ?
          AND (
              SELECT status FROM documents 
              WHERE teacher_requirement_id = tr.id 
              ORDER BY version DESC LIMIT 1
          ) = 'approved_admin'
    ");
    $checkReq->execute([$removeId, $teacherId]);

    if ($checkReq->fetch()) {
        $delete = $pdo->prepare("DELETE FROM teacher_requirements WHERE id = ? AND teacher_id = ?");
        if ($delete->execute([$removeId, $teacherId])) {
            logAudit($pdo, 'remove_approved_requirement', "Teacher removed approved requirement ID $removeId", 'teacher_requirement', $removeId);
            header("Location: teacher_dashboard.php?msg=Requirement removed from your dashboard.");
            exit;
        }
    } else {
        $error = "Only fully approved requirements can be removed.";
    }
}

if (isset($_GET['msg'])) {
    $success = $_GET['msg'];
}

$statusConfig = [
    'pending_program_head' => ['label' => 'Pending Program Head Review', 'class' => 'badge-warning', 'icon' => '⏳', 'canUpload' => false],
    'approved_program_head' => ['label' => 'Approved by Program Head ✓', 'class' => 'badge-success', 'icon' => '✅', 'canUpload' => false],
    'rejected_program_head' => ['label' => 'Needs Correction', 'class' => 'badge-danger', 'icon' => '❌', 'canUpload' => true],
    'pending_admin' => ['label' => 'Pending Admin Review', 'class' => 'badge-info', 'icon' => '📤', 'canUpload' => false],
    'rejected_admin' => ['label' => 'Needs Correction', 'class' => 'badge-danger', 'icon' => '❌', 'canUpload' => true],
    'approved_admin' => ['label' => 'Fully Approved ✓', 'class' => 'badge-success', 'icon' => '✅', 'canUpload' => false],
];

$phStatusConfig = [
    'pending_program_head' => ['label' => 'Pending Program Head Review', 'class' => 'badge-warning', 'icon' => '⏳', 'canUpload' => false],
    'approved_program_head' => ['label' => 'Approved by Program Head ✓', 'class' => 'badge-success', 'icon' => '✅', 'canUpload' => false],
    'rejected_program_head' => ['label' => 'Returned by Program Head', 'class' => 'badge-danger', 'icon' => '❌', 'canUpload' => true],
    'pending_admin' => ['label' => 'Pending Admin Review', 'class' => 'badge-info', 'icon' => '📤', 'canUpload' => false],
    'approved_admin' => ['label' => 'Fully Approved ✓', 'class' => 'badge-success', 'icon' => '✅', 'canUpload' => false],
];

// Unread notifications
$myNotifs = $pdo->prepare("SELECT * FROM in_app_notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 10");
$myNotifs->execute([$teacherId]);
$myNotifs = $myNotifs->fetchAll();
?>
<?php
$pageTitle = 'Teacher Dashboard';
ob_start();
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --primary-light: #e0e7ff;
        --success: #10b981;
        --success-light: #d1fae5;
        --warning: #f59e0b;
        --warning-light: #fef3c7;
        --danger: #ef4444;
        --danger-light: #fee2e2;
        --info: #06b6d4;
        --info-light: #cffafe;
        --gray-50: #f8fafc;
        --gray-100: #f1f5f9;
        --gray-200: #e2e8f0;
        --gray-300: #cbd5e1;
        --gray-400: #94a3b8;
        --gray-500: #64748b;
        --gray-600: #475569;
        --gray-700: #334155;
        --gray-800: #1e293b;
        --gray-900: #0f172a;
        --white: #ffffff;
        --border: #e2e8f0;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
        --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --radius-xl: 1.5rem;
        --radius-2xl: 2rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    * {
        box-sizing: border-box;
    }

    body {
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 50%, #f0f4ff 100%);
        font-family: 'Plus Jakarta Sans', sans-serif;
        color: var(--gray-800);
        font-size: 0.875rem;
        line-height: 1.5;
    }

    .dashboard-container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 0.05rem;
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    /* Animations */
    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(20px); }
        to { opacity: 1; transform: translateY(0); }
    }

    @keyframes scaleIn {
        from { opacity: 0; transform: scale(0.95); }
        to { opacity: 1; transform: scale(1); }
    }

    @keyframes shimmer {
        0% { background-position: -200% 0; }
        100% { background-position: 200% 0; }
    }

    .animate-in { animation: fadeInUp 0.5s ease forwards; }
    .animate-scale { animation: scaleIn 0.3s ease forwards; }
    .animate-delay-1 { animation-delay: 0.1s; }
    .animate-delay-2 { animation-delay: 0.2s; }
    .animate-delay-3 { animation-delay: 0.3s; }
    .animate-delay-4 { animation-delay: 0.4s; }

    /* Progress Hero - Modern Card Design */
    .progress-hero {
        background: linear-gradient(135deg, #1e293b 0%, #334155 50%, #475569 100%);
        border-radius: var(--radius-xl);
        padding: 2rem;
        color: white;
        display: flex;
        align-items: center;
        gap: 2.5rem;
        position: relative;
        overflow: hidden;
        box-shadow: var(--shadow-xl), 0 0 0 1px rgba(255,255,255,0.1);
    }

    .progress-hero::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -20%;
        width: 400px;
        height: 400px;
        background: radial-gradient(circle, rgba(99, 102, 241, 0.3) 0%, transparent 70%);
        pointer-events: none;
    }

    .progress-hero::after {
        content: '';
        position: absolute;
        bottom: -30%;
        left: 10%;
        width: 200px;
        height: 200px;
        background: radial-gradient(circle, rgba(16, 185, 129, 0.2) 0%, transparent 70%);
        pointer-events: none;
    }

    .progress-ring-container {
        position: relative;
        width: 110px;
        height: 110px;
        flex-shrink: 0;
        z-index: 1;
    }

    .progress-ring {
        transform: rotate(-90deg);
    }

    .progress-ring-bg {
        fill: none;
        stroke: rgba(255,255,255,0.15);
        stroke-width: 8;
    }

    .progress-ring-fill {
        fill: none;
        stroke: url(#progressGradient);
        stroke-width: 8;
        stroke-linecap: round;
        stroke-dasharray: 314;
        stroke-dashoffset: 314;
        transition: stroke-dashoffset 1.5s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .big-pct {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        font-size: 1.5rem;
        font-weight: 800;
        letter-spacing: -0.02em;
    }

    .progress-info {
        flex: 1;
        z-index: 1;
    }

    .progress-info h2 {
        font-size: 1.25rem;
        font-weight: 700;
        margin: 0 0 0.25rem;
        letter-spacing: -0.01em;
    }

    .hero-progress-bar {
        background: rgba(255,255,255,0.15);
        border-radius: 9999px;
        height: 8px;
        overflow: hidden;
        margin: 0.75rem 0;
    }

    .hero-progress-fill {
        background: linear-gradient(90deg, #10b981, #34d399, #6ee7b7);
        height: 100%;
        border-radius: 9999px;
        transition: width 1.5s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 0 0 10px rgba(16, 185, 129, 0.5);
    }

    .stats-summary {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 0.75rem;
        margin-top: 1rem;
    }

    .stat-item {
        background: rgba(255,255,255,0.1);
        backdrop-filter: blur(10px);
        padding: 0.75rem 0.5rem;
        border-radius: var(--radius-md);
        text-align: center;
        border: 1px solid rgba(255,255,255,0.1);
    }

    .stat-val {
        font-size: 1.25rem;
        font-weight: 700;
        display: block;
    }

    .stat-lbl {
        font-size: 0.625rem;
        opacity: 0.8;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-top: 0.125rem;
        display: block;
    }

    .next-steps {
        margin-top: 0.75rem;
        padding: 0.5rem 0.75rem;
        background: rgba(255,255,255,0.1);
        border-radius: var(--radius-sm);
        font-size: 0.8rem;
    }

    .next-steps p { margin: 0; }

    /* Modern Glass Cards */
    .card {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(20px);
        border-radius: var(--radius-xl);
        border: 1px solid rgba(226, 232, 240, 0.8);
        overflow: hidden;
        box-shadow: var(--shadow-md), 0 0 0 1px rgba(255,255,255,0.5);
        margin-bottom: 1rem;
        transition: var(--transition);
    }

    .card:hover {
        box-shadow: var(--shadow-lg), 0 0 0 1px rgba(99, 102, 241, 0.2);
    }

    .card-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--gray-100);
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .card-header h3 {
        font-size: 1rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        letter-spacing: -0.01em;
    }

    .card-header h3 svg {
        width: 20px;
        height: 20px;
        color: var(--primary);
    }

    .card-content {
        padding: 1.25rem;
    }

    .card-content.no-padding { padding: 0; }

    /* Requirement Grid - Modern Tiles */
    .req-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 1rem;
    }

    .req-card {
        background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        border-radius: var(--radius-lg);
        border: 1px solid var(--gray-200);
        padding: 1.25rem;
        transition: var(--transition);
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        position: relative;
        overflow: hidden;
    }

    .req-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 4px;
        height: 100%;
        border-radius: 4px 0 0 4px;
    }

    .req-card.approved { 
        border-left: 4px solid var(--success);
        background: linear-gradient(135deg, #ffffff 0%, #ecfdf5 100%);
    }
    .req-card.rejected { 
        border-left: 4px solid var(--danger);
        background: linear-gradient(135deg, #ffffff 0%, #fef2f2 100%);
    }
    .req-card.pending-review { 
        border-left: 4px solid var(--warning);
        background: linear-gradient(135deg, #ffffff 0%, #fffbeb 100%);
    }
    .req-card.not-started { 
        border-left: 4px solid var(--gray-300);
    }

    .req-card:hover {
        transform: translateY(-4px);
        box-shadow: var(--shadow-lg);
        border-color: var(--primary-light);
    }

    .req-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.5rem;
    }

    .req-category {
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        color: var(--gray-500);
        display: flex;
        align-items: center;
        gap: 0.375rem;
        letter-spacing: 0.03em;
    }

    .req-title {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--gray-900);
        margin-top: 0.375rem;
        line-height: 1.4;
        letter-spacing: -0.01em;
    }

    .mandatory-dot {
        display: inline-block;
        width: 8px;
        height: 8px;
        background: var(--danger);
        border-radius: 50%;
        flex-shrink: 0;
    }

    .status-indicator {
        font-size: 1.5rem;
        line-height: 1;
    }

    .badge-row {
        margin: 0.375rem 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.375rem;
    }

    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.625rem;
        border-radius: 9999px;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.02em;
    }

    .badge-success { background: var(--success-light); color: #065f46; }
    .badge-warning { background: var(--warning-light); color: #92400e; }
    .badge-danger { background: var(--danger-light); color: #991b1b; }
    .badge-info { background: var(--info-light); color: #0e7490; }
    .badge-secondary { background: var(--gray-100); color: var(--gray-600); }

    .version-info {
        font-size: 0.7rem;
        background: var(--gray-50);
        padding: 0.375rem 0.625rem;
        border-radius: var(--radius-sm);
        color: var(--gray-600);
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }

    .req-comment {
        background: var(--gray-50);
        padding: 0.75rem;
        border-radius: var(--radius-md);
        font-size: 0.8rem;
        border-left: 4px solid var(--primary);
    }

    .req-comment.rejected {
        border-left-color: var(--danger);
        background: #fef2f2;
    }

    .req-actions {
        margin-top: auto;
        padding-top: 0.75rem;
        border-top: 1px solid var(--gray-100);
        display: flex;
        gap: 0.5rem;
    }

    /* Modern Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        padding: 0.5rem 1rem;
        border-radius: var(--radius-md);
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid transparent;
        letter-spacing: 0.01em;
    }

    .btn-sm {
        padding: 0.375rem 0.75rem;
        font-size: 0.7rem;
    }

    .btn-primary {
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        color: white;
        box-shadow: 0 2px 8px rgba(99, 102, 241, 0.3);
    }

    .btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
    }

    .btn-secondary {
        background: var(--gray-100);
        color: var(--gray-700);
    }

    .btn-secondary:hover {
        background: var(--gray-200);
    }

    .btn-danger {
        background: linear-gradient(135deg, var(--danger) 0%, #dc2626 100%);
        color: white;
    }

    .btn-danger:hover {
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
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

    /* Alerts - Modern Toast Style */
    .alert {
        padding: 1rem 1.25rem;
        border-radius: var(--radius-lg);
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.9rem;
        border: 1px solid;
        margin-bottom: 1rem;
    }

    .alert-success {
        background: linear-gradient(135deg, #ecfdf5, #d1fae5);
        color: #065f46;
        border-color: #a7f3d0;
    }

    .alert-danger {
        background: linear-gradient(135deg, #fef2f2, #fee2e2);
        color: #991b1b;
        border-color: #fecaca;
    }

    .alert-info {
        background: linear-gradient(135deg, #eff6ff, #dbeafe);
        color: #1e40af;
        border-color: #bfdbfe;
    }

    .alert svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 3rem 1rem;
    }

    .empty-state-icon {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    /* Modals - Modern Design */
    .modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2000;
        background: rgba(15, 23, 42, 0.6);
        backdrop-filter: blur(8px);
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }

    .modal.show {
        display: flex;
        animation: fadeIn 0.2s ease;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    .modal-content {
        background: var(--white);
        border-radius: var(--radius-xl);
        width: 100%;
        max-width: 420px;
        box-shadow: var(--shadow-xl);
        border: 1px solid var(--gray-200);
    }

    .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--gray-100);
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

    .modal-body {
        padding: 1rem;
    }

    .close-btn {
        background: var(--gray-100);
        border: none;
        font-size: 1.25rem;
        cursor: pointer;
        color: var(--gray-600);
        transition: var(--transition);
        line-height: 1;
        width: 2rem;
        height: 2rem;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: var(--radius-md);
    }

    .close-btn:hover {
        color: var(--gray-900);
        background: var(--gray-200);
    }

    /* Form elements */
    .form-group {
        margin-bottom: 1rem;
    }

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
        border: 1px solid var(--gray-300);
        border-radius: var(--radius-md);
        font-size: 0.9rem;
        transition: var(--transition);
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
    }

    /* Deadline badges */
    .deadline-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.375rem;
        padding: 0.375rem 0.75rem;
        border-radius: var(--radius-md);
        font-size: 0.75rem;
        font-weight: 600;
    }

    .deadline-badge.overdue {
        background: var(--danger);
        color: white;
    }

    .deadline-badge.due-soon {
        background: var(--warning);
        color: white;
    }

    .deadline-badge.normal {
        background: var(--gray-100);
        color: var(--gray-700);
    }

    /* Section Count Badge */
    .section-count {
        background: var(--primary-light);
        color: var(--primary-dark);
        padding: 0.25rem 0.625rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
    }

    /* Quick Action Pills */
    .quick-actions {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 1rem;
        flex-wrap: wrap;
    }

    .quick-action {
        padding: 0.5rem 1rem;
        border-radius: 9999px;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid var(--gray-200);
        background: white;
        color: var(--gray-700);
    }

    .quick-action:hover, .quick-action.active {
        border-color: var(--primary);
        background: var(--primary);
        color: white;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .dashboard-container {
            padding: 1rem;
            gap: 1rem;
        }

        .progress-hero {
            flex-direction: column;
            padding: 1.5rem;
            gap: 1.5rem;
            text-align: center;
        }

        .progress-ring-container {
            width: 100px;
            height: 100px;
        }

        .big-pct {
            font-size: 1.25rem;
        }

        .progress-info h2 {
            font-size: 1.1rem;
        }

        .stats-summary {
            grid-template-columns: repeat(2, 1fr);
            gap: 0.5rem;
        }

        .stat-item {
            padding: 0.625rem 0.5rem;
        }

        .stat-val {
            font-size: 1.1rem;
        }

        .stat-lbl {
            font-size: 0.55rem;
        }

        .req-grid {
            grid-template-columns: 1fr;
        }

        .card-header {
            padding: 1rem 1.25rem;
        }

        .card-content {
            padding: 1rem;
        }

        .modal-content {
            margin: 0.5rem;
            max-width: calc(100vw - 1rem);
        }

        .req-card {
            padding: 1rem;
        }
    }

    /* Tab Navigation */
    .tab-nav {
        display: flex;
        gap: 0.5rem;
        padding: 0.5rem;
        background: var(--gray-100);
        border-radius: var(--radius-lg);
        margin-bottom: 1rem;
    }

    .tab-btn {
        padding: 0.625rem 1.25rem;
        border-radius: var(--radius-md);
        font-size: 0.85rem;
        font-weight: 600;
        cursor: pointer;
        transition: var(--transition);
        border: none;
        background: transparent;
        color: var(--gray-600);
    }

    .tab-btn.active {
        background: white;
        color: var(--primary);
        box-shadow: var(--shadow-sm);
    }

    .tab-btn:hover:not(.active) {
        color: var(--gray-800);
    }
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<div class="dashboard-container">
    <?php if ($error): ?>
            <div class="alert alert-danger">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                <?= sanitize($error) ?>
            </div>
    <?php endif; ?>
    <?php if ($success): ?>
            <div class="alert alert-success">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <?= sanitize($success) ?>
            </div>
    <?php endif; ?>

    <!-- Progress Hero -->
    <div class="progress-hero">
        <svg style="position:absolute;width:0;height:0;">
            <defs>
                <linearGradient id="progressGradient" x1="0%" y1="0%" x2="100%" y2="0%">
                    <stop offset="0%" stop-color="#10b981" />
                    <stop offset="100%" stop-color="#34d399" />
                </linearGradient>
            </defs>
        </svg>
        <div class="progress-ring-container">
            <svg class="progress-ring" width="110" height="110" viewBox="0 0 110 110">
                <circle class="progress-ring-bg" cx="55" cy="55" r="50"/>
                <circle class="progress-ring-fill" cx="55" cy="55" r="50" style="stroke-dashoffset: <?= 314 - (314 * $progress['percentage'] / 100) ?>"/>
            </svg>
            <span class="big-pct"><?= $progress['percentage'] ?>%</span>
        </div>
        <div class="progress-info">
            <h2>My Progress</h2>
            <p style="font-size: 0.85rem; opacity: 0.9;"><?= $progress['approved'] ?> of <?= $progress['approved'] + $progress['pending'] ?> requirements completed</p>
            <div class="hero-progress-bar">
                <div class="hero-progress-fill" style="width: <?= $progress['percentage'] ?>%"></div>
            </div>
            <div class="stats-summary">
                <div class="stat-item">
                    <span class="stat-val" style="color: #10b981;"><?= $progress['approved'] ?></span>
                    <span class="stat-lbl">Done</span>
                </div>
                <div class="stat-item">
                    <span class="stat-val" style="color: #f59e0b;"><?= $progress['submitted'] ?></span>
                    <span class="stat-lbl">Review</span>
                </div>
                <div class="stat-item">
                    <span class="stat-val" style="color: #ef4444;"><?= $progress['rejected'] ?></span>
                    <span class="stat-lbl">Fix</span>
                </div>
                <div class="stat-item">
                    <span class="stat-val" style="color: #94a3b8;"><?= $progress['pending'] ?></span>
                    <span class="stat-lbl">To Do</span>
                </div>
            </div>
            <?php if ($progress['percentage'] < 100): ?>
                    <div class="next-steps">
                        <small>Complete <?= $progress['pending'] ?> more requirement<?= $progress['pending'] != 1 ? 's' : '' ?></small>
                    </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- DONE / COMPLETED SECTION -->
    <?php if (!empty($completedRequirements)): ?>
            <div class="card">
                <div class="card-header">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        Completed (<?= count($completedRequirements) ?>)
                    </h3>
                    <span class="section-count"><?= count($completedRequirements) ?> items</span>
                </div>
                <div class="card-content">
                    <div class="req-grid">
                        <?php foreach ($completedRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Unknown', 'class' => 'badge-secondary', 'icon' => '📋', 'canUpload' => false];
                            ?>
                                <div class="req-card approved">
                                    <div class="req-header">
                                        <div>
                                            <div class="req-category">
                                                <?php if ($req['mandatory']): ?><span class="mandatory-dot" title="Mandatory"></span><?php endif; ?>
                                                <?= sanitize($req['category']) ?>
                                                <?php if (!empty($req['source_label'])): ?>
                                                        <span class="badge <?= $req['source_label_class'] ?? 'badge-secondary' ?>" style="font-size: 0.65rem; margin-left: 0.25rem;"><?= sanitize($req['source_label']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="req-title"><?= sanitize($req['document_type']) ?></div>
                                        </div>
                                        <div class="status-indicator"><?= $sc['icon'] ?></div>
                                    </div>
                                    <div class="badge-row">
                                        <span class="badge <?= $sc['class'] ?>"><?= $sc['label'] ?></span>
                                    </div>
                                    <?php if (isset($req['latest_version']) && $req['latest_version']): ?>
                                            <div class="version-info">
                                                <svg xmlns="http://www.w3.org/2000/svg" style="width:12px;height:12px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                                Version <?= $req['latest_version'] ?> | 
                                                <?= !empty($req['last_uploaded']) ? date('M j, Y', strtotime($req['last_uploaded'])) : 'N/A' ?>
                                            </div>
                                    <?php endif; ?>
                                    <!-- Template File Button for PH Requirements -->
                                    <?php if (!empty($req['template_filename'])): ?>
                                            <div class="badge-row">
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['ph_requirement_id'] ?>"
                                                    data-type="ph_requirement"
                                                    data-title="<?= sanitize($req['template_filename']) ?>"
                                                    data-filename="<?= sanitize($req['template_filename']) ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                                    Template
                                                </button>
                                            </div>
                                    <?php endif; ?>
                                    <div class="req-actions">
                                        <?php if ($req['submission_id']): ?>
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['submission_id'] ?>"
                                                    data-type="<?= $req['source'] ?>"
                                                    data-title="<?= sanitize($req['document_type']) ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                                    View
                                                </button>
                                        <?php endif; ?>
                                        <?php if (in_array($req['current_status'], ['approved_admin', 'approved_program_head'])): ?>
                                                <button class="btn btn-sm btn-danger delete-requirement-btn"
                                                    data-reqid="<?= $req['id'] ?>"
                                                    data-is-ph="<?= !empty($req['is_ph_requirement']) ? '1' : '0' ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                    Remove
                                                </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
    <?php endif; ?>

    <!-- NEEDS CORRECTION / REJECTED SECTION -->
    <?php if (!empty($rejectedRequirements)): ?>
            <div class="card">
                <div class="card-header">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                        Needs Fix (<?= count($rejectedRequirements) ?>)
                    </h3>
                    <span class="section-count"><?= count($rejectedRequirements) ?> items</span>
                </div>
                <div class="card-content">
                    <div class="req-grid">
                        <?php foreach ($rejectedRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Needs Correction', 'class' => 'badge-danger', 'icon' => '❌', 'canUpload' => true];
                            ?>
                                <div class="req-card rejected">
                                    <div class="req-header">
                                        <div>
                                            <div class="req-category">
                                                <?php if ($req['mandatory']): ?><span class="mandatory-dot" title="Mandatory"></span><?php endif; ?>
                                                <?= sanitize($req['category']) ?>
                                                <?php if (!empty($req['source_label'])): ?>
                                                        <span class="badge <?= $req['source_label_class'] ?? 'badge-secondary' ?>" style="font-size: 0.65rem; margin-left: 0.25rem;"><?= sanitize($req['source_label']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="req-title"><?= sanitize($req['document_type']) ?></div>
                                        </div>
                                        <div class="status-indicator"><?= $sc['icon'] ?></div>
                                    </div>
                                    <div class="badge-row">
                                        <span class="badge <?= $sc['class'] ?>"><?= $sc['label'] ?></span>
                                    </div>
                                    <?php if (isset($req['latest_version']) && $req['latest_version']): ?>
                                            <div class="version-info">
                                                <svg xmlns="http://www.w3.org/2000/svg" style="width:12px;height:12px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                                Version <?= $req['latest_version'] ?> | 
                                                <?= !empty($req['last_uploaded']) ? date('M j, Y', strtotime($req['last_uploaded'])) : 'N/A' ?>
                                            </div>
                                    <?php endif; ?>
                                    <!-- Template File Button for PH Requirements -->
                                    <?php if (!empty($req['template_filename'])): ?>
                                            <div class="badge-row">
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['ph_requirement_id'] ?>"
                                                    data-type="ph_requirement"
                                                    data-title="<?= sanitize($req['template_filename']) ?>"
                                                    data-filename="<?= sanitize($req['template_filename']) ?>">
                                                    📋 View Template
                                                </button>
                                            </div>
                                    <?php endif; ?>
                                    <?php if (isset($req['latest_ph_comment']) && $req['latest_ph_comment']): ?>
                                            <div class="req-comment">
                                                <div style="font-weight:700; margin-bottom:0.375rem;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;vertical-align:middle;margin-right:0.25rem;color:var(--primary);" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                    PH Review:
                                                </div>
                                                <?= sanitize($req['latest_ph_comment']) ?>
                                            </div>
                                    <?php endif; ?>
                                    <?php if (isset($req['latest_admin_comment']) && $req['latest_admin_comment']): ?>
                                            <div class="req-comment rejected">
                                                <div style="font-weight:700; margin-bottom:0.375rem;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;vertical-align:middle;margin-right:0.25rem;color:var(--danger);" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
                                                    Admin Feedback:
                                                </div>
                                                <?= sanitize($req['latest_admin_comment']) ?>
                                            </div>
                                    <?php endif; ?>
                                    <div class="req-actions">
                                        <?php if ($req['submission_id']): ?>
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['submission_id'] ?>"
                                                    data-type="<?= $req['source'] ?>"
                                                    data-title="<?= sanitize($req['document_type']) ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                                    View
                                                </button>
                                        <?php endif; ?>
                                        <button class="btn btn-sm btn-primary upload-btn"
                                            data-reqid="<?= !empty($req['is_ph_requirement']) ? ($req['ph_requirement_id'] ?? '') : $req['id'] ?>"
                                            data-is-ph="<?= !empty($req['is_ph_requirement']) ? '1' : '0' ?>"
                                            data-label="<?= sanitize($req['category'] . ' - ' . $req['document_type']) ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                                            Resubmit
                                        </button>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
    <?php endif; ?>

    <!-- PENDING REVIEW SECTION -->
    <?php if (!empty($pendingRequirements)): ?>
            <div class="card">
                <div class="card-header">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        In Review (<?= count($pendingRequirements) ?>)
                    </h3>
                    <span class="section-count"><?= count($pendingRequirements) ?> items</span>
                </div>
                <div class="card-content">
                    <div class="req-grid">
                        <?php foreach ($pendingRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Pending', 'class' => 'badge-warning', 'icon' => '⏳', 'canUpload' => false];
                            ?>
                                <div class="req-card pending-review">
                                    <div class="req-header">
                                        <div>
                                            <div class="req-category">
                                                <?php if ($req['mandatory']): ?><span class="mandatory-dot" title="Mandatory"></span><?php endif; ?>
                                                <?= sanitize($req['category']) ?>
                                                <?php if (!empty($req['source_label'])): ?>
                                                        <span class="badge <?= $req['source_label_class'] ?? 'badge-secondary' ?>" style="font-size: 0.65rem; margin-left: 0.25rem;"><?= sanitize($req['source_label']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="req-title"><?= sanitize($req['document_type']) ?></div>
                                        </div>
                                        <div class="status-indicator"><?= $sc['icon'] ?></div>
                                    </div>
                                    <div class="badge-row">
                                        <span class="badge <?= $sc['class'] ?>"><?= $sc['label'] ?></span>
                                    </div>
                                    <?php if (isset($req['latest_version']) && $req['latest_version']): ?>
                                            <div class="version-info">
                                                <svg xmlns="http://www.w3.org/2000/svg" style="width:12px;height:12px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                                Version <?= $req['latest_version'] ?> | 
                                                <?= !empty($req['last_uploaded']) ? date('M j, Y', strtotime($req['last_uploaded'])) : 'N/A' ?>
                                            </div>
                                    <?php endif; ?>
                                    <!-- Template File Button for PH Requirements -->
                                    <?php if (!empty($req['template_filename'])): ?>
                                            <div class="badge-row">
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['ph_requirement_id'] ?>"
                                                    data-type="ph_requirement"
                                                    data-title="<?= sanitize($req['template_filename']) ?>"
                                                    data-filename="<?= sanitize($req['template_filename']) ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                                    Template
                                                </button>
                                            </div>
                                    <?php endif; ?>
                                    <div class="req-actions">
                                        <?php if ($req['submission_id']): ?>
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['submission_id'] ?>"
                                                    data-type="<?= $req['source'] ?>"
                                                    data-title="<?= sanitize($req['document_type']) ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                                    View
                                                </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
    <?php endif; ?>

    <!-- NOT STARTED SECTION -->
    <?php if (!empty($notStartedRequirements)): ?>
            <div class="card">
                <div class="card-header">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
                        To Do (<?= count($notStartedRequirements) ?>)
                    </h3>
                    <span class="section-count"><?= count($notStartedRequirements) ?> items</span>
                </div>
                <div class="card-content">
                    <div class="req-grid">
                        <?php foreach ($notStartedRequirements as $req):
                            $sc = ['label' => 'Not Uploaded', 'class' => 'badge-secondary', 'icon' => '📋', 'canUpload' => true];
                            ?>
                                <div class="req-card not-started">
                                    <div class="req-header">
                                        <div>
                                            <div class="req-category">
                                                <?php if ($req['mandatory']): ?><span class="mandatory-dot" title="Mandatory"></span><?php endif; ?>
                                                <?= sanitize($req['category']) ?>
                                                <?php if (!empty($req['source_label'])): ?>
                                                        <span class="badge <?= $req['source_label_class'] ?? 'badge-secondary' ?>" style="font-size: 0.65rem; margin-left: 0.25rem;"><?= sanitize($req['source_label']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="req-title"><?= sanitize($req['document_type']) ?></div>
                                            <?php if (!empty($req['description'])): ?>
                                                    <div style="margin-top: 0.25rem; color: var(--gray-600); font-size: 0.75rem; line-height: 1.3;">
                                                        <?= sanitize($req['description']) ?>
                                                    </div>
                                            <?php endif; ?>
                                            <?php if ($req['expiration_date']): ?>
                                                    <?php
                                                    $expiryDate = strtotime($req['expiration_date']);
                                                    $today = strtotime(date('Y-m-d'));
                                                    $daysLeft = ($expiryDate - $today) / (60 * 60 * 24);
                                                    $isOverdue = $daysLeft < 0;
                                                    $isUrgent = $daysLeft >= 0 && $daysLeft <= 3;
                                                    ?>
                                                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.5rem; font-size: 0.8125rem;">
                                                        <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;<?= $isOverdue ? 'color:var(--danger);' : ($isUrgent ? 'color:var(--warning);' : 'color:var(--gray-500);') ?>" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                                        <span style="<?= $isOverdue ? 'color: var(--danger); font-weight:700;' : ($isUrgent ? 'color: var(--warning); font-weight:600;' : 'color: var(--gray-500);') ?>">
                                                            Deadline: <?= date('M j, Y', $expiryDate) ?>
                                                        </span>
                                                        <?php if ($isOverdue): ?>
                                                                <span class="badge badge-danger" style="background: var(--danger); color:white;">OVERDUE</span>
                                                        <?php elseif ($isUrgent): ?>
                                                                <span class="badge badge-warning" style="background: var(--warning); color:white;">DUE SOON</span>
                                                        <?php endif; ?>
                                                    </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="status-indicator"><?= $sc['icon'] ?></div>
                                    </div>
                                    <div class="badge-row">
                                        <span class="badge <?= $sc['class'] ?>"><?= $sc['label'] ?></span>
                                    </div>
                                    <!-- Template File Button for PH Requirements -->
                                    <?php if (!empty($req['template_filename'])): ?>
                                            <div class="badge-row">
                                                <button class="btn btn-sm btn-outline view-btn"
                                                    data-id="<?= $req['ph_requirement_id'] ?>"
                                                    data-type="ph_requirement"
                                                    data-title="<?= sanitize($req['template_filename']) ?>"
                                                    data-filename="<?= sanitize($req['template_filename']) ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                                    Template
                                                </button>
                                            </div>
                                    <?php endif; ?>
                                    <div class="req-actions">
                                        <button class="btn btn-sm btn-primary upload-btn"
                                            data-reqid="<?= !empty($req['is_ph_requirement']) ? ($req['ph_requirement_id'] ?? '') : $req['id'] ?>"
                                            data-is-ph="<?= !empty($req['is_ph_requirement']) ? '1' : '0' ?>"
                                            data-label="<?= sanitize($req['category'] . ' - ' . $req['document_type']) ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                                            Upload File
                                        </button>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
    <?php endif; ?>

    <?php if (empty($completedRequirements) && empty($rejectedRequirements) && empty($pendingRequirements) && empty($notStartedRequirements)): ?>
            <div class="card">
                <div class="card-header">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                        My Assigned Requirements
                    </h3>
                </div>
                <div class="card-content">
                    <div class="empty-state">
                        <svg xmlns="http://www.w3.org/2000/svg" style="width:64px;height:64px;color:var(--gray-300);" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                        <p style="font-size:1rem;color:var(--gray-600);margin-top:1rem;">No requirements assigned yet.</p>
                        <p style="margin-top:0.5rem; font-size:0.875rem;color:var(--gray-500);">Your PH will assign tasks to you.</p>
                    </div>
                </div>
            </div>
    <?php endif; ?>

   
    
    <!-- Upload Modal -->
    <div id="uploadModal" class="modal">
        <div class="modal-content animate-scale">
            <div class="modal-header">
                <h3>
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;margin-right:0.5rem;color:var(--primary);" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>
                    Upload Document
                </h3>
                <button class="close-btn" data-modal="uploadModal">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data" id="uploadForm">
                    <input type="hidden" name="requirement_id" id="upload_req_id">
                    <input type="hidden" name="ph_requirement_id" id="upload_ph_req_id">
                    <input type="hidden" name="is_ph_upload" id="upload_is_ph">
                    <div class="form-group">
                        <label>Requirement</label>
                        <div id="upload_req_label" style="font-weight:600; color:var(--primary); padding:0.75rem; background:var(--gray-50); border-radius:var(--radius-md);"></div>
                    </div>
                    <div class="form-group">
                        <label>File <span style="color:var(--danger)">*</span></label>
                        <input type="file" name="document_file" class="form-control"
                               accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif,.webp,.xls,.xlsx" required>
                    </div>
                    <div class="form-group">
                        <label>Comment (optional)</label>
                        <textarea name="comment" class="form-control" rows="3" placeholder="Any notes about this submission..."></textarea>
                    </div>
     
                    <div style="display:flex; gap:0.75rem; justify-content:flex-end;">
                        
                        <button type="submit" class="btn btn-primary" id="uploadBtn">
                            <svg xmlns="http://www.w3.org/2000/svg" style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>
                            Upload
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>


</div>

<script>
    // CSRF token for AJAX requests
    const csrfToken = '<?php echo getCsrfToken(); ?>';
    
    // Upload modal logic
    document.querySelectorAll('.upload-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const isPh = this.dataset.isPh === '1';
            document.getElementById('upload_req_id').value = isPh ? '' : this.dataset.reqid;
            document.getElementById('upload_ph_req_id').value = isPh ? this.dataset.reqid : '';
            document.getElementById('upload_is_ph').value = isPh ? '1' : '0';
            document.getElementById('upload_req_label').textContent = this.dataset.label;
            
            document.getElementById('uploadModal').classList.add('show');
        });
    });

    // AJAX Form submission for real-time update
    document.getElementById('uploadForm')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('uploadBtn');
        const form = this;
        btn.textContent = 'Uploading...';
        btn.disabled = true;
        
        const formData = new FormData(form);
        formData.append('ajax_upload', '1');
        
        // Debug: Log what's being sent
        console.log('Uploading with data:');
        console.log('  requirement_id:', formData.get('requirement_id'));
        console.log('  ph_requirement_id:', formData.get('ph_requirement_id'));
        console.log('  is_ph_upload:', formData.get('is_ph_upload'));
        console.log('  ajax_upload:', formData.get('ajax_upload'));
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData,
            credentials: 'include',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => {
            console.log('Response status:', response.status);
            if (!response.ok) {
                throw new Error('Server error: ' + response.status);
            }
            return response.json();
        })
        .then(data => {
            console.log('Server response:', data);
            if (data.success) {
                document.getElementById('uploadModal').classList.remove('show');
                showToast(data.message, 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                document.getElementById('uploadBtn').innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg> Upload';
                document.getElementById('uploadBtn').disabled = false;
                showToast(data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Upload error:', error);
            document.getElementById('uploadBtn').innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg> Upload';
            document.getElementById('uploadBtn').disabled = false;
            showToast('Upload failed: ' + error.message, 'error');
        });
    });

    // Delete requirement buttons (for approved submissions)
    document.addEventListener('click', function(e) {
        const deleteBtn = e.target.closest('.delete-requirement-btn');
        if (deleteBtn) {
            e.preventDefault();
            const reqId = deleteBtn.dataset.reqid;
            const isPh = deleteBtn.dataset.isPh === '1';
            
            if (!confirm('Remove this approved requirement from your dashboard?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('ajax_action', 'delete_requirement');
            formData.append('requirement_id', reqId);
            formData.append('is_ph_requirement', isPh ? '1' : '0');
            formData.append('csrf_token', csrfToken);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Find and remove the card with animation
                    const card = deleteBtn.closest('.req-card');
                    if (card) {
                        card.style.transition = 'opacity 0.3s, transform 0.3s';
                        card.style.opacity = '0';
                        card.style.transform = 'scale(0.9)';
                        setTimeout(() => {
                            card.remove();
                            // Check if section is empty and reload if needed
                            checkEmptySections();
                        }, 300);
                    }
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('An error occurred', 'error');
            });
        }
    });

    function checkEmptySections() {
        const sections = document.querySelectorAll('.card');
        sections.forEach(section => {
            const grid = section.querySelector('.req-grid');
            if (grid && grid.children.length === 0) {
                section.style.display = 'none';
            }
        });
        // If all sections are hidden, reload to show empty state
        const visibleCards = document.querySelectorAll('.card[style*="display: none"]');
        if (visibleCards.length === 0 && document.querySelectorAll('.card').length > 0) {
            // At least one card is visible, don't reload
        }
    }

    function showToast(message, type) {
        const toast = document.createElement('div');
        toast.className = 'toast toast-' + type;
        const icon = type === 'success' 
            ? '<svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>'
            : '<svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>';
        toast.innerHTML = '<span style="display:flex;align-items:center;">' + icon + '</span> <span>' + message + '</span>';
        toast.style.cssText = 'position:fixed;top:20px;right:20px;z-index:10000;padding:1rem 1.5rem;display:flex;align-items:center;gap:0.75rem;background:' + 
            (type === 'success' ? '#ecfdf5' : '#fef2f2') + ';color:' + 
            (type === 'success' ? '#059669' : '#dc2626') + 
            ';border-radius:12px;box-shadow:0 10px 40px rgba(0,0,0,0.15);font-weight:600;font-size:0.9rem;animation:slideIn 0.3s ease;border:1px solid ' +
            (type === 'success' ? '#a7f3d0' : '#fecaca');
        document.body.appendChild(toast);
        
        const style = document.createElement('style');
        style.textContent = '@keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }';
        document.head.appendChild(style);
        
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }

    // View modal logic - use global document viewer from footer.php
    document.querySelectorAll('.view-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const docId = this.dataset.id;
            const docType = this.dataset.type;
            const docTitle = this.dataset.title;
            const docFilename = this.dataset.filename || '';
            
            // Extract extension from filename for proper handling
            let extension = '';
            if (docFilename) {
                const parts = docFilename.split('.');
                extension = parts.length > 1 ? parts.pop().toLowerCase() : '';
            }
            
            // Call the global document viewer from footer.php
            if (typeof openDocumentViewer === 'function') {
                openDocumentViewer(docId, docTitle, docType, extension);
            } else {
                // Fallback: open in new window
                const previewUrl = `preview.php?id=${docId}&source=${docType}`;
                window.open(previewUrl, '_blank');
            }
        });
    });

    // Close modals
    document.querySelectorAll('.close-btn[data-modal]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById(this.dataset.modal).classList.remove('show');
        });
    });
    window.addEventListener('click', function (e) {
        if (e.target.classList.contains('modal')) {
            e.target.classList.remove('show');
        }
    });
</script>

<?php include 'includes/footer.php'; ?>
