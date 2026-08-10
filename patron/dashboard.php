<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patron') {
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
    header('Location: dashboard.php');
    exit();
}

// Handle settings update
if(isset($_POST['update_settings'])) {
    $accepting = isset($_POST['accepting_requests']) ? 1 : 0;
    $deadline_date = $_POST['deadline_date'] ?: null;
    $reason = $_POST['reason'];
    
    $stmt = $pdo->prepare("UPDATE leave_settings SET accepting_requests = ?, deadline_date = ?, reason = ?, updated_by = ? WHERE role = 'patron'");
    $stmt->execute([$accepting, $deadline_date, $reason, $_SESSION['user_id']]);
    
    if($stmt->rowCount() == 0) {
        $stmt = $pdo->prepare("INSERT INTO leave_settings (role, accepting_requests, deadline_date, reason, updated_by) VALUES ('patron', ?, ?, ?, ?)");
        $stmt->execute([$accepting, $deadline_date, $reason, $_SESSION['user_id']]);
    }
    $_SESSION['message'] = 'Settings updated successfully!';
    header('Location: dashboard.php');
    exit();
}

// Get statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'male'")->fetchColumn();
$pending_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'patron' AND status = 'pending'")->fetchColumn();
$approved_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'patron' AND status = 'approved'")->fetchColumn();
$blocked_students = $pdo->query("SELECT COUNT(*) FROM students WHERE is_blocked = 1 AND blocked_by = 'patron'")->fetchColumn();

