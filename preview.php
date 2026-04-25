<?php

define('CHED_APP', true);
require_once 'config.php';
require_once 'vendor/autoload.php';

use PhpOffice\PhpWord\IOFactory as WordFactory;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetFactory;

// Increase limits for large files
set_time_limit(300);
ini_set('memory_limit', '512M');

// Helper to determine cache path
function getCachePath($filePath, $type) {
    $cacheDir = UPLOAD_PATH . 'preview_cache/';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    $key = md5($filePath . filemtime($filePath));
    return $cacheDir . "{$key}_{$type}.html";
}

// Fetch document record
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$source = $_GET['source'] ?? '';
$download = isset($_GET['download']) && $_GET['download'] == '1';
if (!$id || !$source) {
    http_response_code(400);
    die('Missing parameters');
}

// Handle download mode - force download
if ($download) {
    $file = null;
    switch ($source) {
        case 'document':
            $stmt = $pdo->prepare("SELECT file_path, filename FROM documents WHERE id = ?");
            $stmt->execute([$id]);
            $file = $stmt->fetch();
            break;
        case 'ph_document':
            $stmt = $pdo->prepare("SELECT file_path, filename FROM ph_documents WHERE id = ?");
            $stmt->execute([$id]);
            $file = $stmt->fetch();
            break;
        case 'ph_requirement':
            $stmt = $pdo->prepare("SELECT file_path, COALESCE(filename, title) as filename FROM ph_requirements WHERE id = ?");
            $stmt->execute([$id]);
            $file = $stmt->fetch();
            break;
        case 'ph_repository':
            $stmt = $pdo->prepare("SELECT file_path, COALESCE(filename, title) as filename FROM ph_repository WHERE id = ?");
            $stmt->execute([$id]);
            $file = $stmt->fetch();
            break;
        default:
            http_response_code(400);
            die('Invalid source');
    }
    
    if (!$file || empty($file['file_path'])) {
        http_response_code(404);
        die('Document not found');
    }
    
    $file_path = UPLOAD_PATH . $file['file_path'];
    if (!file_exists($file_path) || !is_readable($file_path)) {
        http_response_code(404);
        die('File not found or unreadable');
    }
    
    $ext = strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION));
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
    header('Content-Disposition: attachment; filename="' . rawurlencode($file['filename']) . '"');
    header('Content-Length: ' . filesize($file_path));
    readfile($file_path);
    exit;
}

$file = null;
switch ($source) {
    case 'document':
        $stmt = $pdo->prepare("SELECT file_path, filename FROM documents WHERE id = ?");
        $stmt->execute([$id]);
        $file = $stmt->fetch();
        break;
    case 'ph_document':
        $stmt = $pdo->prepare("SELECT file_path, filename FROM ph_documents WHERE id = ?");
        $stmt->execute([$id]);
        $file = $stmt->fetch();
        break;
    case 'ph_requirement':
        $stmt = $pdo->prepare("SELECT file_path, COALESCE(filename, title) as filename FROM ph_requirements WHERE id = ?");
        $stmt->execute([$id]);
        $file = $stmt->fetch();
        break;
    case 'ph_repository':
        $stmt = $pdo->prepare("SELECT file_path, COALESCE(filename, title) as filename FROM ph_repository WHERE id = ?");
        $stmt->execute([$id]);
        $file = $stmt->fetch();
        break;
    default:
        http_response_code(400);
        die('Invalid source');
}

if (!$file || empty($file['file_path'])) {
    http_response_code(404);
    die('Document not found');
}

$file_path = UPLOAD_PATH . $file['file_path'];
if (!file_exists($file_path) || !is_readable($file_path)) {
    http_response_code(404);
    die('File not found or unreadable');
}

$ext = strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION));

// ---------- PDF and Images: Stream directly ----------
if (in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'])) {
    $mime = match ($ext) {
        'pdf'   => 'application/pdf',
        'jpg', 'jpeg' => 'image/jpeg',
        'png'   => 'image/png',
        'gif'   => 'image/gif',
        'webp'  => 'image/webp',
        default => 'application/octet-stream'
    };
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . rawurlencode($file['filename']) . '"');
    header('Content-Length: ' . filesize($file_path));
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Expires: 0');
    readfile($file_path);
    exit;
}

