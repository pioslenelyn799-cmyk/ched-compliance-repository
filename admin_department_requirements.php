<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

$error = '';
$success = '';

// Auto-Archive Maintenance
autoArchiveExpiredDocuments($pdo);
autoExpireRequirements($pdo, $_SESSION['user_id'] ?? null);


$filterDept = !empty($_GET['dept']) ? (int) $_GET['dept'] : null;
$departments = $pdo->query("SELECT id, department_name FROM departments ORDER BY department_name")->fetchAll();

// Handle add/edit/delete requirement
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $deptId = (int) $_POST['department_id'];
        $category = trim($_POST['category'] ?? '');
        $docType = trim($_POST['document_type'] ?? '');
        $mandatory = isset($_POST['mandatory']) ? 1 : 0;
        $semester = trim($_POST['semester'] ?? 'First Semester');
        $expiryDate = !empty($_POST['expiration_date']) ? $_POST['expiration_date'] : null;
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;

        if (!$deptId || empty($category) || empty($docType)) {
            $error = 'Department, category, and document type are required.';
        } else {
            try {
                if ($id) {
                    $existingReq = $pdo->prepare('SELECT status FROM department_requirements WHERE id = ?');
                    $existingReq->execute([$id]);
                    $existingReq = $existingReq->fetch();
                    $isExpiredReq = ($existingReq && ($existingReq['status'] ?? 'active') === 'expired');

                    if ($isExpiredReq) {
                        $pdo->prepare('UPDATE department_requirements SET department_id=?, semester=?, category=?, document_type=?, mandatory=?, expiration_date=?, status=? WHERE id=?')
                            ->execute([$deptId, $semester, $category, $docType, $mandatory, $expiryDate, 'active', $id]);
                        logAudit($pdo, 'edit', "Requirement reactivated: $category - $docType ($semester)", 'department_requirement', $id);

                        $ph = getProgramHeadForDepartment($pdo, $deptId);
                        if ($ph) {
                            createNotification($pdo, $ph['id'], 'Requirement Reactivated', "Admin reactivated requirement: $category - $docType.", 'info');
                            try {
                                require_once 'send_email.php';
                                sendEmail(
                                    $ph['email'],
                                    "Requirement Reactivated",
                                    "Admin reactivated the requirement: $category - $docType."
                                );
                            } catch (Exception $e) {}
                        }
                        $success = 'Requirement reactivated successfully.';
                    } else {
                        $pdo->prepare('UPDATE department_requirements SET department_id=?, semester=?, category=?, document_type=?, mandatory=?, expiration_date=? WHERE id=?')
                            ->execute([$deptId, $semester, $category, $docType, $mandatory, $expiryDate, $id]);
                        logAudit($pdo, 'edit', "Requirement updated: $category - $docType ($semester)", 'department_requirement', $id);

                        $ph = getProgramHeadForDepartment($pdo, $deptId);
                        if ($ph) {
                            createNotification($pdo, $ph['id'], 'Requirement Updated', "Admin updated: $category - $docType.", 'warning');
                            try {
                                require_once 'send_email.php';
                                sendEmail(
                                    $ph['email'],
                                    "Requirement Updated",
                                    "Admin updated the requirement: $category - $docType."
                                );
                            } catch (Exception $e) {}
                        }
                        $success = 'Requirement updated successfully.';
                    }
                } else {
                    $pdo->prepare('INSERT INTO department_requirements (department_id, semester, category, document_type, mandatory, expiration_date) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$deptId, $semester, $category, $docType, $mandatory, $expiryDate]);
                    $newId = (int) $pdo->lastInsertId();
                    logAudit($pdo, 'create', "Requirement created: $category - $docType", 'department_requirement', $newId);

                    $ph = getProgramHeadForDepartment($pdo, $deptId);
                    if ($ph) {
                        createNotification($pdo, $ph['id'], 'New Department Requirement', "New requirement added: $category - $docType.", 'info');

                        // Send email
                        try {
                            require_once 'send_email.php';
                            sendEmail(
                                $ph['email'],
                                "New Department Requirement",
                                "A new requirement was added by Admin: $category - $docType."
                            );
                        } catch (Exception $e) {}
                    }
                    $success = 'Requirement added successfully.';
                }
                header('Location: admin_department_requirements.php?dept=' . $deptId . '&success=' . urlencode($success));
                exit;
            } catch (PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) $_POST['id'];
        $reqStmt = $pdo->prepare('SELECT department_id, category, document_type FROM department_requirements WHERE id = ?');
        $reqStmt->execute([$id]);
        $req = $reqStmt->fetch();

        if ($req) {
            $pdo->prepare('DELETE FROM department_requirements WHERE id=?')->execute([$id]);
            logAudit($pdo, 'delete', "Requirement deleted id=$id", 'department_requirement', $id);
            
            $ph = getProgramHeadForDepartment($pdo, $req['department_id']);
            if ($ph) {
                createNotification($pdo, $ph['id'], 'Requirement Removed', "Admin deleted the requirement: {$req['category']} - {$req['document_type']}.", 'danger');
            }
        }
        header('Location: admin_department_requirements.php?dept=' . $filterDept . '&success=' . urlencode('Requirement deleted.'));
        exit;
    }
}

