<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$active_sessions = $conn->query("SELECT COUNT(*) as count FROM sessions WHERE is_active = 1")->fetch_assoc()['count'];
$total_points = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions")->fetch_assoc()['total'];

echo json_encode([
    'active_sessions' => $active_sessions,
    'total_points' => $total_points
]);
?>
