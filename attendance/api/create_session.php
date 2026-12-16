<?php
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/attendance_boot.php';

$data = json_decode(file_get_contents('php://input'), true);
$date = $data['date'];
$time = $data['time'];
$description = $data['description'] ?? '';

// Session expires after 3 hours
$expires_at = date('Y-m-d H:i:s', strtotime("$date $time + 3 hours"));

$sql = "INSERT INTO sessions (session_date, session_time, description, created_by, expires_at) VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("sssis", $date, $time, $description, $_SESSION['user_id'], $expires_at);
$stmt->execute();
$session_id = $conn->insert_id;

// Automatically set as active session for this user
if ($session_id) {
    $conn->query("UPDATE users SET active_session_id = $session_id WHERE id = {$_SESSION['user_id']}");
}

echo json_encode(['success' => true, 'id' => $session_id]);
?>
