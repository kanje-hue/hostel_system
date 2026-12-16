<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$name = trim($data['name'] ?? '');
$type = $data['type'] ?? '';
$points = intval($data['points'] ?? 0);
$max_points = intval($data['max_points'] ?? 8);

if (empty($name) || empty($type) || $points == 0) {
    echo json_encode(['success' => false, 'error' => 'Name, type and points are required']);
    exit();
}

// Check if category already exists
$check = $conn->query("SELECT id FROM point_categories WHERE name = '$name' AND type = '$type'");
if ($check->num_rows > 0) {
    echo json_encode(['success' => false, 'error' => 'Category already exists']);
    exit();
}

$stmt = $conn->prepare("INSERT INTO point_categories (name, type, default_points, max_points) VALUES (?, ?, ?, ?)");
$stmt->bind_param("ssii", $name, $type, $points, $max_points);
$stmt->execute();

echo json_encode(['success' => true, 'id' => $conn->insert_id]);
?>
