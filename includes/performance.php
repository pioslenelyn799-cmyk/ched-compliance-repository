<?php
/**
 * CHED Compliance Document Repository System – Performance & Security Module
 * 
 * @version 2.1
 * @author  System Refactor
 * @license MIT
 * 
 * Features:
 * - Atomic file caching (JSON, no unserialize)
 * - Security headers (CSP, HSTS, XSS protection)
 * - CSRF token generation & validation
 * - Secure file upload handling
 * - Database query caching with automatic invalidation
 * - GZIP compression
 * - Pagination helpers
 */

if (!defined('PERFORMANCE_OPT')) {
    define('PERFORMANCE_OPT', true);
}

// ============================================================================
//  Configuration (Lazy Define)
// ============================================================================

if (!defined('PERF_CACHE_DIR')) {
    define('PERF_CACHE_DIR', dirname(__DIR__) . '/system/storage/cache');
}
if (!defined('PERF_CACHE_TTL')) {
    define('PERF_CACHE_TTL', 3600);
}
if (!defined('PERF_CACHE_JSON')) {
    define('PERF_CACHE_JSON', true);
}
if (!defined('PERF_UPLOAD_MAX_SIZE')) {
    define('PERF_UPLOAD_MAX_SIZE', 10485760);
}
if (!defined('PERF_ALLOWED_EXTENSIONS')) {
    define('PERF_ALLOWED_EXTENSIONS', 'pdf,doc,docx,xls,xlsx,zip');
}
if (!defined('PERF_ALLOWED_MIMES')) {
    define('PERF_ALLOWED_MIMES', 'application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip');
}

// ============================================================================
//  HTTP Headers & Compression
// ============================================================================

$perf_security_headers_sent = false;

function perf_headers(): void
{
    global $perf_security_headers_sent;
    if ($perf_security_headers_sent || PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $perf_security_headers_sent = true;
    
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; img-src 'self' data:; font-src 'self' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; frame-ancestors 'self';");
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains; preload");
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("X-XSS-Protection: 1; mode=block");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: geolocation=(), microphone=(), camera=()");
}

function perf_static_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    
    $expires = 604800;
    header("Cache-Control: public, max-age={$expires}, immutable");
    header("Expires: " . gmdate('D, d M Y H:i:s', time() + $expires) . ' GMT');
    header("Pragma: public");
}

function perf_gzip_start(): void
{
    if (PHP_SAPI === 'cli' || headers_sent() || ob_get_level() > 0) {
        return;
    }
    
    if (isset($_SERVER['HTTP_ACCEPT_ENCODING']) && strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false) {
        ini_set('zlib.output_compression', 'On');
        ini_set('zlib.output_compression_level', '5');
        ob_start('ob_gzhandler');
    }
}

// ============================================================================
//  Database (Lazy PDO Connection + Optimized Queries)
// ============================================================================

$perf_pdo_instance = null;

function perf_db(): ?PDO
{
    global $perf_pdo_instance;
    
    if ($perf_pdo_instance !== null) {
        return $perf_pdo_instance;
    }
    
    if (!defined('DB_HOST') || !defined('DB_NAME')) {
        return null;
    }
    
    try {
        $perf_pdo_instance = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4;collation=utf8mb4_unicode_ci',
            DB_USER ?? 'root',
            DB_PASS ?? '',
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => true,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                PDO::ATTR_TIMEOUT            => 5
            ]
        );
    } catch (PDOException $e) {
        error_log('[Performance] DB connection failed: ' . $e->getMessage());
        return null;
    }
    
    return $perf_pdo_instance;
}

function db_query_cached(string $sql, array $params = [], int $ttl = PERF_CACHE_TTL, string $cacheKey = ''): array|false
{
    if ($ttl <= 0 || !cache_available()) {
        return db_query($sql, $params);
    }
    
    $key = $cacheKey ?: 'db_' . md5($sql . json_encode($params));
    $cached = cache_get($key);
    
    if ($cached !== null) {
        return $cached;
    }
    
    $result = db_query($sql, $params);
    if ($result !== false) {
        cache_set($key, $result, $ttl);
    }
    return $result;
}

function db_query(string $sql, array $params = [], int $ttl = 300): array|false
{
    $db = perf_db();
    if (!$db) {
        return false;
    }
    
    $isSelect = stripos(trim($sql), 'SELECT') === 0;
    if ($isSelect && $ttl > 0 && cache_available()) {
        $cacheKey = 'db_' . md5($sql . json_encode($params));
        $cached = cache_get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }
    }
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetchAll();
        
        if ($isSelect && $ttl > 0 && $result !== false && cache_available()) {
            cache_set($cacheKey, $result, $ttl);
        }
        return $result;
    } catch (PDOException $e) {
        error_log('[Performance] Query failed: ' . $e->getMessage() . ' | SQL: ' . $sql);
        return false;
    }
}

