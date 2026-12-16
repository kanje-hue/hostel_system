<?php
// ============================================
// PROTECTED PAGE — Patron only
// ============================================
require_once '../config/auth_check.php';
protectPage('patron');

// Statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'male'")->fetchColumn();
$pending_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'patron' AND status = 'pending'")->fetchColumn();
$approved_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'patron' AND status = 'approved'")->fetchColumn();
$blocked_students = $pdo->query("SELECT COUNT(*) FROM students WHERE is_blocked = 1 AND blocked_by = 'patron'")->fetchColumn();
$health_records = $pdo->query("SELECT COUNT(*) FROM health_records WHERE severity IN ('critical', 'high')")->fetchColumn();

// Pending leave requests
$pending_leave_list = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number, s.phone, s.guardian_name, s.guardian_phone,
           r.room_number, r.floor,
           CASE WHEN l.staying_with = 'parents' THEN 'Parents'
                WHEN l.staying_with = 'guardian' THEN 'Guardian'
                WHEN l.staying_with = 'friends' THEN 'Friends'
                ELSE l.staying_with_other END as staying_with_display
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.status = 'pending' AND l.reviewer_role = 'patron'
    ORDER BY l.created_at ASC LIMIT 5
");
$pending_leave_list->execute();
$pending_leave_list = $pending_leave_list->fetchAll();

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
        .quick-actions { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px; }
        .action-btn { background: var(--bg-page); border-radius: 12px; padding: 15px; text-align: center; transition: all 0.2s; cursor: pointer; border: 1px solid var(--border-color); }
        .action-btn:hover { transform: translateY(-3px); background: var(--purple-pale); }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-success { background: #00b894; color: white; }
        .badge-danger { background: #e94560; color: white; }
        .chart-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 25px; box-shadow: var(--shadow-card); }
        .chart-title { font-size: 16px; font-weight: 600; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'dashboard'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-user"><div class="user-avatar">P</div><div class="user-info"><div class="user-name">Patron</div><div class="user-email">patron@hostel.com</div></div></div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Patron Dashboard</h1><p>Manage leave requests and welfare for male students</p></div>
                <div class="page-header-actions"><button class="btn-outline" onclick="showSettingsModal()"><i class="fa-solid fa-gear"></i> Settings</button></div>
            </div>

            <?php if(!$accepting_requests): ?>
                <div class="alert alert-warning"><i class="fa-solid fa-ban"></i> <strong>Leave Requests Closed</strong></div>
            <?php endif; ?>

            <div class="stat-cards">
                <div class="stat-card total"><div class="stat-card-top"><span class="stat-card-label">Total Boys</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $total_students; ?></div></div>
                <div class="stat-card pending"><div class="stat-card-top"><span class="stat-card-label">Pending Leaves</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $pending_leaves; ?></div></div>
                <div class="stat-card running"><div class="stat-card-top"><span class="stat-card-label">Approved Leaves</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $approved_leaves; ?></div></div>
                <div class="stat-card ended"><div class="stat-card-top"><span class="stat-card-label">Blocked Students</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $blocked_students; ?></div></div>
            </div>

            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-solid fa-bolt"></i> Quick Actions</span></div>
                <div class="quick-actions">
                    <div class="action-btn" onclick="location.href='leave_approvals.php'"><i class="fa-regular fa-calendar-check fa-2x" style="color: var(--purple-main);"></i><div style="margin-top: 8px; font-weight: 600;">View Leave Requests</div><small><?php echo $pending_leaves; ?> pending approvals</small></div>
                    <div class="action-btn" onclick="location.href='health_records.php'"><i class="fa-solid fa-notes-medical fa-2x" style="color: #00b894;"></i><div style="margin-top: 8px; font-weight: 600;">Health Records</div><small>Manage student health</small></div>
                    <div class="action-btn" onclick="location.href='critical_alerts.php'"><i class="fa-solid fa-heartbeat fa-2x" style="color: #e94560;"></i><div style="margin-top: 8px; font-weight: 600;">Critical Alerts</div><small><?php echo $health_records; ?> need attention</small></div>
                    <div class="action-btn" onclick="location.href='discipline.php'"><i class="fa-solid fa-balance-scale fa-2x" style="color: #6c5ce7;"></i><div style="margin-top: 8px; font-weight: 600;">Discipline</div><small><?php echo $blocked_students; ?> blocked students</small></div>
                </div>
            </div>

            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-regular fa-clock"></i> Recent Pending Leave Requests (<?php echo count($pending_leave_list); ?>)</span> <a href="leave_approvals.php" style="font-size:12px;">View All →</a></div>
                <?php if(count($pending_leave_list) > 0): ?>
                    <?php foreach($pending_leave_list as $leave): ?>
                    <div class="leave-card">
                        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; margin-bottom: 10px;">
                            <div><strong><?php echo htmlspecialchars($leave['full_name']); ?></strong> (<?php echo $leave['reg_number']; ?>) - Room <?php echo $leave['room_number'] ?? 'N/A'; ?></div>
                            <span class="badge badge-warning">Pending</span>
                        </div>
                        <button class="btn-primary btn-sm" onclick="location.href='leave_approvals.php'"><i class="fa-solid fa-eye"></i> Review</button>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align:center; padding:30px;">No pending leave requests.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
