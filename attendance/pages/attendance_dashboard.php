<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

$conn = getConnection();

// Get statistics
$total_students = $conn->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];
$total_groups = $conn->query("SELECT COUNT(*) as count FROM groups")->fetch_assoc()['count'];
$present_today = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE DATE(marked_at) = CURDATE() AND status IN ('present', 'late')")->fetch_assoc()['count'];
$absent_today = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'absent'")->fetch_assoc()['count'];

// Get attendance trend for last 7 days
$trend = $conn->query("
    SELECT DATE(marked_at) as date, 
           COUNT(*) as total,
           SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
    FROM attendance_records 
    WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(marked_at)
    ORDER BY date ASC
");
$dates = [];
$present_counts = [];
while ($row = $trend->fetch_assoc()) {
    $dates[] = date('M d', strtotime($row['date']));
    $present_counts[] = round(($row['present'] / $row['total']) * 100);
}

// Get group attendance rates
$group_rates = $conn->query("
    SELECT g.name,
           COUNT(DISTINCT s.id) as total_students,
           COUNT(a.id) as total_attendance,
           SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) as present_count
    FROM groups g
    LEFT JOIN students s ON g.id = s.group_id
    LEFT JOIN attendance_records a ON s.id = a.student_id AND DATE(a.marked_at) = CURDATE()
    GROUP BY g.id
");
?>
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Students</h3>
            <div class="stat-number"><?php echo $total_students; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-users"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Groups</h3>
            <div class="stat-number"><?php echo $total_groups; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-layer-group"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Present Today</h3>
            <div class="stat-number"><?php echo $present_today; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Absent Today</h3>
            <div class="stat-number"><?php echo $absent_today; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
    </div>
</div>

<div class="charts-row">
    <div class="chart-card" style="grid-column: 1 / -1;">
        <div class="chart-title"><i class="fas fa-chart-line"></i> Attendance Trend (Last 7 Days)</div>
        <div class="chart-container">
            <canvas id="attendanceTrendChart"></canvas>
        </div>
    </div>
</div>

<div class="activities-grid">
    <div class="activity-card">
        <div class="activity-title">
            <span><i class="fas fa-clock"></i> Recent Activity</span>
            <span class="badge badge-info">Last 5</span>
        </div>
        <div class="activity-list">
            <?php
            $recent = $conn->query("
                SELECT a.*, s.first_name, s.last_name, g.name as group_name
                FROM attendance_records a
                JOIN students s ON a.student_id = s.id
                JOIN groups g ON s.group_id = g.id
                ORDER BY a.marked_at DESC LIMIT 5
            ");
            while($r = $recent->fetch_assoc()):
            ?>
            <li>
                <div>
                    <strong><?php echo $r['first_name'] . ' ' . $r['last_name']; ?></strong>
                    <div style="font-size: 12px; color: #6b7280;"><?php echo $r['group_name']; ?></div>
                </div>
                <span class="badge <?php echo $r['status'] == 'present' ? 'badge-success' : ($r['status'] == 'late' ? 'badge-warning' : 'badge-info'); ?>">
                    <?php echo strtoupper($r['status']); ?>
                </span>
            </li>
            <?php endwhile; ?>
        </div>
    </div>
    <div class="activity-card">
        <div class="activity-title">
            <span><i class="fas fa-chart-simple"></i> Project Progress</span>
            <span>41%</span>
        </div>
        <div class="progress-bar">
            <div class="progress-fill" style="width: 41%"></div>
        </div>
        <div style="margin-top: 20px;">
            <div class="activity-title">Time Tracker</div>
            <div style="font-size: 36px; font-weight: 800; color: #1a2a4f;">01:24:08</div>
            <div style="font-size: 12px; color: #6b7280;">Current session duration</div>
        </div>
    </div>
</div>

<script>
    // Attendance Trend Chart
    new Chart(document.getElementById('attendanceTrendChart'), {
        type: 'line',
        data: {
            labels: <?php echo json_encode($dates); ?>,
            datasets: [{
                label: 'Attendance Rate (%)',
                data: <?php echo json_encode($present_counts); ?>,
                borderColor: '#2d6a4f',
                backgroundColor: '#2d6a4f20',
                fill: true,
                tension: 0.4
            }]
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    labels: { font: { size: 14 } }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    title: { display: true, text: 'Attendance Rate (%)', font: { size: 14 } }
                },
                x: {
                    ticks: { font: { size: 13 } }
                }
            }
        }
    });
</script>
