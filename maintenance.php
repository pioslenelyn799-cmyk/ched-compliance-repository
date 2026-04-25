<?php
define('CHED_APP', true);
require_once 'config.php';

echo "Running maintenance...\n";
$archived = autoArchiveDocuments($pdo);
echo "Archived $archived expired documents.\n";
autoExpireRequirements($pdo);
echo "Requirements expiry sync completed.\n";

// Cleanup missing files
echo "\nCleaning up documents with missing files...\n";
$cleanupResults = cleanupMissingFiles($pdo);
echo "Deleted {$cleanupResults['documents_deleted']} documents with missing files.\n";
echo "Deleted {$cleanupResults['ph_documents_deleted']} ph_documents with missing files.\n";
if (!empty($cleanupResults['errors'])) {
    echo "Errors encountered:\n";
    foreach ($cleanupResults['errors'] as $error) {
        echo "  - $error\n";
    }
}
echo "Done.\n";