<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    die(json_encode(['success' => false]));
}

$first_name = $_POST['first_name'];
$last_name = $_POST['last_name'];
$group_id = $_POST['group_id'];
$class_id = $_POST['class_id'];

$stmt = $conn->prepare("INSERT INTO students (first_name, last_name, group_id, class_id) VALUES (?, ?, ?, ?)");
$stmt->bind_param("ssii", $first_name, $last_name, $group_id, $class_id);
$stmt->execute();

echo json_encode(['success' => true]);
?>