function db_execute(string $sql, array $params = []): int|false
{
    $db = perf_db();
    if (!$db) {
        return false;
    }
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    } catch (PDOException $e) {
        error_log('[Performance] Execute failed: ' . $e->getMessage() . ' | SQL: ' . $sql);
        return false;
    }
}

function db_row(string $sql, array $params = []): array|false
{
    $db = perf_db();
    if (!$db) {
        return false;
    }
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    } catch (PDOException $e) {
        error_log('[Performance] Row fetch failed: ' . $e->getMessage());
        return false;
    }
}

function db_value(string $sql, array $params = []): mixed
{
    $row = db_row($sql, $params);
    return $row ? reset($row) : false;
}

// ============================================================================
//  Caching System (Lazy Init + Atomic JSON + DirectoryIterator)
// ============================================================================

$perf_cache_initialized = null;
$perf_cache_available = null;

function cache_init(): bool
{
    global $perf_cache_initialized, $perf_cache_available;
    
    if ($perf_cache_initialized !== null) {
        return $perf_cache_available;
    }
    
    $perf_cache_initialized = true;
    
    if (!is_dir(PERF_CACHE_DIR)) {
        $created = @mkdir(PERF_CACHE_DIR, 0755, true);
        if (!$created) {
            $perf_cache_available = false;
            return false;
        }
    }
    
    $htaccess = PERF_CACHE_DIR . '/.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents($htaccess, "Order Deny,Allow\nDeny from all\n");
    }
    
    $perf_cache_available = true;
    return true;
}

function cache_available(): bool
{
    global $perf_cache_available;
    
    if ($perf_cache_available === null) {
        cache_init();
    }
    
    return $perf_cache_available;
}

function cache_set(string $key, $value, int $ttl = PERF_CACHE_TTL): bool
{
    if (!cache_available()) {
        return false;
    }
    
    $file = PERF_CACHE_DIR . '/' . md5($key) . '.json';
    $temp = $file . '.' . uniqid('', true) . '.tmp';
    
    $data = [
        'expiry' => time() + $ttl,
        'value'  => $value
    ];
    
    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        error_log('[Performance] Cache encode failed for key: ' . $key);
        return false;
    }
    
    if (@file_put_contents($temp, $encoded, LOCK_EX) !== false) {
        if (@rename($temp, $file)) {
            @chmod($file, 0644);
            return true;
        }
        @unlink($temp);
    }
    
    return false;
}

function cache_get(string $key, $default = null)
{
    if (!cache_available()) {
        return $default;
    }
    
    $file = PERF_CACHE_DIR . '/' . md5($key) . '.json';
    
    if (!is_file($file)) {
        return $default;
    }
    
    $content = @file_get_contents($file);
    if ($content === false || $content === '') {
        return $default;
    }
    
    $data = json_decode($content, true);
    if (!is_array($data) || !isset($data['expiry'], $data['value'])) {
        @unlink($file);
        return $default;
    }
    
    if ($data['expiry'] < time()) {
        @unlink($file);
        return $default;
    }
    
    return $data['value'];
}

function cache_delete(string $key): bool
{
    if (!cache_available()) {
        return true;
    }
    
    $file = PERF_CACHE_DIR . '/' . md5($key) . '.json';
    
    if (is_file($file)) {
        return @unlink($file);
    }
    return true;
}

function cache_clear(): int
{
    if (!cache_available()) {
        return 0;
    }
    
    $count = 0;
    
    try {
        $iterator = new DirectoryIterator(PERF_CACHE_DIR);
        foreach ($iterator as $file) {
            if ($file->isDot() || $file->getExtension() !== 'json') {
                continue;
            }
            if (@unlink($file->getPathname())) {
                $count++;
            }
        }
    } catch (Exception $e) {
        error_log('[Performance] cache_clear error: ' . $e->getMessage());
    }
    
    return $count;
}

function cache_remember(string $key, callable $callback, int $ttl = PERF_CACHE_TTL): mixed
{
    $value = cache_get($key);
    if ($value !== null) {
        return $value;
    }
    
    $value = $callback();
    cache_set($key, $value, $ttl);
    return $value;
}

// ============================================================================
//  Asset Management & Versioning (Optimized)
// ============================================================================

