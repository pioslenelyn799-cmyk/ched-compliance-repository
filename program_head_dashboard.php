<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

// Define CSRF token BEFORE it's used in HTML forms
$csrfToken = getCsrfToken();

// ============================================================================
// AJAX HANDLERS (Mark notifications as seen)
// ============================================================================
// Skip AJAX handler if it's a POST form submission (resubmit)
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');

    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'department') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }

    $phId = (int) $_SESSION['user_id'];

    switch ($_POST['action'] ?? '') {
        case 'mark_pending_review':
            $stmt = $pdo->prepare("UPDATE users SET last_seen_pending_review = NOW() WHERE id = ?");
            $stmt->execute([$phId]);
            echo json_encode(['success' => true]);
            break;
        case 'mark_requirements':
            $stmt = $pdo->prepare("UPDATE users SET last_seen_requirements = NOW() WHERE id = ?");
            $stmt->execute([$phId]);
            echo json_encode(['success' => true]);
            break;
        case 'mark_rejected_direct':
            $_SESSION['last_seen_rejected_direct'] = date('Y-m-d H:i:s');
            echo json_encode(['success' => true]);
            break;
        case 'mark_teacher_pending':
            $_SESSION['last_seen_teacher_pending'] = date('Y-m-d H:i:s');
            echo json_encode(['success' => true]);
            break;
        case 'mark_unassigned_requirements':
            $_SESSION['last_seen_unassigned_requirements'] = date('Y-m-d H:i:s');
            echo json_encode(['success' => true]);
            break;
        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    exit;
}

// ============================================================================
// HANDLE RESUBMISSION OF REJECTED DIRECT UPLOADS
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'resubmit_document') {
    // Debug: log all POST data
    error_log("RESUBMIT DEBUG - POST data: " . print_r($_POST, true));
    error_log("RESUBMIT DEBUG - FILES data: " . print_r($_FILES, true));

    // Only program heads can resubmit
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'department') {
        $_SESSION['error'] = 'Unauthorized access.';
        header('Location: program_head_dashboard.php');
        exit;
    }

    // CSRF validation
    requireCsrfToken();

    $phId = (int) $_SESSION['user_id'];
    $deptId = (int) $_SESSION['department_id'];
    $docId = isset($_POST['doc_id']) ? (int) $_POST['doc_id'] : 0;
    $docType = $_POST['doc_type'] ?? 'document';

    error_log("RESUBMIT DEBUG - parsed: docId=$docId, phId=$phId, deptId=$deptId, docType=$docType");

    // Validate input
    $title = trim($_POST['resubmit_title'] ?? '');
    $description = trim($_POST['resubmit_description'] ?? '');

    if (empty($title) || empty($_FILES['resubmit_file']['name'])) {
        $_SESSION['error'] = 'Title and file are required.';
        header('Location: program_head_dashboard.php');
        exit;
    }

    // Handle file upload - use consistent paths and validation from config
    $uploadDir = UPLOAD_PATH . 'ph_direct' . DIRECTORY_SEPARATOR;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $file = $_FILES['resubmit_file'];

    // Validate file type using config constants
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        $_SESSION['error'] = 'Invalid file type. Allowed: ' . ALLOWED_EXTENSIONS_LABEL;
        header('Location: program_head_dashboard.php');
        exit;
    }

    if ($file['size'] > MAX_FILE_SIZE) {
        $_SESSION['error'] = 'File size must not exceed 100MB.';
        header('Location: program_head_dashboard.php');
        exit;
    }

    // Generate unique filename
    $newFilename = $phId . '_resubmit_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filePath = 'ph_direct/' . $newFilename;
    $fullPath = $uploadDir . $newFilename;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        $_SESSION['error'] = 'Failed to upload file.';
        header('Location: program_head_dashboard.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        if ($docType === 'document') {
            // Get the current rejected document to copy its properties
            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ? AND uploaded_by = ? AND status = 'rejected_admin'");
            $stmt->execute([$docId, $phId]);
            $originalDoc = $stmt->fetch();

            error_log("RESUBMIT DEBUG - Query executed, originalDoc: " . ($originalDoc ? print_r($originalDoc, true) : 'NULL'));

            if (!$originalDoc) {
                // Log for debugging
                error_log("Resubmit failed: docId=$docId, phId=$phId, docType=$docType");
                throw new Exception('Document not found or not authorized. Please ensure the document was rejected by Admin.');
            }

            // Determine new version
            $newVersion = $originalDoc['version'] + 1;

            // Always auto-forward to admin for resubmitted documents (direct uploads from PH)
            $status = 'pending_admin';

            // Insert new version with appropriate status
            $insertStmt = $pdo->prepare("
                INSERT INTO documents (
                    title, description, filename, file_path, version, status,
                    uploaded_by, department_id, document_type, category,
                    upload_date, teacher_requirement_id, program_head_comment,
                    admin_comment, reviewed_by_program_head, reviewed_at_program_head,
                    reviewed_by_admin, reviewed_at_admin, archived
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $insertStmt->execute([
                $title,
                $description,
                $file['name'],
                $filePath,
                $newVersion,
                $status,
                $phId,
                $deptId,
                $originalDoc['document_type'],
                $originalDoc['category'],
                $originalDoc['teacher_requirement_id'],
                $originalDoc['program_head_comment'],
                null, // Clear admin comment for resubmission
                $originalDoc['reviewed_by_program_head'],
                $originalDoc['reviewed_at_program_head'],
                null, // Clear admin review info
                null,
                0 // archived - new documents are not archived
            ]);

            $newDocId = $pdo->lastInsertId();

            // Update the original document to mark it as superseded
            $updateStmt = $pdo->prepare("UPDATE documents SET archived = 1 WHERE id = ?");
            $updateStmt->execute([$docId]);

            // Log the resubmission
            logAudit($pdo, 'resubmit_document', "Resubmitted document: $title (v$newVersion)", 'documents', $newDocId);

            // Notify admin since resubmitted documents always go to admin
            $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
            foreach ($admins as $admin) {
                createNotification(
                    $pdo,
                    $admin['id'],
                    'Document Resubmitted by Program Head',
                    "PH resubmitted a rejected document: \"$title\" (v$newVersion) for your review.",
                    'info',
                    $newDocId
                );
            }
        }

        $pdo->commit();

        $_SESSION['msg'] = 'Document resubmitted successfully! The document has been forwarded to Admin for review.';
        header('Location: program_head_dashboard.php');
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        // Clean up uploaded file if database operation failed
        if (isset($fullPath) && file_exists($fullPath)) {
            unlink($fullPath);
        }
        $_SESSION['error'] = 'Failed to resubmit document: ' . $e->getMessage();
        header('Location: program_head_dashboard.php');
        exit;
    }
}

