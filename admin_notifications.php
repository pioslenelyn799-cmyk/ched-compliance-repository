<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// Redirect to unified notifications page
header('Location: notifications.php');
exit;