function asset_version(string $file): string
{
    $path = __DIR__ . '/' . $file;
    
    if (!is_file($path)) {
        return $file;
    }
    
    $mtime = @filemtime($path);
    $sep = strpos($file, '?') !== false ? '&' : '?';
    return $file . $sep . 'v=' . ($mtime ?: time());
}

// ============================================================================
//  JSON Responses (Faster Encoding)
// ============================================================================

function json_response(array $data, int $status = 200, bool $exit = true): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
    }
    
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    
    if ($exit) {
        exit;
    }
}

function json_error(string $message, int $status = 400, array $extra = []): void
{
    json_response(array_merge(['success' => false, 'error' => $message], $extra), $status);
}

function json_success($data = [], string $message = '', int $status = 200): void
{
    $response = ['success' => true];
    if ($message !== '') {
        $response['message'] = $message;
    }
    if (is_array($data)) {
        $response = array_merge($response, $data);
    } elseif ($data !== null) {
        $response['data'] = $data;
    }
    json_response($response, $status);
}

// ============================================================================
//  Security Helpers (CSRF, XSS, Input Validation)
// ============================================================================

function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf(?string $token = null): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }
    
    $token = $token ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    return hash_equals($_SESSION['csrf_token'], $token);
}

function sanitize_filename(string $filename): string
{
    $filename = basename($filename);
    $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
    $filename = preg_replace('/\.[^.]+\./', '.', $filename);
    return trim($filename, '_');
}

function validate_uploaded_file(array $file, int $maxSize = PERF_UPLOAD_MAX_SIZE): array
{
    $allowedExts = explode(',', PERF_ALLOWED_EXTENSIONS);
    $allowedMimes = explode(',', PERF_ALLOWED_MIMES);
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server limit',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form limit',
            UPLOAD_ERR_PARTIAL    => 'File only partially uploaded',
            UPLOAD_ERR_NO_FILE    => 'No file uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file',
            UPLOAD_ERR_EXTENSION  => 'Upload stopped by extension'
        ];
        return ['valid' => false, 'error' => $errors[$file['error']] ?? 'Unknown error', 'safe_name' => ''];
    }
    
    if ($file['size'] > $maxSize) {
        return ['valid' => false, 'error' => 'File too large (max ' . ($maxSize / 1048576) . ' MB)', 'safe_name' => ''];
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime, $allowedMimes, true)) {
        return ['valid' => false, 'error' => 'Invalid file type (MIME: ' . $mime . ')', 'safe_name' => ''];
    }
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['valid' => false, 'error' => 'File extension not allowed', 'safe_name' => ''];
    }
    
    $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    
    return ['valid' => true, 'error' => '', 'safe_name' => $safeName];
}

function e(string $string): string
{
    return htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

// ============================================================================
//  Pagination Helper (Windowed - Only Show Visible Pages)
// ============================================================================

function paginate(int $totalItems, int $perPage = 20, int $currentPage = 1, string $urlPattern = '?page={page}', int $window = 5): array
{
    $lastPage = max(1, (int)ceil($totalItems / $perPage));
    $currentPage = max(1, min($currentPage, $lastPage));
    $offset = ($currentPage - 1) * $perPage;
    
    $links = [];
    $half = (int)floor($window / 2);
    $start = max(1, $currentPage - $half);
    $end = min($lastPage, $currentPage + $half);
    
    if ($start > 1) {
        $links[1] = str_replace('{page}', 1, $urlPattern);
        if ($start > 2) {
            $links['ellipsis_start'] = '...';
        }
    }
    
    for ($i = $start; $i <= $end; $i++) {
        $links[$i] = str_replace('{page}', $i, $urlPattern);
    }
    
    if ($end < $lastPage) {
        if ($end < $lastPage - 1) {
            $links['ellipsis_end'] = '...';
        }
        $links[$lastPage] = str_replace('{page}', $lastPage, $urlPattern);
    }
    
    return [
        'offset'    => $offset,
        'limit'     => $perPage,
        'current'   => $currentPage,
        'last'      => $lastPage,
        'total'     => $totalItems,
        'links'     => $links,
        'prev'      => $currentPage > 1 ? str_replace('{page}', $currentPage - 1, $urlPattern) : null,
        'next'      => $currentPage < $lastPage ? str_replace('{page}', $currentPage + 1, $urlPattern) : null,
        'has_pages' => $lastPage > 1,
        'from'      => $offset + 1,
        'to'        => min($offset + $perPage, $totalItems)
    ];
}