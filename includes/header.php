<?php
// This is the complete header file with all role links
session_start();

// Get user info
$user_name = $_SESSION['username'] ?? 'Guest';
$user_role = $_SESSION['role'] ?? 'guest';
$user_initial = strtoupper(substr($user_name, 0, 1));
$user_email = $user_role . '@hostel.com';

// Get page title
$page_title = ucfirst($user_role) . " Dashboard - HostelMS";

// Database connection for badges
require_once '../config/database.php';
$pending_leaves = 0;
$health_records = 0;
$discipline_count = 0;

if(isset($_SESSION['user_id'])) {
    if($user_role == 'matron') {
        $pending_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND status = 'pending'")->fetchColumn();
        $health_records = $pdo->query("SELECT COUNT(*) FROM health_records WHERE severity IN ('critical', 'high')")->fetchColumn();
        $discipline_count = $pdo->query("SELECT COUNT(*) FROM discipline_records WHERE status = 'active'")->fetchColumn();
    } elseif($user_role == 'patron') {
        $pending_leaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'patron' AND status = 'pending'")->fetchColumn();
        $discipline_count = $pdo->query("SELECT COUNT(*) FROM discipline_records WHERE status = 'active'")->fetchColumn();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo $page_title; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
</head>
<body>

<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="sidebar-logo"><div class="logo-icon">H</div><div class="logo-text">HostelMS<sup>™</sup></div></div>
        <div class="sidebar-label">MENU</div>
        <nav class="sidebar-nav">
            <?php if($user_role == 'admin'): ?>
                <a href="/hostel_system/admin/dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
                <a href="/hostel_system/admin/manage_rooms.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-building"></i></span><span>Manage Rooms</span></a>
                <a href="/hostel_system/admin/manage_students.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-users"></i></span><span>Manage Students</span></a>
                <a href="/hostel_system/admin/manage_applications.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-file-alt"></i></span><span>Manage Applications</span></a>
                <a href="/hostel_system/admin/analytics.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
            
            <?php elseif($user_role == 'matron'): ?>
                <a href="/hostel_system/matron/dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
                <a href="/hostel_system/matron/leave_approvals.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span><span>Leave Approvals</span><span class="nav-badge"><?php echo $pending_leaves; ?></span></a>
                <a href="/hostel_system/matron/health_records.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-notes-medical"></i></span><span>Health Records</span></a>
                <a href="/hostel_system/matron/critical_alerts.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-bell"></i></span><span>Critical Alerts</span><span class="nav-badge" style="background:#e94560;"><?php echo $health_records; ?></span></a>
                <a href="/hostel_system/matron/discipline.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-gavel"></i></span><span>Discipline</span><?php if($discipline_count > 0): ?><span class="nav-badge" style="background:#e94560;"><?php echo $discipline_count; ?></span><?php endif; ?></a>
                <a href="/hostel_system/matron/analytics.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
            
            <?php elseif($user_role == 'patron'): ?>
                <a href="/hostel_system/patron/dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
                <a href="/hostel_system/patron/leave_approvals.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span><span>Leave Approvals</span><span class="nav-badge"><?php echo $pending_leaves; ?></span></a>
                <a href="/hostel_system/patron/discipline.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-gavel"></i></span><span>Discipline</span><?php if($discipline_count > 0): ?><span class="nav-badge" style="background:#e94560;"><?php echo $discipline_count; ?></span><?php endif; ?></a>
                <a href="/hostel_system/patron/analytics.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
            
            <?php elseif($user_role == 'student'): ?>
                <a href="/hostel_system/student/dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
                <a href="/hostel_system/student/reapply.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-file-alt"></i></span><span>Apply for Hostel</span></a>
                <a href="/hostel_system/student/profile.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-user"></i></span><span>My Profile</span></a>
                <a href="/hostel_system/student/leave_request.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-calendar"></i></span><span>Request Leave</span></a>
                <a href="/hostel_system/student/payments.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-credit-card"></i></span><span>Payments</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-label">GENERAL</div>
        <nav class="sidebar-nav">
            <a href="#" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-gear"></i></span><span>Settings</span></a>
            <a href="#" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-circle-question"></i></span><span>Help</span></a>
            <a href="/hostel_syst../auth/logout.php" class="nav-item logout-link"><span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..." /><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-icon-btn"><i class="fa-regular fa-envelope"></i></div>
                <div class="topbar-icon-btn"><i class="fa-regular fa-bell"></i><span class="badge-dot"></span></div>
                <div class="topbar-user">
                    <div class="user-avatar"><?php echo $user_initial; ?></div>
                    <div class="user-info"><div class="user-name"><?php echo ucfirst($user_name); ?></div><div class="user-email"><?php echo $user_email; ?></div></div>
                </div>
            </div>
        </header>

        <main class="page-content">
