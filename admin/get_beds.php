<?php
require_once '../../config/database.php';
header('Content-Type: application/json');

$room_id = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;

$stmt = $pdo->prepare("SELECT id, bed_number, bed_type FROM beds WHERE room_id = ? AND status = 'available' ORDER BY bed_number");
$stmt->execute([$room_id]);
$beds = $stmt->fetchAll();

echo json_encode($beds);
?>