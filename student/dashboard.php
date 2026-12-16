<?php
// ============================================
// PROTECTED PAGE — Student only
// ============================================
require_once '../config/auth_check.php';
protectPage('student');

// ============================================
// VERIFICATION GATE
// ============================================
$stmt = $pdo->prepare("SELECT verification_status FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$verification_status = $stmt->fetchColumn();

if ($verification_status !== 'ACTIVE') {
    $_SESSION['message'] = 'Please complete verification to access your dashboard.';
    $_SESSION['message_type'] = 'warning';
    header('Location: ../verify-student.php');
    exit();
}
// ============================================
// END VERIFICATION GATE
// ============================================

// Get student details
$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.email, u.is_verified,
           r.room_number, r.floor,
           (SELECT bed_number FROM beds WHERE student_id = s.user_id AND status = 'occupied' LIMIT 1) as bed_number
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();


// Fetch true pending balance for the current semester
$stmt = $pdo->prepare("
    SELECT SUM(amount) as total_pending 
    FROM payments 
    WHERE student_id = ? AND status = 'pending' AND semester = ?
");
$stmt->execute([$student['id'], $student['current_semester'] ?? 1]);
$pending_balance = (float)$stmt->fetchColumn();

$payment_status = ($pending_balance > 0) ? 'Pending' : 'Paid';
$pending_amount = $pending_balance;

if(!$student) {
    header('Location: ../login.php');
    exit();
}

// Check completion status
$profile_completed = $student['profile_completed'] == 1;
$needs_agreement = $student['agreed_to_rules'] == 0;
$has_room = !empty($student['room_id']);
$all_steps_complete = $profile_completed && !$needs_agreement && $has_room;

// Redirect if profile not completed
if(!$profile_completed) {
    header('Location: complete_profile.php');
    exit();
}

// Compute progress bar percentage (0-100)
$progress = 0;
if ($profile_completed) $progress += 33;
if (!$needs_agreement) $progress += 33;
if ($has_room) $progress += 34;

// Get current semester
$settings = $pdo->query("SELECT * FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$current_semester = $settings['current_semester'] ?? 1;

// Get payment status
$payment = $pdo->prepare("
    SELECT status, amount FROM payments 
    WHERE student_id = ? 
    ORDER BY id DESC LIMIT 1
");
$payment->execute([$student['id']]);
$payment = $payment->fetch();

$payment_amount = $payment['amount'] ?? 0;

// Get roommates
$roommates = [];
if($has_room) {
    $stmt = $pdo->prepare("
        SELECT s.full_name, s.reg_number, s.phone,
               (SELECT bed_number FROM beds WHERE student_id = s.user_id LIMIT 1) as bed_number
        FROM students s
        WHERE s.room_id = ? AND s.id != ?
        ORDER BY s.full_name
    ");
    $stmt->execute([$student['room_id'], $student['id']]);
    $roommates = $stmt->fetchAll();
}

// Pending leave check
$pending_leave = $pdo->prepare("
    SELECT COUNT(*) FROM leave_requests 
    WHERE student_id = ? AND status = 'pending'
");
$pending_leave->execute([$student['id']]);
$has_pending_leave = $pending_leave->fetchColumn() > 0;

$profile_photo = $student['profile_photo'] ?? 'default.png';
$message = $_SESSION['message'] ?? '';
$message_type = $_SESSION['message_type'] ?? '';
unset($_SESSION['message']);
unset($_SESSION['message_type']);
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
        .welcome-card {
            background: linear-gradient(135deg, #7B3FE4, #B57BEE);
            border-radius: 24px;
            padding: 30px;
            color: white;
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }
        .welcome-card::after {
            content: '';
            position: absolute;
            top: -50%; right: -50%;
            width: 300px; height: 300px;
            background: rgba(255,255,255,0.05);
            border-radius: 50%;
        }
        .profile-photo-large {
            width: 80px; height: 80px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid rgba(255,255,255,0.3);
        }
        .btn-edit-photo {
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 6px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: 500;
            font-size: 13px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-edit-photo:hover { background: rgba(255,255,255,0.35); }

        /* Onboarding Banner (compact) */
        .onboarding-banner {
            background: linear-gradient(135deg, #7B3FE4, #B57BEE);
            border-radius: 16px;
            padding: 18px 24px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            box-shadow: 0 4px 20px rgba(243, 156, 18, 0.2);
        }
        .onboarding-banner.complete {
            background: linear-gradient(135deg, #7B3FE4, #B57BEE);
            box-shadow: 0 4px 20px rgba(0, 184, 148, 0.2);
        }
        .onboarding-banner .ob-icon {
            font-size: 32px;
            color: white;
        }
        .onboarding-banner .ob-content {
            flex: 1;
            color: white;
            min-width: 200px;
        }
        .onboarding-banner .ob-content h3 {
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .onboarding-banner .ob-content p {
            font-size: 13px;
            opacity: 0.95;
            margin-bottom: 10px;
        }
        .onboarding-banner .ob-progress-track {
            width: 100%;
            max-width: 320px;
            height: 8px;
            background: rgba(255,255,255,0.3);
            border-radius: 10px;
            overflow: hidden;
        }
        .onboarding-banner .ob-progress-fill {
            height: 100%;
            background: white;
            border-radius: 10px;
            transition: width 0.6s ease;
        }
        .onboarding-banner .ob-btn {
            background: white;
            color: #f39c12;
            padding: 10px 22px;
            border-radius: 30px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .onboarding-banner .ob-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.15);
        }
        .onboarding-banner.complete .ob-btn { color: #00b894; }

        /* Stat Cards */
        .stat-card {
            cursor: pointer;
            transition: all 0.3s ease;
            padding: 22px;
            color: white !important;
            border-radius: 20px;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 8px 30px rgba(0,0,0,0.15); }
        .stat-card .stat-value { font-size: 30px; font-weight: 800; color: white !important; margin: 8px 0; }
        .stat-card .stat-label { font-size: 13px; color: rgba(255,255,255,0.9) !important; }
        .stat-card .stat-card-label { font-size: 12px; font-weight: 600; letter-spacing: 0.5px; color: rgba(255,255,255,0.9) !important; text-transform: uppercase; }
        .stat-card.total { background: linear-gradient(135deg, #7B3FE4, #B57BEE); }
        .stat-card.running { background: linear-gradient(135deg, #7B3FE4, #B57BEE); }
        .stat-card.ended { background: linear-gradient(135deg, #7B3FE4, #B57BEE); }
        .stat-card.pending { background: linear-gradient(135deg, #7B3FE4, #B57BEE); color: #ffffff !important; }
        .stat-card.pending .stat-value, .stat-card.pending .stat-label, .stat-card.pending .stat-card-label { color: #ffffff !important; }

        /* Quick Actions */
        .dashboard-card {
            background: linear-gradient(135deg, #7B3FE4, #B57BEE);
            border-radius: 20px;
            padding: 25px;
            box-shadow: var(--shadow-card);
            margin-bottom: 25px;
        }
        .dashboard-card .card-header h3 {
            font-size: 18px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--purple-main);
            margin-bottom: 18px;
        }
        .dashboard-card .card-header h3 i { color: var(--purple-main); }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 15px;
        }
        .action-card {
            background: linear-gradient(135deg, #7B3FE4, #B57BEE);
            border-radius: 14px;
            padding: 18px 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }
        .action-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
            border-color: var(--purple-main);
        }
        .action-card i { font-size: 1.8rem; margin-bottom: 10px; display: block; }
        .action-card strong { font-size: 14px; display: block; margin-bottom: 3px; color: #ffffff; }
        .action-card small { font-size: 12px; color: var(--text-muted); }
        .action-card.disabled { opacity: 0.5; cursor: not-allowed; }
        .action-card.disabled:hover { transform: none; box-shadow: none; border-color: var(--border-color); }

        /* Roommates */
        .roommate-card {
            background: linear-gradient(135deg, #7B3FE4, #B57BEE);
            border-radius: 12px;
            padding: 14px 18px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .roommate-card strong { font-size: 15px; color: #ffffff; }
        .roommate-card small { font-size: 13px; color: var(--text-muted); }

        /* Alerts */
        .alert-banner {
            padding: 14px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .alert-critical { background: rgba(233,69,96,0.1); border-left: 4px solid #e94560; color: #e94560; }
        .alert-warning { background: rgba(253,203,110,0.15); border-left: 4px solid #fdcb6e; color: #b78a00; }
        .alert-success { background: rgba(0,184,148,0.1); border-left: 4px solid #00b894; color: #00b894; }
        .alert-banner a { color: inherit; font-weight: 700; text-decoration: underline; }

        @media (max-width: 768px) {
            .quick-actions { grid-template-columns: repeat(2, 1fr); }
            .onboarding-banner { flex-direction: column; text-align: center; }
            .onboarding-banner .ob-progress-track { max-width: 100%; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>




<style>
    /* --- THEME VARIABLES --- */
    :root {
        /* Light Mode (Default) */
        --dash-bg: #f0eef5;
        --dash-text: #1a1a2e;
        --dash-text-muted: #6b7280;
        --card-bg: linear-gradient(135deg, #7B3FE4 0%, #B57BEE 100%);
        --card-text: #ffffff;
        --card-text-muted: rgba(255, 255, 255, 0.8);
        --card-shadow: 0 12px 30px -10px rgba(123, 63, 228, 0.4);
        --card-hover: translateY(-4px);
    }

    /* Dark Mode (Toggled via JS) */
    [data-theme="dark"] {
        --dash-bg: #0f172a;
        --dash-text: #ffffff;
        --dash-text-muted: #94a3b8;
        --card-bg: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);
        --card-text: #ffffff;
        --card-text-muted: rgba(255, 255, 255, 0.6);
        --card-shadow: 0 12px 30px -10px rgba(0, 0, 0, 0.5);
        --card-hover: translateY(-4px);
    }

    /* --- DASHBOARD LAYOUT --- */
    .main-content {
        background-color: var(--dash-bg) !important;
        min-height: 100vh;
        transition: background-color 0.4s ease;
    }

    /* --- PURPLE GRADIENT CARDS --- */
    .purple-card {
        background: var(--card-bg) !important;
        border-radius: 20px !important;
        padding: 24px !important;
        color: var(--card-text) !important;
        box-shadow: var(--card-shadow) !important;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        position: relative;
        overflow: hidden;
        border: none !important;
    }
    
    .purple-card:hover {
        transform: var(--card-hover);
        box-shadow: 0 20px 40px -10px rgba(123, 63, 228, 0.6) !important;
    }

    /* --- WHITE CARDS (For the Chart & Actions) --- */
    .white-card {
        background: var(--dash-bg) !important;
        border-radius: 20px !important;
        padding: 24px !important;
        box-shadow: 0 4px 20px rgba(0,0,0,0.05) !important;
        border: 1px solid rgba(0,0,0,0.05) !important;
        transition: background-color 0.4s ease;
    }
    [data-theme="dark"] .white-card {
        background: #1e293b !important;
        border-color: #334155 !important;
    }

    /* --- TYPOGRAPHY --- */
    .purple-card .label { text-transform: uppercase; letter-spacing: 1px; font-size: 12px; font-weight: 700; color: var(--card-text-muted) !important; }
    .purple-card .stat-value { font-size: 38px; font-weight: 800; margin: 8px 0; color: var(--card-text) !important; text-shadow: 0 2px 10px rgba(0,0,0,0.15); }
    
    .white-card h2, .white-card h3, .white-card .label { color: var(--dash-text) !important; }
    .white-card p, .white-card span { color: var(--dash-text-muted) !important; }

    /* --- GRID --- */
    .dash-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 20px;
        margin-bottom: 24px;
    }
    .dash-main-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 20px;
        margin-bottom: 24px;
    }

    /* --- BUTTONS --- */
    .dash-btn {
        background: rgba(123, 63, 228, 0.1); border: 1px solid rgba(123, 63, 228, 0.2);
        color: #7B3FE4; padding: 10px 20px; border-radius: 12px; font-weight: 600; cursor: pointer; transition: 0.2s;
        text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    }
    .dash-btn:hover { background: rgba(123, 63, 228, 0.2); }
    
    [data-theme="dark"] .dash-btn { color: #B57BEE; border-color: rgba(181, 123, 238, 0.2); }
    [data-theme="dark"] .dash-btn:hover { background: rgba(181, 123, 238, 0.15); }

    /* Arrow icon in top right of purple cards */
    .card-arrow {
        position: absolute; top: 20px; right: 20px;
        width: 28px; height: 28px; border-radius: 50%;
        background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center;
        font-size: 12px; color: #fff;
    }

    @media (max-width: 1024px) {
        .dash-grid { grid-template-columns: repeat(2, 1fr); }
        .dash-main-grid { grid-template-columns: 1fr; }
    }
</style>


<style>
    /* --- ENTRY ANIMATIONS (Slide Up & Fade In) --- */
    @keyframes slideUpFade {
        0% { opacity: 0; transform: translateY(30px); }
        100% { opacity: 1; transform: translateY(0); }
    }
    
    .animate-card {
        animation: slideUpFade 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        opacity: 0;
    }

    /* Staggered Delays for the 4 main cards */
    .dash-grid .purple-card:nth-child(1) { animation-delay: 0.05s; }
    .dash-grid .purple-card:nth-child(2) { animation-delay: 0.15s; }
    .dash-grid .purple-card:nth-child(3) { animation-delay: 0.25s; }
    .dash-grid .purple-card:nth-child(4) { animation-delay: 0.35s; }

    /* Delay for the bottom row */
    .dash-main-grid .white-card:nth-child(1) { animation-delay: 0.45s; }
    .dash-main-grid .white-card:nth-child(2) { animation-delay: 0.55s; }

    /* --- LARGER PROFILE BADGE --- */
    .profile-badge {
        display: flex; align-items: center; gap: 16px; 
        background: var(--bg-white); padding: 8px 24px 8px 8px; 
        border-radius: 50px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); 
        cursor: pointer; transition: transform 0.2s, box-shadow 0.2s;
        border: 1px solid var(--border-color);
    }
    .profile-badge:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    .profile-avatar {
        width: 64px; height: 64px; border-radius: 50%; 
        object-fit: cover; border: 3px solid #fff; 
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    .profile-name { font-size: 18px; font-weight: 800; color: var(--dash-text); line-height: 1.2; }
    .profile-role { font-size: 13px; font-weight: 500; color: var(--dash-text-muted); }

    /* --- QUICK ACTION BUTTONS (Purple Gradient) --- */
    .quick-action-btn {
        background: var(--card-bg) !important;
        color: #ffffff !important;
        border: none !important;
        padding: 16px 20px !important;
        box-shadow: 0 8px 20px -8px rgba(123, 63, 228, 0.4) !important;
    }
    .quick-action-btn:hover {
        transform: translateX(4px) !important;
        box-shadow: 0 12px 25px -8px rgba(123, 63, 228, 0.6) !important;
    }
</style>




</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'dashboard.php'; include __DIR__ . '/../includes/app_sidebar.php'; ?>

    






<div class="main-content" style="padding: 30px 40px;">

    <!-- Top Bar: 3 Columns -->
    <div style="display: grid; grid-template-columns: 1fr 2fr 1fr; align-items: center; margin-bottom: 40px;">
        
        <!-- Left: Large Profile (Image Up, Name Down) -->
        <?php 
            $avatar_path = '/hostel_system/uploads/profiles/' . ($student['profile_photo'] ?? 'default.png');
            if (!file_exists($_SERVER['DOCUMENT_ROOT'] . $avatar_path) || empty($student['profile_photo'])) {
                $avatar_path = 'https://ui-avatars.com/api/?name=' . urlencode($student['full_name'] ?? 'User') . '&background=7B3FE4&color=fff&size=128';
            }
        ?>
        <div class="profile-col" onclick="window.location.href='profile.php'" style="justify-self: start; display: flex; flex-direction: column; align-items: center; cursor: pointer;">
            <img src="<?= $avatar_path ?>" alt="Profile" style="width: 85px; height: 85px; border-radius: 50%; object-fit: cover; border: 4px solid #fff; box-shadow: 0 4px 15px rgba(123, 63, 228, 0.3); margin-bottom: 8px;">
            <div style="text-align: center;">
                <div style="font-size: 16px; font-weight: 800; color: var(--dash-text);"><?= htmlspecialchars($student['full_name'] ?? 'Student') ?></div>
                <div style="font-size: 13px; color: var(--dash-text-muted);">Semester <?= htmlspecialchars($student['current_semester'] ?? 1) ?></div>
            </div>
        </div>

        <!-- Center: Bold Title (Matching card font style) -->
        <div style="justify-self: center; text-align: center;">
            <h1 style="font-family: 'Poppins', sans-serif; font-size: 22px; font-weight: 800; color: var(--dash-text); letter-spacing: 1px; margin: 0; line-height: 1.2;">
                DON BOSCO KIITEC HOSTEL MANAGEMENT SYSTEM <br> 
                <span style="font-size: 15px; color: #7B3FE4; font-weight: 700; letter-spacing: 1.5px;">STUDENTS DASHBOARD</span>
            </h1>
        </div>

        <!-- Right: Theme Toggle -->
        <div style="justify-self: end;">
            <button id="themeToggle" class="dash-btn" onclick="toggleTheme()" style="border-radius: 50%; width: 48px; height: 48px; padding: 0; background: var(--bg-white); border: 1px solid var(--border-color); box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                <i class="fa-solid fa-moon" id="themeIcon" style="font-size: 20px;"></i>
            </button>
        </div>
    </div>

    <!-- 4 Main Cards Grid -->
    <div class="dash-grid">
        <div class="purple-card animate-card">
            <div class="card-arrow"><i class="fa-solid fa-arrow-up-right"></i></div>
            <div class="label">Room</div>
            <div class="stat-value"><?= htmlspecialchars($student['room_number'] ?? 'N/A') ?></div>
            <div style="font-size: 13px; color: var(--card-text-muted);"><?= htmlspecialchars($student['floor'] ?? 'Assigned') ?> Floor</div>
        </div>

        <div class="purple-card animate-card">
            <div class="card-arrow"><i class="fa-solid fa-arrow-up-right"></i></div>
            <div class="label">Bed</div>
            <div class="stat-value"><?= htmlspecialchars($student['bed_number'] ?? 'N/A') ?></div>
            <div style="font-size: 13px; color: var(--card-text-muted);">Assigned bed</div>
        </div>

        <div class="purple-card animate-card">
            <div class="card-arrow"><i class="fa-solid fa-arrow-up-right"></i></div>
            <div class="label">Payment</div>
            <div class="stat-value"><?= ucfirst($payment_status ?? 'Pending') ?></div>
            <div style="font-size: 13px; color: var(--card-text-muted);">TSh <?= number_format($pending_amount ?? 30000) ?></div>
        </div>

        <div class="purple-card animate-card">
            <div class="card-arrow"><i class="fa-solid fa-arrow-up-right"></i></div>
            <div class="label">Semester</div>
            <div class="stat-value"><?= htmlspecialchars($student['current_semester'] ?? 1) ?></div>
            <div style="font-size: 13px; color: var(--card-text-muted);"><?= htmlspecialchars($student['academic_year'] ?? '2025-2026') ?></div>
        </div>
    </div>

    <!-- Bottom Row -->
    <div class="dash-main-grid">
        
        <!-- Left: Chart (Animation Forced) -->
        <div class="white-card animate-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <div>
                    <h3 style="font-size: 18px; font-weight: 700; margin: 0;">Activity Pulse</h3>
                    <p style="font-size: 13px; margin: 4px 0 0;">Your weekly dashboard engagement</p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <button class="dash-btn" style="padding: 6px 14px; font-size: 12px; background: rgba(123, 63, 228, 0.15);">Weekly</button>
                    <button class="dash-btn" style="padding: 6px 14px; font-size: 12px;">Monthly</button>
                </div>
            </div>
            <div style="height: 250px; width: 100%;">
                <canvas id="activityChart"></canvas>
            </div>
        </div>

        <!-- Right: Quick Actions (Animation Forced) -->
        <div class="white-card animate-card" style="display: flex; flex-direction: column; gap: 16px;">
            <h3 style="font-size: 18px; font-weight: 700; margin: 0 0 8px;">Quick Actions</h3>
            
            <a href="leave_request.php" class="dash-btn quick-action-btn" style="justify-content: space-between;">
                Request Leave <i class="fa-solid fa-calendar-plus"></i>
            </a>
            <a href="payments.php" class="dash-btn quick-action-btn" style="justify-content: space-between;">
                View Payments <i class="fa-solid fa-credit-card"></i>
            </a>
            <a href="discipline_status.php" class="dash-btn quick-action-btn" style="justify-content: space-between;">
                Discipline Status <i class="fa-solid fa-scale-balanced"></i>
            </a>
        </div>

    </div>

</div>

<!-- Chart & Theme Scripts -->
<script>
    const root = document.documentElement;
    const themeIcon = document.getElementById('themeIcon');
    const currentTheme = localStorage.getItem('theme') || 'light';

    root.setAttribute('data-theme', currentTheme);
    updateIcon(currentTheme);

    function toggleTheme() {
        const newTheme = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-theme', newTheme);
        localStorage.setItem('theme', newTheme);
        updateIcon(newTheme);
        
        const isDark = newTheme === 'dark';
        if(window.myChart) {
            window.myChart.options.scales.x.ticks.color = isDark ? '#94a3b8' : '#6b7280';
            window.myChart.options.scales.y.ticks.color = isDark ? '#94a3b8' : '#6b7280';
            window.myChart.options.scales.y.grid.color = isDark ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.05)';
            window.myChart.update();
        }
    }

    function updateIcon(theme) {
        if (theme === 'dark') {
            themeIcon.className = 'fa-solid fa-sun';
            themeIcon.style.color = '#fbbf24';
        } else {
            themeIcon.className = 'fa-solid fa-moon';
            themeIcon.style.color = '#7B3FE4';
        }
    }

    document.addEventListener("DOMContentLoaded", function() {
        const ctx = document.getElementById('activityChart').getContext('2d');
        const isDark = root.getAttribute('data-theme') === 'dark';
        
        let gradient = ctx.createLinearGradient(0, 0, 0, 250);
        gradient.addColorStop(0, 'rgba(123, 63, 228, 0.4)');
        gradient.addColorStop(1, 'rgba(123, 63, 228, 0)');

        window.myChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Visits',
                    data: [3, 5, 2, 8, 6, 9, 4],
                    borderColor: '#7B3FE4',
                    backgroundColor: gradient,
                    borderWidth: 3,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#7B3FE4',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: isDark ? '#94a3b8' : '#6b7280', font: { family: 'Poppins', size: 12 } }
                    },
                    y: {
                        grid: { color: isDark ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.05)', drawBorder: false },
                        ticks: { color: isDark ? '#94a3b8' : '#6b7280', font: { family: 'Poppins', size: 12 }, stepSize: 2 }
                    }
                }
            }
        });
    });
</script>



</body>
</html>
