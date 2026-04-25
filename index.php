<?php
define('CHED_APP', true);
require_once 'config.php';

// Redirect based on role
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header('Location: admin_dashboard.php');
            break;
        case 'department':
            header('Location: program_head_dashboard.php');
            break;
        case 'teacher':
            header('Location: teacher_dashboard.php');
            break;
    }
    exit;
}
header('Location: login.php');
exit;
