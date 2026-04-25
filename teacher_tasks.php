<?php
define('CHED_APP', true);
require_once 'config.php';
requireTeacher();

$teacherId = (int) $_SESSION['user_id'];

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($isAjax) {
    header('Content-Type: application/json');

    $ajaxAction = $_POST['ajax_action'] ?? '';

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
                }
                echo json_encode(['success' => false, 'message' => $errorMsg]);
                exit;
            }

            $reqType = $reqData['requirement_type'] ?? 'admin_requirement';
            $result = uploadTeacherSubmission($pdo, $reqId, $teacherId, $_FILES['document_file'], $comment);
            if ($result === true) {
                $sourceLabel = $reqType === 'admin_requirement' ? 'PH' : 'PH';
                echo json_encode(['success' => true, 'message' => "File uploaded successfully! Your document is now pending review by the $sourceLabel."]);
            } else {
                echo json_encode(['success' => false, 'message' => $result]);
            }
            exit;
        }
    }

    if ($ajaxAction === 'delete_requirement') {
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

$progress = getTeacherProgress($pdo, $teacherId);
$requirements = getTeacherRequirementsOptimized($pdo, $teacherId);
$phRequirements = getTeacherPHRequirementsOptimized($pdo, $teacherId);

foreach ($phRequirements as &$phReq) {
    $phReq['is_ph_requirement'] = true;
    $phReq['source'] = 'ph_document';
    $phReq['category'] = 'PH';
    $phReq['document_type'] = $phReq['title'];
    $phReq['mandatory'] = 1;
    $phReq['expiration_date'] = $phReq['deadline'] ?? null;
    $phReq['latest_admin_comment'] = $phReq['latest_admin_comment'] ?? null;
    $phReq['latest_ph_comment'] = $phReq['latest_ph_comment'] ?? null;
    $phReq['latest_filename'] = $phReq['latest_filename'] ?? null;
    $phReq['template_filename'] = $phReq['ref_filename'] ?? null;
    $phReq['template_file_path'] = $phReq['ref_file_path'] ?? null;
    $phReq['source_label'] = 'PH';
    $phReq['source_label_class'] = 'badge-info';
    $phReq['ph_requirement_id'] = $phReq['id'];
}
unset($phReq);

foreach ($requirements as &$req) {
    $req['source'] = 'document';
    $req['is_ph_requirement'] = false;
    $req['template_filename'] = null;
    $req['template_file_path'] = null;

    if (isset($req['requirement_type']) && $req['requirement_type'] === 'program_head_requirement') {
        $req['source_label'] = 'PH';
        $req['source_label_class'] = 'badge-info';
    } else {
        $req['source_label'] = 'Admin';
        $req['source_label_class'] = 'badge-warning';
    }
}
unset($req);

$allRequirements = array_merge($requirements, $phRequirements);

$completedRequirements = [];
$rejectedRequirements = [];
$pendingRequirements = [];
$notStartedRequirements = [];

foreach ($allRequirements as $req) {
    $status = $req['current_status'] ?? '';

    if (in_array($status, ['approved_program_head', 'approved_admin'])) {
        $completedRequirements[] = $req;
    }
    elseif (in_array($status, ['rejected_program_head', 'rejected_admin'])) {
        $rejectedRequirements[] = $req;
    }
    elseif (in_array($status, ['pending_program_head', 'pending_admin'])) {
        $pendingRequirements[] = $req;
    }
    else {
        $notStartedRequirements[] = $req;
    }
}

$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload']) && !empty($_POST['requirement_id'])) {
    $reqId = (int) $_POST['requirement_id'];
    $comment = trim($_POST['comment'] ?? '');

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
            $phRequirements = getTeacherPHRequirementsOptimized($pdo, $teacherId);
        } else {
            $error = $result;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_ph']) && !empty($_POST['ph_requirement_id'])) {
    $phReqId = (int) $_POST['ph_requirement_id'];
    $comment = trim($_POST['comment'] ?? '');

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

foreach ($phRequirements as &$phReq) {
    $phReq['is_ph_requirement'] = true;
    $phReq['category'] = 'PH';
    $phReq['document_type'] = $phReq['title'];
    $phReq['mandatory'] = 1;
    $phReq['expiration_date'] = $phReq['deadline'] ?? null;
    $phReq['latest_admin_comment'] = $phReq['latest_admin_comment'] ?? null;
    $phReq['latest_ph_comment'] = $phReq['latest_ph_comment'] ?? null;
    $phReq['latest_filename'] = $phReq['latest_filename'] ?? null;
    $phReq['template_filename'] = $phReq['ref_filename'] ?? null;
    $phReq['template_file_path'] = $phReq['ref_file_path'] ?? null;
    $phReq['ph_requirement_id'] = $phReq['id'];
}
unset($phReq);
$allRequirements = array_merge($requirements, $phRequirements);

if (isset($_GET['remove_requirement']) && is_numeric($_GET['remove_requirement'])) {
    $removeId = (int) $_GET['remove_requirement'];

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
            header("Location: teacher_tasks.php?msg=Requirement removed from your dashboard.");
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

$myNotifs = $pdo->prepare("SELECT * FROM in_app_notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 10");
$myNotifs->execute([$teacherId]);
$myNotifs = $myNotifs->fetchAll();
?>
<?php
$pageTitle = 'My Tasks';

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
    --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

* { box-sizing: border-box; }

body { 
    font-family: 'Plus Jakarta Sans', sans-serif; 
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 50%, #f0f4ff 100%);
    color: var(--gray-800);
    font-size: 0.875rem;
    line-height: 1.5;
}

.dashboard-container { max-width: 1200px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.25rem; padding: 0.05rem; }

@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

@keyframes scaleIn {
    from { opacity: 0; transform: scale(0.95); }
    to { opacity: 1; transform: scale(1); }
}

.animate-in { animation: fadeInUp 0.5s ease forwards; }

.page-hero {
    background: linear-gradient(135deg, #1e293b 0%, #334155 50%, #475569 100%);
    border-radius: var(--radius-xl);
    padding: 2rem;
    color: white;
    display: flex;
    align-items: center;
    gap: 1.5rem;
    position: relative;
    overflow: hidden;
    box-shadow: var(--shadow-xl), 0 0 0 1px rgba(255,255,255,0.1);
}

.page-hero::before {
    content: '';
    position: absolute;
    top: -50%; right: -20%;
    width: 400px; height: 400px;
    background: radial-gradient(circle, rgba(99, 102, 241, 0.3) 0%, transparent 70%);
    pointer-events: none;
}

.page-hero::after {
    content: '';
    position: absolute;
    bottom: -30%; left: 10%;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.2) 0%, transparent 70%);
    pointer-events: none;
}

.page-hero-content { position: relative; z-index: 1; flex: 1; }
.page-hero h1 { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -0.01em; }
.page-hero p { margin: 0.375rem 0 0; opacity: 0.85; font-size: 0.9rem; }
.page-hero-badge {
    background: rgba(255,255,255,0.15);
    backdrop-filter: blur(10px);
    padding: 0.5rem 1rem;
    border-radius: 9999px;
    font-size: 0.85rem;
    font-weight: 700;
    border: 1px solid rgba(255,255,255,0.2);
    position: relative;
    z-index: 1;
}

.alert { 
    padding: 1rem 1.25rem; border-radius: var(--radius-lg); font-weight: 500; 
    display: flex; align-items: center; gap: 0.75rem; font-size: 0.9rem; 
    border: 1px solid; margin-bottom: 0.5rem;
}
.alert-success { background: linear-gradient(135deg, #ecfdf5, #d1fae5); color: #065f46; border-color: #a7f3d0; }
.alert-danger { background: linear-gradient(135deg, #fef2f2, #fee2e2); color: #991b1b; border-color: #fecaca; }
.alert svg { width: 20px; height: 20px; flex-shrink: 0; }

.card { 
    background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(20px);
    border-radius: var(--radius-xl); border: 1px solid rgba(226, 232, 240, 0.8);
    box-shadow: var(--shadow-md), 0 0 0 1px rgba(255,255,255,0.5);
    display: flex; flex-direction: column; overflow: hidden; transition: var(--transition);
}
.card:hover { box-shadow: var(--shadow-lg), 0 0 0 1px rgba(99, 102, 241, 0.2); }
.card-header { 
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--gray-100);
    display: flex; align-items: center; justify-content: space-between;
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
}
.card-header h3 { 
    font-size: 1rem; font-weight: 700; color: var(--gray-900); 
    display: flex; align-items: center; gap: 0.5rem; margin: 0; letter-spacing: -0.01em; 
}
.card-header h3 svg { width: 20px; height: 20px; color: var(--primary); }
.card-header-badge { 
    background: var(--primary-light); color: var(--primary-dark); 
    padding: 0.25rem 0.75rem; border-radius: 99px; 
    font-size: 0.75rem; font-weight: 700; 
}
.card-content { padding: 1.25rem; flex: 1; }
.card-content.no-padding { padding: 0 !important; }

.table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.data-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.data-table th { 
    background: var(--gray-50); padding: 1rem 1.25rem; text-align: left; 
    font-size: 0.7rem; font-weight: 700; text-transform: uppercase; 
    color: var(--gray-500); letter-spacing: 0.05em; 
    border-bottom: 1px solid var(--border); position: sticky; top: 0;
}
.data-table td { 
    padding: 1rem 1.25rem; border-bottom: 1px solid var(--gray-100); 
    vertical-align: middle; font-size: 0.875rem; color: var(--gray-700); 
}
.data-table tr:hover { background: var(--gray-50); }
.data-table tr:last-child td { border-bottom: none; }

.badge { 
    display: inline-flex; align-items: center; padding: 0.25rem 0.625rem; 
    border-radius: 99px; font-size: 0.7rem; font-weight: 600; letter-spacing: 0.02em; 
}
.badge-pending { background: var(--gray-100); color: var(--gray-600); }
.badge-pending-ph { background: var(--warning-light); color: #b45309; }
.badge-pending-admin { background: var(--info-light); color: #0e7490; }
.badge-approved { background: var(--success-light); color: #065f46; }
.badge-rejected { background: var(--danger-light); color: #991b1b; }
.badge-info { background: var(--info-light); color: #0e7490; }
.badge-warning { background: var(--warning-light); color: #92400e; }
.badge-success { background: var(--success-light); color: #065f46; }
.badge-danger { background: var(--danger-light); color: #991b1b; }
.badge-secondary { background: var(--gray-100); color: var(--gray-600); }

.btn { 
    display: inline-flex; align-items: center; justify-content: center; gap: 0.375rem; 
    padding: 0.5rem 1rem; border-radius: var(--radius-md); font-size: 0.8rem; 
    font-weight: 600; cursor: pointer; transition: var(--transition); 
    border: 1px solid transparent; text-decoration: none; letter-spacing: 0.01em;
}
.btn-sm { padding: 0.375rem 0.75rem; font-size: 0.7rem; }
.btn-primary { 
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%); 
    color: white; box-shadow: 0 2px 8px rgba(99, 102, 241, 0.3); 
}
.btn-primary:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4); }
.btn-secondary { background: var(--gray-100); color: var(--gray-700); }
.btn-secondary:hover { background: var(--gray-200); }
.btn-outline { background: transparent; border-color: var(--gray-300); color: var(--gray-700); }
.btn-outline:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }
.btn-danger { background: linear-gradient(135deg, var(--danger) 0%, #dc2626 100%); color: white; }
.btn-danger:hover { box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3); }
.btn-group { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }

.empty-state { text-align: center; padding: 3rem 1.5rem; }
.empty-state svg { width: 64px; height: 64px; color: var(--gray-300); opacity: 0.5; margin-bottom: 1rem; }
.empty-state h3 { margin: 0 0 0.5rem; color: var(--gray-700); font-weight: 600; font-size: 1.1rem; }
.empty-state p { margin: 0; color: var(--gray-500); font-size: 0.9rem; }

.modal { 
    display: none; position: fixed; inset: 0; z-index: 2000; 
    background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(8px); 
    align-items: center; justify-content: center; padding: 1rem; 
}
.modal.show { display: flex; animation: fadeIn 0.2s ease; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
.modal-content { 
    background: var(--white); border-radius: var(--radius-xl); width: 100%; 
    max-width: 480px; box-shadow: var(--shadow-xl); border: 1px solid var(--gray-200);
    animation: scaleIn 0.2s ease;
}
.modal-header { 
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--gray-100); 
    display: flex; align-items: center; justify-content: space-between; 
}
.modal-header h3 { margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--gray-900); display: flex; align-items: center; gap: 0.5rem; }
.modal-header h3 svg { width: 20px; height: 20px; color: var(--primary); }
.modal-body { padding: 1.5rem; }
.modal-footer { 
    padding: 1rem 1.5rem; border-top: 1px solid var(--gray-100); 
    display: flex; gap: 0.75rem; justify-content: flex-end; 
}
.close-btn { 
    background: var(--gray-100); border: none; font-size: 1.25rem; 
    color: var(--gray-600); cursor: pointer; line-height: 1; 
    width: 2rem; height: 2rem; display: flex; align-items: center; 
    justify-content: center; border-radius: var(--radius-md); transition: var(--transition);
}
.close-btn:hover { color: var(--gray-900); background: var(--gray-200); }

.form-group { margin-bottom: 1rem; }
.form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; font-size: 0.85rem; color: var(--gray-700); }
.form-control { 
    width: 100%; padding: 0.75rem 1rem; border: 1px solid var(--gray-300); 
    border-radius: var(--radius-md); font-family: inherit; font-size: 0.9rem; 
    transition: var(--transition); background: var(--white); 
}
.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15); }

.req-doc-type { font-weight: 600; color: var(--gray-900); }
.req-category { font-size: 0.7rem; color: var(--gray-500); text-transform: uppercase; letter-spacing: 0.03em; font-weight: 600; }

@media (max-width: 768px) {
    .dashboard-container { padding: 0.05rem; gap: 1rem; }
    .page-hero { flex-direction: column; text-align: center; padding: 1.5rem; gap: 1rem; }
    .page-hero-badge { margin-left: 0; }
    .data-table th, .data-table td { padding: 0.75rem; font-size: 0.8125rem; }
    .btn-group { flex-direction: column; align-items: stretch; }
    .btn-group .btn { width: 100%; justify-content: center; }
}
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<div class="dashboard-container">
    <?php if ($error): ?><div class="alert alert-danger"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg><?= sanitize($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg><?= sanitize($success) ?></div><?php endif; ?>



    <!-- PENDING TASKS SECTION (Awaiting PH or Admin Review) -->
    <?php if (!empty($pendingRequirements)): ?>
    <div class="card">
        <div class="card-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Pending Tasks (<?= count($pendingRequirements) ?>)
            </h3>
            <span class="section-count"><?= count($pendingRequirements) ?> items</span>
        </div>
        <div class="card-content">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Document Type</th>
                            <th>Source</th>
                            <th>Mandatory</th>
                            <th>Deadline</th>
                            <th>Version</th>
                            <th>Last Upload</th>
                            <th>Status</th>
                            <th>Feedback</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Unknown', 'class' => 'badge-secondary', 'canUpload' => false];
                            ['label' => $label, 'class' => $cls, 'canUpload' => $canUpload] = $sc;
                        ?>
                        <tr>
                            <td><span class="req-category"><?= sanitize($req['category']) ?></span></td>
                            <td><span class="req-doc-type"><?= sanitize($req['document_type']) ?></span></td>
                            <td><?= !empty($req['source_label']) ? '<span class="badge ' . $req['source_label_class'] . '">' . sanitize($req['source_label']) . '</span>' : '—' ?></td>
                            <td><?= $req['mandatory'] ? '<span class="badge badge-rejected">Required</span>' : '<span class="badge badge-pending">Optional</span>' ?></td>
                            <td><?= $req['expiration_date'] ? date('M j, Y', strtotime($req['expiration_date'])) : '—' ?></td>
                            <td><?= $req['latest_version'] ? 'v' . $req['latest_version'] : '—' ?></td>
                            <td><?= $req['last_uploaded'] ? date('M j, Y', strtotime($req['last_uploaded'])) : '—' ?></td>
                            <td><span class="badge <?= $cls ?>"><?= $label ?></span></td>
                            <td><?= ($req['latest_ph_comment'] || $req['latest_admin_comment']) ? '<button class="btn btn-sm btn-outline comment-btn" data-ph="' . sanitize($req['latest_ph_comment'] ?? '') . '" data-admin="' . sanitize($req['latest_admin_comment'] ?? '') . '">View</button>' : '—' ?></td>
                            <td>
                                <div class="btn-group">
                                    <?php if (!empty($req['ref_filename'])): ?>
                                        <button class="btn btn-sm btn-outline view-btn" data-id="<?= $req['ph_requirement_id'] ?? $req['id'] ?>" data-type="ph_requirement" data-title="<?= sanitize($req['ref_filename']) ?>" data-filename="<?= sanitize($req['ref_filename']) ?>">Template</button>
                                    <?php endif; ?>
                                    <?php if ($req['submission_id']): ?>
                                        <button class="btn btn-sm btn-secondary view-btn" data-id="<?= $req['submission_id'] ?>" data-type="<?= $req['source'] ?? 'document' ?>" data-title="<?= sanitize($req['document_type']) ?>">View</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- NEEDS FIX SECTION (Rejected/Correction Needed) -->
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
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Document Type</th>
                            <th>Source</th>
                            <th>Mandatory</th>
                            <th>Deadline</th>
                            <th>Version</th>
                            <th>Last Upload</th>
                            <th>Status</th>
                            <th>Feedback</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rejectedRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Needs Correction', 'class' => 'badge-danger', 'canUpload' => true];
                            ['label' => $label, 'class' => $cls, 'canUpload' => $canUpload] = $sc;
                        ?>
                        <tr>
                            <td><span class="req-category"><?= sanitize($req['category']) ?></span></td>
                            <td><span class="req-doc-type"><?= sanitize($req['document_type']) ?></span></td>
                            <td><?= !empty($req['source_label']) ? '<span class="badge ' . $req['source_label_class'] . '">' . sanitize($req['source_label']) . '</span>' : '—' ?></td>
                            <td><?= $req['mandatory'] ? '<span class="badge badge-rejected">Required</span>' : '<span class="badge badge-pending">Optional</span>' ?></td>
                            <td><?= $req['expiration_date'] ? date('M j, Y', strtotime($req['expiration_date'])) : '—' ?></td>
                            <td><?= $req['latest_version'] ? 'v' . $req['latest_version'] : '—' ?></td>
                            <td><?= $req['last_uploaded'] ? date('M j, Y', strtotime($req['last_uploaded'])) : '—' ?></td>
                            <td><span class="badge <?= $cls ?>"><?= $label ?></span></td>
                            <td>
                                <?php if ($req['latest_ph_comment'] || $req['latest_admin_comment']): ?>
                                    <button class="btn btn-sm btn-outline comment-btn" 
                                        data-ph="<?= sanitize($req['latest_ph_comment'] ?? '') ?>"
                                        data-admin="<?= sanitize($req['latest_admin_comment'] ?? '') ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                                        View
                                    </button>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <?php if (!empty($req['ref_filename'])): ?>
                                        <button class="btn btn-sm btn-outline view-btn" data-id="<?= $req['ph_requirement_id'] ?? $req['id'] ?>" data-type="ph_requirement" data-title="<?= sanitize($req['ref_filename']) ?>" data-filename="<?= sanitize($req['ref_filename']) ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                            Template
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($req['submission_id']): ?>
                                        <button class="btn btn-sm btn-secondary view-btn" data-id="<?= $req['submission_id'] ?>" data-type="<?= $req['source'] ?? 'document' ?>" data-title="<?= sanitize($req['document_type']) ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                            View
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canUpload): ?>
                                        <button class="btn btn-sm btn-primary upload-btn" data-reqid="<?= $req['id'] ?>" data-label="<?= sanitize($req['category'] . ' - ' . $req['document_type']) ?>" data-is-ph="<?= isset($req['is_ph_requirement']) ? '1' : '0' ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                                            Resubmit
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- COMPLETED SECTION -->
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
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Document Type</th>
                            <th>Source</th>
                            <th>Mandatory</th>
                            <th>Deadline</th>
                            <th>Version</th>
                            <th>Last Upload</th>
                            <th>Status</th>
                            <th>Feedback</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($completedRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Approved', 'class' => 'badge-success', 'canUpload' => false];
                            ['label' => $label, 'class' => $cls, 'canUpload' => $canUpload] = $sc;
                        ?>
                        <tr>
                            <td><span class="req-category"><?= sanitize($req['category']) ?></span></td>
                            <td><span class="req-doc-type"><?= sanitize($req['document_type']) ?></span></td>
                            <td><?= !empty($req['source_label']) ? '<span class="badge ' . $req['source_label_class'] . '">' . sanitize($req['source_label']) . '</span>' : '—' ?></td>
                            <td><?= $req['mandatory'] ? '<span class="badge badge-rejected">Required</span>' : '<span class="badge badge-pending">Optional</span>' ?></td>
                            <td><?= $req['expiration_date'] ? date('M j, Y', strtotime($req['expiration_date'])) : '—' ?></td>
                            <td><?= $req['latest_version'] ? 'v' . $req['latest_version'] : '—' ?></td>
                            <td><?= $req['last_uploaded'] ? date('M j, Y', strtotime($req['last_uploaded'])) : '—' ?></td>
                            <td><span class="badge <?= $cls ?>"><?= $label ?></span></td>
                            <td><?= ($req['latest_ph_comment'] || $req['latest_admin_comment']) ? '<button class="btn btn-sm btn-outline comment-btn" data-ph="' . sanitize($req['latest_ph_comment'] ?? '') . '" data-admin="' . sanitize($req['latest_admin_comment'] ?? '') . '">View</button>' : '—' ?></td>
                            <td>
                                <div class="btn-group">
                                    <?php if (!empty($req['ref_filename'])): ?>
                                        <button class="btn btn-sm btn-outline view-btn" data-id="<?= $req['ph_requirement_id'] ?? $req['id'] ?>" data-type="ph_requirement" data-title="<?= sanitize($req['ref_filename']) ?>" data-filename="<?= sanitize($req['ref_filename']) ?>">Template</button>
                                    <?php endif; ?>
                                    <?php if ($req['submission_id']): ?>
                                        <button class="btn btn-sm btn-secondary view-btn" data-id="<?= $req['submission_id'] ?>" data-type="<?= $req['source'] ?? 'document' ?>" data-title="<?= sanitize($req['document_type']) ?>">View</button>
                                    <?php endif; ?>
                                    <?php if (in_array($req['current_status'], ['approved_admin', 'approved_program_head'])): ?>
                                        <a href="?remove_requirement=<?= $req['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this approved requirement from your list?')">Remove</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- NOT STARTED SECTION -->
    <?php if (!empty($notStartedRequirements)): ?>
    <div class="card">
        <div class="card-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                Not Started (<?= count($notStartedRequirements) ?>)
            </h3>
            <span class="section-count"><?= count($notStartedRequirements) ?> items</span>
        </div>
        <div class="card-content">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Document Type</th>
                            <th>Source</th>
                            <th>Mandatory</th>
                            <th>Deadline</th>
                            <th>Version</th>
                            <th>Last Upload</th>
                            <th>Status</th>
                            <th>Feedback</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notStartedRequirements as $req):
                            $sc = $statusConfig[$req['current_status']] ?? ['label' => 'Not Started', 'class' => 'badge-secondary', 'canUpload' => true];
                            ['label' => $label, 'class' => $cls, 'canUpload' => $canUpload] = $sc;
                        ?>
                        <tr>
                            <td><span class="req-category"><?= sanitize($req['category']) ?></span></td>
                            <td><span class="req-doc-type"><?= sanitize($req['document_type']) ?></span></td>
                            <td><?= !empty($req['source_label']) ? '<span class="badge ' . $req['source_label_class'] . '">' . sanitize($req['source_label']) . '</span>' : '—' ?></td>
                            <td><?= $req['mandatory'] ? '<span class="badge badge-rejected">Required</span>' : '<span class="badge badge-pending">Optional</span>' ?></td>
                            <td><?= $req['expiration_date'] ? date('M j, Y', strtotime($req['expiration_date'])) : '—' ?></td>
                            <td><?= $req['latest_version'] ? 'v' . $req['latest_version'] : '—' ?></td>
                            <td><?= $req['last_uploaded'] ? date('M j, Y', strtotime($req['last_uploaded'])) : '—' ?></td>
                            <td><span class="badge <?= $cls ?>"><?= $label ?></span></td>
                            <td>—</td>
                            <td>
                                <div class="btn-group">
                                    <?php if (!empty($req['ref_filename'])): ?>
                                        <button class="btn btn-sm btn-outline view-btn" data-id="<?= $req['ph_requirement_id'] ?? $req['id'] ?>" data-type="ph_requirement" data-title="<?= sanitize($req['ref_filename']) ?>" data-filename="<?= sanitize($req['ref_filename']) ?>">Template</button>
                                    <?php endif; ?>
                                    <?php if ($canUpload): ?>
                                        <button class="btn btn-sm btn-primary upload-btn" data-reqid="<?= $req['id'] ?>" data-label="<?= sanitize($req['category'] . ' - ' . $req['document_type']) ?>" data-is-ph="<?= isset($req['is_ph_requirement']) ? '1' : '0' ?>">Upload</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- EMPTY STATE -->
    <?php if (empty($completedRequirements) && empty($rejectedRequirements) && empty($pendingRequirements) && empty($notStartedRequirements)): ?>
    <div class="card">
        <div class="card-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
                My Tasks
            </h3>
        </div>
        <div class="card-content">
            <div class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                <h3>No Tasks Assigned</h3>
                <p>You don't have any requirements assigned yet.</p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Upload Modal -->
    <div id="uploadModal" class="modal">
        <div class="modal-content">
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
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="requirement_id" id="upload_req_id">
                    <input type="hidden" name="is_ph_requirement" id="upload_is_ph" value="0">
                    <input type="hidden" name="upload" value="1">
                    <div class="form-group">
                        <label>Requirement</label>
                        <div id="upload_req_label" style="font-weight:600; color:var(--primary); padding:0.75rem; background:var(--gray-50); border-radius:var(--radius-md);"></div>
                    </div>
                    <div class="form-group">
                        <label>File (PDF, DOC/DOCX, JPG/PNG/GIF, XLS/XLSX – max 100MB) *</label>
                        <input type="file" name="document_file" class="form-control"
                               accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif,.webp,.xls,.xlsx" required>
                    </div>
                    <div class="form-group">
                        <label>Comment (optional)</label>
                        <textarea name="comment" class="form-control" rows="3" placeholder="Notes about this submission..."></textarea>
                    </div>
                    <div style="display:flex; gap:0.75rem; justify-content:flex-end;">
                        <button type="button" class="btn btn-secondary close-btn" data-modal="uploadModal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <svg xmlns="http://www.w3.org/2000/svg" style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>
                            Upload
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Comments Modal -->
    <div id="commentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;margin-right:0.5rem;color:var(--primary);" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                    Review Feedback
                </h3>
                <button class="close-btn" data-modal="commentModal">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>PH Feedback</label>
                    <p id="phComment" style="background:var(--gray-50); border-radius:8px; padding:0.875rem; min-height:50px; font-size:0.875rem; border-left:4px solid var(--primary); color:var(--gray-700);">—</p>
                </div>
                <div class="form-group" id="adminCommentGroup">
                    <label>Admin Feedback</label>
                    <p id="adminComment" style="background:var(--gray-50); border-radius:8px; padding:0.875rem; min-height:50px; font-size:0.875rem; border-left:4px solid var(--danger); color:var(--gray-700);">—</p>
                </div>
            </div>
        </div>
    </div>

<?php
$extraScripts = "
<script>
    document.querySelectorAll('.upload-btn').forEach(b => {
        b.addEventListener('click', function () {
            document.getElementById('upload_req_id').value = this.dataset.reqid;
            document.getElementById('upload_is_ph').value = this.dataset.isPh || '0';
            document.getElementById('upload_req_label').textContent = this.dataset.label;
            document.getElementById('uploadModal').classList.add('show');
        });
    });

    document.querySelectorAll('.comment-btn').forEach(b => {
        b.addEventListener('click', function () {
            const ph = this.dataset.ph;
            const admin = this.dataset.admin;
            document.getElementById('phComment').textContent = ph || '—';
            document.getElementById('adminComment').textContent = admin || '—';
            document.getElementById('adminCommentGroup').style.display = admin ? 'block' : 'none';
            document.getElementById('commentModal').classList.add('show');
        });
    });

    document.querySelectorAll('.close-btn[data-modal]').forEach(b => {
        b.addEventListener('click', function () {
            document.getElementById(this.dataset.modal).classList.remove('show');
        });
    });

    window.addEventListener('click', e => {
        if (e.target.classList.contains('modal') && e.target.id !== 'docViewerModal') {
            e.target.classList.remove('show');
        }
    });
</script>
";
include 'includes/footer.php';
?>
