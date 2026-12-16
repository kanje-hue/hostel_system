<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$classes = [1 => 'NTA4', 2 => 'NTA5', 3 => 'NTA6'];
$result = [];

foreach ($classes as $id => $name) {
    $total = $conn->query("SELECT COUNT(*) as count FROM students WHERE class_id = $id")->fetch_assoc()['count'];
    $present = $conn->query("
        SELECT COUNT(*) as count FROM attendance_records a 
        JOIN students s ON a.student_id = s.id 
        WHERE s.class_id = $id AND DATE(a.marked_at) = CURDATE() AND a.status IN ('present', 'late')
    ")->fetch_assoc()['count'];
    $result['nta' . $id] = $total > 0 ? round(($present / $total) * 100) : 0;
}

echo json_encode($result);
?>
