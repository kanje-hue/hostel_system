<?php
// ============================================================
// REUSABLE ATTENDANCE SIDEBAR
// Call this after setting $current_page to the active page's filename.
//
//   $current_page = 'charts.php';
//   include __DIR__ . '/../includes/attendance_sidebar.php';
//
// $user_name and $user_role come from the session.
// ============================================================

if (!isset($current_page)) $current_page = '';

$__name = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User';
$__role = $_SESSION['role'] ?? 'guest';
$__initial = strtoupper(substr($__name, 0, 1));

// Helper: return active class if this file matches current page
function __as_active($file, $current) {
    return $file === $current ? 'as-active' : '';
}

// Helper: is a parent "open" because its child is active?
function __as_open($children, $current) {
    foreach ($children as $c) {
        if ($c === $current) return 'as-open';
    }
    return '';
}
?>
<aside class="as-sidebar">

    <!-- Brand -->
    <div class="as-brand">
        <div class="as-brand-icon">H</div>
        <div>
            <div class="as-brand-text">HostelMS</div>
            <span class="as-brand-sub">Attendance System</span>
        </div>
    </div>

    <!-- MAIN -->
    <div class="as-section-label">Menu</div>
    <ul class="as-nav">

        <!-- Dashboard — direct link -->
        <li class="as-nav-item">
            <a href="index.php?page=charts_dashboard" class="as-row <?php echo __as_active('charts.php', $current_page); ?>">
                <span class="as-icon"><i class="fa-solid fa-chart-pie"></i></span>
                <span class="as-label">Dashboard</span>
            </a>
        </li>

        <!-- Take Attendance — direct link (page coming soon) -->
        <li class="as-nav-item">
            <a href="index.php?page=take_attendance" class="as-row <?php echo __as_active('take_attendance.php', $current_page); ?>">
                <span class="as-icon"><i class="fa-solid fa-clipboard-check"></i></span>
                <span class="as-label">Take Attendance</span>
            </a>
        </li>

        <!-- Points Dashboard — PARENT -->
        <?php $points_children = ['points_dashboard.php','points_analytics.php','points_reports.php','group_performance.php','attendance_summary.php','bonus.php','minus.php']; ?>
        <li class="as-nav-item">
            <div class="as-row as-parent <?php echo __as_open($points_children, $current_page); ?>" tabindex="0">
                <span class="as-icon"><i class="fa-solid fa-star"></i></span>
                <span class="as-label">Points Dashboard</span>
                <span class="as-chevron"><i class="fa-solid fa-chevron-right"></i></span>
            </div>
            <ul class="as-children">
                <li><a href="index.php?page=points_dashboard" class="as-row <?php echo __as_active('points_dashboard.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-gauge"></i></span><span class="as-label">Dashboard</span></a></li>
                <li><a href="index.php?page=points_analytics" class="as-row <?php echo __as_active('points_analytics.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-chart-line"></i></span><span class="as-label">Analytics</span></a></li>
                <li><a href="index.php?page=points_reports" class="as-row <?php echo __as_active('points_reports.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-file-lines"></i></span><span class="as-label">Reports</span></a></li>
                <li><a href="index.php?page=attendance_performance_summary" class="as-row <?php echo __as_active('group_performance.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-users"></i></span><span class="as-label">Group Performance</span></a></li>
                <li><a href="index.php?page=attendance_performance_summary" class="as-row <?php echo __as_active('attendance_summary.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-list-check"></i></span><span class="as-label">Attendance Summary</span></a></li>
                <li><a href="index.php?page=award_points" class="as-row <?php echo __as_active('bonus.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-circle-plus"></i></span><span class="as-label">Bonus</span></a></li>
                <li><a href="index.php?page=award_points&mode=minus" class="as-row <?php echo __as_active('minus.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-circle-minus"></i></span><span class="as-label">Minus</span></a></li>
            </ul>
        </li>

        <!-- Groups Management — PARENT -->
        <?php $groups_children = ['groups_list.php','groups_edit.php','groups_assign.php','groups_requests.php']; ?>
        <li class="as-nav-item">
            <div class="as-row as-parent <?php echo __as_open($groups_children, $current_page); ?>" tabindex="0">
                <span class="as-icon"><i class="fa-solid fa-layer-group"></i></span>
                <span class="as-label">Groups Management</span>
                <span class="as-chevron"><i class="fa-solid fa-chevron-right"></i></span>
            </div>
            <ul class="as-children">
                <li><a href="index.php?page=groups_management" class="as-row <?php echo __as_active('groups_list.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-list"></i></span><span class="as-label">View Groups</span></a></li>
                <li><a href="index.php?page=groups_management&tab=edit" class="as-row <?php echo __as_active('groups_edit.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-pen-to-square"></i></span><span class="as-label">Create / Edit Groups</span></a></li>
                <li><a href="index.php?page=groups_management&tab=assign" class="as-row <?php echo __as_active('groups_assign.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-user-plus"></i></span><span class="as-label">Assign Students</span></a></li>
                <li><a href="index.php?page=groups_management&tab=requests" class="as-row <?php echo __as_active('groups_requests.php', $current_page); ?>">
                    <span class="as-icon"><i class="fa-solid fa-inbox"></i></span><span class="as-label">Pending Requests</span></a></li>
            </ul>
        </li>

        <!-- Reports — direct link -->
        <li class="as-nav-item">
            <a href="index.php?page=reports" class="as-row <?php echo __as_active('reports.php', $current_page); ?>">
                <span class="as-icon"><i class="fa-solid fa-file-lines"></i></span>
                <span class="as-label">Reports</span>
            </a>
        </li>

    </ul>

    <!-- Footer -->
    <div class="as-footer">
        <div class="as-user">
            <div class="as-user-avatar"><?php echo htmlspecialchars($__initial); ?></div>
            <div class="as-user-info">
                <div class="as-user-name"><?php echo htmlspecialchars($__name); ?></div>
                <div class="as-user-role"><?php echo htmlspecialchars($__role); ?></div>
            </div>
        </div>
        <a href="/hostel_system/admin/dashboard.php" class="as-logout">
            <span class="as-icon"><i class="fa-solid fa-arrow-left"></i></span>
            <span>Back to Hostel Dashboard</span>
        </a>
    </div>

</aside>