if (isset($_GET['success']))
    $success = $_GET['success'];

$editReq = null;
if (!empty($_GET['edit'])) {
    $editReq = $pdo->prepare('SELECT * FROM department_requirements WHERE id=?');
    $editReq->execute([(int) $_GET['edit']]);
    $editReq = $editReq->fetch();
    if ($editReq && !$filterDept)
        $filterDept = $editReq['department_id'];
}

$commonCategories = ['Curriculum Materials', 'Instructional Plans', 'Faculty Profile', 'Research Documents', 'Administrative Documents', 'Student Assessment'];

$reqSql = "SELECT dr.*, d.department_name,
  (SELECT COUNT(docs.id) FROM documents docs JOIN teacher_requirements tr ON docs.teacher_requirement_id = tr.id WHERE tr.requirement_id = dr.id) as file_count,
  (SELECT COUNT(DISTINCT tr2.id) FROM teacher_requirements tr2 WHERE tr2.requirement_id = dr.id) as total_assigned,
  (SELECT COUNT(docs.id) FROM documents docs JOIN teacher_requirements tr ON docs.teacher_requirement_id = tr.id WHERE tr.requirement_id = dr.id AND docs.status = 'approved_admin') as approved_count
FROM department_requirements dr JOIN departments d ON dr.department_id = d.id";
$reqParams = [];
$where = [];
if ($filterDept) {
    $where[] = "dr.department_id = ?";
    $reqParams[] = $filterDept;
}
$filterSem = $_GET['sem'] ?? '';
if ($filterSem) {
    $where[] = "dr.semester = ?";
    $reqParams[] = $filterSem;
}
if (!empty($where)) {
    $reqSql .= " WHERE " . implode(" AND ", $where);
}
$reqSql .= " ORDER BY d.department_name, dr.semester, dr.category";
$reqStmt = $pdo->prepare($reqSql);
$reqStmt->execute($reqParams);
$groupedRequirements = [];
foreach ($reqStmt->fetchAll() as $req) {
    $groupedRequirements[$req['department_name']][] = $req;
}

ob_start();
$pageTitle = 'Department Requirements';
?><style>
:root {
    --primary: #2563eb;
    --primary-dark: #1d4ed8;
    --primary-light: #eff6ff;
    --danger: #dc2626;
    --warning: #d97706;
    --success: #059669;
    --white: #ffffff;
    --gray-50: #f8fafc;
    --gray-100: #f1f5f9;
    --gray-200: #e2e8f0;
    --gray-300: #cbd5e1;
    --gray-600: #475569;
    --gray-700: #334155;
    --gray-800: #1e293b;
    --gray-900: #0f172a;
    --border: #e2e8f0;
    --shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    --shadow-md: 0 4px 12px rgba(0, 0, 0, 0.1);
    --radius: 8px;
    --radius-lg: 12px;
    --transition: 0.2s ease;
    --spacing-xs: 0.25rem;
    --spacing-sm: 0.5rem;
    --spacing-md: 1rem;
    --spacing-lg: 1.5rem;
    --spacing-xl: 2rem;
    --touch-target: 44px;
}

