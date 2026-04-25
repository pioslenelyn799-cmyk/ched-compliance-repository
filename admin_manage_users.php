<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

$error = '';
$success = '';

// Handle delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    if ($id === (int)$_SESSION['user_id']) {
        $error = 'You cannot delete your own account.';
    } else {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        logAudit($pdo, 'delete', "User deleted (id: $id)", 'user', $id);
        header('Location: admin_manage_users.php?msg=User deleted successfully');
        exit;
    }
}

if (isset($_GET['msg'])) {
    $success = $_GET['msg'];
}

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'department';
    $departmentId = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;

    if (empty($name) || empty($email)) {
        $error = 'Name and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif (!$id && empty($password)) {
        $error = 'Password is required for new users.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $stmt->execute([$email, $id ?? 0]);
        if ($stmt->fetch()) {
            $error = 'Email already in use.';
        } else {
            try {
                if ($id) {
                    if (!empty($password)) {
                        $pdo->prepare('UPDATE users SET name=?, email=?, password=?, role=?, department_id=? WHERE id=?')
                            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $departmentId ?: null, $id]);
                    } else {
                        $pdo->prepare('UPDATE users SET name=?, email=?, role=?, department_id=? WHERE id=?')
                            ->execute([$name, $email, $role, $departmentId ?: null, $id]);
                    }
                    logAudit($pdo, 'edit', "User updated: $email", 'user', $id);
                    $success = 'User updated successfully.';
                } else {
                    $pdo->prepare('INSERT INTO users (name, email, password, role, department_id) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $departmentId ?: null]);
                    $newId = (int)$pdo->lastInsertId();
                    logAudit($pdo, 'create', "User created: $email (role: $role)", 'user', $newId);
                    
                    // Send Welcome Notification & Email
                    createNotification($pdo, $newId, 'Welcome to CHED Compliance!', 'Your account has been created. Login to view your dashboard.', 'info');
                    try {
                        require_once 'send_email.php';
                        sendEmail(
                            $email,
                            "Welcome to CHED Compliance",
                            "Your account has been created.\nRole: $role\nEmail: $email\nPassword: $password\nPlease login to view your dashboard."
                        );
                    } catch (Exception $e) {}

                    $success = 'User created successfully.';
                }
            } catch (PDOException $e) {
                $error = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Fetch users
$users = $pdo->query("
    SELECT u.*, d.department_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.role IN ('admin', 'department')
    ORDER BY u.role, u.name
")->fetchAll();

$departments = $pdo->query('SELECT * FROM departments ORDER BY department_name')->fetchAll();

$editUser = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    foreach ($users as $u) {
        if ((int)$u['id'] === (int)$_GET['edit']) {
            $editUser = $u;
            break;
        }
    }
}

$pageTitle = 'Manage Users';

ob_start();
?>
<link rel="stylesheet" href="sidebar.css">
<style>
:root {
    --primary: #197B65;
    --primary-light: #E8F4F1;
    --primary-dark: #125A4A;
    --primary-50: rgba(25, 123, 101, 0.1);
    --white: #FFFFFF;
    --bg-body: #F4F7F6;
    --border: #E2E8F0;
    --border-light: rgba(36, 37, 39, 0.07);
    --gray-900: #1A202C;
    --gray-700: #4A5568;
    --text-main: #2D3748;
    --text-light: #718096;
    --danger: #E53E3E;
    --danger-light: #FED7D7;
    --success: #059669;
    --success-light: #D1FAE5;
    --focus-ring: 0 0 0 3px rgba(25, 123, 101, 0.25);
}

*, *::before, *::after { box-sizing: border-box; }

body {
    background-color: var(--bg-body);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    color: var(--text-main);
    line-height: 1.5;
}

.dashboard-container { max-width: 1300px; margin: 2rem auto; display: flex; flex-direction: column; gap: 1.5rem; padding: 0 1.5rem; }

.overview-grid { display: flex; flex-direction: column; gap: 1.5rem; }

.card { 
    background: var(--white); 
    border-radius: 16px; 
    border: 1px solid var(--border); 
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); 
    display: flex; 
    flex-direction: column; 
    overflow: hidden; 
}
.card-header { 
    padding: 1.25rem 1.5rem; 
    border-bottom: 1px solid var(--border-light); 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    background: var(--white); 
}
.card-header h3 { 
    font-size: 1.1rem; 
    font-weight: 700; 
    color: var(--gray-900); 
    margin: 0; 
}
.card-content { padding: 1.5rem; flex: 1; }

.alert { padding: 1rem 1.25rem; border-radius: 10px; margin-bottom: 1.5rem; font-weight: 500; display: flex; align-items: center; gap: 0.75rem; font-size: 0.9rem; }
.alert-success { background: var(--success-light); color: #065F46; border: 1px solid rgba(5, 150, 105, 0.2); }
.alert-danger { background: var(--danger-light); color: #991B1B; border: 1px solid rgba(229, 62, 62, 0.2); }
.alert svg { flex-shrink: 0; width: 20px; height: 20px; }

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.25rem;
}
@media (max-width: 768px) {
    .form-grid { grid-template-columns: 1fr; }
}
.form-group { margin-bottom: 0; }
.form-group.full-width { grid-column: 1 / -1; margin-top: 0.5rem; }
.form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; font-size: 0.85rem; color: var(--gray-700); }
.form-control { 
    width: 100%; 
    padding: 0.75rem 1rem; 
    border: 1px solid var(--border); 
    border-radius: 8px; 
    font-family: inherit; 
    font-size: 0.9rem; 
    transition: all 0.2s ease; 
    background: #FAFAFA; 
    color: var(--text-main);
    box-sizing: border-box;
    cursor: pointer;
}
.form-control:hover { border-color: var(--primary); }
.form-control:focus { 
    outline: none; 
    border-color: var(--primary); 
    background: var(--white);
    box-shadow: var(--focus-ring); 
}

select.form-control {
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23718096'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 0.75rem center;
    background-size: 16px;
    padding-right: 2.5rem;
}

.role-selector { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.role-option input { position: absolute; opacity: 0; width: 0; height: 0; }
.role-option label { 
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 0.5rem; padding: 1.25rem 1rem; border: 2px solid var(--border); 
    border-radius: 12px; cursor: pointer; transition: all 0.2s ease; text-align: center; 
    background: #FAFAFA;
}
.role-option label:hover { border-color: var(--primary-light); }
.role-option input:focus + label { box-shadow: var(--focus-ring); border-color: var(--primary); }
.role-option input:checked + label { 
    border-color: var(--primary); 
    background: var(--primary-light); 
}
.role-option svg { width: 28px; height: 28px; color: var(--primary); }
.role-option .name { font-weight: 600; font-size: 0.95rem; color: var(--gray-900); }
.role-option .desc { font-size: 0.75rem; color: var(--text-light); }

.btn { 
    display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; 
    padding: 0.75rem 1.25rem; border-radius: 8px; font-size: 0.875rem; font-weight: 600; 
    cursor: pointer; transition: all 0.2s ease; border: 1px solid transparent; 
    text-decoration: none; line-height: 1; 
}
.btn:focus-visible { box-shadow: var(--focus-ring); outline: none; }
.btn-sm { padding: 0.5rem 0.875rem; font-size: 0.8rem; border-radius: 6px; }
.btn-primary { background: var(--primary); color: white; }
.btn-primary:hover { background: var(--primary-dark); box-shadow: 0 4px 12px rgba(25,123,101,0.25); transform: translateY(-1px); }
.btn-secondary { background: var(--white); color: var(--gray-700); border-color: var(--border); }
.btn-secondary:hover { background: #F8FAFC; color: var(--gray-900); border-color: var(--gray-400); }
.btn-danger { background: var(--white); color: var(--danger); border-color: var(--danger-light); }
.btn-danger:hover { background: var(--danger); color: white; border-color: var(--danger); }
.btn-icon { padding: 0.5rem; border-radius: 8px; }
.btn-icon svg { width: 18px; height: 18px; }
.btn-group { display: flex; align-items: center; gap: 0.5rem; }
.btn-group.right { justify-content: flex-end; }
.form-actions { display: flex; justify-content: flex-end; margin-top: 1.5rem; border-top: 1px solid var(--border-light); padding-top: 1.5rem; }

.table-responsive { width: 100%; overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.data-table th { 
    background: var(--white); 
    padding: 1rem 1.5rem; 
    text-align: left; 
    font-size: 0.8rem; 
    font-weight: 600; 
    color: var(--text-light); 
    text-transform: uppercase;
    letter-spacing: 0.05em;
    border-bottom: 1px solid var(--border); 
    position: sticky;
    top: 0;
    z-index: 10;
}
.data-table td { 
    padding: 1rem 1.5rem; 
    border-bottom: 1px solid var(--border-light); 
    vertical-align: middle; 
    font-size: 0.9rem;
    color: var(--gray-900);
}
.data-table tbody tr { transition: background-color 0.15s ease; }
.data-table tbody tr:hover { background: var(--primary-light); }
.data-table tbody tr:focus-within { background: var(--primary-50); }
.data-table tr:last-child td { border-bottom: none; }

.badge { 
    display: inline-flex; align-items: center; gap: 0.375rem; padding: 0.35rem 0.75rem; 
    border-radius: 9999px; font-size: 0.75rem; font-weight: 600; 
}
.badge svg { width: 14px; height: 14px; }
.badge-admin { background: var(--danger-light); color: #C53030; }
.badge-dept { background: var(--primary-light); color: var(--primary-dark); }

.user-profile { display: flex; align-items: center; gap: 0.875rem; }
.user-avatar { 
    width: 40px; height: 40px; 
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%); 
    color: white; 
    border-radius: 10px; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
    font-weight: 700; 
    font-size: 0.9rem;
}
.user-info { display: flex; flex-direction: column; }
.user-name { font-weight: 600; color: var(--gray-900); }
.user-email { font-size: 0.8rem; color: var(--text-light); }

.empty-state { text-align: center; padding: 4rem 2rem; color: var(--text-light); }
.empty-state svg { width: 64px; height: 64px; color: var(--border); margin-bottom: 1rem; }
.empty-state p { margin: 0; font-size: 0.95rem; }

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}
.card { animation: fadeIn 0.3s ease-out; }

@media (max-width: 640px) {
    .card-header { flex-direction: column; align-items: flex-start; gap: 0.75rem; }
    .card-header .btn { width: 100%; justify-content: center; }
    .data-table th, .data-table td { padding: 0.75rem 1rem; }
    .role-selector { grid-template-columns: 1fr; }
}
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<?php if ($error): ?>
<div class="alert alert-danger" role="alert" aria-live="assertive">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
    <?= sanitize($error) ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-success" role="status" aria-live="polite">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
    <?= sanitize($success) ?>
</div>
<?php endif; ?>

<div class="overview-grid">
    <div class="card">
        <div class="card-header">
            <h3><?= $editUser ? 'Edit User' : 'Add New User' ?></h3>
            <?php if ($editUser): ?><a href="admin_manage_users.php" class="btn btn-sm btn-secondary">Cancel</a><?php endif; ?>
        </div>
        <div class="card-content">
            <form method="POST">
                <?= csrfField() ?>
                <?php if ($editUser): ?><input type="hidden" name="id" value="<?= $editUser['id'] ?>"><?php endif; ?>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Full Name <span style="color:var(--danger)">*</span></label>
                        <input type="text" name="name" class="form-control" required placeholder="Full Name"
                            value="<?= sanitize($editUser['name'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Email Address <span style="color:var(--danger)">*</span></label>
                        <input type="email" name="email" class="form-control" required placeholder="email@example.com"
                            value="<?= sanitize($editUser['email'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Password <?= $editUser ? '<small style="font-weight:400; color:var(--text-light);">(Leave blank to keep current)</small>' : '<span style="color:var(--danger)">*</span>' ?></label>
                        <input type="password" name="password" class="form-control" <?= $editUser ? '' : 'required' ?> placeholder="••••••••">
                    </div>

                    <div class="form-group" id="deptField">
                        <label>Department Access</label>
                        <select name="department_id" class="form-control">
                            <option value="">-- Select Department --</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= $d['id'] ?>" <?= (($editUser['department_id'] ?? '') == $d['id']) ? 'selected' : '' ?>>
                                    <?= sanitize($d['department_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

<div class="form-group full-width">
                        <label>Access Role <span style="color:var(--danger)">*</span></label>
                        <div class="role-selector" style="max-width: 500px;">
                            <div class="role-option">
                                <input type="radio" name="role" id="role_admin" value="admin" 
                                    <?= ($editUser['role'] ?? '') === 'admin' ? 'checked' : '' ?>>
                                <label for="role_admin">
                                   
                                    <span class="name">Admin</span>
                                    <span class="desc">Full System Access</span>
                                </label>
                            </div>
                            <div class="role-option">
                                <input type="radio" name="role" id="role_dept" value="department"
                                    <?= ($editUser['role'] ?? 'department') === 'department' ? 'checked' : '' ?>>
                                <label for="role_dept">
                                    
                                    <span class="name">PH</span>
                                    <span class="desc">Department Access</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $editUser ? 'Update Account' : 'Create Account' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>System Users (<?= count($users) ?>)</h3>
        </div>
        <div class="card-content" style="padding: 0;">
            <?php if (empty($users)): ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                    </svg>
                    <p>No users found in the system.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Role</th>
                                <th>Department</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <div class="user-profile">
                                        <div class="user-avatar">
                                            <?= strtoupper(substr($u['name'], 0, 1)) ?>
                                        </div>
                                        <div class="user-info">
                                            <span class="user-name"><?= sanitize($u['name']) ?></span>
                                            <span class="user-email"><?= sanitize($u['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($u['role'] === 'admin'): ?>
                                        <span class="badge badge-admin">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.408 1.342A6.991 6.991 0 0112 18c-1.605 0-3.112-.55-4.392-1.485a3.745 3.745 0 01-3.408-1.342 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.745 3.745 0 013.408-1.342A6.991 6.991 0 0112 6c1.605 0 3.112.55 4.392 1.485a3.745 3.745 0 013.408 1.342 3.745 3.745 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                                            Administrator
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-dept">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" /></svg>
                                            PH
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span style="color: var(--text-light);">
                                        <?= sanitize($u['department_name'] ?: '—') ?>
                                    </span>
                                </td>
                                <td class="text-right">
                                    <div class="btn-group right">
                                        <a href="?edit=<?= $u['id'] ?>" class="btn btn-sm btn-secondary btn-icon" title="Edit user">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75a2.25 2.25 0 01-1.364 5.135l-3.536 3.536a2.25 2.25 0 01-3.182 0l-2.909-2.909a2.25 2.25 0 01.364-3.182l3.536-3.536A2.25 2.25 0 0118 14.75z" /></svg>
                                        </a>
                                        <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                            <a href="?delete=<?= $u['id'] ?>" class="btn btn-sm btn-danger btn-icon" title="Delete user"
                                               onclick="return confirm('Are you sure you want to delete this user? This action cannot be undone.')">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a2.25 2.25 0 00-2.244-2.077H8.084a2.25 2.25 0 00-2.244 2.077L2.772 5.79m0 0H4a2.25 2.25 0 012.25 2.25v.72a2.25 2.25 0 01-.659 1.59l-.74 3.71a2.25 2.25 0 002.244 2.245h7.684a2.25 2.25 0 002.244-2.245l-.74-3.71a2.25 2.25 0 01-.659-1.59V5.25A2.25 2.25 0 0114 2.75h2.25a2.25 2.25 0 012.25 2.25v.72a2.25 2.25 0 01-.659 1.59l-.74 3.71a2.25 2.25 0 01-2.244 2.245h-2.472a2.25 2.25 0 01-2.244-2.245l.74-3.71a2.25 2.25 0 01.659-1.59V5.25A2.25 2.25 0 0114 2.75h2.25z" /></svg>
                                            </a>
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

<?php include 'includes/footer.php'; ?>