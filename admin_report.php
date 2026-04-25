<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
define('CHED_APP', true);
require_once 'config.php';
requireAdmin();

// -------------------------------------------------------------------
// Define secure output escaping function (was missing!)
// -------------------------------------------------------------------
if (!function_exists('sanitize')) {
    /**
     * Safely escape HTML output to prevent XSS.
     * @param string|null $string
     * @return string
     */
    function sanitize(?string $string): string {
        return htmlspecialchars($string ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

// -------------------------------------------------------------------
// PHPWord Export Handling (MUST be before any output)
// -------------------------------------------------------------------
if (isset($_GET['export_report'])) {
    require_once 'vendor/autoload.php';
    if (!class_exists('PhpOffice\PhpWord\PhpWord')) {
        die('PHPWord library not found. Please run "composer require phpoffice/phpword".');
    }

    $reportType = $_GET['export_report'];
    $allowedReports = ['all_documents', 'by_requirements', 'by_department', 'by_validity', 'archived', 'expiring_expired'];
    if (!in_array($reportType, $allowedReports)) {
        die('Invalid report type.');
    }

    $phpWord = new \PhpOffice\PhpWord\PhpWord();
    $section = $phpWord->addSection();
    $section->addTitle('Compliance Report - ' . ucfirst(str_replace('_', ' ', $reportType)), 1);
    $section->addText('Generated on: ' . date('F j, Y, g:i a'), array('size' => 10));

    $addTable = function ($headers, $rows, $section) {
        if (empty($rows)) {
            $section->addText('No data available.');
            return;
        }
        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 80]);
        $table->addRow();
        foreach ($headers as $header) {
            $table->addCell(2000)->addText($header, ['bold' => true]);
        }
        foreach ($rows as $row) {
            $table->addRow();
            foreach ($row as $cell) {
                $table->addCell()->addText((string)$cell);
            }
        }
    };

    switch ($reportType) {
        case 'all_documents':
            $stmt = $pdo->query("
                SELECT d.title, d.document_type, d.category, dep.department_name, d.upload_date, d.expiry_date, d.archived
                FROM documents d
                LEFT JOIN departments dep ON d.department_id = dep.id
                ORDER BY d.upload_date DESC
            ");
            $rows = [];
            while ($row = $stmt->fetch()) {
                $rows[] = [
                    $row['title'],
                    $row['document_type'],
                    $row['category'] ?: 'Uncategorized',
                    $row['department_name'] ?: 'None',
                    date('Y-m-d', strtotime($row['upload_date'])),
                    $row['expiry_date'] ?: 'N/A',
                    $row['archived'] ? 'Archived' : 'Active'
                ];
            }
            $addTable(['Title', 'Type', 'Category', 'Department', 'Upload Date', 'Expiry Date', 'Status'], $rows, $section);
            break;

        case 'by_requirements':
            $stmt = $pdo->query("
                SELECT COALESCE(NULLIF(category, ''), 'Uncategorized') as category, COUNT(*) as count
                FROM documents
                GROUP BY COALESCE(NULLIF(category, ''), 'Uncategorized')
                ORDER BY count DESC
            ");
            $categories = $stmt->fetchAll();
            $section->addTitle('Summary by Category', 2);
            $summaryRows = [];
            foreach ($categories as $cat) {
                $summaryRows[] = [$cat['category'], $cat['count']];
            }
            $addTable(['Category', 'Document Count'], $summaryRows, $section);

            foreach ($categories as $cat) {
                $catName = $cat['category'];
                $section->addTitle($catName, 3);
                if ($catName === 'Uncategorized') {
                    $stmtDet = $pdo->prepare("
                        SELECT title, document_type, department_id
                        FROM documents
                        WHERE category IS NULL OR category = ''
                        ORDER BY title
                    ");
                    $stmtDet->execute();
                } else {
                    $stmtDet = $pdo->prepare("
                        SELECT title, document_type, department_id
                        FROM documents
                        WHERE category = :cat
                        ORDER BY title
                    ");
                    $stmtDet->execute([':cat' => $catName]);
                }
                $detailRows = [];
                while ($doc = $stmtDet->fetch()) {
                    $dept = $pdo->prepare("SELECT department_name FROM departments WHERE id = ?");
                    $dept->execute([$doc['department_id']]);
                    $deptName = $dept->fetchColumn() ?: 'None';
                    $detailRows[] = [$doc['title'], $doc['document_type'], $deptName];
                }
                if (!empty($detailRows)) {
                    $addTable(['Title', 'Type', 'Department'], $detailRows, $section);
                } else {
                    $section->addText('No documents in this category.');
                }
            }
            break;

        case 'by_department':
            $stmt = $pdo->query("
                SELECT d.id, d.department_name, COUNT(doc.id) as count
                FROM departments d
                LEFT JOIN documents doc ON d.id = doc.department_id
                GROUP BY d.id
                ORDER BY count DESC, d.department_name
            ");
            $deptSummary = [];
            while ($row = $stmt->fetch()) {
                $deptSummary[] = [$row['department_name'], $row['count']];
            }
            $addTable(['Department', 'Document Count'], $deptSummary, $section);

            $stmtDeptList = $pdo->query("
                SELECT d.department_name, doc.title, doc.document_type, doc.category, doc.expiry_date
                FROM departments d
                LEFT JOIN documents doc ON d.id = doc.department_id
                ORDER BY d.department_name, doc.title
            ");
            $currentDept = null;
            $deptRows = [];
            while ($row = $stmtDeptList->fetch()) {
                if ($currentDept !== $row['department_name']) {
                    if ($currentDept !== null && !empty($deptRows)) {
                        $section->addTitle($currentDept, 3);
                        $addTable(['Title', 'Type', 'Category', 'Expiry Date'], $deptRows, $section);
                        $deptRows = [];
                    }
                    $currentDept = $row['department_name'];
                }
                if ($row['title']) {
                    $deptRows[] = [
                        $row['title'],
                        $row['document_type'],
                        $row['category'] ?: 'Uncategorized',
                        $row['expiry_date'] ?: 'N/A'
                    ];
                }
            }
            if (!empty($deptRows)) {
                $section->addTitle($currentDept, 3);
                $addTable(['Title', 'Type', 'Category', 'Expiry Date'], $deptRows, $section);
            }
            break;

        case 'by_validity':
            $today = date('Y-m-d');
            $twoDays = date('Y-m-d', strtotime('+2 days'));

            // Active
            $stmt = $pdo->prepare("
                SELECT title, document_type, category, department_id, expiry_date
                FROM documents
                WHERE archived = 0 AND (expiry_date >= :today OR expiry_date IS NULL)
                ORDER BY title
            ");
            $stmt->execute([':today' => $today]);
            $activeRows = [];
            while ($row = $stmt->fetch()) {
                $dept = $pdo->prepare("SELECT department_name FROM departments WHERE id = ?");
                $dept->execute([$row['department_id']]);
                $activeRows[] = [
                    $row['title'],
                    $row['document_type'],
                    $row['category'] ?: 'Uncategorized',
                    $dept->fetchColumn() ?: 'None',
                    $row['expiry_date'] ?: 'No Expiry'
                ];
            }
            $section->addTitle('Active Documents', 2);
            $addTable(['Title', 'Type', 'Category', 'Department', 'Expiry Date'], $activeRows, $section);

            // Expiring
            $stmt = $pdo->prepare("
                SELECT title, document_type, category, department_id, expiry_date
                FROM documents
                WHERE archived = 0 AND expiry_date >= :today AND expiry_date <= :twoDays
                ORDER BY expiry_date
            ");
            $stmt->execute([':today' => $today, ':twoDays' => $twoDays]);
            $expiringRows = [];
            while ($row = $stmt->fetch()) {
                $dept = $pdo->prepare("SELECT department_name FROM departments WHERE id = ?");
                $dept->execute([$row['department_id']]);
                $expiringRows[] = [
                    $row['title'],
                    $row['document_type'],
                    $row['category'] ?: 'Uncategorized',
                    $dept->fetchColumn() ?: 'None',
                    $row['expiry_date']
                ];
            }
            $section->addTitle('Expiring Within 2 Days', 2);
            $addTable(['Title', 'Type', 'Category', 'Department', 'Expiry Date'], $expiringRows, $section);

            // Expired
            $stmt = $pdo->prepare("
                SELECT title, document_type, category, department_id, expiry_date
                FROM documents
                WHERE archived = 0 AND expiry_date < :today
                ORDER BY expiry_date DESC
            ");
            $stmt->execute([':today' => $today]);
            $expiredRows = [];
            while ($row = $stmt->fetch()) {
                $dept = $pdo->prepare("SELECT department_name FROM departments WHERE id = ?");
                $dept->execute([$row['department_id']]);
                $expiredRows[] = [
                    $row['title'],
                    $row['document_type'],
                    $row['category'] ?: 'Uncategorized',
                    $dept->fetchColumn() ?: 'None',
                    $row['expiry_date']
                ];
            }
            $section->addTitle('Expired Documents', 2);
            $addTable(['Title', 'Type', 'Category', 'Department', 'Expiry Date'], $expiredRows, $section);
            break;

        case 'archived':
            $stmt = $pdo->query("
                SELECT d.title, d.document_type, d.category, dep.department_name, d.upload_date, d.expiry_date
                FROM documents d
                LEFT JOIN departments dep ON d.department_id = dep.id
                WHERE d.archived = 1 AND d.status = 'approved_admin'
                ORDER BY d.upload_date DESC
            ");
            $rows = [];
            while ($row = $stmt->fetch()) {
                $rows[] = [
                    $row['title'],
                    $row['document_type'],
                    $row['category'] ?: 'Uncategorized',
                    $row['department_name'] ?: 'None',
                    date('Y-m-d', strtotime($row['upload_date'])),
                    $row['expiry_date'] ?: 'N/A'
                ];
            }
            $addTable(['Title', 'Type', 'Category', 'Department', 'Upload Date', 'Expiry Date'], $rows, $section);
            break;

        case 'expiring_expired':
            $today = date('Y-m-d');
            $twoDays = date('Y-m-d', strtotime('+2 days'));
            $stmt = $pdo->prepare("
                SELECT d.title, d.document_type, d.category, dep.department_name, d.expiry_date,
                       CASE
                           WHEN d.expiry_date < :today THEN 'Expired'
                           ELSE 'Expiring'
                       END as validity_status
                FROM documents d
                LEFT JOIN departments dep ON d.department_id = dep.id
                WHERE d.archived = 0 AND (d.expiry_date < :today OR (d.expiry_date >= :today AND d.expiry_date <= :twoDays))
                ORDER BY d.expiry_date ASC
            ");
            $stmt->execute([':today' => $today, ':twoDays' => $twoDays]);
            $rows = [];
            while ($row = $stmt->fetch()) {
                $rows[] = [
                    $row['title'],
                    $row['document_type'],
                    $row['category'] ?: 'Uncategorized',
                    $row['department_name'] ?: 'None',
                    $row['expiry_date'],
                    $row['validity_status']
                ];
            }
            $addTable(['Title', 'Type', 'Category', 'Department', 'Expiry Date', 'Status'], $rows, $section);
            break;
    }

    $filename = 'compliance_report_' . $reportType . '_' . date('Ymd_His') . '.docx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $objWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
    $objWriter->save('php://output');
    exit;
}

$pageTitle = 'Compliance Reports';
include 'includes/header.php';

// -------------------------------------------------------------------
// Helper Functions & Stats
// -------------------------------------------------------------------
function getReportStats($pdo) {
    $stats = [];
    $stats['total_documents'] = $pdo->query("SELECT COUNT(*) FROM documents")->fetchColumn();
    $stats['archived_count'] = $pdo->query("SELECT COUNT(*) FROM documents WHERE archived = 1 AND status = 'approved_admin'")->fetchColumn();
    $stats['active_count'] = $pdo->query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND (expiry_date IS NULL OR expiry_date > DATE_ADD(CURDATE(), INTERVAL 2 DAY))")->fetchColumn();
    $stats['expiring_count'] = $pdo->query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 2 DAY)")->fetchColumn();
    $stats['expired_count'] = $pdo->query("SELECT COUNT(*) FROM documents WHERE archived = 0 AND expiry_date < CURDATE()")->fetchColumn();
    return $stats;
}

// Get enhanced data for overview dashboard
$categoryStats = $pdo->query("
    SELECT COALESCE(NULLIF(category, ''), 'Uncategorized') as category, COUNT(*) as count 
    FROM documents 
    GROUP BY COALESCE(NULLIF(category, ''), 'Uncategorized') 
    ORDER BY count DESC
")->fetchAll(PDO::FETCH_ASSOC);

$deptStats = $pdo->query("
    SELECT d.id, d.department_name, COUNT(doc.id) as count 
    FROM departments d 
    LEFT JOIN documents doc ON d.id = doc.department_id 
    GROUP BY d.id 
    ORDER BY count DESC
")->fetchAll(PDO::FETCH_ASSOC);

$recentExpiring = $pdo->query("
    SELECT d.title, COALESCE(dep.department_name, 'Unassigned') as department_name, d.expiry_date, d.id
    FROM documents d
    LEFT JOIN departments dep ON d.department_id = dep.id
    WHERE d.archived = 0 AND d.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ORDER BY d.expiry_date ASC
    LIMIT 10
")->fetchAll();

$recentUploads = $pdo->query("
    SELECT d.title, d.document_type, dep.department_name, d.upload_date, d.id
    FROM documents d
    LEFT JOIN departments dep ON d.department_id = dep.id
    ORDER BY d.upload_date DESC
    LIMIT 8
")->fetchAll();

$stats = getReportStats($pdo);

ob_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Compliance Reports Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: linear-gradient(135deg, #F1F5F9 0%, #E2E8F0 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: #0F172A;
            line-height: 1.6;
            min-height: 100vh;
        }

        .report-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0.05rem;
        }

        /* Page Header */
        .page-header {
            margin-bottom: 2rem;
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 800;
            color: #0F172A;
            letter-spacing: -0.025em;
            display: flex;
            align-items: center;
            gap: 0.625rem;
        }

        .page-title svg { width: 28px; height: 28px; color: #4F46E5; }

        .page-subtitle {
            color: #64748B;
            font-size: 0.9rem;
            margin-top: 0.375rem;
            font-weight: 500;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.75rem;
        }

        .stat-card {
            background: #FFFFFF;
            border-radius: 1rem;
            padding: 1.25rem;
            border: 1px solid #E2E8F0;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px -8px rgba(0, 0, 0, 0.12);
            border-color: #CBD5E1;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 0.875rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .stat-icon svg { width: 22px; height: 22px; }

        .stat-info h3 {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.045em;
            color: #64748B;
            margin-bottom: 0.25rem;
        }

        .stat-number {
            font-size: 1.75rem;
            font-weight: 800;
            color: #0F172A;
            line-height: 1.2;
            letter-spacing: -0.02em;
        }

        /* Export Toolbar */
        .export-toolbar {
            background: #FFFFFF;
            border-radius: 1rem;
            padding: 1rem 1.5rem;
            margin-bottom: 1.75rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            border: 1px solid #E2E8F0;
        }

        .export-group {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .export-select {
            padding: 0.5rem 2rem 0.5rem 0.875rem;
            border-radius: 0.625rem;
            border: 1px solid #CBD5E1;
            background: #FFFFFF;
            font-size: 0.85rem;
            font-weight: 500;
            color: #334155;
            cursor: pointer;
            transition: all 0.15s;
            min-width: 200px;
        }

        .export-select:hover { border-color: #94A3B8; }

        .export-select:focus {
            outline: none;
            border-color: #4F46E5;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15);
        }

        .btn-export {
            background: linear-gradient(135deg, #4F46E5, #6366F1);
            color: #FFFFFF;
            border: none;
            padding: 0.5625rem 1.25rem;
            border-radius: 0.625rem;
            font-weight: 600;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all 0.15s;
        }

        .btn-export:hover {
            background: linear-gradient(135deg, #4338CA, #4F46E5);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);
        }

        .btn-export:focus {
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.25);
        }

        .btn-export svg { width: 16px; height: 16px; }

        .export-hint {
            font-size: 0.75rem;
            color: #94A3B8;
        }

        /* Cards */
        .report-card {
            background: #FFFFFF;
            border-radius: 1rem;
            border: 1px solid #E2E8F0;
            overflow: hidden;
            margin-bottom: 1.75rem;
        }

        .card-header {
            padding: 1rem 1.5rem;
            background: #F8FAFC;
            border-bottom: 1px solid #E2E8F0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .card-header h3 {
            font-size: 1rem;
            font-weight: 700;
            color: #0F172A;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-header h3 svg { width: 20px; height: 20px; color: #64748B; }

        .search-input {
            padding: 0.5rem 1rem;
            border: 1px solid #E2E8F0;
            border-radius: 2rem;
            font-size: 0.8rem;
            width: 220px;
            transition: all 0.15s;
            color: #334155;
        }

        .search-input::placeholder { color: #94A3B8; }

        .search-input:focus {
            outline: none;
            border-color: #4F46E5;
            box-shadow: 0 0 0 3px rgba(79,70,229,0.1);
        }

        /* Data Tables */
        .data-table-wrapper { overflow-x: auto; }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }

        .data-table th {
            background: #F8FAFC;
            padding: 0.75rem 1rem;
            text-align: left;
            font-weight: 600;
            color: #475569;
            border-bottom: 1px solid #E2E8F0;
            white-space: nowrap;
        }

        .data-table th[data-sortable] {
            cursor: pointer;
            user-select: none;
            transition: background 0.15s;
        }

        .data-table th[data-sortable]:hover { background: #F1F5F9; }

        .data-table th svg {
            width: 14px;
            height: 14px;
            vertical-align: middle;
            margin-left: 0.25rem;
            opacity: 0.5;
        }

        .data-table td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #F1F5F9;
            color: #334155;
        }

        .data-table tbody tr { transition: background 0.15s; }

        .data-table tbody tr:hover { background: #F8FAFC; }

        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.625rem;
            border-radius: 9999px;
            font-size: 0.6875rem;
            font-weight: 600;
        }

        .badge-active { background: #DCFCE7; color: #166534; }
        .badge-expiring { background: #FEF9C3; color: #854D0E; }
        .badge-expired { background: #FEE2E2; color: #991B1B; }
        .badge-archived { background: #F1F5F9; color: #475569; }

        /* Group Sections */
        .group-section {
            margin-bottom: 1.5rem;
            border-bottom: 1px solid #F1F5F9;
            padding: 1rem 1.5rem;
        }

        .group-section:last-child { border-bottom: none; margin-bottom: 0; }

        .group-header {
            font-size: 0.9375rem;
            font-weight: 700;
            margin-bottom: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #1E293B;
        }

        .group-header svg { width: 18px; height: 18px; color: #64748B; }

        .group-count {
            background: #E2E8F0;
            color: #475569;
            padding: 0.125rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.6875rem;
            font-weight: 600;
        }

        /* Charts Row */
        .charts-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.75rem;
        }

        .chart-card {
            background: #FFFFFF;
            border-radius: 1rem;
            padding: 1.25rem;
            border: 1px solid #E2E8F0;
        }

        .chart-card h4 {
            font-size: 0.9375rem;
            font-weight: 600;
            color: #1E293B;
            margin-bottom: 1rem;
        }

        .chart-card canvas { max-height: 220px; width: 100%; }

        /* Recent List */
        .recent-list {
            list-style: none;
            max-height: 280px;
            overflow-y: auto;
        }

        .recent-list li {
            padding: 0.625rem 0;
            border-bottom: 1px solid #F1F5F9;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
        }

        .recent-list li:last-child { border-bottom: none; }

        .recent-list .doc-title {
            font-weight: 500;
            color: #1E293B;
            font-size: 0.8125rem;
        }

        .recent-list .doc-meta {
            font-size: 0.6875rem;
            color: #94A3B8;
            margin-top: 0.125rem;
        }

        /* Empty State */
        .empty-state {
            padding: 2rem;
            text-align: center;
            color: #94A3B8;
            font-size: 0.875rem;
        }

        /* Tab Navigation */
        .tab-nav {
            display: flex;
            gap: 0.25rem;
            padding: 0.25rem;
            background: #F1F5F9;
            border-radius: 0.75rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .tab-btn {
            padding: 0.5rem 1rem;
            border: none;
            background: transparent;
            border-radius: 0.5rem;
            font-size: 0.8125rem;
            font-weight: 600;
            color: #64748B;
            cursor: pointer;
            transition: all 0.15s;
            display: flex;
            align-items: center;
            gap: 0.375rem;
        }

        .tab-btn:hover { color: #334155; }

        .tab-btn.active {
            background: #FFFFFF;
            color: #4F46E5;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }

        .tab-btn svg { width: 16px; height: 16px; }

        .tab-content { display: none; }
        .tab-content.active { display: block; }

        /* Responsive */
        @media (max-width: 768px) {
            .report-container { padding: 1rem; }
            .page-title { font-size: 1.375rem; }
            .stats-grid { gap: 0.75rem; }
            .stat-number { font-size: 1.5rem; }
            .export-toolbar { flex-direction: column; align-items: stretch; }
            .tab-nav { overflow-x: auto; flex-wrap: nowrap; }
            .data-table { font-size: 0.75rem; }
            .data-table th, .data-table td { padding: 0.5rem 0.75rem; }
        }

        @media print {
            .no-print, .export-toolbar, .tab-nav, .stats-grid .stat-card:not(:first-child) { display: none !important; }
            body { background: #FFFFFF; }
            .report-card { break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="report-container">

    <div class="stats-grid no-print">
        <div class="stat-card">
            <div class="stat-icon" style="background:#EEF2FF; color:#4F46E5;">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
            <div class="stat-info">
                <h3>Total Documents</h3>
                <div class="stat-number"><?= number_format($stats['total_documents']) ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background:#DCFCE7; color:#10B981;">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="stat-info">
                <h3>Active Compliant</h3>
                <div class="stat-number"><?= number_format($stats['active_count']) ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background:#FEF9C3; color:#F59E0B;">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="stat-info">
                <h3>Expiring (2 days)</h3>
                <div class="stat-number"><?= number_format($stats['expiring_count']) ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background:#FEE2E2; color:#EF4444;">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div class="stat-info">
                <h3>Expired</h3>
                <div class="stat-number"><?= number_format($stats['expired_count']) ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background:#F1F5F9; color:#64748B;">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            </div>
            <div class="stat-info">
                <h3>Archived</h3>
                <div class="stat-number"><?= number_format($stats['archived_count']) ?></div>
            </div>
        </div>
    </div>

    <div class="export-toolbar no-print">
        <div class="export-group">
            <svg class="w-5 h-5" style="width:20px;height:20px;color:#64748B" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <form method="GET" id="exportForm" style="display:flex;gap:0.75rem;align-items:center;">
                <select name="export_report" class="export-select">
                    <option value="">Select Report Type</option>
                    <option value="all_documents">All Documents</option>
                    <option value="by_requirements">By Requirements (Category)</option>
                    <option value="by_department">By Department</option>
                    <option value="by_validity">By Validity</option>
                    <option value="archived">Archived Documents</option>
                    <option value="expiring_expired">Expiring & Expired</option>
                </select>
                <button type="submit" class="btn-export">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download DOCX
                </button>
            </form>
        </div>
        <span class="export-hint">Microsoft Word format</span>
    </div>

    <div class="tab-nav no-print" id="tabNav">
        <button type="button" class="tab-btn active" id="tabOverview" data-tab="overview">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"/></svg>
            Overview
        </button>
        <button type="button" class="tab-btn" id="tabDocuments" data-tab="documents">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            All Documents
        </button>
        <button type="button" class="tab-btn" id="tabCategories" data-tab="categories">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
            By Category
        </button>
        <button type="button" class="tab-btn" id="tabDepartments" data-tab="departments">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 1h6v6H9V1z"/></svg>
            By Department
        </button>
        <button type="button" class="tab-btn" id="tabValidity" data-tab="validity">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            By Validity
        </button>
        <button type="button" class="tab-btn" id="tabArchived" data-tab="archived">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            Archived
        </button>
    </div>

    <div id="overview" class="tab-content active">
        <div class="charts-row">
            <div class="chart-card">
                <h4>Documents by Category</h4>
                <canvas id="categoryChart"></canvas>
            </div>
            <div class="chart-card">
                <h4>Documents by Department</h4>
                <canvas id="deptChart"></canvas>
            </div>
            <div class="chart-card">
                <h4>Expiring Within 7 Days</h4>
                <?php if(count($recentExpiring) > 0): ?>
                <ul class="recent-list">
                    <?php foreach($recentExpiring as $exp): ?>
                    <li>
                        <div>
                            <div class="doc-title"><?= sanitize($exp['title']) ?></div>
                            <div class="doc-meta"><?= sanitize($exp['department_name'] ?? 'Unassigned') ?></div>
                        </div>
                        <span class="badge badge-expiring"><?= date('M d', strtotime($exp['expiry_date'])) ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="empty-state">No documents expiring soon</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Recently Uploaded
                </h3>
            </div>
            <div class="data-table-wrapper">
                <table class="data-table">
                    <thead><tr><th>Title</th><th>Type</th><th>Department</th><th>Upload Date</th></tr></thead>
                    <tbody>
                    <?php foreach($recentUploads as $up): ?>
                        <tr>
                            <td><?= sanitize($up['title']) ?></td>
                            <td><?= sanitize($up['document_type']) ?></td>
                            <td><?= sanitize($up['department_name'] ?? 'None') ?></td>
                            <td><?= date('Y-m-d', strtotime($up['upload_date'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="documents" class="tab-content">
        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    All Compliance Documents
                </h3>
                <input type="text" class="search-input" data-table="allDocsTable" placeholder="Search documents...">
            </div>
            <div class="data-table-wrapper">
                <table class="data-table" id="allDocsTable">
                    <thead><tr><th data-sortable>Title</th><th data-sortable>Type</th><th data-sortable>Category</th><th data-sortable>Department</th><th data-sortable>Upload Date</th><th data-sortable>Expiry</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php $stmt = $pdo->query("SELECT d.*, dep.department_name FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id ORDER BY d.upload_date DESC");
                    while($row = $stmt->fetch()): $statusClass = $row['archived'] ? 'badge-archived' : 'badge-active'; ?>
                        <tr>
                            <td><?= sanitize($row['title']) ?></td>
                            <td><?= sanitize($row['document_type']) ?></td>
                            <td><?= sanitize($row['category'] ?: 'Uncategorized') ?></td>
                            <td><?= sanitize($row['department_name'] ?: 'None') ?></td>
                            <td><?= date('Y-m-d', strtotime($row['upload_date'])) ?></td>
                            <td><?= $row['expiry_date'] ?: 'N/A' ?></td>
                            <td><span class="badge <?= $statusClass ?>"><?= $row['archived'] ? 'Archived' : 'Active' ?></span></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="categories" class="tab-content">
        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                    Documents by Category
                </h3>
            </div>
            <?php $cats = $pdo->query("SELECT COALESCE(NULLIF(category, ''), 'Uncategorized') as category, COUNT(*) as cnt FROM documents GROUP BY COALESCE(NULLIF(category, ''), 'Uncategorized') ORDER BY cnt DESC")->fetchAll();
            foreach($cats as $cat): $catName = $cat['category']; ?>
            <div class="group-section">
                <div class="group-header">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                    <?= sanitize($catName) ?>
                    <span class="group-count"><?= $cat['cnt'] ?></span>
                </div>
                <table class="data-table"><thead><tr><th>Title</th><th>Type</th><th>Department</th></tr></thead>
                <tbody><?php
                if ($catName === 'Uncategorized') $stmtCat = $pdo->prepare("SELECT d.title, d.document_type, dep.department_name FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id WHERE d.category IS NULL OR d.category = '' ORDER BY d.title");
                else $stmtCat = $pdo->prepare("SELECT d.title, d.document_type, dep.department_name FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id WHERE d.category = :cat ORDER BY d.title");
                $stmtCat->execute($catName === 'Uncategorized' ? [] : [':cat' => $catName]);
                while($doc = $stmtCat->fetch()): ?>
                    <tr><td><?= sanitize($doc['title']) ?></td><td><?= sanitize($doc['document_type']) ?></td><td><?= sanitize($doc['department_name'] ?: 'None') ?></td></tr>
                <?php endwhile; ?>
                </tbody></table>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="departments" class="tab-content">
        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 1h6v6H9V1z"/></svg>
                    Documents by Department
                </h3>
            </div>
            <?php $depts = $pdo->query("SELECT d.id, d.department_name, COUNT(doc.id) as cnt FROM departments d LEFT JOIN documents doc ON d.id = doc.department_id GROUP BY d.id ORDER BY d.department_name")->fetchAll();
            foreach($depts as $dept): ?>
            <div class="group-section">
                <div class="group-header">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 1h6v6H9V1z"/></svg>
                    <?= sanitize($dept['department_name']) ?>
                    <span class="group-count"><?= $dept['cnt'] ?></span>
                </div>
                <table class="data-table"><thead><tr><th>Title</th><th>Type</th><th>Category</th><th>Expiry</th></tr></thead>
                <tbody><?php $stmtDept = $pdo->prepare("SELECT title, document_type, category, expiry_date FROM documents WHERE department_id = ? ORDER BY title"); $stmtDept->execute([$dept['id']]); while($doc=$stmtDept->fetch()): ?>
                    <tr><td><?= sanitize($doc['title']) ?></td><td><?= sanitize($doc['document_type']) ?></td><td><?= sanitize($doc['category'] ?: 'Uncategorized') ?></td><td><?= $doc['expiry_date'] ?: 'N/A' ?></td></tr>
                <?php endwhile; ?></tbody></table>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="validity" class="tab-content">
        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    Active Documents
                </h3>
            </div>
            <table class="data-table"><thead><tr><th>Title</th><th>Department</th><th>Expiry</th></tr></thead><tbody>
            <?php $stmtActive = $pdo->query("SELECT d.title, dep.department_name, d.expiry_date FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id WHERE d.archived=0 AND (d.expiry_date IS NULL OR d.expiry_date > DATE_ADD(CURDATE(), INTERVAL 2 DAY)) ORDER BY d.title");
            while($r=$stmtActive->fetch()): ?><tr><td><?= sanitize($r['title']) ?></td><td><?= sanitize($r['department_name'] ?: 'None') ?></td><td><?= $r['expiry_date'] ?: 'No Expiry' ?></td></tr><?php endwhile; ?>
            </tbody></table>
        </div>

        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Expiring Within 2 Days
                </h3>
            </div>
            <table class="data-table"><thead><tr><th>Title</th><th>Department</th><th>Expiry</th></tr></thead><tbody>
            <?php $stmtExpiring = $pdo->query("SELECT d.title, dep.department_name, d.expiry_date FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id WHERE d.archived=0 AND d.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY) ORDER BY d.expiry_date");
            while($r=$stmtExpiring->fetch()): ?><tr><td><?= sanitize($r['title']) ?></td><td><?= sanitize($r['department_name'] ?: 'None') ?></td><td><?= $r['expiry_date'] ?></td></tr><?php endwhile; ?>
            </tbody></table>
        </div>

        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    Expired Documents (Archived)
                </h3>
            </div>
            <table class="data-table"><thead><tr><th>Title</th><th>Department</th><th>Expiry Date</th></tr></thead><tbody>
            <?php $stmtExpired = $pdo->query("SELECT d.title, dep.department_name, d.expiry_date FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id WHERE d.archived = 1 AND d.status = 'approved_admin' ORDER BY d.expiry_date DESC");
            if($stmtExpired->rowCount() > 0): while($r=$stmtExpired->fetch()): ?><tr><td><?= sanitize($r['title']) ?></td><td><?= sanitize($r['department_name'] ?: 'None') ?></td><td><?= $r['expiry_date'] ?></td></tr><?php endwhile; else: ?><tr><td colspan="3" style="text-align:center;color:#94A3B8;">No archived expired documents</td></tr><?php endif; ?>
            </tbody></table>
        </div>
    </div>

    <div id="archived" class="tab-content">
        <div class="report-card">
            <div class="card-header">
                <h3>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
                    Archived Documents
                </h3>
            </div>
            <table class="data-table"><thead><tr><th>Title</th><th>Type</th><th>Category</th><th>Department</th><th>Upload Date</th><th>Expiry</th></tr></thead><tbody>
            <?php $archStmt = $pdo->query("SELECT d.title, d.document_type, d.category, dep.department_name, d.upload_date, d.expiry_date FROM documents d LEFT JOIN departments dep ON d.department_id = dep.id WHERE d.archived=1 ORDER BY d.upload_date DESC");
            while($r=$archStmt->fetch()): ?>
                <tr>
                    <td><?= sanitize($r['title']) ?></td>
                    <td><?= sanitize($r['document_type']) ?></td>
                    <td><?= sanitize($r['category'] ?: 'Uncategorized') ?></td>
                    <td><?= sanitize($r['department_name'] ?: 'None') ?></td>
                    <td><?= date('Y-m-d', strtotime($r['upload_date'])) ?></td>
                    <td><?= $r['expiry_date'] ?: 'N/A' ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody></table>
        </div>
    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Tab Navigation
        var tabNav = document.getElementById('tabNav');
        if (tabNav) {
            tabNav.addEventListener('click', function(e) {
                var btn = e.target.closest('.tab-btn');
                if (!btn) return;
                
                var tabId = btn.getAttribute('data-tab');
                
                // Remove active from all buttons
                var allBtns = tabNav.querySelectorAll('.tab-btn');
                for (var i = 0; i < allBtns.length; i++) {
                    allBtns[i].classList.remove('active');
                }
                
                // Remove active from all content
                var allContent = document.querySelectorAll('.tab-content');
                for (var i = 0; i < allContent.length; i++) {
                    allContent[i].classList.remove('active');
                }
                
                // Add active to clicked button
                btn.classList.add('active');
                
                // Show corresponding content
                var content = document.getElementById(tabId);
                if (content) {
                    content.classList.add('active');
                }
            });
        }

        // Table Search Filter
        var searchInputs = document.querySelectorAll('.search-input');
        searchInputs.forEach(function(input) {
            input.addEventListener('keyup', function() {
                var tableId = this.getAttribute('data-table');
                var table = document.getElementById(tableId);
                if (!table) return;
                var filter = this.value.toLowerCase();
                var rows = table.querySelectorAll('tbody tr');
                for (var i = 0; i < rows.length; i++) {
                    var row = rows[i];
                    row.style.display = row.innerText.toLowerCase().includes(filter) ? '' : 'none';
                }
            });
        });

        // Table Sorting
        var sortableThs = document.querySelectorAll('.data-table th[data-sortable]');
        sortableThs.forEach(function(th) {
            th.addEventListener('click', function() {
                var table = this.closest('.data-table');
                var tbody = table.querySelector('tbody');
                var rows = Array.from(tbody.querySelectorAll('tr'));
                var index = this.cellIndex;
                var dir = this.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
                
                rows.sort(function(a, b) {
                    var aVal = a.cells[index] ? a.cells[index].innerText.trim() : '';
                    var bVal = b.cells[index] ? b.cells[index].innerText.trim() : '';
                    var aNum = parseFloat(aVal), bNum = parseFloat(bVal);
                    if (!isNaN(aNum) && !isNaN(bNum)) { aVal = aNum; bVal = bNum; }
                    if (aVal < bVal) return dir === 'asc' ? -1 : 1;
                    if (aVal > bVal) return dir === 'asc' ? 1 : -1;
                    return 0;
                });
                
                rows.forEach(function(row) { tbody.appendChild(row); });
                th.setAttribute('data-sort-dir', dir);
            });
        });

        // Charts
        try {
            var categoryLabels = <?= json_encode(array_column($categoryStats, 'category')) ?>;
            var categoryCounts = <?= json_encode(array_column($categoryStats, 'count')) ?>;
            var deptLabels = <?= json_encode(array_column($deptStats, 'department_name')) ?>;
            var deptCounts = <?= json_encode(array_column($deptStats, 'count')) ?>;
            var chartColors = ['#4F46E5', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#EC489A', '#14B8A6', '#F97316'];

            if (document.getElementById('categoryChart') && typeof Chart !== 'undefined') {
                new Chart(document.getElementById('categoryChart'), {
                    type: 'bar',
                    data: {
                        labels: categoryLabels,
                        datasets: [{ label: 'Documents', data: categoryCounts, backgroundColor: '#4F46E5', borderRadius: 6, maxBarThickness: 50 }]
                    },
                    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
                });
            }
            if (document.getElementById('deptChart') && typeof Chart !== 'undefined') {
                new Chart(document.getElementById('deptChart'), {
                    type: 'doughnut',
                    data: {
                        labels: deptLabels,
                        datasets: [{ data: deptCounts, backgroundColor: chartColors, borderWidth: 0 }]
                    },
                    options: { responsive: true, plugins: { legend: { position: 'right', labels: { boxWidth: 12, padding: 12 } } } }
                });
            }
        } catch (e) {
            console.log('Chart error:', e);
        }
    });
</script>

<?php
$content = ob_get_clean();
echo $content;
include 'includes/footer.php';
?>