*,
*::before,
*::after {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    font-size: 14px;
    line-height: 1.6;
    color: var(--gray-800);
    background: var(--gray-50);
    -webkit-font-smoothing: antialiased;
    min-height: 100vh;
}

/* Skip to content link for accessibility */
.skip-link {
    position: absolute;
    top: -40px;
    left: 6px;
    background: var(--primary);
    color: white;
    padding: 8px;
    z-index: 10000;
    text-decoration: none;
    border-radius: var(--radius);
}

.skip-link:focus {
    top: 6px;
}

/* Enhanced focus styles - accessible and visible */
:focus-visible {
    outline: 3px solid var(--primary);
    outline-offset: 2px;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
}

:focus {
    outline: none;
}

/* Essential Utility for Top Navbar/Main Layout */
.main-content {
    margin-left: 280px;
    min-height: 100vh;
    transition: margin-left var(--transition);
    display: flex;
    flex-direction: column;
    gap: var(--spacing-lg);
}

body.sidebar-collapsed .main-content {
    margin-left: 80px;
}

.top-navbar {
    background: var(--white);
    height: 70px;
    padding: 0 1.5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 100;
    border-bottom: 1px solid var(--border);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
}

.page-title {
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--gray-900);
    letter-spacing: -0.02em;
}

.navbar-right {
    display: flex;
    align-items: center;
    gap: 1.25rem;
    position: relative;
}

.notif-btn {
    position: relative;
    background: var(--gray-100);
    border: none;
    width: var(--touch-target);
    height: var(--touch-target);
    border-radius: var(--radius-lg);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 1.1rem;
    transition: var(--transition);
    color: var(--gray-700);
}

.notif-btn:hover {
    background: var(--gray-200);
    transform: translateY(-1px);
}

.notif-btn:active {
    transform: scale(0.95);
}

.notif-count {
    position: absolute;
    top: 0;
    right: 0;
    background: var(--danger);
    color: var(--white);
    font-size: 0.65rem;
    font-weight: 700;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid var(--white);
}

.user-menu {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.4rem 0.75rem;
    border-radius: var(--radius-lg);
    background: var(--gray-50);
    border: 1px solid var(--border);
    cursor: default;
}

.user-menu .avatar {
    width: 30px;
    height: 30px;
    background: linear-gradient(135deg, var(--primary) 0%, #3b82f6 100%);
    color: var(--white);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.8rem;
    font-weight: 700;
    flex-shrink: 0;
}

.user-menu span {
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--gray-800);
}

/* Enhanced Alert Styles */
.alert {
    padding: 1rem 1.25rem;
    border-radius: var(--radius-lg);
    margin-bottom: var(--spacing-lg);
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    transition: var(--transition);
    animation: slideIn 0.3s ease-out;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #6ee7b7;
}

.alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-8px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Enhanced Card Styles */
.card {
    background: var(--white);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    overflow: hidden;
    transition: box-shadow var(--transition);
}

.card:hover {
    box-shadow: var(--shadow-md);
}

.card-header {
    padding: 1.25rem 1.5rem;
    border-bottom: 1px solid var(--border);
    background: var(--gray-50);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-header h3 {
    font-size: 1.1rem;
    margin: 0;
    color: var(--gray-900);
    font-weight: 700;
}

.card-content {
    padding: 1.5rem;
}

.card-content.no-padding {
    padding: 0;
}

/* Enhanced Form Grid - Mobile Responsive */
.form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.25rem;
    margin-bottom: 1.25rem;
}

@media (max-width: 768px) {
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .main-content {
        margin-left: 0;
    }
    
    body:not(.sidebar-collapsed) .main-content {
        margin-left: 0;
    }
}

.form-group {
    margin-bottom: 1rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--gray-600);
}

