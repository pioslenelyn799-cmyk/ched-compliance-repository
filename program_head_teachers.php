<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

$deptId = (int)$_SESSION['department_id'];
$error = '';
$success = '';

// Handle delete (Only teachers in this department)
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare('DELETE FROM users WHERE id = ? AND department_id = ? AND role = "teacher"');
    if ($stmt->execute([$id, $deptId])) {
        logAudit($pdo, 'delete_teacher', "Teacher deleted (id: $id) by PH", 'user', $id);
        header('Location: program_head_teachers.php?msg=Teacher account removed');
        exit;
    }
}

if (isset($_GET['msg'])) {
    $success = $_GET['msg'];
}

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($name) || empty($email)) {
        $error = 'Name and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif (!$id && empty($password)) {
        $error = 'Password is required for new accounts.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $stmt->execute([$email, $id ?? 0]);
        if ($stmt->fetch()) {
            $error = 'Email already in use.';
        } else {
            try {
                if ($id) {
                    // Update
                    if (!empty($password)) {
                        $stmt = $pdo->prepare('UPDATE users SET name=?, email=?, password=? WHERE id=? AND department_id=? AND role="teacher"');
                        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $id, $deptId]);
                    } else {
                        $stmt = $pdo->prepare('UPDATE users SET name=?, email=? WHERE id=? AND department_id=? AND role="teacher"');
                        $stmt->execute([$name, $email, $id, $deptId]);
                    }
                    logAudit($pdo, 'edit_teacher', "Teacher updated by PH: $email", 'user', $id);
                    $success = 'Teacher updated successfully.';
                } else {
                    // Create
                    $stmt = $pdo->prepare('INSERT INTO users (name, email, password, role, department_id) VALUES (?, ?, ?, "teacher", ?)');
                    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $deptId]);
                    $newId = (int)$pdo->lastInsertId();
                    logAudit($pdo, 'create_teacher', "Teacher created by PH: $email", 'user', $newId);
                    
                    // Send Welcome Notification & Email
                    createNotification($pdo, $newId, 'Welcome to CHED Compliance!', 'Your account has been created. Login to view your assigned tasks.', 'info');
                    try {
                        require_once 'send_email.php';
                        sendEmail(
                            $email,
                            "Welcome to CHED Compliance",
                            "Your teacher account has been created by your Program Head.\nEmail: $email\nPassword: $password\nPlease login to view your tasks."
                        );
                    } catch (Exception $e) {}

                    $success = 'Teacher account created successfully.';
                }
            } catch (PDOException $e) {
                $error = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Fetch teachers in this department
$teachers = $pdo->prepare("SELECT * FROM users WHERE role = 'teacher' AND department_id = ? ORDER BY name");
$teachers->execute([$deptId]);
$teachers = $teachers->fetchAll();

$editUser = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    foreach ($teachers as $t) {
        if ((int)$t['id'] === (int)$_GET['edit']) {
            $editUser = $t;
            break;
        }
    }
}

$pageTitle = 'Manage Teachers';

ob_start();
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700&display=swap');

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
    --gray-900: #111827;
    --white: #ffffff;
    --border: #e5e7eb;
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1);
    --radius-sm: 0.5rem;
    --radius-md: 0.75rem;
    --radius-lg: 1rem;
    --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

body { font-family: 'Inter', sans-serif; }

.dashboard-container { max-width: 1400px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem; padding: 1.5rem; }

.page-hero {
    background: linear-gradient(135deg, #7c3aed 0%, #a855f7 100%);
    border-radius: var(--radius-lg);
    padding: 2rem;
    color: white;
    display: flex;
    align-items: center;
    gap: 1.5rem;
    position: relative;
    overflow: hidden;
}
.page-hero::before {
    content: '';
    position: absolute;
    top: -50%; left: -50%;
    width: 200%; height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 60%);
}
.page-hero-icon { font-size: 2.5rem; opacity: 0.9; }
.page-hero h1 { margin: 0; font-size: 1.75rem; font-weight: 800; }
.page-hero p { margin: 0.5rem 0 0; opacity: 0.85; font-size: 0.95rem; }

.alert { padding: 1rem 1.25rem; border-radius: var(--radius-md); font-weight: 500; display: flex; align-items: center; gap: 0.75rem; font-size: 0.875rem; border-left: 4px solid; margin-bottom: 1rem; }
.alert-success { background: var(--success-light); color: #0b6b4c; border-left-color: var(--success); }
.alert-danger { background: var(--danger-light); color: #b91c1c; border-left-color: var(--danger); }

.overview-grid { display: grid; grid-template-columns: 400px 1fr; gap: 1.5rem; align-items: start; }
@media (max-width: 1024px) { .overview-grid { grid-template-columns: 1fr; } }

.card { background: var(--white); border-radius: var(--radius-lg); border: 1px solid var(--border); box-shadow: var(--shadow-sm); display: flex; flex-direction: column; overflow: hidden; transition: var(--transition); }
.card:hover { box-shadow: var(--shadow-md); }
.card-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: var(--white); }
.card-header h3 { font-size: 1.125rem; font-weight: 700; color: var(--gray-900); display: flex; align-items: center; gap: 0.5rem; margin: 0; }
.card-header-left { display: flex; align-items: center; gap: 0.75rem; }
.card-header-badge { background: var(--primary-light); color: var(--primary-dark); padding: 0.25rem 0.75rem; border-radius: 99px; font-size: 0.75rem; font-weight: 600; }
.card-content { padding: 1.5rem; flex: 1; }
.card-content.no-padding { padding: 0 !important; }

.form-group { margin-bottom: 1.25rem; }
.form-group label { display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.875rem; color: var(--gray-700); }
.form-control { width: 100%; padding: 0.75rem 1rem; border: 1px solid var(--border); border-radius: var(--radius-sm); font-family: inherit; font-size: 0.9375rem; transition: var(--transition); background: var(--white); }
.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-light); }

