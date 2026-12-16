<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$result = $conn->query("SELECT id, name, type, default_points, max_points, category_type FROM point_categories WHERE is_active = 1 ORDER BY type, name");
$categories = [];
while ($row = $result->fetch_assoc()) {
    $categories[] = $row;
}
echo json_encode($categories);
?>
