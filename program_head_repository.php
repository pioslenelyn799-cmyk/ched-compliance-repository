<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

// Run migrations for ph_documents table if needed
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `admin_comment` text DEFAULT NULL");
} catch (Exception $e) { }
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_by_admin` int(11) DEFAULT NULL");
} catch (Exception $e) { }
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_at_admin` timestamp NULL DEFAULT NULL");
} catch (Exception $e) { }
try {
    $pdo->exec("ALTER TABLE `ph_documents` MODIFY COLUMN `status` enum('pending_program_head','approved_program_head','rejected_program_head','pending_admin','approved_admin','rejected_admin') NOT NULL DEFAULT 'pending_program_head'");
} catch (Exception $e) { }

$deptId = (int) $_SESSION['department_id'];
$phId   = (int) $_SESSION['user_id'];
$error   = '';
$success = '';

// ========== DOWNLOAD HANDLERS ==========
// Download single file
if (isset($_GET['action']) && $_GET['action'] === 'download' && isset($_GET['repo_id'])) {
    $repoId = (int)$_GET['repo_id'];
    // Verify repo belongs to current PH
    $stmt = $pdo->prepare("SELECT * FROM ph_repository WHERE id = ? AND program_head_id = ? AND department_id = ?");
    $stmt->execute([$repoId, $phId, $deptId]);
    $repo = $stmt->fetch();
    if (!$repo) {
        die('Access denied.');
    }
    $filePath = null;
    if (!empty($repo['ph_requirement_id'])) {
        $reqStmt = $pdo->prepare("SELECT file_path FROM ph_requirements WHERE id = ?");
        $reqStmt->execute([$repo['ph_requirement_id']]);
        $req = $reqStmt->fetch();
        if ($req && !empty($req['file_path'])) {
            $filePath = UPLOAD_PATH . $req['file_path'];
        }
    } elseif (!empty($repo['ph_document_id'])) {
        $docStmt = $pdo->prepare("SELECT file_path FROM ph_documents WHERE id = ?");
        $docStmt->execute([$repo['ph_document_id']]);
        $doc = $docStmt->fetch();
        if ($doc && !empty($doc['file_path'])) {
            $filePath = UPLOAD_PATH . $doc['file_path'];
        }
    }
    if (!$filePath || !file_exists($filePath)) {
        die('File not found.');
    }
    // Serve file
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
    header('Content-Length: ' . filesize($filePath));
    readfile($filePath);
    exit;
}

// Download all as ZIP
if (isset($_GET['action']) && $_GET['action'] === 'download_all') {
    if (!class_exists('ZipArchive')) {
        die('ZIP extension not available on server.');
    }
    $stmt = $pdo->prepare("SELECT * FROM ph_repository WHERE program_head_id = ? AND department_id = ?");
    $stmt->execute([$phId, $deptId]);
    $items = $stmt->fetchAll();
    if (empty($items)) {
        die('No files to download.');
    }
    $zip = new ZipArchive();
    $tmpFile = tempnam(sys_get_temp_dir(), 'ph_repo_') . '.zip';
    if ($zip->open($tmpFile, ZipArchive::CREATE) !== true) {
        die('Could not create zip file.');
    }
    foreach ($items as $item) {
        $filePath = null;
        $displayName = null;
        if (!empty($item['ph_requirement_id'])) {
            $reqStmt = $pdo->prepare("SELECT file_path, title FROM ph_requirements WHERE id = ?");
            $reqStmt->execute([$item['ph_requirement_id']]);
            $req = $reqStmt->fetch();
            if ($req && !empty($req['file_path'])) {
                $filePath = UPLOAD_PATH . $req['file_path'];
                $displayName = $req['title'] . '_' . basename($req['file_path']);
            }
        } elseif (!empty($item['ph_document_id'])) {
            $docStmt = $pdo->prepare("SELECT file_path, title FROM ph_documents WHERE id = ?");
            $docStmt->execute([$item['ph_document_id']]);
            $doc = $docStmt->fetch();
            if ($doc && !empty($doc['file_path'])) {
                $filePath = UPLOAD_PATH . $doc['file_path'];
                $displayName = $doc['title'] . '_' . basename($doc['file_path']);
            }
        }
        if ($filePath && file_exists($filePath)) {
            $zip->addFile($filePath, $displayName);
        }
    }
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="repository_documents.zip"');
    header('Content-Length: ' . filesize($tmpFile));
    readfile($tmpFile);
    unlink($tmpFile);
    exit;
}

