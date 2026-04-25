<?php

require_once __DIR__ . '/performance.php';

if (!defined('CHED_APP')) {
    exit;
}

if (defined('HEADER_ALREADY_LOADED')) {
    return;
}
define('HEADER_ALREADY_LOADED', true);

if (!function_exists('render_icon')) {
    function render_icon(string $name): string {
        $icons = [
            'bell' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>',
            'bell-off' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13.73 21a2 2 0 0 1-3.46 0"/><path d="M18.63 13A17.89 17.89 0 0 1 18 8"/><path d="M6.26 6.26A5.86 5.86 0 0 0 6 8c0 7-3 9-3 9h14"/><path d="M18 8a6 6 0 0 0-9.33-5"/><path d="m1 1 22 22"/><path d="M17 17H3"/></svg>',
            'check-circle' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
            'x-circle' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>',
            'info' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>',
            'alert-triangle' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
            'menu' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" x2="21" y1="6" y2="6"/><line x1="3" x2="21" y1="12" y2="12"/><line x1="3" x2="21" y1="18" y2="18"/></svg>',
            'folder' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 4H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/></svg>',
            'folder-open' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 14 1.45-2.9A2 2 0 0 1 9.24 10H20a2 2 0 0 1 1.94 2.5l-1.55 6a2 2 0 0 1-1.94 1.5H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4a2 2 0 0 1 1.8.1l.9-1.2a2 2 0 0 1 2.1-.4l3.2 1.2a2 2 0 0 1 1.2 2.3V13"/></svg>',
            'file' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/><line x1="10" x2="8" y1="9" y2="9"/></svg>',
            'file-text' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/></svg>',
            'download' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>',
            'clipboard' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/></svg>',
            'calendar' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>',
            'eye' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
            'trash' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>',
            'chevron-down' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
            'chevron-up' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"/></svg>',
            'archive' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M4 6v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6"/><path d="M10 12h4"/><path d="M4 10h16"/></svg>',
            'lock' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
            'unlock' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>',
            'circle' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/></svg>',
            'circle-check' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>',
            'search' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
        ];
        return $icons[$name] ?? '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1"/></svg>';
    }
}

