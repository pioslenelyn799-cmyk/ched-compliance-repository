<?php
define('CHED_APP', true);
require 'config.php';

session_start();
$pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);

// Simulate logged in user
$_SESSION['user_id'] = 1;
$userId = (int)$_SESSION['user_id'];

$notifications = fetchValidNotifications($pdo, $userId);

echo "<html><head><title>Debug</title></head><body><h1>Notifications for user $userId</h1>\n";

foreach ($notifications as $n) {
    $timestampUnix = 0;
    $timestamp = '';
    
    if (!empty($n['created_at']) && $n['created_at'] !== '0000-00-00 00:00:00') {
        $timestampUnix = strtotime($n['created_at']);
        $timestamp = $timestampUnix > 0 ? timeAgo($n['created_at']) : 'Just now';
    } else {
        $timestamp = 'Just now';
    }
    
    echo "<div style='border:1px solid #ccc;margin:10px;padding:10px;'>";
    echo "<h3>{$n['title']}</h3>";
    echo "<p>created_at: {$n['created_at']}</p>";
    echo "<p>timestampUnix: $timestampUnix</p>";
    echo "<p>PHP timeAgo(): $timestamp</p>";
    
    // Simulate the actual output
    echo "<p>Output: <span class='relative-time' data-timestamp='$timestampUnix'>$timestamp</span></p>";
    echo "</div>\n";
}

echo "<script>
function timeAgoFromTimestamp(timestamp) {
    if (!timestamp || timestamp <= 0) return 'Just now';
    const now = Math.floor(Date.now() / 1000);
    const diff = now - timestamp;
    if (diff < 60) return 'Just now';
    if (diff < 120) return '1 minute ago';
    if (diff < 3600) return Math.floor(diff / 60) + ' minutes ago';
    if (diff < 7200) return '1 hour ago';
    if (diff < 86400) return Math.floor(diff / 3600) + ' hours ago';
    if (diff < 172800) return '1 day ago';
    if (diff < 2592000) return Math.floor(diff / 86400) + ' days ago';
    if (diff < 5184000) return '1 month ago';
    if (diff < 31536000) return Math.floor(diff / 2592000) + ' months ago';
    if (diff < 63072000) return '1 year ago';
    return Math.floor(diff / 31536000) + ' years ago';
}

console.log('Testing timeAgoFromTimestamp:');
console.log('Now:', Math.floor(Date.now() / 1000));

document.querySelectorAll('.relative-time').forEach(el => {
    const ts = parseInt(el.dataset.timestamp, 10);
    console.log('Timestamp from data attribute:', ts);
    console.log('Result from timeAgoFromTimestamp:', timeAgoFromTimestamp(ts));
});
</script></body></html>";