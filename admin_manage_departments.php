<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// Manage departments: add/edit/delete
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['department_name'] ?? '');
        $code = trim($_POST['department_code'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;

        if (empty($name)) {
            $error = 'Department name is required.';
        } else {
            try {
                if ($id) {
                    $pdo->prepare('UPDATE departments SET department_name=?, department_code=?, description=? WHERE id=?')
                        ->execute([$name, $code, $description, $id]);
                    logAudit($pdo, 'edit', "Dept updated: $name", 'department', $id);
                    $success = "Department updated successfully.";
                } else {
                    $pdo->prepare('INSERT INTO departments (department_name, department_code, description) VALUES (?, ?, ?)')
                        ->execute([$name, $code, $description]);
                    $newId = (int) $pdo->lastInsertId();
                    logAudit($pdo, 'create', "Dept created: $name", 'department', $newId);
                    $success = "Department created successfully.";
                }
            } catch (PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) $_POST['id'];
        $stmt = $pdo->prepare("SELECT department_name FROM departments WHERE id=?");
        $stmt->execute([$id]);
        $deptName = $stmt->fetchColumn();

        $pdo->prepare('DELETE FROM departments WHERE id=?')->execute([$id]);
        logAudit($pdo, 'delete', "Dept deleted: $deptName", 'department', $id);
        $success = 'Department deleted successfully.';
    }
}

$editDept = null;
if (!empty($_GET['edit'])) {
    $editDept = $pdo->prepare('SELECT * FROM departments WHERE id=?');
    $editDept->execute([(int) $_GET['edit']]);
    $editDept = $editDept->fetch();
}

$departments = $pdo->query("
    SELECT d.*,
           (SELECT COUNT(*) FROM users WHERE department_id=d.id AND role='department') AS ph_count,
           (SELECT COUNT(*) FROM department_requirements WHERE department_id=d.id) AS req_count
    FROM departments d ORDER BY d.department_name
")->fetchAll();

$pageTitle = 'Manage Departments';

ob_start();
?>
<style>
    /* Refined Vertical Layout Styles */
    :root {
        --primary: #197B65;
        --primary-light: #E8F4F1;
        --primary-dark: #125A4A;
        --white: #FFFFFF;
        --bg-body: #F4F7F6;
        --border: #E2E8F0;
        --gray-900: #1A202C;
        --gray-700: #4A5568;
        --text-main: #2D3748;
        --text-light: #718096;
    }

    .dashboard-container {
        max-width: 1200px;
        margin: 2rem auto;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        padding: 0 1rem;
    }

    /* Vertically Stacked Grid */
    .overview-grid {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    .card {
        background: var(--white);
        border-radius: 16px;
        border: 1px solid var(--border);
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
        overflow: hidden;
    }

    .card-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: #FAFAFA;
    }

    .card-header h3 {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
    }

    .card-content {
        padding: 1.5rem;
    }

    .card-content.no-padding {
        padding: 0;
    }

    /* Form Layout Improvements */
    .form-row {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 1.25rem;
        margin-bottom: 1.25rem;
    }

    @media (max-width: 768px) {
        .form-row {
            grid-template-columns: 1fr;
        }
    }

    .form-group {
        margin-bottom: 1.25rem;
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
        border: 1px solid var(--border);
        border-radius: 8px;
        font-size: 0.9rem;
        transition: all 0.2s;
        background: #FAFAFA;
        box-sizing: border-box;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(25, 123, 101, 0.1);
    }

    /* Alerts */
    .alert {
        padding: 1rem 1.25rem;
        border-radius: 10px;
        margin-bottom: 1rem;
        font-weight: 500;
        font-size: 0.9rem;
    }

    .alert-success {
        background: #ECFDF5;
        color: #065F46;
        border: 1px solid rgba(16, 185, 129, 0.2);
    }

    .alert-danger {
        background: #FEF2F2;
        color: #991B1B;
        border: 1px solid rgba(239, 68, 68, 0.2);
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.7rem 1.25rem;
        border-radius: 8px;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
        border: 1px solid transparent;
        text-decoration: none;
    }

    .btn-sm {
        padding: 0.5rem 0.8rem;
        font-size: 0.8rem;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }

    .btn-primary:hover {
        background: var(--primary-dark);
    }

    .btn-secondary {
        background: #fff;
        color: var(--gray-700);
        border-color: var(--border);
    }

    .btn-secondary:hover {
        background: #F8FAFC;
    }

    .btn-danger {
        background: #fff;
        color: #E53E3E;
        border-color: #FED7D7;
    }

    .btn-danger:hover {
        background: #E53E3E;
        color: #fff;
    }

    /* Table */
    .table-responsive {
        width: 100%;
        overflow-x: auto;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
    }

    .data-table th {
        background: #F8FAFC;
        padding: 1rem 1.5rem;
        text-align: left;
        font-size: 0.8rem;
        color: var(--text-light);
        border-bottom: 1px solid var(--border);
    }

    .data-table td {
        padding: 1rem 1.5rem;
        border-bottom: 1px solid #F1F5F9;
        font-size: 0.9rem;
    }

    .data-table tr:hover {
        background: #FAFAFA;
    }

    .badge {
        padding: 0.35rem 0.7rem;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .badge-submitted {
        background: var(--primary-light);
        color: var(--primary-dark);
    }

    .badge-pending {
        background: #F1F5F9;
        color: #475569;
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
            <h3><?= $editDept ? '✏️ Edit Department' : 'Add New Department' ?></h3>
            <?php if ($editDept): ?>
                <a href="admin_manage_departments.php" class="btn btn-sm btn-secondary">Cancel</a>
            <?php endif; ?>
        </div>
        <div class="card-content">
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $editDept ? 'edit' : 'add' ?>">
                <?php if ($editDept): ?><input type="hidden" name="id" value="<?= $editDept['id'] ?>"><?php endif; ?>

                <div class="form-row">
                    <div class="form-group">
                        <label>Department Name <span style="color:var(--danger)">*</span></label>
                        <input type="text" name="department_name" class="form-control" required
                            value="<?= sanitize($editDept['department_name'] ?? '') ?>"
                            placeholder="e.g. College of Computer Studies">
                    </div>
                    <div class="form-group">
                        <label>Code</label>
                        <input type="text" name="department_code" class="form-control"
                            value="<?= sanitize($editDept['department_code'] ?? '') ?>" placeholder="e.g. CCS">
                    </div>
                </div>

                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="2"
                        placeholder="Optional details about this department..."><?= sanitize($editDept['description'] ?? '') ?></textarea>
                </div>

                <div
                    style="display: flex; justify-content: flex-end; border-top: 1px solid #F1F5F9; pt: 1.25rem; margin-top: 1rem; padding-top: 1.25rem;">
                    <button type="submit" class="btn btn-primary" style="min-width: 200px;">
                        <?= $editDept ? 'Update Department' : 'Create Department' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3> Registered Departments (<?= count($departments) ?>)</h3>
        </div>
        <div class="card-content no-padding">
            <?php if (empty($departments)): ?>
                <div style="text-align:center; padding: 3rem; color: var(--text-light);">No departments found.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Department Name</th>
                                <th>Code</th>
                                <th style="text-align: center;">Ph</th>
                                <th style="text-align: center;">Reqs</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($departments as $d): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600; color: var(--gray-900);">
                                            <?= sanitize($d['department_name']) ?>
                                        </div>
                                        <?php if ($d['description']): ?>
                                            <div style="font-size: 0.8rem; color: var(--text-light);">
                                                <?= sanitize($d['description']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <code
                                            style="background: #F1F5F9; padding: 2px 6px; border-radius: 4px;"><?= sanitize($d['department_code'] ?: '—') ?></code>
                                    </td>
                                    <td style="text-align: center;">
                                        <span class="badge badge-submitted">👤 <?= $d['ph_count'] ?></span>
                                    </td>
                                    <td style="text-align: center;">
                                        <span class="badge badge-pending">📋 <?= $d['req_count'] ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                                            <a href="?edit=<?= $d['id'] ?>" class="btn btn-sm btn-secondary" title="Edit">✏️</a>
                                            <a href="admin_department_requirements.php?dept=<?= $d['id'] ?>"
                                                class="btn btn-sm btn-secondary" title="Requirements">📋</a>
                                            <form method="POST" style="margin: 0;"
                                                onsubmit="return confirm('Delete department and unlink data?')">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $d['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">🗑</button>
                                            </form>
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

<?php include 'includes/footer.php'; ?>