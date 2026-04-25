<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: admin_manage_document.php?error=Invalid document ID');
    exit;
}

$docId = (int)$_GET['id'];

// Get the document
$stmt = $pdo->prepare("
    SELECT pd.*, dep.department_name
    FROM ph_documents pd
    JOIN departments dep ON pd.department_id = dep.id
    WHERE pd.id = ? AND pd.status = 'approved_admin'
");
$stmt->execute([$docId]);
$document = $stmt->fetch();

if (!$document) {
    header('Location: admin_manage_document.php?error=Document not found or not approved');
    exit;
}

$filePath = UPLOAD_PATH . $document['file_path'];

if (!file_exists($filePath)) {
    // Try to find the file with different path formats
    $possiblePaths = [
        $filePath,
        __DIR__ . '/uploads/' . $document['file_path'],
        __DIR__ . '/../uploads/' . $document['file_path'],
        UPLOAD_PATH . basename($document['file_path']),
    ];
    
    $found = false;
    foreach ($possiblePaths as $path) {
        if (file_exists($path)) {
            $filePath = $path;
            $found = true;
            break;
        }
    }
    
    if (!$found) {
        header('Location: admin_manage_document.php?error=File not found on server: ' . htmlspecialchars($document['file_path']));
        exit;
    }
}

// Log the download
logAudit($pdo, 'download_document', 'Downloaded PH document: ' . $document['title'], 'ph_document', $docId);

// Set headers for download
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($document['file_path']) . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private');
header('Pragma: private');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

readfile($filePath);
exit;
?>
