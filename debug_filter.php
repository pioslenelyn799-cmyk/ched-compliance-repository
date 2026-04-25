<?php
require_once 'config.php';

// Simulate the exact query
$pendingConditions = ["d.status = 'pending_admin'"];
$pendingWhere = 'WHERE ' . implode(' AND ', $pendingConditions);

$pendingDocs = $pdo->prepare("
    SELECT d.*,
           dept.department_name,
           ph.name AS ph_name,
           uploader.name as uploader_name,
           'document' AS doc_source,
           d.validity_status
    FROM documents d
    JOIN departments dept ON d.department_id = dept.id
    LEFT JOIN users ph ON d.reviewed_by_program_head = ph.id
    LEFT JOIN users uploader ON d.uploaded_by = uploader.id
    $pendingWhere
    AND d.version = (
        SELECT MAX(d2.version)
        FROM documents d2
        WHERE IF(d.teacher_requirement_id IS NOT NULL,
                 d2.teacher_requirement_id = d.teacher_requirement_id,
                 d2.id = d.id)
    )
    ORDER BY d.upload_date DESC
    LIMIT 300
");
$pendingDocs->execute();
$pendingDocs = $pendingDocs->fetchAll();

echo "Query result count: " . count($pendingDocs) . "\n\n";

// Check file filter
foreach ($pendingDocs as $doc) {
    $filePath = $doc['file_path'] ?? null;
    echo "Doc: {$doc['title']}, file_path: $filePath\n";
    
    if (empty($filePath)) {
        echo "  -> Empty file_path, filtered out\n";
        continue;
    }
    
    $fullPath = UPLOAD_PATH . $filePath;
    echo "  -> fullPath: $fullPath\n";
    echo "  -> file_exists: " . (file_exists($fullPath) ? 'YES' : 'NO') . "\n";
    echo "  -> is_file: " . (is_file($fullPath) ? 'YES' : 'NO') . "\n";
}