// ---------- Word Documents ----------
if (in_array($ext, ['doc', 'docx'])) {
    // Check if ZipArchive extension is available
    if (!class_exists('ZipArchive')) {
        // Show user-friendly message with download option
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Preview Unavailable</title>
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; padding: 40px; background: #f5f5f5; }
                    .container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; }
                    h2 { color: #d97706; }
                    p { color: #666; }
                    .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: white; text-decoration: none; border-radius: 6px; margin-top: 15px; }
                    .btn:hover { background: #1d4ed8; }
                </style>
            </head>
            <body>
                <div class="container">
                    <h2>Preview Not Available</h2>
                    <p>Word document preview requires the ZIP extension to be enabled on the server.</p>
                    <p>Please contact your system administrator to enable the php_zip extension.</p>
                    <a href="preview.php?id=' . $id . '&source=' . $source . '&download=1" class="btn">Download Document</a>
                </div>
            </body>
            </html>';
        exit;
    }
    
    $cachePath = getCachePath($file_path, 'word');
    if (file_exists($cachePath)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($cachePath);
        exit;
    }

    try {
        $phpWord = WordFactory::load($file_path);
        $htmlWriter = new \PhpOffice\PhpWord\Writer\HTML($phpWord);
        ob_start();
        $htmlWriter->save('php://output');
        $html = ob_get_clean();

        // Wrap in responsive HTML document
        $finalHtml = '<!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>' . htmlspecialchars($file['filename']) . '</title>
                <style>
                    body {
                        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                        margin: 0;
                        padding: 20px;
                        line-height: 1.5;
                        background: #f5f5f5;
                        color: #333;
                    }
                    .document-container {
                        max-width: 100%;
                        background: white;
                        padding: 20px;
                        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                        border-radius: 8px;
                    }
                    table {
                        border-collapse: collapse;
                        width: 100%;
                        margin: 1em 0;
                    }
                    td, th {
                        border: 1px solid #ddd;
                        padding: 8px;
                        vertical-align: top;
                    }
                    img {
                        max-width: 100%;
                        height: auto;
                    }
                    @media (max-width: 768px) {
                        body { padding: 10px; }
                        td, th { padding: 4px; }
                    }
                </style>
            </head>
            <body>
                <div class="document-container">' . $html . '</div>
            </body>
            </html>';

        // Cache the result
        file_put_contents($cachePath, $finalHtml);

        header('Content-Type: text/html; charset=utf-8');
        echo $finalHtml;
        exit;
    } catch (Exception $e) {
        error_log("Word conversion error: " . $e->getMessage());
        // Fallback: display error with download link
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>Preview Error</title><meta charset="UTF-8"></head><body>';
        echo '<p>Unable to preview this Word document. <a href="' . htmlspecialchars(BASE_URL . 'uploads/' . $file['file_path']) . '" download>Click here to download</a>.</p>';
        echo '<p>Error: ' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '</body></html>';
        exit;
    }
}

// ---------- Excel Documents ----------
if (in_array($ext, ['xls', 'xlsx'])) {
    // Check if ZipArchive extension is available
    if (!class_exists('ZipArchive')) {
        // Show user-friendly message with download option
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Preview Unavailable</title>
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; padding: 40px; background: #f5f5f5; }
                    .container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; }
                    h2 { color: #d97706; }
                    p { color: #666; }
                    .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: white; text-decoration: none; border-radius: 6px; margin-top: 15px; }
                    .btn:hover { background: #1d4ed8; }
                </style>
            </head>
            <body>
                <div class="container">
                    <h2>Preview Not Available</h2>
                    <p>Excel document preview requires the ZIP extension to be enabled on the server.</p>
                    <p>Please contact your system administrator to enable the php_zip extension.</p>
                    <a href="preview.php?id=' . $id . '&source=' . $source . '&download=1" class="btn">Download Document</a>
                </div>
            </body>
            </html>';
        exit;
    }
    
    $cachePath = getCachePath($file_path, 'excel');
    if (file_exists($cachePath)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($cachePath);
        exit;
    }

    try {
        $spreadsheet = SpreadsheetFactory::load($file_path);
        $htmlWriter = new \PhpOffice\PhpSpreadsheet\Writer\Html($spreadsheet);
        ob_start();
        $htmlWriter->save('php://output');
        $html = ob_get_clean();

        // Wrap with responsive CSS
        $finalHtml = '<!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>' . htmlspecialchars($file['filename']) . '</title>
                <style>
                    body {
                        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                        margin: 0;
                        padding: 20px;
                        background: #f5f5f5;
                    }
                    .excel-container {
                        max-width: 100%;
                        overflow-x: auto;
                        background: white;
                        padding: 20px;
                        border-radius: 8px;
                        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                    }
                    table {
                        border-collapse: collapse;
                        min-width: 100%;
                    }
                    td, th {
                        border: 1px solid #ddd;
                        padding: 8px;
                        text-align: left;
                        white-space: nowrap;
                    }
                    @media (max-width: 768px) {
                        td, th { padding: 4px; }
                    }
                </style>
            </head>
            <body>
                <div class="excel-container">' . $html . '</div>
            </body>
            </html>';

        file_put_contents($cachePath, $finalHtml);

        header('Content-Type: text/html; charset=utf-8');
        echo $finalHtml;
        exit;
    } catch (Exception $e) {
        error_log("Excel conversion error: " . $e->getMessage());
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>Preview Error</title><meta charset="UTF-8"></head><body>';
        echo '<p>Unable to preview this Excel file. <a href="' . htmlspecialchars(BASE_URL . 'uploads/' . $file['file_path']) . '" download>Click here to download</a>.</p>';
        echo '<p>Error: ' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '</body></html>';
        exit;
    }
}

// ---------- Unsupported Format ----------
header('Content-Type: text/html; charset=utf-8');
http_response_code(415);
echo '<!DOCTYPE html><html><head><title>Unsupported Format</title><meta charset="UTF-8"></head><body>';
echo '<p>The file type <strong>' . htmlspecialchars($ext) . '</strong> cannot be previewed directly. <a href="' . htmlspecialchars(BASE_URL . 'uploads/' . $file['file_path']) . '" download>Click here to download the file</a>.</p>';
echo '</body></html>';
exit;