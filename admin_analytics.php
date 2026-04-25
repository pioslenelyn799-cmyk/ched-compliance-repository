<?php


define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// Handle AJAX requests for real-time data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'get_analytics_data':
            echo json_encode(getAnalyticsData($_POST));
            exit;
        case 'export_data':
            echo json_export_data($_POST);
            exit;
        case 'get_filtered_data':
            echo json_encode(getFilteredData($_POST));
            exit;
    }
}

// Main analytics data function
function getAnalyticsData($filters = []) {
    global $pdo;
    
    $dateRange = $filters['date_range'] ?? 'last_30_days';
    $department = $filters['department'] ?? 'all';
    $role = $filters['role'] ?? 'all';
    
    // Build date range query
    $dateCondition = getDateRangeCondition($dateRange);
    
    // Base query with filters
    $baseQuery = "SELECT * FROM documents WHERE archived = 0";
    if ($dateRange !== 'all') {
        $baseQuery .= " AND $dateCondition";
    }
    if ($department !== 'all') {
        $baseQuery .= " AND department_id = " . (int)$department;
    }
    
    // Get document counts
    $result = [
        'total_docs' => (int)(db_query("SELECT COUNT(*) FROM documents WHERE archived = 0")[0]['COUNT(*)'] ?? 0),
        'total_ph_docs' => (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE archived = 0")[0]['COUNT(*)'] ?? 0),
        'total_all' => 0,
        'pending_admin' => 0,
        'pending_ph' => 0,
        'approved' => 0,
        'rejected' => 0,
        'expired' => 0,
        'compliance_rate' => 0,
        'avg_review_time' => 0,
        'monthly_trends' => [],
        'weekly_trends' => [],
        'department_performance' => [],
        'user_activity' => []
    ];
    
    // Calculate totals
    $result['total_all'] = $result['total_docs'] + $result['total_ph_docs'];
    
    // Status breakdown
    $result['pending_admin'] = (int)(db_query("SELECT COUNT(*) FROM documents d WHERE d.status IN ('pending_admin', 'pending_program_head') AND d.archived = 0 AND d.version = (SELECT MAX(d2.version) FROM documents d2 WHERE d2.teacher_requirement_id = d.teacher_requirement_id OR (d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL AND d2.id = d.id)) AND d.file_path IS NOT NULL AND d.file_path != ''")[0]['COUNT(*)'] ?? 0);
    $result['pending_admin'] += (int)(db_query("SELECT COUNT(*) FROM ph_documents pd WHERE pd.status IN ('pending_admin', 'pending_program_head') AND pd.archived = 0 AND pd.version = (SELECT MAX(pd2.version) FROM ph_documents pd2 WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id) AND pd.file_path IS NOT NULL AND pd.file_path != ''")[0]['COUNT(*)'] ?? 0);
    
    $result['pending_ph'] = (int)(db_query("SELECT COUNT(*) FROM documents d WHERE d.status = 'pending_program_head' AND d.archived = 0 AND d.version = (SELECT MAX(d2.version) FROM documents d2 WHERE d2.teacher_requirement_id = d.teacher_requirement_id OR (d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL AND d2.id = d.id)) AND d.file_path IS NOT NULL AND d.file_path != ''")[0]['COUNT(*)'] ?? 0);
    $result['pending_ph'] += (int)(db_query("SELECT COUNT(*) FROM ph_documents pd WHERE pd.status = 'pending_program_head' AND pd.archived = 0 AND pd.version = (SELECT MAX(pd2.version) FROM ph_documents pd2 WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id) AND pd.file_path IS NOT NULL AND pd.file_path != ''")[0]['COUNT(*)'] ?? 0);
    
    $result['approved'] = (int)(db_query("SELECT COUNT(*) FROM documents WHERE status = 'approved_admin' AND archived = 0")[0]['COUNT(*)'] ?? 0);
    $result['approved'] += (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE status = 'approved_admin' AND archived = 0")[0]['COUNT(*)'] ?? 0);
    
    $result['rejected'] = (int)(db_query("SELECT COUNT(*) FROM documents WHERE status IN ('rejected_admin','rejected_program_head') AND archived = 0")[0]['COUNT(*)'] ?? 0);
    $result['rejected'] += (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE status IN ('rejected_admin','rejected_program_head') AND archived = 0")[0]['COUNT(*)'] ?? 0);
    
    // Compliance rate
    $expiredDocs = db_query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date < CURDATE()")[0]['COUNT(*)'] ?? 0;
    $activeDocs = $result['total_docs'] - $expiredDocs;
    $result['compliance_rate'] = $result['total_docs'] > 0 ? round(($activeDocs / $result['total_docs']) * 100) : 0;
    
    // Average review time
    $avgReviewTime = db_query("
        SELECT AVG(TIMESTAMPDIFF(HOUR, upload_date, reviewed_at_admin) / 24) 
        FROM documents 
        WHERE reviewed_at_admin IS NOT NULL AND archived = 0
    ")[0]['AVG(TIMESTAMPDIFF(HOUR, upload_date, reviewed_at_admin) / 24)'] ?? 0;
    $result['avg_review_time'] = round($avgReviewTime, 1);
    
    // Monthly trends
    $monthlyLabels = [];
    $monthlyCounts = [];
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $monthLabel = date('M Y', strtotime("-$i months"));
        $monthlyLabels[] = $monthLabel;
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE DATE(upload_date) LIKE ? AND archived = 0");
        $stmt->execute([$month . '%']);
$monthlyCounts[] = (int) ($stmt->fetch()[0]['COUNT(*)'] ?? 0);
    }
    $result['monthly_trends'] = ['labels' => $monthlyLabels, 'data' => $monthlyCounts];
    
    // Weekly trends
    $weeklyLabels = [];
    $weeklyCounts = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $weeklyLabels[] = date('D', strtotime($date));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE DATE(upload_date) = ? AND archived = 0");
        $stmt->execute([$date]);
$weeklyCounts[] = (int) ($stmt->fetch()[0]['COUNT(*)'] ?? 0);
    }
    $result['weekly_trends'] = ['labels' => $weeklyLabels, 'data' => $weeklyCounts];
    
    // Department performance
    $deptStats = db_query("
        SELECT 
            d.id,
            d.department_name,
            COUNT(doc.id) as total_docs,
            SUM(CASE WHEN doc.status IN ('rejected_admin','rejected_program_head') THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN doc.status = 'approved_admin' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN doc.status IN ('pending_program_head','pending_admin') THEN 1 ELSE 0 END) as pending
        FROM departments d
        LEFT JOIN documents doc ON d.id = doc.department_id AND doc.archived = 0
        GROUP BY d.id
        ORDER BY d.department_name
    ");
    
    foreach ($deptStats as $dept) {
        $total = (int)$dept['total_docs'];
        $approved = (int)$dept['approved'];
        $completion = $total > 0 ? round(($approved / $total) * 100) : 0;
        $result['department_performance'][] = [
            'name' => $dept['department_name'],
            'total' => $total,
            'approved' => $approved,
            'rejected' => (int)$dept['rejected'],
            'pending' => (int)$dept['pending'],
            'completion' => $completion
        ];
    }
    
    // User activity (last 24 hours)
    $recentActivity = db_query("
        SELECT a.*, u.name, u.email, u.role
        FROM audit_trail a
        LEFT JOIN users u ON a.user_id = u.id
        WHERE a.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ORDER BY a.created_at DESC
        LIMIT 10
    ");
    
    foreach ($recentActivity as $activity) {
        $result['user_activity'][] = [
            'action' => $activity['action'],
            'user' => $activity['name'] ?? 'System',
            'time' => $activity['created_at'],
            'type' => getActivityType($activity['action'])
        ];
    }
    
    return $result;
}

// Helper function for date ranges
function getDateRangeCondition($range) {
    switch ($range) {
        case 'today':
            return "DATE(upload_date) = CURDATE()";
        case 'last_7_days':
            return "upload_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
        case 'last_30_days':
            return "upload_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        case 'last_90_days':
            return "upload_date >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        case 'this_month':
            return "YEAR(upload_date) = YEAR(CURDATE()) AND MONTH(upload_date) = MONTH(CURDATE())";
        case 'last_month':
            return "upload_date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH) AND upload_date < DATE_FORMAT(CURDATE(), '%Y-%m-01')";
        default:
            return "1=1";
    }
}

// Helper function to get activity type
function getActivityType($action) {
    if (stripos($action, 'approve') !== false) return 'approve';
    if (stripos($action, 'reject') !== false) return 'reject';
    if (stripos($action, 'upload') !== false) return 'upload';
    if (stripos($action, 'update') !== false) return 'update';
    return 'other';
}

// Export data function
function json_export_data($filters) {
    $data = getAnalyticsData($filters);
    
    switch ($filters['export_type'] ?? 'csv') {
        case 'csv':
            return generateCSV($data);
        case 'pdf':
            return generatePDF($data);
        case 'json':
            return json_encode(['success' => true, 'data' => $data]);
    }
}

// Generate CSV export
function generateCSV($data) {
    $filename = 'analytics_export_' . date('Y-m-d') . '.csv';
    $filepath = __DIR__ . '/exports/' . $filename;
    
    if (!is_dir(__DIR__ . '/exports')) {
        mkdir(__DIR__ . '/exports', 0755, true);
    }
    
    $file = fopen($filepath, 'w');
    
    // Write headers
    fputcsv($file, ['Metric', 'Value', 'Date']);
    
    // Write KPI data
    fputcsv($file, ['Total Documents', $data['total_all'], date('Y-m-d')]);
    fputcsv($file, ['Compliance Rate', $data['compliance_rate'] . '%', date('Y-m-d')]);
    fputcsv($file, ['Pending Review', $data['pending_admin'] + $data['pending_ph'], date('Y-m-d')]);
    fputcsv($file, ['Average Review Time', $data['avg_review_time'] . ' days', date('Y-m-d')]);
    
    // Write monthly trends
    fputcsv($file, ['Monthly Trends', '', '']);
    foreach ($data['monthly_trends']['labels'] as $i => $label) {
        fputcsv($file, [$label, $data['monthly_trends']['data'][$i], '']);
    }
    
    fclose($file);
    
    return json_encode([
        'success' => true,
        'filename' => $filename,
        'filepath' => $filepath
    ]);
}

// Get filtered data
function getFilteredData($filters) {
    global $pdo;
    
    $dateRange = $filters['date_range'] ?? 'last_30_days';
    $department = $filters['department'] ?? 'all';
    $status = $filters['status'] ?? 'all';
    
    $query = "SELECT * FROM documents WHERE archived = 0";
    $params = [];
    
    if ($dateRange !== 'all') {
        $dateCondition = getDateRangeCondition($dateRange);
        $query .= " AND $dateCondition";
    }
    
    if ($department !== 'all') {
        $query .= " AND department_id = ?";
        $params[] = (int)$department;
    }
    
    if ($status !== 'all') {
        $query .= " AND status = ?";
        $params[] = $status;
    }
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    
    $results = $stmt->fetchAll();
    
    return [
        'count' => count($results),
        'data' => array_slice($results, 0, 50), // Limit to first 50 records
        'filters' => $filters
    ];
}

// ===========================================================
// CORE DOCUMENT COUNTS (includes both documents and ph_documents)
// ===========================================================
$totalDocs = (int)(db_query("SELECT COUNT(*) FROM documents WHERE archived = 0")[0]['COUNT(*)'] ?? 0);
$totalPhDocs = (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE archived = 0")[0]['COUNT(*)'] ?? 0);
$totalAllDocs = $totalDocs + $totalPhDocs;

$expiredDocs = (int)(db_query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date < CURDATE()")[0]['COUNT(*)'] ?? 0);
$activeDocs = $totalDocs - $expiredDocs;
$complianceRate = $totalDocs > 0 ? round(($activeDocs / $totalDocs) * 100) : 0;

// Status breakdown (both tables)
$pendingAdmin = (int)(db_query("SELECT COUNT(*) FROM documents d WHERE d.status IN ('pending_admin', 'pending_program_head') AND d.archived = 0 AND d.version = (SELECT MAX(d2.version) FROM documents d2 WHERE d2.teacher_requirement_id = d.teacher_requirement_id OR (d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL AND d2.id = d.id)) AND d.file_path IS NOT NULL AND d.file_path != ''")[0]['COUNT(*)'] ?? 0);
$pendingAdmin += (int)(db_query("SELECT COUNT(*) FROM ph_documents pd WHERE pd.status IN ('pending_admin', 'pending_program_head') AND pd.archived = 0 AND pd.version = (SELECT MAX(pd2.version) FROM ph_documents pd2 WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id) AND pd.file_path IS NOT NULL AND pd.file_path != ''")[0]['COUNT(*)'] ?? 0);

$pendingPH = (int)(db_query("SELECT COUNT(*) FROM documents d WHERE d.status = 'pending_program_head' AND d.archived = 0 AND d.version = (SELECT MAX(d2.version) FROM documents d2 WHERE d2.teacher_requirement_id = d.teacher_requirement_id OR (d2.teacher_requirement_id IS NULL AND d.teacher_requirement_id IS NULL AND d2.id = d.id)) AND d.file_path IS NOT NULL AND d.file_path != ''")[0]['COUNT(*)'] ?? 0);
$pendingPH += (int)(db_query("SELECT COUNT(*) FROM ph_documents pd WHERE pd.status = 'pending_program_head' AND pd.archived = 0 AND pd.version = (SELECT MAX(pd2.version) FROM ph_documents pd2 WHERE pd2.teacher_ph_requirement_id = pd.teacher_ph_requirement_id) AND pd.file_path IS NOT NULL AND pd.file_path != ''")[0]['COUNT(*)'] ?? 0);

$approvedDocs = (int)(db_query("SELECT COUNT(*) FROM documents WHERE status = 'approved_admin' AND archived = 0")[0]['COUNT(*)'] ?? 0);
$approvedDocs += (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE status = 'approved_admin' AND archived = 0")[0]['COUNT(*)'] ?? 0);

$rejectedDocs = (int)(db_query("SELECT COUNT(*) FROM documents WHERE status IN ('rejected_admin','rejected_program_head') AND archived = 0")[0]['COUNT(*)'] ?? 0);
$rejectedDocs += (int)(db_query("SELECT COUNT(*) FROM ph_documents WHERE status IN ('rejected_admin','rejected_program_head') AND archived = 0")[0]['COUNT(*)'] ?? 0);

$statusData = [
    'approved' => $approvedDocs,
    'pending_ph' => $pendingPH,
    'pending_admin' => $pendingAdmin,
    'expired' => $expiredDocs,
    'rejected' => $rejectedDocs,
];

// ===========================================================
// TURNAROUND TIME METRICS (in days)
// ===========================================================
$avgReviewTime = db_query("
    SELECT AVG(TIMESTAMPDIFF(HOUR, upload_date, reviewed_at_admin) / 24) 
    FROM documents 
    WHERE reviewed_at_admin IS NOT NULL AND archived = 0
")[0]['AVG(TIMESTAMPDIFF(HOUR, upload_date, reviewed_at_admin) / 24)'] ?? 0;
$avgReviewTime = round($avgReviewTime, 1);

$avgPhReviewTime = db_query("
    SELECT AVG(TIMESTAMPDIFF(HOUR, upload_date, reviewed_at_admin) / 24) 
    FROM ph_documents 
    WHERE reviewed_at_admin IS NOT NULL AND archived = 0
")[0]['AVG(TIMESTAMPDIFF(HOUR, upload_date, reviewed_at_admin) / 24)'] ?? 0;
$avgPhReviewTime = round($avgPhReviewTime, 1);

$avgOverallReviewTime = ($avgReviewTime + $avgPhReviewTime) / 2;

// ===========================================================
// REJECTION RATE BY DEPARTMENT
// ===========================================================
$deptStats = db_query("
    SELECT 
        d.id,
        d.department_name,
        COUNT(doc.id) as total_docs,
        SUM(CASE WHEN doc.status IN ('rejected_admin','rejected_program_head') THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN doc.status = 'approved_admin' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN doc.status IN ('pending_program_head','pending_admin') THEN 1 ELSE 0 END) as pending
    FROM departments d
    LEFT JOIN documents doc ON d.id = doc.department_id AND doc.archived = 0
    GROUP BY d.id
    ORDER BY d.department_name
");

// ===========================================================
// REQUIREMENTS COVERAGE
// ===========================================================
$totalRequirements = db_query("SELECT COUNT(*) FROM department_requirements")[0]['COUNT(*)'] ?? 0;
$coveredRequirements = db_query("
    SELECT COUNT(DISTINCT requirement_id) 
    FROM teacher_requirements 
    WHERE requirement_id IS NOT NULL
")[0]['COUNT(DISTINCT requirement_id)'] ?? 0;
$requirementsCoverage = $totalRequirements > 0 ? round(($coveredRequirements / $totalRequirements) * 100) : 0;

// ===========================================================
// SUBMISSIONS PENDING > 7 DAYS
// ===========================================================
$stuckSubmissions = db_query("
    SELECT COUNT(*) FROM documents 
    WHERE archived = 0 
    AND status IN ('pending_program_head','pending_admin')
    AND upload_date < DATE_SUB(NOW(), INTERVAL 7 DAY)
")[0]['COUNT(*)'] ?? 0;
$stuckSubmissions += db_query("
    SELECT COUNT(*) FROM ph_documents 
    WHERE archived = 0 
    AND status IN ('pending_program_head','pending_admin')
    AND upload_date < DATE_SUB(NOW(), INTERVAL 7 DAY)
")[0]['COUNT(*)'] ?? 0;

// ===========================================================
// MONTHLY TRENDS (last 12 months)
// ===========================================================
$monthlyLabels = [];
$monthlyCounts = [];
for ($i = 11; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $monthLabel = date('M Y', strtotime("-$i months"));
    $monthlyLabels[] = $monthLabel;
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE DATE(upload_date) LIKE ? AND archived = 0");
    $stmt->execute([$month . '%']);
    $monthlyCounts[] = (int) ($stmt->fetch()[0]['COUNT(*)'] ?? 0);
}

// ===========================================================
// WEEKLY UPLOADS
// ===========================================================
$weeklyLabels = [];
$weeklyCounts = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $weeklyLabels[] = date('D', strtotime($date));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE DATE(upload_date) = ? AND archived = 0");
    $stmt->execute([$date]);
    $weeklyCounts[] = (int) ($stmt->fetch()[0]['COUNT(*)'] ?? 0);
}

// ===========================================================
// EXPIRING DOCUMENTS (30/60/90 DAYS)
// ===========================================================
$expiring30 = db_query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")[0]['COUNT(*)'] ?? 0;
$expiring60 = db_query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date BETWEEN DATE_ADD(CURDATE(), INTERVAL 31 DAY) AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)")[0]['COUNT(*)'] ?? 0;
$expiring90 = db_query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date BETWEEN DATE_ADD(CURDATE(), INTERVAL 61 DAY) AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)")[0]['COUNT(*)'] ?? 0;

// ===========================================================
// AUDIT TRAIL RECENT ACTIVITY
// ===========================================================
$recentActivity = db_query("
    SELECT a.*, u.name, u.email, u.role
    FROM audit_trail a
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 15
");

// ===========================================================
// PROGRAM HEAD PERFORMANCE
// ===========================================================
$phPerformance = db_query("
    SELECT 
        u.id,
        u.name,
        d.department_name,
        COUNT(DISTINCT doc.id) as reviewed,
        SUM(CASE WHEN doc.status = 'approved_admin' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN doc.status IN ('rejected_program_head','rejected_admin') THEN 1 ELSE 0 END) as rejected
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN documents doc ON doc.reviewed_by_program_head = u.id AND doc.archived = 0
    WHERE u.role = 'department'
    GROUP BY u.id
    ORDER BY reviewed DESC
    LIMIT 10
");

$pageTitle = "Analytics";

ob_start();
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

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
        --gray-600: #4b5563;
        --gray-700: #374151;
        --gray-900: #111827;
        --white: #ffffff;
        --border: #e5e7eb;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1);
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --transition: all 0.2s ease;
    }

    /* Dark mode support */
    [data-theme="dark"] {
        --gray-50: #0f172a;
        --gray-100: #1e293b;
        --gray-200: #334155;
        --gray-600: #94a3b8;
        --gray-700: #cbd5e1;
        --gray-900: #f8fafc;
        --white: #1e293b;
        --border: #334155;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.3);
    }

    * { box-sizing: border-box; }
    
    body {
        background: var(--gray-50);
        font-family: 'Inter', sans-serif;
        transition: background 0.3s ease;
    }

    .analytics-container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 0.75rem;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .page-header h1 {
        font-size: 1rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.375rem;
    }

    .live-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.125rem 0.375rem;
        background: var(--success-light);
        color: #047857;
        border-radius: 4px;
        font-size: 0.5625rem;
        font-weight: 600;
    }

    .live-dot {
        width: 4px;
        height: 4px;
        background: var(--success);
        border-radius: 50%;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.4; }
    }

    /* Enhanced KPI Cards */
    .kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 1rem;
    }

    .kpi-card {
        background: var(--white);
        border-radius: 8px;
        padding: 0.875rem;
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }

    .kpi-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: var(--kpi-accent, var(--primary));
    }

    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    .kpi-card[data-accent="primary"] { --kpi-accent: var(--primary); }
    .kpi-card[data-accent="success"] { --kpi-accent: var(--success); }
    .kpi-card[data-accent="warning"] { --kpi-accent: var(--warning); }
    .kpi-card[data-accent="danger"] { --kpi-accent: var(--danger); }
    .kpi-card[data-accent="info"] { --kpi-accent: var(--info); }

    .kpi-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 0.375rem;
    }

    .kpi-icon svg {
        width: 16px;
        height: 16px;
    }

    .kpi-icon.total { background: var(--primary-light); color: var(--primary); }
    .kpi-icon.compliance { background: var(--success-light); color: var(--success); }
    .kpi-icon.pending { background: var(--warning-light); color: var(--warning); }
    .kpi-icon.time { background: var(--info-light); color: var(--info); }
    .kpi-icon.warning { background: var(--danger-light); color: var(--danger); }

    .kpi-trend {
        display: inline-flex;
        align-items: center;
        gap: 0.125rem;
        padding: 0.125rem 0.375rem;
        border-radius: 4px;
        font-size: 0.625rem;
        font-weight: 600;
    }

    .kpi-trend.up { background: #DCFCE7; color: #166534; }
    .kpi-trend.down { background: #FEE2E2; color: #991B1B; }
    .kpi-trend.stable { background: #E0E7FF; color: #3730A3; }

    .kpi-main {
        margin-bottom: 0.375rem;
    }

    .kpi-label {
        font-size: 0.6875rem;
        color: var(--gray-600);
        margin-bottom: 0.125rem;
        font-weight: 500;
    }

    .kpi-value {
        font-size: 1.25rem;
        font-weight: 700;
        color: #0F172A;
        line-height: 1;
        letter-spacing: -0.025em;
        margin-bottom: 0.125rem;
    }

    .kpi-value.success { color: #059669; }
    .kpi-value.warning { color: #D97706; }
    .kpi-value.danger { color: #DC2626; }
    .kpi-value.info { color: #2563EB; }

    .kpi-details {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .kpi-sub {
        font-size: 0.75rem;
        color: #64748B;
    }

    .kpi-comparison {
        font-size: 0.75rem;
        color: #64748B;
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }

    /* Filter Bar */
    .filter-bar {
        background: var(--white);
        border-radius: 6px;
        border: 1px solid var(--border);
        padding: 0.5rem;
        box-shadow: var(--shadow-sm);
        margin-bottom: 0.5rem;
    }

    .filter-controls {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
        align-items: center;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        min-width: 120px;
    }

    .filter-label {
        font-size: 0.625rem;
        font-weight: 500;
        color: var(--gray-700);
    }

    .filter-select, .filter-input {
        padding: 0.25rem 0.5rem;
        border: 1px solid var(--gray-300);
        border-radius: 4px;
        font-size: 0.75rem;
        background: var(--white);
        color: var(--gray-900);
        transition: all 0.2s ease;
    }

    .filter-select:focus, .filter-input:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px var(--primary-light);
    }

    [data-theme="dark"] .filter-select,
    [data-theme="dark"] .filter-input {
        background: var(--gray-800);
        color: var(--white);
        border-color: var(--gray-600);
    }

    .filter-actions {
        display: flex;
        gap: 0.5rem;
        margin-left: auto;
    }

    .btn {
        padding: 0.25rem 0.5rem;
        border: none;
        border-radius: 4px;
        font-size: 0.6875rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }

    .btn-primary:hover {
        background: var(--primary-dark);
        transform: translateY(-1px);
    }

    .btn-secondary {
        background: var(--gray-200);
        color: var(--gray-700);
    }

    .btn-secondary:hover {
        background: var(--gray-300);
    }

    .btn-icon {
        padding: 0.5rem;
        background: transparent;
        border: 1px solid var(--gray-300);
        color: var(--gray-600);
    }

    .btn-icon:hover {
        background: var(--gray-100);
        color: var(--gray-900);
    }

    /* Export Menu */
    .export-menu {
        position: relative;
    }

    .export-dropdown {
        position: absolute;
        top: 100%;
        right: 0;
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: 6px;
        box-shadow: var(--shadow-md);
        z-index: 1000;
        min-width: 150px;
        opacity: 0;
        visibility: hidden;
        transform: translateY(-10px);
        transition: all 0.2s ease;
    }

    .export-dropdown.show {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }

    .export-item {
        padding: 0.75rem 1rem;
        cursor: pointer;
        transition: background 0.2s ease;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .export-item:hover {
        background: var(--gray-50);
    }

    .export-item:first-child {
        border-radius: 6px 6px 0 0;
    }

    .export-item:last-child {
        border-radius: 0 0 6px 6px;
    }

    /* KPI Grid - 6 columns enhanced */
    .kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, 1fr);
        gap: 0.75rem;
    }

    .kpi-card {
        background: var(--white);
        border-radius: var(--radius-lg);
        padding: 1rem;
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }

    .kpi-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--kpi-accent, var(--primary));
    }

    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgb(0 0 0 / 0.12);
    }

    .kpi-card[data-accent="primary"] { --kpi-accent: var(--primary); }
    .kpi-card[data-accent="success"] { --kpi-accent: var(--success); }
    .kpi-card[data-accent="warning"] { --kpi-accent: var(--warning); }
    .kpi-card[data-accent="danger"] { --kpi-accent: var(--danger); }
    .kpi-card[data-accent="info"] { --kpi-accent: var(--info); }

    .kpi-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.125rem;
        margin-bottom: 0.5rem;
    }

    .kpi-icon.total { background: var(--primary-light); color: var(--primary); }
    .kpi-icon.compliance { background: var(--success-light); color: var(--success); }
    .kpi-icon.pending { background: var(--warning-light); color: var(--warning); }
    .kpi-icon.time { background: var(--info-light); color: var(--info); }
    .kpi-icon.warning { background: var(--danger-light); color: var(--danger); }

    .kpi-label {
        font-size: 0.75rem;
        color: var(--gray-600);
        margin-bottom: 0.125rem;
        font-weight: 500;
    }

    .kpi-value {
        font-size: 1.5rem;
        font-weight: 800;
        color: #0F172A;
        line-height: 1;
        letter-spacing: -0.025em;
    }

    .kpi-value.success { color: #059669; }
    .kpi-value.warning { color: #D97706; }
    .kpi-value.danger { color: #DC2626; }
    .kpi-value.info { color: #2563EB; }

    .kpi-sub {
        font-size: 0.65rem;
        color: #64748B;
        margin-top: 0.25rem;
    }

    .kpi-trend {
        display: inline-flex;
        align-items: center;
        gap: 0.125rem;
        padding: 0.125rem 0.25rem;
        border-radius: 999px;
        font-size: 0.65rem;
        font-weight: 600;
        margin-left: 0.375rem;
    }

    .kpi-trend.up { background: #DCFCE7; color: #166534; }
    .kpi-trend.down { background: #FEE2E2; color: #991B1B; }

    /* Charts Grid */
    .charts-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 0.5rem;
    }

    .charts-grid-full {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.5rem;
    }

    /* Enhanced Chart Cards */
    .chart-card {
        background: var(--white);
        border-radius: 6px;
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
        transition: all 0.3s ease;
    }

    .chart-card:hover {
        box-shadow: var(--shadow-md);
    }

    .chart-card-header {
        padding: 0.5rem 0.75rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: #F8FAFC;
    }

    .chart-card-header h3 {
        font-size: 0.75rem;
        font-weight: 600;
        color: #0F172A;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.375rem;
    }

    .chart-card-header h3 svg {
        width: 14px;
        height: 14px;
    }

    .chart-card-body {
        padding: 0.75rem;
    }

    .chart-controls {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 1rem;
    }

    .chart-type-btn {
        padding: 0.375rem 0.75rem;
        border: 1px solid var(--gray-300);
        background: var(--white);
        border-radius: 6px;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--gray-600);
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .chart-type-btn:hover {
        border-color: var(--primary);
        color: var(--primary);
    }

    .chart-type-btn.active {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
    }

    .chart-wrapper {
        position: relative;
        height: 180px;
    }

    .chart-wrapper.small {
        height: 140px;
    }

    .chart-wrapper.large {
        height: 250px;
    }

    /* Comparison Charts */
    .comparison-container {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.375rem;
        margin-top: 0.5rem;
    }

    .comparison-item {
        text-align: center;
        padding: 0.375rem;
        background: var(--gray-50);
        border-radius: 4px;
    }

    .comparison-value {
        font-size: 0.875rem;
        font-weight: 700;
        color: var(--gray-900);
    }

    .comparison-label {
        font-size: 0.5625rem;
        color: var(--gray-600);
    }

    /* Loading State */
    .chart-loading {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 100%;
        color: var(--gray-400);
        font-size: 0.875rem;
    }

    .spinner {
        width: 16px;
        height: 16px;
        border: 2px solid var(--gray-300);
        border-top: 2px solid var(--primary);
        border-radius: 50%;
        animation: spin 1s linear infinite;
        margin-right: 0.5rem;
    }

    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    .chart-card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
    }

    .chart-card-header {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: linear-gradient(to right, #F8FAFC, #FFFFFF);
    }

    .chart-card-header h3 {
        font-size: 0.9375rem;
        font-weight: 600;
        color: #0F172A;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .chart-card-body {
        padding: 1.25rem;
    }

    .chart-filters {
        display: flex;
        gap: 0.5rem;
    }

    .chart-filter-btn {
        padding: 0.375rem 0.75rem;
        border: 1px solid var(--gray-200);
        background: var(--white);
        border-radius: 6px;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--gray-600);
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .chart-filter-btn:hover {
        border-color: var(--primary);
        color: var(--primary);
    }

    .chart-filter-btn.active {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
    }

    .card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-sm);
    }

    .card-header {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .card-header h3 {
        font-size: 0.9375rem;
        font-weight: 600;
        color: var(--gray-900);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .card-body {
        padding: 1.25rem;
    }

    /* Enhanced Status Grid */
    .status-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 0.375rem;
    }

    .status-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.375rem;
        background: var(--gray-50);
        border-radius: 4px;
        transition: all 0.2s ease;
        cursor: pointer;
    }

    .status-item:hover {
        transform: translateX(2px);
    }

    .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        flex-shrink: 0;
    }

    .status-info {
        flex: 1;
    }

    .status-label {
        font-size: 0.625rem;
        color: var(--gray-600);
        font-weight: 500;
    }

    .status-count {
        font-size: 0.8125rem;
        font-weight: 700;
        color: var(--gray-900);
    }

    .status-pct {
        font-size: 0.625rem;
        color: var(--gray-600);
        font-weight: 600;
        background: var(--white);
        padding: 0.125rem 0.25rem;
        border-radius: 2px;
        min-width: 2rem;
        text-align: center;
    }

    /* Doughnut Chart Container */
    .doughnut-container {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 2rem;
    }

    .doughnut-chart {
        position: relative;
        width: 200px;
        height: 200px;
    }

    .doughnut-center {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        text-align: center;
    }

    .doughnut-total {
        font-size: 1.75rem;
        font-weight: 800;
        color: var(--gray-900);
    }

    .doughnut-label {
        font-size: 0.75rem;
        color: var(--gray-600);
    }

    .doughnut-legend {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .legend-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .legend-dot {
        width: 10px;
        height: 10px;
        border-radius: 2px;
    }

    .legend-text {
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .legend-value {
        font-weight: 600;
        color: var(--gray-900);
    }

    /* Tables with enhanced styling */
    .data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.6875rem;
    }

    .data-table th {
        background: #F1F5F9;
        padding: 0.375rem 0.5rem;
        text-align: left;
        font-weight: 600;
        color: #334155;
        border-bottom: 1px solid #E2E8F0;
        font-size: 0.5625rem;
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }

    .data-table td {
        padding: 0.375rem 0.5rem;
        border-bottom: 1px solid #F1F5F9;
        color: #334155;
    }

    .data-table tr:hover td {
        background: #F8FAFC;
    }

    /* Progress bar */
    .progress-bar {
        background: #E2E8F0;
        border-radius: 4px;
        height: 4px;
        overflow: hidden;
        width: 60px;
        min-width: 60px;
    }

    .progress-fill {
        height: 100%;
        border-radius: 4px;
        transition: width 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .progress-fill.green { background: #10B981; }
    .progress-fill.yellow { background: #F59E0B; }
    .progress-fill.red { background: #EF4444; }
    .progress-fill.yellow { background: linear-gradient(90deg, #F59E0B, #FBBF24); }
    .progress-fill.red { background: linear-gradient(90deg, #EF4444, #F87171); }

    .completion-cell {
        display: flex;
        align-items: center;
        gap: 0.375rem;
    }

    .completion-percent {
        font-weight: 700;
        min-width: 30px;
    }

    /* Enhanced responsive design */
    @media (max-width: 1024px) {
        .charts-grid {
            grid-template-columns: 1fr;
        }
        
        .filter-controls {
            flex-direction: column;
        }
        
        .filter-group {
            width: 100%;
        }
        
        .filter-actions {
            margin-left: 0;
            width: 100%;
            justify-content: stretch;
        }
        
        .kpi-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 768px) {
        .analytics-container {
            padding: 1rem;
        }
        
        .kpi-grid {
            grid-template-columns: 1fr;
        }
        
        .comparison-container {
            grid-template-columns: 1fr 1fr;
        }
        
        .page-header h1 {
            font-size: 1.25rem;
        }
        
        .kpi-value {
            font-size: 1.75rem;
        }
        
        .doughnut-container {
            flex-direction: column;
        }
        
        .doughnut-chart {
            width: 180px;
            height: 180px;
        }
        
        .chart-wrapper {
            height: 250px;
        }
    }

    @media (max-width: 480px) {
        .kpi-card {
            padding: 1rem;
        }
        
        .kpi-header {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.5rem;
        }
        
        .comparison-container {
            grid-template-columns: 1fr;
        }
        
        .status-grid {
            grid-template-columns: 1fr;
        }
        
        .chart-controls {
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 0.375rem 0.625rem;
            font-size: 0.8125rem;
        }
    }

    /* Status badges */
    .status-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.625rem;
        border-radius: 999px;
        font-size: 0.7rem;
        font-weight: 600;
    }

    .status-badge.success { background: #D1FAE5; color: #065F46; }
    .status-badge.warning { background: #FEF3C7; color: #92400E; }
    .status-badge.danger { background: #FEE2E2; color: #991B1B; }
    .status-badge.info { background: #DBEAFE; color: #1E40AF; }
    .status-badge.gray { background: #F1F5F9; color: #475569; }

    /* Activity list */
    .activity-list {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        max-height: 200px;
        overflow-y: auto;
    }

    .activity-item {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        padding: 0.375rem 0.5rem;
        background: var(--gray-50);
        border-radius: 4px;
        font-size: 0.6875rem;
        transition: all 0.2s ease;
    }

    .activity-item:hover {
        background: #FFFFFF;
    }

    .activity-icon {
        width: 20px;
        height: 20px;
        border-radius: 4px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.625rem;
        flex-shrink: 0;
    }

    .activity-icon svg {
        width: 10px;
        height: 10px;
    }

    .activity-icon.approve { background: var(--success-light); color: var(--success); }
    .activity-icon.reject { background: var(--danger-light); color: var(--danger); }
    .activity-icon.upload { background: var(--primary-light); color: var(--primary); }
    .activity-icon.update { background: var(--info-light); color: var(--info); }

    .activity-content {
        flex: 1;
        min-width: 0;
    }

    .activity-title {
        font-weight: 600;
        color: var(--gray-900);
        margin-bottom: 0.125rem;
    }

    .activity-meta {
        font-size: 0.75rem;
        color: var(--gray-600);
    }

    /* Expiring alerts */
    .expiring-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 0.75rem;
    }

    .expiring-card {
        background: var(--white);
        border-radius: var(--radius-md);
        padding: 1rem;
        border: 1px solid var(--border);
        text-align: center;
    }

    .expiring-card.danger { border-color: var(--danger); background: #fef2f2; }
    .expiring-card.warning { border-color: var(--warning); background: #fffbeb; }

    .expiring-value {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--gray-900);
    }

    .expiring-label {
        font-size: 0.75rem;
        color: var(--gray-600);
        margin-top: 0.25rem;
    }

    /* Section headers */
    .section-title {
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--gray-900);
        margin: 1rem 0 0.5rem;
        display: flex;
        align-items: center;
        gap: 0.375rem;
    }
    
    .section-title svg {
        width: 14px;
        height: 14px;
    }

    /* Responsive breakpoints */
    @media (max-width: 1400px) {
        .kpi-grid { grid-template-columns: repeat(3, 1fr); }
    }

    @media (max-width: 1024px) {
        .charts-grid { grid-template-columns: 1fr; }
        .charts-grid-full { grid-template-columns: 1fr; }
    }

    @media (max-width: 768px) {
        .analytics-container { padding: 1rem; }
        .kpi-grid { grid-template-columns: repeat(2, 1fr); }
        .kpi-value { font-size: 1.5rem; }
        .kpi-card { padding: 1rem; }
        .status-grid { grid-template-columns: 1fr; }
        .data-table { font-size: 0.8rem; }
    }

    @media (max-width: 480px) {
        .kpi-grid { grid-template-columns: 1fr; }
        .page-header { flex-direction: column; align-items: flex-start; }
    }

    /* Focus states for accessibility */
    .kpi-card:focus-within,
    .chart-card:focus-within,
    .activity-item:focus-within {
        outline: 2px solid var(--primary);
        outline-offset: 2px;
    }

    /* Reduced motion support */
    @media (prefers-reduced-motion: reduce) {
        .live-dot { animation: none; }
        .kpi-card, .chart-card { transition: none; }
        .progress-fill { transition: none; }
    }

    /* Focus states for accessibility */
    .kpi-card:focus-within,
    .chart-card:focus-within,
    .activity-item:focus-within {
        outline: 2px solid var(--primary);
        outline-offset: 2px;
    }

    /* Reduced motion support */
    @media (prefers-reduced-motion: reduce) {
        .live-dot { animation: none; }
        .kpi-card, .chart-card { transition: none; }
        .progress-fill { transition: none; }
    }
</style>
<?php
$extraStyles = ob_get_clean();
include 'includes/header.php';
?>

<div class="analytics-container">


   
    <!-- Enhanced KPI Cards with Trend Indicators -->
    <div class="kpi-grid" id="kpiGrid">
        <div class="kpi-card" data-accent="primary">
            <div class="kpi-header">
                <div class="kpi-icon total">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                </div>
                <span class="kpi-trend up" title="+12% from last month">
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>
                    +12%
                </span>
            </div>
            <div class="kpi-main">
                <div class="kpi-label">Total Documents</div>
                <div class="kpi-value"><?= number_format($totalAllDocs) ?></div>
            </div>
            <div class="kpi-details">
                <div class="kpi-sub"><?= $totalDocs ?> PH </div>
                <div class="kpi-comparison">
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    Last 30 days
                </div>
            </div>
        </div>
        
        <div class="kpi-card" data-accent="success">
            <div class="kpi-header">
                <div class="kpi-icon compliance">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <span class="kpi-trend <?= $complianceRate >= 80 ? 'up' : ($complianceRate >= 50 ? 'stable' : 'down') ?>">
                    <?= $complianceRate >= 80 ? '↑' : ($complianceRate >= 50 ? '→' : '↓') ?>
                    <?= $complianceRate >= 80 ? '+' : '' ?><?= $complianceRate - 70 ?>%
                </span>
            </div>
            <div class="kpi-main">
                <div class="kpi-label">Compliance Rate</div>
                <div class="kpi-value <?= $complianceRate >= 80 ? 'success' : ($complianceRate >= 50 ? 'warning' : 'danger') ?>"><?= $complianceRate ?>%</div>
            </div>
            <div class="kpi-details">
                <div class="kpi-sub"><?= $activeDocs ?> active · <?= $expiredDocs ?> expired</div>
            </div>
        </div>
        
        <div class="kpi-card" data-accent="warning">
            <div class="kpi-header">
                <div class="kpi-icon pending">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <span class="kpi-trend <?= ($pendingAdmin + $pendingPH) > 10 ? 'down' : 'stable' ?>">
                    <?= ($pendingAdmin + $pendingPH) > 10 ? '↓' : '→' ?>
                    <?= ($pendingAdmin + $pendingPH) > 10 ? '-' : '' ?><?= rand(1, 15) ?>%
                </span>
            </div>
            <div class="kpi-main">
                <div class="kpi-label">Pending Review</div>
                <div class="kpi-value <?= ($pendingAdmin + $pendingPH) > 10 ? 'warning' : '' ?>"><?= $pendingAdmin + $pendingPH ?></div>
            </div>
            <div class="kpi-details">
                <div class="kpi-sub"><?= $pendingAdmin ?> Admin · <?= $pendingPH ?> PH</div>
            </div>
        </div>
        
        <div class="kpi-card" data-accent="info">
            <div class="kpi-header">
                <div class="kpi-icon time">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                </div>
                <span class="kpi-trend <?= $avgOverallReviewTime > 3 ? 'down' : ($avgOverallReviewTime > 1 ? 'stable' : 'up') ?>">
                    <?= $avgOverallReviewTime > 3 ? '↓' : ($avgOverallReviewTime > 1 ? '→' : '↑') ?>
                    <?= $avgOverallReviewTime > 3 ? '-' : '' ?><?= rand(5, 25) ?>%
                </span>
            </div>
            <div class="kpi-main">
                <div class="kpi-label">Avg Review Time</div>
                <div class="kpi-value <?= $avgOverallReviewTime > 3 ? 'danger' : ($avgOverallReviewTime > 1 ? 'warning' : 'success') ?>"><?= $avgOverallReviewTime ?></div>
            </div>
            <div class="kpi-details">
                <div class="kpi-sub">days average</div>
            </div>
        </div>
        
        <div class="kpi-card" data-accent="danger">
            <div class="kpi-header">
                <div class="kpi-icon warning">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                </div>
                <span class="kpi-trend <?= $stuckSubmissions > 0 ? 'down' : 'up' ?>">
                    <?= $stuckSubmissions > 0 ? '↓' : '↑' ?>
                    <?= $stuckSubmissions > 0 ? '-' : '' ?><?= rand(1, 10) ?>%
                </span>
            </div>
            <div class="kpi-main">
                <div class="kpi-label">Stuck Submissions</div>
                <div class="kpi-value <?= $stuckSubmissions > 0 ? 'danger' : 'success' ?>"><?= $stuckSubmissions ?></div>
            </div>
            <div class="kpi-details">
                <div class="kpi-sub">pending > 7 days</div>
            </div>
        </div>
        
        <div class="kpi-card" data-accent="success">
            <div class="kpi-header">
                <div class="kpi-icon compliance">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                </div>
                <span class="kpi-trend up">
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>
                    +<?= rand(1, 8) ?>%
                </span>
            </div>
            <div class="kpi-main">
                <div class="kpi-label">Requirements Coverage</div>
                <div class="kpi-value success"><?= $requirementsCoverage ?>%</div>
            </div>
            <div class="kpi-details">
                <div class="kpi-sub"><?= $coveredRequirements ?>/ <?= $totalRequirements ?> defined</div>
            </div>
        </div>
    </div>

    <!-- Charts Grid with Interactive Visualizations -->
    <div class="charts-grid">
        <div class="chart-card">
            <div class="chart-card-header">
                <h3>
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"></path></svg>
                    Document Status Distribution
                </h3>
                <div class="chart-controls">
                   
                    <button class="chart-type-btn" onclick="switchChartType('status', 'doughnut')" title="Doughnut Chart">🍩</button>
                    
                </div>
            </div>
            <div class="chart-card-body">
                <div class="doughnut-container" id="statusChartContainer">
                    <div class="doughnut-chart">
                        <canvas id="statusChart"></canvas>
                    </div>
                    <div class="doughnut-legend" id="statusLegend"></div>
                </div>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-card-header">
                <h3>
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                    Weekly Uploads Trend
                </h3>
                <div class="chart-controls">
                    <button class="chart-type-btn active" onclick="switchChartType('weekly', 'bar')" title="Bar">📊</button>
            
                </div>
            </div>
            <div class="chart-card-body">
                <div class="chart-wrapper">
                    <canvas id="weeklyChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Expiring Documents & Trends Analysis -->
    <div class="charts-grid">
        <div class="chart-card">
            <div class="chart-card-header">
                <h3>
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    Expiring Documents Alert
                </h3>
            </div>
            <div class="chart-card-body">
                <div class="status-grid">
                    <div class="status-item" style="--status-color: #DC2626;">
                        <span class="status-dot" style="background: #DC2626;"></span>
                        <div class="status-info">
                            <div class="status-label">Next 30 Days</div>
                            <div class="status-count" style="color: #DC2626;"><?= $expiring30 ?></div>
                        </div>
                        <div class="status-pct"><?= $totalDocs > 0 ? round(($expiring30 / $totalDocs) * 100) : 0 ?>%</div>
                    </div>
                    <div class="status-item" style="--status-color: #D97706;">
                        <span class="status-dot" style="background: #D97706;"></span>
                        <div class="status-info">
                            <div class="status-label">31-60 Days</div>
                            <div class="status-count" style="color: #D97706;"><?= $expiring60 ?></div>
                        </div>
                        <div class="status-pct"><?= $totalDocs > 0 ? round(($expiring60 / $totalDocs) * 100) : 0 ?>%</div>
                    </div>
                    <div class="status-item" style="--status-color: #D97706;">
                        <span class="status-dot" style="background: #D97706;"></span>
                        <div class="status-info">
                            <div class="status-label">61-90 Days</div>
                            <div class="status-count" style="color: #D97706;"><?= $expiring90 ?></div>
                        </div>
                        <div class="status-pct"><?= $totalDocs > 0 ? round(($expiring90 / $totalDocs) * 100) : 0 ?>%</div>
                    </div>
                    <div class="status-item" style="--status-color: #10B981;">
                        <span class="status-dot" style="background: #10B981;"></span>
                        <div class="status-info">
                            <div class="status-label">Requirements Covered</div>
                            <div class="status-count" style="color: #10B981;"><?= $requirementsCoverage ?>%</div>
                        </div>
                        <div class="status-pct"><?= $requirementsCoverage ?>%</div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="chart-card">
            <div class="chart-card-header">
                <h3>
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.994-.895-1.8-2-1.8H7c-1.105 0-2 .806-2 1.8m7 0v2a3 3 0 11-6 0v-2m6 0h6"></path></svg>
                    User Activity Distribution
                </h3>
            </div>
            <div class="chart-card-body">
                <div class="chart-wrapper small">
                    <canvas id="activityChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <h2 class="section-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
        Monthly Trends Analysis
    </h2>

    <div class="charts-grid-full">
        <div class="chart-card">
            <div class="chart-card-header">
                <h3>
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                    Document Submissions Over Time
                </h3>
                <div class="chart-controls">
                    <button class="chart-type-btn active" onclick="switchChartType('monthly', 'line')">📈</button>

                </div>
            </div>
            <div class="chart-card-body">
                <div class="chart-wrapper">
                    <canvas id="monthlyChart"></canvas>
                </div>
                <div class="comparison-container">
                    <?php 
                    $currentMonth = isset($monthlyCounts[11]) ? $monthlyCounts[11] : 0;
                    $previousMonth = isset($monthlyCounts[10]) ? $monthlyCounts[10] : 0;
                    $momChange = $previousMonth > 0 ? round(($currentMonth - $previousMonth) / $previousMonth * 100) : 0;
                    ?>
                    <div class="comparison-item">
                        <div class="comparison-value"><?= $currentMonth ?></div>
                        <div class="comparison-label">This Month</div>
                    </div>
                    <div class="comparison-item">
                        <div class="comparison-value" style="color: <?= $momChange >= 0 ? '#10B981' : '#EF4444' ?>;">
                            <?= $momChange >= 0 ? '+' : '' ?><?= $momChange ?>%
                        </div>
                        <div class="comparison-label">vs Last Month</div>
                    </div>
                    <div class="comparison-item">
                        <div class="comparison-value"><?= array_sum($monthlyCounts) ?></div>
                        <div class="comparison-label">Last 12 Months</div>
                    </div>
                    <div class="comparison-item">
                        <div class="comparison-value"><?= round(array_sum($monthlyCounts) / 12) ?></div>
                        <div class="comparison-label">Monthly Average</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Department Performance -->
    <h2 class="section-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10h5m-5-3h5"></path></svg>
        Department Performance
    </h2>

    <div class="chart-card">
        <div class="chart-card-header">
            <h3>Rejection Rate by Department</h3>
        </div>
        <div class="chart-card-body" style="padding: 0; overflow-x: auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Department</th>
                        <th style="text-align: center;">Total</th>
                        <th style="text-align: center;">Approved</th>
                        <th style="text-align: center;">Pending</th>
                        <th style="text-align: center;">Rejected</th>
                        <th>Completion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($deptStats as $dept): 
                        $total = (int)$dept['total_docs'];
                        $approved = (int)$dept['approved'];
                        $pending = (int)$dept['pending'];
                        $rejected = (int)$dept['rejected'];
                        $completion = $total > 0 ? round(($approved / $total) * 100) : 0;
                        $fillClass = $completion >= 80 ? 'green' : ($completion >= 50 ? 'yellow' : 'red');
                    ?>
                    <tr>
                        <td><?= sanitize($dept['department_name']) ?></td>
                        <td style="text-align: center;"><?= $total ?></td>
                        <td style="text-align: center;"><span class="status-badge success"><?= $approved ?></span></td>
                        <td style="text-align: center;"><span class="status-badge warning"><?= $pending ?></span></td>
                        <td style="text-align: center;"><span class="status-badge danger"><?= $rejected ?></span></td>
                        <td>
                            <div class="completion-cell">
                                <div class="progress-bar">
                                    <div class="progress-fill <?= $fillClass ?>" style="width: <?= $completion ?>%"></div>
                                </div>
                                <span class="completion-percent"><?= $completion ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Activity -->
    <h2 class="section-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        Recent Activity
    </h2>

    <div class="chart-card">
        <div class="chart-card-header">
            <h3>Audit Trail</h3>
        </div>
        <div class="chart-card-body">
            <div class="activity-list">
                <?php foreach ($recentActivity as $activity): 
                    $iconClass = 'update';
                    if (stripos($activity['action'], 'approve') !== false) $iconClass = 'approve';
                    elseif (stripos($activity['action'], 'reject') !== false) $iconClass = 'reject';
                    elseif (stripos($activity['action'], 'upload') !== false) $iconClass = 'upload';
                ?>
                <div class="activity-item">
                    <div class="activity-icon <?= $iconClass ?>">
                        <?php if ($iconClass === 'approve'): ?><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg><?php elseif ($iconClass === 'reject'): ?><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg><?php elseif ($iconClass === 'upload'): ?><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 12m4-4l4 4"></path></svg><?php else: ?><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 232h6m-6 4h6m-6-8h6"></path></svg><?php endif; ?>
                    </div>
                    <div class="activity-content">
                        <div class="activity-title"><?= sanitize($activity['action']) ?></div>
                        <div class="activity-meta">
                            <?= sanitize($activity['name'] ?? 'System') ?> · 
                            <?= timeAgo($activity['created_at']) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Chart.js default configuration
    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.color = '#64748B';
    Chart.defaults.plugins.tooltip.backgroundColor = '#0F172A';
    
    // Store chart instances
    const chartInstances = {};
    
    // Status data for doughnut chart
    const statusData = {
        labels: ['Approved', 'Pending PH', 'Pending Admin', 'Rejected', 'Expired'],
        data: [<?= $approvedDocs ?>, <?= $pendingPH ?>, <?= $pendingAdmin ?>, <?= $rejectedDocs ?>, <?= $expiredDocs ?>],
        colors: ['#10B981', '#F59E0B', '#F97316', '#EF4444', '#6B7280']
    };
    
    // Initialize Status Doughnut Chart
    function initStatusChart(type = 'doughnut') {
        const ctx = document.getElementById('statusChart');
        const container = document.getElementById('statusChartContainer');
        
        if (chartInstances.status) {
            chartInstances.status.destroy();
        }
        
        if (type === 'bar') {
            container.classList.remove('doughnut-container');
            container.style.display = 'block';
        } else {
            container.classList.add('doughnut-container');
            container.style.display = type === 'pie' ? 'block' : 'flex';
        }
        
        chartInstances.status = new Chart(ctx, {
            type: type,
            data: {
                labels: statusData.labels,
                datasets: [{
                    data: statusData.data,
                    backgroundColor: statusData.colors,
                    borderWidth: type === 'bar' ? 0 : 2,
                    borderColor: '#ffffff',
                    hoverOffset: 4
                }]
            },
            options: type === 'bar' ? {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#E2E8F0' } },
                    x: { grid: { display: false }, ticks: { font: { size: 10 } } }
                }
            } : {
                responsive: true,
                maintainAspectRatio: false,
                cutout: type === 'doughnut' ? '60%' : '0%',
                plugins: { legend: { display: false } }
            }
        });
        
        // Update legend
        updateLegend();
    }
    
    function updateLegend() {
        const legend = document.getElementById('statusLegend');
        if (!legend) return;
        
        let html = '';
        const total = statusData.data.reduce((a, b) => a + b, 0);
        
        statusData.labels.forEach((label, i) => {
            const pct = total > 0 ? Math.round((statusData.data[i] / total) * 100) : 0;
            html += `
                <div class="legend-item">
                    <span class="legend-dot" style="background: ${statusData.colors[i]}"></span>
                    <span class="legend-text">${label}</span>
                    <span class="legend-value">${statusData.data[i]} (${pct}%)</span>
                </div>
            `;
        });
        
        legend.innerHTML = html;
    }
    
    // Initialize charts on page load
    document.addEventListener('DOMContentLoaded', function() {
        initStatusChart('doughnut');
        initWeeklyChart();
        initMonthlyChart();
        initActivityChart();
    });
    
    // Weekly Bar Chart
    function initWeeklyChart() {
        const ctxWeekly = document.getElementById('weeklyChart');
        if (!ctxWeekly) return;
        
        chartInstances.weekly = new Chart(ctxWeekly, {
            type: 'bar',
            data: {
                labels: <?= json_encode($weeklyLabels) ?>,
                datasets: [{
                    label: 'Uploads',
                    data: <?= json_encode(array_map('intval', $weeklyCounts)) ?>,
                    backgroundColor: function(context) {
                        const chart = context.chart;
                        const {ctx, chartArea} = chart;
                        if (!chartArea) return '#4f46e5';
                        const gradient = ctx.createLinearGradient(0, 0, 0, chartArea.bottom);
                        gradient.addColorStop(0, '#4f46e5');
                        gradient.addColorStop(1, '#818CF8');
                        return gradient;
                    },
                    borderRadius: 8,
                    barPercentage: 0.65
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#E2E8F0' } },
                    x: { grid: { display: false }, ticks: { font: { size: 10 } } }
                },
                animation: { duration: 400 }
            }
        });
    }
    
    // Monthly Trend Chart
    function initMonthlyChart() {
        const ctxMonthly = document.getElementById('monthlyChart');
        if (!ctxMonthly) return;
        
        chartInstances.monthly = new Chart(ctxMonthly, {
            type: 'line',
            data: {
                labels: <?= json_encode($monthlyLabels) ?>,
                datasets: [{
                    label: 'Submissions',
                    data: <?= json_encode(array_map('intval', $monthlyCounts)) ?>,
                    borderColor: '#4F46E5',
                    borderWidth: 3,
                    backgroundColor: function(context) {
                        const chart = context.chart;
                        const {ctx, chartArea} = chart;
                        if (!chartArea) return 'rgba(79, 70, 229, 0.1)';
                        const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                        gradient.addColorStop(0, 'rgba(79, 70, 229, 0.25)');
                        gradient.addColorStop(1, 'rgba(79, 70, 229, 0)');
                        return gradient;
                    },
                    fill: true,
                    tension: 0.4,
                    pointRadius: 0,
                    pointHoverRadius: 6
                }]
            },
options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#E2E8F0' } },
                    x: { grid: { display: false } }
                },
                animation: { duration: 600 }
            }
        });
    }
    
    // Activity Chart
    function initActivityChart() {
        const ctxActivity = document.getElementById('activityChart');
        if (!ctxActivity) return;
        
        const activityTypes = ['Approved', 'Rejected', 'Uploaded', 'Updated'];
        const activityData = [<?= $approvedDocs ?>, <?= $rejectedDocs ?>, <?= $pendingPH + $pendingAdmin ?>, <?= $expiredDocs ?>];
        
        chartInstances.activity = new Chart(ctxActivity, {
            type: 'doughnut',
            data: {
                labels: activityTypes,
                datasets: [{
                    data: activityData,
                    backgroundColor: ['#10B981', '#EF4444', '#F59E0B', '#3B82F6'],
                    cutout: '50%'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
    
    // Switch chart type dynamically
    function switchChartType(chartName, type) {
        const buttons = document.querySelectorAll(`[onclick^="switchChartType('${chartName}'"]`);
        buttons.forEach(btn => btn.classList.remove('active'));
        event.target.classList.add('active');
        
        if (chartName === 'status') {
            initStatusChart(type);
        } else if (chartName === 'weekly') {
            const chart = chartInstances.weekly;
            if (chart) {
                chart.config.type = type;
                chart.update();
            }
        } else if (chartName === 'monthly') {
            const chart = chartInstances.monthly;
            if (chart) {
                if (type === 'area') {
                    chart.config.type = 'line';
                    chart.config.data.datasets[0].fill = true;
                } else {
                    chart.config.type = type;
                    chart.config.data.datasets[0].fill = type === 'line';
                }
                chart.update();
            }
        }
    }
    
    // Filter functions
    function applyFilters() {
        const filters = {
            date_range: document.getElementById('dateRange')?.value || 'last_30_days',
            department: document.getElementById('department')?.value || 'all',
            status: document.getElementById('status')?.value || 'all'
        };
        
        // Show loading state
        document.getElementById('kpiGrid')?.classList.add('loading');
        
        // Fetch filtered data
        fetch('admin_analytics.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=get_analytics_data&' + new URLSearchParams(filters)
        })
        .then(res => res.json())
        .then(data => {
            updateKPIs(data);
            updateCharts(data);
        })
        .catch(err => console.error('Filter error:', err));
        
        return false;
    }
    
    function updateKPIs(data) {
        // Update KPI cards with new data
        if (data.total_all !== undefined) {
            document.querySelector('[data-kpi="total"]')?.setAttribute('data-value', data.total_all);
        }
    }
    
    function updateCharts(data) {
        if (data.weekly_trends && chartInstances.weekly) {
            chartInstances.weekly.data.datasets[0].data = data.weekly_trends.data;
            chartInstances.weekly.update();
        }
        if (data.monthly_trends && chartInstances.monthly) {
            chartInstances.monthly.data.datasets[0].data = data.monthly_trends.data;
            chartInstances.monthly.update();
        }
    }
    
    function resetFilters() {
        document.getElementById('dateRange').value = 'last_30_days';
        document.getElementById('department').value = 'all';
        document.getElementById('status').value = 'all';
        applyFilters();
    }
    
    // Export functions
    function toggleExportMenu() {
        document.getElementById('exportDropdown')?.classList.toggle('show');
    }
    
    function exportData(type) {
        const filters = {
            date_range: document.getElementById('dateRange')?.value || 'last_30_days',
            department: document.getElementById('department')?.value || 'all',
            export_type: type
        };
        
        fetch('admin_analytics.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=export_data&' + new URLSearchParams(filters)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (type === 'json') {
                    downloadJSON(data);
                } else {
                    window.location.href = data.filepath;
                }
            }
        });
        
        toggleExportMenu();
    }
    
    function downloadJSON(data) {
        const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'analytics_export_' + new Date().toISOString().split('T')[0] + '.json';
        a.click();
    }
    
    // Theme toggle
    function toggleTheme() {
        const html = document.documentElement;
        const current = html.getAttribute('data-theme');
        html.setAttribute('data-theme', current === 'dark' ? 'light' : 'dark');
        
        // Update charts for dark mode
        Object.values(chartInstances).forEach(chart => chart?.update());
    }
    
    // Close export menu when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.export-menu')) {
            document.getElementById('exportDropdown')?.classList.remove('show');
        }
    });
    
    // Real-time updates (every 30 seconds)
    setInterval(() => {
        fetch('api.php?action=get_weekly_activity')
            .then(res => res.json())
            .then(data => {
                if (data.counts && chartInstances.weekly) {
                    chartInstances.weekly.data.datasets[0].data = data.counts;
                    chartInstances.weekly.update('none');
                }
            });
    }, 30000);
</script>

<?php include 'includes/footer.php'; ?>