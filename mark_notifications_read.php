<?php
define('CHED_APP', true);
require_once 'config.php';

if (isset($_SESSION['user_id'])) {
    markNotificationsRead($pdo, (int)$_SESSION['user_id']);
}
header('Content-Type: application/json');
echo json_encode(['ok' => true]);
