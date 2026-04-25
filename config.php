<?php

/**
 * CHED Compliance Depository - Configuration
 * Database connection, constants, and role-specific helper functions
 */

if (!defined('CHED_APP')) {
    define('CHED_APP', true);
}

// Performance optimization - GZIP compression before any output
require_once __DIR__ . '/includes/performance.php';
perf_gzip_start();

// Set timezone to match MySQL server timezone (Asia/Singapore = UTC+8)
date_default_timezone_set('Asia/Singapore');

// Enable development error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// Database configuration
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'ched_compliance');
define('DB_USER', 'root');
define('DB_PASS', '');

// File upload settings
define('UPLOAD_PATH', __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR);
define('MAX_FILE_SIZE', 100 * 1024 * 1024); // 100MB
// Hybrid Approach – all supported file types for upload
define('ALLOWED_EXTENSIONS', [
    'pdf',                    // PDF documents
    'doc', 'docx',           // Word documents
    'jpg', 'jpeg', 'png', 'gif', 'webp',  // Images
    'xls', 'xlsx',           // Excel spreadsheets
]);
define('ALLOWED_MIMES', [
    // PDF
    'application/pdf',
    // Word
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    // Images
    'image/jpeg',
    'image/png',
    'image/gif',
    'image/webp',
    // Excel
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/octet-stream', // Some systems report XLS/XLSX as this
]);
// Human-readable label for allowed extensions (used in upload form labels)
define('ALLOWED_EXTENSIONS_LABEL', 'PDF, DOC/DOCX, JPG/PNG/GIF/WEBP, XLS/XLSX');

// SMTP settings for PHPMailer
// Security: Use environment variables with fallback defaults (for backward compatibility)
// IMPORTANT: Default password is the original hardcoded value to maintain backward compatibility
function getSmtpConfig(): array {
    return [
        'host' => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
        'port' => (int)(getenv('SMTP_PORT') ?: 587),
        'user' => getenv('SMTP_USER') ?: 'alertsched@gmail.com',
        'pass' => getenv('SMTP_PASS') ?: 'nppd zugp bsje vszp',  // Default fallback for backward compatibility
        'from' => getenv('SMTP_FROM') ?: 'alertsched@gmail.com',
        'from_name' => getenv('SMTP_FROM_NAME') ?: 'CHED Compliance System'
    ];
}
$smtp = getSmtpConfig();
define('SMTP_HOST', $smtp['host']);
define('SMTP_PORT', $smtp['port']);
define('SMTP_USER', $smtp['user']);
define('SMTP_PASS', $smtp['pass']);
define('SMTP_FROM', $smtp['from']);
define('SMTP_FROM_NAME', $smtp['from_name']);



// Base URL (for links in emails)
define('BASE_URL', (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/compliance/');

// Session configuration and security
if (PHP_SAPI !== 'cli') {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on');
    ini_set('session.gc_maxlifetime', 3600);

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    
    // Security headers after session is started
    perf_headers();
}

// Use perf_db() from performance.php for connection - enables caching
$pdo = perf_db();
if (!$pdo) {
    $errorMsg = 'Database connection failed. Please ensure MySQL is running and the database is created.';
    error_log("[CHED Compliance] Database connection error");
    die($errorMsg);
}

// ===========================================================
// DATABASE MIGRATIONS (Cached - run only when needed)
// ===========================================================
// OPTIMIZATION: Use a migration flag table to avoid running queries on every page load
try {
    // Create migration tracking table if not exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `id` int unsigned NOT NULL AUTO_INCREMENT,
        `migration_name` varchar(255) NOT NULL,
        `applied_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `migration_name` (`migration_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Check if migration was already applied
    $checkMig = $pdo->prepare("SELECT COUNT(*) FROM schema_migrations WHERE migration_name = ?");
    $checkMig->execute(['requirement_type_teacher_requirements']);
    if ($checkMig->fetchColumn() == 0) {
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_requirements' AND column_name = 'requirement_type'");
        $hasCol = (bool)$colCheck->fetchColumn();
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE `teacher_requirements` ADD COLUMN `requirement_type` enum('admin_requirement','program_head_requirement') NOT NULL DEFAULT 'admin_requirement'");
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['requirement_type_teacher_requirements']);
    }
    
    $checkMig->execute(['requirement_type_teacher_ph_requirements']);
    if ($checkMig->fetchColumn() == 0) {
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_ph_requirements' AND column_name = 'requirement_type'");
        $hasCol = (bool)$colCheck->fetchColumn();
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE `teacher_ph_requirements` ADD COLUMN `requirement_type` enum('admin_requirement','program_head_requirement') NOT NULL DEFAULT 'program_head_requirement'");
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['requirement_type_teacher_ph_requirements']);
    }
    
    $checkMig->execute(['semester_default']);
    if ($checkMig->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `teacher_requirements` MODIFY COLUMN `semester` varchar(50) NOT NULL DEFAULT 'First Semester'");
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['semester_default']);
    }
    
    $checkMig->execute(['archived_documents']);
    if ($checkMig->fetchColumn() == 0) {
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'archived'");
        $hasCol = (bool)$colCheck->fetchColumn();
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE `documents` ADD COLUMN `archived` tinyint(1) NOT NULL DEFAULT 0");
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['archived_documents']);
    }
    
    $checkMig->execute(['archived_ph_documents']);
    if ($checkMig->fetchColumn() == 0) {
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ph_documents' AND column_name = 'archived'");
        $hasCol = (bool)$colCheck->fetchColumn();
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `archived` tinyint(1) NOT NULL DEFAULT 0");
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['archived_ph_documents']);
    }
    
    $checkMig->execute(['audit_trail_created_at']);
    if ($checkMig->fetchColumn() == 0) {
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'audit_trail' AND column_name = 'created_at'");
        $hasCol = (bool)$colCheck->fetchColumn();
        if ($hasCol) {
            $pdo->exec("UPDATE audit_trail SET created_at = NOW() WHERE created_at IS NULL OR created_at = '0000-00-00 00:00:00'");
            $pdo->exec("ALTER TABLE `audit_trail` MODIFY COLUMN `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['audit_trail_created_at']);
    }
    
    $checkMig->execute(['audit_trail_user_id_nullable']);
    if ($checkMig->fetchColumn() == 0) {
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'audit_trail' AND column_name = 'user_id' AND is_nullable = 'NO'");
        $needsFix = (bool)$colCheck->fetchColumn();
        if ($needsFix) {
            $pdo->exec("ALTER TABLE `audit_trail` MODIFY COLUMN `user_id` bigint(20) unsigned NULL");
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['audit_trail_user_id_nullable']);
    }
    
    // OPTIMIZATION: Add critical performance indexes
    $checkMig->execute(['perf_indexes_documents']);
    if ($checkMig->fetchColumn() == 0) {
        try {
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_req_version ON documents(teacher_requirement_id, version)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_dept_status ON documents(department_id, status)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_uploaded_by ON documents(uploaded_by)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ph_doc_req_version ON ph_documents(teacher_ph_requirement_id, version)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ph_doc_status ON ph_documents(status, department_id)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_tr_teacher_assign ON teacher_requirements(teacher_id, assigned_by)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_tr_teacher_status ON teacher_requirements(teacher_id, requirement_type)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_tpr_teacher ON teacher_ph_requirements(teacher_id)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notif_user_read ON in_app_notifications(user_id, is_read)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notif_created ON in_app_notifications(created_at)");
        } catch (Exception $e) {
            error_log('[CHED Compliance] Index creation warning (may already exist): ' . $e->getMessage());
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['perf_indexes_documents']);
    }
    
    // Compliance Classification Fields Migration
    $checkMig->execute(['compliance_classification_fields']);
    if ($checkMig->fetchColumn() == 0) {
        try {
            // Add compliance_category to documents table
            $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'compliance_category'");
            $hasCol = (bool)$colCheck->fetchColumn();
            if (!$hasCol) {
                $pdo->exec("ALTER TABLE `documents` ADD COLUMN `compliance_category` enum('CHED','Internal','Legal','Accreditation') DEFAULT 'CHED' AFTER `category`");
            }
            
            // Add document_type_classification
            $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'document_type_classification'");
            $hasCol = (bool)$colCheck->fetchColumn();
            if (!$hasCol) {
                $pdo->exec("ALTER TABLE `documents` ADD COLUMN `document_type_classification` enum('Report','Certificate','Policy','Memorandum') DEFAULT 'Report' AFTER `compliance_category`");
            }
            
            // Add department_classification
            $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'department_classification'");
            $hasCol = (bool)$colCheck->fetchColumn();
            if (!$hasCol) {
                $pdo->exec("ALTER TABLE `documents` ADD COLUMN `department_classification` varchar(50) DEFAULT NULL AFTER `document_type_classification`");
            }
            
            // Add validity_start_date
            $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'validity_start_date'");
            $hasCol = (bool)$colCheck->fetchColumn();
            if (!$hasCol) {
                $pdo->exec("ALTER TABLE `documents` ADD COLUMN `validity_start_date` date DEFAULT NULL AFTER `department_classification`");
            }
            
            // Add validity_end_date
            $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'validity_end_date'");
            $hasCol = (bool)$colCheck->fetchColumn();
            if (!$hasCol) {
                $pdo->exec("ALTER TABLE `documents` ADD COLUMN `validity_end_date` date DEFAULT NULL AFTER `validity_start_date`");
            }
            
            // Add same fields to ph_documents table
            $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ph_documents' AND column_name = 'compliance_category'");
            $hasCol = (bool)$colCheck->fetchColumn();
            if (!$hasCol) {
                $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `compliance_category` enum('CHED','Internal','Legal','Accreditation') DEFAULT 'CHED'");
                $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `document_type_classification` enum('Report','Certificate','Policy','Memorandum') DEFAULT 'Report'");
                $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `department_classification` varchar(50) DEFAULT NULL");
                $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `validity_start_date` date DEFAULT NULL");
                $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `validity_end_date` date DEFAULT NULL");
            }
            
            // Create indexes for filtering
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_compliance_cat ON documents(compliance_category)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_doc_type ON documents(document_type_classification)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_validity_dates ON documents(validity_start_date, validity_end_date)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ph_doc_validity_dates ON ph_documents(validity_start_date, validity_end_date)");
        } catch (Exception $e) {
            error_log('[CHED Compliance] Classification fields migration warning: ' . $e->getMessage());
        }
        $pdo->prepare("INSERT INTO schema_migrations (migration_name) VALUES (?)")->execute(['compliance_classification_fields']);
    }
} catch (Exception $e) {
    error_log('[CHED Compliance] Migration error: ' . $e->getMessage());
}

// ===========================================================
// ROLE CHECKS
// ===========================================================

function isAdmin(): bool
{
    return isset($_SESSION['admin_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
}

function isDepartment(): bool
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'department';
}

function isTeacher(): bool
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'teacher';
}

function currentUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        header('Location: login.php');
        exit;
    }
    if (!isset($_SESSION['admin_id'])) {
        $_SESSION['admin_id'] = $_SESSION['user_id'];
    }
}

function requireDepartment(): void
{
    if (!isDepartment()) {
        header('Location: login.php');
        exit;
    }
}

function requireTeacher(): void
{
    if (!isTeacher()) {
        header('Location: login.php');
        exit;
    }
}

// ===========================================================
// UTILITY
// ===========================================================

    function sanitize(?string $str): string
    {
        return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
    }

   function timeAgo($timestamp): string
{
    if (empty($timestamp)) {
        return 'Unknown';
    }
    
    if (!is_numeric($timestamp)) {
        $timestamp = strtotime($timestamp);
    }
    
    if ($timestamp === false) {
        return 'Invalid date';
    }
    
    $diff = time() - $timestamp;
    if ($diff < 60) {
        return 'just now';
    }
    
    $units = [
        31536000 => 'year',
        2592000  => 'month',
        604800   => 'week',
        86400    => 'day',
        3600     => 'hour',
        60       => 'minute'
    ];
    
    foreach ($units as $unit => $label) {
        if ($diff < $unit) continue;
        $numberOfUnits = floor($diff / $unit);
        return $numberOfUnits . ' ' . $label . ($numberOfUnits > 1 ? 's' : '') . ' ago';
    }
    
    return date('M j, Y', $timestamp);
}
function generateCsrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(string $token): bool
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function requireCsrfToken(): void
{
    $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (!verifyCsrfToken($token)) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Invalid or expired session. Please refresh the page and try again.']);
            exit;
        }
        $_SESSION['error'] = 'Invalid or expired session. Please refresh the page and try again.';
        header('Location: ' . basename($_SERVER['PHP_SELF']));
        exit;
    }
}

function getCsrfToken(): string
{
    return $_SESSION['csrf_token'] ?? generateCsrfToken();
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . getCsrfToken() . '">';
}

// ===========================================================
// COMPLIANCE CLASSIFICATION HELPER FUNCTIONS
// ===========================================================

function getValidityStatus(?string $startDate, ?string $endDate): array
{
    $today = strtotime(date('Y-m-d'));
    $startTimestamp = !empty($startDate) ? strtotime($startDate) : null;
    $endTimestamp = !empty($endDate) ? strtotime($endDate) : null;
    
    if ($startTimestamp === null && $endTimestamp === null) {
        return ['status' => 'N/A', 'label' => 'N/A', 'class' => 'badge-neutral'];
    }
    
    if ($endTimestamp !== null) {
        if ($endTimestamp < $today) {
            return ['status' => 'expired', 'label' => 'Expired', 'class' => 'badge-expired'];
        }
        $daysUntilExpiry = floor(($endTimestamp - $today) / (86400));
        if ($daysUntilExpiry <= 30) {
            return ['status' => 'near_expiry', 'label' => 'Near Expiry', 'class' => 'badge-warning'];
        }
    }
    
    if ($startTimestamp !== null && $startTimestamp > $today) {
        return ['status' => 'pending', 'label' => 'Not Yet Valid', 'class' => 'badge-pending'];
    }
    
    return ['status' => 'valid', 'label' => 'Valid', 'class' => 'badge-valid'];
}

