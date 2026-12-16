<?php
// This is the Matron sidebar section to be added to includes/header.php
?>

<!-- In the Matron section of the sidebar, add this link -->
<?php elseif($_SESSION['role'] == 'matron'): ?>
    <a href="/hostel_system/matron/dashboard.php" class="nav-item <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
        <span class="nav-icon"><i class="fa-solid fa-tachometer-alt"></i></span>
        <span>Dashboard</span>
    </a>
    <a href="/hostel_system/matron/leave_approvals.php" class="nav-item">
        <span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span>
        <span>Leave Approvals</span>
        <span class="nav-badge"><?php echo $pending_leaves ?? 0; ?></span>
    </a>
    <a href="/hostel_system/matron/health_records.php" class="nav-item">
        <span class="nav-icon"><i class="fa-solid fa-notes-medical"></i></span>
        <span>Health Records</span>
    </a>
    <a href="/hostel_system/matron/critical_alerts.php" class="nav-item">
        <span class="nav-icon"><i class="fa-solid fa-bell"></i></span>
        <span>Critical Alerts</span>
        <span class="nav-badge" style="background:#e94560;"><?php echo $health_records ?? 0; ?></span>
    </a>
    <a href="/hostel_system/matron/discipline.php" class="nav-item">
        <span class="nav-icon"><i class="fa-solid fa-gavel"></i></span>
        <span>Discipline</span>
        <?php
        $discipline_count = $pdo->query("SELECT COUNT(*) FROM discipline_records WHERE status = 'active'")->fetchColumn();
        if($discipline_count > 0):
        ?>
        <span class="nav-badge" style="background:#e94560;"><?php echo $discipline_count; ?></span>
        <?php endif; ?>
    </a>
    <a href="/hostel_system/matron/analytics.php" class="nav-item">
        <span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span>
        <span>Analytics</span>
    </a>
<?php endif; ?>
