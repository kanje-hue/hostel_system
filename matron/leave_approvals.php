<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'matron') {
    header('Location: ../login.php');
    exit();
}

// Handle leave request action
if(isset($_POST['action']) && isset($_POST['leave_id'])) {
    $leave_id = $_POST['leave_id'];
    $action = $_POST['action'];
    $status = ($action == 'approve') ? 'approved' : 'rejected';
    $notes = $_POST['notes'] ?? '';
    
    $stmt = $pdo->prepare("UPDATE leave_requests SET status = ?, approved_by = ?, approved_date = CURDATE(), notes = ? WHERE id = ?");
    $stmt->execute([$status, $_SESSION['user_id'], $notes, $leave_id]);
    $_SESSION['message'] = 'Leave request ' . $status . ' successfully!';
    header('Location: leave_approvals.php');
    exit();
}

// Get all leave requests
$pending_leaves = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number, s.phone, s.guardian_name, s.guardian_phone,
           r.room_number, r.floor,
           CASE 
               WHEN l.staying_with = 'parents' THEN 'Parents'
               WHEN l.staying_with = 'guardian' THEN 'Guardian'
               WHEN l.staying_with = 'friends' THEN 'Friends'
               ELSE l.staying_with_other
           END as staying_with_display
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.reviewer_role = 'matron' AND l.status = 'pending'
    ORDER BY l.created_at ASC
");
$pending_leaves->execute();
$pending_leaves = $pending_leaves->fetchAll();

$approved_leaves = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    WHERE l.reviewer_role = 'matron' AND l.status = 'approved'
    ORDER BY l.approved_date DESC LIMIT 20
");
$approved_leaves->execute();
$approved_leaves = $approved_leaves->fetchAll();

$rejected_leaves = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    WHERE l.reviewer_role = 'matron' AND l.status = 'rejected'
    ORDER BY l.id DESC LIMIT 20
");
$rejected_leaves->execute();
$rejected_leaves = $rejected_leaves->fetchAll();

