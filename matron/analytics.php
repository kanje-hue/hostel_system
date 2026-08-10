<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'matron') {
    header('Location: ../login.php');
    exit();
}

$total_girls = $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'female'")->fetchColumn();
$total_applicants = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron'")->fetchColumn();
$approved = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND status = 'approved'")->fetchColumn();
$rejected = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND status = 'rejected'")->fetchColumn();
$pending = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND status = 'pending'")->fetchColumn();
$health_critical = $pdo->query("SELECT COUNT(*) FROM health_records WHERE severity IN ('critical', 'high')")->fetchColumn();
$health_moderate = $pdo->query("SELECT COUNT(*) FROM health_records WHERE severity = 'medium'")->fetchColumn();

$monthly_data = [];
$months = [];
for($i = 5; $i >= 0; $i--) {
    $months[] = date('M', strtotime("-$i months"));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE reviewer_role = 'matron' AND DATE_FORMAT(created_at, '%Y-%m') = ?");
    $stmt->execute([date('Y-m', strtotime("-$i months"))]);
    $monthly_data[] = $stmt->fetchColumn();
}

$destinations = $pdo->query("SELECT destination, COUNT(*) as count FROM leave_requests WHERE reviewer_role = 'matron' GROUP BY destination ORDER BY count DESC LIMIT 5")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Analytics - Matron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .analytics-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 25px; }
        .kpi-card { background: var(--bg-white); border-radius: 20px; padding: 20px; box-shadow: var(--shadow-card); transition: all 0.3s ease; }
        .kpi-title { font-size: 13px; color: var(--text-muted); margin-bottom: 10px; }
        .kpi-value { font-size: 32px; font-weight: 800; color: var(--text-primary); }
        .chart-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 25px; box-shadow: var(--shadow-card); transition: all 0.3s ease; }
        .chart-title { font-size: 16px; font-weight: 600; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); color: var(--text-primary); }
        .stats-row { display: grid; grid-template-columns: repeat(2, 1fr); gap: 25px; margin-bottom: 25px; }
        @media (max-width: 1200px) { .analytics-grid { grid-template-columns: repeat(2, 1fr); } .stats-row { grid-template-columns: 1fr; } }
        
        /* Dark mode specific styles */
        [data-theme="dark"] .kpi-card,
        [data-theme="dark"] .chart-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
        }
        [data-theme="dark"] .kpi-value {
            color: var(--text-primary);
        }
        [data-theme="dark"] .chart-title {
            color: var(--text-primary);
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="sidebar-logo"><div class="logo-icon">M</div><div class="logo-text">HostelMS<sup>™</sup></div></div>
        <div class="sidebar-label">MENU</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
            <a href="leave_approvals.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-calendar-check"></i></span><span>Leave Approvals</span></a>
            <a href="health_records.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-notes-medical"></i></span><span>Health Records</span></a>
            <a href="analytics.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
        </nav>
        <div class="sidebar-label">GENERAL</div>
        <nav class="sidebar-nav"><a href="../logout.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a></nav>
        <div class="sidebar-spacer"></div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-icon-btn"><i class="fa-regular fa-bell"></i><span class="badge-dot"></span></div>
                <div class="topbar-user"><div class="user-avatar">M</div><div class="user-info"><div class="user-name">Matron</div><div class="user-email">matron@hostel.com</div></div></div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header"><div class="page-header-left"><h1>Analytics Dashboard</h1><p>Leave requests and health statistics insights</p></div></div>

            <!-- KPI Cards -->
            <div class="analytics-grid">
                <div class="kpi-card"><div class="kpi-title"><i class="fa-solid fa-female"></i> Total Girls</div><div class="kpi-value"><?php echo $total_girls; ?></div></div>
                <div class="kpi-card"><div class="kpi-title"><i class="fa-solid fa-paper-plane"></i> Total Applicants</div><div class="kpi-value"><?php echo $total_applicants; ?></div><div class="kpi-change" style="font-size:12px; margin-top:5px;"><?php echo $total_girls > 0 ? round(($total_applicants/$total_girls)*100) : 0; ?>% applied</div></div>
                <div class="kpi-card"><div class="kpi-title"><i class="fa-solid fa-check-circle"></i> Approved</div><div class="kpi-value" style="color:#00b894;"><?php echo $approved; ?></div></div>
                <div class="kpi-card"><div class="kpi-title"><i class="fa-solid fa-heartbeat"></i> Critical Health</div><div class="kpi-value" style="color:#e94560;"><?php echo $health_critical; ?></div></div>
            </div>

            <!-- Charts Row 1 -->
            <div class="stats-row">
                <div class="chart-card"><div class="chart-title">Leave Requests Trend (Last 6 Months)</div><canvas id="trendChart" height="200"></canvas></div>
                <div class="chart-card"><div class="chart-title">Leave Status Distribution</div><canvas id="statusChart" height="200"></canvas></div>
            </div>

            <!-- Charts Row 2 -->
            <div class="stats-row">
                <div class="chart-card"><div class="chart-title">Popular Destinations</div><canvas id="destChart" height="200"></canvas></div>
                <div class="chart-card"><div class="chart-title">Health Severity Distribution</div><canvas id="healthChart" height="200"></canvas></div>
            </div>

            <!-- Full Width Chart -->
            <div class="chart-card"><div class="chart-title">Applicants vs Non-Applicants</div><canvas id="applicantChart" height="150"></canvas></div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
// Initialize charts with theme support
let trendChart, statusChart, destChart, healthChart, applicantChart;

function getChartColors() {
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
        textColor: isDark ? '#ffffff' : '#1a1a2e',
        gridColor: isDark ? '#2d325a' : '#e5e7eb',
        borderColor: isDark ? '#4a4a7a' : '#cccccc'
    };
}

