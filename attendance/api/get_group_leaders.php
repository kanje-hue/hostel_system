<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$group_id = $_GET['group_id'] ?? 0;
$result = $conn->query("
    SELECT s.first_name, s.last_name, gl.leader_type 
    FROM group_leaders gl 
    JOIN students s ON gl.student_id = s.id 
    WHERE gl.group_id = $group_id
");
$leaders = ['leader1' => null, 'leader2' => null];
while ($row = $result->fetch_assoc()) {
    $leaders[$row['leader_type']] = $row['first_name'] . ' ' . $row['last_name'];
}
echo json_encode($leaders);
?>
