<?php
// Test JavaScript logic manually
echo "Testing JavaScript timeAgoFromTimestamp logic:\n\n";

// Test timestamps (simulating current time)
$now = time(); // Current Unix timestamp

$testCases = [
    ['label' => '2 hours ago', 'timestamp' => $now - 7200],
    ['label' => '1 day ago', 'timestamp' => $now - 86400],
    ['label' => 'Just now (current)', 'timestamp' => $now - 30],
    ['label' => 'Current time', 'timestamp' => $now],
];

function timeAgoFromTimestamp($timestamp) {
    if (!$timestamp || $timestamp <= 0) return 'Just now';
    $now = time(); // In PHP this returns seconds
    $diff = $now - $timestamp;
    if ($diff < 60) return 'Just now';
    if ($diff < 120) return '1 minute ago';
    if ($diff < 3600) return floor($diff / 60) . ' minutes ago';
    if ($diff < 7200) return '1 hour ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    if ($diff < 172800) return '1 day ago';
    if ($diff < 2592000) return floor($diff / 86400) . ' days ago';
    if ($diff < 5184000) return '1 month ago';
    if ($diff < 31536000) return floor($diff / 2592000) . ' months ago';
    if ($diff < 63072000) return '1 year ago';
    return floor($diff / 31536000) . ' years ago';
}

foreach ($testCases as $tc) {
    $result = timeAgoFromTimestamp($tc['timestamp']);
    echo "{$tc['label']}: timestamp={$tc['timestamp']} => $result\n";
}

echo "\nNow simulating JavaScript's Date.now() / 1000:\n";
echo "Current Date.now()/1000: " . floor(microtime(true)) . "\n";
echo "Current time(): " . time() . "\n";
echo "Difference: " . (floor(microtime(true)) - time()) . " (should be small)\n";