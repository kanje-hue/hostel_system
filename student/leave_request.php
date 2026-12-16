<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

$stmt = $pdo->prepare("
    SELECT s.*, u.username 
    FROM students s 
    JOIN users u ON s.user_id = u.id 
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if($student['is_blocked']) {
    $_SESSION['message'] = 'Your account is blocked. You cannot request leave.';
    header('Location: dashboard.php');
    exit();
}

$gender = $student['gender'];
$reviewer_role = ($gender == 'female') ? 'matron' : 'patron';
$reviewer_name = ucfirst($reviewer_role);
$profile_photo = $student['profile_photo'] ?? 'default.png';

// ============================================
// Check Personal Leave settings (leave_settings table)
// ============================================
$personal_settings = $pdo->prepare("SELECT * FROM leave_settings WHERE role = ?");
$personal_settings->execute([$reviewer_role]);
$personal_setting = $personal_settings->fetch();
$personal_open = $personal_setting && $personal_setting['accepting_requests'] == 1;
$personal_reason = $personal_setting['reason'] ?? '';
$personal_deadline = $personal_setting['deadline_date'] ?? null;

// ============================================
// Check Holiday Leave settings (holiday_leave_settings table)
// ============================================
$holiday_settings = $pdo->prepare("SELECT * FROM holiday_leave_settings WHERE role = ?");
$holiday_settings->execute([$reviewer_role]);
$holiday_setting = $holiday_settings->fetch();
$holiday_open = $holiday_setting && $holiday_setting['is_open'] == 1;
$holiday_notes = $holiday_setting['notes'] ?? '';

// ============================================
// Pending leave check
// ============================================
$pending_check = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE student_id = ? AND status = 'pending'");
$pending_check->execute([$student['id']]);
$has_pending = $pending_check->fetchColumn() > 0;

// ============================================
// Recent leaves (last 5)
// ============================================
$recent_leaves = $pdo->prepare("
    SELECT l.*,
           CASE WHEN l.leave_type = 'personal' THEN 'Personal'
                WHEN l.leave_type = 'holiday' THEN 'Holiday'
                ELSE 'Unknown' END as type_display
    FROM leave_requests l
    WHERE l.student_id = ?
    ORDER BY l.created_at DESC
    LIMIT 5
");
$recent_leaves->execute([$student['id']]);
$recent_leaves = $recent_leaves->fetchAll();

$total_leaves = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE student_id = ?");
$total_leaves->execute([$student['id']]);
$total_count = $total_leaves->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Request Leave - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .tab-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        .tab-btn {
            padding: 12px 24px;
            border-radius: 30px;
            background: var(--bg-white);
            border: 2px solid var(--border-color);
            color: var(--text-primary);
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: inherit;
        }
        .tab-btn:hover { border-color: var(--purple-main); color: var(--purple-main); }
        .tab-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }

        .selection-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        .selection-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 35px 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid var(--border-color);
            box-shadow: var(--shadow-card);
            position: relative;
        }
        .selection-card.open:hover {
            transform: translateY(-6px);
            border-color: var(--purple-main);
            box-shadow: 0 12px 40px rgba(108,92,231,0.2);
        }
        .selection-card.closed {
            opacity: 0.75;
            cursor: not-allowed;
            background: var(--bg-page);
        }
        .selection-card.closed:hover {
            transform: none;
            border-color: var(--border-color);
        }
        .selection-card .sel-icon {
            width: 70px;
            height: 70px;
            border-radius: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 18px;
            font-size: 30px;
        }
        .sel-icon.personal { background: rgba(108,92,231,0.15); color: var(--purple-main); }
        .sel-icon.holiday { background: rgba(253,203,110,0.2); color: #f39c12; }
        .sel-icon.closed { background: rgba(200,200,200,0.2); color: #999; }
        .selection-card h2 {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 10px;
        }
        .selection-card p {
            color: var(--text-muted);
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 15px;
        }
        .selection-card .badge {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }
        .badge-open { background: #00b894; color: white; }
        .badge-closed { background: #e94560; color: white; }
        .badge-locked { background: #6c757d; color: white; }

        .closed-reason {
            margin-top: 12px;
            padding: 10px 14px;
            background: rgba(233,69,96,0.08);
            border-radius: 10px;
            font-size: 12px;
            color: #b30000;
            text-align: left;
            line-height: 1.5;
        }

        .reviewer-info {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 16px;
            padding: 18px 24px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .reviewer-info .icon-circle {
            width: 50px;
            height: 50px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }
        .reviewer-info .text-block { flex: 1; min-width: 200px; }
        .reviewer-info h3 { font-size: 16px; font-weight: 700; margin-bottom: 4px; }
        .reviewer-info p { font-size: 13px; opacity: 0.95; }

        .pending-alert {
            background: rgba(253,203,110,0.15);
            border-left: 4px solid #fdcb6e;
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #8a6d00;
            font-size: 14px;
        }

        .recent-section {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 25px;
            box-shadow: var(--shadow-card);
        }
        .recent-section h3 {
            font-size: 18px;
            font-weight: 700;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--purple-main);
            margin-bottom: 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .recent-section h3 a {
            font-size: 13px;
            color: var(--purple-main);
            text-decoration: none;
            font-weight: 600;
        }
        .recent-section h3 a:hover { text-decoration: underline; }

        .leave-row {
            padding: 14px 0;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .leave-row:last-child { border-bottom: none; }
        .leave-row .destination { font-weight: 700; color: var(--text-primary); font-size: 15px; }
        .leave-row .dates { font-size: 13px; color: var(--text-muted); }
        .leave-row .badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-approved { background: #00b894; color: white; }
        .badge-pending { background: #fdcb6e; color: #333; }
        .badge-rejected { background: #e94560; color: white; }

        .empty-recent {
            text-align: center;
            padding: 30px;
            color: var(--text-muted);
        }
        .empty-recent i { font-size: 40px; opacity: 0.4; margin-bottom: 10px; display: block; }

        @media (max-width: 768px) {
            .selection-container { grid-template-columns: 1fr; }
            .reviewer-info { flex-direction: column; text-align: center; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'leave_request.php'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-user">
                    <div class="user-avatar"><img src="../uploads/profiles/<?php echo $profile_photo; ?>" alt="Profile" style="width:100%; height:100%; object-fit:cover; border-radius:50%;" onerror="this.src='../assets/images/default.png'"></div>
                    <div class="user-info"><div class="user-name"><?php echo htmlspecialchars($student['full_name']); ?></div><div class="user-email"><?php echo $student['reg_number']; ?></div></div>
                </div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Request Leave</h1>
                    <p>Choose the type of leave and submit your request</p>
                </div>
                <div class="page-header-actions">
                    <a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
                </div>
            </div>

            <!-- Reviewer Info Banner -->
            <div class="reviewer-info">
                <div class="icon-circle">
                    <i class="fa-solid fa-user-tie"></i>
                </div>
                <div class="text-block">
                    <h3>Your Leave Reviewer: <?php echo $reviewer_name; ?></h3>
                    <p>All your leave requests will be reviewed and approved by the <?php echo $reviewer_name; ?>.</p>
                </div>
            </div>

            <!-- Tab Bar -->
            <div class="tab-bar">
                <button class="tab-btn active" id="tabRequest" onclick="switchTab('request')">
                    <i class="fa-solid fa-paper-plane"></i> New Request
                </button>
                <button class="tab-btn" id="tabHistory" onclick="switchTab('history')">
                    <i class="fa-solid fa-clock-rotate-left"></i> Leave History (<?php echo $total_count; ?>)
                </button>
            </div>

            <!-- ═══════════════════════════════════════════ -->
            <!-- TAB 1: NEW REQUEST                          -->
            <!-- ═══════════════════════════════════════════ -->
            <div id="tabRequestContent">
                <?php if($has_pending): ?>
                <div class="pending-alert">
                    <i class="fa-solid fa-hourglass-half fa-lg"></i>
                    <div>
                        <strong>You have a pending leave request.</strong> Please wait for approval before submitting another request.
                    </div>
                </div>
                <?php endif; ?>

                <div class="selection-container">
                    <!-- ============================================ -->
                    <!-- Personal Leave Card - Controlled by leave_settings -->
                    <!-- ============================================ -->
                    <?php if($personal_open && !$has_pending): ?>
                        <div class="selection-card open" onclick="location.href='leave_personal.php'">
                            <div class="sel-icon personal"><i class="fa-solid fa-user"></i></div>
                            <h2>Personal / Individual Leave</h2>
                            <p>For sick leave, family emergencies, personal reasons, or any individual circumstances requiring your absence.</p>
                            <span class="badge badge-open">✓ Open</span>
                            <?php if($personal_deadline): ?>
                                <p style="margin-top: 12px; font-size: 12px; color: #b78a00;">
                                    <i class="fa-solid fa-clock"></i> Deadline: <?php echo date('M j, Y', strtotime($personal_deadline)); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="selection-card closed">
                            <div class="sel-icon closed"><i class="fa-solid fa-lock"></i></div>
                            <h2>Personal / Individual Leave</h2>
                            <p>For sick leave, family emergencies, personal reasons, or any individual circumstances requiring your absence.</p>
                            <span class="badge badge-locked">
                                <?php echo $has_pending ? '⏳ Pending Approval' : '✗ Closed'; ?>
                            </span>
                            <?php if(!$has_pending && $personal_reason): ?>
                                <div class="closed-reason">
                                    <strong><i class="fa-solid fa-info-circle"></i> Reason:</strong><br>
                                    <?php echo htmlspecialchars($personal_reason); ?>
                                </div>
                            <?php elseif(!$has_pending): ?>
                                <div class="closed-reason">
                                    <strong><i class="fa-solid fa-info-circle"></i> Notice:</strong><br>
                                    The <?php echo $reviewer_name; ?> is currently not accepting personal leave requests. Please check back later.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- ============================================ -->
                    <!-- Holiday Leave Card - Controlled by holiday_leave_settings -->
                    <!-- ============================================ -->
                    <?php if($holiday_open && !$has_pending): ?>
                        <div class="selection-card open" onclick="location.href='leave_holiday.php'">
                            <div class="sel-icon holiday"><i class="fa-solid fa-umbrella-beach"></i></div>
                            <h2>Holiday Leave</h2>
                            <p>For end-of-semester breaks, academic vacations, or planned holiday periods.</p>
                            <span class="badge badge-open">✓ Open</span>
                            <?php if($holiday_setting && $holiday_setting['deadline_date']): ?>
                                <p style="margin-top: 12px; font-size: 12px; color: #b78a00;">
                                    <i class="fa-solid fa-clock"></i> Deadline: <?php echo date('M j, Y', strtotime($holiday_setting['deadline_date'])); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="selection-card closed">
                            <div class="sel-icon closed"><i class="fa-solid fa-lock"></i></div>
                            <h2>Holiday Leave</h2>
                            <p>For end-of-semester breaks, academic vacations, or planned holiday periods.</p>
                            <span class="badge badge-locked">
                                <?php echo $has_pending ? '⏳ Pending Approval' : '✗ Closed'; ?>
                            </span>
                            <?php if(!$has_pending && $holiday_notes): ?>
                                <div class="closed-reason">
                                    <strong><i class="fa-solid fa-info-circle"></i> Notice:</strong><br>
                                    <?php echo htmlspecialchars($holiday_notes); ?>
                                </div>
                            <?php elseif(!$has_pending): ?>
                                <div class="closed-reason">
                                    <strong><i class="fa-solid fa-info-circle"></i> Notice:</strong><br>
                                    Holiday leave is currently closed by the <?php echo $reviewer_name; ?>.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════ -->
            <!-- TAB 2: HISTORY                              -->
            <!-- ═══════════════════════════════════════════ -->
            <div id="tabHistoryContent" style="display: none;">
                <div class="recent-section">
                    <h3>
                        <span><i class="fa-solid fa-clock-rotate-left"></i> Your Leave Requests</span>
                        <a href="leave_history.php">View Full History →</a>
                    </h3>

                    <?php if(count($recent_leaves) > 0): ?>
                        <?php foreach($recent_leaves as $lv): ?>
                            <div class="leave-row">
                                <div>
                                    <div class="destination"><?php echo htmlspecialchars($lv['destination']); ?></div>
                                    <div class="dates">
                                        <?php echo date('M j, Y', strtotime($lv['start_date'])); ?> -
                                        <?php echo date('M j, Y', strtotime($lv['end_date'])); ?>
                                        &nbsp;|&nbsp; <?php echo $lv['type_display']; ?>
                                    </div>
                                </div>
                                <div>
                                    <span class="badge badge-<?php echo $lv['status']; ?>">
                                        <?php echo ucfirst($lv['status']); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-recent">
                            <i class="fa-regular fa-calendar"></i>
                            <p>You haven't submitted any leave requests yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
function switchTab(tab) {
    const tabRequest = document.getElementById('tabRequest');
    const tabHistory = document.getElementById('tabHistory');
    const contentRequest = document.getElementById('tabRequestContent');
    const contentHistory = document.getElementById('tabHistoryContent');

    if (tab === 'request') {
        tabRequest.classList.add('active');
        tabHistory.classList.remove('active');
        contentRequest.style.display = 'block';
        contentHistory.style.display = 'none';
    } else {
        tabHistory.classList.add('active');
        tabRequest.classList.remove('active');
        contentRequest.style.display = 'none';
        contentHistory.style.display = 'block';
    }
}
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
    <script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
