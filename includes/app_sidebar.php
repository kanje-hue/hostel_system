<?php
// ============================================================
// UNIVERSAL APP SIDEBAR — FINAL
// ============================================================
if (!isset($current_page)) $current_page = '';
$__role  = $_SESSION['role'] ?? 'guest';

function __sv_active($k, $c){ if(is_array($k)) return in_array($c,$k,true)?'active':''; return $k===$c?'active':''; }
function __sv_open($k, $c){ foreach((array)$k as $x) if($x===$c) return 'open'; return ''; }

$uploaded_count       = $uploaded_count       ?? 0;
$pending_applications = $pending_applications ?? 0;
$pending_payments     = $pending_payments     ?? 0;
$pending_leaves       = $pending_leaves       ?? 0;
$health_records       = $health_records       ?? 0;
$discipline_count     = $discipline_count     ?? 0;

$__att_children = ['attendance_dashboard','take_attendance','points_dashboard','points_analytics','points_reports','group_performance','attendance_summary','bonus','minus','groups_management','groups_list','reports'];

// ────────────── Leader detection (self-sufficient) ──────────────
$__is_leader = false;
if ($__role === 'student' && isset($pdo) && !empty($_SESSION['user_id'])) {
    try {
        $__stmt = $pdo->prepare("
            SELECT gl.id, gl.group_id, gl.leader_type, g.name AS group_name
            FROM att_students s
            JOIN att_group_leaders gl ON gl.student_id = s.id
            JOIN att_groups g          ON g.id = gl.group_id
            WHERE s.hostel_user_id = ?
            LIMIT 1
        ");
        $__stmt->execute([(int)$_SESSION['user_id']]);
        $__leader_row = $__stmt->fetch(PDO::FETCH_ASSOC);
        if ($__leader_row) {
            $__is_leader       = true;
            $LEADER_GROUP_ID   = (int)$__leader_row['group_id'];
            $LEADER_GROUP_NAME = $__leader_row['group_name'];
            $LEADER_TYPE       = $__leader_row['leader_type'];
        }
    } catch (Exception $e) {
        error_log('sidebar leader detect: ' . $e->getMessage());
    }
}
// ────────────────────────────────────────────────────────────────

?>
<aside class="sidebar">
    <div class="sidebar-logo"><div class="logo-icon">H</div><div class="logo-text">HostelMS<sup>™</sup></div></div>

<?php if ($__role === 'admin'): ?>

    <div class="sidebar-label">HOSTEL</div>
    <nav class="sidebar-nav">
        <a href="/hostel_system/admin/dashboard.php" class="nav-item <?= __sv_active('dashboard',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>

        <?php $__ms=['upload_students','delete_students','view_students','manage_applications']; ?>
        <div class="nav-parent <?= __sv_open($__ms,$current_page) ?>" data-toggle="manage-students">
            <span class="nav-icon"><i class="fa-solid fa-users-gear"></i></span>
            <span>Manage Students</span>
            <span class="nav-chevron"><i class="fa-solid fa-chevron-right"></i></span>
        </div>
        <div class="nav-children" data-group="manage-students">
            <a href="/hostel_system/admin/upload_students.php" class="nav-item nav-child <?= __sv_active('upload_students',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-upload"></i></span><span>Upload Students</span>
                <?php if($uploaded_count>0): ?><span class="nav-badge" style="background:#fdcb6e;color:#333;"><?= $uploaded_count ?></span><?php endif; ?></a>
            <a href="/hostel_system/admin/delete_student.php" class="nav-item nav-child <?= __sv_active('delete_students',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-user-slash"></i></span><span>Delete Students</span></a>
            <a href="/hostel_system/admin/manage_students.php" class="nav-item nav-child <?= __sv_active('view_students',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-list"></i></span><span>View All Students</span></a>
            <a href="/hostel_system/admin/manage_applications.php" class="nav-item nav-child <?= __sv_active('manage_applications',$current_page) ?>">
                <span class="nav-icon"><i class="fa-solid fa-file-alt"></i></span><span>Manage Applications</span>
                <?php if($pending_applications>0): ?><span class="nav-badge" style="background:#fdcb6e;color:#333;"><?= $pending_applications ?></span><?php endif; ?></a>
        </div>

        <a href="/hostel_system/admin/manage_rooms.php" class="nav-item <?= __sv_active('manage_rooms',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-building"></i></span><span>Manage Rooms</span></a>
        <a href="/hostel_system/admin/manage_payments.php" class="nav-item <?= __sv_active('manage_payments',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-credit-card"></i></span><span>Manage Payments</span>
            <?php if($pending_payments>0): ?><span class="nav-badge" style="background:#e94560;"><?= $pending_payments ?></span><?php endif; ?></a>
        <a href="/hostel_system/admin/analytics.php" class="nav-item <?= __sv_active('analytics',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
        <a href="/hostel_system/admin/end_year.php" class="nav-item <?= __sv_active('end_year',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-calendar-check"></i></span><span>End Year</span></a>
    </nav>
    <?php include __DIR__ . '/_attendance_block.php'; ?>

<?php elseif ($__role === 'matron' || $__role === 'patron'): ?>

    <div class="sidebar-label">HOSTEL</div>
    <nav class="sidebar-nav">
        <a href="/hostel_system/<?= $__role ?>/dashboard.php" class="nav-item <?= __sv_active('dashboard',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
        <a href="/hostel_system/<?= $__role ?>/leave_approvals.php" class="nav-item <?= __sv_active('leave_approvals',$current_page) ?>">
            <span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span><span>Leave Approvals</span>
            <?php if($pending_leaves>0): ?><span class="nav-badge"><?= $pending_leaves ?></span><?php endif; ?></a>
        <a href="/hostel_system/<?= $__role ?>/health_records.php" class="nav-item <?= __sv_active('health_records',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-notes-medical"></i></span><span>Health Records</span></a>
        <a href="/hostel_system/<?= $__role ?>/critical_alerts.php" class="nav-item <?= __sv_active('critical_alerts',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-bell"></i></span><span>Critical Alerts</span>
            <?php if($health_records>0): ?><span class="nav-badge" style="background:#e94560;"><?= $health_records ?></span><?php endif; ?></a>
        <a href="/hostel_system/<?= $__role ?>/discipline.php" class="nav-item <?= __sv_active('discipline',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-balance-scale"></i></span><span>Discipline</span>
            <?php if($discipline_count>0): ?><span class="nav-badge" style="background:#e94560;"><?= $discipline_count ?></span><?php endif; ?></a>
        <a href="/hostel_system/<?= $__role ?>/analytics.php" class="nav-item <?= __sv_active('analytics',$current_page) ?>">
            <span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
    </nav>
    <?php include __DIR__ . '/_attendance_block.php'; ?>

<?php elseif ($__role === 'student'): ?>

    <?php
    if (!isset($student) && isset($pdo)) {
        $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $student = $stmt->fetch() ?: [];
    }
    $sb_has_room          = !empty($student['room_id']);
    $sb_profile_completed = $student['profile_completed'] ?? 0;
    $sb_needs_agreement   = ($student['agreed_to_rules'] ?? 0) == 0;
    $cp = $current_page;

    $sb_pending_leaves = 0; $sb_pending_payments = 0;
    if (isset($pdo, $student['id'])) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE student_id = ? AND status = 'pending'");
        $stmt->execute([$student['id']]); $sb_pending_leaves = $stmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE student_id = ? AND status = 'pending'");
        $stmt->execute([$student['id']]); $sb_pending_payments = $stmt->fetchColumn();
    }
    ?>
    <div class="sidebar-label">MENU</div>
    <nav class="sidebar-nav">
        <a href="/hostel_system/student/dashboard.php" class="nav-item <?= __sv_active('dashboard.php',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
        <?php if (!$sb_profile_completed): ?>
        <a href="/hostel_system/student/complete_profile.php" class="nav-item <?= __sv_active('complete_profile.php',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-user-check"></i></span><span>Complete Profile</span>
            <span class="nav-badge" style="background:#fdcb6e;color:#333;">!</span></a>
        <?php endif; ?>
        <?php if ($sb_profile_completed && !$sb_needs_agreement && !$sb_has_room): ?>
        <a href="/hostel_system/student/book_room.php" class="nav-item <?= __sv_active('book_room.php',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-bed"></i></span><span>Book Room</span>
            <span class="nav-badge" style="background:#00b894;">Ready</span></a>
        <?php endif; ?>
        <a href="/hostel_system/student/leave_request.php" class="nav-item <?= __sv_active(['leave_request.php','leave_personal.php','leave_holiday.php','leave_history.php'],$cp) ?>">
            <span class="nav-icon"><i class="fa-regular fa-calendar-plus"></i></span><span>Request Leave</span>
            <?php if(!$sb_has_room): ?><span class="nav-badge" style="background:#6c757d;color:white;font-size:9px;">Locked</span>
            <?php elseif($sb_pending_leaves>0): ?><span class="nav-badge" style="background:#fdcb6e;color:#333;"><?= $sb_pending_leaves ?></span><?php endif; ?></a>
        <a href="/hostel_system/student/profile.php" class="nav-item <?= __sv_active('profile.php',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-user"></i></span><span>My Profile</span></a>
        <a href="/hostel_system/student/discipline_status.php" class="nav-item <?= __sv_active('discipline_status.php',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-balance-scale"></i></span><span>Discipline Status</span></a>
        <a href="/hostel_system/student/payments.php" class="nav-item <?= __sv_active('payments.php',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-credit-card"></i></span><span>Payments</span>
            <?php if($sb_pending_payments>0): ?><span class="nav-badge" style="background:#e94560;"><?= $sb_pending_payments ?></span><?php endif; ?></a>

