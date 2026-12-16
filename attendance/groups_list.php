<?php
require_once __DIR__ . '/../config/attendance_boot.php';

$groups = $conn->query("
    SELECT g.id, g.name, 
           COUNT(s.id) as member_count,
           (SELECT COUNT(*) FROM attendance_records a 
            JOIN students s2 ON a.student_id = s2.id 
            WHERE s2.group_id = g.id AND DATE(a.marked_at) = CURDATE()) as today_present
    FROM groups g
    LEFT JOIN students s ON g.id = s.group_id
    GROUP BY g.id
");
?>
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Groups</h3>
            <div class="stat-number"><?php echo $groups->num_rows; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-layer-group"></i></div>
    </div>
</div>

<div class="activities-grid" style="grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));">
    <?php while($group = $groups->fetch_assoc()): ?>
    <div class="activity-card">
        <div class="activity-title">
            <span><i class="fas fa-users"></i> <?php echo htmlspecialchars($group['name']); ?></span>
            <span class="badge badge-success"><?php echo $group['member_count']; ?> members</span>
        </div>
        <div class="progress-bar" style="margin: 15px 0;">
            <div class="progress-fill" style="width: <?php echo $group['member_count'] > 0 ? round(($group['today_present'] / $group['member_count']) * 100) : 0; ?>%"></div>
        </div>
        <div style="display: flex; justify-content: space-between; margin-top: 10px;">
            <span>Today's Attendance: <?php echo $group['today_present']; ?>/<?php echo $group['member_count']; ?></span>
            <button class="action-btn btn-primary" style="padding: 5px 12px; font-size: 12px;" onclick="window.location.href='?page=take_attendance'">
                <i class="fas fa-fingerprint"></i> Take Attendance
            </button>
        </div>
    </div>
    <?php endwhile; ?>
</div>
