<?php
require_once 'config.php';

echo "=== ph_documents with pending_admin ===\n";
$docs = $pdo->query("
    SELECT id, title, status, archived, version 
    FROM ph_documents 
    WHERE status = 'pending_admin'
")->fetchAll(PDO::FETCH_ASSOC);
foreach($docs as $d) {
    echo "ID: {$d['id']}, Title: {$d['title']}, Status: {$d['status']}, Archived: {$d['archived']}\n";
}
if (empty($docs)) echo "(none)\n";

echo "\n=== ALL ph_documents ===\n";
$docs = $pdo->query("
    SELECT id, title, status, archived, version 
    FROM ph_documents 
    ORDER BY id
")->fetchAll(PDO::FETCH_ASSOC);
foreach($docs as $d) {
    echo "ID: {$d['id']}, Title: {$d['title']}, Status: {$d['status']}, Archived: {$d['archived']}\n";
}