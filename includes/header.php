<?php
session_start();

// Get user info
$user_name = $_SESSION['username'] ?? 'Guest';
$user_role = $_SESSION['role'] ?? 'guest';
$user_initial = strtoupper(substr($user_name, 0, 1));
$user_email = $user_role . '@hostel.com';

// Get page title
$page_title = ucfirst($user_role) . " Dashboard - HostelMS";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo $page_title; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css" />
</head>
<body>

<div class="dashboard-shell">

    <!-- ===== SIDEBAR ===== -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <div class="logo-icon">H</div>
            <div class="logo-text">HostelMS<sup>™</sup></div>
        </div>

        <!-- MENU -->
        <div class="sidebar-label">Menu</div>
        <nav class="sidebar-nav">
            <a href="/hostel_system/<?php echo $user_role; ?>/dashboard.php" class="nav-item active">
                <span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span>
                <span>Dashboard</span>
            </a>
            <?php if($user_role == 'admin'): ?>
                <a href="/hostel_system/admin/manage_rooms.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-building"></i></span>
                    <span>Manage Rooms</span>
                </a>
                <a href="/hostel_system/admin/manage_students.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-users"></i></span>
                    <span>Manage Students</span>
                </a>
                <a href="/hostel_system/admin/reports.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-chart-bar"></i></span>
                    <span>Analytics</span>
                </a>
            <?php elseif($user_role == 'matron'): ?>
                <a href="/hostel_system/matron/critical_alerts.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-bell"></i></span>
                    <span>Critical Alerts</span>
                    <span class="nav-badge" id="criticalCount">0</span>
                </a>
                <a href="/hostel_system/matron/health_records.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-notes-medical"></i></span>
                    <span>Health Records</span>
                </a>
                <a href="/hostel_system/matron/blocked_students.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-ban"></i></span>
                    <span>Blocked Students</span>
                </a>
            <?php elseif($user_role == 'patron'): ?>
                <a href="/hostel_system/patron/leave_approvals.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span>
                    <span>Leave Approvals</span>
                    <span class="nav-badge" id="pendingCount">0</span>
                </a>
                <a href="/hostel_system/patron/discipline.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-balance-scale"></i></span>
                    <span>Discipline</span>
                </a>
                <a href="/hostel_system/patron/student_welfare.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-hand-holding-heart"></i></span>
                    <span>Student Welfare</span>
                </a>
            <?php elseif($user_role == 'student'): ?>
                <a href="/hostel_system/student/profile.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-user"></i></span>
                    <span>My Profile</span>
                </a>
                <a href="/hostel_system/student/book_room.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-bed"></i></span>
                    <span>Book Room</span>
                </a>
                <a href="/hostel_system/student/leave_request.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-regular fa-calendar"></i></span>
                    <span>Request Leave</span>
                </a>
                <a href="/hostel_system/student/payments.php" class="nav-item">
                    <span class="nav-icon"><i class="fa-solid fa-credit-card"></i></span>
                    <span>Payments</span>
                </a>
            <?php endif; ?>
        </nav>

        <!-- GENERAL -->
        <div class="sidebar-label">General</div>
        <nav class="sidebar-nav">
            <a href="#" class="nav-item">
                <span class="nav-icon"><i class="fa-solid fa-gear"></i></span>
                <span>Settings</span>
            </a>
            <a href="#" class="nav-item">
                <span class="nav-icon"><i class="fa-regular fa-circle-question"></i></span>
                <span>Help</span>
            </a>
            <a href="/hostel_system/logout.php" class="nav-item">
                <span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span>
                <span>Logout</span>
            </a>
        </nav>

        <div class="sidebar-spacer"></div>
    </aside>

    <!-- ===== MAIN CONTENT ===== -->
    <div class="main-content">

        <!-- TOP BAR -->
        <header class="topbar">
            <div class="topbar-search">
                <span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                <input type="text" placeholder="Search..." />
                <span class="search-shortcut">⌘ F</span>
            </div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()">
                    <i id="theme-icon" class="fas fa-moon"></i>
                    <span id="theme-text">Light Mode</span>
                </button>
                <div class="topbar-icon-btn">
                    <i class="fa-regular fa-envelope"></i>
                </div>
                <div class="topbar-icon-btn">
                    <i class="fa-regular fa-bell"></i>
                    <span class="badge-dot"></span>
                </div>
                <div class="topbar-user">
                    <div class="user-avatar"><?php echo $user_initial; ?></div>
                    <div class="user-info">
                        <div class="user-name"><?php echo ucfirst($user_name); ?></div>
                        <div class="user-email"><?php echo $user_email; ?></div>
                    </div>
                </div>
            </div>
        </header>

        <!-- PAGE CONTENT -->
        <main class="page-content">