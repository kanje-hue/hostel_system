<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

$group_id = $_POST['group_id'];
$student_id = $_POST['student_id'];
$leader_type = $_POST['leader_type'];

$stmt = $conn->prepare("INSERT INTO group_leaders (group_id, student_id, leader_type) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE student_id = ?");
$stmt->bind_param("iisi", $group_id, $student_id, $leader_type, $student_id);
$stmt->execute();

echo json_encode(['success' => true]);
?>
