<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../login.php');
    exit();
}

// Get student details
$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.email,
           r.room_number, r.floor, r.gender_allowed as room_gender,
           (SELECT bed_number FROM beds WHERE student_id = s.user_id AND status = 'occupied' LIMIT 1) as bed_number
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: ../login.php');
    exit();
}

// Get semester settings
$settings = $pdo->query("SELECT * FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$current_semester = $settings['current_semester'] ?? 1;
$total_semesters = $student['total_semesters'] ?? 6;

// Get application status for current semester
$application = $pdo->prepare("
    SELECT * FROM semester_applications 
    WHERE student_id = ? AND semester = ? 
    ORDER BY id DESC LIMIT 1
");
$application->execute([$student['id'], $current_semester]);
$application = $application->fetch();

$application_status = $application['status'] ?? 'not_applied';
$can_book_room = ($application_status == 'approved') && !$student['room_id'] && $student['blocked_from_applying'] != 1;

// Get pending leave request
$pending_leave = $pdo->prepare("
    SELECT * FROM leave_requests 
    WHERE student_id = ? AND status = 'pending' 
    ORDER BY created_at DESC LIMIT 1
");
$pending_leave->execute([$student['id']]);
$has_pending_leave = $pending_leave->fetch();

// Get health alerts
$health_alerts = $pdo->prepare("
    SELECT COUNT(*) FROM health_records 
    WHERE student_id = ? AND severity IN ('critical', 'high')
");
$health_alerts->execute([$student['id']]);
$alert_count = $health_alerts->fetchColumn();

// Get payment status
$payment = $pdo->prepare("
    SELECT status, amount FROM payments 
    WHERE student_id = ? 
    ORDER BY id DESC LIMIT 1
");
$payment->execute([$student['id']]);
$payment = $payment->fetch();
$payment_status = $payment['status'] ?? 'pending';

// Get roommates
$roommates = [];
if($student['room_id']) {
    $stmt = $pdo->prepare("
        SELECT s.full_name, s.reg_number, s.phone, s.gender,
               (SELECT bed_number FROM beds WHERE student_id = s.user_id LIMIT 1) as bed_number
        FROM students s
        WHERE s.room_id = ? AND s.id != ?
    ");
    $stmt->execute([$student['room_id'], $student['id']]);
    $roommates = $stmt->fetchAll();
}

$is_blocked = $student['is_blocked'] == 1;
$blocked_from_applying = $student['blocked_from_applying'] == 1;

// Get application history
$history = $pdo->prepare("
    SELECT sa.*, 
           CASE 
               WHEN sa.status = 'approved' THEN '✅ Approved'
               WHEN sa.status = 'rejected' THEN '❌ Rejected'
               ELSE '⏳ Pending'
           END as status_display
    FROM semester_applications sa
    WHERE sa.student_id = ?
    ORDER BY sa.semester DESC LIMIT 5
");
$history->execute([$student['id']]);
$history = $history->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Dashboard - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .welcome-card { background: linear-gradient(135deg, #667eea, #764ba2); border-radius: 24px; padding: 25px; color: white; margin-bottom: 25px; }
        .stat-card { cursor: default; transition: all 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .bed-info { background: var(--purple-pale); border-radius: 16px; padding: 20px; text-align: center; }
        .roommate-card { background: var(--bg-white); border-radius: 16px; padding: 15px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; box-shadow: var(--shadow-sm); transition: transform 0.2s; }
        .roommate-card:hover { transform: translateX(5px); }
        .alert-banner { background: rgba(233,69,96,0.12); border-left: 4px solid #e94560; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; }
        .alert-warning-banner { background: rgba(253,203,110,0.12); border-left: 4px solid #fdcb6e; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success-banner { background: rgba(0,184,148,0.12); border-left: 4px solid #00b894; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; }
        .quick-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-top: 15px; }
        .action-card { background: var(--bg-white); border-radius: 16px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.3s; border: 1px solid var(--border-color); }
        .action-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-md); }
        .action-card i { font-size: 2rem; margin-bottom: 10px; display: block; }
        .semester-progress { background: var(--bg-page); border-radius: 16px; padding: 15px; margin-bottom: 20px; }
        .progress-steps { display: flex; justify-content: space-between; margin-top: 15px; flex-wrap: wrap; gap: 10px; }
        .step { flex: 1; text-align: center; padding: 10px; border-radius: 12px; background: var(--bg-white); position: relative; }
        .step.completed { background: #00b894; color: white; }
        .step.current { background: var(--purple-main); color: white; }
        .step.pending { background: var(--bg-card); color: var(--text-muted); }
        .status-badge { display: inline-block; padding: 5px 15px; border-radius: 30px; font-size: 12px; font-weight: 600; }
        .status-approved { background: #00b894; color: white; }
        .status-pending { background: #fdcb6e; color: #333; }
        .status-rejected { background: #e94560; color: white; }
        .status-not-applied { background: #6c757d; color: white; }
        @media (max-width: 768px) {
            .quick-actions { grid-template-columns: repeat(2, 1fr); }
            .progress-steps { flex-direction: column; }
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-logo"><div class="logo-icon">H</div><div class="logo-text">HostelMS<sup>™</sup></div></div>
        <div class="sidebar-label">MENU</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
            <a href="reapply.php" class="nav-item">
                <span class="nav-icon"><i class="fa-solid fa-file-alt"></i></span>
                <span>Apply for Hostel</span>
                <?php if($application_status == 'pending'): ?>
                    <span class="nav-badge" style="background:#fdcb6e;">Pending</span>
                <?php elseif($application_status == 'approved'): ?>
                    <span class="nav-badge" style="background:#00b894;">Approved</span>
                <?php elseif($application_status == 'rejected'): ?>
                    <span class="nav-badge" style="background:#e94560;">Rejected</span>
                <?php endif; ?>
            </a>
            <a href="profile.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-user"></i></span><span>My Profile</span></a>
            <?php if($can_book_room): ?>
                <a href="book_room.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-bed"></i></span><span>Book Room</span></a>
            <?php endif; ?>
            <a href="leave_request.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-calendar"></i></span><span>Request Leave</span></a>
            <a href="payments.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-credit-card"></i></span><span>Payments</span></a>
            <a href="invite_friend.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-user-plus"></i></span><span>Invite Friend</span></a>
        </nav>
        <div class="sidebar-label">GENERAL</div>
        <nav class="sidebar-nav"><a href="../logout.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a></nav>
        <div class="sidebar-spacer"></div>
    </aside>

    <!-- Main Content -->
    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-icon-btn"><i class="fa-regular fa-bell"></i><span class="badge-dot"></span></div>
                <div class="topbar-user"><div class="user-avatar"><?php echo strtoupper(substr($student['full_name'], 0, 1)); ?></div><div class="user-info"><div class="user-name"><?php echo htmlspecialchars($student['full_name']); ?></div><div class="user-email"><?php echo $student['reg_number']; ?></div></div></div>
            </div>
        </header>

        <main class="page-content">
            <!-- Welcome Banner -->
            <div class="welcome-card">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                    <div>
                        <h1 style="font-size: 28px;">Welcome back, <?php echo htmlspecialchars($student['full_name']); ?>!</h1>
                        <p style="opacity: 0.9; margin-top: 5px;">Registration Number: <?php echo $student['reg_number']; ?> | Semester <?php echo $student['current_semester'] ?: $current_semester; ?> of <?php echo $total_semesters; ?></p>
                    </div>
                    <div><i class="fa-solid fa-graduation-cap fa-3x"></i></div>
                </div>
            </div>

            <!-- Alerts -->
            <?php if($is_blocked): ?>
            <div class="alert-banner"><i class="fa-solid fa-ban"></i> <strong>Account Restricted!</strong> <?php echo htmlspecialchars($student['blocked_reason']); ?></div>
            <?php endif; ?>

            <?php if($blocked_from_applying && !$is_blocked): ?>
            <div class="alert-banner"><i class="fa-solid fa-ban"></i> <strong>Application Blocked!</strong> <?php echo htmlspecialchars($student['block_apply_reason']); ?></div>
            <?php endif; ?>

            <?php if($alert_count > 0 && !$is_blocked): ?>
            <div class="alert-banner"><i class="fa-solid fa-heartbeat"></i> <strong>Health Alert!</strong> You have <?php echo $alert_count; ?> critical health condition(s). Matron has been notified.</div>
            <?php endif; ?>

            <?php if($has_pending_leave && !$is_blocked): ?>
            <div class="alert-warning-banner"><i class="fa-solid fa-clock"></i> <strong>Leave Request Pending!</strong> Your leave request is awaiting approval.</div>
            <?php endif; ?>

            <?php if($application_status == 'approved' && !$student['room_id'] && !$is_blocked): ?>
            <div class="alert-success-banner"><i class="fa-solid fa-check-circle"></i> <strong>Application Approved!</strong> You can now book a room. <a href="book_room.php" style="color: #00b894;">Click here to book →</a></div>
            <?php endif; ?>

            <?php if($application_status == 'pending'): ?>
            <div class="alert-warning-banner"><i class="fa-solid fa-hourglass-half"></i> <strong>Application Pending!</strong> Your hostel application is being reviewed.</div>
            <?php endif; ?>

            <?php if($application_status == 'rejected'): ?>
            <div class="alert-banner"><i class="fa-solid fa-times-circle"></i> <strong>Application Rejected!</strong> Contact administration for more information.</div>
            <?php endif; ?>

            <?php if($application_status == 'not_applied' && !$blocked_from_applying && !$is_blocked): ?>
            <div class="alert-warning-banner"><i class="fa-solid fa-file-alt"></i> <strong>Application Required!</strong> You need to apply for hostel accommodation for Semester <?php echo $current_semester; ?>. <a href="reapply.php" style="color: #fdcb6e;">Apply now →</a></div>
            <?php endif; ?>

            <!-- Semester Progress -->
            <div class="semester-progress">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                    <div><strong><i class="fa-solid fa-calendar-alt"></i> Academic Progress</strong></div>
                    <div><small>Current: Semester <?php echo $current_semester; ?> | Total: <?php echo $total_semesters; ?> semesters</small></div>
                </div>
                <div class="progress-steps">
                    <?php for($i = 1; $i <= $total_semesters; $i++): 
                        if($i < $student['current_semester']): ?>
                            <div class="step completed">Semester <?php echo $i; ?> <i class="fa-solid fa-check"></i></div>
                        <?php elseif($i == $student['current_semester']): ?>
                            <div class="step current">Semester <?php echo $i; ?> <i class="fa-solid fa-book-open"></i></div>
                        <?php else: ?>
                            <div class="step pending">Semester <?php echo $i; ?></div>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stat-cards">
                <div class="stat-card total">
                    <div class="stat-card-top"><span class="stat-card-label">Room Number</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $student['room_number'] ?? 'Not Assigned'; ?></div>
                    <div class="stat-card-sub"><?php echo $student['floor'] ?? ''; ?> Floor</div>
                </div>
                <div class="stat-card running">
                    <div class="stat-card-top"><span class="stat-card-label">Bed Number</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $student['bed_number'] ?? 'Not Assigned'; ?></div>
                </div>
                <div class="stat-card ended">
                    <div class="stat-card-top"><span class="stat-card-label">Guardian Contact</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><small><?php echo $student['guardian_phone']; ?></small></div>
                </div>
                <div class="stat-card pending">
                    <div class="stat-card-top"><span class="stat-card-label">Payment Status</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><small><?php echo ucfirst($payment_status); ?></small></div>
                </div>
            </div>

            <!-- Application Status Card -->
            <div class="dashboard-card" style="margin-bottom: 25px;">
                <div class="card-header">
                    <h3><i class="fa-solid fa-file-alt"></i> Hostel Application Status</h3>
                    <a href="reapply.php">View Details →</a>
                </div>
                <div class="card-body">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                        <div>
                            <strong>Semester <?php echo $current_semester; ?> Application:</strong><br>
                            <?php if($application_status == 'approved'): ?>
                                <span class="status-badge status-approved"><i class="fa-solid fa-check-circle"></i> Approved</span>
                            <?php elseif($application_status == 'pending'): ?>
                                <span class="status-badge status-pending"><i class="fa-solid fa-hourglass-half"></i> Pending Review</span>
                            <?php elseif($application_status == 'rejected'): ?>
                                <span class="status-badge status-rejected"><i class="fa-solid fa-times-circle"></i> Rejected</span>
                            <?php else: ?>
                                <span class="status-badge status-not-applied"><i class="fa-solid fa-clock"></i> Not Applied</span>
                            <?php endif; ?>
                        </div>
                        <?php if($application_status == 'not_applied' && !$blocked_from_applying && !$is_blocked): ?>
                            <a href="reapply.php" class="btn-primary">Apply Now</a>
                        <?php elseif($application_status == 'approved' && !$student['room_id']): ?>
                            <a href="book_room.php" class="btn-primary">Book a Room</a>
                        <?php endif; ?>
                    </div>
                    <?php if($application && $application['application_reason']): ?>
                        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid var(--border-color);">
                            <small><strong>Your reason:</strong> <?php echo htmlspecialchars(substr($application['application_reason'], 0, 100)); ?>...</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick Actions Grid -->
            <div class="dashboard-card" style="margin-bottom: 25px;">
                <div class="card-header">
                    <h3><i class="fa-solid fa-bolt"></i> Quick Actions</h3>
                </div>
                <div class="card-body">
                    <div class="quick-actions">
                        <?php if($application_status == 'not_applied' && !$blocked_from_applying && !$is_blocked): ?>
                            <div class="action-card" onclick="location.href='reapply.php'">
                                <i class="fa-solid fa-file-alt" style="color: var(--purple-main);"></i>
                                <div><strong>Apply for Hostel</strong></div>
                                <small>Submit application</small>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($application_status == 'approved' && !$student['room_id'] && !$is_blocked): ?>
                            <div class="action-card" onclick="location.href='book_room.php'">
                                <i class="fa-solid fa-bed" style="color: #00b894;"></i>
                                <div><strong>Book a Room</strong></div>
                                <small>Select your room</small>
                            </div>
                        <?php endif; ?>
                        
                        <div class="action-card" onclick="location.href='leave_request.php'">
                            <i class="fa-regular fa-calendar-alt" style="color: #fdcb6e;"></i>
                            <div><strong>Request Leave</strong></div>
                            <small>Submit leave request</small>
                        </div>
                        
                        <div class="action-card" onclick="location.href='profile.php'">
                            <i class="fa-solid fa-user-edit" style="color: #0984e3;"></i>
                            <div><strong>Update Profile</strong></div>
                            <small>Edit contact info</small>
                        </div>
                        
                        <div class="action-card" onclick="location.href='invite_friend.php'">
                            <i class="fa-solid fa-user-plus" style="color: #6c5ce7;"></i>
                            <div><strong>Invite Friend</strong></div>
                            <small>Share room link</small>
                        </div>
                        
                        <div class="action-card" onclick="location.href='payments.php'">
                            <i class="fa-solid fa-credit-card" style="color: #e94560;"></i>
                            <div><strong>Make Payment</strong></div>
                            <small>Pay hostel fees</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Room Information & Roommates -->
            <div class="middle-row">
                <div class="analytics-card">
                    <div class="analytics-card-header"><div><h2>Your <span>Room Information</span></h2></div></div>
                    <?php if($student['room_id']): ?>
                        <div class="bed-info">
                            <i class="fa-solid fa-bed fa-2x"></i>
                            <h3 style="margin: 10px 0;">Room <?php echo $student['room_number']; ?></h3>
                            <p>Bed: <?php echo $student['bed_number']; ?> | Floor: <?php echo $student['floor']; ?></p>
                            <p>Gender: <?php echo ucfirst($student['room_gender']); ?></p>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; padding: 30px;">
                            <i class="fa-solid fa-bed fa-3x" style="color: var(--text-muted);"></i>
                            <p style="margin-top: 15px;">You haven't booked a room yet.</p>
                            <?php if($application_status == 'approved' && !$is_blocked): ?>
                                <a href="book_room.php" class="btn-primary" style="display: inline-block; margin-top: 15px;">Book Now</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="meeting-card">
                    <div class="meeting-card-header">
                        <div class="meeting-icon"><i class="fa-solid fa-chart-line"></i></div>
                        <div class="meeting-meta"><div class="meeting-tag">Academic Info</div></div>
                    </div>
                    <div class="meeting-title">Semester <?php echo $student['current_semester'] ?: $current_semester; ?> Progress</div>
                    <div class="progress-container">
                        <div class="progress-label">
                            <span>Semester Completion</span>
                            <span><?php echo round(($student['current_semester'] / $total_semesters) * 100); ?>%</span>
                        </div>
                        <div class="progress-bar"><div class="progress-fill primary" style="width: <?php echo round(($student['current_semester'] / $total_semesters) * 100); ?>%"></div></div>
                    </div>
                    <div><small>Program Duration: <?php echo $total_semesters; ?> semesters (<?php echo floor($total_semesters / 2); ?> years)</small></div>
                </div>
            </div>

            <!-- Roommates Section -->
            <?php if(count($roommates) > 0): ?>
            <div class="team-card">
                <div class="team-card-header"><h2>👥 Your Roommates (Room <?php echo $student['room_number']; ?>)</h2></div>
                <?php foreach($roommates as $roommate): ?>
                <div class="roommate-card">
                    <div>
                        <strong><?php echo htmlspecialchars($roommate['full_name']); ?></strong><br>
                        <small>Reg: <?php echo $roommate['reg_number']; ?> | Bed: <?php echo $roommate['bed_number']; ?></small>
                    </div>
                    <div>
                        <span class="badge badge-info"><?php echo ucfirst($roommate['gender']); ?></span>
                        <br><small><?php echo $roommate['phone'] ?: 'No phone'; ?></small>
                    </div>
                </div>
                <?php endforeach; ?>
                <div style="margin-top: 15px;">
                    <a href="invite_friend.php" class="btn-primary" style="display: block; text-align: center;">
                        <i class="fa-solid fa-user-plus"></i> Invite More Friends
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Application History -->
            <?php if(count($history) > 0): ?>
            <div class="team-card">
                <div class="team-card-header"><h2>📋 Application History</h2></div>
                <?php foreach($history as $h): ?>
                <div class="roommate-card" style="justify-content: space-between;">
                    <div><strong>Semester <?php echo $h['semester']; ?></strong><br><small>Applied: <?php echo date('M j, Y', strtotime($h['created_at'])); ?></small></div>
                    <div><span class="status-badge status-<?php echo $h['status']; ?>"><?php echo $h['status_display']; ?></span></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>