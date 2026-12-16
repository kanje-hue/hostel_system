<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$id = $_GET['id'] ?? 0;
$result = $conn->query("SELECT * FROM students WHERE id = $id");
echo json_encode($result->fetch_assoc());
?>
