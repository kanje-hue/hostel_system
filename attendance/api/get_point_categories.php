<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$type = $_GET['type'] ?? 'all';
$sql = "SELECT id, name, type, default_points, max_points FROM point_categories WHERE is_active = 1";
if ($type != 'all') {
    $sql .= " AND type = '$type'";
}
$sql .= " ORDER BY type, name";
$result = $conn->query($sql);
$categories = [];
while ($row = $result->fetch_assoc()) {
    $categories[] = $row;
}
echo json_encode($categories);
?>