.form-info { margin-bottom: 1.5rem; font-size: 0.85rem; color: var(--gray-600); background: var(--gray-50); padding: 0.75rem; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 0.5rem; }

.table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.data-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.data-table th { background: var(--gray-50); padding: 1rem 1.25rem; text-align: left; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; color: var(--gray-600); letter-spacing: 0.05em; border-bottom: 1px solid var(--border); position: sticky; top: 0; }
.data-table td { padding: 1rem 1.25rem; border-bottom: 1px solid var(--gray-100); vertical-align: middle; font-size: 0.875rem; color: var(--gray-700); }
.data-table tr:hover { background: var(--gray-50); }
.data-table tr:last-child td { border-bottom: none; }

.btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.5rem 1rem; border-radius: var(--radius-sm); font-size: 0.8125rem; font-weight: 500; cursor: pointer; transition: var(--transition); border: 1px solid transparent; text-decoration: none; }
.btn-sm { padding: 0.4rem 0.75rem; font-size: 0.75rem; }
.btn-block { width: 100%; justify-content: center; }
.btn-primary { background: var(--primary); color: white; }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-1px); }
.btn-secondary { background: var(--gray-100); color: var(--gray-700); border-color: var(--gray-200); }
.btn-secondary:hover { background: var(--gray-200); }
.btn-danger { background: var(--danger); color: white; }
.btn-danger:hover { background: #dc2626; transform: translateY(-1px); }
.btn-group { display: flex; align-items: center; gap: 0.5rem; }

.empty-state { text-align: center; padding: 4rem 1.5rem; color: var(--gray-600); }
.empty-state-icon { font-size: 3.5rem; margin-bottom: 1rem; opacity: 0.4; }
.empty-state h3 { margin: 0 0 0.5rem; color: var(--gray-700); font-weight: 600; }
.empty-state p { margin: 0; opacity: 0.7; }

.avatar { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.875rem; flex-shrink: 0; background: var(--primary-light); color: var(--primary); }
.avatar-danger { background: var(--danger-light); color: var(--danger); }

.teacher-name { font-weight: 600; color: var(--gray-900); }
.teacher-email { font-size: 0.8125rem; color: var(--gray-500); }

.required-mark { color: var(--danger); }
.required-note { font-size: 0.75rem; color: var(--gray-500); font-weight: 400; }

@media (max-width: 768px) {
    .dashboard-container { padding: 1rem; }
    .page-hero { flex-direction: column; text-align: center; }
    .overview-grid { grid-template-columns: 1fr; }
    .data-table th, .data-table td { padding: 0.75rem; font-size: 0.8125rem; }
}
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<div class="dashboard-container">
    <?php if ($error): ?><div class="alert alert-danger">⚠️ <?= sanitize($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success">✅ <?= sanitize($success) ?></div><?php endif; ?>

    <div class="overview-grid">
        <!-- Add New Teacher Form -->
        <div class="card">
            <div class="card-header">
                <h3><?= $editUser ? ' Edit Teacher' : ' Add New Teacher' ?></h3>
                <?php if ($editUser): ?><a href="program_head_teachers.php" class="btn btn-sm btn-secondary">Cancel</a><?php endif; ?>
            </div>
            <div class="card-content">
                <form method="POST">
                    <?php if ($editUser): ?><input type="hidden" name="id" value="<?= $editUser['id'] ?>"><?php endif; ?>

                    <div class="form-group">
                        <label>Full Name <span class="required-mark">*</span></label>
                        <input type="text" name="name" class="form-control" required placeholder="Enter full name"
                            value="<?= sanitize($editUser['name'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Email Address <span class="required-mark">*</span></label>
                        <input type="email" name="email" class="form-control" required placeholder="teacher@institution.edu"
                            value="<?= sanitize($editUser['email'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Password <?php if (!$editUser): ?><span class="required-mark">*</span><?php else: ?><span class="required-note">(Leave blank to keep current)</span><?php endif; ?></label>
                        <input type="password" name="password" class="form-control" <?= $editUser ? '' : 'required' ?> placeholder="Enter password">
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        <?= $editUser ? 'Update Teacher' : 'Register Teacher' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Faculty Members -->
        <div class="card">
            <div class="card-header">
                <h3>Faculty Members</h3>
            </div>
            <div class="card-content" style="padding:0;">
                <?php if (empty($teachers)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">👨‍🏫</div>
                        <h3>No Teachers Yet</h3>
                        <p>Add your first faculty member using the form.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th style="text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers as $t): ?>
                                <tr>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 0.75rem;">
                                            <div class="avatar"><?= strtoupper(substr($t['name'], 0, 1)) ?></div>
                                            <span class="teacher-name"><?= sanitize($t['name']) ?></span>
                                        </div>
                                    </td>
                                    <td><span class="teacher-email"><?= sanitize($t['email']) ?></span></td>
                                    <td style="text-align: right;">
                                        <div class="btn-group" style="justify-content: flex-end;">
                                            <a href="?edit=<?= $t['id'] ?>" class="btn btn-sm btn-secondary" title="Edit">✏️ Edit</a>
                                            <a href="?delete=<?= $t['id'] ?>" class="btn btn-sm btn-danger" title="Delete"
                                               onclick="return confirm('Deleting this teacher account will also remove their assignments. Continue?')">🗑</a>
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
</div>

<?php include 'includes/footer.php'; ?>
