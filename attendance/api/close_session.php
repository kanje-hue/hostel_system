<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

$data = json_decode(file_get_contents('php://input'), true);
$session_id = $data['session_id'] ?? 0;

if ($session_id && isset($_SESSION['user_id'])) {
    // Close the session
    $conn->query("UPDATE sessions SET is_active = 0 WHERE id = $session_id");
    // Remove from user's active session
    $conn->query("UPDATE users SET active_session_id = NULL WHERE id = {$_SESSION['user_id']}");
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
?>
