<?php
// sidebar.php
if (!defined('CHED_APP')) {
    exit;
}

if (defined('SIDEBAR_ALREADY_LOADED')) {
    return;
}
define('SIDEBAR_ALREADY_LOADED', true);

if (!function_exists('sidebar_is_active')) {
    function sidebar_is_active(string $href, string $current): bool
    {
        return basename($href) === $current;
    }
}

$current = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? '';
$userName = $_SESSION['user_name'] ?? 'User';
$userId = $_SESSION['user_id'] ?? null;

$unreadCount = 0;
if ($userId) {
    try {
        $unreadCount = getUnreadNotificationCount($pdo, $userId);
    } catch (Exception $e) {
    }
}

$sidebarLinks = [];

if ($role === 'admin') {
    $sidebarLinks = [
        ['href' => 'admin_dashboard.php', 'label' => 'Dashboard', 'icon' => 'fa-solid fa-gauge-high', 'color' => 'primary'],
        ['href' => 'admin_manage_users.php', 'label' => 'Manage Users', 'icon' => 'fa-solid fa-users', 'color' => 'info'],
        ['href' => 'admin_manage_departments.php', 'label' => 'Departments', 'icon' => 'fa-solid fa-building', 'color' => 'muted'],
        ['href' => 'admin_department_requirements.php', 'label' => 'Requirements', 'icon' => 'fa-solid fa-list-check', 'color' => 'warning'],
        ['href' => 'admin_manage_document.php', 'label' => 'Document Repo', 'icon' => 'fa-solid fa-box-archive', 'color' => 'muted'],
        ['href' => 'admin_submissions.php', 'label' => 'Submissions', 'icon' => 'fa-solid fa-inbox', 'color' => 'info'],
        ['href' => 'admin_analytics.php', 'label' => 'Analytics', 'icon' => 'fa-solid fa-chart-line', 'color' => 'success'],
        ['href' => 'admin_report.php', 'label' => 'Reports', 'icon' => 'fa-solid fa-chart-bar', 'color' => 'purple'],
        ['href' => 'admin_audit_trail.php', 'label' => 'Audit Trail', 'icon' => 'fa-solid fa-clock-rotate-left', 'color' => 'muted'],
        ['href' => 'admin_archive_documents.php', 'label' => 'Archives', 'icon' => 'fa-solid fa-box-archive', 'color' => 'muted'],
        ['href' => 'notifications.php', 'label' => 'Notifications', 'icon' => 'fa-solid fa-bell', 'color' => 'warning'],
    ];
} elseif ($role === 'department') {
    $deptId = $_SESSION['department_id'] ?? 0;
    $phId = $_SESSION['user_id'] ?? 0;
    $pendingBadge = 0;

    $deptCount = 0;
    try {
        $deptStmt = $pdo->prepare("
            SELECT d.id, d.file_path, d.document_type, d.teacher_requirement_id
            FROM documents d
            LEFT JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
            LEFT JOIN users u ON tr.teacher_id = u.id
            WHERE d.department_id = ? AND d.status = 'pending_program_head'
              AND d.version = (
                  SELECT MAX(d2.version) 
                  FROM documents d2 
                  WHERE IF(d.teacher_requirement_id IS NOT NULL, d2.teacher_requirement_id = d.teacher_requirement_id, d2.id = d.id)
              )
        ");
        $deptStmt->execute([$deptId]);
        $deptDocs = $deptStmt->fetchAll();
        
        $deptCount = count(array_filter($deptDocs, function($doc) {
            if ($doc['document_type'] === 'Direct Upload' && empty($doc['teacher_requirement_id'])) {
                return false;
            }
            $filePath = $doc['file_path'] ?? null;
            if (empty($filePath)) {
                return false;
            }
            $fullPath = UPLOAD_PATH . $filePath;
            return file_exists($fullPath) && is_file($fullPath);
        }));
    } catch (Exception $e) {
        $deptCount = 0;
    }

    $phCount = 0;
    try {
        $phStmt = $pdo->prepare("
            SELECT pd.id, pd.file_path
            FROM ph_documents pd
            JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
            JOIN users u ON tpr.teacher_id = u.id
            JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
            WHERE phr.created_by = ? AND pd.status = 'pending_program_head'
              AND pd.version = (
                  SELECT MAX(pd2.version)
                  FROM ph_documents pd2
                  WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id
              )
        ");
        $phStmt->execute([$phId]);
        $phDocs = $phStmt->fetchAll();
        
        $phCount = count(array_filter($phDocs, function($doc) {
            $filePath = $doc['file_path'] ?? null;
            if (empty($filePath)) {
                return false;
            }
            $fullPath = UPLOAD_PATH . $filePath;
            return file_exists($fullPath) && is_file($fullPath);
        }));
    } catch (Exception $e) {
        $phCount = 0;
    }

    $pendingBadge = $deptCount + $phCount;

    $sidebarLinks = [
        ['href' => 'program_head_dashboard.php', 'label' => 'Dashboard', 'icon' => 'fa-solid fa-gauge-high', 'color' => 'primary'],
        ['href' => 'program_head_teachers.php', 'label' => 'Manage Teachers', 'icon' => 'fa-solid fa-users', 'color' => 'info'],
        ['href' => 'program_head_create_assign.php', 'label' => 'Create & Assign', 'icon' => 'fa-solid fa-pen-to-square', 'color' => 'success'],
        ['href' => 'program_head_assign.php', 'label' => 'Assign Tasks', 'icon' => 'fa-solid fa-paperclip', 'color' => 'purple'],
        ['href' => 'program_head_pending.php', 'label' => 'Pending Reviews', 'icon' => 'fa-solid fa-clock', 'badge' => $pendingBadge ?: null, 'color' => 'warning'],
        ['href' => 'program_head_history.php', 'label' => 'Submission History', 'icon' => 'fa-solid fa-scroll', 'color' => 'muted'],
        ['href' => 'program_head_repository.php', 'label' => 'PH Repository', 'icon' => 'fa-solid fa-box-archive', 'color' => 'muted'],
        ['href' => 'program_head_requirements.php', 'label' => 'Requirements', 'icon' => 'fa-solid fa-list-check', 'color' => 'warning'],
        ['href' => 'notifications.php', 'label' => 'Notifications', 'icon' => 'fa-solid fa-bell', 'color' => 'warning'],
    ];
} elseif ($role === 'teacher') {
    $sidebarLinks = [
        ['href' => 'teacher_dashboard.php', 'label' => 'My Dashboard', 'icon' => 'fa-solid fa-gauge-high', 'color' => 'primary'],
        ['href' => 'teacher_tasks.php', 'label' => 'My Tasks', 'icon' => 'fa-solid fa-check-square', 'color' => 'success'],
        ['href' => 'teacher_submissions.php', 'label' => 'My Submissions', 'icon' => 'fa-solid fa-upload', 'color' => 'info'],
        ['href' => 'notifications.php', 'label' => 'Notifications', 'icon' => 'fa-solid fa-bell', 'color' => 'warning'],
    ];
}

$uniqueLinks = [];
foreach ($sidebarLinks as $link) {
    $href = $link['href'];
    if (!isset($uniqueLinks[$href])) {
        $uniqueLinks[$href] = $link;
    }
}
$sidebarLinks = array_values($uniqueLinks);

if ($role === 'admin') {
    try {
        $pendingCount = (int)(db_query("SELECT COUNT(*) FROM documents d WHERE d.status IN ('pending_admin', 'pending_program_head') AND d.archived = 0 AND d.version = (SELECT MAX(d2.version) FROM documents d2 WHERE d2.teacher_requirement_id = d.teacher_requirement_id OR (d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL AND d2.id = d.id)) AND d.file_path IS NOT NULL AND d.file_path != ''")[0]['COUNT(*)'] ?? 0);
        $pendingCount += (int)(db_query("SELECT COUNT(*) FROM ph_documents pd WHERE pd.status IN ('pending_admin', 'pending_program_head') AND pd.archived = 0 AND pd.version = (SELECT MAX(pd2.version) FROM ph_documents pd2 WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id) AND pd.file_path IS NOT NULL AND pd.file_path != ''")[0]['COUNT(*)'] ?? 0);
        
        if ($pendingCount > 0) {
            foreach ($sidebarLinks as &$link) {
                if ($link['href'] === 'admin_submissions.php') {
                    $link['badge'] = $pendingCount;
                    break;
                }
            }
            unset($link);
        }
    } catch (Exception $e) {
    }
}

$logoutLink = ['href' => 'logout.php', 'label' => 'Logout', 'icon' => 'fa-solid fa-right-from-bracket', 'color' => 'danger'];
?>
<aside class="sidebar" id="mainSidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <h2>CHED Compliance</h2>
            <small>Document Repository</small>
        </div>
        <button id="sidebarToggleBtn" class="sidebar-toggle-btn" aria-label="Toggle sidebar" aria-expanded="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" x2="21" y1="6" y2="6"/><line x1="3" x2="21" y1="12" y2="12"/><line x1="3" x2="21" y1="18" y2="18"/></svg>
        </button>
    </div>

    <div class="sidebar-user">
        <div class="sidebar-avatar"><?= strtoupper(substr($userName, 0, 1)) ?></div>
        <div class="sidebar-user-info">
            <div class="sidebar-user-name"><?= htmlspecialchars($userName) ?></div>
            <div class="sidebar-user-role">
                <?= $role === 'admin' ? 'Administrator' : ($role === 'department' ? 'Program Head' : 'Teacher') ?>
            </div>
        </div>
    </div>

    <nav class="sidebar-nav" aria-label="Main navigation">
        <?php foreach ($sidebarLinks as $link): ?>
            <a href="<?= htmlspecialchars($link['href']) ?>"
                class="<?= sidebar_is_active($link['href'], $current) ? 'active' : '' ?>">
                <span class="nav-icon <?= $link['color'] ?? '' ?>"><i class="<?= htmlspecialchars($link['icon']) ?>"></i></span>
                <span class="nav-label"><?= htmlspecialchars($link['label']) ?></span>
                <?php if (!empty($link['badge'])): ?>
                    <span class="nav-badge"><?= (int) $link['badge'] ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <hr class="sidebar-sep">
        <a href="<?= htmlspecialchars($logoutLink['href']) ?>">
            <span class="nav-icon <?= $logoutLink['color'] ?? '' ?>"><i class="<?= htmlspecialchars($logoutLink['icon']) ?>"></i></span>
            <span class="nav-label"><?= $logoutLink['label'] ?></span>
        </a>
    </nav>
</aside>