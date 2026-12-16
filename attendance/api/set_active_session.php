<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

$data = json_decode(file_get_contents('php://input'), true);
$session_id = $data['session_id'] ?? null;

if (isset($_SESSION['user_id'])) {
    $stmt = $conn->prepare("UPDATE users SET active_session_id = ? WHERE id = ?");
    $stmt->bind_param("ii", $session_id, $_SESSION['user_id']);
    $stmt->execute();
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
?>