// Get settings
$settings = $pdo->prepare("SELECT * FROM leave_settings WHERE role = 'matron'");
$settings->execute();
$setting = $settings->fetch();
$accepting_requests = $setting ? $setting['accepting_requests'] : 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Leave Approvals - Matron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .leave-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 20px; border-left: 4px solid #fdcb6e; transition: transform 0.2s; }
        .leave-card:hover { transform: translateX(5px); }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: var(--bg-white); border-radius: 20px; width: 90%; max-width: 700px; max-height: 85vh; overflow-y: auto; padding: 25px; }
        .tabs { display: flex; gap: 10px; margin-bottom: 25px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px; }
        .tab-btn { padding: 10px 25px; border-radius: 30px; background: transparent; border: 1px solid var(--border-color); cursor: pointer; transition: all 0.2s; }
        .tab-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }
        .badge { padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-pending { background: #fdcb6e; color: #333; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Leave Approvals</h1><p>Review and manage student leave requests (Girls)</p></div>
                <div class="page-header-actions"><a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
            </div>

            <?php if(isset($_SESSION['message'])): ?>
                <div class="alert alert-success"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
            <?php endif; ?>

            <div class="tabs">
                <button class="tab-btn active" data-tab="pending">Pending (<?php echo count($pending_leaves); ?>)</button>
                <button class="tab-btn" data-tab="approved">Approved (<?php echo count($approved_leaves); ?>)</button>
                <button class="tab-btn" data-tab="rejected">Rejected (<?php echo count($rejected_leaves); ?>)</button>
            </div>

            <div id="pendingTab" class="tab-content">
                <?php if(count($pending_leaves) > 0): ?>
                    <?php foreach($pending_leaves as $leave): ?>
                    <div class="leave-card">
                        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; margin-bottom: 15px;">
                            <div><strong><?php echo htmlspecialchars($leave['full_name']); ?></strong> (<?php echo $leave['reg_number']; ?>) - Room <?php echo $leave['room_number'] ?? 'N/A'; ?></div>
                            <span class="badge badge-pending">Pending</span>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px,1fr)); gap: 15px; margin-bottom: 15px;">
                            <div><i class="fa-regular fa-calendar"></i> <strong>Leave Period:</strong><br><?php echo date('M j', strtotime($leave['start_date'])); ?> - <?php echo date('M j', strtotime($leave['end_date'])); ?></div>
                            <div><i class="fa-solid fa-location-dot"></i> <strong>Destination:</strong><br><?php echo htmlspecialchars($leave['destination']); ?></div>
                            <div><i class="fa-solid fa-users"></i> <strong>Staying With:</strong><br><?php echo $leave['staying_with_display']; ?></div>
                            <div><i class="fa-solid fa-phone"></i> <strong>Contact During Leave:</strong><br><?php echo htmlspecialchars($leave['guardian_during_leave']); ?> - <?php echo $leave['guardian_phone_during_leave']; ?></div>
                            <div><i class="fa-solid fa-file-alt"></i> <strong>Reason:</strong><br><?php echo htmlspecialchars(substr($leave['reason'], 0, 100)); ?>...</div>
                        </div>
                        <button class="btn-primary" onclick="showActionModal(<?php echo $leave['id']; ?>, '<?php echo addslashes($leave['full_name']); ?>')"><i class="fa-solid fa-eye"></i> Review & Decide</button>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="chart-card" style="text-align: center; padding: 40px;"><p>No pending leave requests.</p></div>
                <?php endif; ?>
            </div>

            <div id="approvedTab" class="tab-content" style="display:none;">
                <div class="chart-card"><table class="data-table"><thead><tr><th>Student</th><th>Period</th><th>Destination</th><th>Approved On</th></tr></thead>
                <tbody><?php foreach($approved_leaves as $leave): ?>
                    <tr><td><?php echo htmlspecialchars($leave['full_name']); ?></td><td><?php echo date('M j', strtotime($leave['start_date'])); ?> - <?php echo date('M j', strtotime($leave['end_date'])); ?></td><td><?php echo htmlspecialchars($leave['destination']); ?></td><td><?php echo date('M j, Y', strtotime($leave['approved_date'])); ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
            </div>

            <div id="rejectedTab" class="tab-content" style="display:none;">
                <div class="chart-card"><table class="data-table"><thead><tr><th>Student</th><th>Period</th><th>Destination</th></tr></thead>
                <tbody><?php foreach($rejected_leaves as $leave): ?>
                    <tr><td><?php echo htmlspecialchars($leave['full_name']); ?></td><td><?php echo date('M j', strtotime($leave['start_date'])); ?> - <?php echo date('M j', strtotime($leave['end_date'])); ?></td><td><?php echo htmlspecialchars($leave['destination']); ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
            </div>
        </main>
    </div>
</div>

<div id="actionModal" class="modal"><div class="modal-content"><div style="display: flex; justify-content: space-between; margin-bottom: 20px;"><h2>Review Leave Request</h2><span onclick="closeModal()" style="cursor:pointer; font-size:24px;">&times;</span></div><div id="modalBody"></div></div></div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const tab = this.dataset.tab;
        document.querySelectorAll('.tab-content').forEach(c => c.style.display = 'none');
        document.getElementById(tab + 'Tab').style.display = 'block';
    });
});
function showActionModal(id) { fetch(`get_leave_details.php?id=${id}`).then(r=>r.text()).then(d=>{ document.getElementById('modalBody').innerHTML = d; document.getElementById('actionModal').style.display='flex'; }); }
function closeModal() { document.getElementById('actionModal').style.display='none'; }
function approveLeave(id) { const notes=document.getElementById('review_notes')?.value||''; const f=document.createElement('form'); f.method='POST'; f.action='leave_approvals.php'; f.innerHTML=`<input type="hidden" name="leave_id" value="${id}"><input type="hidden" name="action" value="approve"><input type="hidden" name="notes" value="${notes.replace(/"/g,'&quot;')}">`; document.body.appendChild(f); f.submit(); }
function rejectLeave(id) { if(confirm('Reject?')){ const notes=document.getElementById('review_notes')?.value||''; const f=document.createElement('form'); f.method='POST'; f.action='leave_approvals.php'; f.innerHTML=`<input type="hidden" name="leave_id" value="${id}"><input type="hidden" name="action" value="reject"><input type="hidden" name="notes" value="${notes.replace(/"/g,'&quot;')}">`; document.body.appendChild(f); f.submit(); } }
</script>
</body>
</html>