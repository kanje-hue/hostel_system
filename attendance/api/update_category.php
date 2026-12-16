<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['id'] ?? 0);
$name = trim($data['name'] ?? '');
$points = intval($data['points'] ?? 0);
$max_points = intval($data['max_points'] ?? 8);

if (!$id || empty($name) || $points == 0) {
    echo json_encode(['success' => false, 'error' => 'ID, name and points are required']);
    exit();
}

$stmt = $conn->prepare("UPDATE point_categories SET name = ?, default_points = ?, max_points = ? WHERE id = ?");
$stmt->bind_param("siii", $name, $points, $max_points, $id);
$stmt->execute();

echo json_encode(['success' => true]);
?>