/* Required field indicator */
.required::after {
    content: " *";
    color: var(--danger);
}

.form-control {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    font-size: 0.9rem;
    box-sizing: border-box;
    background: var(--white);
    transition: var(--transition);
    min-height: var(--touch-target);
}

.form-control:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
}

.form-control:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Enhanced Select and Input Styles */
select, 
input[type="text"],
input[type="date"],
input[type="number"],
textarea {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    font-size: 0.9rem;
    background: var(--white);
    transition: var(--transition);
    min-height: var(--touch-target);
}

select:focus,
input:focus,
textarea:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
}

/* Filter Bar - Enhanced */
.filter-card {
    background: var(--white);
    padding: 1.25rem;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    display: flex;
    gap: 1rem;
    align-items: flex-end;
    flex-wrap: wrap;
    box-shadow: var(--shadow);
}

.filter-group {
    flex: 1;
    min-width: 200px;
}

.filter-group label {
    font-size: 0.8rem;
    font-weight: 700;
    color: #64748b;
    display: block;
    margin-bottom: 0.5rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Enhanced Data Table */
.data-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    background: var(--white);
    border-radius: var(--radius);
    overflow: hidden;
    box-shadow: var(--shadow);
}

.data-table th {
    position: sticky;
    top: 0;
    background: var(--gray-50);
    z-index: 1;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    padding: 1rem;
    text-align: left;
    font-size: 0.75rem;
    text-transform: uppercase;
    color: var(--gray-600);
    border-bottom: 2px solid var(--border);
    font-weight: 700;
}

.data-table td {
    padding: 1rem;
    border-bottom: 1px solid var(--gray-100);
    vertical-align: middle;
}

.data-table tbody tr {
    transition: background var(--transition);
}

.data-table tbody tr:hover {
    background-color: var(--gray-50);
}

.data-table tbody tr:focus-within {
    background-color: #dbeafe;
    outline: 2px solid var(--primary);
    outline-offset: -2px;
}

/* Enhanced Badge and Status */
.badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.375rem 0.75rem;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
    min-height: 24px;
    min-width: 24px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.375rem 0.75rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 700;
    white-space: nowrap;
    min-height: var(--touch-target);
}

.status-active {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #6ee7b7;
}

.status-expiring {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fcd34d;
}

.status-expired {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.status-complete {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #6ee7b7;
}

.requirement-completed {
    background-color: #f0fdf4;
}

/* Button System - Enhanced */
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 0.65rem 1.25rem;
    border-radius: var(--radius-lg);
    font-weight: 600;
    font-size: 0.875rem;
    cursor: pointer;
    transition: all 0.2s ease;
    border: 1px solid transparent;
    text-decoration: none;
    min-height: var(--touch-target);
    min-width: var(--touch-target);
    position: relative;
    overflow: hidden;
}

.btn:active {
    transform: scale(0.95);
}

.btn-primary {
    background: var(--primary);
    color: white;
    box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2);
}

.btn-primary:hover {
    background: var(--primary-dark);
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(37, 99, 235, 0.3);
}

.btn-secondary {
    background: #f8fafc;
    color: var(--gray-700);
    border-color: var(--border);
}

.btn-secondary:hover {
    background: #f1f5f9;
    transform: translateY(-1px);
}

.btn-danger {
    background: var(--white);
    color: var(--danger);
    border-color: #fecaca;
}

.btn-danger:hover {
    background: var(--danger);
    color: white;
}

.btn-sm {
    padding: 0.4rem 0.8rem;
    font-size: 0.8rem;
    min-height: 36px;
}

.btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    padding: 0;
    border-radius: 50%;
    background: var(--gray-100);
    border: 1px solid var(--border);
    cursor: pointer;
    transition: var(--transition);
}

.btn-icon:hover {
    background: var(--gray-200);
    transform: scale(1.05);
}

.btn-icon svg {
    width: 18px;
    height: 18px;
}

