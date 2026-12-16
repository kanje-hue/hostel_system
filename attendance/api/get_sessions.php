<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$result = $conn->query("SELECT id, session_date, session_time, description, is_active FROM sessions ORDER BY created_at DESC LIMIT 10");
$sessions = [];
while ($row = $result->fetch_assoc()) {
    $sessions[] = $row;
}
echo json_encode($sessions);
?>
