<?php
/**
 * SECURE FILE STREAMER
 * Serves files from uploads directory with proper validation
 */

if (!defined('CHED_APP')) {
    exit;
}

// ── SECURITY: Validate and sanitize file path ──
$allowed_dir = realpath(__DIR__ . '/uploads/');
$requested_path = $_GET['path'] ?? '';
$download = isset($_GET['download']) && $_GET['download'] === '1';

if (!$requested_path) {
    http_response_code(400);
    exit('Missing file path');
}

$requested = realpath($allowed_dir . '/' . $requested_path);

if (!$requested || strpos($requested, $allowed_dir) !== 0 || !file_exists($requested)) {
    http_response_code(404);
    exit('File not found or access denied.');
}

// ── FILE INFO ──
$filename = basename($requested);
$filesize = filesize($requested);
$file_ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mime_type = mime_content_type($requested);

// ── SECURITY HEADERS ──
header('Content-Description: File Transfer');
header('Content-Type: ' . $mime_type);
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($filename) . '"');
header('Content-Transfer-Encoding: binary');
header('Connection: Keep-Alive');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . $filesize);
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

// ── OUTPUT FILE ──
readfile($requested);
exit;