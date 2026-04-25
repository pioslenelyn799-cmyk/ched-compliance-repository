<?php
/**
 * Simple API for real-time data
 */

define('CHED_APP', true);
require_once 'config.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

if ($action === 'get_daily_uploads') {
    $date = $_GET['date'] ?? date('Y-m-d');
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE DATE(upload_date) = ? AND archived = 0");
    $stmt->execute([$date]);
    $count = (int) $stmt->fetchColumn();
    
    echo json_encode(['count' => $count, 'date' => $date]);
    exit;
}

if ($action === 'get_weekly_activity') {
    $labels = [];
    $counts = [];
    
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $labels[] = date('D', strtotime($date));
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE DATE(upload_date) = ? AND archived = 0");
        $stmt->execute([$date]);
        $counts[] = (int) $stmt->fetchColumn();
    }
    
    echo json_encode(['labels' => $labels, 'counts' => $counts]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);