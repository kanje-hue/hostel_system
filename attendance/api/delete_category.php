<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID is required']);
    exit();
}

// Check if category has transactions
$check = $conn->query("SELECT id FROM point_transactions WHERE category_id = $id LIMIT 1");
if ($check->num_rows > 0) {
    echo json_encode(['success' => false, 'error' => 'Cannot delete: Category has existing transactions']);
    exit();
}

$conn->query("DELETE FROM point_categories WHERE id = $id");

echo json_encode(['success' => true]);
?>
