<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// ============================================================================
// DATA QUERIES (unchanged)
// ============================================================================

$totalDepts = (int)(db_query("SELECT COUNT(*) FROM departments")[0]['COUNT(*)'] ?? 0);
$totalProgramHeads = (int)(db_query("SELECT COUNT(*) FROM users WHERE role = 'department'")[0]['COUNT(*)'] ?? 0);
$pendingAdmin = (int)(db_query("SELECT COUNT(*) FROM documents d WHERE d.status IN ('pending_admin', 'pending_program_head') AND d.archived = 0 AND d.version = (SELECT MAX(d2.version) FROM documents d2 WHERE d2.teacher_requirement_id = d.teacher_requirement_id OR (d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL AND d2.id = d.id)) AND d.file_path IS NOT NULL AND d.file_path != ''")[0]['COUNT(*)'] ?? 0);
$pendingAdmin += (int)(db_query("SELECT COUNT(*) FROM ph_documents pd WHERE pd.status IN ('pending_admin', 'pending_program_head') AND pd.archived = 0 AND pd.version = (SELECT MAX(pd2.version) FROM ph_documents pd2 WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id) AND pd.file_path IS NOT NULL AND pd.file_path != ''")[0]['COUNT(*)'] ?? 0);
$approvedTotal = (int)(db_query("SELECT COUNT(*) FROM documents WHERE status = 'approved_admin'")[0]['COUNT(*)'] ?? 0);
$approvedTotal += (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE status = 'approved_admin'")[0]['COUNT(*)'] ?? 0);
$rejectedTotal = (int)(db_query("SELECT COUNT(*) FROM documents WHERE status IN ('rejected_admin','rejected_program_head')")[0]['COUNT(*)'] ?? 0);
$rejectedTotal += (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE status IN ('rejected_admin','rejected_program_head')")[0]['COUNT(*)'] ?? 0);

// OPTIMIZED: Single query using JOINs instead of correlated subqueries (cached)
$depts = db_query("
    SELECT 
        d.id, 
        d.department_name,
        COALESCE(u.ph_count, 0) as ph_count,
        COALESCE(r.total_reqs, 0) as total_reqs,
        COALESCE(doc_stats.approved_count, 0) as approved_count,
        COALESCE(doc_stats.pending_admin_count, 0) as pending_admin_count,
        COALESCE(doc_stats.rejected_count, 0) as rejected_count
    FROM departments d
    LEFT JOIN (
        SELECT department_id, COUNT(*) as ph_count 
        FROM users WHERE role = 'department' GROUP BY department_id
    ) u ON d.id = u.department_id
    LEFT JOIN (
        SELECT department_id, COUNT(*) as total_reqs 
        FROM department_requirements GROUP BY department_id
    ) r ON d.id = r.department_id
    LEFT JOIN (
        SELECT department_id,
            SUM(CASE WHEN status = 'approved_admin' THEN 1 ELSE 0 END) as approved_count,
            SUM(CASE WHEN status IN ('pending_admin', 'pending_program_head') THEN 1 ELSE 0 END) as pending_admin_count,
            SUM(CASE WHEN status IN ('rejected_admin', 'rejected_program_head') THEN 1 ELSE 0 END) as rejected_count
        FROM (
            SELECT d1.department_id, d1.status
            FROM documents d1
            INNER JOIN (
                SELECT department_id, category, document_type, MAX(version) as max_ver
                FROM documents GROUP BY department_id, category, document_type
            ) latest ON d1.department_id = latest.department_id 
                AND d1.category = latest.category 
                AND d1.document_type = latest.document_type 
                AND d1.version = latest.max_ver
        ) latest_docs
        GROUP BY department_id
    ) doc_stats ON d.id = doc_stats.department_id
    ORDER BY d.department_name
");

$pendingSubs = getPendingForAdmin($pdo);
$phDirectUploads = array_filter($pendingSubs, function ($sub) {
    return $sub['document_type'] === 'Direct Upload' && empty($sub['teacher_requirement_id']);
});
$teacherSubmissions = array_filter($pendingSubs, function ($sub) {
    return !empty($sub['teacher_requirement_id']);
});
$pendingPHDirect = count($phDirectUploads);
$pendingTeacherSubs = count($teacherSubmissions);

autoExpireRequirements($pdo, $_SESSION['user_id'] ?? null);
$expiredReqs = getExpiredRequirements($pdo);

$flashMsg = $_GET['msg'] ?? '';
$flashError = $_GET['error'] ?? '';

$pageTitle = 'Admin Dashboard';

// ============================================================================
// MODERN UI STYLES
// ============================================================================

ob_start();
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap');

    :root {
        /* Color Palette */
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
        max-width: 1440px;
        margin: 0 auto;
        padding: 2rem -1.5rem;
        display: flex;
        flex-direction: column;
        gap: 2rem;
    }

    /* Stats Grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 0.75rem;
    }

    .stat-card {
        background: var(--white);
        border-radius: 12px;
        padding: 1rem 0.75rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        transition: all 0.2s ease;
        border: 1px solid #e5e7eb;
        position: relative;
        overflow: hidden;
    }

    .stat-card::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--stat-color, var(--primary));
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        border-color: var(--stat-color);
    }

    .stat-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
        background: var(--stat-bg, #f3f4f6);
        color: var(--stat-color, #3b82f6);
    }

    .stat-info h3 {
        font-size: 1.5rem;
        font-weight: 700;
        color: #1f2937;
        line-height: 1;
        margin: 0 0 0.25rem 0;
    }

    .stat-info p {
        font-size: 0.75rem;
        font-weight: 500;
        color: #6b7280;
        margin: 0;
        line-height: 1.2;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .stat-card.department { --stat-color: #3b82f6; --stat-bg: #dbeafe; }
    .stat-card.head { --stat-color: #8b5cf6; --stat-bg: #ede9fe; }
    .stat-card.pending { --stat-color: #f59e0b; --stat-bg: #fef3c7; }
    .stat-card.approved { --stat-color: #22c55e; --stat-bg: #dcfce7; }
    .stat-card.rejected { --stat-color: #ef4444; --stat-bg: #fee2e2; }

    /* Expired Alert */
    .expired-alert {
        background: linear-gradient(135deg, #fef2f2 0%, #fff 100%);
        border: 1px solid #fecaca;
        border-radius: 12px;
        overflow: hidden;
    }

    .expired-header {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 0.05rem 1rem;
        background: #fef2f2;
        border-bottom: 1px solid #fecaca;
    }

    .expired-icon {
        width: 40px;
        height: 40px;
        background: #fee2e2;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #dc2626;
        font-size: 1.1rem;
    }

    .expired-title h3 {
        margin: 0;
        font-size: 1rem;
        font-weight: 600;
        color: #991b1b;
    }

    .expired-badge {
        display: inline-block;
        margin-top: 0.25rem;
        padding: 0.05rem 0.5rem;
        background: #dc2626;
        color: white;
        font-size: 0.6rem;
        font-weight: 600;
        border-radius: 20px;
        text-transform: uppercase;
    }

    .expired-table-wrap {
        overflow-x: auto;
    }

    .expired-table {
        width: 100%;
        border-collapse: collapse;
    }

    .expired-table th {
        padding: 0.75rem 1rem;
        text-align: left;
        font-size: 0.7rem;
        font-weight: 600;
        color: #6b7280;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        background: #f9fafb;
        border-bottom: 1px solid #e5e7eb;
    }

    .expired-table td {
        padding: 0.700rem 1rem;
        border-bottom: 1px solid #f3f4f6;
        vertical-align: middle;
    }

    .expired-table tr:last-child td {
        border-bottom: none;
    }

    .dept-cell {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-weight: 600;
        color: #1f2937;
    }

    .dept-cell i {
        color: #3b82f6;
        font-size: 0.875rem;
    }

    .req-type {
        font-weight: 600;
        color: #1f2937;
        font-size: 0.875rem;
    }

    .req-category {
        font-size: 0.75rem;
        color: #9ca3af;
    }

    .date-cell .date {
        display: block;
        font-weight: 600;
        color: #dc2626;
        font-size: 0.875rem;
    }

    .date-cell .time-ago {
        display: block;
        font-size: 0.7rem;
        color: #9ca3af;
        margin-top: 0.125rem;
    }

    .action-cell {
        text-align: right;
    }

    .btn-update {
        display: inline-flex;
        align-items: center;
        gap: 0.375rem;
        padding: 0.5rem 0.875rem;
        background: #3b82f6;
        color: white;
        font-size: 0.75rem;
        font-weight: 600;
        border-radius: 6px;
        text-decoration: none;
        transition: all 0.2s;
    }

    .btn-update:hover {
        background: #2563eb;
        transform: translateY(-1px);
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
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .card-content {
        padding: 1.5rem;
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

    .badge-success {
        background: var(--success-light);
        color: #0b6b4c;
    }

    .badge-warning {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-danger {
        background: var(--danger-light);
        color: #b91c1c;
    }

    .badge-info {
        background: var(--info-light);
        color: #1e40af;
    }

    .badge-secondary {
        background: var(--gray-100);
        color: var(--gray-600);
    }

    /* Progress Bar */
    .progress-bar {
        background: var(--gray-100);
        border-radius: 9999px;
        height: 8px;
        overflow: hidden;
    }

    .progress-fill {
        height: 100%;
        border-radius: 9999px;
        transition: width 0.3s ease;
    }

    .progress-fill.green {
        background: var(--success);
    }

    .progress-fill.yellow {
        background: var(--warning);
    }

    .progress-fill.red {
        background: var(--danger);
    }

    /* Department row enhancements */
    .dept-progress-row {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }

    .dept-name {
        font-weight: 700;
        color: var(--gray-900);
    }

    .dept-stats {
        display: flex;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .dept-stat-item {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.25rem 0.6rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .dept-stat-item.approved {
        background: var(--success-light);
        color: #0b6b4c;
    }

    .dept-stat-item.pending {
        background: var(--warning-light);
        color: #b45309;
    }

    .dept-stat-item.rejected {
        background: var(--danger-light);
        color: #b91c1c;
    }

    /* Quick Actions */
    .quick-actions-grid {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .action-card {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem;
        border-radius: var(--radius-md);
        color: white;
        text-decoration: none;
        font-weight: 600;
        transition: var(--transition);
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    }

    .action-card:hover {
        transform: translateX(4px);
        filter: brightness(1.05);
    }

    /* Color variations for different actions */
    .action-blue {
        background: linear-gradient(135deg, #4f46e5, #6366f1);
    }

    .action-purple {
        background: linear-gradient(135deg, #8b5cf6, #a78bfa);
    }

    .action-orange {
        background: linear-gradient(135deg, #f97316, #fb923c);
    }

    .action-green {
        background: linear-gradient(135deg, #10b981, #34d399);
    }

    .action-dark {
        background: linear-gradient(135deg, #1f2937, #374151);
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 3rem 1.5rem;
        color: var(--gray-500);
    }

    .empty-state-icon {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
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
        font-size: 1.25rem;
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
    }

    .close-btn:hover {
        color: var(--gray-600);
    }

    /* Form Elements */
    .form-group {
        margin-bottom: 1.25rem;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .form-control {
        width: 100%;
        padding: 0.625rem 1rem;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        font-family: inherit;
        font-size: 0.875rem;
        transition: var(--transition);
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px var(--primary-light);
    }

    /* Responsive Adjustments */
    @media (max-width: 768px) {
        .dashboard-container {
            padding: 1rem;
        }

        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .data-table th,
        .data-table td {
            padding: 0.75rem 1rem;
        }
    }

    @media (max-width: 480px) {
        .stats-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<div class="dashboard-container">

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card department">
            <div class="stat-icon"><i class="fa-solid fa-building"></i></div>
            <div class="stat-info">
                <h3><?= $totalDepts ?></h3>
                <p>Departments</p>
            </div>
        </div>
        <div class="stat-card head">
            <div class="stat-icon"><i class="fa-solid fa-users-gear"></i></div>
            <div class="stat-info">
                <h3><?= $totalProgramHeads ?></h3>
                <p>PH</p>
            </div>
        </div>
        <div class="stat-card pending">
            <div class="stat-icon"><i class="fa-solid fa-clock"></i></div>
            <div class="stat-info">
                <h3><?= $pendingAdmin ?></h3>
                <p>Pending Admin</p>
            </div>
        </div>
        <div class="stat-card approved">
            <div class="stat-icon"><i class="fa-solid fa-check-circle"></i></div>
            <div class="stat-info">
                <h3><?= $approvedTotal ?></h3>
                <p>Approved</p>
            </div>
        </div>
        <div class="stat-card rejected">
            <div class="stat-icon"><i class="fa-solid fa-xmark-circle"></i></div>
            <div class="stat-info">
                <h3><?= $rejectedTotal ?></h3>
                <p>Rejected</p>
            </div>
        </div>
    </div>

    <!-- Expired Requirements Alert -->
    <?php if (!empty($expiredReqs)): ?>
        <div class="expired-alert">
            <div class="expired-header">
                <div class="expired-icon">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <div class="expired-title">
                    <h3>Expired Requirements</h3>
                    <span class="expired-badge"><?= count($expiredReqs) ?> need attention</span>
                </div>
            </div>
            <div class="expired-table-wrap">
                <table class="expired-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Requirement</th>
                            <th>Expired Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expiredReqs as $eReq): ?>
                            <tr>
                                <td class="dept-cell">
                                    <i class="fa-solid fa-building"></i>
                                    <?= sanitize($eReq['department_name']) ?>
                                </td>
                                <td>
                                    <div class="req-type"><?= sanitize($eReq['document_type']) ?></div>
                                    <div class="req-category"><?= sanitize($eReq['category']) ?></div>
                                </td>
                                <td class="date-cell">
                                    <span class="date"><?= date('M j, Y', strtotime($eReq['expiration_date'])) ?></span>
                                    <span class="time-ago"><?= timeAgo($eReq['expiration_date']) ?></span>
                                </td>
                                <td class="action-cell">
                                    <a href="admin_department_requirements.php?edit=<?= $eReq['id'] ?>&dept=<?= $eReq['department_id'] ?>" class="btn-update">
                                        <i class="fa-solid fa-pen-to-square"></i> Update
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Overview Grid -->
    <div class="grid" style="display:grid; grid-template-columns: 2fr 1fr; gap:1.5rem;">
        <!-- Department Progress Table -->
        <div class="card">
            <div class="card-header">
                <h3>📊 Department Progress</h3>
                <a href="admin_manage_departments.php" class="btn btn-sm btn-outline">Manage</a>
            </div>
            <div class="card-content" style="padding:0;">
                <?php if (empty($depts)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">🏢</div>
                        <p>No departments configured yet.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <th>Department</th>
                                <th style="text-align:center">Status</th>
                                <th>Completion</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($depts as $dept):
                                    $pct = $dept['total_reqs'] > 0 ? round(($dept['approved_count'] / max($dept['total_reqs'], 1)) * 100) : 0;
                                    $fillClass = $pct >= 80 ? 'green' : ($pct >= 50 ? 'yellow' : 'red');
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="dept-progress-row">
                                                <div class="dept-name"><?= sanitize($dept['department_name']) ?></div>
                                                <div style="font-size:0.75rem; color:var(--gray-500);">
                                                    <?= $dept['ph_count'] ?> Program head<?= $dept['ph_count'] != 1 ? 's' : '' ?> •
                                                    <?= $dept['total_reqs'] ?>
                                                    Requirement<?= $dept['total_reqs'] != 1 ? 's' : '' ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td style="text-align:center">
                                            <div class="dept-stats">
                                                <?php if ($dept['approved_count'] > 0): ?>
                                                    <span class="dept-stat-item approved">✓ <?= $dept['approved_count'] ?></span>
                                                <?php endif; ?>
                                                <?php if ($dept['pending_admin_count'] > 0): ?>
                                                    <span class="dept-stat-item pending">⏳
                                                        <?= $dept['pending_admin_count'] ?></span>
                                                <?php endif; ?>
                                                <?php if ($dept['rejected_count'] > 0): ?>
                                                    <span class="dept-stat-item rejected">✕ <?= $dept['rejected_count'] ?></span>
                                                <?php endif; ?>
                                                <?php if ($dept['approved_count'] == 0 && $dept['pending_admin_count'] == 0 && $dept['rejected_count'] == 0): ?>
                                                    <span style="color:var(--gray-400); font-size:0.75rem;">No submissions</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="display:flex; align-items:center; gap:0.75rem;">
                                                <div class="progress-bar" style="flex:1;">
                                                    <div class="progress-fill <?= $fillClass ?>" style="width:<?= $pct ?>%">
                                                    </div>
                                                </div>
                                                <span style="font-weight:600; font-size:0.875rem;"><?= $pct ?>%</span>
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

        <!-- Quick Actions -->
        <div class="card" style="background:transparent; border:none; box-shadow:none;">
            <div class="card-header" style="padding:0 0 1rem 0; border:none;">
                <h3>⚡ Quick Actions</h3>
            </div>
            <div class="quick-actions-grid">
                <a href="admin_manage_users.php" class="action-card action-blue">
                    <span>👥 Manage Users</span>
                    <span>→</span>
                </a>
                <a href="admin_department_requirements.php" class="action-card action-purple">
                    <span>📋 Define Requirements</span>
                    <span>→</span>
                </a>
                <a href="admin_submissions.php" class="action-card action-orange">
                    <?php $count = $pendingAdmin ?? 0; ?>
                    <div style="display:flex; align-items:center; gap:0.5rem;">
                        <span>📥 Review Submissions</span>
                            <span class="badge badge-warning" style="background:white; color:#f97316;">
                                <?= $count ?>
                            </span>
                        </div>
                        <span>→</span>
                </a>
                <a href="admin_manage_document.php" class="action-card action-green">
                    <span>📂 Document Repository</span>
                    <span>→</span>
                </a>
                <a href="admin_analytics.php" class="action-card action-dark">
                    <span>📊 Analytics & Reports</span>
                    <span>→</span>
                </a>
            </div>
        </div>
    </div>

 

<!-- Reject Modal -->
<div id="rejectModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>✕ Reject Submission</h3>
            <button class="close-btn" data-modal="rejectModal">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" action="admin_review_submission.php">
                <input type="hidden" name="submission_id" id="reject_submission_id">
                <input type="hidden" name="action" value="reject">
                <div class="form-group">
                    <label for="reject_comment">Reason for Rejection <span style="color:var(--danger)">*</span></label>
                    <textarea name="comment" id="reject_comment" class="form-control" rows="4" required
                        placeholder="Please provide actionable feedback for the PH..."></textarea>
                </div>
                <div style="display:flex; gap:1rem; justify-content:flex-end; margin-top:1.5rem;">
                    <button type="button" class="btn btn-secondary close-btn-secondary"
                        data-modal="rejectModal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Modal handling
    document.querySelectorAll('.reject-btn, .reject-btn-ph').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const id = e.currentTarget.dataset.id;
            document.getElementById('reject_submission_id').value = id;
            document.getElementById('rejectModal').classList.add('show');
        });
    });

    document.querySelectorAll('[data-modal]').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const modalId = e.currentTarget.dataset.modal;
            document.getElementById(modalId).classList.remove('show');
        });
    });

    // Close modal when clicking outside
    window.addEventListener('click', (e) => {
        const modal = document.getElementById('rejectModal');
        if (e.target === modal) {
            modal.classList.remove('show');
        }
    });
</script>

<?php include 'includes/footer.php'; ?>