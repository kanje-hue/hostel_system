<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$q = $_GET['q'] ?? '';
$session_id = $_GET['session_id'] ?? 0;

if (strlen($q) < 2) {
    echo json_encode([]);
    exit();
}

$sql = "SELECT s.id, s.first_name, s.last_name, g.name as group_name, c.name as class_name,
        (SELECT status FROM attendance_records WHERE student_id = s.id AND session_id = ?) as status
        FROM students s 
        JOIN groups g ON s.group_id = g.id 
        JOIN classes c ON s.class_id = c.id 
        WHERE CONCAT(s.first_name, ' ', s.last_name) LIKE ? 
        LIMIT 15";
$stmt = $conn->prepare($sql);
$search = "%$q%";
$stmt->bind_param("is", $session_id, $search);
$stmt->execute();
$result = $stmt->get_result();

$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
echo json_encode($students);
?>
