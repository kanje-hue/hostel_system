<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

// Get all statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$total_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE is_store = 0")->fetchColumn();
$total_beds = $total_rooms * 6;
$occupied_beds = $pdo->query("SELECT COUNT(*) FROM beds WHERE status = 'occupied'")->fetchColumn();
$available_beds = $total_beds - $occupied_beds;
$pending_bookings = $pdo->query("SELECT COUNT(*) FROM beds WHERE status = 'booked_pending'")->fetchColumn();
$total_payments = $pdo->query("SELECT SUM(amount) FROM payments WHERE status = 'paid'")->fetchColumn() ?: 0;
$pending_payments = $pdo->query("SELECT SUM(amount) FROM payments WHERE status = 'pending'")->fetchColumn() ?: 0;
$blocked_students = $pdo->query("SELECT COUNT(*) FROM students WHERE is_blocked = 1")->fetchColumn();

// Gender distribution
$boys = $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'male'")->fetchColumn();
$girls = $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'female'")->fetchColumn();

// Room gender distribution
$boys_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE gender_allowed = 'boys' AND is_store = 0")->fetchColumn();
$girls_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE gender_allowed = 'girls' AND is_store = 0")->fetchColumn();
$both_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE gender_allowed = 'both' AND is_store = 0")->fetchColumn();

