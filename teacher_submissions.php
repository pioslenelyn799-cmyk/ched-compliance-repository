<?php
define('CHED_APP', true);
require_once 'config.php';
requireTeacher();

// Run migrations for ph_documents table if needed
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `admin_comment` text DEFAULT NULL");
} catch (Exception $e) {
    // Column may already exist, ignore
}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_by_admin` int(11) DEFAULT NULL");
} catch (Exception $e) {
    // Column may already exist, ignore
}
try {
    $pdo->exec("ALTER TABLE `ph_documents` ADD COLUMN `reviewed_at_admin` timestamp NULL DEFAULT NULL");
} catch (Exception $e) {
    // Column may already exist, ignore
}
try {
    $pdo->exec("ALTER TABLE `ph_documents` MODIFY COLUMN `status` enum('pending_program_head','approved_program_head','rejected_program_head','pending_admin','approved_admin','rejected_admin') NOT NULL DEFAULT 'pending_program_head'");
} catch (Exception $e) {
    // May already have the new enum values, ignore
}

$teacherId = (int)$_SESSION['user_id'];

// All versions of documents submitted by this teacher (department requirements)
$submissions = $pdo->prepare("
    SELECT d.*,
           dr.category,
           dr.document_type,
           ph.name AS ph_reviewer,
           ad.name AS admin_reviewer,
           'department' AS source_type
    FROM documents d
    JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    JOIN department_requirements dr ON tr.requirement_id = dr.id
    LEFT JOIN users ph ON d.reviewed_by_program_head = ph.id
    LEFT JOIN users ad ON d.reviewed_by_admin = ad.id
    WHERE tr.teacher_id = ?
    ORDER BY d.upload_date DESC
");
$submissions->execute([$teacherId]);
$deptSubmissions = $submissions->fetchAll();

// Filter out documents with missing files
$deptSubmissions = array_values(array_filter($deptSubmissions, function($doc) {
    $filePath = $doc['file_path'] ?? null;
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

// Also fetch PH requirement submissions
$phSubmissions = $pdo->prepare("
    SELECT pd.*,
           'PH Assignment' AS category,
           phr.title AS document_type,
           ph.name AS ph_reviewer,
           ad.name AS admin_reviewer,
           'ph' AS source_type
    FROM ph_documents pd
    JOIN teacher_ph_requirements tpr ON pd.teacher_ph_requirement_id = tpr.id
    JOIN ph_requirements phr ON tpr.ph_requirement_id = phr.id
    LEFT JOIN users ph ON pd.reviewed_by_program_head = ph.id
    LEFT JOIN users ad ON pd.reviewed_by_admin = ad.id
    WHERE tpr.teacher_id = ?
    ORDER BY pd.upload_date DESC
");
$phSubmissions->execute([$teacherId]);
$phSubmissions = $phSubmissions->fetchAll();

// Filter out ph_documents with missing files
$phSubmissions = array_values(array_filter($phSubmissions, function($doc) {
    $filePath = $doc['file_path'] ?? null;
    if (empty($filePath)) {
        return false;
    }
    $fullPath = UPLOAD_PATH . $filePath;
    return file_exists($fullPath) && is_file($fullPath);
}));

// Merge both types of submissions
$submissions = array_merge($deptSubmissions, $phSubmissions);

$statusLabels = [
    'pending_program_head' => ['Pending DH', 'badge-pending-ph'],
    'pending_admin'        => ['Pending Admin', 'badge-pending-admin'],
    'approved_admin'       => ['Approved', 'badge-approved'],
    'rejected_program_head'=> ['Rejected by DH', 'badge-rejected'],
    'rejected_admin'       => ['Rejected by Admin', 'badge-rejected'],
];
?>
<?php
$pageTitle = 'My Submissions';

ob_start();
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

:root {
    --primary: #6366f1;
    --primary-dark: #4f46e5;
    --primary-light: #e0e7ff;
    --success: #10b981;
    --success-light: #d1fae5;
    --warning: #f59e0b;
    --warning-light: #fef3c7;
    --danger: #ef4444;
    --danger-light: #fee2e2;
    --info: #06b6d4;
    --info-light: #cffafe;
    --gray-50: #f8fafc;
    --gray-100: #f1f5f9;
    --gray-200: #e2e8f0;
    --gray-300: #cbd5e1;
    --gray-400: #94a3b8;
    --gray-500: #64748b;
    --gray-600: #475569;
    --gray-700: #334155;
    --gray-800: #1e293b;
    --gray-900: #0f172a;
    --white: #ffffff;
    --border: #e2e8f0;
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
    --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
    --radius-sm: 0.5rem;
    --radius-md: 0.75rem;
    --radius-lg: 1rem;
    --radius-xl: 1.5rem;
    --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

* { box-sizing: border-box; }

body { 
    font-family: 'Plus Jakarta Sans', sans-serif; 
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 50%, #f0f4ff 100%);
    color: var(--gray-800);
    font-size: 0.875rem;
    line-height: 1.5;
}

.dashboard-container { max-width: 1200px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.25rem; padding: 1.5rem; }

@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

@keyframes scaleIn {
    from { opacity: 0; transform: scale(0.95); }
    to { opacity: 1; transform: scale(1); }
}

.animate-in { animation: fadeInUp 0.5s ease forwards; }

.page-hero {
    background: linear-gradient(135deg, #059669 0%, #10b981 50%, #34d399 100%);
    border-radius: var(--radius-xl);
    padding: 2rem;
    color: white;
    display: flex;
    align-items: center;
    gap: 1.5rem;
    position: relative;
    overflow: hidden;
    box-shadow: var(--shadow-xl), 0 0 0 1px rgba(255,255,255,0.1);
}

.page-hero::before {
    content: '';
    position: absolute;
    top: -50%; right: -20%;
    width: 400px; height: 400px;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    pointer-events: none;
}

.page-hero::after {
    content: '';
    position: absolute;
    bottom: -30%; left: 10%;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.3) 0%, transparent 70%);
    pointer-events: none;
}

.page-hero-content { position: relative; z-index: 1; flex: 1; }
.page-hero h1 { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -0.01em; }
.page-hero p { margin: 0.375rem 0 0; opacity: 0.85; font-size: 0.9rem; }
.page-hero-badge {
    background: rgba(255,255,255,0.15);
    backdrop-filter: blur(10px);
    padding: 0.5rem 1rem;
    border-radius: 9999px;
    font-size: 0.85rem;
    font-weight: 700;
    border: 1px solid rgba(255,255,255,0.2);
    position: relative;
    z-index: 1;
}

.card { 
    background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(20px);
    border-radius: var(--radius-xl); border: 1px solid rgba(226, 232, 240, 0.8);
    box-shadow: var(--shadow-md), 0 0 0 1px rgba(255,255,255,0.5);
    display: flex; flex-direction: column; overflow: hidden; transition: var(--transition);
}
.card:hover { box-shadow: var(--shadow-lg), 0 0 0 1px rgba(99, 102, 241, 0.2); }
.card-header { 
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--gray-100);
    display: flex; align-items: center; justify-content: space-between;
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
}
.card-header h3 { 
    font-size: 1rem; font-weight: 700; color: var(--gray-900); 
    display: flex; align-items: center; gap: 0.5rem; margin: 0; letter-spacing: -0.01em; 
}
.card-header h3 svg { width: 20px; height: 20px; color: var(--primary); }
.card-content { padding: 1.25rem; flex: 1; }
.card-content.no-padding { padding: 0 !important; }

.table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.data-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.data-table th { 
    background: var(--gray-50); padding: 1rem 1.25rem; text-align: left; 
    font-size: 0.7rem; font-weight: 700; text-transform: uppercase; 
    color: var(--gray-500); letter-spacing: 0.05em; 
    border-bottom: 1px solid var(--border); position: sticky; top: 0;
}
.data-table td { 
    padding: 1rem 1.25rem; border-bottom: 1px solid var(--gray-100); 
    vertical-align: middle; font-size: 0.875rem; color: var(--gray-700); 
}
.data-table tr:hover { background: var(--gray-50); }
.data-table tr:last-child td { border-bottom: none; }

.badge { 
    display: inline-flex; align-items: center; padding: 0.25rem 0.625rem; 
    border-radius: 99px; font-size: 0.7rem; font-weight: 600; letter-spacing: 0.02em; 
}
.badge-pending { background: var(--gray-100); color: var(--gray-600); }
.badge-pending-ph { background: var(--warning-light); color: #b45309; }
.badge-pending-admin { background: var(--info-light); color: #0e7490; }
.badge-approved { background: var(--success-light); color: #065f46; }
.badge-rejected { background: var(--danger-light); color: #991b1b; }

.btn { 
    display: inline-flex; align-items: center; justify-content: center; gap: 0.375rem; 
    padding: 0.5rem 1rem; border-radius: var(--radius-md); font-size: 0.8rem; 
    font-weight: 600; cursor: pointer; transition: var(--transition); 
    border: 1px solid transparent; text-decoration: none; letter-spacing: 0.01em;
}
.btn-sm { padding: 0.375rem 0.75rem; font-size: 0.7rem; }
.btn-secondary { background: var(--gray-100); color: var(--gray-700); }
.btn-secondary:hover { background: var(--gray-200); }
.btn-outline { background: transparent; border-color: var(--gray-300); color: var(--gray-700); }
.btn-outline:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }
.btn-group { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }

.empty-state { text-align: center; padding: 3rem 1.5rem; }
.empty-state svg { width: 64px; height: 64px; color: var(--gray-300); opacity: 0.5; margin-bottom: 1rem; }
.empty-state h3 { margin: 0 0 0.5rem; color: var(--gray-700); font-weight: 600; font-size: 1.1rem; }
.empty-state p { margin: 0; color: var(--gray-500); font-size: 0.9rem; }

.modal { 
    display: none; position: fixed; inset: 0; z-index: 2000; 
    background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(8px); 
    align-items: center; justify-content: center; padding: 1rem; 
}
.modal.show { display: flex; animation: fadeIn 0.2s ease; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
.modal-content { 
    background: var(--white); border-radius: var(--radius-xl); width: 100%; 
    max-width: 480px; box-shadow: var(--shadow-xl); border: 1px solid var(--gray-200);
    animation: scaleIn 0.2s ease;
}
.modal-header { 
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--gray-100); 
    display: flex; align-items: center; justify-content: space-between; 
}
.modal-header h3 { margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--gray-900); display: flex; align-items: center; gap: 0.5rem; }
.modal-header h3 svg { width: 20px; height: 20px; color: var(--primary); }
.modal-body { padding: 1.5rem; }
.close-btn { 
    background: var(--gray-100); border: none; font-size: 1.25rem; 
    color: var(--gray-600); cursor: pointer; line-height: 1; 
    width: 2rem; height: 2rem; display: flex; align-items: center; 
    justify-content: center; border-radius: var(--radius-md); transition: var(--transition);
}
.close-btn:hover { color: var(--gray-900); background: var(--gray-200); }

.form-group { margin-bottom: 1rem; }
.form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; font-size: 0.85rem; color: var(--gray-700); }

.req-doc-type { font-weight: 600; color: var(--gray-900); }
.req-category { font-size: 0.7rem; color: var(--gray-500); text-transform: uppercase; letter-spacing: 0.03em; font-weight: 600; }

@media (max-width: 768px) {
    .dashboard-container { padding: 1rem; gap: 1rem; }
    .page-hero { flex-direction: column; text-align: center; padding: 1.5rem; gap: 1rem; }
    .page-hero-badge { margin-left: 0; }
    .data-table th, .data-table td { padding: 0.75rem; font-size: 0.8125rem; }
}
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>



    <div class="card">
        <div class="card-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                All Submissions
            </h3>
        </div>
        <div class="card-content" style="padding:0;">
            <?php if (empty($submissions)): ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m6.75 12l-3-3m0 0l-3 3m3-3v6m-1.5-8H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" /></svg>
                    <h3>No Submissions Yet</h3>
                    <p>You haven't submitted any documents yet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Requirement</th>
                                <th>Version</th>
                                <th>Uploaded</th>
                                <th>Status</th>
                                <th>DH Review</th>
                                <th>Admin Review</th>
                                <th>Feedback</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($submissions as $sub):
                                $sl = $statusLabels[$sub['status']] ?? [$sub['status'], 'badge-pending'];
                            ?>
                            <tr>
                                <td>
                                    <span class="req-category"><?= sanitize($sub['category']) ?></span><br>
                                    <span class="req-doc-type"><?= sanitize($sub['document_type']) ?></span>
                                </td>
                                <td>v<?= $sub['version'] ?></td>
                                <td><?= date('M j, Y', strtotime($sub['upload_date'])) ?></td>
                                <td><span class="badge <?= $sl[1] ?>"><?= $sl[0] ?></span></td>
                                <td>
                                    <?= $sub['ph_reviewer'] ?? '—' ?>
                                    <?php if ($sub['reviewed_at_program_head']): ?>
                                        <br><small style="color:var(--gray-500)"><?= date('M j', strtotime($sub['reviewed_at_program_head'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $sub['admin_reviewer'] ?? '—' ?>
                                    <?php if ($sub['reviewed_at_admin']): ?>
                                        <br><small style="color:var(--gray-500)"><?= date('M j', strtotime($sub['reviewed_at_admin'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($sub['program_head_comment'] || $sub['admin_comment']): ?>
                                        <button class="btn btn-sm btn-outline comment-btn" 
                                            data-ph="<?= sanitize($sub['program_head_comment'] ?? '') ?>"
                                            data-admin="<?= sanitize($sub['admin_comment'] ?? '') ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                                            View
                                        </button>
                                    <?php else: ?>—<?php endif; ?>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-secondary view-btn"
                                        data-id="<?= $sub['id'] ?>"
                                        data-type="document"
                                        data-title="<?= sanitize($sub['document_type']) ?> v<?= $sub['version'] ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" style="width:14px;height:14px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                        View
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Comments Modal -->
    <div id="commentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;margin-right:0.5rem;color:var(--primary);" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                    Review Feedback
                </h3>
                <button class="close-btn" data-modal="commentModal">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>PH Feedback</label>
                    <p id="phComment" style="background:var(--gray-50); border-radius:8px; padding:0.875rem; min-height:50px; font-size:0.875rem; border-left:4px solid var(--primary); color:var(--gray-700);">—</p>
                </div>
                <div class="form-group" id="adminCommentGroup">
                    <label>Admin Feedback</label>
                    <p id="adminComment" style="background:var(--gray-50); border-radius:8px; padding:0.875rem; min-height:50px; font-size:0.875rem; border-left:4px solid var(--danger); color:var(--gray-700);">—</p>
                </div>
            </div>
        </div>
    </div>

<?php
$extraScripts = "
<script>
    document.querySelectorAll('.comment-btn').forEach(b => {
        b.addEventListener('click', function () {
            const ph = this.dataset.ph;
            const admin = this.dataset.admin;
            document.getElementById('phComment').textContent = ph || '—';
            document.getElementById('adminComment').textContent = admin || '—';
            document.getElementById('adminCommentGroup').style.display = admin ? 'block' : 'none';
            document.getElementById('commentModal').classList.add('show');
        });
    });
    document.querySelectorAll('.close-btn[data-modal]').forEach(b => {
        b.addEventListener('click', function () {
            document.getElementById(this.dataset.modal).classList.remove('show');
        });
    });
    window.addEventListener('click', e => {
        if (e.target.classList.contains('modal') && e.target.id !== 'docViewerModal') {
            e.target.classList.remove('show');
        }
    });
</script>
";
include 'includes/footer.php';
?>
