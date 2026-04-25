<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

$deptId = (int) $_SESSION['department_id'];
$phId   = (int) $_SESSION['user_id'];
$error   = '';
$success = '';

// POST HANDLER (updated to accept multiple teacher IDs)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign'])) {
    requireCsrfToken();
    $teacherIds = $_POST['teacher_ids'] ?? [];
    $reqIds     = $_POST['req_ids'] ?? [];
    $deadline   = !empty($_POST['deadline']) ? $_POST['deadline'] : null;

    if (empty($teacherIds) || empty($reqIds)) {
        $error = 'Please select at least one teacher and one requirement.';
    } else {
        $count  = 0;
        $alreadyAssigned = 0;
        $failed = 0;
        foreach ($teacherIds as $tid) {
            $tid = (int) $tid;
            foreach ($reqIds as $rid) {
                $assignmentResult = assignRequirementToTeacher($pdo, $tid, (int) $rid, $phId, $deadline);
                if ($assignmentResult['success']) {
                    if ($assignmentResult['inserted']) {
                        $count++;
                    } else {
                        $alreadyAssigned++;
                    }
                } else {
                    $failed++;
                }
            }
        }
        if ($count > 0) {
            $success = "Successfully assigned $count new requirement(s).";
            if ($alreadyAssigned > 0) {
                $success .= " ($alreadyAssigned already assigned - skipped)";
            }
        } elseif ($alreadyAssigned > 0) {
            $success = "All selected requirements are already assigned to the selected teachers.";
        } elseif ($failed > 0) {
            $error = 'Failed to assign some requirements.';
        } else {
            $error = 'No requirements were assigned.';
        }
    }
}

// DATA FETCHING (unchanged)
$selectedTeacherIds = isset($_POST['teacher_ids']) ? $_POST['teacher_ids'] : (isset($_GET['teachers']) ? explode(',', $_GET['teachers']) : []);

$allTeachers = $pdo->prepare("SELECT id, name FROM users WHERE role = 'teacher' AND department_id = ? ORDER BY name");
$allTeachers->execute([$deptId]);
$allTeachers = $allTeachers->fetchAll();

$requirements = $pdo->prepare("SELECT * FROM department_requirements WHERE department_id = ? ORDER BY category, document_type");
$requirements->execute([$deptId]);
$requirements = $requirements->fetchAll();

// Get ALL assigned requirement IDs (to ANY teacher in department) AND completed ones
$assignedReqIds = [];