// ========== POST HANDLERS (Forward & Delete) ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Forward to Admin
    if ($action === 'forward_to_admin') {
        $repoId = (int) ($_POST['repo_id'] ?? 0);
        if (!$repoId) {
            $error = 'Invalid repository entry.';
        } else {
            $repo = $pdo->prepare("SELECT * FROM ph_repository WHERE id = ? AND program_head_id = ? AND department_id = ?");
            $repo->execute([$repoId, $phId, $deptId]);
            $repoItem = $repo->fetch();
            if (!$repoItem) {
                $error = 'Entry not found or access denied.';
            } elseif ($repoItem['forwarded_to_admin']) {
                $error = 'This document has already been forwarded to Admin.';
            } else {
                $pdo->prepare("UPDATE ph_repository SET forwarded_to_admin = 1, forwarded_at = NOW() WHERE id = ?")->execute([$repoId]);
                if (!empty($repoItem['ph_document_id'])) {
                    $pdo->prepare("UPDATE ph_documents SET status = 'pending_admin' WHERE id = ?")->execute([$repoItem['ph_document_id']]);
                }
                $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
                foreach ($admins as $admin) {
                    createNotification($pdo, $admin['id'], 'Document Forwarded by Program Head', "Program Head forwarded a document to Admin for review: \"{$repoItem['title']}\"", 'info', null);
                }
                try {
                    require_once 'send_email.php';
                    $adminEmails = getAdminEmails($pdo);
                    foreach ($adminEmails as $adminEmail) {
                        sendEmail($adminEmail, 'Document Forwarded by Program Head', "Program Head forwarded a document for Admin review: \"{$repoItem['title']}\"");
                    }
                } catch (Exception $e) {}
                logAudit($pdo, 'forward_to_admin', "Forwarded repository entry #{$repoId}: {$repoItem['title']}", 'ph_repository', $repoId);
                $success = "\"" . htmlspecialchars($repoItem['title']) . "\" has been forwarded to Admin.";
            }
        }
    }

    // Delete from Repository (AJAX & normal)
    if ($action === 'delete_repo') {
        $repoId = (int) ($_POST['repo_id'] ?? 0);
        $isAjax = !empty($_POST['ajax']);

        $repo = $pdo->prepare("SELECT * FROM ph_repository WHERE id = ? AND program_head_id = ? AND department_id = ?");
        $repo->execute([$repoId, $phId, $deptId]);
        $repoItem = $repo->fetch();

        if ($repoItem) {
            $filePath = null;
            if (!empty($repoItem['ph_requirement_id'])) {
                $reqStmt = $pdo->prepare("SELECT file_path FROM ph_requirements WHERE id = ?");
                $reqStmt->execute([$repoItem['ph_requirement_id']]);
                $phReq = $reqStmt->fetch();
                if ($phReq && !empty($phReq['file_path'])) {
                    $filePath = UPLOAD_PATH . $phReq['file_path'];
                }
            } elseif (!empty($repoItem['ph_document_id'])) {
                $docStmt = $pdo->prepare("SELECT file_path FROM ph_documents WHERE id = ?");
                $docStmt->execute([$repoItem['ph_document_id']]);
                $phDoc = $docStmt->fetch();
                if ($phDoc && !empty($phDoc['file_path'])) {
                    $filePath = UPLOAD_PATH . $phDoc['file_path'];
                }
            }
            if ($filePath && file_exists($filePath)) {
                @unlink($filePath);
            }
            $pdo->prepare("DELETE FROM ph_repository WHERE id = ?")->execute([$repoId]);
            logAudit($pdo, 'delete_ph_repository', "Removed repository entry #{$repoId}", 'ph_repository', $repoId);

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'Document removed from repository.']);
                exit;
            }
            $success = 'Document removed from repository.';
        } else {
            $error = 'Cannot remove: entry not found or access denied.';
            if ($isAjax) {
                header('Content-Type: application/json');
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $error]);
                exit;
            }
        }
    }
}

