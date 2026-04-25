<?php
define('CHED_APP', true);
require_once 'config.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    if (isset($_SESSION['user_id'])) {
        try {
            $stmt = $pdo->prepare('INSERT INTO audit_trail (user_id, action, description) VALUES (?, ?, ?)');
            $stmt->execute([$_SESSION['user_id'], 'logout', 'User logged out: ' . ($_SESSION['user_name'] ?? '')]);
        } catch (Exception $e) {}
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}
header('Location: login.php');
exit;
