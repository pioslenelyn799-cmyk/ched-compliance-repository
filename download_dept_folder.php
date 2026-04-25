<?php
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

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

// Check if ZipArchive is available
if (!class_exists('ZipArchive')) {
    header('Location: admin_manage_document.php?error=ZIP extension is not enabled on the server');
    exit;
}

// Create a temporary ZIP file with proper extension
$tempDir = sys_get_temp_dir();
$zipFileName = $tempDir . DIRECTORY_SEPARATOR . 'dept_' . $deptId . '_' . time() . '.zip';

// Create ZIP archive
$zip = new ZipArchive();
$result = $zip->open($zipFileName, ZipArchive::CREATE | ZipArchive::OVERWRITE);
if ($result !== TRUE) {
    error_log("Failed to create ZIP file: " . $zipFileName . " - Error code: " . $result);
    header('Location: admin_manage_document.php?error=Cannot create ZIP file. Error code: ' . $result);
    exit;
}

// Add files to ZIP
$filesAdded = 0;
$addedFiles = [];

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
        // Sanitize filename for ZIP
        $originalFilename = basename($doc['file_path']);
        $fileExtension = pathinfo($originalFilename, PATHINFO_EXTENSION);
        
        // Create a safe filename for ZIP
        $safeTitle = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $doc['title']);
        $zipEntryName = $safeTitle . '_' . $doc['id'] . '_' . $doc['doc_source'] . '.' . $fileExtension;
        
        // Avoid duplicate filenames in ZIP
        $counter = 1;
        $originalZipEntryName = $zipEntryName;
        while (in_array($zipEntryName, $addedFiles)) {
            $zipEntryName = pathinfo($originalZipEntryName, PATHINFO_FILENAME) 
                          . '_' . $counter 
                          . '.' . pathinfo($originalZipEntryName, PATHINFO_EXTENSION);
            $counter++;
        }
        
        // Add file to ZIP
        if ($zip->addFile($filePath, $zipEntryName)) {
            $filesAdded++;
            $addedFiles[] = $zipEntryName;
            error_log("Added file to ZIP: " . $filePath . " as " . $zipEntryName);
        } else {
            error_log("Failed to add file to ZIP: " . $filePath);
        }
    } else {
        error_log("File not found or not readable: " . $doc['file_path']);
    }
}

// Close the ZIP archive
if (!$zip->close()) {
    error_log("Failed to close ZIP archive: " . $zipFileName);
    header('Location: admin_manage_document.php?error=Failed to create ZIP file');
    exit;
}

if ($filesAdded === 0) {
    if (file_exists($zipFileName)) {
        unlink($zipFileName);
    }
    header('Location: admin_manage_document.php?error=No files could be found for download');
    exit;
}

// Verify the ZIP file is valid
if (!file_exists($zipFileName) || filesize($zipFileName) === 0) {
    error_log("ZIP file is empty or doesn't exist: " . $zipFileName);
    header('Location: admin_manage_document.php?error=Generated ZIP file is invalid');
    exit;
}

// Log the download
logAudit($pdo, 'download_department_zip', 'Downloaded department ZIP: ' . $dept['department_name'], 'department', $deptId);

// Clean output buffer
while (ob_get_level()) {
    ob_end_clean();
}

// Set headers for ZIP download
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . sanitizeFilename($dept['department_name']) . '_documents.zip"');
header('Content-Length: ' . filesize($zipFileName));
header('Cache-Control: private, no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Read the file
if (readfile($zipFileName) === FALSE) {
    error_log("Failed to read ZIP file for output: " . $zipFileName);
}

// Clean up temporary file
if (file_exists($zipFileName)) {
    unlink($zipFileName);
}

exit;

// Helper function to sanitize filename
function sanitizeFilename($filename) {
    // Remove any characters that are not safe for filenames
    $filename = preg_replace('/[^a-zA-Z0-9_\-\.\s]/', '_', $filename);
    // Replace multiple spaces with single space
    $filename = preg_replace('/\s+/', ' ', $filename);
    // Trim and limit length
    $filename = trim($filename);
    if (strlen($filename) > 100) {
        $filename = substr($filename, 0, 100);
    }
    return $filename;
}
?>