// ========== FETCH REPOSITORY ITEMS ==========
$allRepo = $pdo->prepare("
    SELECT pr.*,
           phr.title     AS ph_req_title,
           phr.description AS ph_req_desc,
           phr.file_path AS ph_req_file_path,
           phr.filename AS ph_req_filename,
           pd.file_path   AS doc_file_path,
           pd.filename    AS doc_filename,
           pd.status      AS doc_status,
           pd.id          AS pd_id,
           pd.upload_date AS teacher_upload_date,
           CASE
               WHEN pr.ph_requirement_id IS NOT NULL THEN 'ph_created'
               WHEN pr.ph_document_id IS NOT NULL THEN 'teacher_submission'
           END AS doc_source
    FROM ph_repository pr
    LEFT JOIN ph_requirements phr ON pr.ph_requirement_id = phr.id
    LEFT JOIN ph_documents pd ON pr.ph_document_id = pd.id
    WHERE pr.department_id = ? AND pr.program_head_id = ?
    ORDER BY pr.created_at DESC
");
$allRepo->execute([$deptId, $phId]);
$repoItems = $allRepo->fetchAll();

// Filter out repository items with missing files
$repoItems = array_values(array_filter($repoItems, function($item) {
    $filePath = null;
    if (!empty($item['ph_requirement_id']) && !empty($item['ph_req_file_path'])) {
        $filePath = $item['ph_req_file_path'];
    } elseif (!empty($item['ph_document_id']) && !empty($item['doc_file_path'])) {
        $filePath = $item['doc_file_path'];
    }
    
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

// Get department name for folder header
$deptStmt = $pdo->prepare("SELECT department_name FROM departments WHERE id = ?");
$deptStmt->execute([$deptId]);
$deptName = $deptStmt->fetchColumn();

$pageTitle = 'My Document Repository';

ob_start();
?>
<style>
.dashboard-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 1rem;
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
    animation: slideIn 0.3s ease;
}
@keyframes slideIn {
    from { transform: translateX(20px); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}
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
.alert svg { width: 18px; height: 18px; flex-shrink: 0; }

.repo-header {
    background: var(--white);
    border-radius: 16px;
    padding: 1.5rem;
    border: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.repo-header h1 {
    margin: 0;
    font-size: 1.4rem;
    font-weight: 700;
    color: var(--gray-900);
    display: flex;
    align-items: center;
    gap: 0.6rem;
}
.repo-header h1 svg { width: 26px; height: 26px; color: var(--primary); }
.repo-header p {
    margin: 0.25rem 0 0 2.5rem;
    color: var(--text-muted);
    font-size: 0.9rem;
}
.repo-header .search-input {
    padding: 0.65rem 1rem;
    border: 1.5px solid var(--gray-200);
    border-radius: 10px;
    width: 250px;
    font-size: 0.85rem;
    transition: all 0.2s;
    background: var(--gray-50);
}
.repo-header .search-input:focus {
    outline: none;
    border-color: var(--primary);
    background: var(--white);
    box-shadow: 0 0 0 4px rgba(25, 123, 101, 0.1);
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 0.55rem 1rem;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.8rem;
    cursor: pointer;
    border: 1px solid transparent;
    text-decoration: none;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}
.btn svg { width: 15px; height: 15px; }
.btn-sm {
    padding: 0.4rem 0.75rem;
    font-size: 0.75rem;
    border-radius: 8px;
}
.btn-primary {
    background: linear-gradient(135deg, #197B65 0%, #229c76 100%);
    color: #fff;
    box-shadow: 0 2px 4px rgba(25, 123, 101, 0.2);
}
.btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(25, 123, 101, 0.3);
}
.btn-outline {
    background: var(--white);
    border-color: var(--gray-200);
    color: var(--gray-700);
}
.btn-outline:hover {
    background: var(--gray-50);
    border-color: var(--gray-300);
}
.btn-sm.btn-outline { padding: 0.35rem 0.6rem; }
.btn-success {
    background: linear-gradient(135deg, #059669 0%, #10b981 100%);
    color: white;
    box-shadow: 0 1px 2px rgba(5, 150, 105, 0.2);
}
.btn-success:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
}
.btn-danger-outline {
    background: transparent;
    border: 1px solid #fca5a5;
    color: #dc2626;
}
.btn-danger-outline:hover {
    background: #fef2f2;
}

.badge {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.6rem;
    border-radius: 8px;
    font-size: 0.65rem;
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    color: #64748b;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
.badge-forwarded {
    background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
    color: #059669;
    border: 1px solid #a7f3d0;
}
.badge-ph-created {
    background: linear-gradient(135deg, #faf5ff 0%, #f3e8ff 100%);
    color: #7c3aed;
    border: 1px solid #e9d5ff;
}
.badge-teacher {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    color: #15803d;
    border: 1px solid #bbf7d0;
}

.folder-stack {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}
.folder-card {
    background: var(--white);
    border-radius: 14px;
    border: 1px solid var(--border);
    transition: all 0.2s ease;
    overflow: hidden;
}
.folder-card:hover {
    border-color: var(--primary);
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}
.folder-header {
    padding: 1.25rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.folder-info {
    display: flex;
    align-items: center;
    gap: 1rem;
    flex: 1;
}
.folder-info svg { width: 28px; height: 28px; color: #f59e0b; }
.folder-actions {
    display: flex;
    gap: 0.5rem;
    align-items: center;
}
.file-list {
    display: none;
    padding: 0 1.25rem 1.25rem 1.25rem;
    border-top: 1px solid var(--gray-100);
    background: #fafbfc;
}
.file-list.active {
    display: block;
}
.file-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.85rem 0;
    border-bottom: 1px solid var(--gray-100);
    transition: all 0.15s ease;
}
.file-row:hover {
    background: linear-gradient(to right, #f8fafc, #f0f9ff);
    margin: 0 -1.25rem;
    padding: 0.85rem 1.25rem;
}
.file-row:last-child {
    border-bottom: none;
}
.file-info {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    flex: 1;
    min-width: 0;
}
.file-info svg { width: 20px; height: 20px; color: var(--primary); flex-shrink: 0; }
.file-title {
    font-weight: 600;
    font-size: 0.9rem;
    color: var(--gray-900);
}
.file-meta {
    font-size: 0.75rem;
    color: var(--text-muted);
    margin-top: 0.15rem;
}
.file-actions {
    display: flex;
    gap: 0.4rem;
    flex-shrink: 0;
}
.chevron {
    cursor: pointer;
    padding: 6px;
    transition: transform 0.25s ease;
    color: var(--text-muted);
}
.chevron svg { width: 16px; height: 16px; }
.chevron.rotated {
    transform: rotate(180deg);
}
.empty-state {
    text-align: center;
    padding: 4rem 1.5rem;
    color: var(--text-muted);
    background: var(--white);
    border-radius: 16px;
    border: 1px solid var(--border);
}
.empty-state svg { width: 56px; height: 56px; margin-bottom: 1rem; opacity: 0.4; color: var(--text-muted); }
.empty-state p { font-size: 1rem; }
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<div class="dashboard-container">

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <div class="repo-header">
        <div>
            <h1>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                My Document Repository
            </h1>
            <p>Manage and download your department's compliance files.</p>
        </div>
        <div style="display: flex; gap: 1rem; align-items: center;">
            <input type="text" id="repoSearch" placeholder="Search folders or files..." class="search-input">
            <?php if (!empty($repoItems)): ?>
                <a href="?action=download_all" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Download Full Archive
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="folder-stack" id="repoContent">
        <?php if (empty($repoItems)): ?>
            <div class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                <p>No documents in your repository yet.</p>
            </div>
        <?php else: ?>
            <div class="folder-card" data-name="<?= strtolower(htmlspecialchars($deptName)) ?>">
                <div class="folder-header">
                    <div class="folder-info" onclick="toggleFolder(this)">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                        <div>
                            <strong><?= htmlspecialchars($deptName) ?></strong>
                            <span class="badge"><?= count($repoItems) ?> Files</span>
                        </div>
                    </div>
                    <div class="folder-actions">
                        <?php if (count($repoItems) > 0): ?>
                            <a href="?action=download_all" class="btn btn-outline btn-sm" title="Download this folder as ZIP">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="2" ry="2"/><line x1="10" y1="8" x2="10" y2="16"/><line x1="14" y1="8" x2="14" y2="16"/><line x1="6" y1="12" x2="18" y2="12"/></svg>
                                ZIP
                            </a>
                        <?php endif; ?>
                        <span class="chevron" onclick="toggleFolder(this.parentElement.previousElementSibling)">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </span>
                    </div>
                </div>
                <div class="file-list">
                    <?php foreach ($repoItems as $item):
                        $title = $item['ph_req_title'] ?? $item['title'] ?? 'Untitled';
                        $description = $item['ph_req_desc'] ?? '';
                        $source = $item['doc_source'] ?? 'ph_created';
                        $badgeClass = ($source === 'teacher_submission') ? 'badge-teacher' : 'badge-ph-created';
                        $badgeText = ($source === 'teacher_submission') ? 'Teacher Submission' : 'PH Created';
                        $forwarded = $item['forwarded_to_admin'];
                        $statusBadge = $forwarded ? '<span class="badge badge-forwarded">Forwarded to Admin</span>' : '';
                        $viewId = 0;
                        $viewType = '';
                        if ($source === 'teacher_submission' && !empty($item['pd_id'])) {
                            $viewId = $item['pd_id'];
                            $viewType = 'ph_document';
                        } elseif ($source === 'ph_created' && !empty($item['ph_requirement_id'])) {
                            $viewId = $item['ph_requirement_id'];
                            $viewType = 'ph_requirement';
                        }
                        if ($source === 'teacher_submission') {
                            $displayDate = $item['teacher_upload_date'] ?? '';
                            $viewFilename = $item['doc_filename'] ?? '';
                        } else {
                            $displayDate = $item['created_at'] ?? '';
                            $viewFilename = $item['ph_req_filename'] ?? '';
                        }
                    ?>
                        <div class="file-row" data-file="<?= strtolower(htmlspecialchars($title)) ?>">
                            <div class="file-info">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                                <div>
                                    <div class="file-title"><?= htmlspecialchars($title) ?></div>
                                    <?php if ($description): ?>
                                        <div class="file-meta"><?= htmlspecialchars(mb_strimwidth($description, 0, 80, '…')) ?></div>
                                    <?php endif; ?>
                                    <div class="file-meta">
                                        <?= $badgeText ?> · <?= !empty($displayDate) ? date('M d, Y', strtotime($displayDate)) : date('M d, Y') ?>
                                    </div>
                                    <?= $statusBadge ?>
                                </div>
                            </div>
                            <div class="file-actions">
                                <?php if ($viewId > 0): ?>
                                    <button class="btn btn-outline btn-sm view-btn" data-id="<?= $viewId ?>" data-type="<?= $viewType ?>" data-title="<?= htmlspecialchars($title) ?>" data-filename="<?= htmlspecialchars($viewFilename) ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                        View
                                    </button>
                                    <a href="?action=download&repo_id=<?= $item['id'] ?>" class="btn btn-outline btn-sm">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                        Download
                                    </a>
                                <?php endif; ?>
                                <button class="btn btn-sm btn-danger-outline ajax-delete-btn" data-repo-id="<?= $item['id'] ?>" style="cursor:pointer;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                    Delete
                                </button>
                                <?php if (!$forwarded): ?>
                                    <form method="POST" style="margin:0;display:inline;" onsubmit="return confirm('Forward this document to Admin?');">
                                        <input type="hidden" name="action" value="forward_to_admin">
                                        <input type="hidden" name="repo_id" value="<?= $item['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-success" style="cursor:pointer;">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                            Forward
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
    function toggleFolder(el) {
        const card = el.closest('.folder-card');
        const list = card.querySelector('.file-list');
        const chevron = card.querySelector('.chevron');
        list.classList.toggle('active');
        chevron.classList.toggle('rotated');
    }

    // Search Logic (folder name + file titles)
    document.getElementById('repoSearch').addEventListener('input', function (e) {
        const term = e.target.value.toLowerCase();
        document.querySelectorAll('.folder-card').forEach(card => {
            const deptName = card.getAttribute('data-name');
            const rows = card.querySelectorAll('.file-row');
            let hasMatch = deptName.includes(term);
            rows.forEach(row => {
                const fileName = row.getAttribute('data-file');
                if (fileName.includes(term) || hasMatch) {
                    row.style.display = 'flex';
                    if (fileName.includes(term)) hasMatch = true;
                } else {
                    row.style.display = 'none';
                }
            });
            card.style.display = hasMatch ? 'block' : 'none';
            if (term !== "" && hasMatch) card.querySelector('.file-list').classList.add('active');
        });
    });

    // AJAX Delete
    document.addEventListener('click', function(e) {
        const deleteBtn = e.target.closest('.ajax-delete-btn');
        if (deleteBtn) {
            e.preventDefault();
            const repoId = deleteBtn.dataset.repoId;
            const row = deleteBtn.closest('.file-row');

            if (!confirm('Are you sure you want to delete this document? This will remove it from the repository AND delete the file from the server.')) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'delete_repo');
            formData.append('repo_id', repoId);
            formData.append('ajax', '1');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (row) {
                        row.style.transition = 'opacity 0.3s, background 0.3s';
                        row.style.opacity = '0';
                        row.style.background = '#fee2e2';
                        setTimeout(() => row.remove(), 300);
                    }
                    showAlert(data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showAlert(data.message || 'Failed to delete document', 'danger');
                }
            })
            .catch(error => {
                console.error('Delete error:', error);
                showAlert('An error occurred while deleting', 'danger');
            });
        }
    });

    function showAlert(message, type) {
        const svgIcon = type === 'success' 
            ? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>'
            : '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
        const alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-' + type;
        alertDiv.innerHTML = svgIcon + message;
        alertDiv.style.position = 'fixed';
        alertDiv.style.top = '20px';
        alertDiv.style.right = '20px';
        alertDiv.style.zIndex = '10000';
        alertDiv.style.animation = 'slideIn 0.3s ease';
        document.body.appendChild(alertDiv);
        setTimeout(() => {
            alertDiv.style.opacity = '0';
            alertDiv.style.transition = 'opacity 0.3s';
            setTimeout(() => alertDiv.remove(), 300);
        }, 3000);
    }

    const style = document.createElement('style');
    style.textContent = `
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
    `;
    document.head.appendChild(style);
</script>

<?php include 'includes/footer.php'; ?>