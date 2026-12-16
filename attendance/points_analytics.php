<?php
require_once __DIR__ . '/../config/attendance_boot.php';

// Get statistics for charts
$total_bonus = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions WHERE points > 0")->fetch_assoc()['total'];
$total_minus = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions WHERE points < 0")->fetch_assoc()['total'];
$total_points = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions")->fetch_assoc()['total'];

$category_points = $conn->query("
    SELECT pc.name, pc.type, COALESCE(SUM(pt.points), 0) as total_points
    FROM point_categories pc
    LEFT JOIN point_transactions pt ON pc.id = pt.category_id
    GROUP BY pc.id
    ORDER BY total_points DESC
");

$group_ranking = $conn->query("
    SELECT g.name, COALESCE(gps.total_points, 0) as points
    FROM groups g
    LEFT JOIN group_points_summary gps ON g.id = gps.group_id
    ORDER BY points DESC
");

$group_names = []; $group_points = [];
while($g = $group_ranking->fetch_assoc()) { 
    $group_names[] = $g['name']; 
    $group_points[] = $g['points']; 
}

$catNames = []; $catPoints = [];
while($c = $category_points->fetch_assoc()) { 
    if($c['total_points'] != 0) { 
        $catNames[] = $c['name']; 
        $catPoints[] = abs($c['total_points']); 
    } 
}

// Get monthly trend data
$monthly_trend = $conn->query("
    SELECT 
        CONCAT(YEAR(awarded_at), '-', LPAD(MONTH(awarded_at), 2, '0')) as month,
        COALESCE(SUM(points), 0) as total_points
    FROM point_transactions
    WHERE awarded_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY YEAR(awarded_at), MONTH(awarded_at)
    ORDER BY month ASC
");

$months = [];
$monthly_data = [];
while($row = $monthly_trend->fetch_assoc()) {
    $months[] = date('M Y', strtotime($row['month'] . '-01'));
    $monthly_data[] = $row['total_points'];
}
?>
<div style="margin-bottom:20px;">

    <!-- Stats Cards -->
    <div style="display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:28px;">
        <div class="stat-card">
            <div class="stat-value" style="font-size:32px; color:#1B2A4A;"><?php echo abs($total_points); ?></div>
            <div class="stat-label">Total Points</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:32px; color:#10B981;">+<?php echo $total_bonus; ?></div>
            <div class="stat-label">Total Bonus</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:32px; color:#EF4444;"><?php echo $total_minus; ?></div>
            <div class="stat-label">Total Minus</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:32px; color:#2A9D8F;"><?php echo $total_bonus + $total_minus; ?></div>
            <div class="stat-label">Net Points</div>
        </div>
    </div>

    <!-- Chart 1: Bonus vs Minus Pie Chart - Large -->
    <div class="card" style="padding:30px; margin-bottom:28px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:26px; color:#1B2A4A; margin-bottom:20px;">
            <i class="fas fa-chart-pie" style="color:#2A9D8F;"></i> Bonus vs Minus Distribution
        </h3>
        <div style="max-width:700px; margin:0 auto;">
            <canvas id="bonusMinusChart" style="max-height:400px; width:100%;"></canvas>
        </div>
        <div style="display:flex; justify-content:center; gap:50px; margin-top:20px;">
            <div style="display:flex; align-items:center; gap:12px;">
                <span style="display:inline-block; width:20px; height:20px; background:#10B981; border-radius:4px;"></span>
                <span style="font-size:20px; font-weight:600;">Bonus: +<?php echo $total_bonus; ?></span>
            </div>
            <div style="display:flex; align-items:center; gap:12px;">
                <span style="display:inline-block; width:20px; height:20px; background:#EF4444; border-radius:4px;"></span>
                <span style="font-size:20px; font-weight:600;">Minus: <?php echo $total_minus; ?></span>
            </div>
        </div>
    </div>

    <!-- Chart 2: Category Pie Chart - Large -->
    <div class="card" style="padding:30px; margin-bottom:28px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:26px; color:#1B2A4A; margin-bottom:20px;">
            <i class="fas fa-chart-pie" style="color:#2A9D8F;"></i> Points by Category
        </h3>
        <div style="max-width:700px; margin:0 auto;">
            <canvas id="categoryChart" style="max-height:400px; width:100%;"></canvas>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:10px; justify-content:center; margin-top:20px;">
            <?php 
            $colors = ['#2A9D8F', '#10B981', '#F4A261', '#EF4444', '#6B7280', '#1B2A4A', '#D97706', '#059669'];
            $i = 0;
            foreach($catNames as $name): 
            ?>
            <span style="display:flex; align-items:center; gap:8px; font-size:16px; background:#F8F9FA; padding:6px 16px; border-radius:12px;">
                <span style="display:inline-block; width:14px; height:14px; background:<?php echo $colors[$i % count($colors)]; ?>; border-radius:3px;"></span>
                <span style="font-weight:500;"><?php echo substr(htmlspecialchars($name), 0, 25); ?></span>
            </span>
            <?php $i++; endforeach; ?>
            <?php if(empty($catNames)): ?>
            <span style="color:#6B7280; font-size:18px;">No category data yet</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Chart 3: Group Ranking Bar Chart - Large -->
    <div class="card" style="padding:30px; margin-bottom:28px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:26px; color:#1B2A4A; margin-bottom:20px;">
            <i class="fas fa-chart-bar" style="color:#2A9D8F;"></i> Group Points Ranking
        </h3>
        <div style="max-width:100%;">
            <canvas id="groupRankingChart" style="max-height:400px; width:100%;"></canvas>
        </div>
    </div>

    <!-- Chart 4: Monthly Points Trend - Large -->
    <div class="card" style="padding:30px; margin-bottom:28px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:26px; color:#1B2A4A; margin-bottom:20px;">
            <i class="fas fa-chart-bar" style="color:#2A9D8F;"></i> Monthly Points Trend
        </h3>
        <div style="max-width:100%;">
            <canvas id="monthlyTrendChart" style="max-height:400px; width:100%;"></canvas>
        </div>
    </div>

    <!-- Top Performers -->
    <div class="card" style="padding:30px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:26px; color:#1B2A4A; margin-bottom:20px;">
            <i class="fas fa-star" style="color:#F4A261;"></i> Top 8 Students Overall
        </h3>
        <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:18px;">
            <?php 
            $top_performers = $conn->query("
                SELECT s.first_name, s.last_name, g.name as group_name, COALESCE(sps.total_points, 0) as points
                FROM students s
                JOIN groups g ON s.group_id = g.id
                LEFT JOIN student_points_summary sps ON s.id = sps.student_id
                ORDER BY sps.total_points DESC
                LIMIT 8
            ");
            $rank = 1;
            while($p = $top_performers->fetch_assoc()): 
            ?>
            <div style="background:#F8F9FA; border-radius:12px; padding:20px; text-align:center; border-left:4px solid <?php echo $rank <= 3 ? '#F4A261' : '#2A9D8F'; ?>;">
                <div style="font-weight:700; font-size:20px; color:#1B2A4A;">
                    <?php echo $rank <= 3 ? '🏆 ' : ''; ?><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?>
                </div>
                <div style="color:#6B7280; font-size:16px;"><?php echo htmlspecialchars($p['group_name']); ?></div>
                <div style="color:#2A9D8F; font-weight:700; font-size:32px; margin-top:10px;">+<?php echo $p['points']; ?></div>
                <div style="font-size:14px; color:#6B7280;">Rank: #<?php echo $rank++; ?></div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>
</div>

<script>
    // Bonus vs Minus Pie Chart
    new Chart(document.getElementById('bonusMinusChart'), {
        type: 'pie',
        data: {
            labels: ['Bonus', 'Minus'],
            datasets: [{
                data: [<?php echo $total_bonus; ?>, <?php echo abs($total_minus); ?>],
                backgroundColor: ['#10B981', '#EF4444'],
                borderWidth: 0
            }]
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: true, 
            plugins: { 
                legend: { 
                    position: 'bottom', 
                    labels: { font: { size: 16, family: 'Poppins' }, padding: 20 } 
                } 
            },
            cutout: '0%'
        }
    });

    // Category Pie Chart
    new Chart(document.getElementById('categoryChart'), {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($catNames); ?>,
            datasets: [{
                data: <?php echo json_encode($catPoints); ?>,
                backgroundColor: ['#2A9D8F', '#10B981', '#F4A261', '#EF4444', '#6B7280', '#1B2A4A', '#D97706', '#059669'],
                borderWidth: 0
            }]
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: true, 
            plugins: { 
                legend: { 
                    position: 'bottom', 
                    labels: { font: { size: 16, family: 'Poppins' }, padding: 20 } 
                } 
            },
            cutout: '50%'
        }
    });

    // Group Ranking Bar Chart
    new Chart(document.getElementById('groupRankingChart'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($group_names); ?>,
            datasets: [{
                label: 'Total Points',
                data: <?php echo json_encode($group_points); ?>,
                backgroundColor: ['#2A9D8F', '#10B981', '#F4A261', '#6B7280', '#1B2A4A'],
                borderRadius: 10,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { 
                legend: { 
                    position: 'bottom', 
                    labels: { font: { size: 16, family: 'Poppins' } } 
                } 
            },
            scales: { 
                y: { 
                    beginAtZero: true, 
                    title: { display: true, text: 'Points', font: { size: 16, family: 'Poppins' } },
                    ticks: { font: { size: 14, family: 'Poppins' } }
                },
                x: {
                    ticks: { font: { size: 14, family: 'Poppins' } }
                }
            },
            barPercentage: 0.6
        }
    });

    // Monthly Points Trend Bar Chart
    new Chart(document.getElementById('monthlyTrendChart'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($months); ?>,
            datasets: [{
                label: 'Points',
                data: <?php echo json_encode($monthly_data); ?>,
                backgroundColor: '#2A9D8F',
                borderRadius: 10,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { 
                legend: { 
                    position: 'bottom', 
                    labels: { font: { size: 16, family: 'Poppins' } } 
                } 
            },
            scales: {
                y: { 
                    beginAtZero: true, 
                    title: { display: true, text: 'Points', font: { size: 16, family: 'Poppins' } },
                    ticks: { font: { size: 14, family: 'Poppins' } }
                },
                x: {
                    ticks: { font: { size: 14, family: 'Poppins' } }
                }
            },
            barPercentage: 0.6
        }
    });
</script>