<a href="/hostel_system/student/join_group.php" class="nav-item <?= __sv_active('join_group',$cp) ?>">
            <span class="nav-icon"><i class="fa-solid fa-users-viewfinder"></i></span><span>Join a Group</span></a>
    </nav>

    <?php if ($__is_leader): ?>
    <div class="sidebar-label">ATTENDANCE SYSTEM</div>
    <nav class="sidebar-nav">
        <div class="nav-parent <?= __sv_open(['my_group','pending_members','add_member'],$cp) ?>" data-toggle="leader-attendance">
            <span class="nav-icon"><i class="fa-solid fa-clipboard-check"></i></span>
            <span>Attendance System</span>
            <span class="nav-chevron"><i class="fa-solid fa-chevron-right"></i></span>
        </div>
        <div class="nav-children" data-group="leader-attendance">
            <a href="/hostel_system/student/attendance/group_performance.php" class="nav-item nav-child <?= __sv_active('group_performance',$cp) ?>">
                <span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>My Group Performance</span></a>
            <a href="/hostel_system/student/attendance/group_performance_summary.php" class="nav-item nav-child <?= __sv_active('attendance_performance_summary',$cp) ?>">
                <span class="nav-icon"><i class="fa-solid fa-list-check"></i></span><span>Attendance Performance Summary</span></a>
            <a href="/hostel_system/student/attendance/pending_members.php" class="nav-item nav-child <?= __sv_active('pending_members',$cp) ?>">
                <span class="nav-icon"><i class="fa-solid fa-inbox"></i></span><span>Pending Members</span></a>
            <a href="/hostel_system/student/attendance/add_member.php" class="nav-item nav-child <?= __sv_active('add_member',$cp) ?>">
                <span class="nav-icon"><i class="fa-solid fa-user-plus"></i></span><span>Add Member</span></a>
        </div>
    </nav>
    <?php endif; ?>

<?php endif; ?>

    <div class="sidebar-label">GENERAL</div>
    <nav class="sidebar-nav">
        <a href="/hostel_system/logout.php" class="nav-item">
            <span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a>
    </nav>
    <div class="sidebar-spacer"></div>
</aside>

<script>
(function () {
    document.querySelectorAll('.sidebar .nav-parent').forEach(function (parent) {
        parent.addEventListener('click', function (e) {
            e.preventDefault(); e.stopPropagation();
            const key = parent.dataset.toggle;
            const children = document.querySelector('.sidebar .nav-children[data-group="' + key + '"]');
            const isOpen = parent.classList.contains('open');
            const level = parent.parentElement;
            level.querySelectorAll(':scope > .nav-parent.open').forEach(p => {
                if (p !== parent) {
                    const k = p.dataset.toggle;
                    p.classList.remove('open');
                    const g = document.querySelector('.sidebar .nav-children[data-group="' + k + '"]');
                    if (g) { g.classList.remove('open'); g.querySelectorAll('.nav-parent,.nav-children').forEach(x=>x.classList.remove('open')); }
                }
            });
            parent.classList.toggle('open', !isOpen);
            if (children) children.classList.toggle('open', !isOpen);
        });
    });
})();
</script>
