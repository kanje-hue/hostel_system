<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$period = $_GET['period'] ?? 'month';

// Get bonus vs minus
$bonus = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions WHERE points > 0")->fetch_assoc()['total'];
$minus = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions WHERE points < 0")->fetch_assoc()['total'];

// Get categories
$categories = $conn->query("
    SELECT pc.name, COALESCE(SUM(pt.points), 0) as total_points
    FROM point_categories pc
    LEFT JOIN point_transactions pt ON pc.id = pt.category_id
    GROUP BY pc.id
    ORDER BY total_points DESC
");
$catLabels = [];
$catData = [];
while($row = $categories->fetch_assoc()) {
    if($row['total_points'] != 0) {
        $catLabels[] = $row['name'];
        $catData[] = abs($row['total_points']);
    }
}

// Get group ranking
$groups = $conn->query("
    SELECT g.name, COALESCE(gps.total_points, 0) as points
    FROM groups g
    LEFT JOIN group_points_summary gps ON g.id = gps.group_id
    ORDER BY points DESC
");
$groupLabels = [];
$groupData = [];
while($row = $groups->fetch_assoc()) {
    $groupLabels[] = $row['name'];
    $groupData[] = $row['points'];
}

// Get trend data based on period
if ($period == 'week') {
    $trend = $conn->query("
        SELECT week_number, COALESCE(SUM(points), 0) as total_points
        FROM point_transactions
        WHERE week_number >= WEEK(CURDATE()) - 4
        GROUP BY week_number
        ORDER BY week_number ASC
    ");
    $trendLabels = [];
    $trendData = [];
    while($row = $trend->fetch_assoc()) {
        $trendLabels[] = 'Week ' . $row['week_number'];
        $trendData[] = $row['total_points'];
    }
} else {
    $trend = $conn->query("
        SELECT 
            CONCAT(YEAR(awarded_at), '-', LPAD(MONTH(awarded_at), 2, '0')) as month,
            COALESCE(SUM(points), 0) as total_points
        FROM point_transactions
        WHERE awarded_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY YEAR(awarded_at), MONTH(awarded_at)
        ORDER BY month ASC
    ");
    $trendLabels = [];
    $trendData = [];
    while($row = $trend->fetch_assoc()) {
        $trendLabels[] = date('M Y', strtotime($row['month'] . '-01'));
        $trendData[] = $row['total_points'];
    }
}

echo json_encode([
    'bonusMinus' => ['bonus' => $bonus, 'minus' => abs($minus)],
    'categoryLabels' => $catLabels,
    'categoryData' => $catData,
    'groupLabels' => $groupLabels,
    'groupData' => $groupData,
    'trendLabels' => $trendLabels,
    'trendData' => $trendData
]);
?>
