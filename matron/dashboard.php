<?php
// ============================================
// PROTECTED PAGE — Matron only
// ============================================
require_once '../config/auth_check.php';
protectPage('matron');

// Statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'female'")->fetchColumn();
$pending_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND status = 'pending'")->fetchColumn();
$approved_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND status = 'approved'")->fetchColumn();
$health_records = $pdo->query("SELECT COUNT(*) FROM health_records WHERE severity IN ('critical', 'high')")->fetchColumn();
$discipline_count = $pdo->query("SELECT COUNT(*) FROM discipline_records WHERE status = 'active'")->fetchColumn();

// Pending leave requests
$pending_leave_list = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number, s.phone, s.guardian_name, s.guardian_phone,
           r.room_number, r.floor,
           CASE WHEN l.staying_with = 'parents' THEN 'Parents'
                WHEN l.staying_with = 'guardian' THEN 'Guardian'
                WHEN l.staying_with = 'friends' THEN 'Friends'
                ELSE l.staying_with_other END as staying_with_display,
           CASE WHEN l.leave_type = 'personal' THEN 'Personal/Individual'
                WHEN l.leave_type = 'holiday' THEN 'Holiday'
                ELSE 'Unknown' END as leave_type_display
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.status = 'pending' AND l.reviewer_role = 'matron'
    ORDER BY l.created_at ASC LIMIT 5
");
$pending_leave_list->execute();
$pending_leave_list = $pending_leave_list->fetchAll();