function initCharts() {
    const colors = getChartColors();
    
    // Destroy existing charts if they exist
    if (trendChart) trendChart.destroy();
    if (statusChart) statusChart.destroy();
    if (destChart) destChart.destroy();
    if (healthChart) healthChart.destroy();
    if (applicantChart) applicantChart.destroy();
    
    // Trend Chart (Line)
    const trendCtx = document.getElementById('trendChart').getContext('2d');
    trendChart = new Chart(trendCtx, {
        type: 'line',
        data: { labels: <?php echo json_encode($months); ?>, datasets: [{ label: 'Leave Requests', data: <?php echo json_encode($monthly_data); ?>, borderColor: '#7B3FE4', backgroundColor: 'rgba(123,63,228,0.1)', fill: true, tension: 0.4, pointBackgroundColor: '#7B3FE4', pointBorderColor: '#fff', pointRadius: 5, pointHoverRadius: 7 }] },
        options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { labels: { color: colors.textColor } } }, scales: { y: { ticks: { color: colors.textColor, stepSize: 1 }, grid: { color: colors.gridColor } }, x: { ticks: { color: colors.textColor }, grid: { color: colors.gridColor } } } }
    });
    
    // Status Chart (Doughnut)
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    statusChart = new Chart(statusCtx, {
        type: 'doughnut',
        data: { labels: ['Approved', 'Rejected', 'Pending'], datasets: [{ data: [<?php echo $approved; ?>, <?php echo $rejected; ?>, <?php echo $pending; ?>], backgroundColor: ['#00b894', '#e94560', '#fdcb6e'], borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom', labels: { color: colors.textColor } } } }
    });
    
    // Destinations Chart (Bar)
    const destCtx = document.getElementById('destChart').getContext('2d');
    destChart = new Chart(destCtx, {
        type: 'bar',
        data: { labels: <?php echo json_encode(array_column($destinations, 'destination')); ?>, datasets: [{ label: 'Number of Requests', data: <?php echo json_encode(array_column($destinations, 'count')); ?>, backgroundColor: '#7B3FE4', borderRadius: 8 }] },
        options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { labels: { color: colors.textColor } } }, scales: { y: { ticks: { color: colors.textColor, stepSize: 1 }, grid: { color: colors.gridColor } }, x: { ticks: { color: colors.textColor, maxRotation: 45, minRotation: 45 }, grid: { color: colors.gridColor } } } }
    });
    
    // Health Chart (Pie)
    const healthCtx = document.getElementById('healthChart').getContext('2d');
    healthChart = new Chart(healthCtx, {
        type: 'pie',
        data: { labels: ['Critical', 'Moderate'], datasets: [{ data: [<?php echo $health_critical; ?>, <?php echo $health_moderate; ?>], backgroundColor: ['#e94560', '#fdcb6e'], borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom', labels: { color: colors.textColor } } } }
    });
    
    // Applicant Chart (Doughnut)
    const applicantCtx = document.getElementById('applicantChart').getContext('2d');
    applicantChart = new Chart(applicantCtx, {
        type: 'doughnut',
        data: { labels: ['Applied for Leave', 'Never Applied'], datasets: [{ data: [<?php echo $total_applicants; ?>, <?php echo $total_girls - $total_applicants; ?>], backgroundColor: ['#7B3FE4', '#dfe6e9'], borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom', labels: { color: colors.textColor } } } }
    });
}

// Initialize charts on page load
document.addEventListener('DOMContentLoaded', initCharts);

// Watch for theme changes and reload charts
const themeObserver = new MutationObserver(function(mutations) {
    mutations.forEach(function(mutation) {
        if (mutation.attributeName === 'data-theme') {
            initCharts();
        }
    });
});
themeObserver.observe(document.documentElement, { attributes: true });
</script>
</body>
</html>