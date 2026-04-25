<?php
define('CHED_APP', true);
require_once 'config.php';
requireDepartment();

$deptId = (int)$_SESSION['department_id'];
$phId = (int)$_SESSION['user_id'];

// Define CSRF token BEFORE it's used in HTML forms
$csrfToken = getCsrfToken();

// Fetch all pending submissions for this department (both department and PH requirements)
$pendingSubs = getAllPendingForProgramHead($pdo, $deptId, $phId);

// Filter out Program Head Direct Uploads - only Admin should see these
// Direct uploads have document_type = 'Direct Upload' and no teacher_requirement_id
$pendingSubs = array_filter($pendingSubs, function($sub) {
    return !($sub['document_type'] === 'Direct Upload' && empty($sub['teacher_requirement_id']));
});

$pageTitle = 'Pending Reviews';

ob_start();
?>
<style>
.dashboard-container { max-width: 1400px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem; }

.card { background: var(--white); border-radius: 16px; border: 1px solid var(--border); box-shadow: 0 1px 3px rgba(0,0,0,0.04); display: flex; flex-direction: column; overflow: hidden; margin-bottom: 1.5rem; }
.card-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: linear-gradient(to right, #f8fafc, #f1f5f9); }
.card-header h3 { font-size: 1.1rem; font-weight: 700; color: var(--gray-900); display: flex; align-items: center; gap: 0.6rem; margin: 0; letter-spacing: -0.01em; }
.card-header h3 svg { width: 22px; height: 22px; color: #f59e0b; }
.card-content { padding: 1.5rem; flex: 1; }
.card-content.no-padding { padding: 0 !important; }

.table-responsive { width: 100%; overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.data-table th { background: #f8fafc; padding: 0.875rem 1.25rem; text-align: left; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: var(--text-light); letter-spacing: 0.06em; border-bottom: 1px solid var(--border); }
.data-table td { padding: 1rem 1.25rem; border-bottom: 1px solid var(--gray-100); vertical-align: middle; font-size: 0.9rem; }
.data-table tbody tr { transition: all 0.15s ease; cursor: default; }
.data-table tbody tr:hover { background: linear-gradient(to right, #f8fafc, #f0f9ff); }
.data-table tbody tr:last-child td { border-bottom: none; }

.type-badge { display: inline-flex; align-items: center; padding: 0.3rem 0.7rem; border-radius: 8px; font-size: 0.65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; }
.type-badge.dept { background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); color: #4338ca; }
.type-badge.ph { background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); color: #b45309; }

.btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; padding: 0.55rem 1rem; border-radius: 10px; font-size: 0.8rem; font-weight: 600; cursor: pointer; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); border: 1px solid transparent; text-decoration: none; line-height: 1; }
.btn svg { width: 15px; height: 15px; }
.btn-sm { padding: 0.4rem 0.75rem; font-size: 0.75rem; border-radius: 8px; }
.btn-primary { background: linear-gradient(135deg, #2563eb 0%, #3b82f6 100%); color: white; box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2); }
.btn-primary:hover { background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3); }
.btn-secondary { background: var(--gray-50); color: var(--gray-700); border-color: var(--gray-200); }
.btn-secondary:hover { background: var(--gray-100); border-color: var(--gray-300); }
.btn-success { background: linear-gradient(135deg, #10b981 0%, #34d399 100%); color: white; box-shadow: 0 1px 2px rgba(16, 185, 129, 0.2); }
.btn-success:hover { background: linear-gradient(135deg, #059669 0%, #10b981 100%); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3); }
.btn-danger { background: linear-gradient(135deg, #ef4444 0%, #f87171 100%); color: white; box-shadow: 0 1px 2px rgba(239, 68, 68, 0.2); }
.btn-danger:hover { background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3); }
.btn-outline { background: transparent; border-color: var(--gray-200); color: var(--gray-600); }
.btn-outline:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }
.btn-group { display: flex; align-items: center; gap: 0.4rem; }

.badge { display: inline-flex; align-items: center; padding: 0.35rem 0.75rem; border-radius: 99px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; }
.badge-pending { background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%); color: #64748b; }
.badge-pending-ph { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); color: #d97706; }
.badge-pending-admin { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); color: #1d4ed8; }
.badge-approved { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); color: #059669; }
.badge-rejected { background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%); color: #dc2626; }
.badge-warning { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); color: #b45309; }
.badge-info { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); color: #1e40af; }

.empty-state { text-align: center; padding: 3.5rem 1.5rem; color: var(--text-light); display: flex; flex-direction: column; align-items: center; justify-content: center; }
.empty-state-icon { width: 64px; height: 64px; margin-bottom: 1rem; color: #22c55e; opacity: 0.6; }
.empty-state p { font-size: 1rem; color: var(--text-light); margin-bottom: 0.5rem; }

.modal { display: none; position: fixed; inset: 0; z-index: 2000; background: rgba(15, 23, 42, 0.5); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 1.5rem; }
.modal.show { display: flex; }
.modal-content { background: var(--white); border-radius: 20px; width: 100%; max-width: 480px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.15); animation: modalSlideUp 0.3s cubic-bezier(0.16, 1, 0.3, 1); }
@keyframes modalSlideUp { from { transform: translateY(20px) scale(0.96); opacity: 0; } to { transform: translateY(0) scale(1); opacity: 1; } }
.modal-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
.modal-header h3 { margin: 0; font-size: 1.1rem; font-weight: 700; color: #dc2626; display: flex; align-items: center; gap: 0.5rem; }
.modal-header h3 svg { width: 20px; height: 20px; color: #ef4444; }
.modal-body { padding: 1.5rem; }
.close-btn { background: none; border: none; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; border-radius: 8px; color: var(--text-light); cursor: pointer; transition: all 0.15s; }
.close-btn:hover { background: var(--gray-100); color: var(--text); }
.form-group { margin-bottom: 1.25rem; }
.form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; font-size: 0.85rem; color: var(--gray-700); }
.form-control { width: 100%; padding: 0.75rem 1rem; border: 1.5px solid var(--gray-200); border-radius: 10px; font-family: inherit; font-size: 0.9rem; transition: all 0.2s; background: var(--white); box-sizing: border-box; }
.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1); background: #f8fafc; }
</style>
<?php
$extraStyles = ob_get_clean();

include 'includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h3>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            Submissions Awaiting Review
        </h3>
        <span class="badge badge-pending-ph"><?= count($pendingSubs) ?> Pending</span>
    </div>
    <div class="card-content" style="padding:0;">
        <?php if (empty($pendingSubs)): ?>
            <div class="empty-state">
                <svg class="empty-state-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <p>All caught up! All submissions have been reviewed.</p>
                <a href="program_head_dashboard.php" class="btn btn-outline" style="margin-top:1rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
                    Back to Dashboard
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Source</th>
                            <th>Teacher</th>
                            <th>Requirement Category</th>
                            <th>Document Type</th>
                            <th>Teacher Note</th>
                            <th>Submission Date</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingSubs as $sub): 
                            $isDept = $sub['submission_type'] === 'department';
                            $isAdminReq = isset($sub['source_label']) && $sub['source_label'] === 'Admin Requirement';
                            $isPHReq = isset($sub['source_label']) && $sub['source_label'] === 'PH Requirement';
                        ?>
                        <tr>
                            <td>
                                <?php if (!empty($sub['source_label'])): ?>
                                    <span class="badge <?= $sub['source_badge_class'] ?? 'badge-secondary' ?>" style="font-size: 0.65rem;">
                                        <?= sanitize($sub['source_label']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="type-badge <?= $isDept ? 'dept' : 'ph' ?>">
                                        <?= $isDept ? 'Dept' : 'DH' ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex; align-items:center; gap:0.5rem;">
                                 
                                    <strong><?= sanitize($sub['teacher_name']) ?></strong>
                                </div>
                            </td>
                            <td><span class="text-muted"><?= sanitize($sub['category']) ?></span></td>
<td>
                                <span style="font-weight:600;"><?= sanitize($sub['document_type']) ?></span>
                                <?php if ($isAdminReq): ?>
                                   
                                <?php elseif ($isPHReq): ?>
                                   
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty(trim($sub['teacher_comment'] ?? ''))): ?>
                                    <span style="font-size: 0.8rem; color: var(--text-light); display: block; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= sanitize($sub['teacher_comment']) ?>">
                                        <?= sanitize($sub['teacher_comment']) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size: 0.8rem; color: var(--gray-400); font-style: italic;">No note</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span style="font-size: 0.85rem; color: var(--text-light);">
                                    <?= date('M j, Y h:i A', strtotime($sub['upload_date'])) ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <div class="btn-group" style="justify-content: flex-end; padding-right: 1rem;">
                                    <button class="btn btn-sm btn-secondary view-btn" 
                                            data-id="<?= $sub['id'] ?>" 
                                            data-type="<?= $sub['submission_type'] === 'department' ? 'document' : 'ph_document' ?>"
                                            data-title="<?= sanitize($sub['category'] . ' - ' . $sub['document_type']) ?>"
                                            style="cursor: pointer;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                        View
                                    </button>
                                    <?php if ($isDept): ?>
                                    <form method="post" action="program_head_review.php" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                        <input type="hidden" name="submission_id" value="<?= $sub['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn btn-sm btn-success" 
                                                onclick="return confirm('Approve this Admin requirement? It will be auto-sent to Admin for final review.')"
                                                style="cursor: pointer;">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                                            Approve
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-danger reject-btn dept" 
                                            data-id="<?= $sub['id'] ?>" 
                                            data-type="department"
                                            data-title="<?= sanitize($sub['category'] . ' - ' . $sub['document_type']) ?>"
                                            style="cursor: pointer;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                        Reject
                                    </button>
                                    <?php else: ?>
                                    <form method="post" action="program_head_review_ph.php" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                        <input type="hidden" name="submission_id" value="<?= $sub['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn btn-sm btn-success" 
                                                onclick="return confirm('Approve this PH requirement? It will be stored in your Repository only (not sent to Admin).')"
                                                style="cursor: pointer;">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                                            Approve
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-danger reject-btn ph" 
                                            data-id="<?= $sub['id'] ?>" 
                                            data-type="ph"
                                            data-title="<?= sanitize($sub['category'] . ' - ' . $sub['document_type']) ?>"
                                            style="cursor: pointer;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                        Reject
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div id="rejectModal" class="modal">
    <div class="modal-content" style="max-width:480px;">
        <div class="modal-header">
            <h3>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                Reject Submission
            </h3>
            <button class="close-btn" data-modal="rejectModal" aria-label="Close modal">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p id="reject_info" style="margin-bottom: 1rem; font-size: 0.9rem; color: var(--text-light);"></p>
            <form method="post" id="rejectForm" action="">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="submission_id" id="reject_sid">
                <input type="hidden" name="action" value="reject">
                <div class="form-group">
                    <label style="font-weight:600;">Reason for Rejection <span style="color:var(--danger)">*</span></label>
                    <textarea name="comment" class="form-control" rows="5" placeholder="Please provide specific feedback to the teacher..." required></textarea>
                </div>
                <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
                    <button type="button" class="btn btn-secondary close-btn" data-modal="rejectModal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        Confirm
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php 
$extraScripts = "
<script>
    const csrfToken = '$csrfToken';
    
    document.querySelectorAll('.reject-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('reject_sid').value = this.dataset.id;
            document.getElementById('reject_info').textContent = 'Rejecting: ' + this.dataset.title;
            
            // Set form action based on type
            const form = document.getElementById('rejectForm');
            if (this.dataset.type === 'ph') {
                form.action = 'program_head_review_ph.php';
            } else {
                form.action = 'program_head_review.php';
            }
            
            document.getElementById('rejectModal').classList.add('show');
        });
    });

    document.querySelectorAll('.close-btn[data-modal]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById(this.dataset.modal).classList.remove('show');
        });
    });

    // Close modal when clicking outside
    document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.classList.remove('show');
            }
        });
    });

    // Close modal with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal.show').forEach(modal => {
                modal.classList.remove('show');
            });
        }
    });
</script>
";
include 'includes/footer.php'; 
?>
