<?php
define('CHED_APP', true);
require 'config.php';

$pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);

// Fix NULL created_at timestamps - set to current time
$stmt = $pdo->prepare("UPDATE in_app_notifications SET created_at = NOW() WHERE created_at IS NULL");
$result = $stmt->execute();
$count = $stmt->rowCount();

echo "Fixed $count notifications with NULL timestamps\n";

// Verify
$stmt = $pdo->query('SELECT id, title, created_at FROM in_app_notifications ORDER BY id DESC LIMIT 5');
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo 'ID: ' . $row['id'] . ' | created_at: ' . $row['created_at'] . ' | title: ' . substr($row['title'], 0, 30) . PHP_EOL;
}