// Critical health cases
$critical_health = $pdo->prepare("
    SELECT s.id, s.full_name, s.reg_number, s.phone, s.guardian_phone, s.guardian_name,
           r.room_number, r.floor,
           h.condition_name, h.severity, h.treatment_plan, h.emergency_instructions,
           h.emergency_contact_primary
    FROM health_records h
    JOIN students s ON h.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE h.severity IN ('critical', 'high') AND s.gender = 'female'
    ORDER BY CASE h.severity WHEN 'critical' THEN 1 ELSE 2 END
    LIMIT 5
");
$critical_health->execute();
$critical_health = $critical_health->fetchAll();

// Holiday settings
$settings = $pdo->prepare("SELECT * FROM holiday_leave_settings WHERE role = 'matron'");
$settings->execute();
$holiday_settings = $settings->fetch();
$holiday_open = $holiday_settings && $holiday_settings['is_open'] == 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Matron Dashboard - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .stat-card { cursor: pointer; transition: all 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .quick-actions { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px; }
        .action-btn { background: var(--bg-page); border-radius: 12px; padding: 15px; text-align: center; transition: all 0.2s; cursor: pointer; border: 1px solid var(--border-color); }
        .action-btn:hover { transform: translateY(-3px); background: var(--purple-pale); }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-danger { background: #e94560; color: white; }
        .badge-personal { background: #0984e3; color: white; padding: 3px 10px; border-radius: 20px; font-size: 11px; }
        .badge-holiday { background: #fdcb6e; color: #333; padding: 3px 10px; border-radius: 20px; font-size: 11px; }
        .chart-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 25px; box-shadow: var(--shadow-card); }
        .chart-title { font-size: 16px; font-weight: 600; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .leave-card { background: var(--bg-white); border-radius: 16px; padding: 15px; margin-bottom: 15px; border-left: 4px solid #fdcb6e; transition: transform 0.2s; }
        .leave-card:hover { transform: translateX(5px); }
        .critical-card { background: rgba(233,69,96,0.1); border-left: 4px solid #e94560; border-radius: 16px; padding: 15px; margin-bottom: 15px; transition: transform 0.2s; }
        .critical-card:hover { transform: translateX(5px); background: rgba(233,69,96,0.15); }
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
                <div class="topbar-user"><div class="user-avatar">M</div><div class="user-info"><div class="user-name">Matron</div><div class="user-email">matron@hostel.com</div></div></div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Matron Dashboard</h1><p>Manage health records and leave requests for female students</p></div>
                <div class="page-header-actions">
                    <a href="leave_approvals.php" class="btn-primary"><i class="fa-regular fa-calendar-check"></i> Manage Leaves</a>
                    <button class="btn-outline" onclick="location.href='leave_sheet.php'"><i class="fa-solid fa-file-lines"></i> Leave Sheet</button>
                </div>
            </div>

            <?php if($holiday_open && $holiday_settings): ?>
            <div class="alert alert-info"><i class="fa-solid fa-umbrella-beach"></i> <strong>Holiday Leave Open!</strong></div>
            <?php endif; ?>

            <div class="stat-cards">
                <div class="stat-card total" onclick="location.href='students.php'"><div class="stat-card-top"><span class="stat-card-label">Total Girls</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $total_students; ?></div></div>
                <div class="stat-card pending" onclick="location.href='leave_approvals.php'"><div class="stat-card-top"><span class="stat-card-label">Pending Leaves</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $pending_leaves; ?></div></div>
                <div class="stat-card running" onclick="location.href='leave_approvals.php'"><div class="stat-card-top"><span class="stat-card-label">Approved Leaves</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $approved_leaves; ?></div></div>
                <div class="stat-card ended" onclick="location.href='critical_alerts.php'"><div class="stat-card-top"><span class="stat-card-label">Critical Health</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $health_records; ?></div></div>
            </div>

            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-solid fa-bolt"></i> Quick Actions</span></div>
                <div class="quick-actions">
                    <div class="action-btn" onclick="location.href='leave_approvals.php'"><i class="fa-regular fa-calendar-check fa-2x" style="color: var(--purple-main);"></i><div style="margin-top: 8px; font-weight: 600;">View Leave Requests</div><small><?php echo $pending_leaves; ?> pending</small></div>
                    <div class="action-btn" onclick="location.href='critical_alerts.php'"><i class="fa-solid fa-heartbeat fa-2x" style="color: #e94560;"></i><div style="margin-top: 8px; font-weight: 600;">Critical Health Cases</div><small><?php echo $health_records; ?> need attention</small></div>
                    <div class="action-btn" onclick="location.href='discipline.php'"><i class="fa-solid fa-gavel fa-2x" style="color: #6c5ce7;"></i><div style="margin-top: 8px; font-weight: 600;">Discipline</div><small><?php echo $discipline_count; ?> active records</small></div>
                    <div class="action-btn" onclick="location.href='leave_sheet.php'"><i class="fa-solid fa-file-lines fa-2x" style="color: #fdcb6e;"></i><div style="margin-top: 8px; font-weight: 600;">Leave Sheet</div><small>View approved sheet</small></div>
                </div>
            </div>

            <?php if(count($critical_health) > 0): ?>
            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-solid fa-heartbeat"></i> Critical Health Cases - Immediate Attention</span> <a href="critical_alerts.php" style="font-size:12px;">View All →</a></div>
                <?php foreach($critical_health as $student): ?>
                <div class="critical-card" onclick="location.href='critical_alerts.php?student=<?php echo $student['id']; ?>'" style="cursor:pointer;">
                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap;">
                        <div><strong><?php echo htmlspecialchars($student['full_name']); ?></strong><br><small>Reg: <?php echo $student['reg_number']; ?> | Room: <?php echo $student['room_number'] ?? 'N/A'; ?></small></div>
                        <div><span class="badge badge-danger"><?php echo strtoupper($student['severity'] ?? 'HIGH'); ?></span></div>
                    </div>
                    <div style="margin-top:10px;"><strong>Condition:</strong> <?php echo htmlspecialchars($student['condition_name'] ?? 'Not specified'); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-regular fa-clock"></i> Recent Pending Leave Requests (<?php echo count($pending_leave_list); ?>)</span> <a href="leave_approvals.php" style="font-size:12px;">View All →</a></div>
                <?php if(count($pending_leave_list) > 0): ?>
                    <?php foreach($pending_leave_list as $leave): ?>
                    <div class="leave-card">
                        <div style="display:flex; justify-content:space-between; flex-wrap:wrap; margin-bottom:10px;">
                            <div><strong><?php echo htmlspecialchars($leave['full_name']); ?></strong> <span class="<?php echo $leave['leave_type'] == 'holiday' ? 'badge-holiday' : 'badge-personal'; ?>"><?php echo $leave['leave_type_display']; ?></span><br><small>Reg: <?php echo $leave['reg_number']; ?> | Room: <?php echo $leave['room_number'] ?? 'N/A'; ?></small></div>
                            <span class="badge badge-warning">Pending</span>
                        </div>
                        <button class="btn-primary btn-sm" onclick="location.href='leave_approvals.php'"><i class="fa-solid fa-eye"></i> Review</button>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align:center;padding:30px;">No pending leave requests.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
