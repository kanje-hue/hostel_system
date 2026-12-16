<?php
// ============================================
// PROTECTED PAGE — Admin only
// ============================================
require_once '../config/auth_check.php';
protectPage('admin');

// Get statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$total_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE is_store = 0")->fetchColumn();
$occupied_beds = $pdo->query("SELECT COUNT(*) FROM beds WHERE status = 'occupied'")->fetchColumn();
$pending_payments = $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();
$pending_applications = $pdo->query("SELECT COUNT(*) FROM semester_applications WHERE status = 'pending'")->fetchColumn();
$blocked_students = $pdo->query("SELECT COUNT(*) FROM students WHERE is_blocked = 1")->fetchColumn();
$available_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'available' AND occupied < capacity AND is_store = 0")->fetchColumn();
$uploaded_count = $pdo->query("SELECT COUNT(*) FROM uploaded_students WHERE is_claimed = 0")->fetchColumn();

$occupancy_rate = $total_rooms > 0 ? round(($occupied_beds / ($total_rooms * 6)) * 100) : 0;

$settings = $pdo->query("SELECT * FROM semester_settings ORDER BY id DESC LIMIT 1")->fetch();
$current_semester = $settings['current_semester'] ?? 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .stat-card { cursor: pointer; transition: all 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-md); }
        .quick-actions { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-top: 15px; }
        .action-card { background: var(--bg-white); border-radius: 16px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.3s; border: 1px solid var(--border-color); }
        .action-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-md); }
        .action-card i { font-size: 2rem; margin-bottom: 10px; display: block; }
        @media (max-width: 768px) { .quick-actions { grid-template-columns: repeat(2, 1fr); } }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'dashboard'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search students..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-user"><div class="user-avatar">A</div><div class="user-info"><div class="user-name">Admin</div><div class="user-email">admin@hostel.com</div></div></div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Dashboard</h1>
                    <p>Manage hostel operations, rooms, and students. <strong>Semester <?php echo $current_semester; ?></strong></p>
                </div>
                <div class="page-header-actions">
                    <button class="btn-primary" onclick="location.href='manage_payments.php'"><i class="fa-solid fa-credit-card"></i> Manage Payments</button>
                    <button class="btn-primary" onclick="location.href='add_student.php'"><i class="fa-solid fa-plus"></i> Add Student</button>
                </div>
            </div>

            <div class="stat-cards">
                <div class="stat-card total" onclick="location.href='manage_students.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Total Students</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $total_students; ?></div>
                </div>
                <div class="stat-card running" onclick="location.href='manage_rooms.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Available Rooms</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $available_rooms; ?></div>
                    <div class="stat-card-sub">/ <?php echo $total_rooms; ?> total</div>
                </div>
                <div class="stat-card ended" onclick="location.href='manage_rooms.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Occupied Beds</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $occupied_beds; ?></div>
                    <div class="stat-card-sub"><?php echo $occupancy_rate; ?>% occupancy</div>
                </div>
                <div class="stat-card pending" onclick="location.href='manage_payments.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Pending Payments</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $pending_payments; ?></div>
                    <div class="stat-card-sub">Need attention</div>
                </div>
            </div>

            <div class="stat-cards" style="margin-top:-10px;">
                <div class="stat-card pending" onclick="location.href='manage_applications.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Pending Applications</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $pending_applications; ?></div>
                    <div class="stat-card-sub">Need review</div>
                </div>
                <div class="stat-card ended" onclick="location.href='manage_students.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Blocked Students</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $blocked_students; ?></div>
                </div>
                <div class="stat-card total" onclick="location.href='manage_applications.php'">
                    <div class="stat-card-top"><span class="stat-card-label">Current Semester</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div>
                    <div class="stat-card-value"><?php echo $current_semester; ?></div>
                    <div class="stat-card-sub"><?php echo $settings['academic_year'] ?? 'N/A'; ?></div>
                </div>
            </div>

            <div class="dashboard-card" style="margin-bottom: 25px;">
                <div class="card-header"><h3><i class="fa-solid fa-bolt"></i> Quick Actions</h3></div>
                <div class="card-body">
                    <div class="quick-actions">
                        <div class="action-card" onclick="location.href='upload_students.php'"><i class="fa-solid fa-upload" style="color: #6c5ce7;"></i><div><strong>Upload Students</strong></div><small>Upload student data</small></div>
                        <div class="action-card" onclick="location.href='manage_payments.php'"><i class="fa-solid fa-credit-card" style="color: #e94560;"></i><div><strong>Manage Payments</strong></div><small>Update payment status</small></div>
                        <div class="action-card" onclick="location.href='manage_applications.php'"><i class="fa-solid fa-file-alt" style="color: #fdcb6e;"></i><div><strong>Review Applications</strong></div><small><?php echo $pending_applications; ?> pending</small></div>
                        <div class="action-card" onclick="location.href='manage_rooms.php'"><i class="fa-solid fa-building" style="color: var(--purple-main);"></i><div><strong>Manage Rooms</strong></div><small>Room allocation</small></div>
                        <div class="action-card" onclick="location.href='manage_students.php'"><i class="fa-solid fa-users" style="color: #0984e3;"></i><div><strong>Manage Students</strong></div><small>Student records</small></div>
                        <div class="action-card" onclick="location.href='analytics.php'"><i class="fa-solid fa-chart-line" style="color: #6c5ce7;"></i><div><strong>Analytics</strong></div><small>View reports</small></div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