/* Enhanced Table Actions */
.table-actions {
    display: flex;
    gap: 0.5rem;
    justify-content: flex-end;
    flex-wrap: wrap;
}

.table-actions .btn-sm {
    min-width: unset;
}

/* Loading State */
.loading {
    opacity: 0.6;
    pointer-events: none;
}

.loading::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 20px;
    height: 20px;
    margin: -10px 0 0 -10px;
    border: 2px solid var(--gray-200);
    border-top-color: var(--primary);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Enhanced Modal/Overlay */
.overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 999;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s ease;
    pointer-events: none;
}

.overlay.show {
    opacity: 1;
    pointer-events: all;
}

/* Enhanced Form Validation */
.form-error {
    color: var(--danger);
    font-size: 0.75rem;
    margin-top: 0.25rem;
    display: block;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-4px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Enhanced Progress/Status Bar */
.progress-bar {
    width: 100%;
    height: 8px;
    background: var(--gray-100);
    border-radius: 4px;
    overflow: hidden;
    margin: 0.5rem 0;
}

.progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--primary), var(--primary-light));
    transition: width 0.5s ease;
}

/* Responsive Typography */
h1 { font-size: 1.875rem; line-height: 1.2; }
h2 { font-size: 1.5rem; line-height: 1.3; }
h3 { font-size: 1.25rem; line-height: 1.4; }
p  { line-height: 1.7; }
small { line-height: 1.5; }

/* Enhanced Utility Classes */
.text-center { text-align: center; }
.text-left { text-align: left; }
.text-right { text-align: right; }

.mt-xs { margin-top: var(--spacing-xs); }
.mt-sm { margin-top: var(--spacing-sm); }
.mt-md { margin-top: var(--spacing-md); }
.mt-lg { margin-top: var(--spacing-lg); }
.mt-xl { margin-top: var(--spacing-xl); }

.mb-xs { margin-bottom: var(--spacing-xs); }
.mb-sm { margin-bottom: var(--spacing-sm); }
.mb-md { margin-bottom: var(--spacing-md); }
.mb-lg { margin-bottom: var(--spacing-lg); }
.mb-xl { margin-bottom: var(--spacing-xl); }

.p-xs { padding: var(--spacing-xs); }
.p-sm { padding: var(--spacing-sm); }
.p-md { padding: var(--spacing-md); }
.p-lg { padding: var(--spacing-lg); }
.p-xl { padding: var(--spacing-xl); }

/* Enhanced Dropdown */
.dropdown {
    position: relative;
    display: inline-block;
}

.dropdown-menu {
    display: none;
    position: absolute;
    right: 0;
    top: 100%;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-md);
    min-width: 200px;
    z-index: 1000;
    padding: 0.5rem 0;
}

.dropdown:hover .dropdown-menu {
    display: block;
    animation: fadeIn 0.2s ease;
}

.dropdown-item {
    display: block;
    width: 100%;
    padding: 0.75rem 1.25rem;
    text-align: left;
    background: none;
    border: none;
    cursor: pointer;
    transition: background var(--transition);
    font-size: 0.9rem;
}

.dropdown-item:hover,
.dropdown-item:focus {
    background: var(--gray-100);
    outline: none;
}

