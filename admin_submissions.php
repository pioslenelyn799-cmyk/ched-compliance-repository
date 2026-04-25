<?php
define('CHED_APP', true);
require_once 'config.php';
autoArchiveExpiredDocuments($pdo);
requireAdmin();

// Define CSRF token BEFORE it's used in HTML forms
$csrfToken = getCsrfToken();

$filterDept = !empty($_GET['dept']) ? (int) $_GET['dept'] : null;
$filterPHDirect = !empty($_GET['ph_direct']); // Filter for Program Head Direct Uploads

// All departments for filter
$departments = $pdo->query("SELECT id, department_name FROM departments ORDER BY department_name")->fetchAll();

// Helper: Build URL for filter
function buildQueryString($params)
{
    $query = [];
    foreach ($params as $key => $value) {
        if (!empty($value)) {
            $query[$key] = $value;
        }
    }
    return empty($query) ? '' : '?' . http_build_query($query);
}

// -------------------------------------------------------------------------
// NEEDS REVIEW (status = 'pending_admin' OR 'pending_program_head')
// -------------------------------------------------------------------------
// Don't filter by archived - show expired docs with badge instead
$pendingConditions = ["d.status IN ('pending_admin', 'pending_program_head')"];
$pendingParams = [];
if ($filterPHDirect) {
    $pendingConditions[] = "d.document_type = 'Direct Upload'";
}
if ($filterDept) {
    $pendingConditions[] = "d.department_id = ?";
    $pendingParams[] = $filterDept;
}
$pendingWhere = 'WHERE ' . implode(' AND ', $pendingConditions);