// ============================================================================
// DATA QUERIES (optimized & strictly filtered)
// ============================================================================

$deptId = (int) $_SESSION['department_id'];
$phId = (int) $_SESSION['user_id'];

// --- Notification timestamps for this program head (stored in session) ---
if (!isset($_SESSION['last_seen_pending_review'])) {
    $_SESSION['last_seen_pending_review'] = date('Y-m-d H:i:s');
}
if (!isset($_SESSION['last_seen_requirements'])) {
    $_SESSION['last_seen_requirements'] = date('Y-m-d H:i:s');
}

$lastSeenPending = $_SESSION['last_seen_pending_review'];
$lastSeenRequirements = $_SESSION['last_seen_requirements'];

// --- Count new pending submissions (unseen by program head) ---
$newPendingCount = 0;

$sql = "
    SELECT COUNT(*) 
    FROM documents d
    JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    JOIN department_requirements dr ON tr.requirement_id = dr.id
    WHERE dr.department_id = ? 
      AND d.status = 'pending_program_head'
";
$params = [$deptId];
if ($lastSeenPending) {
    $sql .= " AND d.upload_date > ?";
    $params[] = $lastSeenPending;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$newPendingCount += (int) $stmt->fetchColumn();

$sql = "
    SELECT COUNT(*) 
    FROM ph_documents pd
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    WHERE phr.department_id = ? 
      AND pd.status = 'pending_program_head'
";
$params = [$deptId];
if ($lastSeenPending) {
    $sql .= " AND pd.upload_date > ?";
    $params[] = $lastSeenPending;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$newPendingCount += (int) $stmt->fetchColumn();

// --- Count new admin-assigned requirements (unseen by program head) ---
$newRequirementsCount = 0;
$sql = "SELECT COUNT(*) FROM department_requirements WHERE department_id = ?";
$params = [$deptId];
if ($lastSeenRequirements) {
    $sql .= " AND created_at > ?";
    $params[] = $lastSeenRequirements;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$newRequirementsCount = (int) $stmt->fetchColumn();

// ============================================================================
// EXISTING COUNTS (unchanged, keep for other parts of the dashboard)
// ============================================================================

// Teacher Count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND department_id = ?");
$stmt->execute([$deptId]);
$teacherCount = (int) $stmt->fetchColumn();

// Pending Review Count – all pending (used for stats display, not badge)
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM documents d
    JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    JOIN department_requirements dr ON tr.requirement_id = dr.id
    WHERE dr.department_id = ? AND d.status = 'pending_program_head'
");
$stmt->execute([$deptId]);
$pendingReviewCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM ph_documents pd
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    WHERE phr.department_id = ? AND pd.status = 'pending_program_head'
");
$stmt->execute([$deptId]);
$pendingReviewCount += (int) $stmt->fetchColumn();

// Forwarded to Admin Count
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM documents d
    JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    JOIN department_requirements dr ON tr.requirement_id = dr.id
    WHERE dr.department_id = ? AND d.status = 'pending_admin'
");
$stmt->execute([$deptId]);
$forwardedCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM ph_documents pd
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    WHERE phr.department_id = ? AND pd.status = 'pending_admin'
");
$stmt->execute([$deptId]);
$forwardedCount += (int) $stmt->fetchColumn();

// Approved Count
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM documents d
    JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    JOIN department_requirements dr ON tr.requirement_id = dr.id
    WHERE dr.department_id = ? AND d.status = 'approved_admin'
");
$stmt->execute([$deptId]);
$approvedCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM ph_documents pd
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    WHERE phr.department_id = ? AND pd.status IN ('approved_program_head', 'approved_admin')
");
$stmt->execute([$deptId]);
$approvedCount += (int) $stmt->fetchColumn();

// Total Requirements – Admin-assigned only
$stmt = $pdo->prepare("SELECT COUNT(*) FROM department_requirements WHERE department_id = ?");
$stmt->execute([$deptId]);
$totalReqs = (int) $stmt->fetchColumn();

// Rejected Admin-Assigned Requirements (for warning notification)
// Only show requirements where the LATEST document version is rejected
$stmt = $pdo->prepare("
    SELECT dr.id, dr.category, dr.document_type, d.admin_comment, d.reviewed_at_admin, d.id as doc_id, d.file_path
    FROM documents d
    JOIN department_requirements dr ON d.category = dr.category AND d.document_type = dr.document_type
    WHERE dr.department_id = ?
      AND d.department_id = ?
      AND d.archived = 0
      AND d.status = 'rejected_admin'
      AND NOT EXISTS (
          SELECT 1 FROM documents d2
          WHERE d2.category = d.category
            AND d2.document_type = d.document_type
            AND d2.department_id = d.department_id
            AND d2.archived = 0
            AND d2.version > d.version
      )
    ORDER BY d.reviewed_at_admin DESC
");
$stmt->execute([$deptId, $deptId]);
$rejectedRequirements = $stmt->fetchAll();

// Filter out documents with missing files
$rejectedRequirements = array_values(array_filter($rejectedRequirements, function ($doc) {
    $filePath = $doc['file_path'] ?? null;
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

// Teacher Progress
$allTeacherProgress = getAllTeacherProgressForProgramHead($pdo, $phId, $deptId);
$teachers = [];
foreach ($allTeacherProgress as $teacherId => $teacherData) {
    $teachers[] = $teacherData;
}

// ============================================================================
// OTHER QUICK ACTION BADGES (unchanged)
// ============================================================================

// Rejected direct uploads count - check if user has seen it recently
$rejectedDirectCount = 0;
if (!isset($_SESSION['last_seen_rejected_direct'])) {
    $stmt = $pdo->prepare("
        SELECT d.id FROM documents d
        WHERE d.uploaded_by = ? AND d.status = 'rejected_admin'
    ");
    $stmt->execute([$phId]);
    $rejectedDirectCount = $stmt->rowCount();
}

// Unassigned requirements count - check if user has seen it recently
$unassignedRequirementsCount = 0;
if (!isset($_SESSION['last_seen_unassigned_requirements'])) {
    $stmt = $pdo->prepare("
        SELECT dr.id 
        FROM department_requirements dr
        LEFT JOIN teacher_requirements tr ON dr.id = tr.requirement_id
        LEFT JOIN documents d ON d.department_id = dr.department_id AND d.category = dr.category AND d.document_type = dr.document_type
        WHERE dr.department_id = ? 
          AND tr.id IS NULL 
          AND d.id IS NULL
    ");
    $stmt->execute([$deptId]);
    $unassignedAdminCount = $stmt->rowCount();

    $stmt = $pdo->prepare("
        SELECT phr.id 
        FROM ph_requirements phr
        LEFT JOIN teacher_ph_requirements tpr ON phr.id = tpr.ph_requirement_id
        LEFT JOIN ph_documents pd ON pd.teacher_ph_requirement_id = tpr.id
        WHERE phr.department_id = ? 
          AND tpr.id IS NULL 
          AND pd.id IS NULL
    ");
    $stmt->execute([$deptId]);
    $unassignedPhCount = $stmt->rowCount();
    $unassignedRequirementsCount = $unassignedAdminCount + $unassignedPhCount;
}

// Teacher submissions pending review - check if user has seen it recently
$teacherPendingReviewCount = 0;
if (!isset($_SESSION['last_seen_teacher_pending'])) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM documents d
        JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
        JOIN department_requirements dr ON tr.requirement_id = dr.id
        WHERE dr.department_id = ? AND d.status = 'pending_program_head'
    ");
    $stmt->execute([$deptId]);
    $teacherPendingReviewCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM ph_documents pd
        JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
        JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
        WHERE phr.department_id = ? AND pd.status = 'pending_program_head'
    ");
    $stmt->execute([$deptId]);
    $teacherPendingReviewCount += (int) $stmt->fetchColumn();
}

// ============================================================================
// EXISTING QUERIES FOR DISPLAY TABLES (unchanged)
// ============================================================================

$requirements = $pdo->prepare("
    SELECT dr.id, dr.category, dr.document_type, dr.mandatory, dr.expiration_date,
           CASE 
               WHEN dr.expiration_date IS NOT NULL AND dr.expiration_date < CURDATE() 
               THEN 1 
               ELSE 0 
           END as is_expired
    FROM department_requirements dr
    WHERE dr.department_id = ?
    ORDER BY dr.category, dr.document_type
");
$requirements->execute([$deptId]);
$requirements = $requirements->fetchAll();

$phRequirements = $pdo->prepare("
    SELECT pr.*, pr.deadline,
           CASE WHEN pr.deadline IS NOT NULL AND pr.deadline < CURDATE() THEN 1 ELSE 0 END as is_expired
    FROM ph_requirements pr
    WHERE pr.created_by = ? AND pr.department_id = ?
    ORDER BY pr.created_at DESC
");
$phRequirements->execute([$phId, $deptId]);
$phRequirements = $phRequirements->fetchAll();

$stmt = $pdo->prepare("
    SELECT d.id, d.title, d.filename, d.description, d.upload_date, d.version, d.file_path, 
           d.admin_comment, d.reviewed_at_admin, d.uploaded_by, ad.name as reviewed_by_name,
           'document' AS doc_source
    FROM documents d
    LEFT JOIN users ad ON d.reviewed_by_admin = ad.id
    WHERE d.uploaded_by = ? 
      AND d.department_id = ?
      AND d.status = 'rejected_admin'
      AND d.document_type = 'Direct Upload'
      AND d.archived = 0
    ORDER BY d.reviewed_at_admin DESC
");
$stmt->execute([$phId, $deptId]);
$rejectedDirectUploads = $stmt->fetchAll();

// Filter out documents with missing files
$rejectedDirectUploads = array_values(array_filter($rejectedDirectUploads, function ($doc) {
    $filePath = $doc['file_path'] ?? null;
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

$flashMsg = $_GET['msg'] ?? '';
$flashError = $_GET['error'] ?? '';

$pageTitle = 'Program head Dashboard';

// Determine base upload URL for file viewing
$uploadBaseUrl = defined('UPLOAD_URL') ? rtrim(UPLOAD_URL, '/') . '/' : 'uploads/';

// SVG Icon Helper
function render_dashboard_icon(string $name): string {
    $icons = [
        'users' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'clock' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'upload' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>',
        'check' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
        'clipboard' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M9 14h.01"/><path d="M12 14h.01"/><path d="M9 17h.01"/><path d="M12 17h.01"/></svg>',
        'alert' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
        'teacher' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'folder' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/></svg>',
        'link' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
        'check-circle' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        'x-circle' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>',
        'eye' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
        'refresh' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>',
        'building' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="16" height="20" x="4" y="2" rx="2" ry="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/></svg>',
        'pin' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" x2="12" y1="17" y2="22"/><path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h1a2 2 0 0 0 0-4H8a2 2 0 0 0 0 4h1v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24Z"/></svg>',
        'arrow-right' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" x2="19" y1="12" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>',
        'plus' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>',
        'file' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
    ];
    return $icons[$name] ?? '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1"/></svg>';
}

// ============================================================================
// ENHANCED UI/UX STYLES (Modern, Clean, Responsive)
// ============================================================================
ob_start();
?>
<style>
    /* --------------------------------------------
       GLOBAL & VARIABLES
    -------------------------------------------- */
    @import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap');

    :root {
        --primary: #4f46e5;
        --primary-dark: #4338ca;
        --primary-light: #eef2ff;
        --success: #10b981;
        --success-light: #d1fae5;
        --warning: #f59e0b;
        --warning-light: #fef3c7;
        --danger: #ef4444;
        --danger-light: #fee2e2;
        --info: #3b82f6;
        --info-light: #dbeafe;
        --gray-50: #f9fafb;
        --gray-100: #f3f4f6;
        --gray-200: #e5e7eb;
        --gray-300: #d1d5db;
        --gray-400: #9ca3af;
        --gray-500: #6b7280;
        --gray-600: #4b5563;
        --gray-700: #374151;
        --gray-800: #1f2937;
        --gray-900: #111827;
        --white: #ffffff;
        --border: #e5e7eb;
        --shadow-xs: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-sm: 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
        --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --radius-xl: 1.5rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    body {
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        font-family: 'Inter', sans-serif;
        color: var(--gray-800);
        font-size: 0.9375rem;
        line-height: 1.5;
        margin: 0;
        padding: 0;
    }

    /* Dashboard Container */
    .dashboard-container {
        max-width: 1440px;
        margin: 0 auto;
        padding: 0.05rem;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .dashboard-section {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    /* Section Headers (implicit) */
    .dashboard-section {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    /* --------------------------------------------
       STATS GRID (KPI Cards)
    -------------------------------------------- */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 0.75rem;
    }

    .stat-card {
        background: var(--white);
        border-radius: 12px;
        padding: 1rem 0.75rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        transition: all 0.2s ease;
        border: 1px solid #e5e7eb;
        position: relative;
        overflow: hidden;
    }

    .stat-card::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--stat-color, var(--primary));
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        border-color: var(--stat-color);
        cursor: pointer;
    }

    .stat-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
        background: var(--stat-bg, #f3f4f6);
        color: var(--stat-color, #3b82f6);
    }

    .stat-icon svg {
        width: 20px;
        height: 20px;
    }

    .stat-card:hover .stat-icon {
        transform: scale(1.05);
    }

    .stat-info h3 {
        font-size: 1.5rem;
        font-weight: 700;
        color: #1f2937;
        line-height: 1;
        margin: 0 0 0.25rem 0;
    }

    .stat-info p {
        font-size: 0.75rem;
        font-weight: 500;
        color: #6b7280;
        margin: 0;
        line-height: 1.2;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .stat-card.department { --stat-color: #3b82f6; --stat-bg: #dbeafe; }
    .stat-card.teacher { --stat-color: #8b5cf6; --stat-bg: #ede9fe; }
    .stat-card.pending { --stat-color: #f59e0b; --stat-bg: #fef3c7; }
    .stat-card.approved { --stat-color: #10b981; --stat-bg: #d1fae5; }
    .stat-card.rejected { --stat-color: #ef4444; --stat-bg: #fee2e2; }
    .stat-card.submitted { --stat-color: #06b6d4; --stat-bg: #cffafe; }

    /* --------------------------------------------
       QUICK ACTIONS (Gradient Cards)
    -------------------------------------------- */ 
 .quick-actions-grid {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

.action-card {
    background: var(--white, #ffffff);
    border-radius: 2rem;
    padding: 0.5rem 1.25rem;
    color: var(--gray-800, #1e293b);
    text-decoration: none;
    transition: all 0.2s ease;
    display: inline-flex;
    flex-direction: row;
    align-items: center;
    gap: 0.5rem;
    border: 1px solid var(--border, #e2e8f0);
    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    cursor: pointer;
    white-space: nowrap;
}

/* optional: if you have icons inside .action-icon, keep them inline */
.action-card .action-icon {
    display: inline-flex;
    align-items: center;
}

.action-card .action-icon svg {
    width: 1.25rem;
    height: 1.25rem;
    display: block;
}

.action-card .action-title {
    font-weight: 600;
    font-size: 0.875rem;
    color: var(--gray-800, #0f172a);
}

.action-card .action-desc {
    display: none;   /* hides the small description text to match the compact list */
}

.action-card .action-arrow {
    display: inline-block;
    margin-left: 0.25rem;
    font-size: 0.875rem;
    transition: transform 0.15s;
    color: var(--gray-500, #64748b);
}

.action-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 12px -6px rgba(0,0,0,0.1);
    border-color: var(--primary, #3b82f6);
}

.action-card:hover .action-arrow {
    transform: translateX(3px);
}

/* preserve your custom background styles (now applied to inline cards) */
.action-card[data-action="pending-review"] {
    background: linear-gradient(180deg, #fffbeb 0%, #fef3c7 100%);
    border-top: 1px solid var(--warning, #334cd7);
}
.action-card[data-action="rejected-direct"] {
    background: linear-gradient(180deg, #ecfdf5 0%, #d1fae5 100%);
    border-top: 1px solid var(--success, #10b981);
}
.action-card[data-action="my-requirements"] {
    background: linear-gradient(180deg, #eff6ff 0%, #dbeafe 100%);
    border-top: 1px solid var(--info, #3b82f6);
}
.action-card[data-action="teacher-pending"] {
    background: linear-gradient(180deg, #f5f3ff 0%, #ede9fe 100%);
    border-top: 1px solid #8b5cf6;
}
.action-card[data-action="unassigned-requirements"] {
    background: linear-gradient(180deg, #f8fafc 0%, #e2e8f0 100%);
    border-top: 1px solid var(--gray-600, #64748b);
}

    .notification-badge {
        position: absolute;
        top: 0.375rem;
        right: 0.375rem;
        background: var(--danger);
        color: white;
        border-radius: 9999px;
        padding: 0.15rem 0.5rem;
        font-size: 0.625rem;
        font-weight: 700;
        min-width: 1.125rem;
        text-align: center;
        box-shadow: var(--shadow-sm);
        animation: pulse 1.5s infinite;
    }

    @keyframes pulse {
        0% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.05); opacity: 0.9; }
        100% { transform: scale(1); opacity: 1; }
    }

    /* --------------------------------------------
       CARDS (Containers for Tables)
    -------------------------------------------- */
    .card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 2px solid var(--border);
        overflow: hidden;
        transition: var(--transition);
        box-shadow: var(--shadow-xs);
    }

    
    .card:hover {
        box-shadow: var(--shadow-md);
    }

    .card-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        background: var(--white);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .card-header h3 {
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .card-content {
        padding: 1.0rem;
    }

    .card-content.no-padding {
        padding: 0;
    }

    /* --------------------------------------------
       TABLES (Clean, readable)
    -------------------------------------------- */
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        border-radius: var(--radius-lg);
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .data-table th {
        text-align: left;
        padding: 1rem 1.25rem;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--gray-500);
        background: var(--gray-50);
        border-bottom: 1px solid var(--border);
    }

    .data-table td {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--gray-100);
        vertical-align: middle;
        color: var(--gray-700);
    }

    .data-table tr:last-child td {
        border-bottom: none;
    }

    .data-table tr:hover td {
        background: var(--gray-50);
    }

    /* Badges */
    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.25;
    }

    .badge-success {
        background: var(--success-light);
        color: #0b6b4c;
    }

    .badge-warning {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-danger {
        background: var(--danger-light);
        color: #b91c1c;
    }

    .badge-info {
        background: var(--info-light);
        color: #1e40af;
    }

    .badge-neutral {
        background: var(--gray-100);
        color: var(--gray-600);
    }

    /* Progress Bar */
    .progress-bar {
        background: var(--gray-100);
        border-radius: 9999px;
        height: 8px;
        overflow: hidden;
    }

    .progress-fill {
        height: 100%;
        border-radius: 9999px;
        transition: width 0.3s ease;
    }

    .progress-fill.green {
        background: var(--success);
    }

    .progress-fill.yellow {
        background: var(--warning);
    }

    .progress-fill.red {
        background: var(--danger);
    }

    /* --------------------------------------------
       BUTTONS (Modern, consistent)
    -------------------------------------------- */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.625rem 1.25rem;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: var(--transition);
        border: 1px solid transparent;
        text-decoration: none;
        line-height: 1.5;
        white-space: nowrap;
    }

    .btn-sm {
        padding: 0.5rem 1rem;
        font-size: 0.8125rem;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }
    .btn-primary:hover {
        background: var(--primary-dark);
        transform: translateY(-1px);
        box-shadow: var(--shadow-sm);
    }

    .btn-secondary {
        background: var(--gray-100);
        color: var(--gray-700);
        border-color: var(--gray-200);
    }
    .btn-secondary:hover {
        background: var(--gray-200);
    }

    .btn-success {
        background: var(--success);
        color: white;
    }
    .btn-success:hover {
        background: #0e9f6e;
        transform: translateY(-1px);
    }

    .btn-danger {
        background: var(--danger);
        color: white;
    }
    .btn-danger:hover {
        background: #dc2626;
        transform: translateY(-1px);
    }

    .btn-outline {
        background: transparent;
        border-color: var(--gray-300);
        color: var(--gray-700);
    }
    .btn-outline:hover {
        border-color: var(--primary);
        color: var(--primary);
        background: var(--primary-light);
    }

    .btn-warning {
        background: var(--warning);
        color: white;
    }
    .btn-warning:hover {
        background: #d97706;
        transform: translateY(-1px);
    }

    .btn-secondary {
        background: var(--gray-100);
        color: var(--gray-700);
        border-color: var(--gray-200);
    }
    .btn-secondary:hover {
        background: var(--gray-200);
    }

    .btn-success {
        background: var(--success);
        color: white;
    }
    .btn-success:hover {
        background: #0e9f6e;
        transform: translateY(-1px);
    }

    .btn-danger {
        background: var(--danger);
        color: white;
    }
    .btn-danger:hover {
        background: #dc2626;
        transform: translateY(-1px);
    }

    .btn-outline {
        background: transparent;
        border-color: var(--gray-300);
        color: var(--gray-700);
    }
    .btn-outline:hover {
        border-color: var(--primary);
        color: var(--primary);
        background: var(--primary-light);
    }

    .btn-warning {
        background: var(--warning);
        color: white;
    }
    .btn-warning:hover {
        background: #d97706;
        transform: translateY(-1px);
    }

    /* --------------------------------------------
       FORMS & INPUTS
    -------------------------------------------- */
    .form-group {
        margin-bottom: 1.25rem;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .form-control {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        font-family: inherit;
        font-size: 0.9375rem;
        transition: var(--transition);
        background: var(--white);
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px var(--primary-light);
    }

    textarea.form-control {
        resize: vertical;
    }

    /* --------------------------------------------
       MODALS (Smooth overlay)
    -------------------------------------------- */
    .modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2000;
        background: rgba(0, 0, 0, 0.5);
        backdrop-filter: blur(4px);
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }

    .modal.show {
        display: flex;
    }

    .modal-content {
        background: var(--white);
        border-radius: var(--radius-lg);
        width: 100%;
        max-width: 520px;
        box-shadow: var(--shadow-xl);
        animation: slideUp 0.2s ease;
    }

    @keyframes slideUp {
        from {
            transform: translateY(20px);
            opacity: 0;
        }
        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .modal-header h3 {
        margin: 0;
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--gray-900);
    }

    .modal-body {
        padding: 1.5rem;
    }

    .close-btn {
        background: none;
        border: none;
        font-size: 1.5rem;
        cursor: pointer;
        color: var(--gray-400);
        transition: var(--transition);
        line-height: 1;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 9999px;
    }

    .close-btn:hover {
        color: var(--gray-600);
        background: var(--gray-100);
    }

    /* --------------------------------------------
       FLASH MESSAGES (Toast style)
    -------------------------------------------- */
    .alert {
        padding: 1rem 1.25rem;
        border-radius: var(--radius-md);
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.9375rem;
        border-left: 5px solid;
        margin-bottom: 0;
        animation: slideInRight 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    @keyframes slideInRight {
        from {
            transform: translateX(20px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }

    .alert-success {
        background: var(--success-light);
        color: #0b6b4c;
        border-left-color: var(--success);
    }

    .alert-danger {
        background: var(--danger-light);
        color: #b91c1c;
        border-left-color: var(--danger);
    }

    /* --------------------------------------------
       EMPTY STATES
    -------------------------------------------- */
    .empty-state {
        text-align: center;
        padding: 3rem 1.5rem;
        color: var(--gray-500);
    }

    .empty-state-icon {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    /* --------------------------------------------
       UTILITIES
    -------------------------------------------- */
    .flex {
        display: flex;
    }
    .items-center {
        align-items: center;
    }
    .gap-2 {
        gap: 0.5rem;
    }
    .justify-end {
        justify-content: flex-end;
    }
    .font-medium {
        font-weight: 500;
    }
    .text-sm {
        font-size: 0.875rem;
    }
    .text-gray-500 {
        color: var(--gray-500);
    }
    .text-danger {
        color: var(--danger);
    }
    .mt-2 {
        margin-top: 0.5rem;
    }
    .mb-4 {
        margin-bottom: 1rem;
    }
    .bg-red-50 {
        background-color: #fef2f2;
    }

    /* --------------------------------------------
       RESPONSIVE BREAKPOINTS
    -------------------------------------------- */
    @media (max-width: 1200px) {
        .quick-actions-grid {
            grid-template-columns: repeat(3, 1fr);
        }
    }

@media (max-width: 768px) {
        .dashboard-container {
            padding: 1rem;
            gap: 1rem;
        }
        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
        }
        .stat-card {
            padding: 1rem;
        }
        .stat-card h3 {
            font-size: 1.5rem;
        }
        .stat-icon {
            width: 48px;
            height: 48px;
            font-size: 1.5rem;
        }
        .quick-actions-grid {
            grid-template-columns: repeat(2, 1fr);
            gap: 0.5rem;
        }
        .quick-action-card {
            padding: 1rem;
        }
        .quick-action-card h4 {
            font-size: 0.9rem;
        }
    }

@media (max-width: 480px) {
        .stats-grid {
            grid-template-columns: 1fr;
        }
        .quick-actions-grid {
            grid-template-columns: 1fr;
        }
.data-table th, .data-table td {
            padding: 0.75rem 1rem;
        }
    }

    /* Rejection reason highlight */
    .rejection-reason {
        background: var(--danger-light);
        padding: 0.5rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
    }
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<main class="dashboard-container">
    <!-- Flash Messages -->
    <?php if ($flashMsg): ?>
        <div class="alert alert-success">
            <?= render_dashboard_icon('check-circle') ?> <?= htmlspecialchars($flashMsg) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger">
            <?= render_dashboard_icon('x-circle') ?> <?= htmlspecialchars($flashError) ?>
        </div>
    <?php endif; ?>

    <!-- Stats Overview (KPI Cards) -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background: #ede9fe; color: #8b5cf6;"><?= render_dashboard_icon('users') ?></div>
            <div class="stat-info">
                <h3><?= $teacherCount ?></h3>
                <p>Total Teachers</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #fef3c7; color: #f59e0b;"><?= render_dashboard_icon('clock') ?></div>
            <div class="stat-info">
                <h3><?= $pendingReviewCount ?></h3>
                <p>Pending Review</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #cffafe; color: #06b6d4;"><?= render_dashboard_icon('upload') ?></div>
            <div class="stat-info">
                <h3><?= $forwardedCount ?></h3>
                <p>Forwarded to Admin</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #d1fae5; color: #10b981;"><?= render_dashboard_icon('check') ?></div>
            <div class="stat-info">
                <h3><?= $approvedCount ?></h3>
                <p>Approved</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #dbeafe; color: #3b82f6;"><?= render_dashboard_icon('clipboard') ?></div>
            <div class="stat-info">
                <h3><?= $totalReqs ?></h3>
                <p>Total Requirements</p>
            </div>
        </div>
    </div>

    <!-- Rejected Requirements (Admin-assigned) -->
    <?php if (!empty($rejectedRequirements)): ?>
        <div class="card" style="border-left: 4px solid var(--danger);">
            <div class="card-header" style="background: linear-gradient(135deg, var(--danger-light) 0%, #fff5f5 100%);">
                <h3>
                    <?= render_dashboard_icon('alert') ?>
                    Rejected Requirements - Action Required
                    <span class="badge badge-danger" style="margin-left: 0.5rem;">
                        <?= count($rejectedRequirements) ?> Need Attention
                    </span>
                </h3>
                <a href="program_head_requirements.php" class="btn btn-sm btn-outline">Go to Requirements</a>
            </div>
            <div class="card-content no-padding">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Requirement</th>
                                <th>Rejected On</th>
                                <th>Rejection Reason</th>
                                <th style="text-align:right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rejectedRequirements as $req): ?>
                                <tr>
                                    <td>
                                        <div class="font-medium"><?= sanitize($req['category']) ?></div>
                                        <small class="text-gray-500"><?= sanitize($req['document_type']) ?></small>
                                    </td>
                                    <td>
                                        <?= !empty($req['reviewed_at_admin']) ? date('M j, Y', strtotime($req['reviewed_at_admin'])) : '—' ?>
                                        <br><small class="text-gray-500"><?= !empty($req['reviewed_at_admin']) ? date('g:i a', strtotime($req['reviewed_at_admin'])) : '' ?></small>
                                    </td>
                                    <td>
                                        <?php if (!empty($req['admin_comment'])): ?>
                                            <div class="rejection-reason">
                                                <small class="text-danger"><?= sanitize($req['admin_comment']) ?></small>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-gray-500">No reason provided</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right">
                                        <div class="flex justify-end gap-2">
                                            <button class="btn btn-sm btn-outline view-btn" 
                                                data-id="<?= $req['doc_id'] ?>"
                                                data-type="document" 
                                                data-file-path="<?= htmlspecialchars($req['file_path']) ?>"
                                                data-title="<?= htmlspecialchars($req['category'] . ' - ' . $req['document_type']) ?>">
                                                <?= render_dashboard_icon('eye') ?> View
                                            </button>
                                            <a href="program_head_requirements.php?reupload=<?= $req['id'] ?>" class="btn btn-sm btn-warning"><?= render_dashboard_icon('refresh') ?> Re-upload</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Rejected Direct Uploads -->
    <?php if (!empty($rejectedDirectUploads)): ?>
        <div class="card" style="border-left: 4px solid var(--danger);">
            <div class="card-header" style="background: linear-gradient(135deg, var(--danger-light) 0%, #fff5f5 100%);">
                <h3>
                    <?= render_dashboard_icon('alert') ?>
                    Rejected Direct Uploads
                    <span class="badge badge-danger" style="margin-left: 0.5rem;">
                        <?= count($rejectedDirectUploads) ?> Need Attention
                    </span>
                </h3>
                <span class="text-sm text-gray-500">Review rejection reason and resubmit</span>
            </div>
            <div class="card-content no-padding">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Document</th>
                                <th>Rejected On</th>
                                <th>Rejection Reason</th>
                                <th style="text-align:right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rejectedDirectUploads as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="font-medium"><?= sanitize($doc['title']) ?></div>
                                        <small class="text-gray-500">v<?= $doc['version'] ?> · <?= sanitize($doc['filename'] ?? 'No file') ?></small>
                                    </td>
                                    <td>
                                        <?= !empty($doc['reviewed_at_admin']) ? date('M j, Y', strtotime($doc['reviewed_at_admin'])) : '—' ?>
                                        <br><small class="text-gray-500"><?= !empty($doc['reviewed_at_admin']) ? date('g:i a', strtotime($doc['reviewed_at_admin'])) : '' ?></small>
                                    </td>
                                    <td>
                                        <?php if (!empty($doc['admin_comment'])): ?>
                                            <div class="rejection-reason">
                                                <small class="text-danger"><?= sanitize($doc['admin_comment']) ?></small>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-gray-500">No reason provided</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right">
                                        <div class="flex justify-end gap-2">
                                            <button class="btn btn-sm btn-outline view-btn"
                                                data-id="<?= $doc['id'] ?>"
                                                data-type="document"
                                                data-filename="<?= htmlspecialchars($doc['filename'] ?? '') ?>"
                                                data-title="<?= htmlspecialchars($doc['title']) ?>">
                                                <?= render_dashboard_icon('eye') ?> View
                                            </button>
                                            <button type="button" class="btn btn-sm btn-warning" onclick="openResubmitModal(<?= (int)$doc['id'] ?>, <?= htmlspecialchars(json_encode($doc['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>, 'document', <?= htmlspecialchars(json_encode($doc['admin_comment'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)">
                                                <?= render_dashboard_icon('refresh') ?> Resubmit
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Teacher Progress + Quick Actions -->
    <div class="grid" style="display:grid; grid-template-columns: 2fr 1fr; gap:1.5rem;">
        <!-- Teacher Progress Overview -->
        <div class="card">
            <div class="card-header">
                <h3><?= render_dashboard_icon('teacher') ?> Teacher Progress Overview</h3>
                <a href="program_head_teachers.php" class="btn btn-sm btn-outline">View All Teachers</a>
            </div>
            <div class="card-content no-padding">
                <?php if (empty($teachers)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon"><?= render_dashboard_icon('users') ?></div>
                        <p>No teachers found in your department.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr><th>Teacher</th><th>Status Summary</th><th>Completion</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers as $t):
                                    $p = $t['progress'];
                                    $pct = $p['percentage'];
                                    $fillClass = $pct >= 80 ? 'green' : ($pct >= 50 ? 'yellow' : 'red');
                                ?>
                                <tr>
                                    <td><div class="font-medium"><?= sanitize($t['name']) ?></div><div class="text-sm text-gray-500"><?= $t['email'] ?></div></td>
                                    <td><div class="flex gap-2 flex-wrap"><?php if ($p['approved'] > 0): ?><span class="badge badge-success"><?= render_dashboard_icon('check') ?> <?= $p['approved'] ?> Approved</span><?php endif; ?><?php if ($p['pending'] > 0): ?><span class="badge badge-warning"><?= render_dashboard_icon('clock') ?> <?= $p['pending'] ?> Pending</span><?php endif; ?><?php if ($p['rejected'] > 0): ?><span class="badge badge-danger"><?= render_dashboard_icon('x-circle') ?> <?= $p['rejected'] ?> Rejected</span><?php endif; ?></div></td>
                                    <td><div class="flex items-center gap-2"><div class="progress-bar flex-1"><div class="progress-fill <?= $fillClass ?>" style="width: <?= $pct ?>%"></div></div><span class="text-sm font-medium"><?= $pct ?>%</span></div></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card" style="background:transparent; border:none; box-shadow:none;">
            <div class="card-header" style="padding:0 0 1rem 0; border:none;">
                <h3>⚡ Quick Actions</h3>
            </div>
            <div class="quick-actions-grid">
                <a href="program_head_pending.php" class="action-card" data-action="pending-review">
                    <?php if ($newPendingCount > 0): ?>
                        <span class="notification-badge"><?= $newPendingCount ?></span>
                    <?php endif; ?>
                    <div class="action-icon" style="color: #f59e0b;"><?= render_dashboard_icon('clock') ?></div>
                    <div class="action-title">Pending Reviews</div>
                    <div class="action-desc">Review teacher submissions</div>
                </a>

                <a href="program_head_create_assign.php" class="action-card" data-action="rejected-direct">
                    <div class="action-icon" style="color: #10b981;"><?= render_dashboard_icon('upload') ?></div>
                    <div class="action-title">Direct Upload</div>
                    <div class="action-desc">Upload documents directly</div>
                </a>

                <a href="program_head_requirements.php" class="action-card" data-action="my-requirements">
                    <?php if ($newRequirementsCount > 0): ?>
                        <span class="notification-badge"><?= $newRequirementsCount ?></span>
                    <?php endif; ?>
                    <div class="action-icon" style="color: #3b82f6;"><?= render_dashboard_icon('clipboard') ?></div>
                    <div class="action-title">My Requirements</div>
                    <div class="action-desc">Manage requirements</div>
                </a>

                <a href="program_head_teachers.php" class="action-card" data-action="teacher-pending">
                    <div class="action-icon" style="color: #8b5cf6;"><?= render_dashboard_icon('teacher') ?></div>
                    <div class="action-title">Manage Teachers</div>
                    <div class="action-desc">View & assign tasks</div>
                </a>

                <a href="program_head_assign.php" class="action-card" data-action="unassigned-requirements">
                    <?php if ($unassignedRequirementsCount > 0): ?>
                        <span class="notification-badge"><?= $unassignedRequirementsCount ?></span>
                    <?php endif; ?>
                    <div class="action-icon" style="color: #6b7280;"><?= render_dashboard_icon('link') ?></div>
                    <div class="action-title">Assign Tasks</div>
                    <div class="action-desc">Link requirements to teachers</div>
                </a>
            </div>
        </div>
    </div>

    <!-- My Created Requirements -->
    <div class="card">
        <div class="card-header">
            <h3><?= render_dashboard_icon('pin') ?> My Created Requirements</h3>
            <a href="program_head_create_assign.php" class="btn btn-sm btn-outline"><?= render_dashboard_icon('plus') ?> Create New</a>
        </div>
        <div class="card-content no-padding">
            <?php if (empty($phRequirements)): ?>
                <div class="empty-state"><div class="empty-state-icon"><?= render_dashboard_icon('clipboard') ?></div><p>No requirements created yet.</p></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead><tr><th>Title</th><th>Created</th><th>Deadline</th></tr></thead>
                        <tbody>
                            <?php foreach (array_slice($phRequirements, 0, 5) as $req): ?>
                            <tr class="<?= $req['is_expired'] ? 'bg-red-50' : '' ?>">
                                <td class="font-medium"><?= sanitize($req['title']) ?><?php if ($req['is_expired']): ?> <span class="badge badge-danger ml-2">Overdue</span><?php endif; ?></td>
                                <td><?= !empty($req['created_at']) ? date('M j, Y', strtotime($req['created_at'])) : '—' ?></td>
                                <td><?= $req['deadline'] ? date('M j, Y', strtotime($req['deadline'])) : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Admin-Assigned Requirements -->
    <div class="card">
        <div class="card-header">
            <h3><?= render_dashboard_icon('building') ?> Admin-Assigned Requirements</h3>
            <a href="program_head_requirements.php?dept=<?= $deptId ?>" class="btn btn-sm btn-outline">View All</a>
        </div>
        <div class="card-content no-padding">
            <?php if (empty($requirements)): ?>
                <div class="empty-state"><div class="empty-state-icon"><?= render_dashboard_icon('clipboard') ?></div><p>No requirements assigned by Admin yet.</p></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead><tr><th>Category</th><th>Document Type</th><th>Expiration</th></tr></thead>
                        <tbody>
                            <?php foreach (array_slice($requirements, 0, 5) as $req): ?>
                            <tr class="<?= $req['is_expired'] ? 'bg-red-50' : '' ?>">
                                <td class="font-medium"><?= sanitize($req['category']) ?></td>
                                <td><?= sanitize($req['document_type']) ?></td>
                                <td><?php if (!empty($req['expiration_date'])): ?><?= date('M j, Y', strtotime($req['expiration_date'])) ?><?php if ($req['is_expired']): ?> <span class="badge badge-danger ml-2">Expired</span><?php endif; ?><?php else: ?><span class="text-gray-500">—</span><?php endif; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Reject Modal -->
<div id="rejectModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>✕ Reject Submission</h3>
            <button class="close-btn" data-modal="rejectModal">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" action="program_head_review.php" id="rejectForm">
                <input type="hidden" name="submission_id" id="reject_sid">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="redirect" value="program_head_dashboard.php">
                <div class="form-group">
                    <label for="rejectReason">Reason for Rejection <span style="color:var(--danger)">*</span></label>
                    <textarea name="comment" id="rejectReason" class="form-control" rows="4" required placeholder="Please explain why the document is being rejected..."></textarea>
                </div>
                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary close-btn" data-modal="rejectModal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Resubmit Modal -->
<div id="resubmitModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="resubmit-modal-title">Resubmit Document</h3>
            <button class="close-btn" data-modal="resubmitModal">&times;</button>
        </div>
        <div class="modal-body">
            <div id="resubmit-rejection-info" class="alert alert-danger" style="display: none; margin-bottom: 1rem;">
                <strong>Rejection Reason:</strong> <span id="resubmit_rejection_text"></span>
            </div>
            <form method="post" action="program_head_dashboard.php" enctype="multipart/form-data" id="resubmitForm">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="action" value="resubmit_document">
                <input type="hidden" name="doc_id" id="resubmit_doc_id">
                <input type="hidden" name="doc_type" id="resubmit_doc_type" value="document">
                <div class="form-group">
                    <label for="resubmit_title">Document Title <span style="color:var(--danger)">*</span></label>
                    <input type="text" name="resubmit_title" id="resubmit_title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="resubmit_file">Upload New File <span style="color:var(--danger)">*</span></label>
                    <input type="file" name="resubmit_file" id="resubmit_file" class="form-control" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif,.webp,.xls,.xlsx" required>
                </div>
                
                <div class="form-group">
                    <label for="resubmit_description">Description / Notes (Optional)</label>
                    <textarea name="resubmit_description" id="resubmit_description" class="form-control" rows="3" placeholder="Add any notes or corrections made..."></textarea>
                </div>
             
                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    
                    <button type="submit" class="btn btn-primary">↻ Resubmit</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Store rejection reasons for direct uploads
    const rejectionReasons = <?php echo json_encode(array_column($rejectedDirectUploads, 'admin_comment', 'id')); ?>;
    const uploadBaseUrl = '<?= $uploadBaseUrl ?>';

    // View file handler
    function viewFile(docId, title, source, extension) {
        if (!docId) {
            alert('Document ID not available.');
            return;
        }
        if (typeof openDocumentViewer === 'function') {
            openDocumentViewer(docId, title, source, extension);
        } else {
            alert('Document preview is not available.');
        }
    }

    // Modal handlers
    function openRejectModal(submissionId, type) {
        document.getElementById('reject_sid').value = submissionId;
        var form = document.getElementById('rejectForm');
        form.action = (type === 'ph') ? 'program_head_review_ph.php' : 'program_head_review.php';
        document.getElementById('rejectModal').classList.add('show');
    }

    function openResubmitModal(docId, docTitle, docType, rejectionReason) {
        try {
            console.log('openResubmitModal called:', {docId, docTitle, docType, rejectionReason});

            // Parse and validate inputs
            docId = parseInt(docId, 10) || 0;
            docTitle = String(docTitle || '');
            docType = String(docType || 'document');
            rejectionReason = String(rejectionReason || '');

            // Get modal and elements
            var modal = document.getElementById('resubmitModal');
            var modalTitleEl = document.getElementById('resubmit-modal-title');
            var rejectionInfo = document.getElementById('resubmit-rejection-info');
            var rejectionText = document.getElementById('resubmit_rejection_text');
            var docIdInput = document.getElementById('resubmit_doc_id');
            var titleInput = document.getElementById('resubmit_title');
            var docTypeInput = document.getElementById('resubmit_doc_type');
            var descInput = document.getElementById('resubmit_description');
            var fileInput = document.getElementById('resubmit_file');

            console.log('Elements found:', {
                modal: !!modal,
                modalTitleEl: !!modalTitleEl,
                rejectionInfo: !!rejectionInfo,
                rejectionText: !!rejectionText,
                docIdInput: !!docIdInput,
                titleInput: !!titleInput,
                docTypeInput: !!docTypeInput
            });

            if (!modal) {
                console.error('Modal not found');
                return;
            }

            // Set form values
            if (docIdInput) docIdInput.value = docId;
            if (titleInput) titleInput.value = docTitle;
            if (docTypeInput) docTypeInput.value = docType;
            if (modalTitleEl) modalTitleEl.textContent = 'Resubmit: ' + docTitle;

            console.log('Form values set:', {
                docId: docIdInput ? docIdInput.value : 'N/A',
                title: titleInput ? titleInput.value : 'N/A'
            });

            // Set rejection reason
            let reason = rejectionReason;
            if (!reason && typeof rejectionReasons === 'object' && rejectionReasons !== null) {
                reason = rejectionReasons[String(docId)] || '';
            }

            if (reason && reason.trim()) {
                if (rejectionText) rejectionText.textContent = reason;
                if (rejectionInfo) rejectionInfo.style.display = 'flex';
            } else {
                if (rejectionInfo) rejectionInfo.style.display = 'none';
            }

            // Clear optional fields
            if (descInput) descInput.value = '';
            if (fileInput) fileInput.value = '';

            // Show modal
            modal.classList.add('show');
            console.log('Modal shown, classes:', modal.className);

        } catch (err) {
            console.error('Error in openResubmitModal:', err);
        }
    }

    // Resubmit button uses inline onclick handler (see button HTML)

    // Close modals
    document.querySelectorAll('.close-btn[data-modal]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById(this.dataset.modal).classList.remove('show');
        });
    });
    window.addEventListener('click', function (e) {
        if (e.target.classList.contains('modal')) e.target.classList.remove('show');
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('.modal.show').forEach(modal => modal.classList.remove('show'));
    });

    // Resubmit form validation
    document.getElementById('resubmitForm').addEventListener('submit', function(e) {
        const docIdInput = document.getElementById('resubmit_doc_id');
        const titleInput = document.getElementById('resubmit_title');
        const fileInput = document.getElementById('resubmit_file');

        console.log('Form submit values:', {
            doc_id: docIdInput ? docIdInput.value : 'element not found',
            title: titleInput ? titleInput.value : 'element not found',
            file: fileInput ? (fileInput.files ? fileInput.files[0]?.name : 'no files') : 'element not found'
        });

        if (!fileInput.files || !fileInput.files[0]) {
            e.preventDefault();
            alert('Please select a file to upload.');
            return false;
        }
        if (!titleInput.value || !titleInput.value.trim()) {
            e.preventDefault();
            alert('Please enter a document title.');
            return false;
        }
    });

    // AJAX for quick action badges
    document.addEventListener('DOMContentLoaded', function () {
        const actionMap = {
            'pending-review': 'mark_pending_review',
            'my-requirements': 'mark_requirements',
            'rejected-direct': 'mark_rejected_direct',
            'teacher-pending': 'mark_teacher_pending',
            'unassigned-requirements': 'mark_unassigned_requirements'
        };
        document.querySelectorAll('.action-card[data-action]').forEach(link => {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                const action = this.dataset.action;
                const linkUrl = this.href;
                if (actionMap[action]) {
                    fetch('', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                        body: 'action=' + actionMap[action]
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            const badge = this.querySelector('.notification-badge');
                            if (badge) badge.remove();
                        }
                        window.location.href = linkUrl;
                    })
                    .catch(() => window.location.href = linkUrl);
                } else {
                    window.location.href = linkUrl;
                }
            });
        });
    });
</script>

<?php include 'includes/footer.php'; ?>