<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$total = $conn->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];

$present = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'present'")->fetch_assoc()['count'];
$late = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE DATE(marked_at) = CURDATE() AND status = 'late'")->fetch_assoc()['count'];
$absent = $total - ($present + $late);

$total_present = $present + $late;
echo json_encode([
    'present' => $total > 0 ? round(($present / $total) * 100) : 0,
    'late' => $total > 0 ? round(($late / $total) * 100) : 0,
    'absent' => $total > 0 ? round(($absent / $total) * 100) : 0
]);
?>
