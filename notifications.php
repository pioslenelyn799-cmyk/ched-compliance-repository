<?php
define('CHED_APP', true);
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    http_response_code(200);

    if ($_POST['action'] === 'mark_read' && isset($_POST['notification_id'])) {
        markSingleNotificationRead($pdo, (int) $_POST['notification_id'], $userId);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['action'] === 'mark_all_read') {
        markNotificationsRead($pdo, $userId);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['action'] === 'get_notifications') {
        $lastId = isset($_POST['last_id']) ? (int) $_POST['last_id'] : 0;
        $newNotifications = fetchValidNotifications($pdo, $userId);
        $unreadCount = getUnreadNotificationCount($pdo, $userId);
        echo json_encode([
            'success' => true,
            'notifications' => $newNotifications,
            'unread_count' => $unreadCount
        ]);
        exit;
    }

    if ($_POST['action'] === 'clean_invalid') {
        $deleted = deleteInvalidNotifications($pdo, $userId);
        echo json_encode(['success' => true, 'deleted' => $deleted]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Invalid action']);
    exit;
}

if (!empty($_GET['mark_all_read'])) {
    markNotificationsRead($pdo, $userId);
    header('Location: notifications.php');
    exit;
}

deleteInvalidNotifications($pdo, $userId);
$notifications = fetchValidNotifications($pdo, $userId);

$typeStyles = [
    'success' => ['icon' => '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>', 'class' => 'notif-success', 'color' => '#059669'],
    'danger' => ['icon' => '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>', 'class' => 'notif-danger', 'color' => '#dc2626'],
    'warning' => ['icon' => '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>', 'class' => 'notif-warning', 'color' => '#f59e0b'],
    'info' => ['icon' => '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>', 'class' => 'notif-info', 'color' => '#6366f1'],
];

$pageTitle = 'Activity Notifications';

ob_start();
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --primary-light: #e0e7ff;
        --success: #10b981;
        --success-light: #d1fae5;
        --warning: #f59e0b;
        --warning-light: #fef3c7;
        --danger: #ef4444;
        --danger-light: #fee2e2;
        --info: #06b6d4;
        --info-light: #cffafe;
        --gray-50: #f8fafc;
        --gray-100: #f1f5f9;
        --gray-200: #e2e8f0;
        --gray-300: #cbd5e1;
        --gray-400: #94a3b8;
        --gray-500: #64748b;
        --gray-600: #475569;
        --gray-700: #334155;
        --gray-800: #1e293b;
        --gray-900: #0f172a;
        --white: #ffffff;
        --border: #e2e8f0;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
        --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --radius-xl: 1.5rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    * {
        box-sizing: border-box;
    }

    body {
        font-family: 'Plus Jakarta Sans', sans-serif;
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 50%, #f0f4ff 100%);
        color: var(--gray-800);
        font-size: 0.875rem;
        line-height: 1.5;
        padding: 0rem;
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes scaleIn {
        from {
            opacity: 0;
            transform: scale(0.95);
        }

        to {
            opacity: 1;
            transform: scale(1);
        }
    }

    .dashboard-container {
        max-width: 1000px;
        margin: 0 auto;
    }

    .card {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(20px);
        border-radius: var(--radius-xl);
        border: 1px solid rgba(226, 232, 240, 0.8);
        box-shadow: var(--shadow-md), 0 0 0 1px rgba(255, 255, 255, 0.5);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        transition: var(--transition);
    }

    .card:hover {
        box-shadow: var(--shadow-lg), 0 0 0 1px rgba(99, 102, 241, 0.2);
    }

    .card-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--gray-100);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    }

    .card-header h3 {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-900);
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin: 0;
        letter-spacing: -0.01em;
    }

    .card-header h3 svg {
        width: 22px;
        height: 22px;
        color: var(--primary);
    }

    .card-content {
        padding: 0;
        flex: 1;
    }

    .card-content.no-padding {
        padding: 0 !important;
    }

    .notif-history-item {
        display: flex;
        gap: 1rem;
        padding: 1.5rem;
        transition: var(--transition);
        border-bottom: 1px solid var(--gray-100);
    }

    .notif-history-item:hover {
        background: var(--gray-50);
    }

    .notif-history-item:last-child {
        border-bottom: none;
    }

    .stat-icon {
        width: 50px;
        height: 50px;
        border-radius: var(--radius-lg);
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--gray-50);
        flex-shrink: 0;
    }

    .stat-icon svg {
        width: 24px;
        height: 24px;
    }

    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        padding: 0.5rem 1rem;
        border-radius: var(--radius-md);
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid transparent;
        text-decoration: none;
        letter-spacing: 0.01em;
    }

    .btn-sm {
        padding: 0.375rem 0.75rem;
        font-size: 0.7rem;
    }

    .btn-primary {
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        color: white;
        box-shadow: 0 2px 8px rgba(99, 102, 241, 0.3);
    }

    .btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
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

    .btn-group {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.625rem;
        border-radius: 99px;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.02em;
    }

    .badge-pending {
        background: var(--gray-100);
        color: var(--gray-600);
    }

    .badge-pending-ph {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-submitted {
        background: var(--primary-light);
        color: var(--primary-dark);
    }

    .badge-approved {
        background: var(--success-light);
        color: #065f46;
    }

    .badge-rejected {
        background: var(--danger-light);
        color: #991b1b;
    }

    .empty-state {
        text-align: center;
        padding: 4rem 2rem;
    }

    .empty-state svg {
        width: 72px;
        height: 72px;
        color: var(--gray-300);
        opacity: 0.5;
        margin-bottom: 1rem;
    }

    .empty-state h3 {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-700);
        margin: 0 0 0.5rem;
    }

    .empty-state p {
        margin: 0;
        color: var(--gray-500);
        font-size: 0.9rem;
    }

    .unread-item {
        cursor: pointer;
    }

    .unread-item:hover {
        background: #f0f9ff !important;
    }

    .unread-bg {
        background: #f0f9ff;
    }

    .footer-note {
        padding: 1rem 1.5rem;
        text-align: center;
        font-size: 0.75rem;
        color: var(--gray-500);
        background: var(--gray-50);
        border-top: 1px solid var(--gray-200);
    }

    @media (max-width: 768px) {
        body {
            padding: 1rem;
        }

        .notif-history-item {
            padding: 1rem;
        }

        .flex {
            flex-direction: column;
        }
    }
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<div class="dashboard-container">
    <?php
    $unreadCount = getUnreadNotificationCount($pdo, $userId);
    ?>

    <div class="card">
        <div class="card-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                Notification History
            </h3>
            <div class="btn-group">
                <?php if ($unreadCount > 0): ?>
                    <a href="notifications.php?mark_all_read=1" class="btn btn-sm btn-outline">Mark All Read</a>
                <?php endif; ?>
                <span class="badge <?= $unreadCount > 0 ? 'badge-submitted' : 'badge-pending' ?>"><?= $unreadCount ?>
                    unread</span>
            </div>
        </div>
        <div class="card-content no-padding">
            <?php if (empty($notifications)): ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                    </svg>
                    <h3>Your notification tray is empty</h3>
                    <p>Any updates regarding document reviews or task assignments will appear here.</p>
                    <div class="btn-group" style="justify-content: center; margin-top: 1.5rem;">
                        <a href="<?= $role === 'admin' ? 'admin_dashboard.php' : ($role === 'department' ? 'program_head_dashboard.php' : 'teacher_dashboard.php') ?>"
                            class="btn btn-primary">Back to Dashboard</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="flex flex-col">
                    <?php foreach ($notifications as $index => $n):
                        $style = $typeStyles[$n['type']] ?? $typeStyles['info'];
                        $isLast = ($index === count($notifications) - 1);
                        $isUnread = !$n['is_read'];

                        $docTitle = $n['doc_title'] ?? 'Document';

                        $timestamp = '';
                        $timestampUnix = 0;
                        if (!empty($n['created_at']) && $n['created_at'] !== '0000-00-00 00:00:00') {
                            $timestampUnix = strtotime($n['created_at']);
                            $timestamp = $timestampUnix > 0 ? timeAgo($n['created_at']) : 'Just now';
                        } else {
                            $timestamp = 'Just now';
                        }
                        ?>
                        <div class="notif-history-item flex gap-4 <?= $isUnread ? 'unread-bg' : '' ?>"
                            data-notification-id="<?= $n['id'] ?>">
                            <div class="stat-icon" style="color: <?= $style['color'] ?>;">
                                <?= $style['icon'] ?>
                            </div>
                            <div class="flex-1">
                                <div class="flex justify-between items-start mb-2">
                                    <div>
                                        <h4 class="font-bold text-base" style="margin: 0; color: var(--gray-900);">
                                            <?= sanitize($n['title']) ?>
                                        </h4>
                                        <div class="text-xs" style="color: var(--danger); margin-top: 4px;">
                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                style="width:12px;height:12px;vertical-align:middle;margin-right:0.25rem;"
                                                fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <span class="relative-time"
                                                data-timestamp="<?= $timestampUnix ?>"><?= $timestamp ?></span>
                                        </div>
                                    </div>
                                    <span
                                        class="badge <?= $isUnread ? 'badge-submitted' : 'badge-pending' ?> text-xs status-badge">
                                        <?= $isUnread ? 'Unread' : 'Read' ?>
                                    </span>
                                </div>
                                <p class="text-sm" style="margin: 0; color: var(--gray-600); line-height: 1.6;">
                                    <?= sanitize($n['message']) ?>
                                </p>

                                <?php if ($n['related_document_id']): ?>
                                    <div class="mt-4">
                                        <button class="btn btn-sm btn-outline view-btn" data-id="<?= $n['related_document_id'] ?>"
                                            data-type="<?= $n['doc_type'] ?? 'document' ?>" data-title="<?= sanitize($docTitle) ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none"
                                                viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                            View Related Item
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="footer-note">
                    Showing last 200 activities. Older notifications are automatically cleaned up.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>

    <script>
        function timeAgoFromTimestamp(timestamp) {
            const now = Math.floor(Date.now() / 1000);
            const diff = now - timestamp;
            if (diff < 60) return 'Just now';
            if (diff < 120) return '1 minute ago';
            if (diff < 3600) return Math.floor(diff / 60) + ' minutes ago';
            if (diff < 7200) return '1 hour ago';
            if (diff < 86400) return Math.floor(diff / 3600) + ' hours ago';
            if (diff < 172800) return '1 day ago';
            if (diff < 2592000) return Math.floor(diff / 86400) + ' days ago';
            if (diff < 5184000) return '1 month ago';
            if (diff < 31536000) return Math.floor(diff / 2592000) + ' months ago';
            if (diff < 63072000) return '1 year ago';
            return Math.floor(diff / 31536000) + ' years ago';
        }

        function updateRelativeTimes() {
            document.querySelectorAll('.relative-time').forEach(el => {
                const ts = parseInt(el.dataset.timestamp, 10);
                if (ts > 0) el.textContent = timeAgoFromTimestamp(ts);
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            updateRelativeTimes();
            setInterval(updateRelativeTimes, 10000);

            let lastNotificationId = 0;
            const notificationsContainer = document.querySelector('.notif-history-item.flex');

            if (notificationsContainer) {
                lastNotificationId = parseInt(notificationsContainer.dataset.notificationId) || 0;
            }

            function fetchNewNotifications() {
                fetch('notifications.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=get_notifications&last_id=' + lastNotificationId
                })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success && data.notifications && data.notifications.length > 0) {
                            updateNotificationBadge(data.unread_count);
                            renderNewNotifications(data.notifications);
                        }
                    })
                    .catch(err => console.error('Notification fetch error:', err));
            }

            function updateNotificationBadge(count) {
                const badges = document.querySelectorAll('.card-header .badge');
                badges.forEach(badge => {
                    if (badge.textContent.includes('unread')) {
                        const currentTotal = parseInt(document.querySelector('.card-header .badge').textContent) || 0;
                        const newTotal = currentTotal + count;
                        badge.textContent = newTotal + ' unread';
                        badge.className = count > 0 ? 'badge badge-submitted' : 'badge badge-pending';
                    }
                });
            }

            function renderNewNotifications(notifications) {
                const container = document.querySelector('.notif-list') || document.querySelector('.flex.flex-col');
                if (!container) return;

                notifications.forEach(n => {
                    if (n.id > lastNotificationId) {
                        lastNotificationId = n.id;
                        prependNotification(n);
                    }
                });
            }

            const svgIcons = {
                'success': '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
                'danger': '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>',
                'warning': '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>',
                'info': '<svg xmlns="http://www.w3.org/2000/svg" style="width:24px;height:24px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>'
            };

            function prependNotification(n) {
                const container = document.querySelector('.flex.flex-col');
                if (!container) return;

                const style = { 'success': '#059669', 'danger': '#dc2626', 'warning': '#f59e0b', 'info': '#6366f1' };
                const color = style[n.type] || style['info'];
                const iconSvg = svgIcons[n.type] || svgIcons['info'];
                const tsDate = n.created_at && n.created_at !== '0000-00-00 00:00:00' ? new Date(n.created_at) : null;
                const timestampUnix = tsDate ? Math.floor(tsDate.getTime() / 1000) : 0;
                const timestamp = timestampUnix > 0 ? `<span class="relative-time" data-timestamp="${timestampUnix}">${timeAgoFromTimestamp(timestampUnix)}</span>` : 'Just now';

                const html = `
            <div class="notif-history-item flex gap-4 unread-bg" data-notification-id="${n.id}" style="animation: fadeInUp 0.3s ease;">
                <div class="stat-icon" style="color: ${color};">
                    ${iconSvg}
                </div>
                <div class="flex-1">
                    <div class="flex justify-between items-start mb-2">
                        <div>
                            <h4 class="font-bold text-base" style="margin: 0; color: var(--gray-900);">${escapeHtml(n.title)}</h4>
                            <div class="text-xs" style="color: var(--danger); margin-top: 4px;">
                                <svg xmlns="http://www.w3.org/2000/svg" style="width:12px;height:12px;vertical-align:middle;margin-right:0.25rem;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                ${timestamp}
                            </div>
                        </div>
                        <span class="badge badge-submitted text-xs status-badge">Unread</span>
                    </div>
                    <p class="text-sm" style="margin: 0; color: var(--gray-600); line-height: 1.6;">${escapeHtml(n.message)}</p>
                </div>
            </div>
        `;

                const firstItem = container.querySelector('.notif-history-item');
                if (firstItem) {
                    firstItem.insertAdjacentHTML('beforebegin', html);
                } else {
                    container.innerHTML = html;
                }
            }

            function escapeHtml(text) {
                const div = document.createElement('div');
                div.textContent = text;
                return div.innerHTML;
            }

            document.querySelectorAll('.notif-history-item[data-notification-id]').forEach(item => {
                item.addEventListener('click', function (e) {
                    if (e.target.closest('.view-btn')) return;

                    const notificationId = parseInt(this.dataset.notificationId);
                    const statusBadge = this.querySelector('.status-badge');

                    if (statusBadge && statusBadge.textContent === 'Unread') {
                        fetch('notifications.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'action=mark_read&notification_id=' + notificationId
                        })
                            .then(res => res.json())
                            .then(data => {
                                if (data.success) {
                                    statusBadge.textContent = 'Read';
                                    statusBadge.className = 'badge badge-pending text-xs status-badge';
                                    this.style.background = '';
                                }
                            })
                            .catch(err => console.error('Mark read error:', err));
                    }
                });
            });

            setInterval(fetchNewNotifications, 5000);
        });
    </script>