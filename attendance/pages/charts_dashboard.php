<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

// ── Data ──
$monthly_trend = $pdo->query("
    SELECT CONCAT(YEAR(marked_at), '-', LPAD(MONTH(marked_at), 2, '0')) as month,
           COUNT(*) as total,
           SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
    FROM att_attendance_records 
    WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY YEAR(marked_at), MONTH(marked_at)
    ORDER BY month ASC
");
$months = [];
$attendance_rates = [];
while ($row = $monthly_trend->fetch(PDO::FETCH_ASSOC)) {
    $months[] = date('M Y', strtotime($row['month'] . '-01'));
    $attendance_rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
}

$daily_trend = $pdo->query("
    SELECT DATE(marked_at) as date, COUNT(*) as total,
           SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
    FROM att_attendance_records 
    WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(marked_at)
    ORDER BY date ASC
");
$days = [];
$daily_rates = [];
while ($row = $daily_trend->fetch(PDO::FETCH_ASSOC)) {
    $days[] = date('D d', strtotime($row['date']));
    $daily_rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
}

$total_students = (int)$pdo->query("SELECT COUNT(*) FROM att_students")->fetchColumn();
$present_today  = (int)$pdo->query("SELECT COUNT(*) FROM att_attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'present'")->fetchColumn();
$late_today     = (int)$pdo->query("SELECT COUNT(*) FROM att_attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'late'")->fetchColumn();
$absent_today   = $total_students - ($present_today + $late_today);

$group_attendance = $pdo->query("
    SELECT g.name, COUNT(DISTINCT s.id) as total,
           COUNT(CASE WHEN a.status IN ('present', 'late') THEN 1 END) as present
    FROM att_groups g
    LEFT JOIN att_students s ON g.id = s.group_id
    LEFT JOIN att_attendance_records a ON s.id = a.student_id AND DATE(a.marked_at) = CURDATE()
    GROUP BY g.id
");
$group_names = [];
$group_rates = [];
while ($row = $group_attendance->fetch(PDO::FETCH_ASSOC)) {
    $group_names[] = $row['name'];
    $group_rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
}
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
.cd-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:20px; margin-bottom:24px; width:100%; }
.cd-stat  { background:#fff; border-radius:16px; padding:26px 20px; text-align:center; box-shadow:0 4px 20px rgba(0,0,0,0.04); border:1px solid #eef0f3; }
.cd-stat .v { font-family:'Poppins',sans-serif; font-size:38px; font-weight:800; line-height:1; }
.cd-stat .l { font-size:13px; color:#94a0b3; font-weight:600; margin-top:8px; text-transform:uppercase; letter-spacing:.5px; }

.cd-grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; margin-bottom:24px; width:100%; }
.cd-card { background:#fff; border-radius:18px; padding:24px; box-shadow:0 4px 20px rgba(0,0,0,0.04); border:1px solid #eef0f3; display:flex; flex-direction:column; height:400px; }
.cd-card h3 { font-family:'Poppins',sans-serif; font-size:17px; font-weight:700; color:#1a1a2e; margin:0 0 16px; display:flex; align-items:center; gap:10px; }
.cd-card .cd-canvas-wrap { flex:1; position:relative; min-height:0; }
.cd-card canvas { position:absolute; inset:0; width:100% !important; height:100% !important; }

@media (max-width: 900px) { .cd-stats { grid-template-columns:repeat(2,1fr); } .cd-grid { grid-template-columns:1fr; } }
</style>

<!-- Stats Row -->
<div class="cd-stats">
    <div class="cd-stat"><div class="v" style="color:#1e6641"><?php echo $present_today; ?></div><div class="l">Present Today</div></div>
    <div class="cd-stat"><div class="v" style="color:#d97706"><?php echo $late_today; ?></div><div class="l">Late Today</div></div>
    <div class="cd-stat"><div class="v" style="color:#dc2626"><?php echo $absent_today; ?></div><div class="l">Absent Today</div></div>
    <div class="cd-stat"><div class="v" style="color:#2A9D8F"><?php echo $total_students; ?></div><div class="l">Total Students</div></div>
</div>

<!-- Charts Grid -->
<div class="cd-grid">
    <div class="cd-card">
        <h3><i class="fas fa-chart-bar" style="color:#2A9D8F"></i> Monthly Attendance Trend</h3>
        <div class="cd-canvas-wrap"><canvas id="monthlyChart"></canvas></div>
    </div>
    <div class="cd-card">
        <h3><i class="fas fa-chart-bar" style="color:#2A9D8F"></i> Daily Attendance Trend (Last 7 Days)</h3>
        <div class="cd-canvas-wrap"><canvas id="dailyChart"></canvas></div>
    </div>
    <div class="cd-card">
        <h3><i class="fas fa-chart-pie" style="color:#2A9D8F"></i> Today's Attendance Status</h3>
        <div class="cd-canvas-wrap"><canvas id="statusChart"></canvas></div>
    </div>
    <div class="cd-card">
        <h3><i class="fas fa-chart-bar" style="color:#2A9D8F"></i> Group Attendance Today</h3>
        <div class="cd-canvas-wrap"><canvas id="groupChart"></canvas></div>
    </div>
</div>

<div class="cd-card" style="height:320px; margin-bottom:24px;">
    <h3><i class="fas fa-chart-area" style="color:#2A9D8F"></i> Overall Attendance Distribution</h3>
    <div class="cd-canvas-wrap"><canvas id="distributionChart"></canvas></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const opts = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, max: 100, title: { display: true, text: 'Attendance %' } }, x: { grid: { display: false } } } };

    new Chart(document.getElementById('monthlyChart'), {
        type: 'bar',
        data: { labels: <?php echo json_encode($months); ?>, datasets: [{ data: <?php echo json_encode($attendance_rates); ?>, backgroundColor: '#2A9D8F', borderRadius: 8 }] },
        options: opts
    });
    new Chart(document.getElementById('dailyChart'), {
        type: 'bar',
        data: { labels: <?php echo json_encode($days); ?>, datasets: [{ data: <?php echo json_encode($daily_rates); ?>, backgroundColor: '#1e6641', borderRadius: 8 }] },
        options: opts
    });
    new Chart(document.getElementById('statusChart'), {
        type: 'pie',
        data: { labels: ['Present','Late','Absent'], datasets: [{ data: [<?php echo $present_today; ?>,<?php echo $late_today; ?>,<?php echo $absent_today; ?>], backgroundColor: ['#1e6641','#d97706','#dc2626'], borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
    new Chart(document.getElementById('groupChart'), {
        type: 'bar',
        data: { labels: <?php echo json_encode($group_names); ?>, datasets: [{ data: <?php echo json_encode($group_rates); ?>, backgroundColor: ['#2A9D8F','#1e6641','#d97706','#6b7a8d','#dc2626'], borderRadius: 8 }] },
        options: opts
    });
    new Chart(document.getElementById('distributionChart'), {
        type: 'bar',
        data: { labels: ['Present','Late','Excused','Absent'], datasets: [{ data: [<?php echo $present_today; ?>,<?php echo $late_today; ?>,0,<?php echo $absent_today; ?>], backgroundColor: ['#1e6641','#d97706','#6b7a8d','#dc2626'], borderRadius: 8 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });
});
</script>
