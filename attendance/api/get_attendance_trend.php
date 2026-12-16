<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$range = $_GET['range'] ?? 'month';

if ($range == 'week') {
    $sql = "SELECT DATE(marked_at) as date, 
                   COUNT(*) as total,
                   SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
            FROM attendance_records 
            WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
            GROUP BY DATE(marked_at)
            ORDER BY date ASC";
} else {
    $sql = "SELECT 
               CONCAT(YEAR(marked_at), '-', LPAD(MONTH(marked_at), 2, '0')) as date,
               COUNT(*) as total,
               SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present
            FROM attendance_records 
            WHERE DATE(marked_at) >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY YEAR(marked_at), MONTH(marked_at)
            ORDER BY date ASC";
}

$result = $conn->query($sql);
$labels = [];
$rates = [];

if ($range == 'week') {
    while ($row = $result->fetch_assoc()) {
        $labels[] = date('D d', strtotime($row['date']));
        $rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
    }
} else {
    while ($row = $result->fetch_assoc()) {
        $parts = explode('-', $row['date']);
        $labels[] = date('M Y', mktime(0, 0, 0, $parts[1], 1, $parts[0]));
        $rates[] = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
    }
}

echo json_encode(['labels' => $labels, 'rates' => $rates]);
?>
