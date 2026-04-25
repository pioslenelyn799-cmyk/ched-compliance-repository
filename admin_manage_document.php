<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

$iconDir = 'includes/icons/';

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $docId = (int) $_GET['delete'];
    $source = $_GET['source'] ?? 'document';

    if ($source === 'document') {
        $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ? AND archived = 0 AND status = "approved_admin"');
        $stmt->execute([$docId]);
        $doc = $stmt->fetch();

        if ($doc) {
            $filePath = UPLOAD_PATH . $doc['file_path'];
            if (!file_exists($filePath)) {
                $possiblePaths = [
                    __DIR__ . '/uploads/' . $doc['file_path'],
                    __DIR__ . '/../uploads/' . $doc['file_path'],
                    UPLOAD_PATH . basename($doc['file_path']),
                ];
                foreach ($possiblePaths as $path) {
                    if (file_exists($path)) {
                        $filePath = $path;
                        break;
                    }
                }
            }
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $pdo->prepare('DELETE FROM documents WHERE id = ?')->execute([$docId]);
            logAudit($pdo, 'delete_document', 'Deleted document: ' . $doc['title'], 'document', $docId);
        }
    } elseif ($source === 'ph_document') {
        $stmt = $pdo->prepare('SELECT * FROM ph_documents WHERE id = ? AND status = "approved_admin"');
        $stmt->execute([$docId]);
        $doc = $stmt->fetch();

        if ($doc) {
            $filePath = UPLOAD_PATH . $doc['file_path'];
            if (!file_exists($filePath)) {
                $possiblePaths = [
                    __DIR__ . '/uploads/' . $doc['file_path'],
                    __DIR__ . '/../uploads/' . $doc['file_path'],
                    UPLOAD_PATH . basename($doc['file_path']),
                ];
                foreach ($possiblePaths as $path) {
                    if (file_exists($path)) {
                        $filePath = $path;
                        break;
                    }
                }
            }
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $pdo->prepare('DELETE FROM ph_documents WHERE id = ?')->execute([$docId]);
            logAudit($pdo, 'delete_document', 'Deleted PH document: ' . $doc['title'], 'ph_document', $docId);
        }
    }

    header('Location: admin_manage_document.php');
    exit;
}

