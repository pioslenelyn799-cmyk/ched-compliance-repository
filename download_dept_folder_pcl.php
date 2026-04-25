<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// Include PclZip library
require_once 'pclzip.lib.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: admin_manage_document.php?error=Invalid department ID');
    exit;
}

$deptId = (int)$_GET['id'];

// Get department name
$stmt = $pdo->prepare("SELECT department_name FROM departments WHERE id = ?");
$stmt->execute([$deptId]);
$dept = $stmt->fetch();

if (!$dept) {
    header('Location: admin_manage_document.php?error=Department not found');
    exit;
}

// Get approved documents from documents table for this department
$documentsStmt = $pdo->prepare("
    SELECT d.*, 'document' as doc_source
    FROM documents d
    WHERE d.department_id = ? 
        AND d.archived = 0 
        AND d.status = 'approved_admin'
");
$documentsStmt->execute([$deptId]);
$documents = $documentsStmt->fetchAll();

// Get approved documents from ph_documents table for this department
$phDocumentsStmt = $pdo->prepare("
    SELECT pd.*, 'ph_document' as doc_source
    FROM ph_documents pd
    WHERE pd.department_id = ? 
        AND pd.status = 'approved_admin'
");
$phDocumentsStmt->execute([$deptId]);
$phDocuments = $phDocumentsStmt->fetchAll();

// Combine all documents
$allDocuments = array_merge($documents, $phDocuments);

if (empty($allDocuments)) {
    header('Location: admin_manage_document.php?error=No approved documents found for this department');
    exit;
}

// Create a temporary ZIP file
$tempDir = sys_get_temp_dir();
$zipFileName = $tempDir . DIRECTORY_SEPARATOR . 'dept_' . $deptId . '_' . time() . '.zip';

// Create array of files to add
$filesToZip = [];
foreach ($allDocuments as $doc) {
    $filePath = UPLOAD_PATH . $doc['file_path'];
    
    // Try multiple path formats
    if (!file_exists($filePath)) {
        $possiblePaths = [
            __DIR__ . '/uploads/' . $doc['file_path'],
            __DIR__ . '/../uploads/' . $doc['file_path'],
            UPLOAD_PATH . basename($doc['file_path']),
        ];
        
        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                $filePath = $path;
                break;
            }
        }
    }
    
    if (file_exists($filePath) && is_readable($filePath)) {
        // Create a safe filename
        $originalFilename = basename($doc['file_path']);
        $fileExtension = pathinfo($originalFilename, PATHINFO_EXTENSION);
        $safeTitle = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $doc['title']);
        $zipEntryName = $safeTitle . '_' . $doc['id'] . '_' . $doc['doc_source'] . '.' . $fileExtension;
        
        $filesToZip[] = [
            'local_path' => $filePath,
            'zip_name' => $zipEntryName
        ];
    }
}

if (empty($filesToZip)) {
    header('Location: admin_manage_document.php?error=No files could be found for download');
    exit;
}

// Create ZIP using PclZip
$zip = new PclZip($zipFileName);
$fileList = [];
foreach ($filesToZip as $file) {
    $fileList[] = array(
        PCLZIP_ATT_FILE_NAME => $file['local_path'],
        PCLZIP_ATT_FILE_NEW_FULL_NAME => $file['zip_name']
    );
}

// Create the archive
$result = $zip->create($fileList);
if ($result == 0) {
    error_log("PclZip Error: " . $zip->errorInfo(true));
    header('Location: admin_manage_document.php?error=Failed to create ZIP file: ' . $zip->errorInfo(true));
    exit;
}

// Verify ZIP file
if (!file_exists($zipFileName) || filesize($zipFileName) === 0) {
    header('Location: admin_manage_document.php?error=Generated ZIP file is invalid');
    exit;
}

// Log the download
logAudit($pdo, 'download_department_zip', 'Downloaded department ZIP: ' . $dept['department_name'], 'department', $deptId);

// Clean output buffer
while (ob_get_level()) {
    ob_end_clean();
}

// Set headers
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . sanitizeFilename($dept['department_name']) . '_documents.zip"');
header('Content-Length: ' . filesize($zipFileName));
header('Cache-Control: private, no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Read file
readfile($zipFileName);

// Clean up
if (file_exists($zipFileName)) {
    unlink($zipFileName);
}

exit;

function sanitizeFilename($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9_\-\.\s]/', '_', $filename);
    $filename = preg_replace('/\s+/', ' ', $filename);
    $filename = trim($filename);
    return substr($filename, 0, 100);
}
?>
