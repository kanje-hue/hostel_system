<?php
require_once __DIR__ . '/../config/attendance_boot.php';






// Get real-time data for charts
$today = date('Y-m-d');

// Monthly attendance trend
$monthly_trend = $conn->query("
    SELECT 
        CONCAT(YEAR(marked_at), '-', LPAD(MONTH(marked_at), 2, '0')) as month,
        COUNT(*) as total,
        SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
    FROM attendance_records 
    WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY YEAR(marked_at), MONTH(marked_at)
    ORDER BY month ASC
");

$months = [];
$attendance_rates = [];
while ($row = $monthly_trend->fetch_assoc()) {
    $months[] = date('M Y', strtotime($row['month'] . '-01'));
    $attendance_rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
}

// Daily attendance for last 7 days
$daily_trend = $conn->query("
    SELECT DATE(marked_at) as date,
           COUNT(*) as total,
           SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
    FROM attendance_records 
    WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(marked_at)
    ORDER BY date ASC
");

$days = [];
$daily_rates = [];
while ($row = $daily_trend->fetch_assoc()) {
    $days[] = date('D d', strtotime($row['date']));
    $daily_rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
}

// Today's status
$total_students = $conn->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];
$present_today = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'present'")->fetch_assoc()['count'];
$late_today = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'late'")->fetch_assoc()['count'];
$absent_today = $total_students - ($present_today + $late_today);

// Group attendance today
$group_attendance = $conn->query("
    SELECT g.name,
           COUNT(DISTINCT s.id) as total,
           COUNT(CASE WHEN a.status IN ('present', 'late') THEN 1 END) as present
    FROM groups g
    LEFT JOIN students s ON g.id = s.group_id
    LEFT JOIN attendance_records a ON s.id = a.student_id AND DATE(a.marked_at) = CURDATE()
    GROUP BY g.id
");

$group_names = [];
$group_rates = [];
while ($row = $group_attendance->fetch_assoc()) {
    $group_names[] = $row['name'];
    $group_rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Charts Dashboard - CCM Attendance</title>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Open Sans', sans-serif; background: #f0f4f0; }
        
        .header { background: linear-gradient(135deg, #0f1f3d 0%, #1a2e5a 100%); color: white; padding: 18px 35px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 26px; font-weight: 800; }
        .back-btn { background: rgba(255,255,255,0.12); padding: 10px 24px; border-radius: 12px; text-decoration: none; color: white; transition: all 0.3s; font-size: 16px; font-weight: 600; }
        .back-btn:hover { background: #1e6641; }
        
        .container { max-width: 1400px; margin: 0 auto; padding: 25px; }
        
        .charts-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px; }
        .chart-card { background: white; border-radius: 18px; padding: 24px; border: 1.5px solid #e4eae6; }
        .chart-card h3 { font-size: 18px; font-weight: 700; color: #0f1f3d; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; }
        .chart-card canvas { max-height: 280px; }
        
        .chart-full { grid-column: 1 / -1; }
        
        .stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 25px; }
        .stat-box { background: white; border-radius: 16px; padding: 20px; text-align: center; border-left: 4px solid #1e6641; border: 1.5px solid #e4eae6; }
        .stat-box .value { font-size: 36px; font-weight: 800; color: #0f1f3d; }
        .stat-box .label { font-size: 14px; color: #6b7a8d; margin-top: 4px; font-weight: 600; }
        
        @media (max-width: 768px) {
            .charts-grid { grid-template-columns: 1fr; }
            .stats-row { grid-template-columns: repeat(2, 1fr); }
            .header { padding: 15px 20px; }
            .container { padding: 15px; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/accordion-sidebar.css">
    <link rel="stylesheet" href="/hostel_system/assets/css/accordion-sidebar-override.css">
</head>
<body>

<?php
    $current_page = 'charts.php';
?>
<div class="as-layout">
    <?php include __DIR__ . '/../includes/attendance_sidebar.php'; ?>
    <main class="as-main">
        <a href="/hostel_system/admin/dashboard.php" class="as-back">
            <i class="fa-solid fa-arrow-left"></i> Back to Hostel Dashboard
        </a>

    <div class="header">
        <h1><i class="fas fa-chart-pie"></i> Charts Dashboard</h1>
        <a href="index.php?page=attendance_dashboard" class="back-btn"><i class="fas fa-arrow-left"></i> Back</a>
    </div>
    
    <div class="container">
        <!-- Stats Row -->
        <div class="stats-row">
            <div class="stat-box">
                <div class="value" style="color:#1e6641;"><?php echo $present_today; ?></div>
                <div class="label">Present Today</div>
            </div>
            <div class="stat-box">
                <div class="value" style="color:#d97706;"><?php echo $late_today; ?></div>
                <div class="label">Late Today</div>
            </div>
            <div class="stat-box">
                <div class="value" style="color:#dc2626;"><?php echo $absent_today; ?></div>
                <div class="label">Absent Today</div>
            </div>
            <div class="stat-box">
                <div class="value" style="color:#2A9D8F;"><?php echo $total_students; ?></div>
                <div class="label">Total Students</div>
            </div>
        </div>
        
        <!-- Charts Grid -->
        <div class="charts-grid">
            <!-- Monthly Attendance Trend - Bar Chart -->
            <div class="chart-card">
                <h3><i class="fas fa-chart-bar" style="color:#2A9D8F;"></i> Monthly Attendance Trend</h3>
                <canvas id="monthlyChart"></canvas>
            </div>
            
            <!-- Daily Attendance Trend - Bar Chart -->
            <div class="chart-card">
                <h3><i class="fas fa-chart-bar" style="color:#2A9D8F;"></i> Daily Attendance Trend (Last 7 Days)</h3>
                <canvas id="dailyChart"></canvas>
            </div>
            
            <!-- Today's Status - Pie Chart -->
            <div class="chart-card">
                <h3><i class="fas fa-chart-pie" style="color:#2A9D8F;"></i> Today's Attendance Status</h3>
                <canvas id="statusChart"></canvas>
            </div>
            
            <!-- Group Attendance - Bar Chart -->
            <div class="chart-card">
                <h3><i class="fas fa-chart-bar" style="color:#2A9D8F;"></i> Group Attendance Today</h3>
                <canvas id="groupChart"></canvas>
            </div>
        </div>
        
        <!-- Full Width Chart - Attendance Distribution -->
        <div class="chart-card" style="grid-column: 1 / -1; margin-top: 20px;">
            <h3><i class="fas fa-chart-area" style="color:#2A9D8F;"></i> Overall Attendance Distribution</h3>
            <canvas id="distributionChart" style="max-height: 250px;"></canvas>
        </div>
    </div>
    
    <script>
        // Monthly Attendance Trend - Bar Chart
        new Chart(document.getElementById('monthlyChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($months); ?>,
                datasets: [{
                    label: 'Attendance Rate (%)',
                    data: <?php echo json_encode($attendance_rates); ?>,
                    backgroundColor: '#2A9D8F',
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, max: 100, title: { display: true, text: 'Attendance %' } },
                    x: { grid: { display: false } }
                }
            }
        });
        
        // Daily Attendance Trend - Bar Chart
        new Chart(document.getElementById('dailyChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($days); ?>,
                datasets: [{
                    label: 'Attendance Rate (%)',
                    data: <?php echo json_encode($daily_rates); ?>,
                    backgroundColor: '#1e6641',
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, max: 100, title: { display: true, text: 'Attendance %' } },
                    x: { grid: { display: false } }
                }
            }
        });
        
        // Today's Status - Pie Chart
        new Chart(document.getElementById('statusChart'), {
            type: 'pie',
            data: {
                labels: ['Present', 'Late', 'Absent'],
                datasets: [{
                    data: [<?php echo $present_today; ?>, <?php echo $late_today; ?>, <?php echo $absent_today; ?>],
                    backgroundColor: ['#1e6641', '#d97706', '#dc2626'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: { legend: { position: 'bottom' } }
            }
        });
        
        // Group Attendance - Bar Chart
        new Chart(document.getElementById('groupChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($group_names); ?>,
                datasets: [{
                    label: 'Attendance Rate (%)',
                    data: <?php echo json_encode($group_rates); ?>,
                    backgroundColor: ['#2A9D8F', '#1e6641', '#d97706', '#6b7a8d', '#dc2626'],
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, max: 100, title: { display: true, text: 'Attendance %' } },
                    x: { grid: { display: false } }
                }
            }
        });
        
        // Overall Attendance Distribution - Bar Chart
        new Chart(document.getElementById('distributionChart'), {
            type: 'bar',
            data: {
                labels: ['Present', 'Late', 'Excused', 'Absent'],
                datasets: [{
                    label: 'Total Students',
                    data: [
                        <?php echo $present_today; ?>,
                        <?php echo $late_today; ?>,
                        0,
                        <?php echo $absent_today; ?>
                    ],
                    backgroundColor: ['#1e6641', '#d97706', '#6b7a8d', '#dc2626'],
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Number of Students' } },
                    x: { grid: { display: false } }
                }
            }
        });
    </script>
<script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
    </main>
</div>
</body>
</html>