// Floor occupancy data
$floors = ['Ground', 'First', 'Second', 'Top'];
$floor_data = [];
foreach($floors as $floor) {
    $total = $pdo->prepare("SELECT COUNT(*) FROM rooms WHERE floor = ? AND is_store = 0");
    $total->execute([$floor]);
    $occupied = $pdo->prepare("
        SELECT COUNT(b.id) FROM beds b 
        JOIN rooms r ON b.room_id = r.id 
        WHERE r.floor = ? AND b.status = 'occupied'
    ");
    $occupied->execute([$floor]);
    $floor_data[] = [
        'floor' => $floor,
        'total' => $total->fetchColumn(),
        'occupied' => $occupied->fetchColumn()
    ];
}

// Monthly registration data
$monthly_reg = [];
$months = [];
for($i = 5; $i >= 0; $i--) {
    $months[] = date('M', strtotime("-$i months"));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE DATE_FORMAT(created_at, '%Y-%m') = ?");
    $stmt->execute([date('Y-m', strtotime("-$i months"))]);
    $monthly_reg[] = $stmt->fetchColumn();
}

// Payment status
$paid_count = $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'paid'")->fetchColumn();
$pending_count = $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();

// Health statistics
$health_complications = $pdo->query("SELECT COUNT(*) FROM students WHERE has_health_complications = 'yes'")->fetchColumn();
$physical_disability = $pdo->query("SELECT COUNT(*) FROM students WHERE physical_disability = 'yes'")->fetchColumn();

// Recent students
$recent_students = $pdo->query("
    SELECT full_name, reg_number, DATE_FORMAT(created_at, '%b %d, %Y') as join_date 
    FROM students 
    ORDER BY id DESC LIMIT 5
")->fetchAll();

// Recent payments
$recent_payments = $pdo->query("
    SELECT s.full_name, p.amount, p.status, p.payment_date 
    FROM payments p 
    JOIN students s ON p.student_id = s.id 
    ORDER BY p.id DESC LIMIT 5
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Analytics - Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        .kpi-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow-card);
            transition: transform 0.2s;
        }
        .kpi-card:hover { transform: translateY(-3px); }
        .kpi-title { font-size: 13px; color: var(--text-muted); letter-spacing: 0.5px; margin-bottom: 10px; }
        .kpi-value { font-size: 32px; font-weight: 800; color: var(--text-primary); }
        .kpi-change { font-size: 12px; margin-top: 8px; }
        .kpi-change.up { color: #00b894; }
        .kpi-change.down { color: #e94560; }
        .chart-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow-card);
            margin-bottom: 25px;
        }
        .chart-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--purple-main);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .chart-title i { color: var(--purple-main); }
        .stats-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
            margin-bottom: 25px;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .data-table th, .data-table td {
            padding: 12px 8px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }
        .data-table th { color: var(--text-muted); font-weight: 600; font-size: 12px; }
        .badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(0,184,148,0.15); color: #00b894; }
        .badge-warning { background: rgba(253,203,110,0.15); color: #d4a000; }
        .recent-list { list-style: none; padding: 0; }
        .recent-list li { padding: 12px 0; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
        .recent-list li:last-child { border-bottom: none; }
        .filter-bar { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .filter-btn { padding: 8px 20px; border-radius: 30px; background: var(--bg-page); border: 1px solid var(--border-color); cursor: pointer; font-size: 13px; }
        .filter-btn.active { background: var(--purple-main); color: white; border: none; }
        @media (max-width: 1200px) {
            .analytics-grid { grid-template-columns: repeat(2, 1fr); }
            .stats-row { grid-template-columns: 1fr; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'analytics'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Analytics Dashboard</h1>
                    <p>Comprehensive insights and statistics for hostel management</p>
                </div>
                <div class="page-header-actions">
                    <button class="btn-outline" onclick="window.print()"><i class="fa-solid fa-print"></i> Export Report</button>
                </div>
            </div>

            <!-- KPI Cards Row -->
            <div class="analytics-grid">
                <div class="kpi-card">
                    <div class="kpi-title"><i class="fa-solid fa-users"></i> TOTAL STUDENTS</div>
                    <div class="kpi-value"><?php echo number_format($total_students); ?></div>
                    <div class="kpi-change up"><i class="fa-solid fa-arrow-up"></i> +<?php echo $monthly_reg[5]; ?> this month</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-title"><i class="fa-solid fa-bed"></i> BED OCCUPANCY</div>
                    <div class="kpi-value"><?php echo $total_beds > 0 ? round(($occupied_beds / $total_beds) * 100) : 0; ?>%</div>
                    <div class="kpi-change"><?php echo $occupied_beds; ?> / <?php echo $total_beds; ?> beds filled</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-title"><i class="fa-solid fa-dollar-sign"></i> TOTAL REVENUE</div>
                    <div class="kpi-value">TSh <?php echo number_format($total_payments / 1000000, 1); ?>M</div>
                    <div class="kpi-change up"><i class="fa-solid fa-arrow-up"></i> +12.5% from last month</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-title"><i class="fa-solid fa-clock"></i> PENDING PAYMENTS</div>
                    <div class="kpi-value">TSh <?php echo number_format($pending_payments / 1000000, 1); ?>M</div>
                    <div class="kpi-change down"><i class="fa-solid fa-arrow-down"></i> <?php echo $pending_count; ?> students</div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="filter-bar">
                <button class="filter-btn active" data-filter="all">All Data</button>
                <button class="filter-btn" data-filter="students">Students</button>
                <button class="filter-btn" data-filter="rooms">Rooms</button>
                <button class="filter-btn" data-filter="payments">Payments</button>
                <button class="filter-btn" data-filter="health">Health</button>
            </div>

            <!-- Charts Row 1 - Two Column -->
            <div class="stats-row">
                <!-- Pie Chart: Gender Distribution -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-venus-mars"></i> Gender Distribution</span> <span class="badge badge-success"><?php echo $boys; ?> Boys | <?php echo $girls; ?> Girls</span></div>
                    <canvas id="genderChart" height="200"></canvas>
                </div>
                <!-- Pie Chart: Room Gender Allocation -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-building"></i> Room Gender Allocation</span> <span class="badge badge-success"><?php echo $boys_rooms + $girls_rooms + $both_rooms; ?> Total Rooms</span></div>
                    <canvas id="roomGenderChart" height="200"></canvas>
                </div>
            </div>

            <!-- Charts Row 2 - Full Width Line Chart -->
            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-solid fa-chart-line"></i> Student Registration Trends (Last 6 Months)</span> <span class="badge badge-warning"><?php echo array_sum($monthly_reg); ?> New Students</span></div>
                <canvas id="trendChart" height="100"></canvas>
            </div>

            <!-- Charts Row 3 - Two Column -->
            <div class="stats-row">
                <!-- Bar Chart: Floor Occupancy -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-chart-bar"></i> Floor Occupancy Analysis</span></div>
                    <canvas id="floorChart" height="200"></canvas>
                </div>
                <!-- Doughnut Chart: Payment Status -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-credit-card"></i> Payment Collection Status</span> <span class="badge badge-success"><?php echo $paid_count; ?> Paid | <?php echo $pending_count; ?> Pending</span></div>
                    <canvas id="paymentChart" height="200"></canvas>
                </div>
            </div>

            <!-- Charts Row 4 - Two Column -->
            <div class="stats-row">
                <!-- Bar Chart: Health Statistics -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-heartbeat"></i> Health & Disability Statistics</span></div>
                    <canvas id="healthChart" height="200"></canvas>
                </div>
                <!-- Doughnut Chart: Room Occupancy Rate -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-bed"></i> Overall Room Occupancy</span> <span class="badge badge-success"><?php echo $occupied_beds; ?>/<?php echo $total_beds; ?> Occupied</span></div>
                    <canvas id="occupancyChart" height="200"></canvas>
                </div>
            </div>

            <!-- Recent Activity Tables Row -->
            <div class="stats-row">
                <!-- Recent Students Table -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-user-plus"></i> Recent Student Registrations</span> <a href="manage_students.php" style="font-size:12px;">View All →</a></div>
                    <table class="data-table">
                        <thead><tr><th>Name</th><th>Reg Number</th><th>Join Date</th></tr></thead>
                        <tbody>
                            <?php foreach($recent_students as $s): ?>
                            <tr><td><?php echo htmlspecialchars($s['full_name']); ?></td><td><?php echo $s['reg_number']; ?></td><td><?php echo $s['join_date']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Recent Payments Table -->
                <div class="chart-card">
                    <div class="chart-title"><span><i class="fa-solid fa-receipt"></i> Recent Payments</span> <a href="payments.php" style="font-size:12px;">View All →</a></div>
                    <table class="data-table">
                        <thead><tr><th>Student</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                        <tbody>
                            <?php foreach($recent_payments as $p): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($p['full_name']); ?></td>
                                <td>TSh <?php echo number_format($p['amount'], 0); ?></td>
                                <td><span class="badge <?php echo $p['status'] == 'paid' ? 'badge-success' : 'badge-warning'; ?>"><?php echo ucfirst($p['status']); ?></span></td>
                                <td><?php echo $p['payment_date'] ?: 'Pending'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Summary Insights Card -->
            <div class="chart-card">
                <div class="chart-title"><span><i class="fa-solid fa-lightbulb"></i> Key Insights & Recommendations</span></div>
                <div class="stats-row" style="margin-bottom:0;">
                    <div class="kpi-card" style="background: linear-gradient(135deg, #667eea, #764ba2); color:white;">
                        <div class="kpi-title" style="color:rgba(255,255,255,0.8);">Occupancy Rate</div>
                        <div class="kpi-value" style="color:white;"><?php echo $total_beds > 0 ? round(($occupied_beds / $total_beds) * 100) : 0; ?>%</div>
                        <div class="kpi-change"><?php echo $occupied_beds; ?> of <?php echo $total_beds; ?> beds occupied</div>
                    </div>
                    <div class="kpi-card" style="background: linear-gradient(135deg, #00b894, #55efc4); color:white;">
                        <div class="kpi-title" style="color:rgba(255,255,255,0.8);">Revenue Collection</div>
                        <div class="kpi-value" style="color:white;"><?php echo $paid_count > 0 ? round(($paid_count / ($paid_count + $pending_count)) * 100) : 0; ?>%</div>
                        <div class="kpi-change"><?php echo $paid_count; ?> paid / <?php echo $pending_count; ?> pending</div>
                    </div>
                    <div class="kpi-card" style="background: linear-gradient(135deg, #fdcb6e, #ffeaa7); color:#333;">
                        <div class="kpi-title" style="color:rgba(51,51,51,0.8);">Special Needs Students</div>
                        <div class="kpi-value" style="color:#333;"><?php echo $health_complications + $physical_disability; ?></div>
                        <div class="kpi-change"><?php echo $health_complications; ?> health | <?php echo $physical_disability; ?> disability</div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
// Gender Distribution Pie Chart
new Chart(document.getElementById('genderChart'), {
    type: 'doughnut',
    data: { labels: ['Boys', 'Girls'], datasets: [{ data: [<?php echo $boys; ?>, <?php echo $girls; ?>], backgroundColor: ['#0984e3', '#fd7e14'], borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom' } } }
});

// Room Gender Allocation Pie Chart
new Chart(document.getElementById('roomGenderChart'), {
    type: 'pie',
    data: { labels: ['Boys Only', 'Girls Only', 'Both Genders'], datasets: [{ data: [<?php echo $boys_rooms; ?>, <?php echo $girls_rooms; ?>, <?php echo $both_rooms; ?>], backgroundColor: ['#0984e3', '#fd7e14', '#00b894'], borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom' } } }
});

// Line Chart - Student Registration Trends
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels: <?php echo json_encode($months); ?>, datasets: [{ label: 'New Students', data: <?php echo json_encode($monthly_reg); ?>, borderColor: '#7B3FE4', backgroundColor: 'rgba(123,63,228,0.1)', fill: true, tension: 0.4, pointBackgroundColor: '#7B3FE4', pointRadius: 5 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'top' } }, scales: { y: { beginAtZero: true, title: { display: true, text: 'Number of Students' } } } }
});

// Bar Chart - Floor Occupancy
new Chart(document.getElementById('floorChart'), {
    type: 'bar',
    data: { labels: <?php echo json_encode($floors); ?>, datasets: [{ label: 'Total Rooms', data: <?php echo json_encode(array_column($floor_data, 'total')); ?>, backgroundColor: '#7B3FE4', borderRadius: 8 }, { label: 'Occupied Rooms', data: <?php echo json_encode(array_column($floor_data, 'occupied')); ?>, backgroundColor: '#e94560', borderRadius: 8 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'top' } }, scales: { y: { beginAtZero: true, title: { display: true, text: 'Number of Rooms' } } } }
});

// Doughnut Chart - Payment Status
new Chart(document.getElementById('paymentChart'), {
    type: 'doughnut',
    data: { labels: ['Paid', 'Pending'], datasets: [{ data: [<?php echo $paid_count; ?>, <?php echo $pending_count; ?>], backgroundColor: ['#00b894', '#fdcb6e'], borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom' } } }
});

// Bar Chart - Health Statistics
new Chart(document.getElementById('healthChart'), {
    type: 'bar',
    data: { labels: ['Health Complications', 'Physical Disability'], datasets: [{ data: [<?php echo $health_complications; ?>, <?php echo $physical_disability; ?>], backgroundColor: ['#e94560', '#6c5ce7'], borderRadius: 8 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, title: { display: true, text: 'Number of Students' } } } }
});

// Doughnut Chart - Overall Occupancy
new Chart(document.getElementById('occupancyChart'), {
    type: 'doughnut',
    data: { labels: ['Occupied Beds', 'Available Beds', 'Pending Bookings'], datasets: [{ data: [<?php echo $occupied_beds; ?>, <?php echo $available_beds; ?>, <?php echo $pending_bookings; ?>], backgroundColor: ['#00b894', '#dfe6e9', '#fdcb6e'], borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom' } } }
});

// Filter buttons functionality
document.querySelectorAll('.filter-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        let filter = this.dataset.filter;
        document.querySelectorAll('.chart-card, .kpi-card').forEach(card => {
            if(filter === 'all') card.style.display = 'block';
            else if(filter === 'students' && card.querySelector('.fa-users, .fa-user-plus')) card.style.display = 'block';
            else if(filter === 'rooms' && card.querySelector('.fa-bed, .fa-building')) card.style.display = 'block';
            else if(filter === 'payments' && card.querySelector('.fa-dollar-sign, .fa-credit-card, .fa-receipt')) card.style.display = 'block';
            else if(filter === 'health' && card.querySelector('.fa-heartbeat')) card.style.display = 'block';
            else card.style.display = 'none';
        });
        document.querySelector('.stats-row').style.display = 'flex';
    });
});
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>