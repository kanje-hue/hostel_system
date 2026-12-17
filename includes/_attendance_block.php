<?php
// ============================================================
// ATTENDANCE SYSTEM block for staff (admin / matron / patron)
// ============================================================
if (!isset($__att_children)) {
    $__att_children = ['attendance_dashboard','take_attendance','points_dashboard','points_analytics','points_reports','group_performance','attendance_summary','groups_management','groups_list','reports'];
}
?>
<div class="sidebar-label">ATTENDANCE SYSTEM</div>
<nav class="sidebar-nav">
    <div class="nav-parent <?= __sv_open($__att_children,$current_page) ?>" data-toggle="attendance-system">
        <span class="nav-icon"><i class="fa-solid fa-clipboard-check"></i></span>
        <span>Attendance System</span>
        <span class="nav-chevron"><i class="fa-solid fa-chevron-right"></i></span>
    </div>
    <div class="nav-children" data-group="attendance-system">

        <a href="/hostel_system/attendance/index.php?page=charts_dashboard" class="nav-item nav-child <?= __sv_active(['charts_dashboard', 'attendance_dashboard'],$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-chart-pie"></i></span><span>Dashboard</span></a>

        <a href="/hostel_system/attendance/index.php?page=take_attendance" class="nav-item nav-child <?= __sv_active('take_attendance',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-clipboard-check"></i></span><span>Take Attendance</span></a>

        <?php $__pd = ['points_dashboard','points_analytics','points_reports','group_performance','attendance_summary']; ?>
        <div class="nav-parent nav-child-parent <?= __sv_open($__pd,$current_page) ?>" data-toggle="points-dashboard">
            <span class="nav-icon"><i class="fa-solid fa-star"></i></span>
            <span>Points Dashboard</span>
            <span class="nav-chevron"><i class="fa-solid fa-chevron-right"></i></span>
        </div>
        <div class="nav-children nav-children-nested" data-group="points-dashboard">
            <a href="/hostel_system/attendance/index.php?page=points_dashboard" class="nav-item nav-child <?= __sv_active('points_dashboard',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-gauge"></i></span><span>Dashboard</span></a>
            <a href="/hostel_system/attendance/index.php?page=points_analytics" class="nav-item nav-child <?= __sv_active('points_analytics',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
            <a href="/hostel_system/attendance/index.php?page=points_reports" class="nav-item nav-child <?= __sv_active('points_reports',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-file-lines"></i></span><span>Reports</span></a>
            <a href="/hostel_system/attendance/index.php?page=group_performance" class="nav-item nav-child <?= __sv_active('group_performance',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-users"></i></span><span>Group Performance</span></a>
            <a href="/hostel_system/attendance/index.php?page=attendance_summary" class="nav-item nav-child <?= __sv_active('attendance_summary',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-list-check"></i></span><span>Attendance Summary</span></a>
        </div>

        <?php $__gm = ['groups_management','groups_list','groups_edit']; ?>
        <div class="nav-parent nav-child-parent <?= __sv_open($__gm,$current_page) ?>" data-toggle="groups-management">
            <span class="nav-icon"><i class="fa-solid fa-layer-group"></i></span>
            <span>Groups Management</span>
            <span class="nav-chevron"><i class="fa-solid fa-chevron-right"></i></span>
        </div>
        <div class="nav-children nav-children-nested" data-group="groups-management">
            <a href="/hostel_system/attendance/index.php?page=groups_management" class="nav-item nav-child <?= __sv_active(['groups_management','groups_list'],$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-list"></i></span><span>View Groups</span></a>
            <a href="/hostel_system/attendance/index.php?page=groups_edit" class="nav-item nav-child <?= __sv_active('groups_edit',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-pen-to-square"></i></span><span>Create / Edit Groups</span></a>
        </div>

        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
        <a href="/hostel_system/admin/appoint_leaders.php" class="nav-item nav-child <?= __sv_active('appoint_leaders',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-crown"></i></span><span>Appoint Leaders</span></a>
        <?php endif; ?>

        <a href="/hostel_system/attendance/index.php?page=reports" class="nav-item nav-child <?= __sv_active('reports',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-file-lines"></i></span><span>Reports</span></a>

    </div>
</nav>