/* Print Styles */
@media print {
    .top-navbar, .sidebar, .notif-dropdown {
        display: none;
    }
    
    .main-content {
        margin-left: 0;
    }
    
    .card {
        box-shadow: none;
        border: 1px solid var(--border);
    }

</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<?php if ($error): ?>
    <div class="alert alert-danger">⚠️ <?= sanitize($error) ?></div><?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success">✅ <?= sanitize($success) ?></div><?php endif; ?>

<div class="overview-grid">
    <div class="card">
        <div class="card-header">
            <h3><?= $editReq ? '✏️ Edit Requirement' : ' Add Requirement' ?></h3>
            <?php if ($editReq): ?>
                <a href="admin_department_requirements.php?dept=<?= $filterDept ?>"
                    class="btn btn-sm btn-secondary">Cancel</a>
            <?php endif; ?>
        </div>
        <div class="card-content">
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $editReq ? 'edit' : 'add' ?>">
                <?php if ($editReq): ?><input type="hidden" name="id" value="<?= $editReq['id'] ?>"><?php endif; ?>

<div class="form-row">
                    <div class="form-group">
                        <label for="department_id">Target Department <span class="required">*</span></label>
                        <select name="department_id" id="department_id" class="form-control" required style="min-height: var(--touch-target);" aria-describedby="dept-help">
                            <option value="">-- Select --</option>
                            <?php foreach ($departments as $d): ?>
                            <option value="<?= $d['id'] ?>" <?= (($editReq['department_id'] ?? $filterDept) == $d['id']) ? 'selected' : '' ?>>
                                <?= sanitize($d['department_name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <small id="dept-help" class="form-error">Select the department for this requirement</small>
                    </div>
                    <div class="form-group">
                        <label for="semester">School Semester</label>
                        <select name="semester" id="semester" class="form-control" style="min-height: var(--touch-target);">
                            <option value="First Semester" <?= ($editReq['semester'] ?? '') == 'First Semester' ? 'selected' : '' ?>>First Semester</option>
                            <option value="Second Semester" <?= ($editReq['semester'] ?? '') == 'Second Semester' ? 'selected' : '' ?>>Second Semester</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="category">Document Category</label>
                        <input type="text" name="category" id="category" class="form-control" list="categoryList" value="<?= sanitize($editReq['category'] ?? '') ?>" placeholder="e.g. Curriculum Materials" style="min-height: var(--touch-target);" aria-describedby="category-help">
                        <datalist id="categoryList">
                            <?php foreach ($commonCategories as $cat): ?>
                            <option value="<?= $cat ?>"><?= $cat ?></option>
                            <?php endforeach; ?>
                        </datalist>
                        <small id="category-help" class="form-error">Enter or select a document category</small>
                    </div>
                    <div class="form-group">
                        <label for="document_type">Requirement Title <span class="required">*</span></label>
                        <input type="text" name="document_type" id="document_type" class="form-control" required value="<?= sanitize($editReq['document_type'] ?? '') ?>" placeholder="e.g. Course Syllabus" style="min-height: var(--touch-target);" aria-describedby="req-help">
                        <small id="req-help" class="form-error">Enter the requirement title</small>
                    </div>
                    <div class="form-group">
                        <label for="expiration_date">Deadline Date</label>
                        <input type="date" name="expiration_date" id="expiration_date" class="form-control" value="<?= sanitize($editReq['expiration_date'] ?? '') ?>" style="min-height: var(--touch-target);">
                    </div>
                </div>

                <div
                    style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border); padding-top: var(--spacing-lg);">
                    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-size: 0.9rem;">
                        <input type="checkbox" name="mandatory" value="1" 
                               <?= !empty($editReq['mandatory']) ? 'checked' : '' ?> 
                               style="width: 18px; height: 18px; cursor: pointer;">
                        <span>Mark as Mandatory</span>
                    </label>
                    <button type="submit" class="btn btn-primary" style="min-height: var(--touch-target); min-width: 180px;" id="submitBtn">
                        <span id="btn-text"><?= $editReq ? 'Update Requirement' : 'Save Requirement' ?></span>
                        <span id="btn-loader" style="display:none;width:16px;height:16px;border:2px solid transparent;border-top-color:currentColor;border-radius:50%;animation:spin 0.8s linear infinite;"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

<form method="GET" class="filter-card">
    <div class="filter-group">
        <label style="font-size: 0.8rem; font-weight: 700; color: #64748b;">DEPARTMENT</label>
        <select name="dept" class="form-control" onchange="this.form.submit()">
            <option value="">All Departments</option>
            <?php foreach ($departments as $d): ?>
            <option value="<?= $d['id'] ?>" <?= $filterDept == $d['id'] ? 'selected' : '' ?>>
                <?= sanitize($d['department_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label style="font-size: 0.8rem; font-weight: 700; color: #64748b;">SEMESTER</label>
        <select name="sem" class="form-control" onchange="this.form.submit()">
            <option value="">All Semesters</option>
            <option value="First Semester" <?= ($_GET['sem'] ?? '') == 'First Semester' ? 'selected' : '' ?>>First Semester</option>
            <option value="Second Semester" <?= ($_GET['sem'] ?? '') == 'Second Semester' ? 'selected' : '' ?>>Second Semester</option>
        </select>
    </div>
    <a href="admin_department_requirements.php" class="btn btn-secondary">Reset</a>
</form>

    <?php foreach ($groupedRequirements as $deptName => $docs): ?>
        <div class="card">
            <div class="card-header">
                <h3> <?= sanitize($deptName) ?> <span class="badge"
                        style="background:#e2e8f0; color:#475569;"><?= count($docs) ?> Reqs</span></h3>
            </div>
            <div class="card-content no-padding">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Requirement</th>
                            <th>Sem</th>
                            <th style="text-align:center">Mandatory</th>
                            <th>Deadline</th>
                            <th style="text-align:center">Status</th>
                            <th style="text-align:right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($docs as $req):
                            $totalAssigned = (int) ($req['total_assigned'] ?? 0);
                            $approvedCount = (int) ($req['approved_count'] ?? 0);
                            $completed = $req['file_count'] > 0;
                            $reqStatus = $req['status'] ?? 'active';
                            $isExpired = ($reqStatus === 'expired');
                            $isExpiring = ($reqStatus === 'expiring');
                            $isComplete = $totalAssigned > 0 && $approvedCount >= $totalAssigned;
                            $isPartial = $approvedCount > 0 && $approvedCount < $totalAssigned; ?>
                            <tr class="<?= $completed ? 'requirement-completed' : '' ?>">
                                <td>
                                    <div style="font-weight: 600;"><?= sanitize($req['document_type']) ?></div>
                                    <small style="color: #94a3b8;"><?= sanitize($req['category']) ?></small>
                                </td>
                                <td><?= sanitize($req['semester']) ?></td>
                                <td style="text-align:center">
                                    <span class="badge"
                                        style="<?= $req['mandatory'] ? 'background:#fee2e2; color:#991b1b' : 'background:#f1f5f9; color:#64748b' ?>">
                                        <?= $req['mandatory'] ? 'YES' : 'NO' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($req['expiration_date']): ?>
                                        <span
                                            style="<?= $isExpired ? 'color:#e53e3e; font-weight:700' : ($isExpiring ? 'color:#f59e0b; font-weight:700' : '') ?>">
                                            <?= date('M j, Y', strtotime($req['expiration_date'])) ?>
                                        </span>
                                    <?php else: ?>—<?php endif; ?>
                                </td>
                                <td style="text-align:center">
                                    <?php if ($isExpired): ?>
                                        <span class="badge" style="background:#fee2e2; color:#991b1b">Expired</span>
                                    <?php elseif ($isExpiring): ?>
                                        <span class="badge" style="background:#fef3c7; color:#92400e">Expiring</span>
                                    <?php elseif ($isComplete): ?>
                                        <span class="badge" style="background:#d1fae5; color:#065f46">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            Complete
                                        </span>
                                    <?php elseif ($isPartial): ?>
                                        <span class="badge" style="background:#dbeafe; color:#1e40af">Partial</span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#d1fae5; color:#065f46">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right">
                                    <div style="display:flex; gap:0.5rem; justify-content:flex-end">
                                        <?php if ($isExpired): ?>
                                            <a href="?edit=<?= $req['id'] ?>&dept=<?= $filterDept ?>"
                                                class="btn btn-sm btn-primary">Update</a>
                                        <?php else: ?>
                                            <a href="?edit=<?= $req['id'] ?>&dept=<?= $filterDept ?>"
                                                class="btn btn-sm btn-secondary">✏️</a>
                                        <?php endif; ?>
                                        <form method="POST" onsubmit="return confirm('Delete this?')">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete"><input type="hidden" name="id"
                                                value="<?= $req['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">🗑</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php include 'includes/footer.php'; ?>