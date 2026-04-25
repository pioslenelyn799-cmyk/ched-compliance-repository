<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;
$filterAction = $_GET['action'] ?? '';
$filterUser = !empty($_GET['user']) ? (int)$_GET['user'] : null;

// Build conditions for WHERE clause
$conditions = [];
$params = [];

if (!empty($filterAction)) {
    $conditions[] = 'a.action LIKE ?';
    $params[] = '%' . $filterAction . '%';
}

if ($filterUser !== null) {
    $conditions[] = 'a.user_id = ?';
    $params[] = $filterUser;
}

// Build WHERE clause
$where = '';
if (!empty($conditions)) {
    $where = 'WHERE ' . implode(' AND ', $conditions);
}

// Count total rows for pagination
$totalQuery = $pdo->prepare("SELECT COUNT(*) FROM audit_trail a $where");
$totalQuery->execute($params);
$totalRows = (int)$totalQuery->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));

// Prepare main query
$sql = "
    SELECT a.*, u.name AS user_name, u.role
    FROM audit_trail a
    LEFT JOIN users u ON a.user_id = u.id
    $where
";

// Add filter for user roles or system entries
if (!empty($where)) {
    $sql .= " AND (u.role IN ('admin', 'department') OR u.id IS NULL)";
} else {
    $sql .= " WHERE (u.role IN ('admin', 'department') OR u.id IS NULL)";
}

$sql .= " ORDER BY a.created_at DESC LIMIT $perPage OFFSET $offset";

$logs = $pdo->prepare($sql);
$logs->execute($params);
$logs = $logs->fetchAll();

$allUsers = $pdo->query("SELECT id, name FROM users WHERE role IN ('admin', 'department') ORDER BY name")->fetchAll();

$pageTitle = 'Audit Trail';