// Compliance Logic for Global Download
$complianceStmt = $pdo->query("
    SELECT 
        (SELECT COUNT(*) FROM department_requirements WHERE mandatory = 1) as total_mandatory,
        (SELECT COUNT(DISTINCT dr.id) 
         FROM department_requirements dr
         JOIN teacher_requirements tr ON dr.id = tr.requirement_id
         JOIN documents d ON tr.id = d.teacher_requirement_id
         WHERE dr.mandatory = 1) as completed_mandatory
");
$compliance = $complianceStmt->fetch();
$allFinished = ($compliance['total_mandatory'] > 0 && $compliance['total_mandatory'] <= $compliance['completed_mandatory']);

$departments = $pdo->query("SELECT * FROM departments ORDER BY department_name ASC")->fetchAll();

// Get only document categories from department_requirements that have documents in the repository
$complianceRequirements = $pdo->query("
    SELECT DISTINCT dr.category as name
    FROM department_requirements dr
    INNER JOIN teacher_requirements tr ON tr.requirement_id = dr.id
    INNER JOIN documents d ON d.teacher_requirement_id = tr.id AND d.archived = 0 AND d.status = 'approved_admin'
    UNION
    SELECT DISTINCT dr.category as name
    FROM department_requirements dr
    INNER JOIN teacher_requirements tr ON tr.requirement_id = dr.id
    INNER JOIN ph_documents pd ON pd.teacher_ph_requirement_id = tr.id AND pd.status = 'approved_admin'
    ORDER BY name
")->fetchAll();

// ==================== FILTERING LOGIC ====================
$filter_compliance = isset($_GET['filter_compliance']) ? trim($_GET['filter_compliance']) : '';
$filter_department = isset($_GET['filter_department']) ? (int) $_GET['filter_department'] : 0;
$filter_validity = isset($_GET['filter_validity']) ? $_GET['filter_validity'] : '';

// Get approved documents from both tables with category data from department_requirements
$documentsStmt = $pdo->prepare("
    SELECT d.*, dep.department_name, 'document' as doc_source,
           dr.category as compliance_requirement_name,
           d.valid_from, d.valid_to
    FROM documents d
    JOIN departments dep ON d.department_id = dep.id
    LEFT JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    LEFT JOIN department_requirements dr ON tr.requirement_id = dr.id
    WHERE d.archived = 0 AND d.status = 'approved_admin'
    ORDER BY dep.department_name ASC, d.upload_date DESC
");
$documentsStmt->execute();
$documents = $documentsStmt->fetchAll();

$phDocumentsStmt = $pdo->prepare("
    SELECT pd.*, dep.department_name, 'ph_document' as doc_source,
           dr.title as compliance_requirement_name,
           pd.valid_from, pd.valid_to
    FROM ph_documents pd
    JOIN departments dep ON pd.department_id = dep.id
    LEFT JOIN teacher_ph_requirements tr ON pd.teacher_ph_requirement_id = tr.id
    LEFT JOIN ph_requirements dr ON tr.ph_requirement_id = dr.id
    WHERE pd.status = 'approved_admin'
    ORDER BY dep.department_name ASC, pd.upload_date DESC
");
$phDocumentsStmt->execute();
$phDocuments = $phDocumentsStmt->fetchAll();

// Combine both results
$documents = array_merge($documents, $phDocuments);

// Add validity status and filter
$today = new DateTime();
foreach ($documents as &$doc) {
    // Check file existence
    $filePath = UPLOAD_PATH . $doc['file_path'];
    $doc['file_exists'] = file_exists($filePath);
    if (!$doc['file_exists']) {
        $possiblePaths = [
            __DIR__ . '/uploads/' . $doc['file_path'],
            __DIR__ . '/../uploads/' . $doc['file_path'],
            UPLOAD_PATH . basename($doc['file_path']),
        ];
        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                $doc['file_exists'] = true;
                break;
            }
        }
    }

    // Calculate validity status
    $doc['validity_status'] = 'no_validity';
    if (!empty($doc['valid_to']) && $doc['valid_to'] !== '0000-00-00') {
        $validTo = new DateTime($doc['valid_to']);
        if ($validTo < $today) {
            $doc['validity_status'] = 'expired';
        } else {
            $interval = $today->diff($validTo);
            $daysLeft = (int) $interval->format('%r%a');
            if ($daysLeft <= 30) {
                $doc['validity_status'] = 'expiring';
            } else {
                $doc['validity_status'] = 'active';
            }
        }
    }

    // For display
    if (
        !empty($doc['valid_from']) && $doc['valid_from'] !== '0000-00-00' &&
        !empty($doc['valid_to']) && $doc['valid_to'] !== '0000-00-00'
    ) {
        $doc['validity_display'] = date('M d, Y', strtotime($doc['valid_from'])) . ' - ' . date('M d, Y', strtotime($doc['valid_to']));
    } elseif (!empty($doc['valid_to']) && $doc['valid_to'] !== '0000-00-00') {
        $doc['validity_display'] = 'Until ' . date('M d, Y', strtotime($doc['valid_to']));
    }

    $doc['compliance_display'] = $doc['compliance_requirement_name'] ?? '';
}
unset($doc);

// Apply filters
$filteredDocuments = array_filter($documents, function ($doc) use ($filter_compliance, $filter_department, $filter_validity) {
    if ($filter_compliance > 0 && ($doc['compliance_requirement_id'] ?? 0) != $filter_compliance) {
        return false;
    }
    if ($filter_department > 0 && $doc['department_id'] != $filter_department) {
        return false;
    }
    if (!empty($filter_validity) && $doc['validity_status'] != $filter_validity) {
        return false;
    }
    return true;
});
$documents = $filteredDocuments;

// Group by department for display
$docsByDept = [];
foreach ($documents as $doc) {
    $docsByDept[$doc['department_id']][] = $doc;
}

$pageTitle = 'Document Repository - CHED Compliance';
ob_start();
?>
<style>
    :root {
        --primary: #2563eb;
        --primary-dark: #1d4ed8;
        --primary-light: #eff6ff;
        --success: #10b981;
        --warning: #f59e0b;
        --danger: #ef4444;
        --danger-dark: #dc2626;
        --text: #0f172a;
        --text-light: #475569;
        --text-muted: #94a3b8;
        --bg-card: #ffffff;
        --border: #e2e8f0;
        --bg-light: #f8fafc;
    }

    .dashboard-container {
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    .repo-header {
        background: var(--bg-card);
        border-radius: 12px;
        padding: 1.5rem;
        border: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1.5rem;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
    }

    .repo-header-left {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .repo-header-left h2 {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--text);
        margin: 0;
    }

    .repo-header-left .doc-count {
        background: var(--primary-light);
        color: var(--primary);
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 600;
    }

    .repo-header-right {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .search-wrapper {
        position: relative;
    }

    .search-wrapper svg {
        position: absolute;
        left: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        width: 16px;
        height: 16px;
        color: var(--text-muted);
    }

    .search-input {
        padding: 0.5rem 1rem 0.5rem 2.5rem;
        border: 1px solid var(--border);
        border-radius: 8px;
        font-size: 0.85rem;
        width: 250px;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .search-input:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }

    .folder-stack {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .folder-card {
        background: var(--bg-card);
        border-radius: 12px;
        border: 1px solid var(--border);
        overflow: hidden;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .folder-card:hover {
        border-color: var(--primary);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .folder-card[hidden] {
        display: none;
    }

    .folder-header {
        padding: 1.25rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: var(--bg-light);
    }

    .folder-header:hover {
        background: #f1f5f9;
    }

    .folder-info {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex: 1;
    }

    .folder-icon {
        width: 40px;
        height: 40px;
        background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .folder-icon svg {
        width: 20px;
        height: 20px;
        color: white;
    }

    .folder-icon.folder-open {
        background: linear-gradient(135deg, #f59e0b 0%, #f97316 100%);
    }

    .folder-details {
        flex: 1;
    }

    .folder-title {
        font-weight: 600;
        font-size: 0.95rem;
        color: var(--text);
        margin-bottom: 0.25rem;
    }

    .folder-meta {
        display: flex;
        gap: 0.75rem;
        align-items: center;
        font-size: 0.75rem;
        color: var(--text-muted);
    }

    .badge {
        padding: 0.2rem 0.5rem;
        border-radius: 4px;
        font-size: 0.7rem;
        background: var(--bg-light);
        color: var(--text-light);
        font-weight: 600;
    }

    .badge-success {
        background: #d1fae5;
        color: #065f46;
    }

    .badge-warning {
        background: #fef3c7;
        color: #92400e;
    }

    .badge-danger {
        background: #fee2e2;
        color: #991b1b;
    }

    .folder-actions {
        display: flex;
        gap: 0.5rem;
        align-items: center;
    }

    .chevron {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        color: var(--text-muted);
        transition: transform 0.2s, background 0.2s;
    }

    .chevron:hover {
        background: var(--border);
        color: var(--text);
    }

    .chevron svg {
        width: 18px;
        height: 18px;
    }

    .chevron.expanded {
        transform: rotate(180deg);
    }

    .file-list {
        display: none;
        padding: 0 1.25rem 1.25rem 1.25rem;
    }

    .file-list.active {
        display: block;
    }

    .file-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1rem 0;
        border-bottom: 1px solid var(--bg-light);
        transition: background 0.2s;
    }

    .file-row:hover {
        background: var(--bg-light);
        margin: 0 -0.5rem;
        padding: 1rem 0.5rem;
        border-radius: 8px;
    }

    .file-row[hidden] {
        display: none;
    }

    .file-info {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex: 1;
        min-width: 0;
    }

    .file-icon {
        width: 36px;
        height: 36px;
        background: var(--primary-light);
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .file-icon svg {
        width: 18px;
        height: 18px;
        color: var(--primary);
    }

    .file-details {
        flex: 1;
        min-width: 0;
    }

    .file-title {
        font-weight: 600;
        font-size: 0.85rem;
        color: var(--text);
        margin-bottom: 0.35rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .file-title .missing {
        color: var(--danger);
        font-size: 0.7rem;
        font-weight: 500;
    }

    .file-meta {
        display: flex;
        gap: 0.75rem;
        align-items: center;
        flex-wrap: wrap;
        font-size: 0.75rem;
    }

    .compliance-badge {
        background: #e0e7ff;
        color: #4338ca;
        padding: 0.2rem 0.5rem;
        border-radius: 4px;
        font-size: 0.7rem;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }

    .compliance-badge svg {
        width: 12px;
        height: 12px;
    }

    .validity-badge {
        padding: 0.2rem 0.5rem;
        border-radius: 4px;
        font-size: 0.7rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }

    .validity-badge svg {
        width: 12px;
        height: 12px;
    }

    .validity-active {
        background: #d1fae5;
        color: #065f46;
    }

    .validity-expiring {
        background: #fef3c7;
        color: #92400e;
    }

    .validity-expired {
        background: #fee2e2;
        color: #991b1b;
    }

    .validity-none {
        background: var(--bg-light);
        color: var(--text-light);
    }

    .file-date {
        background: #e0f2fe;
        color: #075985;
        padding: 0.2rem 0.5rem;
        border-radius: 4px;
        font-size: 0.7rem;
        font-weight: 600;
    }

    .ph-badge {
        background: #fce7f3;
        color: #be185d;
    }

    .file-actions {
        display: flex;
        gap: 0.5rem;
        align-items: center;
        flex-shrink: 0;
    }

    .btn {
        padding: 0.5rem 1rem;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.8rem;
        cursor: pointer;
        border: 1px solid transparent;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        transition: all 0.2s;
    }

    .btn svg {
        width: 14px;
        height: 14px;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }

    .btn-primary:hover {
        background: var(--primary-dark);
    }

    .btn-outline {
        background: white;
        border-color: var(--border);
        color: var(--text-light);
    }

    .btn-outline:hover {
        background: var(--bg-light);
        border-color: var(--text-muted);
        color: var(--text);
    }

    .btn-sm {
        padding: 0.4rem 0.65rem;
        font-size: 0.75rem;
    }

    .btn-sm svg {
        width: 12px;
        height: 12px;
    }

    .btn-danger {
        background: var(--danger);
        color: white;
        border-color: var(--danger);
    }

    .btn-danger:hover {
        background: var(--danger-dark);
    }

    .btn-disabled {
        background: var(--bg-light);
        color: var(--text-muted);
        border-color: var(--border);
        cursor: not-allowed;
        opacity: 0.6;
    }

    .btn-icon {
        padding: 0.5rem;
    }

    .empty-state {
        text-align: center;
        padding: 4rem 2rem;
        background: var(--bg-card);
        border-radius: 12px;
        border: 1px dashed var(--border);
    }

    .empty-state svg {
        width: 48px;
        height: 48px;
        color: var(--text-muted);
        margin-bottom: 1rem;
    }

    .empty-state p {
        color: var(--text-muted);
        margin: 0;
    }

    @media (max-width: 768px) {
        .repo-header {
            flex-direction: column;
            align-items: stretch;
        }

        .repo-header-right {
            flex-wrap: wrap;
        }

        .search-input {
            width: 100%;
        }

        .file-row {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.75rem;
        }

        .file-actions {
            width: 100%;
            justify-content: flex-end;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .folder-card,
        .folder-header,
        .file-row,
        .btn,
        .chevron {
            transition: none;
        }
    }
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<div class="dashboard-container">

    <div class="repo-header">
        <div class="repo-header-left">
            <h2>Document Repository</h2>
            <span class="doc-count"><?= count($documents) ?> documents</span>
        </div>
        <div class="repo-header-right">
            <div class="search-wrapper">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="text" id="repoSearch" class="search-input" placeholder="Search documents..." aria-label="Search documents">
            </div>

            <?php if ($allFinished): ?>
                <a href="bulk_download_all.php" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                    Download Full Archive
                </a>
            <?php else: ?>
                <div class="badge" title="Complete all mandatory requirements to unlock">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Archive Locked (<?= $compliance['completed_mandatory'] ?>/<?= $compliance['total_mandatory'] ?>)
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="folder-stack" id="repoContent">
        <?php foreach ($departments as $dept):
            $deptDocs = $docsByDept[$dept['id']] ?? [];
            $count = count($deptDocs);
            $availableCount = count(array_filter($deptDocs, function ($doc) {
                return $doc['file_exists'];
            }));
            if ($count === 0)
                continue;
            ?>
            <div class="folder-card" data-name="<?= strtolower(sanitize($dept['department_name'])) ?>">
                <div class="folder-header" onclick="toggleFolder(this)" role="button" tabindex="0" aria-expanded="false" aria-controls="files-<?= $dept['id'] ?>">
                    <div class="folder-info">
                        <div class="folder-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 4H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/></svg>
                        </div>
                        <div class="folder-details">
                            <div class="folder-title"><?= sanitize($dept['department_name']) ?></div>
                            <div class="folder-meta">
                                <span class="badge"><?= $count ?> Files</span>
                                <?php if ($availableCount < $count): ?>
                                    <span class="badge badge-warning"><?= $availableCount ?> available</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="folder-actions">
                        <?php if ($availableCount > 0): ?>
                            <a href="download_dept_folder.php?id=<?= $dept['id'] ?>" class="btn btn-outline btn-sm" title="Download this folder as ZIP">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                ZIP
                            </a>
                        <?php else: ?>
                            <span class="btn btn-outline btn-sm btn-disabled" title="No files available for download">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                ZIP
                            </span>
                        <?php endif; ?>
                        <button class="chevron" onclick="toggleFolder(this)" aria-label="Toggle folder">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                    </div>
                </div>

                <div class="file-list" id="files-<?= $dept['id'] ?>">
                    <?php foreach ($deptDocs as $doc): ?>
                        <div class="file-row" data-file="<?= strtolower(sanitize($doc['title'])) ?>">
                            <div class="file-info">
                                <div class="file-icon" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/></svg>
                                </div>
                                <div class="file-details">
                                    <div class="file-title">
                                        <?= sanitize($doc['title']) ?>
                                        <?php if (!$doc['file_exists']): ?>
                                            <span class="missing">(File Missing)</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="file-meta">
                                        <span class="compliance-badge">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/></svg>
                                            <?= sanitize($doc['compliance_display']) ?>
                                        </span>
                                        <?php if ($doc['validity_status'] == 'active'): ?>
                                            <span class="validity-badge validity-active">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                                Active
                                            </span>
                                        <?php elseif ($doc['validity_status'] == 'expiring'): ?>
                                            <span class="validity-badge validity-expiring">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                                                Expiring
                                            </span>
                                        <?php elseif ($doc['validity_status'] == 'expired'): ?>
                                            <span class="validity-badge validity-expired">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>
                                                Expired
                                            </span>
                                        <?php endif; ?>
                                        <span class="file-date">
                                            Uploaded: <?= date('M d, Y', strtotime($doc['upload_date'])) ?>
                                        </span>
                                        <?php if ($doc['doc_source'] === 'ph_document'): ?>
                                            <span class="badge ph-badge">PH Upload</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="file-actions">
                                <button class="btn btn-outline btn-sm view-btn" data-id="<?= $doc['id'] ?>"
                                    data-type="<?= $doc['doc_source'] ?>"
                                    data-title="<?= sanitize($doc['title'] ?? 'Document') ?>"
                                    data-filename="<?= sanitize($doc['filename'] ?? '') ?>">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    View
                                </button>
                                <?php if ($doc['file_exists']): ?>
                                    <?php if ($doc['doc_source'] === 'document'): ?>
                                        <a href="download_document.php?id=<?= $doc['id'] ?>" class="btn btn-outline btn-sm" title="Download Document">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                        </a>
                                        <a href="admin_manage_document.php?delete=<?= $doc['id'] ?>&source=document"
                                            class="btn btn-danger btn-sm" title="Delete Document"
                                            onclick="return confirm('Are you sure you want to delete this document?')">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                        </a>
                                    <?php else: ?>
                                        <a href="download_ph_document.php?id=<?= $doc['id'] ?>" class="btn btn-outline btn-sm" title="Download Document">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                        </a>
                                        <a href="admin_manage_document.php?delete=<?= $doc['id'] ?>&source=ph_document"
                                            class="btn btn-danger btn-sm" title="Delete Document"
                                            onclick="return confirm('Are you sure you want to delete this document?')">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                        </a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="btn btn-outline btn-sm btn-disabled" title="File not found on server">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                    </span>
                                    <span class="btn btn-danger btn-sm btn-disabled" title="Cannot delete - file not found">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (empty($documents)): ?>
            <div class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                <p>No documents match the selected filters.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        let viewClickQueued = false;
        
        function toggleFolder(el) {
            const card = el.closest('.folder-card');
            if (!card) return;
            
            const header = card.querySelector('.folder-header');
            const list = card.querySelector('.file-list');
            const chevron = card.querySelector('.chevron');
            const isExpanded = list.classList.contains('active');
            
            list.classList.toggle('active');
            header.setAttribute('aria-expanded', !isExpanded);
            
            if (chevron) {
                chevron.classList.toggle('expanded');
            }
        }

        document.querySelectorAll('.folder-header').forEach(header => {
            header.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggleFolder(this);
                }
            });
        });

        document.getElementById('repoSearch').addEventListener('input', function(e) {
            const term = e.target.value.toLowerCase();
            document.querySelectorAll('.folder-card').forEach(card => {
                const deptName = card.getAttribute('data-name');
                const rows = card.querySelectorAll('.file-row');
                let hasMatch = deptName.includes(term);
                
                rows.forEach(row => {
                    const fileName = row.getAttribute('data-file');
                    if (fileName && fileName.includes(term)) {
                        row.style.display = 'flex';
                        hasMatch = true;
                    } else if (hasMatch) {
                        row.style.display = 'flex';
                    } else {
                        row.style.display = 'none';
                    }
                });
                
                card.style.display = hasMatch ? 'block' : 'none';
                card.hidden = !hasMatch;
                
                if (term !== '' && hasMatch && card.querySelector('.file-list')) {
                    card.querySelector('.file-list').classList.add('active');
                    const chev = card.querySelector('.chevron');
                    if (chev) chev.classList.add('expanded');
                }
            });
        });

        document.addEventListener('click', function(e) {
            const viewBtn = e.target.closest('.view-btn');
            if (!viewBtn) return;
            
            if (viewClickQueued) {
                e.preventDefault();
                return;
            }
            viewClickQueued = true;
            viewBtn.style.opacity = '0.7';
            viewBtn.style.pointerEvents = 'none';
            
            setTimeout(() => {
                viewClickQueued = false;
                viewBtn.style.opacity = '';
                viewBtn.style.pointerEvents = '';
            }, 800);
        });
    </script>

</div>

<?php include 'includes/footer.php'; ?>