function getComplianceCategories(): array
{
    return ['CHED', 'Internal', 'Legal', 'Accreditation'];
}

function getDocumentTypeClassifications(): array
{
    return ['Report', 'Certificate', 'Policy', 'Memorandum'];
}

function getClassificationDepartments(): array
{
    return ['IT', 'Registrar', 'Accounting', 'PH', 'President', 'Vice Chancellor'];
}

// ===========================================================
// AUDIT
// ===========================================================

function logAudit(PDO $pdo, string $action, string $description = '', ?string $entityType = null, ?int $entityId = null): void
{
    $userId = $_SESSION['user_id'] ?? null;
    $timestamp = date('Y-m-d H:i:s');
    try {
        $stmt = $pdo->prepare('INSERT INTO audit_trail (user_id, action, description, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $action, $description, $entityType, $entityId, $timestamp]);
    } catch (Exception $e) {
        error_log('[CHED Compliance] Audit log error: ' . $e->getMessage());
    }
}

// ===========================================================
// IN-APP NOTIFICATIONS
// ===========================================================

function createNotification(PDO $pdo, int $userId, string $title, string $message, string $type = 'info', ?int $docId = null): void
{
    try {
        if (empty($title) || $title === 'Unknown' || empty($message)) {
            error_log('[CHED Compliance] Invalid notification - empty title or message');
            return;
        }
        
        if (checkDuplicateNotification($pdo, $userId, $title, $docId)) {
            error_log('[CHED Compliance] Duplicate notification skipped: ' . $title);
            return;
        }
        
        $stmt = $pdo->prepare('INSERT INTO in_app_notifications (user_id, title, message, type, related_document_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        $result = $stmt->execute([$userId, $title, $message, $type, $docId]);
        
        if (!$result) {
            error_log('[CHED Compliance] Notification insert failed for user_id: ' . $userId . ', title: ' . $title);
            return;
        }
        
        $notificationId = (int)$pdo->lastInsertId();
        error_log('[CHED Compliance] Notification created: id=' . $notificationId . ', user_id=' . $userId . ', title=' . $title);
        
        // Also send email notification
        $user = getUserById($pdo, $userId);
        if ($user && !empty($user['email'])) {
            error_log('[CHED Compliance] Attempting email to: ' . $user['email']);
            require_once __DIR__ . '/send_email.php';
            $emailResult = sendEmail($user['email'], $title, $message);
            error_log('[CHED Compliance] Email result for ' . $user['email'] . ': ' . ($emailResult ? 'SUCCESS' : 'FAILED'));
        } else {
            error_log('[CHED Compliance] No email sent - user_id: ' . $userId . ', user found: ' . ($user ? 'yes' : 'no') . ', email empty: ' . (empty($user['email']) ? 'yes' : 'no'));
        }
    } catch (Exception $e) {
        error_log('[CHED Compliance] Notification exception: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
    }
}

function getUnreadNotificationCount(PDO $pdo, int $userId): int
{
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM in_app_notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

function markNotificationsRead(PDO $pdo, int $userId): void
{
    try {
        $pdo->prepare('UPDATE in_app_notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
    } catch (Exception $e) {
    }
}

function markNotificationAsRead(PDO $pdo, int $notificationId, int $userId): void
{
    try {
        $stmt = $pdo->prepare('UPDATE in_app_notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$notificationId, $userId]);
    } catch (Exception $e) {
    }
}

function markSingleNotificationRead(PDO $pdo, int $notificationId, int $userId): void
{
    markNotificationAsRead($pdo, $notificationId, $userId);
}

function fetchValidNotifications(PDO $pdo, int $userId, int $afterId = 0): array
{
    $sql = "
        SELECT
            n.id,
            n.user_id,
            n.title,
            n.message,
            n.type,
            n.is_read,
            n.related_document_id,
            n.created_at,
            COALESCE(d.title, pd.title, phr.title, 'Document') as doc_title,
            COALESCE(d.upload_date, pd.upload_date, phr.created_at) as doc_upload_date,
            COALESCE(d.filename, pd.filename, phr.filename) as doc_filename,
            CASE
                WHEN pd.id IS NOT NULL THEN 'ph_document'
                WHEN phr.id IS NOT NULL THEN 'ph_requirement'
                ELSE 'document'
            END as doc_type
        FROM in_app_notifications n
        LEFT JOIN documents d ON n.related_document_id = d.id AND d.id IS NOT NULL
        LEFT JOIN ph_documents pd ON n.related_document_id = pd.id AND pd.id IS NOT NULL
        LEFT JOIN ph_requirements phr ON n.related_document_id = phr.id AND phr.id IS NOT NULL
        WHERE n.user_id = ?
          AND n.title IS NOT NULL
          AND n.title != ''
          AND n.title != 'Unknown'
          AND n.message IS NOT NULL
          AND n.message != ''
    ";
    $params = [$userId];
    if ($afterId > 0) {
        $sql .= " AND n.id > ?";
        $params[] = $afterId;
    }
    $sql .= " ORDER BY n.created_at DESC LIMIT 200";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function fetchRecentValidNotifications(PDO $pdo, int $userId, int $limit = 6): array
{
    $stmt = $pdo->prepare("
        SELECT
            n.id,
            n.user_id,
            n.title,
            n.message,
            n.type,
            n.is_read,
            n.related_document_id,
            n.created_at,
            COALESCE(d.title, pd.title, phr.title, 'Document') as doc_title,
            COALESCE(d.filename, pd.filename, phr.filename) as doc_filename,
            CASE
                WHEN pd.id IS NOT NULL THEN 'ph_document'
                WHEN phr.id IS NOT NULL THEN 'ph_requirement'
                ELSE 'document'
            END as doc_type
        FROM in_app_notifications n
        LEFT JOIN documents d ON n.related_document_id = d.id AND d.id IS NOT NULL
        LEFT JOIN ph_documents pd ON n.related_document_id = pd.id AND pd.id IS NOT NULL
        LEFT JOIN ph_requirements phr ON n.related_document_id = phr.id AND phr.id IS NOT NULL
        WHERE n.user_id = ?
          AND n.title IS NOT NULL
          AND n.title != ''
          AND n.title != 'Unknown'
          AND n.message IS NOT NULL
          AND n.message != ''
        ORDER BY n.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$userId, $limit]);
    return $stmt->fetchAll();
}

function checkDuplicateNotification(PDO $pdo, int $userId, string $title, ?int $relatedDocumentId): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM in_app_notifications 
        WHERE user_id = ? 
          AND title = ? 
          AND related_document_id <=> ?
          AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ");
    $stmt->execute([$userId, $title, $relatedDocumentId]);
    return (int)$stmt->fetchColumn() > 0;
}

function deleteInvalidNotifications(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("
        DELETE FROM in_app_notifications 
        WHERE user_id = ? 
          AND (title IS NULL OR title = '' OR title = 'Unknown' OR message IS NULL OR message = '')
    ");
    $stmt->execute([$userId]);
    return $stmt->rowCount();
}

// ===========================================================
// REQUIREMENTS
// ===========================================================

function getDepartmentRequirements(PDO $pdo, int $departmentId, bool $onlyMandatory = false): array
{
    $sql = "SELECT id, category, document_type, mandatory, expiration_date
            FROM department_requirements
            WHERE department_id = ?";
    if ($onlyMandatory) {
        $sql .= " AND mandatory = 1";
    }
    $sql .= " ORDER BY category, document_type";
$stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId]);
    $results = $stmt->fetchAll();

    // Filter out submissions with missing files (matches program_head_pending behavior)
    return array_values(array_filter($results, function($req) {
        $filePath = $req['submission_file_path'] ?? null;
        if (empty($filePath)) return true; // No submission = not a file issue
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
}

// ===========================================================
// TEACHER FUNCTIONS
// ===========================================================

function getTeacherRequirements(PDO $pdo, int $teacherId): array
{
    $sql = "
        SELECT tr.*,
               COALESCE(dr.category, 'Deleted Requirement') AS category,
               COALESCE(dr.document_type, 'Deleted Requirement') AS document_type,
               COALESCE(dr.mandatory, 1) AS mandatory,
               dr.expiration_date,
               (SELECT d.id FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS submission_id,
               (SELECT d.status FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS current_status,
               (SELECT d.version FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS latest_version,
               (SELECT d.upload_date FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS last_uploaded,
               (SELECT d.program_head_comment FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS latest_ph_comment,
               (SELECT d.admin_comment FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS latest_admin_comment,
               (SELECT d.filename FROM documents d
                WHERE d.teacher_requirement_id = tr.id
                ORDER BY d.version DESC LIMIT 1) AS latest_filename
        FROM teacher_requirements tr
        LEFT JOIN department_requirements dr ON tr.requirement_id = dr.id
        WHERE tr.teacher_id = ?
        ORDER BY dr.category, dr.document_type
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId]);
    return $stmt->fetchAll();
}

function getTeacherProgress(PDO $pdo, int $teacherId): array
{
    // OPTIMIZED: Single query for all counts using derived tables
    $sql = "
        SELECT 
            (SELECT COUNT(*) FROM teacher_requirements WHERE teacher_id = ?) as dept_total,
            (SELECT COUNT(*) FROM teacher_ph_requirements WHERE teacher_id = ?) as ph_total
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId, $teacherId]);
    $totals = $stmt->fetch(PDO::FETCH_ASSOC);
    $totalCount = (int)$totals['dept_total'] + (int)$totals['ph_total'];

    if ($totalCount === 0) {
        return ['total' => 0, 'approved' => 0, 'submitted' => 0, 'pending' => 0, 'rejected' => 0, 'percentage' => 0, 'completed_areas' => []];
    }

    // OPTIMIZED: Single query for all status counts with JOINs instead of N+1 subqueries
    $progressSql = "
        SELECT 
            SUM(CASE WHEN d1.status = 'approved_admin' THEN 1 ELSE 0 END) as approved_dept,
            SUM(CASE WHEN d1.status IN ('pending_program_head', 'pending_admin') THEN 1 ELSE 0 END) as submitted_dept,
            SUM(CASE WHEN d1.status IN ('rejected_program_head', 'rejected_admin') THEN 1 ELSE 0 END) as rejected_dept
        FROM documents d1
        INNER JOIN teacher_requirements tr ON d1.teacher_requirement_id = tr.id
        INNER JOIN (
            SELECT teacher_requirement_id, MAX(version) as max_ver
            FROM documents GROUP BY teacher_requirement_id
        ) latest ON d1.teacher_requirement_id = latest.teacher_requirement_id AND d1.version = latest.max_ver
        WHERE tr.teacher_id = ?
    ";
    $stmt = $pdo->prepare($progressSql);
    $stmt->execute([$teacherId]);
    $deptStats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $progressPH = "
        SELECT 
            SUM(CASE WHEN pd1.status IN ('approved_program_head', 'approved_admin') THEN 1 ELSE 0 END) as approved_ph,
            SUM(CASE WHEN pd1.status = 'pending_program_head' THEN 1 ELSE 0 END) as submitted_ph,
            SUM(CASE WHEN pd1.status = 'rejected_program_head' THEN 1 ELSE 0 END) as rejected_ph
        FROM ph_documents pd1
        INNER JOIN teacher_ph_requirements tpr ON pd1.teacher_ph_requirement_id = tpr.id
        INNER JOIN (
            SELECT teacher_ph_requirement_id, MAX(version) as max_ver
            FROM ph_documents GROUP BY teacher_ph_requirement_id
        ) latest ON pd1.teacher_ph_requirement_id = latest.teacher_ph_requirement_id AND pd1.version = latest.max_ver
        WHERE tpr.teacher_id = ?
    ";
    $stmt = $pdo->prepare($progressPH);
    $stmt->execute([$teacherId]);
    $phStats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $approvedCount = (int)($deptStats['approved_dept'] ?? 0) + (int)($phStats['approved_ph'] ?? 0);
    $submittedCount = (int)($deptStats['submitted_dept'] ?? 0) + (int)($phStats['submitted_ph'] ?? 0);
    $rejectedCount = (int)($deptStats['rejected_dept'] ?? 0) + (int)($phStats['rejected_ph'] ?? 0);

    // Get completed areas - optimized with JOIN
    $completedAreas = $pdo->prepare("
        SELECT DISTINCT dr.category, dr.document_type
        FROM documents d
        JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        JOIN (
            SELECT teacher_requirement_id, MAX(version) as max_ver
            FROM documents GROUP BY teacher_requirement_id
        ) latest ON d.teacher_requirement_id = latest.teacher_requirement_id AND d.version = latest.max_ver
        WHERE tr.teacher_id = ? AND d.status = 'approved_admin'
        ORDER BY dr.category, dr.document_type
    ");
    $completedAreas->execute([$teacherId]);
    $completedAreasList = $completedAreas->fetchAll(PDO::FETCH_ASSOC);

    $completedAreasPH = $pdo->prepare("
        SELECT DISTINCT 'PH' AS category, phr.title AS document_type
        FROM ph_documents pd
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        JOIN (
            SELECT teacher_ph_requirement_id, MAX(version) as max_ver
            FROM ph_documents GROUP BY teacher_ph_requirement_id
        ) latest ON pd.teacher_ph_requirement_id = latest.teacher_ph_requirement_id AND pd.version = latest.max_ver
        WHERE tpr.teacher_id = ? AND pd.status IN ('approved_program_head', 'approved_admin')
        ORDER BY phr.title
    ");
    $completedAreasPH->execute([$teacherId]);
    $completedAreasPHList = $completedAreasPH->fetchAll(PDO::FETCH_ASSOC);
    
    $completedAreasList = array_merge($completedAreasList, $completedAreasPHList);

    $percentage = round(($approvedCount / $totalCount) * 100);
    return [
        'total' => $totalCount,
        'approved' => $approvedCount,
        'submitted' => $submittedCount,
        'rejected' => $rejectedCount,
        'pending' => $totalCount - $approvedCount - $submittedCount - $rejectedCount,
        'percentage' => $percentage,
        'completed_areas' => $completedAreasList
    ];
}

/**
 * Get teacher progress filtered by assigner (PH)
 * Counts both department requirements AND PH requirements assigned by the specified PH
 */
function getTeacherProgressByAssigner(PDO $pdo, int $teacherId, int $assignerId): array
{
    // Count department requirements assigned by this PH
    $deptTotal = $pdo->prepare("SELECT COUNT(*) FROM teacher_requirements WHERE teacher_id = ? AND assigned_by = ?");
    $deptTotal->execute([$teacherId, $assignerId]);
    $deptTotalCount = (int) $deptTotal->fetchColumn();
    
    // Count PH requirements assigned by this PH (via teacher_ph_requirements)
    $phTotal = $pdo->prepare("SELECT COUNT(*) FROM teacher_ph_requirements WHERE teacher_id = ?");
    $phTotal->execute([$teacherId]);
    $phTotalCount = (int) $phTotal->fetchColumn();
    
    $totalCount = $deptTotalCount + $phTotalCount;

    if ($totalCount === 0) {
        return ['total' => 0, 'approved' => 0, 'submitted' => 0, 'pending' => 0, 'rejected' => 0, 'percentage' => 0, 'completed_areas' => []];
    }

    // Approved - department requirements
    $approvedDept = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_requirement_id)
        FROM documents
        WHERE teacher_requirement_id IN (SELECT id FROM teacher_requirements WHERE teacher_id = ? AND assigned_by = ?)
          AND status = 'approved_admin'
          AND version = (
              SELECT MAX(version) FROM documents d2
              WHERE d2.teacher_requirement_id = documents.teacher_requirement_id
          )
    ");
    $approvedDept->execute([$teacherId, $assignerId]);
    $approvedDeptCount = (int) $approvedDept->fetchColumn();
    
    // Approved - PH requirements
    $approvedPh = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_ph_requirement_id)
        FROM ph_documents
        WHERE teacher_ph_requirement_id IN (SELECT id FROM teacher_ph_requirements WHERE teacher_id = ?)
          AND status IN ('approved_program_head', 'approved_admin')
          AND version = (
              SELECT MAX(version) FROM ph_documents pd2
              WHERE pd2.teacher_ph_requirement_id = ph_documents.teacher_ph_requirement_id
          )
    ");
    $approvedPh->execute([$teacherId]);
    $approvedPhCount = (int) $approvedPh->fetchColumn();
    
    $approvedCount = $approvedDeptCount + $approvedPhCount;

    // Submitted/Pending - department requirements
    $submittedDept = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_requirement_id)
        FROM documents
        WHERE teacher_requirement_id IN (SELECT id FROM teacher_requirements WHERE teacher_id = ? AND assigned_by = ?)
          AND status IN ('pending_program_head', 'pending_admin')
          AND version = (
              SELECT MAX(version) FROM documents d2
              WHERE d2.teacher_requirement_id = documents.teacher_requirement_id
          )
    ");
    $submittedDept->execute([$teacherId, $assignerId]);
    $submittedDeptCount = (int) $submittedDept->fetchColumn();
    
    // Submitted/Pending - PH requirements
    $submittedPh = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_ph_requirement_id)
        FROM ph_documents
        WHERE teacher_ph_requirement_id IN (SELECT id FROM teacher_ph_requirements WHERE teacher_id = ?)
          AND status IN ('pending_program_head', 'pending_admin')
          AND version = (
              SELECT MAX(version) FROM ph_documents pd2
              WHERE pd2.teacher_ph_requirement_id = ph_documents.teacher_ph_requirement_id
          )
    ");
    $submittedPh->execute([$teacherId]);
    $submittedPhCount = (int) $submittedPh->fetchColumn();
    
    $submittedCount = $submittedDeptCount + $submittedPhCount;

    // Rejected - department requirements
    $rejectedDept = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_requirement_id)
        FROM documents
        WHERE teacher_requirement_id IN (SELECT id FROM teacher_requirements WHERE teacher_id = ? AND assigned_by = ?)
          AND status IN ('rejected_program_head', 'rejected_admin')
          AND version = (
              SELECT MAX(version) FROM documents d2
              WHERE d2.teacher_requirement_id = documents.teacher_requirement_id
          )
    ");
    $rejectedDept->execute([$teacherId, $assignerId]);
    $rejectedDeptCount = (int) $rejectedDept->fetchColumn();
    
    // Rejected - PH requirements
    $rejectedPh = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_ph_requirement_id)
        FROM ph_documents
        WHERE teacher_ph_requirement_id IN (SELECT id FROM teacher_ph_requirements WHERE teacher_id = ?)
          AND status IN ('rejected_program_head', 'rejected_admin')
          AND version = (
              SELECT MAX(version) FROM ph_documents pd2
              WHERE pd2.teacher_ph_requirement_id = ph_documents.teacher_ph_requirement_id
          )
    ");
    $rejectedPh->execute([$teacherId]);
    $rejectedPhCount = (int) $rejectedPh->fetchColumn();
    
    $rejectedCount = $rejectedDeptCount + $rejectedPhCount;

    // Get completed areas/tasks details - department requirements
    $completedAreasDept = $pdo->prepare("
        SELECT DISTINCT dr.category, dr.document_type
        FROM documents d
        JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        WHERE tr.teacher_id = ? AND tr.assigned_by = ?
          AND d.status = 'approved_admin'
          AND d.version = (
              SELECT MAX(version) FROM documents d2
              WHERE d2.teacher_requirement_id = d.teacher_requirement_id
          )
        ORDER BY dr.category, dr.document_type
    ");
    $completedAreasDept->execute([$teacherId, $assignerId]);
    $completedAreasDeptList = $completedAreasDept->fetchAll(PDO::FETCH_ASSOC);
    
    // Get completed areas/tasks details - PH requirements
    $completedAreasPh = $pdo->prepare("
        SELECT DISTINCT 'PH' AS category, phr.title AS document_type
        FROM ph_documents pd
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        WHERE tpr.teacher_id = ?
          AND pd.status IN ('approved_program_head', 'approved_admin')
          AND pd.version = (
              SELECT MAX(version) FROM ph_documents pd2
              WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id
          )
        ORDER BY phr.title
    ");
    $completedAreasPh->execute([$teacherId]);
    $completedAreasPhList = $completedAreasPh->fetchAll(PDO::FETCH_ASSOC);
    
    // Merge both completed areas
    $completedAreasList = array_merge($completedAreasDeptList, $completedAreasPhList);

    $percentage = round(($approvedCount / $totalCount) * 100);
    return [
        'total' => $totalCount,
        'approved' => $approvedCount,
        'submitted' => $submittedCount,
        'rejected' => $rejectedCount,
        'pending' => $totalCount - $approvedCount - $submittedCount - $rejectedCount,
        'percentage' => $percentage,
        'completed_areas' => $completedAreasList
    ];
}

// ===========================================================
// PH REQUIREMENTS FUNCTIONS
// ===========================================================

function getTeacherPHRequirements(PDO $pdo, int $teacherId): array
{
    $sql = "
        SELECT tpr.*,
               phr.id AS ph_requirement_id,
               phr.title,
               phr.description,
               phr.deadline,
               phr.filename AS ref_filename,
               phr.file_path AS ref_file_path,
               (SELECT pd.id FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS submission_id,
               (SELECT pd.status FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS current_status,
               (SELECT pd.version FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS latest_version,
               (SELECT pd.upload_date FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS last_uploaded,
               (SELECT pd.program_head_comment FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS latest_ph_comment,
               (SELECT pd.admin_comment FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS latest_admin_comment,
               (SELECT pd.filename FROM ph_documents pd
               WHERE pd.teacher_ph_requirement_id = tpr.id
               ORDER BY pd.version DESC LIMIT 1) AS latest_filename
        FROM teacher_ph_requirements tpr
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        WHERE tpr.teacher_id = ?
        ORDER BY phr.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId]);
    return $stmt->fetchAll();
}

// ===========================================================
// OPTIMIZED FUNCTIONS (Performance Fixes)
// ===========================================================

/**
 * Optimized version of getTeacherRequirements - uses subqueries instead of 8 correlated subqueries
 * Reduces from O(n*8) queries to O(1) query (uses 2 subqueries instead of 8 correlated ones)
 */
function getTeacherRequirementsOptimized(PDO $pdo, int $teacherId): array
{
    $sql = "
        SELECT tr.*,
               COALESCE(dr.category, 'Deleted Requirement') AS category,
               COALESCE(dr.document_type, 'Deleted Requirement') AS document_type,
               COALESCE(dr.mandatory, 1) AS mandatory,
               dr.expiration_date,
               latest_doc.id AS submission_id,
               latest_doc.status AS current_status,
               latest_doc.version AS latest_version,
               latest_doc.upload_date AS last_uploaded,
               latest_doc.program_head_comment AS latest_ph_comment,
               latest_doc.admin_comment AS latest_admin_comment,
               latest_doc.filename AS latest_filename,
               latest_doc.file_path AS submission_file_path,
               tr.requirement_type
        FROM teacher_requirements tr
        LEFT JOIN department_requirements dr ON tr.requirement_id = dr.id
        LEFT JOIN (
            SELECT d1.* FROM documents d1
            INNER JOIN (
                SELECT teacher_requirement_id, MAX(version) as max_version
                FROM documents
                GROUP BY teacher_requirement_id
            ) d2 ON d1.teacher_requirement_id = d2.teacher_requirement_id 
                AND d1.version = d2.max_version
        ) latest_doc ON tr.id = latest_doc.teacher_requirement_id
        WHERE tr.teacher_id = ?
        ORDER BY dr.category, dr.document_type
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId]);
    $results = $stmt->fetchAll();

    // Filter out submissions with missing files (matches program_head_pending behavior)
    return array_values(array_filter($results, function($req) {
        $filePath = $req['submission_file_path'] ?? null;
        if (empty($filePath)) return true; // No submission = not a file issue
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
}

/**
 * Optimized version of getTeacherPHRequirements - uses subqueries instead of correlated subqueries
 */
function getTeacherPHRequirementsOptimized(PDO $pdo, int $teacherId): array
{
    $sql = "
        SELECT tpr.*,
               phr.id AS ph_requirement_id,
               phr.title,
               phr.description,
               phr.deadline,
               phr.filename AS ref_filename,
               phr.file_path AS ref_file_path,
               latest_pd.id AS submission_id,
               latest_pd.status AS current_status,
               latest_pd.version AS latest_version,
               latest_pd.upload_date AS last_uploaded,
               latest_pd.program_head_comment AS latest_ph_comment,
               latest_pd.admin_comment AS latest_admin_comment,
               latest_pd.filename AS latest_filename,
               latest_pd.file_path AS submission_file_path,
               tpr.requirement_type
        FROM teacher_ph_requirements tpr
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        LEFT JOIN (
            SELECT pd1.* FROM ph_documents pd1
            INNER JOIN (
                SELECT teacher_ph_requirement_id, MAX(version) as max_version
                FROM ph_documents
                GROUP BY teacher_ph_requirement_id
            ) pd2 ON pd1.teacher_ph_requirement_id = pd2.teacher_ph_requirement_id 
                AND pd1.version = pd2.max_version
        ) latest_pd ON tpr.id = latest_pd.teacher_ph_requirement_id
        WHERE tpr.teacher_id = ?
        ORDER BY phr.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId]);
    $results = $stmt->fetchAll();

    // Filter out submissions with missing files (matches program_head_pending behavior)
    return array_values(array_filter($results, function($req) {
        $filePath = $req['submission_file_path'] ?? null;
        if (empty($filePath)) return true; // No submission = not a file issue
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
}

/**
 * Optimized version that gets ALL teacher progress in a SINGLE query
 * This replaces the N+1 problem where we previously called getTeacherProgressByAssigner for each teacher
 * Uses pre-aggregated subqueries for getting latest document versions
 */
function getAllTeacherProgressForProgramHead(PDO $pdo, int $phId, int $deptId): array
{
    // First get list of teachers with their requirements
    $teacherQuery = "
        SELECT DISTINCT u.id AS teacher_id, u.name, u.email
        FROM users u
        LEFT JOIN teacher_requirements tr ON u.id = tr.teacher_id AND tr.assigned_by = ?
        LEFT JOIN teacher_ph_requirements tpr ON u.id = tpr.teacher_id
        WHERE u.role = 'teacher' AND u.department_id = ?
          AND (tr.id IS NOT NULL OR tpr.id IS NOT NULL)
        ORDER BY u.name
    ";
    
    $stmt = $pdo->prepare($teacherQuery);
    $stmt->execute([$phId, $deptId]);
    $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($teachers)) {
        return [];
    }
    
    // Get teacher IDs for batch query
    $teacherIds = array_column($teachers, 'teacher_id');
    
    // Get all department requirement progress in one query
    $deptQuery = "
        SELECT tr.teacher_id,
               COUNT(DISTINCT tr.id) AS total,
               COUNT(DISTINCT CASE WHEN doc_agg.status = 'approved_admin' THEN tr.id END) AS approved,
               COUNT(DISTINCT CASE WHEN doc_agg.status IN ('pending_program_head', 'pending_admin') THEN tr.id END) AS submitted,
               COUNT(DISTINCT CASE WHEN doc_agg.status IN ('rejected_program_head', 'rejected_admin') THEN tr.id END) AS rejected
        FROM teacher_requirements tr
        LEFT JOIN (
            SELECT d.teacher_requirement_id, d.status
            FROM documents d
            INNER JOIN (
                SELECT teacher_requirement_id, MAX(version) as max_ver
                FROM documents
                GROUP BY teacher_requirement_id
            ) latest ON d.teacher_requirement_id = latest.teacher_requirement_id AND d.version = latest.max_ver
        ) doc_agg ON tr.id = doc_agg.teacher_requirement_id
        WHERE tr.assigned_by = ? AND tr.teacher_id IN (" . implode(',', array_fill(0, count($teacherIds), '?')) . ")
        GROUP BY tr.teacher_id
    ";
    
    $deptParams = array_merge([$phId], $teacherIds);
    $stmt = $pdo->prepare($deptQuery);
    $stmt->execute($deptParams);
    $deptResults = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $deptProgress = [];
    foreach ($deptResults as $row) {
        $deptProgress[$row['teacher_id']] = [
            'total' => (int)$row['total'],
            'approved' => (int)$row['approved'],
            'submitted' => (int)$row['submitted'],
            'rejected' => (int)$row['rejected']
        ];
    }
    
    // Get all PH requirement progress in one query
    $phQuery = "
        SELECT tpr.teacher_id,
               COUNT(DISTINCT tpr.id) AS total,
               COUNT(DISTINCT CASE WHEN pd_agg.status IN ('approved_program_head', 'approved_admin') THEN tpr.id END) AS approved,
               COUNT(DISTINCT CASE WHEN pd_agg.status IN ('pending_program_head', 'pending_admin') THEN tpr.id END) AS submitted,
               COUNT(DISTINCT CASE WHEN pd_agg.status IN ('rejected_program_head', 'rejected_admin') THEN tpr.id END) AS rejected
        FROM teacher_ph_requirements tpr
        LEFT JOIN (
            SELECT pd.teacher_ph_requirement_id, pd.status
            FROM ph_documents pd
            INNER JOIN (
                SELECT teacher_ph_requirement_id, MAX(version) as max_ver
                FROM ph_documents
                GROUP BY teacher_ph_requirement_id
            ) latest ON pd.teacher_ph_requirement_id = latest.teacher_ph_requirement_id AND pd.version = latest.max_ver
        ) pd_agg ON tpr.id = pd_agg.teacher_ph_requirement_id
        WHERE tpr.teacher_id IN (" . implode(',', array_fill(0, count($teacherIds), '?')) . ")
        GROUP BY tpr.teacher_id
    ";
    
    $stmt = $pdo->prepare($phQuery);
    $stmt->execute($teacherIds);
    $phResults = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $phProgress = [];
    foreach ($phResults as $row) {
        $phProgress[$row['teacher_id']] = [
            'total' => (int)$row['total'],
            'approved' => (int)$row['approved'],
            'submitted' => (int)$row['submitted'],
            'rejected' => (int)$row['rejected']
        ];
    }
    
    // Combine results for each teacher
    $progressData = [];
    foreach ($teachers as $teacher) {
        $teacherId = $teacher['teacher_id'];
        $dept = $deptProgress[$teacherId] ?? ['total' => 0, 'approved' => 0, 'submitted' => 0, 'rejected' => 0];
        $ph = $phProgress[$teacherId] ?? ['total' => 0, 'approved' => 0, 'submitted' => 0, 'rejected' => 0];
        
        $total = $dept['total'] + $ph['total'];
        $approved = $dept['approved'] + $ph['approved'];
        $submitted = $dept['submitted'] + $ph['submitted'];
        $rejected = $dept['rejected'] + $ph['rejected'];
        $percentage = $total > 0 ? round(($approved / $total) * 100) : 0;
        
        $progressData[$teacherId] = [
            'id' => (int)$teacherId,
            'name' => $teacher['name'],
            'email' => $teacher['email'],
            'progress' => [
                'total' => $total,
                'approved' => $approved,
                'submitted' => $submitted,
                'pending' => max(0, $total - $approved - $submitted - $rejected),
                'rejected' => $rejected,
                'percentage' => $percentage
            ]
        ];
    }
    
    return $progressData;
}

function uploadTeacherPHSubmission(PDO $pdo, int $teacherPHRequirementId, int $teacherId, array $file, ?string $comment = ''): bool|string
{
    if (!isset($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return 'File upload error: ' . ($file['error'] ?? 'unknown');
    }

    // Check deadline - validate if requirement has passed
    $deadlineCheck = $pdo->prepare("
        SELECT phr.deadline, phr.title 
        FROM teacher_ph_requirements tpr
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        WHERE tpr.id = ? AND tpr.teacher_id = ?
    ");
    $deadlineCheck->execute([$teacherPHRequirementId, $teacherId]);
    $deadlineInfo = $deadlineCheck->fetch();
    
    if ($deadlineInfo && !empty($deadlineInfo['deadline'])) {
        $deadlineDate = strtotime($deadlineInfo['deadline']);
        $today = strtotime(date('Y-m-d'));
        if ($deadlineDate < $today) {
            return "Deadline has passed for requirement: {$deadlineInfo['title']}. The deadline was " . date('M d, Y', $deadlineDate);
        }
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        return "Invalid file type. Allowed: " . ALLOWED_EXTENSIONS_LABEL . ".";
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return "File size must not exceed 100MB.";
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, ALLOWED_MIMES)) {
        // Fallback: allow if extension is a known valid type (XLS/XLSX often reported as octet-stream)
        $mimeByExt = [
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        ];
        if (!isset($mimeByExt[$ext])) {
            return "Invalid file type. Allowed: " . ALLOWED_EXTENSIONS_LABEL . ".";
        }
    }

    // Get next version
    $stmt = $pdo->prepare("SELECT MAX(version) FROM ph_documents WHERE teacher_ph_requirement_id = ?");
    $stmt->execute([$teacherPHRequirementId]);
    $maxVersion = (int) $stmt->fetchColumn();
    $newVersion = $maxVersion + 1;

    // Generate unique filename
    $uniqueFile = $teacherId . '_ph_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filepath = UPLOAD_PATH . $uniqueFile;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return "Failed to save file. Check upload directory permissions.";
    }

    // Get requirement details
    $stmt = $pdo->prepare("
        SELECT phr.title, phr.created_by, d.id AS dept_id
        FROM teacher_ph_requirements tpr
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        JOIN users u ON tpr.teacher_id = u.id
        JOIN departments d ON u.department_id = d.id
        WHERE tpr.id = ?
    ");
    $stmt->execute([$teacherPHRequirementId]);
    $req = $stmt->fetch();

    if (!$req) {
        unlink($filepath);
        return "Requirement not found.";
    }

    // Insert document record
    $stmt = $pdo->prepare("
        INSERT INTO ph_documents (
            teacher_ph_requirement_id, department_id, title, filename, file_path,
            uploaded_by, status, version, upload_date, description
        ) VALUES (?, ?, ?, ?, ?, ?, 'pending_program_head', ?, NOW(), ?)
    ");
    $success = $stmt->execute([
        $teacherPHRequirementId,
        $req['dept_id'],
        $req['title'],
        $file['name'],
        $uniqueFile,
        $teacherId,
        $newVersion,
        $comment ?? ''
    ]);

    if ($success) {
        $docId = (int) $pdo->lastInsertId();
        logAudit($pdo, 'teacher_ph_upload', "Teacher uploaded version $newVersion for PH requirement ID $teacherPHRequirementId", 'ph_document', $docId);

        // Notify PH - createNotification already sends email
        $programHead = getUserById($pdo, $req['created_by']);
        if ($programHead) {
            $teacher = getUserById($pdo, $teacherId);
            createNotification(
                $pdo,
                $programHead['id'],
                'New PH Requirement Submission',
                "Teacher {$teacher['name']} submitted '{$req['title']}' (v$newVersion). Awaiting your review.",
                'info',
                $docId
            );
        }
        return true;
    }
    return "Database error.";
}

// ===========================================================
// PH DIRECT UPLOAD FUNCTIONS
// ===========================================================

function uploadPHDocument(PDO $pdo, int $phId, int $deptId, string $title, array $file, ?string $description = '', ?int $phRequirementId = null): bool|string
{
    if (!isset($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return 'File upload error: ' . ($file['error'] ?? 'unknown');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        return "Invalid file type. Allowed: " . ALLOWED_EXTENSIONS_LABEL . ".";
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return "File size must not exceed 100MB.";
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, ALLOWED_MIMES)) {
        // Fallback: allow if extension is valid (some OS report XLS/XLSX as octet-stream)
        $mimeByExt = [
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        ];
        if (!isset($mimeByExt[$ext])) {
            return "Invalid file type. Allowed: " . ALLOWED_EXTENSIONS_LABEL . ".";
        }
    }

    // Generate unique filename
    $uniqueFile = $phId . '_direct_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filepath = UPLOAD_PATH . $uniqueFile;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return "Failed to save file. Check upload directory permissions.";
    }

    try {
        // If linked to a PH requirement, create a teacher_ph_requirement record for the PH
        $teacherPHReqId = null;
        if ($phRequirementId) {
            // Create a self-assignment for PH
            $stmt = $pdo->prepare("INSERT INTO teacher_ph_requirements (teacher_id, ph_requirement_id) VALUES (?, ?)");
            $stmt->execute([$phId, $phRequirementId]);
            $teacherPHReqId = (int) $pdo->lastInsertId();
        }

        // Insert document record
        $stmt = $pdo->prepare("INSERT INTO ph_documents (teacher_ph_requirement_id, department_id, title, description, filename, file_path, uploaded_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'approved')");
        $stmt->execute([$teacherPHReqId, $deptId, $title, $description, $uniqueFile, $uniqueFile, $phId]);
        $docId = (int) $pdo->lastInsertId();

        // Add to repository and auto-forward to admin
        $repoStmt = $pdo->prepare("INSERT INTO ph_repository (department_id, program_head_id, ph_document_id, title, forwarded_to_admin, forwarded_at) VALUES (?, ?, ?, ?, 1, NOW())");
        $repoStmt->execute([$deptId, $phId, $docId, $title]);

        // Notify admins
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($admins as $admin) {
            createNotification(
                $pdo,
                $admin['id'],
                'Document Uploaded by Program Head',
                "PH uploaded a document directly: \"{$title}\"",
                'info',
                $docId
            );
        }

        logAudit($pdo, 'ph_direct_upload', "PH directly uploaded document: $title", 'ph_document', $docId);
        return true;
    } catch (Exception $e) {
        return "Database error: " . $e->getMessage();
    }
}

function sendTemplateToTeacher(PDO $pdo, int $teacherId, int $phRequirementId, string $requirementTitle): bool
{
    // Get requirement details to check for template
    $stmt = $pdo->prepare("SELECT filename, file_path, title FROM ph_requirements WHERE id = ?");
    $stmt->execute([$phRequirementId]);
    $req = $stmt->fetch();

    $hasTemplate = !empty($req['filename']) && !empty($req['file_path']);

    // Notify teacher about the assignment
    $templateMsg = $hasTemplate 
        ? " A template file is available for this requirement - you can download it when submitting your document."
        : "";
    
    createNotification(
        $pdo,
        $teacherId,
        'New Requirement Assigned',
        "You have been assigned a new requirement by your Program Head: \"{$requirementTitle}\".{$templateMsg}",
        'info'
    );

    logAudit($pdo, 'send_template_notification', "Notified teacher ID $teacherId about requirement ID $phRequirementId" . ($hasTemplate ? ' (with template)' : ''), 'teacher_ph_requirements', 0);
    return true;
}

function getPendingPHSubmissions(PDO $pdo, int $phId): array
{
    $sql = "
        SELECT pd.id, pd.teacher_ph_requirement_id, pd.department_id, pd.title,
               pd.filename, pd.file_path, pd.uploaded_by, pd.status, pd.version,
               pd.upload_date, pd.description AS teacher_comment, pd.program_head_comment,
               pd.reviewed_by_program_head, pd.reviewed_at_program_head,
               u.name AS teacher_name,
               u.email AS teacher_email,
               phr.title AS requirement_title,
               'program_head_requirement' AS requirement_type
        FROM ph_documents pd
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN users u ON tpr.teacher_id = u.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        WHERE phr.created_by = ? AND pd.status = 'pending_program_head'
          AND pd.version = (
              SELECT MAX(pd2.version)
              FROM ph_documents pd2
              WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id
          )
        ORDER BY pd.upload_date DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$phId]);
    $results = $stmt->fetchAll();
    
    // Filter out submissions with missing files
    return array_values(array_filter($results, function($doc) {
        $filePath = $doc['file_path'] ?? null;
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
}

/**
 * Get all pending submissions for PH review (both department and PH requirements)
 * Returns unified array with type indicator
 * Automatically filters out submissions with missing files
 */
function getAllPendingForProgramHead(PDO $pdo, int $deptId, int $phId): array
{
    // Get department requirement submissions
    $deptSubs = getPendingForProgramHead($pdo, $deptId);
    foreach ($deptSubs as &$sub) {
        $sub['submission_type'] = 'department';
        // Add source label for Admin requirements
        $reqType = $sub['requirement_type'] ?? 'admin_requirement';
        if ($reqType === 'admin_requirement') {
            $sub['source_label'] = 'Admin Requirement';
            $sub['source_badge_class'] = 'badge-warning';
        } else {
            $sub['source_label'] = 'PH Requirement';
            $sub['source_badge_class'] = 'badge-info';
        }
    }
    unset($sub);
    
    // Get PH requirement submissions
    $phSubs = getPendingPHSubmissions($pdo, $phId);
    foreach ($phSubs as &$sub) {
        $sub['submission_type'] = 'ph';
        // Normalize field names for unified display
        $sub['category'] = 'PH';
        $sub['document_type'] = $sub['requirement_title'];
        $sub['source_label'] = 'PH Requirement';
        $sub['source_badge_class'] = 'badge-info';
    }
    unset($sub);
    
    // Combine and sort by upload date
    $allSubs = array_merge($deptSubs, $phSubs);
    usort($allSubs, function($a, $b) {
        return strtotime($b['upload_date']) - strtotime($a['upload_date']);
    });
    
    // Filter out submissions with missing files
    $allSubs = array_values(array_filter($allSubs, function($sub) {
        $filePath = $sub['file_path'] ?? null;
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
    
    return $allSubs;
}

function programHeadReviewPH(PDO $pdo, int $submissionId, int $programHeadId, string $action, ?string $comment = '', ?int $departmentId = null): bool
{
    // Verify the document belongs to this PH's department
    if ($departmentId !== null) {
        $verifyStmt = $pdo->prepare("
            SELECT pd.id FROM ph_documents pd
            JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
            JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
            WHERE pd.id = ? AND phr.department_id = ?
        ");
        $verifyStmt->execute([$submissionId, $departmentId]);
        if (!$verifyStmt->fetch()) {
            logAudit($pdo, 'program_head_ph_review_denied', "Access denied: PH Document $submissionId does not belong to department $departmentId", 'ph_document', $submissionId);
            return false;
        }
    }

    if ($action === 'modify') {
        $stmt = $pdo->prepare("UPDATE ph_documents SET program_head_comment = ? WHERE id = ?");
        $res = $stmt->execute([$comment, $submissionId]);
        if ($res) {
            logAudit($pdo, 'ph_modify', "Updated comment for PH submission $submissionId", 'ph_document', $submissionId);
        }
        return $res;
    }

    // For PH requirement submissions (PH-created requirements):
    // - If APPROVED: Status = 'approved_program_head' (stays in PH Repository, NOT sent to Admin)
    // - If REJECTED: Status = 'rejected_program_head' (returns to Teacher for revision)
    // IMPORTANT: PH-created requirements do NOT go to Admin
    $status = ($action === 'approve') ? 'approved_program_head' : 'rejected_program_head';
    $stmt = $pdo->prepare("
        UPDATE ph_documents
        SET status = ?,
            program_head_comment = ?,
            reviewed_by_program_head = ?,
            reviewed_at_program_head = NOW()
        WHERE id = ?
    ");
    $success = $stmt->execute([$status, $comment, $programHeadId, $submissionId]);

    if ($success) {
        logAudit($pdo, 'ph_' . $action, "PH submission $submissionId {$action}d - Status: $status (PH-created requirement, stays in Repository)", 'ph_document', $submissionId);

        $subStmt = $pdo->prepare("
            SELECT pd.*, u.name AS teacher_name, u.email AS teacher_email, tpr.id AS tpr_id, tpr.teacher_id, phr.title, phr.department_id
            FROM ph_documents pd
            JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
            JOIN users u ON tpr.teacher_id = u.id
            JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
            WHERE pd.id = ?
        ");
        $subStmt->execute([$submissionId]);
        $sub = $subStmt->fetch();

        if ($sub) {
            if ($action === 'approve') {
                // Add to PH repository (NOT forwarded to Admin)
                $repoStmt = $pdo->prepare("INSERT INTO ph_repository (department_id, program_head_id, ph_document_id, title, forwarded_to_admin, forwarded_at) VALUES (?, ?, ?, ?, 0, NULL)");
                $repoStmt->execute([$sub['department_id'], $programHeadId, $submissionId, $sub['title']]);

                // NO Admin notification - PH-created requirements stay within PH

                // Notify teacher - Approved, stored in PH Repository
                createNotification(
                    $pdo,
                    $sub['teacher_id'],
                    'PH Requirement Approved',
                    "Your submission for '{$sub['title']}' has been approved by the Program Head and stored in the department repository.",
                    'success',
                    $submissionId
                );
            } else {
                // Notify teacher (rejected)
                createNotification(
                    $pdo,
                    $sub['teacher_id'],
                    'PH Requirement Returned',
                    "Your submission for '{$sub['title']}' needs revision. Comment: " . ($comment ?: 'None'),
                    'danger',
                    $submissionId
                );
            }
        }
    }
    return $success;
}

// ===========================================================
// PH Direct Upload Function
// These are directly uploaded by PH and can be forwarded to Admin
// ===========================================================
function uploadPHDocumentDirect(PDO $pdo, int $phId, int $deptId, array $file, string $title, bool $autoForward = false, ?string $description = ''): bool|string
{
    $uploadDir = UPLOAD_PATH . 'ph_direct' . DIRECTORY_SEPARATOR;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $origName = basename($file['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        return 'Invalid file type. Allowed: PDF, DOC, DOCX.';
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return 'File too large (max 100 MB).';
    }

    $filename = $phId . '_direct_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filePath = 'ph_direct/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        return 'Failed to save uploaded file.';
    }

    // Insert into ph_repository
    $forwarded = $autoForward ? 1 : 0;
    $forwardedAt = $autoForward ? date('Y-m-d H:i:s') : null;
    $stmt = $pdo->prepare("
        INSERT INTO ph_repository (department_id, program_head_id, title, file_path, created_at, forwarded_to_admin, forwarded_at, description)
        VALUES (?, ?, ?, ?, NOW(), ?, ?, ?)
    ");
    $success = $stmt->execute([$deptId, $phId, $title, $filePath, $forwarded, $forwardedAt, $description]);

    if (!$success) {
        // Clean up file if DB insert failed
        unlink($uploadDir . $filename);
        return 'Failed to save to database.';
    }

    $repoId = (int) $pdo->lastInsertId();
    
    // Also insert into documents table for Admin review workflow
    // This allows Admin to approve/reject the document
    // Initially set to 'pending_program_head' (PH owns it) - will be updated to 'pending_admin' when forwarded
    $docStmt = $pdo->prepare("
        INSERT INTO documents (
            department_id, category, document_type, title, filename, file_path,
            uploaded_by, teacher_requirement_id, status, version, upload_date, description
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'pending_program_head', ?, NOW(), ?)
    ");
    
    // For PH direct uploads, we use 'PH' as category and 'Direct Upload' as document_type
    $category = 'PH';
    $docType = 'Direct Upload';
    $docSuccess = $docStmt->execute([
        $deptId,
        $category,
        $docType,
        $title,
        $filename,
        $filePath,
        $phId,
        1, // version 1
        $description
    ]);
    
    if ($docSuccess) {
        $docId = (int) $pdo->lastInsertId();
        
        // Update ph_repository to link to the document
        $pdo->prepare("UPDATE ph_repository SET document_id = ? WHERE id = ?")->execute([$docId, $repoId]);
        
        // If autoForward is true, update document status to pending_admin and set forwarded flags
        if ($autoForward) {
            $pdo->prepare("UPDATE documents SET status = 'pending_admin' WHERE id = ?")->execute([$docId]);
            $pdo->prepare("UPDATE ph_repository SET forwarded_to_admin = 1, forwarded_at = NOW() WHERE id = ?")->execute([$repoId]);
            $notificationMsg = "Program Head uploaded and forwarded a document for Admin review: \"$title\"";
            $logAction = 'ph_direct_upload_forwarded';
        } else {
            $notificationMsg = "PH uploaded a document for Admin review: \"$title\"";
            $logAction = 'ph_direct_upload';
        }
        
        logAudit($pdo, $logAction, "PH direct upload: $title (Doc ID: $docId, Repo ID: $repoId)", 'ph_repository', $repoId);
        
        // Notify admins
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($admins as $admin) {
            createNotification(
                $pdo,
                $admin['id'],
                'Document Uploaded by Program Head',
                $notificationMsg,
                'info',
                $docId
            );
        }
    }

    return true;
}

// ===========================================================
// Send Template to Teacher Function (Simple)
// ===========================================================
function sendTemplateToTeacherById(PDO $pdo, int $phRequirementId, int $teacherId): bool
{
    // Get requirement details
    $reqStmt = $pdo->prepare("SELECT * FROM ph_requirements WHERE id = ?");
    $reqStmt->execute([$phRequirementId]);
    $req = $reqStmt->fetch();

    if (!$req || !$req['file_path']) {
        return false; // No template file
    }

    // Get teacher details
    $teacher = getUserById($pdo, $teacherId);
    if (!$teacher) {
        return false;
    }

    // Send email with attachment
    try {
        require_once 'send_email.php';
        $attachmentPath = UPLOAD_PATH . $req['file_path'];
        if (file_exists($attachmentPath)) {
            sendEmail(
                $teacher['email'],
                "Template for PH Requirement: {$req['title']}",
                "Please find attached the template file for the requirement: {$req['title']}\n\nDescription: {$req['description']}",
                $attachmentPath
            );
            return true;
        }
    } catch (Exception $e) {
        // Log error if needed
    }
    return false;
}

// ===========================================================
// PROGRAM HEAD FUNCTIONS
// ===========================================================

function getPendingForProgramHead(PDO $pdo, int $deptId, bool $includeAdminRejected = false): array
{
    $statusFilter = $includeAdminRejected ? "IN ('pending_program_head', 'rejected_admin')" : "= 'pending_program_head'";
    
    // Check if requirement_type column exists
    $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_requirements' AND column_name = 'requirement_type'");
    $hasReqTypeCol = (bool)$colCheck->fetchColumn();
    
    $reqTypeSelect = $hasReqTypeCol ? "COALESCE(tr.requirement_type, 'admin_requirement') AS requirement_type" : "'admin_requirement' AS requirement_type";
    
    // Query with version filter (only show latest version per requirement)
    $sql = "
        SELECT d.*,
               u.name AS teacher_name,
               u.email AS teacher_email,
               d.category,
               d.document_type,
               d.teacher_requirement_id,
               d.description AS teacher_comment,
               {$reqTypeSelect}
        FROM documents d
        LEFT JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        LEFT JOIN users u ON tr.teacher_id = u.id
        WHERE d.department_id = ? AND d.status $statusFilter
          AND d.version = (
              SELECT MAX(d2.version) 
              FROM documents d2 
              WHERE d2.teacher_requirement_id = d.teacher_requirement_id
          )
        ORDER BY d.upload_date DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$deptId]);
    $results = $stmt->fetchAll();
    
    // Filter out submissions with missing files
    $results = array_values(array_filter($results, function($doc) {
        $filePath = $doc['file_path'] ?? null;
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
    
    return $results;
}

function getTeachersInDepartment(PDO $pdo, int $deptId): array
{
    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE role = 'teacher' AND department_id = ? ORDER BY name");
    $stmt->execute([$deptId]);
    return $stmt->fetchAll();
}

function assignRequirementToTeacher(PDO $pdo, int $teacherId, int $requirementId, int $assignedBy, ?string $deadline = null, string $requirementType = 'admin_requirement'): array
{
    try {
        // Get semester from department_requirement
        $semStmt = $pdo->prepare("SELECT semester FROM department_requirements WHERE id = ?");
        $semStmt->execute([$requirementId]);
        $semester = $semStmt->fetchColumn() ?: 'First Semester';
        
        // Check if requirement_type column exists
        $colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_requirements' AND column_name = 'requirement_type'");
        $hasReqTypeCol = (bool)$colCheck->fetchColumn();
        
        // Check if assignment already exists for this semester
        if ($hasReqTypeCol) {
            $checkStmt = $pdo->prepare("SELECT id FROM teacher_requirements WHERE teacher_id = ? AND requirement_id = ? AND semester = ? LIMIT 1");
            $checkStmt->execute([$teacherId, $requirementId, $semester]);
            $existingId = $checkStmt->fetchColumn();
            
            if ($existingId) {
                return ['success' => true, 'inserted' => false, 'id' => $existingId, 'message' => 'Requirement already assigned to this teacher for this semester.'];
            }
            
            $stmt = $pdo->prepare("INSERT INTO teacher_requirements (teacher_id, requirement_id, assigned_by, deadline, requirement_type, semester) VALUES (?, ?, ?, ?, ?, ?)");
            $result = $stmt->execute([$teacherId, $requirementId, $assignedBy, $deadline, $requirementType, $semester]);
        } else {
            // Fallback: check without requirement_type column
            $checkStmt = $pdo->prepare("SELECT id FROM teacher_requirements WHERE teacher_id = ? AND requirement_id = ? AND semester = ? LIMIT 1");
            $checkStmt->execute([$teacherId, $requirementId, $semester]);
            $existingId = $checkStmt->fetchColumn();
            
            if ($existingId) {
                return ['success' => true, 'inserted' => false, 'id' => $existingId, 'message' => 'Requirement already assigned to this teacher for this semester.'];
            }
            
            // Fallback: insert without requirement_type column
            $stmt = $pdo->prepare("INSERT INTO teacher_requirements (teacher_id, requirement_id, assigned_by, deadline, semester) VALUES (?, ?, ?, ?, ?)");
            $result = $stmt->execute([$teacherId, $requirementId, $assignedBy, $deadline, $semester]);
        }
        $insertedId = (int)$pdo->lastInsertId();

        if ($result && $insertedId) {
            // Get requirement info
            $req = $pdo->prepare("SELECT category, document_type FROM department_requirements WHERE id = ?");
            $req->execute([$requirementId]);
            $reqData = $req->fetch();

            $sourceLabel = $requirementType === 'admin_requirement' ? 'Admin' : 'PH';
            
            // Notify teacher
            createNotification(
                $pdo,
                $teacherId,
                'New Requirement Assigned',
                "You have been assigned: {$reqData['category']} - {$reqData['document_type']} (From $sourceLabel)",
                'info'
            );
            logAudit($pdo, 'assign_requirement', "Assigned {$reqData['category']} - {$reqData['document_type']} to teacher ID $teacherId (Type: $requirementType, Semester: $semester)", 'teacher_requirement', (int) $insertedId);
        }
        
        $insertedId = (int)$pdo->lastInsertId();
        return ['success' => $result, 'inserted' => $insertedId > 0, 'id' => $insertedId > 0 ? $insertedId : (isset($existingId) ? (int)$existingId : 0)];
    } catch (PDOException $e) {
        logAudit($pdo, 'assign_error', "Failed to assign requirement: " . $e->getMessage(), 'teacher_requirements', 0);
        return ['success' => false, 'inserted' => false, 'error' => $e->getMessage()];
    }
}

// ===========================================================
// ARCHIVING
// ===========================================================

/**
 * Automatically syncs expiry dates and archives expired documents.
 */
function autoArchiveExpiredDocuments(PDO $pdo): void
{
    // 1. Sync expiry_date for teacher submissions
    $pdo->exec("
        UPDATE documents d
        JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        SET d.expiry_date = dr.expiration_date
        WHERE d.expiry_date IS NULL OR d.expiry_date != dr.expiration_date
    ");

    // 2. Sync expiry_date for direct PH uploads
    $pdo->exec("
        UPDATE documents d
        JOIN department_requirements dr ON d.department_id = dr.department_id 
            AND d.category = dr.category 
            AND d.document_type = dr.document_type
        SET d.expiry_date = dr.expiration_date
        WHERE d.teacher_requirement_id IS NULL 
        AND (d.expiry_date IS NULL OR d.expiry_date != dr.expiration_date)
    ");

    // 3. Update validity_status based on expiry_date
    // Expired: expiry_date < CURDATE()
    $pdo->exec("
        UPDATE documents 
        SET validity_status = 'expired' 
        WHERE archived = 0 
        AND expiry_date IS NOT NULL 
        AND expiry_date < CURDATE()
        AND (validity_status != 'expired' OR validity_status IS NULL)
    ");

    // Expiring: expiry_date >= CURDATE() AND expiry_date <= CURDATE() + 2 days (1-2 days before)
    $pdo->exec("
        UPDATE documents 
        SET validity_status = 'expiring' 
        WHERE archived = 0 
        AND expiry_date IS NOT NULL 
        AND expiry_date >= CURDATE() 
        AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 2 DAY)
        AND (validity_status != 'expiring' OR validity_status IS NULL)
    ");

    // Active: expiry_date > CURDATE() + 2 days OR no expiry_date
    $pdo->exec("
        UPDATE documents 
        SET validity_status = 'active' 
        WHERE archived = 0 
        AND (
            expiry_date IS NULL 
            OR expiry_date > DATE_ADD(CURDATE(), INTERVAL 2 DAY)
        )
        AND (validity_status != 'active' OR validity_status IS NULL)
    ");

    // 4. DISABLED - Do not auto-archive expired documents
    // They should be displayed with an "Expired" badge instead
    // Kept for reference only - comment out to disable
    /*
    $pdo->exec("
        UPDATE documents SET archived = 1 
        WHERE id IN (
            SELECT id FROM (
                SELECT MAX(id) as id 
                FROM documents 
                WHERE archived = 0 AND expiry_date IS NOT NULL AND expiry_date <= CURDATE() 
                GROUP BY teacher_requirement_id, department_id, category, document_type
            ) as latest
        )
    ");
    */
}

/**
 * Automatically mark department requirements as expired.
 * @param PDO $pdo Database connection
 * @param int|null $triggeredByUserId User ID of the user triggering this function (for role validation)
 */
function autoExpireRequirements(PDO $pdo, ?int $triggeredByUserId = null): void
{
    // Role validation: Only admin can trigger expiration emails
    $isAdminTriggered = false;
    if ($triggeredByUserId !== null) {
        $triggerUser = getUserById($pdo, $triggeredByUserId);
        $isAdminTriggered = ($triggerUser && $triggerUser['role'] === 'admin');
    } else {
        // If no user specified, allow (e.g., cron job) - assume admin-level
        $isAdminTriggered = true;
    }

    // Find requirements that are about to expire (status not yet 'expired')
    $stmt = $pdo->query("
        SELECT dr.id, dr.category, dr.document_type, d.department_name, dr.department_id 
        FROM department_requirements dr
        JOIN departments d ON dr.department_id = d.id
        WHERE dr.expiration_date IS NOT NULL 
          AND dr.expiration_date <= CURDATE() 
          AND dr.status != 'expired'
    ");
    $expiring = $stmt->fetchAll();

    if (!empty($expiring)) {
        // Mark as expired
        $pdo->exec("UPDATE department_requirements SET status = 'expired' WHERE expiration_date IS NOT NULL AND expiration_date <= CURDATE() AND status != 'expired'");

        // Notify Admins and PH - createNotification already sends email
        $adminUsers = $pdo->query("SELECT id, email FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($expiring as $req) {
            foreach ($adminUsers as $admin) {
                createNotification(
                    $pdo,
                    $admin['id'],
                    'Requirement Expired',
                    "The requirement '{$req['category']} - {$req['document_type']}' for {$req['department_name']} has expired and needs to be updated.",
                    'danger'
                );
            }

            // Notify PH
            $ph = getProgramHeadForDepartment($pdo, $req['department_id']);
            if ($ph) {
                createNotification(
                    $pdo,
                    $ph['id'],
                    'Requirement Expired',
                    "Your department requirement '{$req['category']} - {$req['document_type']}' has expired and needs to be updated.",
                    'danger'
                );
            }
        }
    }

    // Mark as expiring if within 1-2 days before expiration
    $pdo->exec("UPDATE department_requirements SET status = 'expiring' WHERE expiration_date IS NOT NULL AND expiration_date > CURDATE() AND expiration_date <= DATE_ADD(CURDATE(), INTERVAL 2 DAY) AND status != 'expiring'");

    // Mark as active if date is more than 2 days in future or no expiration date
    $pdo->exec("UPDATE department_requirements SET status = 'active' WHERE (expiration_date IS NULL OR expiration_date > DATE_ADD(CURDATE(), INTERVAL 2 DAY)) AND status != 'active'");
}

/**
 * Get all expired department requirements.
 */
function getExpiredRequirements(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT dr.*, d.department_name FROM department_requirements dr JOIN departments d ON dr.department_id = d.id WHERE dr.status = 'expired' ORDER BY dr.expiration_date ASC");
    return $stmt->fetchAll();
}


// ===========================================================
// ADMIN FUNCTIONS
// ===========================================================
function getPendingForAdmin(PDO $pdo): array
{
    // Get pending documents from documents table
    // Use teacher_requirement_id for version filtering to avoid excluding valid submissions
    $sql = "
        SELECT d.*,
               dept.department_name,
               d.category,
               d.document_type,
               ph.name AS program_head_name,
               uploader.name as uploader_name,
               'document' AS doc_source
        FROM documents d
        JOIN departments dept ON d.department_id = dept.id
        LEFT JOIN users ph ON d.reviewed_by_program_head = ph.id
        LEFT JOIN users uploader ON d.uploaded_by = uploader.id
        WHERE d.status IN ('pending_admin', 'pending_program_head')
          AND d.version = (
              SELECT MAX(d2.version) 
              FROM documents d2 
              WHERE d2.teacher_requirement_id = d.teacher_requirement_id
                OR (d2.department_id = d.department_id AND d2.category = d.category AND d2.document_type = d.document_type AND d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL)
          )
        ORDER BY d.upload_date DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $docs = $stmt->fetchAll();
    
    // Filter out documents with missing files
    $docs = array_values(array_filter($docs, function($doc) {
        $filePath = $doc['file_path'] ?? null;
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
    
    // Get pending ph_documents (PH requirement submissions)
    $phSql = "
        SELECT pd.*,
               dept.department_name,
               'PH' AS category,
               phr.title AS document_type,
               ph.name AS program_head_name,
               u.name as uploader_name,
               'ph_document' AS doc_source
        FROM ph_documents pd
        JOIN departments dept ON pd.department_id = dept.id
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        LEFT JOIN users ph ON pd.reviewed_by_program_head = ph.id
        LEFT JOIN users u ON pd.uploaded_by = u.id
        WHERE pd.status IN ('pending_admin', 'pending_program_head')
          AND pd.version = (
              SELECT MAX(pd2.version) 
              FROM ph_documents pd2 
              WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id
          )
        ORDER BY pd.upload_date DESC
    ";
    $phStmt = $pdo->prepare($phSql);
    $phStmt->execute();
    $phDocs = $phStmt->fetchAll();
    
    // Filter out ph_documents with missing files
    $phDocs = array_values(array_filter($phDocs, function($doc) {
        $filePath = $doc['file_path'] ?? null;
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    }));
    
    // Combine and sort by upload date
    $combined = array_merge($docs, $phDocs);
    usort($combined, function($a, $b) {
        return strtotime($b['upload_date']) - strtotime($a['upload_date']);
    });
    
    return $combined;
}

function getAllDocumentsForAdmin(PDO $pdo, ?string $status = null, ?int $deptId = null): array
{
    $conditions = [];
    $params = [];

    if ($status) {
        $conditions[] = 'd.status = ?';
        $params[] = $status;
    }
    if ($deptId) {
        $conditions[] = 'd.department_id = ?';
        $params[] = $deptId;
    }

    $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

    $sql = "
        SELECT d.*,
               u.name AS teacher_name,
               dept.department_name,
               d.category,
               d.document_type,
               uploader.name as uploader_name
        FROM documents d
        LEFT JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        LEFT JOIN users u ON tr.teacher_id = u.id
        JOIN departments dept ON d.department_id = dept.id
        LEFT JOIN users uploader ON d.uploaded_by = uploader.id
        $where
        ORDER BY d.upload_date DESC
        LIMIT 200
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// ===========================================================
// REVIEW WORKFLOW
// ===========================================================

function programHeadReview(PDO $pdo, int $submissionId, int $programHeadId, string $action, ?string $comment = '', ?int $departmentId = null): bool
{
    // Verify the document belongs to this PH's department
    if ($departmentId !== null) {
        $verifyStmt = $pdo->prepare("
            SELECT d.id FROM documents d
            WHERE d.id = ? AND d.department_id = ?
        ");
        $verifyStmt->execute([$submissionId, $departmentId]);
        if (!$verifyStmt->fetch()) {
            logAudit($pdo, 'program_head_review_denied', "Access denied: Document $submissionId does not belong to department $departmentId", 'document', $submissionId);
            return false;
        }
    }

    if ($action === 'modify') {
        $stmt = $pdo->prepare("UPDATE documents SET program_head_comment = ? WHERE id = ?");
        $res = $stmt->execute([$comment, $submissionId]);
        if ($res) {
            logAudit($pdo, 'program_head_modify', "Updated comment for submission $submissionId", 'document', $submissionId);
        }
        return $res;
    }

    // For teacher submissions, after PH approval, AUTO-SEND to Admin (status = pending_admin)
    // For system-level documents, set status to approved_admin (already approved)
    $isTeacherSubmission = $pdo->prepare("SELECT teacher_requirement_id FROM documents WHERE id = ?");
    $isTeacherSubmission->execute([$submissionId]);
    $teacherReqId = $isTeacherSubmission->fetchColumn();

    if ($teacherReqId) {
        // Teacher submission - after PH approval, AUTO-FORWARD to Admin (status = pending_admin)
        $status = ($action === 'approve') ? 'pending_admin' : 'rejected_program_head';
    } else {
        // System document - direct admin approval
        $status = ($action === 'approve') ? 'approved_admin' : 'rejected_admin';
    }
    $stmt = $pdo->prepare("
        UPDATE documents
        SET status = ?,
            program_head_comment = ?,
            reviewed_by_program_head = ?,
            reviewed_at_program_head = NOW()
        WHERE id = ?
    ");
    $success = $stmt->execute([$status, $comment, $programHeadId, $submissionId]);

    if ($success) {
        logAudit($pdo, 'program_head_' . $action, "Submission $submissionId {$action}d - Status: $status" . ($comment ? ": $comment" : ''), 'document', $submissionId);

        $sub = getSubmissionDetails($pdo, $submissionId);
        if ($sub) {
            $ph = getUserById($pdo, $programHeadId);
            if ($action === 'approve') {
                // Notify teacher (Approved by PH and Auto-Sent to Admin)
                if ($sub['teacher_id']) {
                    createNotification(
                        $pdo,
                        $sub['teacher_id'],
                        'Submission Approved by Program Head',
                        "Your submission for {$sub['category']} - {$sub['document_type']} has been approved and auto-sent to Admin for final review.",
                        'success',
                        $submissionId
                    );
                }
            } else {
                // Notify teacher (Returned to Teacher for revision)
                if ($sub['teacher_id']) {
                    createNotification(
                        $pdo,
                        $sub['teacher_id'],
                        'Submission Returned by Program Head',
                        "Your submission for {$sub['category']} - {$sub['document_type']} needs revision. Comment: " . ($comment ?: 'None'),
                        'danger',
                        $submissionId
                    );
                }
            }

            // Notify Admins when teacher submission is AUTO-FORWARDED for review
            if ($action === 'approve' && $teacherReqId) {
                try {
                    require_once 'send_email.php';
                    $adminEmails = getAdminEmails($pdo);
                    $adminUsers = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();

                    foreach ($adminUsers as $admin) {
                        createNotification(
                            $pdo,
                            $admin['id'],
                            'New Submission for Admin Review (Auto-Forwarded)',
                            "A teacher submission for {$sub['category']} - {$sub['document_type']} has been auto-forwarded by the Program Head for your final review.",
                            'info',
                            $submissionId
                        );
                    }

                    foreach ($adminEmails as $adminEmail) {
                        sendEmail(
                            $adminEmail,
                            "New Submission for Admin Review (Auto-Forwarded)",
                            "A teacher submission for {$sub['category']} - {$sub['document_type']} has been auto-forwarded by the Program Head for your final review."
                        );
                    }
                } catch (Exception $e) {
                }
            }
        }
    }
    return $success;
}

function adminReview(PDO $pdo, int $submissionId, int $adminId, string $action, ?string $comment = ''): bool
{
    // Check current status to prevent overriding PH rejection
    $stmt = $pdo->prepare("SELECT status, department_id, teacher_requirement_id FROM documents WHERE id = ?");
    $stmt->execute([$submissionId]);
    $docInfo = $stmt->fetch();
    $currentStatus = $docInfo['status'] ?? null;
    $deptId = $docInfo['department_id'] ?? null;
    $teacherReqId = $docInfo['teacher_requirement_id'] ?? null;
    
    if ($currentStatus === 'rejected_program_head') {
        return false;
    }

    // Check if this is a PH Direct Upload document (linked to ph_repository)
    $repoCheck = $pdo->prepare("SELECT id, program_head_id, title FROM ph_repository WHERE document_id = ?");
    $repoCheck->execute([$submissionId]);
    $repoEntry = $repoCheck->fetch();
    
    // For teacher submissions: approved -> approved_admin, rejected -> rejected_admin (teacher can see it)
    // For PH direct uploads: rejected -> pending_program_head (return to PH), approved -> approved_admin
    if ($action === 'reject') {
        if ($repoEntry) {
            // PH direct upload - return to PH for correction
            $status = 'pending_program_head';
        } else {
            // Teacher submission - mark as rejected but teacher can see it
            $status = 'rejected_admin';
        }
    } else {
        $status = 'approved_admin';
    }
    
    $stmt = $pdo->prepare("
        UPDATE documents
        SET status = ?,
            admin_comment = ?,
            reviewed_by_admin = ?,
            reviewed_at_admin = NOW()
        WHERE id = ?
    ");
    $success = $stmt->execute([$status, $comment, $adminId, $submissionId]);

    if ($success) {
        logAudit($pdo, 'admin_' . $action, "Submission $submissionId {$action}d - Status: $status" . ($comment ? ": $comment" : ''), 'document', $submissionId);
        
        // If Admin approves a PH direct upload document, update ph_repository
        if ($action === 'approve' && $repoEntry) {
            $pdo->prepare("UPDATE ph_repository SET forwarded_to_admin = 1, forwarded_at = NOW() WHERE id = ?")
                ->execute([$repoEntry['id']]);
            logAudit($pdo, 'ph_forwarded_to_admin', "PH document {$repoEntry['title']} forwarded to admin after approval", 'ph_repository', $repoEntry['id']);
        }
        
        // If Admin rejects a PH direct upload document, return it to PH for correction and resubmit
        if ($action === 'reject' && $repoEntry) {
            $phId = $repoEntry['program_head_id'];
            
            // Clear the forwarded_to_admin flag in ph_repository so PH can resubmit
            $pdo->prepare("UPDATE ph_repository SET forwarded_to_admin = 0, forwarded_at = NULL WHERE id = ?")
                ->execute([$repoEntry['id']]);
            
            createNotification(
                $pdo,
                $phId,
                'Document Returned by Admin for Correction',
                "Your uploaded document \"{$repoEntry['title']}\" was returned by Admin for correction. Please review the comments and upload a corrected version.",
                'warning',
                $submissionId
            );
        }
        
        $sub = getSubmissionDetails($pdo, $submissionId);
        if ($sub) {
            // Skip notification for PH direct upload documents - already handled above
            if (!$repoEntry) {
                $notifType = $action === 'approve' ? 'success' : 'danger';

                // Notify PH
                $ph = getProgramHeadForDepartment($pdo, $sub['department_id']);
                if ($ph) {
                    $statusText = ($action === 'approve' ? 'APPROVED' : 'RETURNED BY ADMIN');
                    createNotification(
                        $pdo,
                        $ph['id'],
                        "Admin Review Complete: $statusText",
                        "Requirement ({$sub['category']} - {$sub['document_type']}) was {$statusText} by Admin.",
                        $notifType,
                        $submissionId
                    );
                }
            }

            // Notify Teacher (if any)
            if ($sub['teacher_id']) {
                if ($action === 'approve') {
                    $notifTitle = 'Requirement Fully Approved';
                    $notifMsg = "Your submission for {$sub['category']} - {$sub['document_type']} has been fully approved by the Administrator.";
                    $notifType = 'success';
                } else {
                    $notifTitle = 'Requirement Returned by Admin';
                    $notifMsg = "Your submission for {$sub['category']} - {$sub['document_type']} was returned by Admin for revision. Comment: " . ($comment ?: 'None');
                    $notifType = 'danger';
                }
                createNotification($pdo, $sub['teacher_id'], $notifTitle, $notifMsg, $notifType, $submissionId);
            }
        }
    }

    return $success;
}

/**
 * Admin review for PH documents (PH requirement submissions)
 */
function adminReviewPH(PDO $pdo, int $submissionId, int $adminId, string $action, ?string $comment = ''): bool
{
    // Check current status
    $stmt = $pdo->prepare("SELECT status, department_id FROM ph_documents WHERE id = ?");
    $stmt->execute([$submissionId]);
    $docInfo = $stmt->fetch();
    $currentStatus = $docInfo['status'] ?? null;
    $deptId = $docInfo['department_id'] ?? null;
    
    if ($currentStatus !== 'pending_admin') {
        return false;
    }

    // When admin rejects, return to PH for correction
    // When admin approves, set to approved_admin
    if ($action === 'reject') {
        $status = 'pending_program_head';
    } else {
        $status = 'approved_admin';
    }
    $stmt = $pdo->prepare("
        UPDATE ph_documents
        SET status = ?,
            admin_comment = ?,
            reviewed_by_admin = ?,
            reviewed_at_admin = NOW()
        WHERE id = ?
    ");
    $success = $stmt->execute([$status, $comment, $adminId, $submissionId]);

    if ($success) {
        logAudit($pdo, 'admin_ph_' . $action, "PH Document $submissionId {$action}d - Status: $status" . ($comment ? ": $comment" : ''), 'ph_document', $submissionId);
        
        // Update ph_repository if linked
        $repoCheck = $pdo->prepare("SELECT id, program_head_id, title FROM ph_repository WHERE ph_document_id = ?");
        $repoCheck->execute([$submissionId]);
        $repoEntry = $repoCheck->fetch();
        
        if ($action === 'approve' && $repoEntry) {
            $pdo->prepare("UPDATE ph_repository SET forwarded_to_admin = 1, forwarded_at = NOW() WHERE id = ?")
                ->execute([$repoEntry['id']]);
        }
        
        // Get submission details for notifications
        $subStmt = $pdo->prepare("
            SELECT pd.*, u.name AS teacher_name, u.email AS teacher_email, 
                   tpr.teacher_id, phr.title, phr.department_id
            FROM ph_documents pd
            JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
            JOIN users u ON tpr.teacher_id = u.id
            JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
            WHERE pd.id = ?
        ");
        $subStmt->execute([$submissionId]);
        $sub = $subStmt->fetch();
        
        if ($sub) {
            // Notify PH when returned by Admin
            $phId = $sub['created_by'] ?? $repoEntry['program_head_id'] ?? null;
            if ($phId) {
                $statusText = ($action === 'approve' ? 'APPROVED' : 'RETURNED BY ADMIN');
                $notifMsg = $action === 'approve' 
                    ? "PH Requirement '{$sub['title']}' was APPROVED by Admin."
                    : "PH Requirement '{$sub['title']}' was returned by Admin for correction. Please review the comment and resubmit: " . ($comment ?: 'No comment');
                createNotification(
                    $pdo,
                    $phId,
                    "Admin Review Complete: $statusText",
                    $notifMsg,
                    $action === 'approve' ? 'success' : 'warning',
                    $submissionId
                );
                
                // Email PH
                try {
                    require_once 'send_email.php';
                    $ph = getUserById($pdo, $phId);
                    if ($ph && isset($ph['email'])) {
                        sendEmail(
                            $ph['email'],
                            "Admin Review Complete: $statusText",
                            "PH Requirement '{$sub['title']}' was {$statusText} by Admin."
                        );
                    }
                } catch (Exception $e) {}
            }
            
            // Notify Teacher
            if ($sub['teacher_id']) {
                $notifType = $action === 'approve' ? 'success' : 'danger';
                $notifTitle = $action === 'approve' ? 'PH Requirement Fully Approved' : 'PH Requirement Returned by Admin';
                $notifMsg = $action === 'approve' 
                    ? "Your submission for '{$sub['title']}' has been approved by the Administrator."
                    : "Your submission for '{$sub['title']}' was returned by Admin for revision. Comment: " . ($comment ?: 'None');
                
                createNotification($pdo, $sub['teacher_id'], $notifTitle, $notifMsg, $notifType, $submissionId);
                
                // Email Teacher
                try {
                    require_once 'send_email.php';
                    sendEmail(
                        $sub['teacher_email'],
                        $notifTitle,
                        $notifMsg
                    );
                } catch (Exception $e) {}
            }
        }
    }
    return $success;
}

// ===========================================================
// UPLOAD
// ===========================================================

function uploadTeacherSubmission(PDO $pdo, int $teacherRequirementId, int $teacherId, array $file, ?string $comment = ''): bool|string
{
    if (!isset($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return 'File upload error: ' . ($file['error'] ?? 'unknown');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        return "Invalid file type. Allowed: " . ALLOWED_EXTENSIONS_LABEL . ".";
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return "File size must not exceed 100MB.";
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, ALLOWED_MIMES)) {
        // Fallback: allow if extension is a known valid hybrid type
        $mimeByExt = [
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        ];
        if (!isset($mimeByExt[$ext])) {
            return "Invalid file type. Allowed: " . ALLOWED_EXTENSIONS_LABEL . ".";
        }
    }

    // Get next version
    $stmt = $pdo->prepare("SELECT MAX(version) FROM documents WHERE teacher_requirement_id = ?");
    $stmt->execute([$teacherRequirementId]);
    $maxVersion = (int) $stmt->fetchColumn();
    $newVersion = $maxVersion + 1;

    // Generate unique filename
    $uniqueFile = $teacherId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filepath = UPLOAD_PATH . $uniqueFile;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return "Failed to save file. Check upload directory permissions.";
    }

    // Get requirement details
    $stmt = $pdo->prepare("
        SELECT dr.department_id, dr.category, dr.document_type, dr.expiration_date, COALESCE(tr.requirement_type, 'admin_requirement') AS requirement_type
        FROM teacher_requirements tr
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        WHERE tr.id = ?
    ");
    $stmt->execute([$teacherRequirementId]);
    $req = $stmt->fetch();

    if (!$req) {
        unlink($filepath);
        logAudit($pdo, 'upload_failed', "Teacher upload failed - requirement not found. ID: $teacherRequirementId", 'documents', 0);
        return "Requirement not found.";
    }

    // Debug log
    logAudit($pdo, 'upload_debug', "UploadTeacherSubmission - req_id: $teacherRequirementId, type: " . ($req['requirement_type'] ?? 'unknown'), 'documents', 0);

    // Determine source label
    $sourceLabel = ($req['requirement_type'] ?? 'admin_requirement') === 'admin_requirement' ? 'Admin' : 'PH';

    // Insert document record
    $stmt = $pdo->prepare("
        INSERT INTO documents (
            department_id, category, document_type, title, filename, file_path,
            uploaded_by, teacher_requirement_id, status, version, upload_date, description, expiry_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending_program_head', ?, NOW(), ?, ?)
    ");
    $title = $req['category'] . ' - ' . $req['document_type'];
    $success = $stmt->execute([
        $req['department_id'],
        $req['category'],
        $req['document_type'],
        $title,
        $file['name'],
        $uniqueFile,
        $teacherId,
        $teacherRequirementId,
        $newVersion,
        $comment ?? '',
        $req['expiration_date']
    ]);

    if ($success) {
        $docId = (int) $pdo->lastInsertId();
        logAudit($pdo, 'teacher_upload', "Teacher uploaded version $newVersion for requirement ID $teacherRequirementId (Type: {$req['requirement_type']}, DocID: $docId)", 'document', $docId);

        // Notify Program Head
        $programHead = getProgramHeadForDepartment($pdo, $req['department_id']);
        if ($programHead) {
            $teacher = getUserById($pdo, $teacherId);
            createNotification(
                $pdo,
                $programHead['id'],
                'New Document Submission',
                "Teacher {$teacher['name']} submitted {$req['category']} - {$req['document_type']} (v$newVersion, From $sourceLabel). Awaiting your review.",
                'info',
                $docId
            );

            try {
                require_once 'send_email.php';
                sendEmail(
                    $programHead['email'],
                    "New Submission from Teacher",
                    "Teacher {$teacher['name']} has submitted a document for review.\nSource: $sourceLabel\nRequirement: {$req['category']} - {$req['document_type']}"
                );
            } catch (Exception $e) {
            }
        }
        return true;
    }
    return "Database error.";
}

/**
 * Upload a document directly by the PH (Department role)
 */
function uploadDepartmentSubmission(PDO $pdo, int $deptRequirementId, int $userId, array $file, ?string $comment = ''): bool|string
{
    if (!isset($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return 'File upload error: ' . ($file['error'] ?? 'unknown');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        return "Only PDF, DOC, and DOCX files are allowed.";
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return "File size must not exceed 10MB.";
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, ALLOWED_MIMES)) {
        return "Invalid file type. Only PDF, DOC, and DOCX are allowed.";
    }

    // Get requirement details
    $stmt = $pdo->prepare("SELECT department_id, category, document_type, expiration_date FROM department_requirements WHERE id = ?");
    $stmt->execute([$deptRequirementId]);
    $req = $stmt->fetch();

    if (!$req) {
        return "Requirement not found.";
    }

    // Get next version - check both teacher_requirement_id and direct dept requirement matches
    $stmt = $pdo->prepare("
        SELECT MAX(version) FROM documents 
        WHERE department_id = ? AND category = ? AND document_type = ?
    ");
    $stmt->execute([$req['department_id'], $req['category'], $req['document_type']]);
    $maxVersion = (int) $stmt->fetchColumn();
    $newVersion = $maxVersion + 1;

    // Generate unique filename
    $uniqueFile = 'PH_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filepath = UPLOAD_PATH . $uniqueFile;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return "Failed to save file. Check upload directory permissions.";
    }

    // Insert document record - directly to pending_admin as it is from PH
    $stmt = $pdo->prepare("
        INSERT INTO documents (
            department_id, category, document_type, title, filename, file_path,
            uploaded_by, teacher_requirement_id, status, version, upload_date, description, expiry_date,
            compliance_category, document_type_classification
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'pending_admin', ?, NOW(), ?, ?, 'CHED', 'Report')
    ");
    $title = $req['category'] . ' - ' . $req['document_type'];
    $success = $stmt->execute([
        $req['department_id'],
        $req['category'],
        $req['document_type'],
        $title,
        $file['name'],
        $uniqueFile,
        $userId,
        $newVersion,
        $comment ?? '',
        $req['expiration_date']
    ]);

    if ($success) {
        $docId = (int) $pdo->lastInsertId();
        logAudit($pdo, 'program_head_upload', "Program Head uploaded version $newVersion for requirement ID $deptRequirementId", 'document', $docId);

        // Notify Admins
        $adminUsers = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($adminUsers as $admin) {
            createNotification(
                $pdo,
                $admin['id'],
                'New Department Document',
                "PH uploaded {$req['category']} - {$req['document_type']}. Awaiting your review.",
                'info',
                $docId
            );
        }

        return true;
    }
    return "Database error.";
}

// ===========================================================
// USER HELPERS
// ===========================================================

function getUserById(PDO $pdo, ?int $userId): ?array
{
    if (!$userId)
        return null;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

function getProgramHeadForDepartment(PDO $pdo, int $deptId): ?array
{
    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE department_id = ? AND role = 'department' LIMIT 1");
    $stmt->execute([$deptId]);
    return $stmt->fetch() ?: null;
}

function getAdminEmails(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT email FROM users WHERE role = 'admin'");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// ===========================================================
// SUBMISSION DETAILS
// ===========================================================

function getSubmissionDetails(PDO $pdo, int $submissionId): ?array
{
    $sql = "
        SELECT d.*,
               u.name AS teacher_name,
               u.id AS teacher_id,
               u.email AS teacher_email,
               d.category,
               d.document_type,
               d.department_id,
               dept.department_name
        FROM documents d
        LEFT JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        LEFT JOIN users u ON tr.teacher_id = u.id
        JOIN departments dept ON d.department_id = dept.id
        WHERE d.id = ?
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$submissionId]);
    return $stmt->fetch() ?: null;
}

// ===========================================================
// MISSING/EXPIRED REQUIREMENTS
// ===========================================================

function getMissingRequirements(PDO $pdo, int $departmentId, ?string $academicYear = null): array
{
    $params = [$departmentId];
    $sql = "SELECT dr.id, dr.category, dr.document_type
            FROM department_requirements dr
            WHERE dr.department_id = ? AND dr.mandatory = 1
            AND NOT EXISTS (
                SELECT 1 FROM documents d
                WHERE d.department_id = dr.department_id
                  AND d.category = dr.category
                  AND d.document_type = dr.document_type
                  AND d.status = 'approved_admin'
            )";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getExpiredDocuments(PDO $pdo, ?int $departmentId = null): array
{
    $deptFilter = $departmentId ? ' AND department_id = ?' : '';
    $params = [];
    if ($departmentId)
        $params[] = $departmentId;
    $stmt = $pdo->prepare("SELECT * FROM documents WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE() $deptFilter ORDER BY expiry_date DESC");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getDocumentsExpiringSoon(PDO $pdo, ?int $departmentId, int $days = 30): array
{
    $deptFilter = $departmentId ? ' AND department_id = ?' : '';
    $params = [$days];
    if ($departmentId)
        $params[] = $departmentId;
    $stmt = $pdo->prepare("SELECT * FROM documents WHERE expiry_date IS NOT NULL AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY) $deptFilter ORDER BY expiry_date ASC");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// ===========================================================
// DEPARTMENT PROGRESS STATS
// ===========================================================

function getDepartmentProgress(PDO $pdo, int $deptId): array
{
    // Total teachers
    $totalTeachers = (int) $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND department_id = ?")
        ->execute([$deptId]) ? $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND department_id = $deptId")->fetchColumn() : 0;

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND department_id = ?");
    $stmt->execute([$deptId]);
    $totalTeachers = (int) $stmt->fetchColumn();

    $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM department_requirements WHERE department_id = ?");
    $stmt2->execute([$deptId]);
    $totalRequirements = (int) $stmt2->fetchColumn();

    $stmt3 = $pdo->prepare("
        SELECT COUNT(*) FROM documents d
        WHERE d.department_id = ? AND d.status = 'approved_admin'
          AND d.version = (
              SELECT MAX(d2.version) 
              FROM documents d2 
              WHERE d2.department_id = d.department_id 
                AND d2.category = d.category 
                AND d2.document_type = d.document_type
          )
    ");
    $stmt3->execute([$deptId]);
    $approved = (int) $stmt3->fetchColumn();

    $stmt4 = $pdo->prepare("
        SELECT COUNT(*) FROM documents d
        WHERE d.department_id = ? AND d.status IN ('pending_program_head','pending_admin')
          AND d.version = (
              SELECT MAX(d2.version) 
              FROM documents d2 
              WHERE d2.department_id = d.department_id 
                AND d2.category = d.category 
                AND d2.document_type = d.document_type
          )
    ");
    $stmt4->execute([$deptId]);
    $pending = (int) $stmt4->fetchColumn();

    return [
        'teachers' => $totalTeachers,
        'requirements' => $totalRequirements,
        'approved' => $approved,
        'pending' => $pending,
    ];
}

// ===========================================================
// UPLOAD DIR SETUP
// ===========================================================

if (!is_dir(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
}
if (!is_writable(UPLOAD_PATH)) {
    // Silent warning, don't die – let pages handle error messaging
    error_log('[CHED] Upload directory is not writable: ' . UPLOAD_PATH);
}
if (!file_exists(UPLOAD_PATH . '.htaccess')) {
    @file_put_contents(UPLOAD_PATH . '.htaccess', "Options -Indexes\n");
}
$archivedPath = UPLOAD_PATH . 'archived' . DIRECTORY_SEPARATOR;
if (!is_dir($archivedPath)) {
    mkdir($archivedPath, 0755, true);
}

// ===========================================================
// AUTO-ARCHIVE EXPIRED DOCUMENTS
// ===========================================================

function autoArchiveDocuments(PDO $pdo): int
{
    $sql = "SELECT d.id, d.file_path, d.title, dept.department_name
            FROM documents d
            JOIN departments dept ON d.department_id = dept.id
            WHERE d.expiry_date IS NOT NULL
              AND d.expiry_date < CURDATE()
              AND d.archived = 0
              AND d.status = 'approved_admin'";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $expired = $stmt->fetchAll();
    $count = 0;
    foreach ($expired as $doc) {
        $oldPath = UPLOAD_PATH . $doc['file_path'];
        $deptFolder = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $doc['department_name']);
        $fullFolderPath = UPLOAD_PATH . 'archived' . DIRECTORY_SEPARATOR . $deptFolder;
        if (!is_dir($fullFolderPath)) {
            mkdir($fullFolderPath, 0755, true);
        }
        $filename = basename($doc['file_path']);
        $newRelativePath = 'archived/' . $deptFolder . '/' . $filename;
        $newFullPath = UPLOAD_PATH . str_replace('/', DIRECTORY_SEPARATOR, $newRelativePath);
        if (file_exists($oldPath)) {
            if (rename($oldPath, $newFullPath)) {
                $pdo->prepare("UPDATE documents SET file_path = ?, archived = 1 WHERE id = ?")->execute([$newRelativePath, $doc['id']]);
                $count++;
                logAudit($pdo, 'archive', "Archived: {$doc['title']} ({$doc['department_name']})", 'document', $doc['id']);
            }
        } else {
            $pdo->prepare("UPDATE documents SET archived = 1 WHERE id = ?")->execute([$doc['id']]);
            $count++;
        }
    }
    return $count;
}

// ===========================================================
// ⚠️ IMPORTANT: Auto-archive removed from page loads for performance
// To run maintenance, use a cron job or manual script:
//   maintenance.php (calls autoArchiveDocuments and autoExpireRequirements)
// ===========================================================
// The following line was removed to prevent slowdowns on every admin page load:
// if (isAdmin()) { autoArchiveDocuments($pdo); }

// ===========================================================
// MISSING FILE CLEANUP
// ===========================================================

function cleanupMissingFiles(PDO $pdo): array
{
    $results = [
        'documents_deleted' => 0,
        'ph_documents_deleted' => 0,
        'errors' => []
    ];

    // Helper function to check if file exists
    $fileExists = function(?string $filePath): bool {
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    };

    // Cleanup documents table
    try {
        $stmt = $pdo->query("SELECT id, file_path, title FROM documents WHERE file_path IS NOT NULL");
        $docs = $stmt->fetchAll();
        
        foreach ($docs as $doc) {
            if (!$fileExists($doc['file_path'])) {
                try {
                    $pdo->prepare("DELETE FROM documents WHERE id = ?")->execute([$doc['id']]);
                    $results['documents_deleted']++;
                    logAudit($pdo, 'cleanup_missing_file', 
                        "Deleted document with missing file: {$doc['title']} (file_path: {$doc['file_path']})", 
                        'documents', $doc['id']);
                } catch (Exception $e) {
                    $results['errors'][] = "Failed to delete document #{$doc['id']}: " . $e->getMessage();
                }
            }
        }
    } catch (Exception $e) {
        $results['errors'][] = "Error querying documents: " . $e->getMessage();
    }

    // Cleanup ph_documents table
    try {
        $stmt = $pdo->query("SELECT id, file_path, title FROM ph_documents WHERE file_path IS NOT NULL");
        $docs = $stmt->fetchAll();
        
        foreach ($docs as $doc) {
            if (!$fileExists($doc['file_path'])) {
                try {
                    // Also delete any ph_repository entries referencing this ph_document
                    $pdo->prepare("DELETE FROM ph_repository WHERE ph_document_id = ?")->execute([$doc['id']]);
                    
                    $pdo->prepare("DELETE FROM ph_documents WHERE id = ?")->execute([$doc['id']]);
                    $results['ph_documents_deleted']++;
                    logAudit($pdo, 'cleanup_missing_file', 
                        "Deleted ph_document with missing file: {$doc['title']} (file_path: {$doc['file_path']})", 
                        'ph_documents', $doc['id']);
                } catch (Exception $e) {
                    $results['errors'][] = "Failed to delete ph_document #{$doc['id']}: " . $e->getMessage();
                }
            }
        }
    } catch (Exception $e) {
        $results['errors'][] = "Error querying ph_documents: " . $e->getMessage();
    }

    // Cleanup orphaned ph_repository entries (where the referenced ph_document no longer exists)
    try {
        $deletedRepo = $pdo->exec("DELETE FROM ph_repository WHERE ph_document_id IS NOT NULL AND ph_document_id NOT IN (SELECT id FROM ph_documents)");
        if ($deletedRepo > 0) {
            logAudit($pdo, 'cleanup_orphaned', "Deleted $deletedRepo orphaned ph_repository entries", 'ph_repository', 0);
        }
    } catch (Exception $e) {
        $results['errors'][] = "Error cleaning ph_repository: " . $e->getMessage();
    }

    return $results;
}

function filterOutMissingFiles(array $items, string $tableType = 'documents'): array
{
    $fileExists = function(?string $filePath): bool {
        if (empty($filePath)) {
            return false;
        }
        $fullPath = UPLOAD_PATH . $filePath;
        return file_exists($fullPath) && is_file($fullPath);
    };

    $filePathField = ($tableType === 'ph_documents') ? 'file_path' : 'file_path';
    
    return array_filter($items, function($item) use ($fileExists, $filePathField) {
        return $fileExists($item[$filePathField] ?? null);
    });
}
?>