ob_start();
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap');

    :root {
        --primary: #4f46e5;
        --primary-dark: #4338ca;
        --primary-light: #eef2ff;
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
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    body {
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        font-family: 'Inter', sans-serif;
        color: var(--gray-800);
        font-size: 0.875rem;
    }

    .dashboard-container {
        max-width: 1440px;
        margin: 0 auto;
        padding: -1rem;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    /* Filter Bar */
    .filter-card {
        background: var(--white);
        border-radius: var(--radius-lg);
        padding: 1rem 1.25rem;
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
        margin-bottom: 0.5rem;
    }
    .filter-form {
        display: flex;
        gap: 1rem;
        align-items: flex-end;
        flex-wrap: wrap;
    }
    .filter-group {
        flex: 1;
        min-width: 200px;
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }
    .filter-group label {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--gray-700);
    }
    .form-control {
        width: 100%;
        padding: 0.5rem 0.75rem;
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

    /* Cards */
    .card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
        overflow: hidden;
        transition: var(--transition);
        box-shadow: var(--shadow-sm);
        margin-bottom: 1rem;
    }
    .card:hover {
        box-shadow: var(--shadow-md);
    }
    .card-header {
        padding: 0.875rem 1.25rem;
        border-bottom: 1px solid var(--border);
        background: var(--white);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
    }
    .card-header h3 {
        font-size: 1rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .card-content {
        padding: 1rem;
    }
    .card-content.no-padding {
        padding: 0;
    }

    /* Table */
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
        padding: 0.75rem 1rem;
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--gray-600);
        background: var(--gray-50);
        border-bottom: 1px solid var(--border);
    }
    .data-table td {
        padding: 0.75rem 1rem;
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

    /* Buttons & Badges */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.4rem 0.8rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
        font-weight: 500;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid transparent;
        text-decoration: none;
        line-height: 1.4;
    }
    .btn-sm {
        padding: 0.3rem 0.65rem;
        font-size: 0.7rem;
    }
    .btn-primary {
        background: var(--primary);
        color: white;
    }
    .btn-primary:hover {
        background: var(--primary-dark);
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
    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.2rem 0.6rem;
        border-radius: 9999px;
        font-size: 0.7rem;
        font-weight: 600;
        line-height: 1.25;
    }
    .badge-pending {
        background: var(--gray-100);
        color: var(--gray-600);
    }
    .badge-approved {
        background: var(--success-light);
        color: #0b6b4c;
    }
    .badge-rejected {
        background: var(--danger-light);
        color: #b91c1c;
    }
    .badge-pending-ph {
        background: var(--warning-light);
        color: #b45309;
    }
    .badge-submitted {
        background: var(--info-light);
        color: #1e40af;
    }

    /* Empty state */
    .empty-state {
        text-align: center;
        padding: 2rem 1rem;
        color: var(--gray-500);
    }

    /* Responsive */
    @media (max-width: 768px) {
        .dashboard-container {
            padding: 0.75rem;
        }
        .filter-form {
            flex-direction: column;
            align-items: stretch;
        }
        .filter-group {
            width: 100%;
        }
        .data-table th,
        .data-table td {
            padding: 0.5rem 0.75rem;
        }
    }
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<div class="dashboard-container">
    <!-- Filter Bar -->
    <div class="filter-card">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label>Action Type</label>
                <input type="text" name="action" class="form-control" value="<?= htmlspecialchars($filterAction) ?>" placeholder="e.g. login, create, upload">
            </div>
            <div class="filter-group">
                <label>User</label>
                <select name="user" class="form-control">
                    <option value="">All Users</option>
                    <?php foreach ($allUsers as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $filterUser == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group" style="flex: 0; min-width: auto; display: flex; gap: 0.5rem;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="admin_audit_trail.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Logs Table -->
    <div class="card">
        <div class="card-header">
            <h3>🗂️ Audit Log Entry (<?= number_format($totalRows) ?> total)</h3>

            <!-- Pagination -->
            <div style="display: flex; gap: 0.25rem;">
                <?php 
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                if ($page > 1): ?>
                    <a href="?page=<?= $page-1 ?>&action=<?= urlencode($filterAction) ?>&user=<?= $filterUser ?>" class="btn btn-sm btn-outline">Prev</a>
                <?php endif; ?>
                
                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <a href="?page=<?= $p ?>&action=<?= urlencode($filterAction) ?>&user=<?= $filterUser ?>"
                       class="btn btn-sm <?= $p == $page ? 'btn-primary' : 'btn-outline' ?>" style="min-width: 32px; justify-content: center;"><?= $p ?></a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?= $page+1 ?>&action=<?= urlencode($filterAction) ?>&user=<?= $filterUser ?>" class="btn btn-sm btn-outline">Next</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-content no-padding">
            <?php if (empty($logs)): ?>
                <div class="empty-state">No audit logs found matching your filters.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                             <tr>
                                <th>Timestamp</th>
                                <th>User</th>
                                <th>Role</th>
                                <th>Action</th>
                                <th>Description</th>
                             </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): 
                                $action = strtolower($log['action']);
                                $badgeClass = 'badge-pending';
                                if (strpos($action, 'login') !== false || strpos($action, 'approve') !== false || strpos($action, 'upload') !== false) {
                                    $badgeClass = 'badge-approved';
                                } elseif (strpos($action, 'delete') !== false || strpos($action, 'reject') !== false) {
                                    $badgeClass = 'badge-rejected';
                                } elseif (strpos($action, 'edit') !== false || strpos($action, 'update') !== false) {
                                    $badgeClass = 'badge-pending-ph';
                                } elseif (strpos($action, 'create') !== false) {
                                    $badgeClass = 'badge-submitted';
                                }
                            ?>
                                <tr>
                                    <td class="text-xs" style="white-space: nowrap;">
                                        <?php if (!empty($log['created_at'])): ?>
                                            <?= date('M j, Y', strtotime($log['created_at'])) ?><br>
                                            <span><?= date('g:i a', strtotime($log['created_at'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Date not recorded</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="font-semibold"><?= htmlspecialchars($log['user_name'] ?? '(system)') ?></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-pending text-xs">
                                            <?= strtoupper($log['role'] ?? 'SYSTEM') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $badgeClass ?>"><?= strtoupper($log['action']) ?></span>
                                    </td>
                                    <td style="font-size: 0.875rem; line-height: 1.4;"><?= htmlspecialchars($log['description']) ?></td>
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