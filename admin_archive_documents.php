<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// Auto-Archive expired approved documents
autoArchiveDocuments($pdo);

if (!is_dir(UPLOAD_PATH . 'archived')) {
    mkdir(UPLOAD_PATH . 'archived', 0755, true);
}

$success = '';
$error = '';

// Handle permanent delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ? AND archived = 1 AND status = "approved_admin"');
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    
    if ($doc) {
        $filePath = UPLOAD_PATH . $doc['file_path'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        $pdo->prepare('DELETE FROM documents WHERE id = ?')->execute([$id]);
        logAudit($pdo, 'delete_archived', 'Archived document permanently deleted: ' . $doc['title'], 'document', $id);
        $success = "Document permanently deleted.";
    }
}

// Handle unarchive
if (isset($_GET['unarchive']) && is_numeric($_GET['unarchive'])) {
    $id = (int) $_GET['unarchive'];
    $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ? AND archived = 1 AND status = "approved_admin"');
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    
    if ($doc) {
        $oldPath = UPLOAD_PATH . $doc['file_path'];
        $filename = basename($doc['file_path']);
        $newRelativePath = $filename;
        $newFullPath = UPLOAD_PATH . $newRelativePath;
        
        if (file_exists($oldPath)) {
            if (rename($oldPath, $newFullPath)) {
                $pdo->prepare('UPDATE documents SET file_path = ?, archived = 0, expiry_date = NULL, validity_status = NULL WHERE id = ?')
                    ->execute([$newRelativePath, $id]);
                logAudit($pdo, 'unarchive', 'Document restored from archive: ' . $doc['title'], 'document', $id);
                
                // Notify Program Head
                $ph = getProgramHeadForDepartment($pdo, $doc['department_id']);
                if ($ph) {
                    createNotification($pdo, $ph['id'], 'Document Restored', "Admin restored '{$doc['title']}' from archives.", 'info', $id);
                }

                $success = "Document successfully restored from archive.";
            } else {
                $error = "Failed to move file back to main uploads.";
            }
        } else {
            $pdo->prepare('UPDATE documents SET archived = 0, expiry_date = NULL, validity_status = NULL WHERE id = ?')->execute([$id]);
            $success = "Document status updated (original file was missing).";
        }
    }
}

$filterDept = isset($_GET['dept']) && is_numeric($_GET['dept']) ? (int) $_GET['dept'] : null;
$search = trim($_GET['search'] ?? '');

// Fetch archived docs - only approved documents
$where = ['d.archived = 1', "d.status = 'approved_admin'"];
$params = [];
if ($filterDept) {
    $where[] = 'd.department_id = ?';
    $params[] = $filterDept;
}
if ($search) {
    $where[] = '(d.title LIKE ? OR d.category LIKE ? OR d.document_type LIKE ?)';
    $searchTerm = "%$search%";
    $params[] = $searchTerm; $params[] = $searchTerm; $params[] = $searchTerm;
}

$whereClause = 'WHERE ' . implode(' AND ', $where);
$archivedDocs = $pdo->prepare("
    SELECT d.*, dep.department_name
    FROM documents d
    JOIN departments dep ON d.department_id = dep.id
    $whereClause
    ORDER BY dep.department_name ASC, d.upload_date DESC
");
$archivedDocs->execute($params);
$archivedDocs = $archivedDocs->fetchAll();

$groupedDocs = [];
foreach ($archivedDocs as $doc) {
    $groupedDocs[$doc['department_name']][] = $doc;
}

$departments = $pdo->query('SELECT * FROM departments ORDER BY department_name')->fetchAll();

$pageTitle = 'Document Archives';

ob_start();
?>
<style>
/* Page-Specific Styles for Document Archives */
.dashboard-container { max-width: 1400px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem; }

/* Alerts */
.alert { padding: 1rem 1.25rem; border-radius: 10px; margin-bottom: 1.5rem; font-weight: 600; display: flex; align-items: center; gap: 0.75rem; font-size: 0.85rem; }
.alert-success { background: #ecfdf5; color: #059669; border: 1px solid rgba(16,185,129,0.2); }
.alert-danger { background: #fef2f2; color: #dc2626; border: 1px solid rgba(239,68,68,0.2); }

/* Stats Grid & Cards */
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1.25rem; margin-bottom: 2rem; }
.stat-card { background: var(--white); border-radius: 12px; padding: 1.5rem; display: flex; align-items: center; gap: 1.25rem; border: 1px solid var(--border); box-shadow: 0 1px 2px rgba(0,0,0,0.05); transition: 0.25s; }
.stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); border-color: var(--primary-light); }
.stat-icon { width: 52px; height: 52px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; flex-shrink: 0; }
.stat-card h3 { font-size: 1.75rem; font-weight: 800; color: var(--gray-900); line-height: 1; margin: 0; }
.stat-card p { font-size: 0.85rem; color: var(--text-light); font-weight: 500; margin: 0.25rem 0 0 0; }

/* Filter Bar */
.filter-card { background: var(--white); border-radius: 12px; padding: 1.25rem 1.5rem; border: 1px solid var(--border); box-shadow: 0 1px 2px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
.filter-form { display: flex; gap: 1.25rem; align-items: flex-end; flex-wrap: wrap; }
.filter-group { flex: 1; min-width: 200px; display: flex; flex-direction: column; gap: 0.5rem; }
.filter-group label { font-size: 0.85rem; font-weight: 600; color: var(--gray-600); }
.form-control { width: 100%; padding: 0.75rem 1rem; border: 1.5px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 0.9rem; transition: all 0.2s; background: var(--white); }
.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1); }