// Documents – pending_admin
$pendingDocs = $pdo->prepare("
    SELECT d.*,
           dept.department_name,
           ph.name AS ph_name,
           uploader.name as uploader_name,
           'document' AS doc_source,
           d.validity_status
    FROM documents d
    JOIN departments dept ON d.department_id = dept.id
    LEFT JOIN users ph ON d.reviewed_by_program_head = ph.id
    LEFT JOIN users uploader ON d.uploaded_by = uploader.id
    $pendingWhere
    AND d.version = (
        SELECT MAX(d2.version)
        FROM documents d2
        WHERE IF(d.teacher_requirement_id IS NOT NULL,
                 d2.teacher_requirement_id = d.teacher_requirement_id,
                 d2.id = d.id)
    )
    ORDER BY d.upload_date DESC
    LIMIT 300
");
$pendingDocs->execute($pendingParams);
$pendingDocs = $pendingDocs->fetchAll();

// Filter out documents with missing files
$pendingDocs = array_values(array_filter($pendingDocs, function ($doc) {
    $filePath = $doc['file_path'] ?? null;
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

// Sync expiry_date from department_requirements for display
foreach ($pendingDocs as &$doc) {
    if (!empty($doc['teacher_requirement_id'])) {
        $req = $pdo->prepare("
            SELECT dr.expiration_date FROM teacher_requirements tr
            JOIN department_requirements dr ON tr.requirement_id = dr.id
            WHERE tr.id = ?
        ");
        $req->execute([$doc['teacher_requirement_id']]);
        $reqData = $req->fetch(PDO::FETCH_ASSOC);
        if ($reqData) {
            $doc['expiry_date'] = $reqData['expiration_date'];
        }
    }
}

// ph_documents – pending_admin or pending_program_head
$phPendingConditions = ["pd.status IN ('pending_admin', 'pending_program_head')"];
$phPendingParams = [];
if ($filterDept) {
    $phPendingConditions[] = "pd.department_id = ?";
    $phPendingParams[] = $filterDept;
}
$phPendingWhere = 'WHERE ' . implode(' AND ', $phPendingConditions);

$pendingPhDocs = $pdo->prepare("
    SELECT pd.*,
           dept.department_name,
           ph.name AS ph_name,
           u.name as uploader_name,
           'ph_document' AS doc_source,
           phr.title AS requirement_title
    FROM ph_documents pd
    JOIN departments dept ON pd.department_id = dept.id
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    LEFT JOIN users ph ON pd.reviewed_by_program_head = ph.id
    LEFT JOIN users u ON pd.uploaded_by = u.id
    $phPendingWhere
    AND pd.version = (
        SELECT MAX(pd2.version)
        FROM ph_documents pd2
        WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id
    )
    ORDER BY pd.upload_date DESC
    LIMIT 300
");
$pendingPhDocs->execute($phPendingParams);
$pendingPhDocs = $pendingPhDocs->fetchAll();

// Filter out ph_documents with missing files
$pendingPhDocs = array_values(array_filter($pendingPhDocs, function ($doc) {
    $filePath = $doc['file_path'] ?? null;
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

$pendingSubmissions = array_merge($pendingDocs, $pendingPhDocs);
usort($pendingSubmissions, function ($a, $b) {
    return strtotime($b['upload_date']) - strtotime($a['upload_date']);
});

// Status label mapping (only pending shown, but keep for completeness)
$statusLabels = [
    'pending_admin' => ['label' => 'Pending Review', 'class' => 'badge-warning'],
    'approved_admin' => ['label' => 'Approved', 'class' => 'badge-success'],
    'rejected_admin' => ['label' => 'Rejected', 'class' => 'badge-danger'],
];

$flashMsg = $_GET['msg'] ?? '';
$flashError = $_GET['error'] ?? '';
$pageTitle = 'Submissions Review';

ob_start();
?>
<style>
    /* ================================================================
       MODERN ADMIN SUBMISSIONS STYLES (consistent with dashboard)
       ================================================================ */
    @import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap');

    :root {
        --primary: #4f46e5;
        --primary-dark: #4338ca;
        --primary-light: #eef2ff;
        --secondary: #64748b;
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
        --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    body {
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        font-family: 'Inter', sans-serif;
        color: var(--gray-800);
    }

    .dashboard-container {
        max-width: 1000px;
        margin: 0 auto;
        padding: 0.05rem;
        display: flex;
        flex-direction: column;
      
    }

    .page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .page-header h1 {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
    }

    .page-header-actions {
        display: flex;
        align-items: center;
        gap: 0.75rem;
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

    .alert-danger {
        background: var(--danger-light);
        color: #b91c1c;
        border-left-color: var(--danger);
    }

    /* Filter Card */
    .filter-card {
        background: var(--white);
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
        margin-bottom: 1rem;
    }

    .filter-form {
        display: flex;
        gap: 1.5rem;
        align-items: flex-end;
        flex-wrap: wrap;
    }

    .filter-group {
        flex: 1;
        min-width: 200px;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .filter-group label {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-700);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .form-control {
        width: 100%;
        padding: 0.625rem 1rem;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        font-family: inherit;
        font-size: 0.875rem;
        transition: var(--transition);
        background: var(--white);
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px var(--primary-light);
    }

    textarea.form-control {
        resize: vertical;
    }

    /* Filter Tabs */
    .filter-tabs {
        display: flex;
        gap: 0.75rem;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
    }

    .filter-tab {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 500;
        text-decoration: none;
        transition: var(--transition);
        border: 1px solid var(--border);
        background: var(--white);
        color: var(--gray-700);
    }

    .filter-tab:hover {
        background: var(--gray-50);
        border-color: var(--primary);
    }

    .filter-tab.active {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
    }

    .filter-tab.active:hover {
        background: var(--primary-dark);
    }

    .filter-tab.ph-direct.active {
        background: var(--warning);
        border-color: var(--warning);
    }

    .filter-tab.ph-direct.active:hover {
        background: #d97706;
    }

    /* Cards */
    .card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
        overflow: hidden;
        transition: var(--transition);
        box-shadow: var(--shadow-sm);
    }

    .card:hover {
        box-shadow: var(--shadow-md);
    }

    .card-header {
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--border);
        background: var(--white);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .card-header h3 {
        font-size: 1rem;
        font-weight: 600;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .card-header-stats {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .stat-item {
        display: flex;
        align-items: center;
        gap: 0.375rem;
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .stat-value {
        font-weight: 600;
        color: var(--gray-700);
    }

    .card-content {
        padding: 1.5rem;
    }

    .card-content.no-padding {
        padding: 0;
    }

    /* Tables */
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
    }

    .data-table th {
        text-align: left;
        padding: 1rem 1.5rem;
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--gray-600);
        background: var(--gray-50);
        border-bottom: 1px solid var(--border);
    }

    .data-table td {
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--gray-100);
        vertical-align: middle;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .data-table tr:last-child td {
        border-bottom: none;
    }

    .data-table tr:hover td {
        background: var(--gray-50);
    }

    .data-table tr.clickable:hover td {
        cursor: pointer;
    }

    .doc-info {
        display: flex;
        flex-direction: column;
        gap: 0.125rem;
    }

    .doc-title {
        font-weight: 600;
        color: var(--gray-900);
        font-size: 0.875rem;
    }

    .doc-meta {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .origin-cell {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }

    .origin-dept {
        font-size: 0.8125rem;
        color: var(--gray-700);
    }

    .origin-ph {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    /* Badges */
    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.25;
    }

    .badge-warning {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-success {
        background: var(--success-light);
        color: #0b6b4c;
    }

    .badge-danger {
        background: var(--danger-light);
        color: #b91c1c;
    }

    .badge-info {
        background: var(--info-light);
        color: #1e40af;
    }

    .badge-ph-direct {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-via-ph {
        background: var(--info-light);
        color: #1e40af;
    }

    .badge-system {
        background: var(--gray-100);
        color: var(--gray-600);
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid transparent;
        text-decoration: none;
        line-height: 1.4;
    }

    .btn:hover {
        transform: translateY(-1px);
    }

    .btn:focus {
        outline: none;
        box-shadow: 0 0 0 3px var(--primary-light);
    }

    .clickable {
        cursor: pointer;
    }

    .clickable:hover {
        background: var(--gray-50);
        border-color: var(--primary);
    }

    .btn-sm {
        padding: 0.375rem 0.75rem;
        font-size: 0.75rem;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }

    .btn-primary:hover {
        background: var(--primary-dark);
        transform: translateY(-1px);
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

    .btn-success {
        background: var(--success);
        color: white;
    }

    .btn-success:hover {
        background: #0e9f6e;
        transform: translateY(-1px);
    }

    .btn-danger {
        background: var(--danger);
        color: white;
    }

    .btn-danger:hover {
        background: #dc2626;
        transform: translateY(-1px);
    }

    .btn-secondary {
        background: var(--gray-100);
        color: var(--gray-700);
        border-color: var(--gray-200);
    }

    .btn-secondary:hover {
        background: var(--gray-200);
    }

    .btn-group {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .btn-group.right {
        justify-content: flex-end;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 3rem 1.5rem;
        color: var(--gray-500);
    }

    .empty-state-icon {
        color: var(--success);
        margin-bottom: 1rem;
        opacity: 0.6;
    }

    .empty-state p {
        font-size: 0.9375rem;
        margin: 0;
    }

    /* Modals */
    .modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2000;
        background: rgba(0, 0, 0, 0.5);
        backdrop-filter: blur(4px);
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }

    .modal.show {
        display: flex;
    }

    .modal-content {
        background: var(--white);
        border-radius: var(--radius-lg);
        width: 100%;
        max-width: 480px;
        box-shadow: var(--shadow-lg);
        animation: slideUp 0.2s ease;
    }

    @keyframes slideUp {
        from {
            transform: translateY(20px);
            opacity: 0;
        }

        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .modal-content {
            animation: none;
        }

        .btn,
        .filter-tab,
        .card {
            transition: none;
        }
    }

    .text-primary {
        color: var(--primary);
    }

    .text-warning {
        color: var(--warning);
    }

    .text-danger {
        color: var(--danger);
    }

    .w-5 {
        width: 1.25rem;
        height: 1.25rem;
    }

    .w-6 {
        width: 1.5rem;
        height: 1.5rem;
    }

    .w-4 {
        width: 1rem;
        height: 1rem;
    }

    .w-3 {
        width: 0.75rem;
        height: 0.75rem;
    }

    .w-16 {
        width: 4rem;
        height: 4rem;
    }

    .h-5 {
        height: 1.25rem;
    }

    .h-6 {
        height: 1.5rem;
    }

    .h-4 {
        height: 1rem;
    }

    .h-3 {
        height: 0.75rem;
    }

    .h-16 {
        height: 4rem;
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
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--gray-900);
    }

    .modal-body {
        padding: 1.5rem;
    }

    .close-btn {
        background: none;
        border: none;
        font-size: 1.5rem;
        cursor: pointer;
        color: var(--gray-400);
        transition: var(--transition);
        line-height: 1;
    }

    .close-btn:hover {
        color: var(--gray-600);
    }

    /* Utility classes */
    .text-sm {
        font-size: 0.875rem;
    }

    .text-right {
        text-align: right;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .page-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .dashboard-container {
            padding: 1rem;
        }

        .filter-form {
            flex-direction: column;
            align-items: stretch;
        }

        .filter-group {
            width: 100%;
        }

        .filter-tabs {
            justify-content: flex-start;
            overflow-x: auto;
            flex-wrap: nowrap;
            padding-bottom: 0.5rem;
        }

        .filter-tab {
            white-space: nowrap;
        }

        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .card-header-stats {
            width: 100%;
            justify-content: space-between;
        }

        .btn-group.right {
            flex-wrap: wrap;
            justify-content: flex-start;
        }

        .data-table th,
        .data-table td {
            padding: 0.75rem 1rem;
        }
    }

    @media (max-width: 640px) {
        .btn-group.right {
            gap: 0.375rem;
        }

        .btn-sm {
            padding: 0.3125rem 0.5rem;
            font-size: 0.6875rem;
        }

        .data-table {
            font-size: 0.8125rem;
        }

        .data-table th,
        .data-table td {
            padding: 0.625rem 0.75rem;
        }
    }
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<div class="dashboard-container">

    

    <?php if ($flashMsg): ?>
        <div class="alert alert-success">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            <?= sanitize($flashMsg) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <?= sanitize($flashError) ?>
        </div>
    <?php endif; ?>

    <!-- Filter Section -->
    <div class="filter-card">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label>Filter by Department</label>
                <select name="dept" class="form-control" onchange="this.form.submit()">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= $d['id'] ?>" <?= $filterDept == $d['id'] ? 'selected' : '' ?>>
                            <?= sanitize($d['department_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group" style="flex: 0; min-width: auto;">
                <a href="admin_submissions.php" class="btn btn-secondary">Clear</a>
            </div>
        </form>
    </div>

    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <a href="admin_submissions.php<?= buildQueryString(['ph_direct' => '', 'dept' => $filterDept]) ?>"
            class="filter-tab clickable <?= !$filterPHDirect ? 'active' : '' ?>">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            All Submissions
        </a>
        <a href="admin_submissions.php<?= buildQueryString(['ph_direct' => '1', 'dept' => $filterDept]) ?>"
            class="filter-tab ph-direct clickable <?= $filterPHDirect ? 'active' : '' ?>">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
            PH Direct Uploads
        </a>
    </div>

    <!-- Pending Submissions Table -->
    <div class="card">
        <div class="card-header">
            <h3>
                <svg class="w-5 h-5 text-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Pending Review
            </h3>
            <div class="card-header-stats">
                <div class="stat-item">
                    <span class="stat-value"><?= count($pendingSubmissions) ?></span> items
                </div>
            </div>
        </div>
        <div class="card-content no-padding">
            <?php if (empty($pendingSubmissions)): ?>
                <div class="empty-state">
                    <svg class="empty-state-icon w-16 h-16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <p>No pending submissions.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Document Info</th>
                                <th>Origin</th>
                                <th>Status</th>
                                <th>Date Uploaded</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingSubmissions as $sub):
                                $docType = $sub['document_type'] ?? '';
                                $category = $sub['category'] ?? ($sub['requirement_title'] ?? 'General');
                                $originLabel = ($docType === 'Direct Upload' && empty($sub['teacher_requirement_id'])) ? 'PH Direct Upload' : (isset($sub['teacher_requirement_id']) ? 'via PH Review' : 'System');
                                $originClass = ($originLabel === 'PH Direct Upload') ? 'badge-ph-direct' : (($originLabel === 'via PH Review') ? 'badge-via-ph' : 'badge-system');
                                $expiryDate = $sub['expiry_date'] ?? null;
$isExpired = false;
$expiryLabel = '';
if ($expiryDate) {
    $expiryTs = strtotime($expiryDate);
    $todayTs = strtotime(date('Y-m-d'));
    if ($expiryTs < $todayTs) {
        $isExpired = true;
        $expiryLabel = 'Expired';
    } elseif ($expiryTs <= $todayTs + 2) {
        $isExpired = true;
        $expiryLabel = 'Expiring';
    }
}
                                ?>
                                <tr>
                                    <td>
                                        <div class="doc-info">
                                            <span class="doc-title"><?= sanitize($sub['title']) ?></span>
                                            <span class="doc-meta"><?= sanitize($category) ?> · v<?= $sub['version'] ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="origin-cell">
                                            <span class="badge <?= $originClass ?>"><?= $originLabel ?></span>
                                            <span class="origin-dept"><?= sanitize($sub['department_name']) ?></span>
                                            <span class="origin-ph">PH: <?= sanitize($sub['ph_name'] ?: '—') ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-warning"><?= $statusLabels['pending_admin']['label'] ?></span>
                                        <?php if ($isExpired && $expiryDate): ?>
                                        <span class="badge badge-danger" style="margin-left: 0.25rem;" title="Deadline: <?= date('M j, Y', strtotime($expiryDate)) ?>">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                                <?= $expiryLabel ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('M j, Y', strtotime($sub['upload_date'])) ?></td>
                                    <td class="text-right">
                                        <div class="btn-group right">
                                            <button class="btn btn-sm btn-outline view-btn clickable" data-id="<?= $sub['id'] ?>"
                                                data-type="<?= $sub['doc_source'] ?>"
                                                data-title="<?= sanitize($sub['title'] ?? 'Document') ?>"
                                                data-filename="<?= sanitize($sub['filename'] ?? '') ?>"
                                                title="View Document">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                View
                                            </button>
                                            <form method="post" action="admin_review_submission.php" style="margin:0;">
                                                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                <input type="hidden" name="submission_id" value="<?= $sub['id'] ?>">
                                                <input type="hidden" name="doc_source"
                                                    value="<?= $sub['doc_source'] ?? 'document' ?>">
                                                <input type="hidden" name="redirect" value="admin_submissions.php">
                                                <input type="hidden" name="action" value="approve">
                                                <button type="submit" class="btn btn-sm btn-success"
                                                    onclick="return confirm('Approve this document?')">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                                    Approve
                                                </button>
                                            </form>
                                            <button class="btn btn-sm btn-danger reject-btn clickable" data-id="<?= $sub['id'] ?>"
                                                data-type="<?= $sub['doc_source'] ?? 'document' ?>" title="Reject">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                                Reject
                                            </button>
                                            <?php if ($sub['program_head_comment'] || $sub['admin_comment']): ?>
                                                <button class="btn btn-sm btn-outline comment-btn clickable"
                                                    data-ph="<?= sanitize($sub['program_head_comment'] ?? '') ?>"
                                                    data-admin="<?= sanitize($sub['admin_comment'] ?? '') ?>">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                                                    Comments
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
</div>

<!-- Reject Modal -->
<div id="rejectModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 style="display: flex; align-items: center; gap: 0.5rem;">
                <svg class="w-5 h-5 text-danger" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                Reject Submission
            </h3>
            <button class="close-btn" data-modal="rejectModal">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" action="admin_review_submission.php">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="submission_id" id="reject_submission_id">
                <input type="hidden" name="doc_source" id="reject_doc_source">
                <input type="hidden" name="redirect" value="admin_submissions.php">
                <input type="hidden" name="action" value="reject">
                <div class="form-group">
                    <label>Reason for Rejection <span style="color: var(--danger);">*</span></label>
                    <textarea name="comment" class="form-control" rows="4" required
                        placeholder="Please provide feedback..."></textarea>
                </div>
                <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary close-btn" data-modal="rejectModal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Comments Modal -->
<div id="commentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 style="display: flex; align-items: center; gap: 0.5rem;">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                Review Comments
            </h3>
            <button class="close-btn" data-modal="commentModal">&times;</button>
        </div>
        <div class="modal-body">
            <div>
                <label style="font-weight: 700; margin-bottom: 0.25rem; display: block;">PH Comment</label>
                <div id="phComment"
                    style="background: var(--gray-50); border: 1px solid var(--border); padding: 1rem; border-radius: var(--radius-sm); color: var(--gray-700);">
                </div>
            </div>
            <div style="margin-top: 1rem;">
                <label style="font-weight: 700; margin-bottom: 0.25rem; display: block;">Admin Remark</label>
                <div id="adminComment"
                    style="background: var(--gray-50); border: 1px solid var(--border); padding: 1rem; border-radius: var(--radius-sm); color: var(--gray-700);">
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Reject modal trigger
    document.querySelectorAll('.reject-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('reject_submission_id').value = this.dataset.id;
            document.getElementById('reject_doc_source').value = this.dataset.type || 'document';
            document.getElementById('rejectModal').classList.add('show');
        });
    });

    // Comments modal trigger
    document.querySelectorAll('.comment-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('phComment').textContent = this.dataset.ph || 'No comments from PH.';
            document.getElementById('adminComment').textContent = this.dataset.admin || 'No admin remarks yet.';
            document.getElementById('commentModal').classList.add('show');
        });
    });

    // Close modals on X or background click
    document.querySelectorAll('.close-btn[data-modal]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById(this.dataset.modal).classList.remove('show');
        });
    });
    window.onclick = function (event) {
        if (event.target.classList.contains('modal')) {
            event.target.classList.remove('show');
        }
    }
</script>

<?php include 'includes/footer.php'; ?>