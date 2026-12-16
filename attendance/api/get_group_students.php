<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$group_id = $_GET['group_id'] ?? 0;
$result = $conn->query("SELECT id, first_name, last_name FROM students WHERE group_id = $group_id");
$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
echo json_encode($students);
?>