// OPTIMIZED: Cache notification count in session for 10 seconds
$unreadCount = 0;
if (isset($_SESSION['user_id'])) {
    $notifCacheKey = 'notif_count_' . $_SESSION['user_id'];
    $notifCacheTime = 'notif_time_' . $_SESSION['user_id'];
    
    if (!isset($_SESSION[$notifCacheKey]) || (time() - ($_SESSION[$notifCacheTime] ?? 0) > 10)) {
        $unreadCount = getUnreadNotificationCount($pdo, (int) $_SESSION['user_id']);
        $_SESSION[$notifCacheKey] = $unreadCount;
        $_SESSION[$notifCacheTime] = time();
    } else {
        $unreadCount = $_SESSION[$notifCacheKey] ?? 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'CHED Compliance Repository' ?></title>
    <meta name="description"
        content="CHED Compliance Repository System - Digital document management for educational standards">

    <!-- Base Styles -->
    <style>
        /* Base Resets and Layout Variables */
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-light: #eff6ff;
            --danger: #ef4444;
            --white: #ffffff;
            --text: #0f172a;
            --text-light: #475569;
            --text-muted: #94a3b8;
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-900: #0f172a;
            --border: #e2e8f0;
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 80px;
            --topbar-height: 70px;
            --radius-sm: 10px;
            --transition: 0.25s cubic-bezier(0.4, 0, 0.2, 1);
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
            color: var(--text);
            background: var(--gray-50);
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
        }

        /* Essential Utility for Top Navbar/Main Layout */
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            transition: margin-left var(--transition);
            display: flex;
            flex-direction: column;
        }

        body.sidebar-collapsed .main-content {
            margin-left: var(--sidebar-collapsed-width);
        }

        .top-navbar {
            background: var(--white);
            height: var(--topbar-height);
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
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.1rem;
            transition: var(--transition);
        }

        .notif-btn:hover {
            background: var(--gray-200);
            transform: translateY(-1px);
        }

        .notif-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--danger);
            color: var(--white);
            font-size: 0.65rem;
            font-weight: 700;
            width: 18px;
            height: 18px;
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
            border-radius: 10px;
            background: var(--gray-50);
            border: 1px solid var(--border);
        }

        .user-menu .avatar {
            width: 30px;
            height: 30px;
            background: linear-gradient(135deg, #2563eb 0%, #3b82f6 100%);
            color: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .user-menu span {
            font-weight: 600;
            font-size: 0.85rem;
        }

        .notif-dropdown {
            display: none;
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 380px;
            max-height: 500px;
            background: var(--white);
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            border: 1px solid var(--border);
            z-index: 1000;
            overflow: hidden;
            animation: slideDown 0.2s ease-out;
        }

        .notif-dropdown.show {
            display: flex;
            flex-direction: column;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .notif-dropdown-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border);
            background: var(--gray-50);
        }

        .notif-dropdown-header span {
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--text);
        }

        .notif-dropdown-header a {
            font-size: 0.75rem;
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s;
        }

        .notif-dropdown-header a:hover {
            color: var(--primary-dark);
        }

        .notif-list {
            flex: 1;
            overflow-y: auto;
            max-height: 400px;
        }

        .notif-item {
            display: flex;
            gap: 0.75rem;
            padding: 0.875rem 1.25rem;
            border-bottom: 1px solid var(--gray-100);
            text-decoration: none;
            color: inherit;
            transition: background 0.15s;
            cursor: pointer;
        }

        .notif-item:hover {
            background: var(--gray-50);
        }

        .notif-item.unread {
            background: var(--primary-light);
        }

        .notif-item.unread:hover {
            background: #dbeafe;
        }

        .notif-icon {
            flex-shrink: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .notif-icon svg {
            width: 20px;
            height: 20px;
        }

        .notif-icon.success svg { color: #22c55e; }
        .notif-icon.danger svg { color: #ef4444; }
        .notif-icon.warning svg { color: #f59e0b; }
        .notif-icon.info svg { color: #3b82f6; }

        .notif-content {
            flex: 1;
            min-width: 0;
        }

        .notif-title {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text);
            margin-bottom: 0.25rem;
            line-height: 1.3;
        }

        .notif-msg {
            font-size: 0.75rem;
            color: var(--text-light);
            line-height: 1.4;
            margin-bottom: 0.25rem;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        .notif-time {
            font-size: 0.7rem;
            color: #d32f2f;
        }

        .notif-empty-state {
            padding: 3rem 1.5rem;
            text-align: center;
            color: var(--text-muted);
        }

        .notif-empty-state p {
            font-size: 0.8rem;
            margin: 0;
        }

        .notif-dropdown-footer {
            padding: 0.75rem 1.25rem;
            text-align: center;
            border-top: 1px solid var(--border);
            background: var(--gray-50);
        }

        .notif-dropdown-footer a {
            font-size: 0.75rem;
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s;
        }

        .notif-dropdown-footer a:hover {
            color: var(--primary-dark);
        }

        .content-area {
            padding: 1rem;
            flex: 1;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0 !important;
            }

            .top-navbar {
                position: sticky;
                top: 0;
            }
        }

        @media (max-width: 480px) {
            .notif-dropdown {
                width: calc(100vw - 2rem);
                right: 1rem;
            }
        }
    </style>

    <!-- Sidebar styles -->
    <link rel="stylesheet" href="includes/sidebar.css">

    <!-- Page Specific Styles -->
    <?php if (isset($extraStyles))
        echo $extraStyles; ?>

    <!-- Dependencies for Document Preview -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
    <script>
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';
    </script>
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
    document.addEventListener('DOMContentLoaded', function() {
        updateRelativeTimes();
        setInterval(updateRelativeTimes, 10000);
    });
    </script>
</head>

<body class="<?= $bodyClass ?? '' ?>">
    <?php include_once 'includes/sidebar.php'; ?>
    <main class="main-content">
        <div class="top-navbar">
            <div class="navbar-left">
                <h1 class="page-title"><?= $pageTitle ?? 'Dashboard' ?></h1>
            </div>
            <div class="navbar-right">
                <button class="notif-btn" id="notifBtn" title="Notifications">
                    <?= render_icon('bell') ?>
                    <?php if ($unreadCount > 0): ?>
                        <span class="notif-count" id="notifCountBadge"><?= $unreadCount ?></span>
                    <?php endif; ?>
                </button>

            </div>

            <div id="notifDropdown" class="notif-dropdown">
                <div class="notif-dropdown-header">
                    <span>Notifications</span>
                    <a href="notifications.php" style="font-size:0.75rem; color: var(--primary); font-weight: 600;">View
                        History</a>
                </div>
                <div class="notif-list">
                    <?php
                    if (isset($_SESSION['user_id'])) {
                        $recentNotifs = fetchRecentValidNotifications($pdo, $_SESSION['user_id'], 6);
                        $notifs = $recentNotifs;

                        if (empty($notifs)) {
                            echo '<div class="notif-empty-state">
                                    <div style="font-size: 1.5rem; margin-bottom: 0.5rem; opacity: 0.3;">' . render_icon('bell') . '</div>
                                    <p>No new updates</p>
                                  </div>';
                        } else {
                            foreach ($notifs as $n) {
                                $iconName = $n['type'] === 'success' ? 'check-circle' : ($n['type'] === 'danger' ? 'x-circle' : 'info');
                                if ($n['type'] === 'warning') $iconName = 'alert-triangle';

                                $unreadClass = $n['is_read'] ? '' : 'unread';
                                $iconClass = $n['type'] === 'success' ? 'success' : ($n['type'] === 'danger' ? 'danger' : ($n['type'] === 'warning' ? 'warning' : 'info'));
                                $title = sanitize($n['title']);
                                $msg = sanitize(substr($n['message'], 0, 70)) . (strlen($n['message']) > 70 ? '...' : '');
                                $timeUnix = $n['created_at'] && $n['created_at'] !== '0000-00-00 00:00:00' ? strtotime($n['created_at']) : 0;
                                $time = $timeUnix > 0 ? "<span class=\"relative-time\" data-timestamp=\"$timeUnix\">" . timeAgo($n['created_at']) . "</span>" : 'Just now';

                                echo "<a href='notifications.php' class='notif-item $unreadClass'>
                                        <span class='notif-icon <?= $iconClass ?>'>" . render_icon($iconName) . "</span>
                                        <div class='notif-content'>
                                            <div class='notif-title'>$title</div>
                                            <div class='notif-msg'>$msg</div>
                                            <div class='notif-time'>$time</div>
                                        </div>
                                      </a>";
                            }
                            echo '<div class="notif-dropdown-footer">
                                    <a href="notifications.php">See all notifications</a>
                                  </div>';
                        }
                    } else {
                        echo '<div class="notif-item"><span style="color:var(--text-light); font-size:0.8rem;">Session expired</span></div>';
                    }
                    ?>
                </div>
            </div>
        </div>
        <div class="content-area">