// Part 1: Get requirements assigned to ANY teacher in this department
$assignedAny = $pdo->prepare("
    SELECT DISTINCT tr.requirement_id 
    FROM teacher_requirements tr
    JOIN users u ON tr.teacher_id = u.id
    WHERE u.department_id = ?
");
$assignedAny->execute([$deptId]);
$assignedReqIds = array_merge($assignedReqIds, $assignedAny->fetchAll(PDO::FETCH_COLUMN));

// Part 2: Get requirements that have approved documents (completed or PH-approved and awaiting admin)
$completedReqs = $pdo->prepare("
    SELECT DISTINCT tr.requirement_id
    FROM documents d
    JOIN teacher_requirements tr ON d.teacher_requirement_id = tr.id
    JOIN users u ON tr.teacher_id = u.id
    WHERE u.department_id = ? AND d.status IN ('approved_admin', 'approved_program_head', 'pending_admin')
");
$completedReqs->execute([$deptId]);
$assignedReqIds = array_merge($assignedReqIds, $completedReqs->fetchAll(PDO::FETCH_COLUMN));

// Part 2b: Also exclude direct PH uploads that are approved/PH-approved/pending admin (no teacher_requirement_id)
$completedReqs2 = $pdo->prepare("
    SELECT DISTINCT dr.id as requirement_id
    FROM documents d
    JOIN department_requirements dr ON dr.category = d.category AND dr.document_type = d.document_type AND dr.department_id = d.department_id
    WHERE d.department_id = ? AND d.teacher_requirement_id IS NULL AND d.status IN ('approved_admin', 'approved_program_head', 'pending_admin')
");
$completedReqs2->execute([$deptId]);
$assignedReqIds = array_merge($assignedReqIds, $completedReqs2->fetchAll(PDO::FETCH_COLUMN));

$assignedReqIds = array_unique($assignedReqIds);

$pageTitle = 'Assign Requirements';
include 'includes/header.php'; 
?>

<style>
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
        --gray-600: #4b5563;
        --gray-700: #374151;
        --gray-800: #1f2937;
        --gray-900: #111827;
        --white: #ffffff;
        --border: #e5e7eb;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
        --radius-sm: 0.5rem;
        --radius-md: 0.75rem;
        --radius-lg: 1rem;
        --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    body {
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        font-family: 'Inter', sans-serif;
        color: var(--gray-800);
        font-size: 0.9375rem;  /* slightly larger base font */
        line-height: 1.5;
    }

    .dashboard-container {
        max-width: 1440px;
        margin: 0 auto;
        padding: -1.5rem;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    /* Cards */
    .card {
        background: var(--white);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
        overflow: hidden;
        transition: var(--transition);
        box-shadow: var(--shadow-sm);
        margin-bottom: 1.5rem;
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

    .card-body {
        padding: 1.5rem;
    }

    /* Form elements */
    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-label {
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

    /* Buttons */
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
    }

    .btn-success {
        background: var(--success);
        color: white;
    }
    .btn-success:hover {
        background: #0e9f6e;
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

    .btn-block {
        width: 100%;
    }

    /* Alerts */
    .alert {
        padding: 1rem 1.25rem;
        border-radius: var(--radius-md);
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.875rem;
        border-left: 4px solid;
        margin-bottom: 1.5rem;
    }
    .alert-success {
        background: var(--success-light);
        color: #0b6b4c;
        border-left-color: var(--success);
    }
    .alert-error {
        background: var(--danger-light);
        color: #b91c1c;
        border-left-color: var(--danger);
    }

    /* Teacher list */
    .teacher-list-box {
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        max-height: 320px;
        overflow-y: auto;
        background: var(--white);
    }

    .teacher-check-item {
        display: flex;
        align-items: center;
        padding: 0.75rem 1rem;
        cursor: pointer;
        transition: background 0.2s;
        border-bottom: 1px solid var(--gray-100);
    }

    .teacher-check-item:last-child {
        border-bottom: none;
    }

    .teacher-check-item:hover {
        background: var(--gray-50);
    }

    .teacher-check-item input {
        margin-right: 0.75rem;
        width: 1.125rem;
        height: 1.125rem;
        accent-color: var(--primary);
    }

    .select-all-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.75rem;
    }

    /* Requirement cards grid */
    .req-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 1.25rem;
    }

    .req-card {
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: var(--radius-md);
        padding: 1.25rem;
        transition: var(--transition);
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .req-card:hover {
        border-color: var(--primary);
        box-shadow: var(--shadow-sm);
    }

    .req-card.selected {
        border-color: var(--primary);
        background: var(--primary-light);
    }

    .req-card input[type="checkbox"] {
        position: absolute;
        top: 1.25rem;
        right: 1.25rem;
        width: 1.125rem;
        height: 1.125rem;
        cursor: pointer;
        accent-color: var(--primary);
    }

    .req-title {
        font-weight: 700;
        font-size: 1rem;
        color: var(--gray-800);
        margin-right: 2rem;
    }

    .req-detail {
        font-size: 0.875rem;
        color: var(--gray-500);
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: baseline;
    }

    .req-detail strong {
        color: var(--gray-600);
        font-weight: 600;
        min-width: 75px;
    }

    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.25;
    }

    .badge-mandatory {
        background: var(--danger-light);
        color: #b91c1c;
    }

    .badge-optional {
        background: var(--gray-100);
        color: var(--gray-600);
    }

    .badge-expired {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-warning {
        background: var(--warning-light);
        color: #b45309;
    }

    .badge-info {
        background: var(--info-light);
        color: #1e40af;
    }

    .btn-group {
        display: flex;
        gap: 0.75rem;
    }

    /* Empty state */
    .empty-state {
        text-align: center;
        padding: 3rem 1.5rem;
        color: var(--gray-500);
    }

    .empty-state .icon {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    /* Grid layout */
    .assignment-grid {
        display: grid;
        grid-template-columns: 380px 1fr;
        gap: 1.5rem;
    }

    @media (max-width: 900px) {
        .assignment-grid {
            grid-template-columns: 1fr;
        }
        .dashboard-container {
            padding: 1rem;
        }
    }
</style>

<div class="dashboard-container">
    <?php if ($error): ?>
        <div class="alert alert-error">
            <span>⚠️</span> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success">
            <span>✓</span> <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <?= csrfField() ?>
        <div class="assignment-grid">
            <!-- LEFT COLUMN: Configuration -->
            <div class="card">
                <div class="card-header" style="background: var(--warning-light);">
                    <h3> Assign to Teachers</h3>
                    <span class="badge badge-warning" style="font-size: 0.7rem;">Admin Requirements</span>
                </div>
                <div class="card-body">
                   
                    <div class="form-group">
                        <label class="form-label">Select Teachers</label>
                        <div class="select-all-row">
                            <span style="font-size:0.8125rem; color:var(--gray-500);">Select faculty members</span>
                            <label style="cursor:pointer; font-size:0.8125rem;">
                                <input type="checkbox" id="selectAllTeachers"> Select All
                            </label>
                        </div>
                        <div class="teacher-list-box">
                            <?php foreach ($allTeachers as $t): ?>
                                <label class="teacher-check-item">
                                    <input type="checkbox" name="teacher_ids[]" value="<?= $t['id'] ?>" class="teacher-cb">
                                    <span><?= htmlspecialchars($t['name']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="deadline">Deadline (optional)</label>
                        <input type="date" name="deadline" id="deadline" class="form-control" min="<?= date('Y-m-d') ?>">
                    </div>

                    <button type="submit" name="assign" class="btn btn-primary btn-block">
                        ✓ Confirm Assignment (Admin Requirements)
                    </button>
                </div>
            </div>

            <!-- RIGHT COLUMN: Available Requirements -->
            <div class="card">
                <div class="card-header" style="background: var(--info-light);">
                    <h3>📋 Admin Requirements</h3>
                    <span class="badge badge-info" style="font-size:0.75rem;">From Admin</span>
                    <div class="btn-group">
                        <button type="button" id="selectAllReqs" class="btn btn-sm btn-outline">All</button>
                        <button type="button" id="deselectAllReqs" class="btn btn-sm btn-outline">None</button>
                    </div>
                </div>
                <div class="card-body">
                   
                    <?php 
                    $visibleCount = 0;
                    foreach ($requirements as $r): 
                        if (in_array($r['id'], $assignedReqIds)) continue;
                        $visibleCount++;
                        $expired = ($r['expiration_date'] && strtotime($r['expiration_date']) < time());
                    ?>
                        <div class="req-card" data-req-id="<?= $r['id'] ?>">
                            <input type="checkbox" name="req_ids[]" value="<?= $r['id'] ?>" class="req-cb">
                            <div class="req-title"><?= htmlspecialchars($r['document_type']) ?></div>
                            <div class="req-detail">
                                <strong>Category:</strong> <?= htmlspecialchars($r['category']) ?>
                            </div>
                            <div class="req-detail">
                                <strong>Source:</strong> 
                                <span class="badge badge-info">From Admin</span>
                            </div>
                            <div class="req-detail">
                                <strong>Type:</strong> 
                                <?php if ($r['mandatory']): ?>
                                    <span class="badge badge-mandatory">Required</span>
                                <?php else: ?>
                                    <span class="badge badge-optional">Optional</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($r['expiration_date']): ?>
                                <div class="req-detail">
                                    <strong>Expires:</strong> 
                                    <span class="<?= $expired ? 'badge badge-expired' : '' ?>">
                                        <?= date('M j, Y', strtotime($r['expiration_date'])) ?>
                                        <?php if ($expired): ?> (Expired)<?php endif; ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($r['description'])): ?>
                                <div class="req-detail">
                                    <strong>Description:</strong> 
                                    <span class="text-muted"><?= htmlspecialchars($r['description']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if ($visibleCount === 0): ?>
                        <div class="empty-state">
                            <div class="icon">📭</div>
                            <p>All Admin requirements have been assigned.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    // Teacher "Select All" functionality
    const selectAllTeachers = document.getElementById('selectAllTeachers');
    const teacherCheckboxes = document.querySelectorAll('.teacher-cb');
    if (selectAllTeachers) {
        selectAllTeachers.addEventListener('change', function() {
            teacherCheckboxes.forEach(cb => cb.checked = this.checked);
        });
    }

    // Requirement "Select All / None" and card highlighting
    const selectAllReqs = document.getElementById('selectAllReqs');
    const deselectAllReqs = document.getElementById('deselectAllReqs');
    const reqCheckboxes = document.querySelectorAll('.req-cb');

    function updateReqCardSelection() {
        document.querySelectorAll('.req-card').forEach(card => {
            const cb = card.querySelector('.req-cb');
            if (cb && cb.checked) {
                card.classList.add('selected');
            } else {
                card.classList.remove('selected');
            }
        });
    }

    if (selectAllReqs) {
        selectAllReqs.addEventListener('click', () => {
            reqCheckboxes.forEach(cb => cb.checked = true);
            updateReqCardSelection();
        });
    }
    if (deselectAllReqs) {
        deselectAllReqs.addEventListener('click', () => {
            reqCheckboxes.forEach(cb => cb.checked = false);
            updateReqCardSelection();
        });
    }
    reqCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateReqCardSelection);
    });
    updateReqCardSelection();
</script>

<?php include 'includes/footer.php'; ?>