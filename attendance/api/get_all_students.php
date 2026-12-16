<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$result = $conn->query("SELECT s.id, s.first_name, s.last_name, g.name as group_name 
                        FROM students s JOIN groups g ON s.group_id = g.id ORDER BY g.name, s.first_name");
$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
echo json_encode($students);
?>
