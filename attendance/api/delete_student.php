<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

$data = json_decode(file_get_contents('php://input'), true);
$id = $data['id'];

$conn->query("DELETE FROM students WHERE id = $id");

echo json_encode(['success' => true]);
?>
