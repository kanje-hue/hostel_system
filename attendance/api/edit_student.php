<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

$id = $_POST['student_id'];
$first_name = $_POST['first_name'];
$last_name = $_POST['last_name'];
$group_id = $_POST['group_id'];
$class_id = $_POST['class_id'];

$stmt = $conn->prepare("UPDATE students SET first_name=?, last_name=?, group_id=?, class_id=? WHERE id=?");
$stmt->bind_param("ssiii", $first_name, $last_name, $group_id, $class_id, $id);
$stmt->execute();

echo json_encode(['success' => true]);
?>