/* Main Cards */
.card { background: var(--white); border-radius: 12px; border: 1px solid var(--border); box-shadow: 0 1px 2px rgba(0,0,0,0.05); display: flex; flex-direction: column; overflow: hidden; margin-bottom: 1.5rem; }
.card-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: #fafafa; }
.card-header h3 { font-size: 1.1rem; font-weight: 800; color: var(--gray-900); margin: 0; display: flex; align-items: center; gap: 0.5rem; }
.card-content { padding: 1.5rem; flex: 1; }
.card-content.no-padding { padding: 0 !important; }

/* Table */
.table-responsive { width: 100%; overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.data-table th { background: #f8fafc; padding: 1rem 1.5rem; text-align: left; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: var(--text-light); letter-spacing: 0.05em; border-bottom: 1px solid var(--border); }
.data-table td { padding: 1rem 1.5rem; border-bottom: 1px solid var(--gray-100); vertical-align: middle; }
.data-table tr:hover { background: #fcfcfc; }
.data-table tr:last-child td { border-bottom: none; }

/* Buttons & Badges */
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.625rem 1.25rem; border-radius: 10px; font-size: 0.875rem; font-weight: 600; cursor: pointer; transition: all 0.2s ease; border: 1px solid transparent; text-decoration: none; line-height: 1; }
.btn-sm { padding: 0.4rem 0.8rem; font-size: 0.8rem; border-radius: 8px; }
.btn-primary { background: var(--primary); color: white; }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-1px); }
.btn-secondary { background: var(--gray-100); color: var(--gray-700); border-color: var(--gray-200); }
.btn-secondary:hover { background: var(--gray-200); }
.btn-danger { background: var(--danger); color: white; }
.btn-danger:hover { background: #dc2626; transform: translateY(-1px); }
.btn-success { background: #10b981; color: white; }
.btn-success:hover { background: #059669; transform: translateY(-1px); }
.btn-group { display: flex; align-items: center; gap: 0.5rem; }
.btn-group.right { justify-content: flex-end; }

.badge { display: inline-flex; align-items: center; padding: 0.35rem 0.8rem; border-radius: 99px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
.badge-submitted { background: var(--info-light, #eff6ff); color: var(--info-dark, #0284c7); }
.badge-pending { background: var(--gray-100); color: var(--gray-600); }

/* Empty state */
.empty-state { text-align: center; padding: 3rem 1.5rem; color: var(--text-light); }
.empty-state-icon { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; }

/* Helpers */
.flex { display: flex; }
.items-center { align-items: center; }
.gap-2 { gap: 0.5rem; }
.text-xs { font-size: 0.75rem; }
.text-right { text-align: right; }
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<?php if ($success): ?><div class="alert alert-success">✅ <?= sanitize($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger">❌ <?= sanitize($error) ?></div><?php endif; ?>


<div class="filter-card">
    <form method="GET" class="filter-form">
        <div class="filter-group">
            <label>Department</label>
            <select name="dept" class="form-control" onchange="this.form.submit()">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= ($filterDept == $d['id'] ? 'selected' : '') ?>><?= sanitize($d['department_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group" style="flex: 2;">
            <label>Search Archives</label>
            <input type="text" name="search" class="form-control" placeholder="Search by title, category, or type..." value="<?= sanitize($search) ?>">
        </div>
        <div class="filter-group" style="flex: 0; min-width: auto; display: flex; flex-direction: row; gap: 0.5rem;">
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="admin_archive_documents.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</div>

<?php if (empty($groupedDocs)): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-icon">📂</div>
            <p>No archived documents found matching your filters.</p>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($groupedDocs as $deptName => $docs): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="flex items-center gap-2">🏛️ <?= sanitize($deptName) ?></h3>
                <span class="badge badge-submitted text-xs"><?= count($docs) ?> items</span>
            </div>
            <div class="card-content no-padding">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Document Info</th>
                                <th>Category</th>
                                <th>Academic Year</th>
                                <th>Date Archived</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($docs as $doc): ?>
                            <tr>
                                <td>
                                    <div style="font-weight: 600;"><?= sanitize($doc['title']) ?></div>
                                    <small style="color: var(--text-light);"><?= sanitize($doc['document_type']) ?></small>
                                </td>
                                <td>
                                    <span class="badge badge-pending"><?= sanitize($doc['category']) ?></span>
                                </td>
                                <td><?= sanitize($doc['academic_year'] ?? '—') ?></td>
                                <td>
                                    <div style="font-size: 0.85rem; color: var(--text-light);"><?= date('M j, Y', strtotime($doc['upload_date'])) ?></div>
                                </td>
                                <td class="text-right">
                                    <div class="btn-group right">
                                        <button class="btn btn-sm btn-secondary view-btn" data-id="<?= $doc['id'] ?>" data-type="document" data-title="<?= sanitize($doc['title'] ?? 'Document') ?>" data-filename="<?= sanitize($doc['filename'] ?? '') ?>" title="View Document">👁</button>
                                        <a href="?unarchive=<?= $doc['id'] ?>" class="btn btn-sm btn-success" title="Restore Document" onclick="return confirm('Restore this document to active repository?')">✓</a>
                                        <a href="?delete=<?= $doc['id'] ?>" class="btn btn-sm btn-danger" title="Permanently Delete" onclick="return confirm('Warning: This will permanently delete the file. Continue?')">🗑</a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<script>
    // View buttons are handled by the universal modal viewer in footer.php
    // No need for local handlers - the global event delegation handles all .view-btn clicks
</script>

<?php include 'includes/footer.php'; ?>