// Get pending leave requests
$pending_leave_list = $pdo->prepare("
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
    WHERE l.status = 'pending' AND l.reviewer_role = 'patron'
    ORDER BY l.created_at ASC LIMIT 5
");
$pending_leave_list->execute();
$pending_leave_list = $pending_leave_list->fetchAll();

// Get settings
$settings = $pdo->prepare("SELECT * FROM leave_settings WHERE role = 'patron'");
$settings->execute();
$setting = $settings->fetch();
$accepting_requests = $setting ? $setting['accepting_requests'] : 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Patron Dashboard - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .stat-card { cursor: pointer; transition: all 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .leave-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 20px; border-left: 4px solid #fdcb6e; transition: transform 0.2s; }
        .leave-card:hover { transform: translateX(5px); }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: var(--bg-white); border-radius: 24px; width: 90%; max-width: 700px; max-height: 85vh; overflow-y: auto; padding: 25px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        .quick-actions { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px; }
        .action-btn { background: var(--bg-page); border-radius: 12px; padding: 15px; text-align: center; transition: all 0.2s; cursor: pointer; border: 1px solid var(--border-color); }
        .action-btn:hover { transform: translateY(-3px); background: var(--purple-pale); }
        .toggle-switch { position: relative; display: inline-block; width: 60px; height: 34px; }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 34px; }
        .toggle-slider:before { position: absolute; content: ""; height: 26px; width: 26px; left: 4px; bottom: 4px; background-color: white; transition: .4s; border-radius: 50%; }
        input:checked + .toggle-slider { background-color: #7B3FE4; }
        input:checked + .toggle-slider:before { transform: translateX(26px); }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-success { background: #00b894; color: white; }
        .badge-danger { background: #e94560; color: white; }
        .chart-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 25px; box-shadow: var(--shadow-card); }
        .chart-title { font-size: 16px; font-weight: 600; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .form-control:focus { outline: none; border-color: var(--purple-main); box-shadow: 0 0 0 3px rgba(123,63,228,0.1); }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="sidebar-logo"><div class="logo-icon">P</div><div class="logo-text">HostelMS<sup>™</sup></div></div>
        <div class="sidebar-label">MENU</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
            <a href="leave_approvals.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span><span>Leave Approvals</span><span class="nav-badge"><?php echo $pending_leaves; ?></span></a>
            <a href="discipline.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-balance-scale"></i></span><span>Discipline</span></a>
            <a href="analytics.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
        </nav>
        <div class="sidebar-label">GENERAL</div>
        <nav class="sidebar-nav"><a href="../logout.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a></nav>
        <div class="sidebar-spacer"></div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-icon-btn"><i class="fa-regular fa-bell"></i><span class="badge-dot"></span></div>
                <div class="topbar-user"><div class="user-avatar">P</div><div class="user-info"><div class="user-name">Patron</div><div class="user-email">patron@hostel.com</div></div></div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Patron Dashboard</h1><p>Manage leave requests and welfare for male students</p></div>
                <div class="page-header-actions"><button class="btn-outline" onclick="showSettingsModal()"><i class="fa-solid fa-gear"></i> Settings</button></div>
            </div>

            <?php if(isset($_SESSION['message'])): ?>
                <div class="alert alert-success"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
            <?php endif; ?>

            <?php if(!$accepting_requests): ?>
                <div class="alert alert-warning"><i class="fa-solid fa-ban"></i> <strong>Leave Requests Closed</strong> - <?php echo htmlspecialchars($setting['reason'] ?? 'No reason provided'); ?></div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="stat-cards">
                <div class="stat-card total"><div class="stat-card-top"><span class="stat-card-label">Total Boys</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $total_students; ?></div></div>
                <div class="stat-card pending"><div class="stat-card-top"><span class="stat-card-label">Pending Leaves</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $pending_leaves; ?></div></div>
                <div class="stat-card running"><div class="stat-card-top"><span class="stat-card-label">Approved Leaves</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $approved_leaves; ?></div></div>
                <div class="stat-card ended"><div class="stat-card-top"><span class="stat-card-label">Blocked Students</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $blocked_students; ?></div></div>
            </div>

            <!-- Quick Actions Card -->
            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-solid fa-bolt"></i> Quick Actions</span></div>
                <div class="quick-actions">
                    <div class="action-btn" onclick="location.href='leave_approvals.php'">
                        <i class="fa-regular fa-calendar-check fa-2x" style="color: var(--purple-main);"></i>
                        <div style="margin-top: 8px; font-weight: 600;">View Leave Requests</div>
                        <small><?php echo $pending_leaves; ?> pending approvals</small>
                    </div>
                    <div class="action-btn" onclick="location.href='discipline.php'">
                        <i class="fa-solid fa-balance-scale fa-2x" style="color: #e94560;"></i>
                        <div style="margin-top: 8px; font-weight: 600;">Discipline Cases</div>
                        <small><?php echo $blocked_students; ?> blocked students</small>
                    </div>
                    <div class="action-btn" onclick="location.href='student_welfare.php'">
                        <i class="fa-solid fa-hand-holding-heart fa-2x" style="color: #00b894;"></i>
                        <div style="margin-top: 8px; font-weight: 600;">Student Welfare</div>
                        <small>View student concerns</small>
                    </div>
                    <div class="action-btn" onclick="showSettingsModal()">
                        <i class="fa-solid fa-gear fa-2x" style="color: #fdcb6e;"></i>
                        <div style="margin-top: 8px; font-weight: 600;">Leave Settings</div>
                        <small><?php echo $accepting_requests ? 'Accepting requests' : 'Requests closed'; ?></small>
                    </div>
                </div>
            </div>

            <!-- Pending Leave Requests -->
            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-regular fa-clock"></i> Recent Pending Leave Requests (<?php echo count($pending_leave_list); ?>)</span> <a href="leave_approvals.php" style="font-size:12px;">View All →</a></div>
                <?php if(count($pending_leave_list) > 0): ?>
                    <?php foreach($pending_leave_list as $leave): ?>
                    <div class="leave-card">
                        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; margin-bottom: 10px;">
                            <div><strong><?php echo htmlspecialchars($leave['full_name']); ?></strong> (<?php echo $leave['reg_number']; ?>) - Room <?php echo $leave['room_number'] ?? 'N/A'; ?></div>
                            <span class="badge badge-warning">Pending</span>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px,1fr)); gap: 10px; margin-bottom: 15px;">
                            <div><i class="fa-regular fa-calendar"></i> <?php echo date('M j', strtotime($leave['start_date'])); ?> - <?php echo date('M j', strtotime($leave['end_date'])); ?></div>
                            <div><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($leave['destination']); ?></div>
                            <div><i class="fa-solid fa-users"></i> Staying with: <?php echo $leave['staying_with_display']; ?></div>
                        </div>
                        <button class="btn-primary btn-sm" onclick="showLeaveModal(<?php echo $leave['id']; ?>, '<?php echo addslashes($leave['full_name']); ?>')"><i class="fa-solid fa-eye"></i> Review</button>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align:center; padding:30px;">No pending leave requests.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<!-- Leave Review Modal -->
<div id="leaveModal" class="modal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; margin-bottom: 20px;">
            <h2>Review Leave Request</h2>
            <span onclick="closeLeaveModal()" style="cursor:pointer; font-size:24px;">&times;</span>
        </div>
        <div id="leaveModalBody"></div>
    </div>
</div>

<!-- Settings Modal - Redesigned -->
<div id="settingsModal" class="modal">
    <div class="modal-content" style="max-width: 500px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px solid var(--purple-main);">
            <h2 style="margin: 0; font-size: 22px;">
                <i class="fa-solid fa-sliders-h" style="color: var(--purple-main); margin-right: 10px;"></i> 
                Leave Request Settings
            </h2>
            <span onclick="closeSettingsModal()" style="cursor:pointer; font-size: 28px; line-height: 1; color: var(--text-muted);">&times;</span>
        </div>
        
        <form method="POST">
            <!-- Status Toggle Card -->
            <div style="background: var(--bg-page); border-radius: 16px; padding: 20px; margin-bottom: 25px;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px;">
                    <div>
                        <div style="font-weight: 700; font-size: 16px; margin-bottom: 5px;">
                            <i class="fa-solid fa-door-open"></i> Leave Request Status
                        </div>
                        <div style="font-size: 12px; color: var(--text-muted);">
                            Control whether students can submit leave requests
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <span id="patronToggleLabel" style="font-weight: 600; font-size: 14px;"><?php echo $accepting_requests ? '✅ Accepting Requests' : '❌ Requests Closed'; ?></span>
                        <label class="toggle-switch">
                            <input type="checkbox" name="accepting_requests" value="1" id="patronToggle" <?php echo $accepting_requests ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
            
            <!-- Deadline Date Card -->
            <div style="background: var(--bg-page); border-radius: 16px; padding: 20px; margin-bottom: 25px;">
                <div style="font-weight: 700; font-size: 15px; margin-bottom: 12px;">
                    <i class="fa-regular fa-calendar-alt" style="color: var(--purple-main); margin-right: 8px;"></i>
                    Deadline / Reopen Date
                </div>
                <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 12px;">
                    Set a date when leave requests will automatically reopen
                </div>
                <input type="date" name="deadline_date" class="form-control" value="<?php echo $setting['deadline_date'] ?? ''; ?>" 
                       style="width: 100%; padding: 12px; border-radius: 12px; border: 1px solid var(--border-color); background: var(--bg-white); color: var(--text-primary); font-size: 14px;">
                <div style="font-size: 11px; color: var(--text-muted); margin-top: 8px;">
                    <i class="fa-regular fa-clock"></i> Leave blank if no deadline
                </div>
            </div>
            
            <!-- Reason Card -->
            <div style="background: var(--bg-page); border-radius: 16px; padding: 20px; margin-bottom: 25px;">
                <div style="font-weight: 700; font-size: 15px; margin-bottom: 12px;">
                    <i class="fa-regular fa-message" style="color: var(--purple-main); margin-right: 8px;"></i>
                    Reason / Notice
                </div>
                <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 12px;">
                    Provide information to students about why requests are closed
                </div>
                <textarea name="reason" class="form-control" rows="4" 
                          style="width: 100%; padding: 12px; border-radius: 12px; border: 1px solid var(--border-color); background: var(--bg-white); color: var(--text-primary); font-size: 14px; resize: vertical;"
                          placeholder="e.g., Leave requests closed for mid-semester break. Will reopen on January 15, 2025."><?php echo htmlspecialchars($setting['reason'] ?? ''); ?></textarea>
                <div style="font-size: 11px; color: var(--text-muted); margin-top: 8px;">
                    <i class="fa-regular fa-lightbulb"></i> This message will be shown to students when they try to request leave
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 10px;">
                <button type="button" class="btn-outline" onclick="closeSettingsModal()" 
                        style="padding: 12px 24px; font-size: 14px; font-weight: 600;">
                    <i class="fa-solid fa-times"></i> Cancel
                </button>
                <button type="submit" name="update_settings" class="btn-primary" 
                        style="padding: 12px 28px; font-size: 14px; font-weight: 600;">
                    <i class="fa-solid fa-save"></i> Save Settings
                </button>
            </div>
        </form>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
// Toggle label update
const patronToggle = document.getElementById('patronToggle');
const patronToggleLabel = document.getElementById('patronToggleLabel');

if(patronToggle && patronToggleLabel) {
    patronToggle.addEventListener('change', function() {
        patronToggleLabel.innerHTML = this.checked ? '✅ Accepting Requests' : '❌ Requests Closed';
    });
}

function showLeaveModal(id, name) {
    fetch(`get_leave_details.php?id=${id}`)
        .then(response => response.text())
        .then(data => {
            document.getElementById('leaveModalBody').innerHTML = data;
            document.getElementById('leaveModal').style.display = 'flex';
        });
}

function closeLeaveModal() { document.getElementById('leaveModal').style.display = 'none'; }
function showSettingsModal() { document.getElementById('settingsModal').style.display = 'flex'; }
function closeSettingsModal() { document.getElementById('settingsModal').style.display = 'none'; }

function approveLeave(id) {
    const notes = document.getElementById('review_notes')?.value || '';
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'dashboard.php';
    form.innerHTML = `<input type="hidden" name="leave_id" value="${id}"><input type="hidden" name="action" value="approve"><input type="hidden" name="notes" value="${notes.replace(/"/g, '&quot;')}">`;
    document.body.appendChild(form);
    form.submit();
}

function rejectLeave(id) {
    if(confirm('Reject this leave request?')) {
        const notes = document.getElementById('review_notes')?.value || '';
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'dashboard.php';
        form.innerHTML = `<input type="hidden" name="leave_id" value="${id}"><input type="hidden" name="action" value="reject"><input type="hidden" name="notes" value="${notes.replace(/"/g, '&quot;')}">`;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
</body>
</html>