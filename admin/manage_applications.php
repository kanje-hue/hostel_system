<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

// Handle bulk actions
if(isset($_POST['bulk_action']) && isset($_POST['selected_apps'])) {
    $action = $_POST['bulk_action'];
    $selected = $_POST['selected_apps'];
    $notes = $_POST['bulk_notes'] ?? '';
    
    if(count($selected) > 0) {
        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        $status = ($action == 'approve') ? 'approved' : 'rejected';
        
        try {
            $pdo->beginTransaction();
            
            // Update applications
            $stmt = $pdo->prepare("
                UPDATE semester_applications 
                SET status = ?, reviewed_by = ?, reviewed_date = CURDATE(), review_notes = ?
                WHERE id IN ($placeholders)
            ");
            $stmt->execute(array_merge([$status, $_SESSION['user_id'], $notes], $selected));
            
            // Get student IDs
            $stmt = $pdo->prepare("SELECT student_id FROM semester_applications WHERE id IN ($placeholders)");
            $stmt->execute($selected);
            $student_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if(count($student_ids) > 0) {
                $student_placeholders = implode(',', array_fill(0, count($student_ids), '?'));
                $stmt = $pdo->prepare("
                    UPDATE students 
                    SET application_status = ?
                    WHERE id IN ($student_placeholders)
                ");
                $stmt->execute(array_merge([$status], $student_ids));
            }
            
            $pdo->commit();
            $_SESSION['message'] = count($selected) . ' application(s) ' . $status . ' successfully!';
            header('Location: manage_applications.php');
            exit();
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = 'Error: ' . $e->getMessage();
            header('Location: manage_applications.php');
            exit();
        }
    }
}

// Handle single application approval/rejection
if(isset($_POST['action']) && isset($_POST['application_id'])) {
    $app_id = (int)$_POST['application_id'];
    $action = $_POST['action'];
    $status = ($action == 'approve') ? 'approved' : 'rejected';
    $notes = $_POST['notes'] ?? '';
    
    try {
        $pdo->beginTransaction();
        
        // Get student info before updating
        $app = $pdo->prepare("
            SELECT sa.*, s.user_id 
            FROM semester_applications sa
            JOIN students s ON sa.student_id = s.id
            WHERE sa.id = ?
        ");
        $app->execute([$app_id]);
        $app_data = $app->fetch();
        
        // Update application
        $stmt = $pdo->prepare("
            UPDATE semester_applications 
            SET status = ?, reviewed_by = ?, reviewed_date = CURDATE(), review_notes = ?
            WHERE id = ?
        ");
        $stmt->execute([$status, $_SESSION['user_id'], $notes, $app_id]);
        
        if($app_data) {
            // Update student application status
            $pdo->prepare("
                UPDATE students 
                SET application_status = ?, application_review_notes = ?
                WHERE id = ?
            ")->execute([$status, $notes, $app_data['student_id']]);
            
            // If approved, also update any pending room booking status
            if($status == 'approved') {
                // Update any pending bookings for this student
                $pdo->prepare("
                    UPDATE bookings 
                    SET booking_status = 'confirmed' 
                    WHERE student_id = ? AND booking_status = 'pending_payment'
                ")->execute([$app_data['student_id']]);
            }
        }
        
        $pdo->commit();
        $_SESSION['message'] = 'Application ' . $status . ' successfully!';
        header('Location: manage_applications.php');
        exit();
    } catch(PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header('Location: manage_applications.php');
        exit();
    }
}

// Handle semester end
if(isset($_POST['end_semester'])) {
    $new_semester = (int)$_POST['new_semester'];
    $academic_year = $_POST['academic_year'];
    
    try {
        $pdo->beginTransaction();
        $pdo->exec("UPDATE students SET room_id = NULL, application_status = 'not_applied'");
        $pdo->exec("UPDATE beds SET status = 'available', student_id = NULL, booked_by = NULL, booking_expiry = NULL");
        $pdo->exec("UPDATE rooms SET occupied = 0");
        
        $stmt = $pdo->prepare("
            INSERT INTO semester_settings (current_semester, academic_year, is_active, updated_by)
            VALUES (?, ?, 1, ?)
        ");
        $stmt->execute([$new_semester, $academic_year, $_SESSION['user_id']]);
        
        $pdo->commit();
        $_SESSION['message'] = 'Semester ended! All rooms cleared.';
        header('Location: manage_applications.php');
        exit();
    } catch(PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header('Location: manage_applications.php');
        exit();
    }
}

// Handle block/unblock
if(isset($_GET['toggle_apply_block'])) {
    $student_id = (int)$_GET['student_id'];
    $block = (int)$_GET['block'];
    $reason = $_GET['reason'] ?? '';
    
    try {
        $pdo->prepare("
            UPDATE students 
            SET blocked_from_applying = ?, block_apply_reason = ?, block_apply_date = NOW()
            WHERE id = ?
        ")->execute([$block, $reason, $student_id]);
        $_SESSION['message'] = 'Student ' . ($block ? 'blocked from' : 'unblocked for') . ' applying.';
        header('Location: manage_applications.php');
        exit();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header('Location: manage_applications.php');
        exit();
    }
}

// Get all pending applications
$pending_apps = $pdo->query("
    SELECT sa.*, s.full_name, s.reg_number, s.current_semester, s.gender,
           s.has_health_complications, s.physical_disability,
           s.blocked_from_applying, s.block_apply_reason
    FROM semester_applications sa
    JOIN students s ON sa.student_id = s.id
    WHERE sa.status = 'pending'
    ORDER BY sa.created_at ASC
")->fetchAll();

// Get all applications
$all_apps = $pdo->query("
    SELECT sa.*, s.full_name, s.reg_number, s.current_semester,
           CASE 
               WHEN sa.status = 'approved' THEN 'Approved'
               WHEN sa.status = 'rejected' THEN 'Rejected'
               ELSE 'Pending'
           END as status_display
    FROM semester_applications sa
    JOIN students s ON sa.student_id = s.id
    ORDER BY sa.created_at DESC LIMIT 50
")->fetchAll();

// Get semester settings
$settings = $pdo->query("SELECT * FROM semester_settings ORDER BY id DESC LIMIT 1")->fetch();
$current_semester = $settings['current_semester'] ?? 1;

// Get statistics
$total_pending = count($pending_apps);
$total_approved = $pdo->query("SELECT COUNT(*) FROM semester_applications WHERE status = 'approved'")->fetchColumn();
$total_rejected = $pdo->query("SELECT COUNT(*) FROM semester_applications WHERE status = 'rejected'")->fetchColumn();
$blocked_students = $pdo->query("SELECT COUNT(*) FROM students WHERE blocked_from_applying = 1")->fetchColumn();

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Applications - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .application-card { background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 20px; border-left: 5px solid #fdcb6e; }
        .stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 25px; }
        .stat-card { background: var(--bg-white); border-radius: 16px; padding: 25px; text-align: center; }
        .stat-number { font-size: 42px; font-weight: 800; }
        .stat-label { font-size: 16px; color: var(--text-muted); }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: var(--bg-white); border-radius: 24px; width: 95%; max-width: 550px; padding: 30px; max-height: 90vh; overflow-y: auto; }
        .tab-btn { padding: 12px 28px; border-radius: 30px; background: transparent; border: 2px solid var(--border-color); cursor: pointer; margin-right: 12px; font-size: 16px; font-weight: 600; }
        .tab-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }
        .bulk-bar { background: var(--bg-white); border-radius: 16px; padding: 20px; margin-bottom: 25px; display: flex; align-items: center; gap: 15px; flex-wrap: wrap; border: 1px solid var(--border-color); }
        .bulk-bar select { padding: 12px 20px; border-radius: 12px; border: 1px solid var(--border-color); background: var(--bg-page); font-size: 16px; min-width: 200px; }
        .btn-success { background: #00b894; color: white; border: none; padding: 10px 24px; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; }
        .btn-danger { background: #e94560; color: white; border: none; padding: 10px 24px; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; }
        .btn-primary { background: var(--purple-main); color: white; border: none; padding: 10px 24px; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; }
        .btn-outline { background: transparent; color: var(--text-primary); border: 2px solid var(--border-color); padding: 10px 24px; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; }
        .form-control { width: 100%; padding: 14px; border: 2px solid var(--border-color); border-radius: 12px; background: var(--bg-page); font-size: 16px; }
        .close-modal { cursor: pointer; font-size: 32px; color: var(--text-muted); }
        .close-modal:hover { color: var(--text-primary); }
        .app-checkbox { transform: scale(1.2); cursor: pointer; }
        .alert-success { background: rgba(0,184,148,0.1); border-left: 4px solid #00b894; padding: 15px; border-radius: 12px; color: #00b894; margin-bottom: 20px; }
        .alert-danger { background: rgba(233,69,96,0.1); border-left: 4px solid #e94560; padding: 15px; border-radius: 12px; color: #e94560; margin-bottom: 20px; }
        @media (max-width: 1200px) { .stats-row { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 768px) { .stats-row { grid-template-columns: 1fr; } .bulk-bar { flex-direction: column; } }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'manage_applications'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1 style="font-size: 36px;">Manage Applications</h1><p style="font-size: 17px;">Review student applications</p></div>
                <div class="page-header-actions"><button class="btn-outline" onclick="showEndSemesterModal()"><i class="fa-solid fa-calendar-end"></i> End Semester</button></div>
            </div>

            <?php if($message): ?><div class="alert-success"><?php echo $message; ?></div><?php endif; ?>
            <?php if($error): ?><div class="alert-danger"><?php echo $error; ?></div><?php endif; ?>

            <div class="stats-row">
                <div class="stat-card"><div class="stat-number" style="color:#fdcb6e;"><?php echo $total_pending; ?></div><div class="stat-label">Pending</div></div>
                <div class="stat-card"><div class="stat-number" style="color:#00b894;"><?php echo $total_approved; ?></div><div class="stat-label">Approved</div></div>
                <div class="stat-card"><div class="stat-number" style="color:#e94560;"><?php echo $total_rejected; ?></div><div class="stat-label">Rejected</div></div>
                <div class="stat-card"><div class="stat-number" style="color:#6c5ce7;"><?php echo $blocked_students; ?></div><div class="stat-label">Blocked</div></div>
            </div>

            <div style="margin-bottom:25px;">
                <button class="tab-btn active" data-tab="pending">Pending (<?php echo $total_pending; ?>)</button>
                <button class="tab-btn" data-tab="all">All Applications</button>
                <button class="tab-btn" data-tab="blocked">Blocked Students</button>
            </div>

            <form method="POST" id="bulkForm" class="bulk-bar">
                <input type="checkbox" id="selectAll" class="select-all" style="transform:scale(1.3);">
                <label for="selectAll" style="font-size:16px;font-weight:600;">Select All</label>
                <select name="bulk_action" required>
                    <option value="">-- Bulk Actions --</option>
                    <option value="approve"> Approve Selected</option>
                    <option value="reject"> Reject Selected</option>
                </select>
                <input type="text" name="bulk_notes" placeholder="Bulk Notes" style="flex:1;min-width:200px;padding:12px;border-radius:12px;border:1px solid var(--border-color);background:var(--bg-page);font-size:15px;">
                <button type="submit" class="btn-primary">Apply</button>
            </form>

            <div id="pendingTab">
                <?php if(count($pending_apps) > 0): foreach($pending_apps as $app): ?>
                <div class="application-card">
                    <div style="display:flex;justify-content:space-between;flex-wrap:wrap;margin-bottom:15px;">
                        <div>
                            <h3 style="font-size:22px;"><?php echo htmlspecialchars($app['full_name']); ?></h3>
                            <p style="font-size:16px;color:var(--text-muted);">Reg: <?php echo $app['reg_number']; ?> | Semester: <?php echo $app['current_semester']; ?></p>
                        </div>
                        <div>
                            <input type="checkbox" name="selected_apps" form="bulkForm" value="<?php echo $app['id']; ?>" class="app-checkbox">
                            <?php if($app['has_health_complications'] == 'yes'): ?><span class="badge badge-danger"><i class="fa-solid fa-heartbeat"></i> Health</span><?php endif; ?>
                            <?php if($app['physical_disability'] == 'yes'): ?><span class="badge badge-primary"><i class="fa-solid fa-wheelchair"></i> Disability</span><?php endif; ?>
                        </div>
                    </div>
                    <div style="margin-bottom:15px;font-size:16px;">
                        <strong>Reason:</strong> <?php echo nl2br(htmlspecialchars($app['application_reason'])); ?>
                    </div>
                    <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <button class="btn-primary" onclick="showReviewModal(<?php echo $app['id']; ?>, '<?php echo addslashes($app['full_name']); ?>')"><i class="fa-solid fa-check"></i> Review</button>
                        <button class="btn-danger" onclick="toggleBlock(<?php echo $app['student_id']; ?>, 1)"><i class="fa-solid fa-ban"></i> Block</button>
                    </div>
                </div>
                <?php endforeach; else: ?>
                <div class="chart-card" style="text-align:center;padding:50px;"><i class="fa-solid fa-check-circle fa-3x" style="color:#00b894;"></i><p style="margin-top:15px;">No pending applications.</p></div>
                <?php endif; ?>
            </div>

            <div id="allTab" style="display:none;">
                <div class="chart-card"><table class="data-table" style="font-size:16px;width:100%;border-collapse:collapse;">
                    <thead><tr style="border-bottom:2px solid var(--border-color);"><th style="padding:12px;">Student</th><th>Reg No</th><th>Semester</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
                    <tbody><?php foreach($all_apps as $app): ?>
                        <tr style="border-bottom:1px solid var(--border-color);">
                            <td style="padding:12px;font-weight:600;"><?php echo htmlspecialchars($app['full_name']); ?></td>
                            <td><?php echo $app['reg_number']; ?></td>
                            <td>Semester <?php echo $app['semester']; ?></td>
                            <td><span class="badge <?php echo $app['status'] == 'approved' ? 'badge-success' : ($app['status'] == 'pending' ? 'badge-warning' : 'badge-danger'); ?>"><?php echo $app['status_display']; ?></span></td>
                            <td><?php echo date('M j, Y', strtotime($app['created_at'])); ?></td>
                            <td><button class="btn-primary" style="font-size:13px;padding:6px 16px;" onclick="viewStudent(<?php echo $app['student_id']; ?>)">View</button></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            </div>

            <div id="blockedTab" style="display:none;">
                <div class="chart-card"><table class="data-table" style="font-size:16px;width:100%;border-collapse:collapse;">
                    <thead><tr><th>Student</th><th>Reg No</th><th>Reason</th><th>Date</th><th>Action</th></tr></thead>
                    <tbody><?php $blocked = $pdo->query("SELECT id, full_name, reg_number, block_apply_reason, block_apply_date FROM students WHERE blocked_from_applying = 1")->fetchAll();
                    foreach($blocked as $b): ?>
                        <tr><td style="padding:12px;font-weight:600;"><?php echo htmlspecialchars($b['full_name']); ?></td><td><?php echo $b['reg_number']; ?></td><td><?php echo htmlspecialchars($b['block_apply_reason']); ?></td><td><?php echo date('M j, Y', strtotime($b['block_apply_date'])); ?></td><td><button class="btn-success" onclick="toggleBlock(<?php echo $b['id']; ?>, 0)">Unblock</button></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            </div>
        </main>
    </div>
</div>

<!-- Review Modal -->
<div id="reviewModal" class="modal">
    <div class="modal-content">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;padding-bottom:15px;border-bottom:2px solid var(--purple-main);">
            <h3 style="font-size:24px;margin:0;"><i class="fa-solid fa-file-pen" style="color:var(--purple-main);"></i> Review Application</h3>
            <span onclick="closeModal()" class="close-modal">&times;</span>
        </div>
        <form method="POST" id="reviewForm">
            <input type="hidden" name="application_id" id="appId">
            <div class="form-group"><label>Notes / Remarks</label><textarea name="notes" class="form-control" rows="4"></textarea></div>
            <div class="modal-actions" style="display:flex;gap:12px;margin-top:25px;justify-content:flex-end;">
                <button type="button" class="btn-outline" onclick="closeModal()">Cancel</button>
                <button type="submit" name="action" value="reject" class="btn-danger"><i class="fa-solid fa-times"></i> Reject</button>
                <button type="submit" name="action" value="approve" class="btn-success"><i class="fa-solid fa-check"></i> Approve</button>
            </div>
        </form>
    </div>
</div>

<!-- End Semester Modal -->
<div id="endSemesterModal" class="modal">
    <div class="modal-content">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;padding-bottom:15px;border-bottom:2px solid var(--purple-main);">
            <h3 style="font-size:24px;margin:0;"><i class="fa-solid fa-calendar-end" style="color:var(--purple-main);"></i> End Semester</h3>
            <span onclick="closeEndSemesterModal()" class="close-modal">&times;</span>
        </div>
        <form method="POST">
            <div class="form-group"><label>New Semester</label><input type="number" name="new_semester" class="form-control" value="<?php echo $current_semester + 1; ?>" required></div>
            <div class="form-group"><label>Academic Year</label><input type="text" name="academic_year" class="form-control" placeholder="e.g., 2025/2026" required></div>
            <div class="alert alert-warning" style="padding:15px;border-radius:12px;font-size:16px;"><i class="fa-solid fa-exclamation-triangle"></i> This will clear all room assignments.</div>
            <div class="modal-actions"><button type="button" class="btn-outline" onclick="closeEndSemesterModal()">Cancel</button><button type="submit" name="end_semester" class="btn-danger" onclick="return confirm('Are you sure?')">End Semester</button></div>
        </form>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
document.getElementById('selectAll').addEventListener('change', function() {
    document.querySelectorAll('.app-checkbox').forEach(cb => cb.checked = this.checked);
});

document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const tab = this.dataset.tab;
        document.getElementById('pendingTab').style.display = tab === 'pending' ? 'block' : 'none';
        document.getElementById('allTab').style.display = tab === 'all' ? 'block' : 'none';
        document.getElementById('blockedTab').style.display = tab === 'blocked' ? 'block' : 'none';
    });
});

function showReviewModal(id, name) {
    document.getElementById('appId').value = id;
    document.getElementById('reviewModal').style.display = 'flex';
}
function closeModal() { document.getElementById('reviewModal').style.display = 'none'; }
function showEndSemesterModal() { document.getElementById('endSemesterModal').style.display = 'flex'; }
function closeEndSemesterModal() { document.getElementById('endSemesterModal').style.display = 'none'; }
function toggleBlock(studentId, block) {
    let reason = block ? prompt('Reason for blocking:') : '';
    if(block && !reason) return;
    window.location.href = `?toggle_apply_block=1&student_id=${studentId}&block=${block}&reason=${encodeURIComponent(reason || '')}`;
}
function viewStudent(id) { window.location.href = 'view_student.php?id=' + id; }
window.onclick = function(event) { if (event.target.classList.contains('modal')) event.target.style.display = 'none'; }
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
