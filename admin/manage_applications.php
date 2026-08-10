<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Handle application approval/rejection
if(isset($_POST['action']) && isset($_POST['application_id'])) {
    $app_id = $_POST['application_id'];
    $action = $_POST['action'];
    $status = ($action == 'approve') ? 'approved' : 'rejected';
    $notes = $_POST['notes'] ?? '';
    
    $pdo->beginTransaction();
    
    // Update application
    $stmt = $pdo->prepare("
        UPDATE semester_applications 
        SET status = ?, reviewed_by = ?, reviewed_date = CURDATE(), review_notes = ?
        WHERE id = ?
    ");
    $stmt->execute([$status, $_SESSION['user_id'], $notes, $app_id]);
    
    // Update student record
    $app = $pdo->prepare("SELECT student_id, semester FROM semester_applications WHERE id = ?");
    $app->execute([$app_id]);
    $app_data = $app->fetch();
    
    $pdo->prepare("
        UPDATE students 
        SET application_status = ?, application_review_notes = ?
        WHERE id = ?
    ")->execute([$status, $notes, $app_data['student_id']]);
    
    $pdo->commit();
    
    $_SESSION['message'] = 'Application ' . $status . ' successfully!';
    header('Location: manage_applications.php');
    exit();
}

// Handle semester end (clear rooms)
if(isset($_POST['end_semester'])) {
    $new_semester = $_POST['new_semester'];
    $academic_year = $_POST['academic_year'];
    
    $pdo->beginTransaction();
    
    // Clear all room assignments
    $pdo->exec("UPDATE students SET room_id = NULL, application_status = 'not_applied'");
    $pdo->exec("UPDATE beds SET status = 'available', student_id = NULL, booked_by = NULL, booking_expiry = NULL");
    $pdo->exec("UPDATE rooms SET occupied = 0");
    
    // Update semester setting
    $stmt = $pdo->prepare("
        INSERT INTO semester_settings (current_semester, academic_year, is_active, updated_by)
        VALUES (?, ?, 1, ?)
    ");
    $stmt->execute([$new_semester, $academic_year, $_SESSION['user_id']]);
    
    $pdo->commit();
    
    $_SESSION['message'] = 'Semester ended! All rooms cleared for new applications.';
    header('Location: manage_applications.php');
    exit();
}

// Handle block/unblock student from applying
if(isset($_GET['toggle_apply_block'])) {
    $student_id = $_GET['student_id'];
    $block = $_GET['block'] == 1;
    $reason = $_GET['reason'] ?? '';
    
    $pdo->prepare("
        UPDATE students 
        SET blocked_from_applying = ?, block_apply_reason = ?, block_apply_date = NOW()
        WHERE id = ?
    ")->execute([$block ? 1 : 0, $reason, $student_id]);
    
    $_SESSION['message'] = 'Student ' . ($block ? 'blocked from' : 'unblocked for') . ' applying.';
    header('Location: manage_applications.php');
    exit();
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

// Get all applications with status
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
        .application-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid #fdcb6e;
        }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: var(--bg-white); border-radius: 20px; width: 90%; max-width: 500px; padding: 25px; }
        .stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 25px; }
        .stat-card { background: var(--bg-white); border-radius: 16px; padding: 20px; text-align: center; }
        .tab-btn { padding: 10px 25px; border-radius: 30px; background: transparent; border: 1px solid var(--border-color); cursor: pointer; margin-right: 10px; }
        .tab-btn.active { background: var(--purple-main); color: white; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Manage Applications</h1><p>Review student applications and manage semester transitions</p></div>
                <div class="page-header-actions"><button class="btn-outline" onclick="showEndSemesterModal()"><i class="fa-solid fa-calendar-end"></i> End Semester</button></div>
            </div>

            <?php if(isset($_SESSION['message'])): ?>
                <div class="alert alert-success"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
            <?php endif; ?>

            <!-- Statistics -->
            <div class="stats-row">
                <div class="stat-card"><div class="stat-number" style="color: #fdcb6e;"><?php echo $total_pending; ?></div><div class="stat-label">Pending Applications</div></div>
                <div class="stat-card"><div class="stat-number" style="color: #00b894;"><?php echo $total_approved; ?></div><div class="stat-label">Approved</div></div>
                <div class="stat-card"><div class="stat-number" style="color: #e94560;"><?php echo $total_rejected; ?></div><div class="stat-label">Rejected</div></div>
                <div class="stat-card"><div class="stat-number" style="color: #6c5ce7;"><?php echo $blocked_students; ?></div><div class="stat-label">Blocked from Applying</div></div>
            </div>

            <!-- Current Semester Info -->
            <div class="chart-card">
                <div class="chart-title">Current Semester: <strong>Semester <?php echo $current_semester; ?></strong> | Academic Year: <?php echo $settings['academic_year'] ?? 'Not set'; ?></div>
            </div>

            <!-- Tabs -->
            <div style="margin-bottom: 25px;">
                <button class="tab-btn active" data-tab="pending">Pending (<?php echo $total_pending; ?>)</button>
                <button class="tab-btn" data-tab="all">All Applications</button>
                <button class="tab-btn" data-tab="blocked">Blocked Students</button>
            </div>

            <!-- Pending Applications -->
            <div id="pendingTab">
                <?php if(count($pending_apps) > 0): ?>
                    <?php foreach($pending_apps as $app): ?>
                    <div class="application-card">
                        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; margin-bottom: 15px;">
                            <div>
                                <h3><?php echo htmlspecialchars($app['full_name']); ?></h3>
                                <p>Reg: <?php echo $app['reg_number']; ?> | Gender: <?php echo ucfirst($app['gender']); ?> | Current Semester: <?php echo $app['current_semester']; ?></p>
                            </div>
                            <div>
                                <?php if($app['has_health_complications'] == 'yes'): ?>
                                    <span class="badge badge-danger"><i class="fa-solid fa-heartbeat"></i> Health</span>
                                <?php endif; ?>
                                <?php if($app['physical_disability'] == 'yes'): ?>
                                    <span class="badge badge-primary"><i class="fa-solid fa-wheelchair"></i> Disability</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div style="margin-bottom: 15px;">
                            <strong>Applying for Semester:</strong> <?php echo $app['semester']; ?><br>
                            <strong>Reason:</strong> <?php echo nl2br(htmlspecialchars($app['application_reason'])); ?>
                        </div>
                        <div style="display: flex; gap: 10px;">
                            <button class="btn-primary" onclick="showReviewModal(<?php echo $app['id']; ?>, '<?php echo addslashes($app['full_name']); ?>')">
                                <i class="fa-solid fa-check"></i> Review & Decide
                            </button>
                            <button class="btn-outline" onclick="toggleBlock(<?php echo $app['student_id']; ?>, 1)">
                                <i class="fa-solid fa-ban"></i> Block Student
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="chart-card" style="text-align: center; padding: 40px;">No pending applications.</div>
                <?php endif; ?>
            </div>

            <!-- All Applications -->
            <div id="allTab" style="display: none;">
                <div class="chart-card">
                    <table class="data-table">
                        <thead><tr><th>Student</th><th>Reg No</th><th>Semester</th><th>Reason</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php foreach($all_apps as $app): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($app['full_name']); ?></td>
                                <td><?php echo $app['reg_number']; ?></td>
                                <td>Semester <?php echo $app['semester']; ?></td>
                                <td><?php echo substr($app['application_reason'], 0, 50); ?>...</td>
                                <td><span class="badge badge-<?php echo $app['status'] == 'approved' ? 'success' : ($app['status'] == 'pending' ? 'warning' : 'danger'); ?>"><?php echo $app['status_display']; ?></span></td>
                                <td><?php echo date('M j, Y', strtotime($app['created_at'])); ?></td>
                                <td><button class="btn-outline btn-sm" onclick="viewStudent(<?php echo $app['student_id']; ?>)">View</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Blocked Students -->
            <div id="blockedTab" style="display: none;">
                <div class="chart-card">
                    <table class="data-table">
                        <thead><tr><th>Student</th><th>Reg No</th><th>Block Reason</th><th>Blocked Date</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php
                            $blocked = $pdo->query("SELECT id, full_name, reg_number, block_apply_reason, block_apply_date FROM students WHERE blocked_from_applying = 1")->fetchAll();
                            foreach($blocked as $b):
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($b['full_name']); ?></td>
                                <td><?php echo $b['reg_number']; ?></td>
                                <td><?php echo htmlspecialchars($b['block_apply_reason']); ?></td>
                                <td><?php echo date('M j, Y', strtotime($b['block_apply_date'])); ?></td>
                                <td><button class="btn-success btn-sm" onclick="toggleBlock(<?php echo $b['id']; ?>, 0)">Unblock</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Review Modal -->
<div id="reviewModal" class="modal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; margin-bottom: 20px;">
            <h3>Review Application</h3><span onclick="closeModal()" style="cursor:pointer;">&times;</span>
        </div>
        <form method="POST" id="reviewForm">
            <input type="hidden" name="application_id" id="appId">
            <div class="form-group"><label>Notes / Remarks</label><textarea name="notes" class="form-control" rows="3"></textarea></div>
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button type="submit" name="action" value="approve" class="btn-success">Approve</button>
                <button type="submit" name="action" value="reject" class="btn-danger">Reject</button>
                <button type="button" class="btn-outline" onclick="closeModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- End Semester Modal -->
<div id="endSemesterModal" class="modal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; margin-bottom: 20px;">
            <h3>End Current Semester</h3><span onclick="closeEndSemesterModal()" style="cursor:pointer;">&times;</span>
        </div>
        <form method="POST">
            <div class="form-group"><label>New Semester Number</label><input type="number" name="new_semester" class="form-control" value="<?php echo $current_semester + 1; ?>" required></div>
            <div class="form-group"><label>Academic Year</label><input type="text" name="academic_year" class="form-control" placeholder="e.g., 2025/2026" required></div>
            <div class="alert alert-warning"><i class="fa-solid fa-exclamation-triangle"></i> This will clear all room assignments and reset applications for the new semester.</div>
            <button type="submit" name="end_semester" class="btn-primary" onclick="return confirm('Are you sure? This will clear all rooms!')">End Semester</button>
            <button type="button" class="btn-outline" onclick="closeEndSemesterModal()">Cancel</button>
        </form>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
function showReviewModal(id, name) {
    document.getElementById('appId').value = id;
    document.getElementById('reviewModal').style.display = 'flex';
}
function closeModal() { document.getElementById('reviewModal').style.display = 'none'; }
function showEndSemesterModal() { document.getElementById('endSemesterModal').style.display = 'flex'; }
function closeEndSemesterModal() { document.getElementById('endSemesterModal').style.display = 'none'; }
function toggleBlock(studentId, block) {
    let reason = block ? prompt('Reason for blocking this student from applying:') : '';
    if(block && !reason) return;
    window.location.href = `?toggle_apply_block=1&student_id=${studentId}&block=${block}&reason=${encodeURIComponent(reason || '')}`;
}
function viewStudent(id) { window.location.href = 'view_student.php?id=' + id; }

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
</script>
</body>
</html>