<?php
// ============================================
// AJAX — get available beds for a room
// Admin only. Returns JSON.
// ============================================

require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_ADMIN_SESS');
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$room_id = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;

$stmt = $pdo->prepare("SELECT id, bed_number, bed_type FROM beds WHERE room_id = ? AND status = 'available' ORDER BY bed_number");
$stmt->execute([$room_id]);
$beds = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($beds);
