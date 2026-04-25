<?php
/**
 * PH Document Streamer
 * Serves files from ph_documents and ph_requirements tables
 */

if (!defined('CHED_APP')) {
    exit;
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$download = isset($_GET['download']) && $_GET['download'] == '1';

if (!$id) {
    http_response_code(400);
    exit('Missing document ID');
}

$source = $_GET['source'] ?? '';

// Try ph_documents first
$stmt = $pdo->prepare("SELECT file_path, filename FROM ph_documents WHERE id = ?");
$stmt->execute([$id]);
$file = $stmt->fetch();

if (!$file) {
    // Try ph_requirements
    $stmt = $pdo->prepare("SELECT file_path, COALESCE(filename, title) as filename FROM ph_requirements WHERE id = ?");
    $stmt->execute([$id]);
    $file = $stmt->fetch();
}

if (!$file || empty($file['file_path'])) {
    http_response_code(404);
    exit('Document not found');
}

$file_path = UPLOAD_PATH . $file['file_path'];

if (!file_exists($file_path) || !is_readable($file_path)) {
    http_response_code(404);
    exit('File not found or unreadable');
}

$filename = $file['filename'] ?? basename($file['file_path']);
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

$mimeTypes = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp'
];

$mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';

header('Content-Type: ' . $mimeType);
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($filename) . '"');
header('Content-Length: ' . filesize($file_path));
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Expires: 0');

readfile($file_path);
exit;
