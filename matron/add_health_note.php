<?php
// ============================================
// AJAX POST — add health note
// Matron only. Returns JSON. No redirect.
// ============================================

require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_MATRON_SESS');
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'matron') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$student_id = $_POST['student_id'] ?? 0;
$note = $_POST['note'] ?? '';
$followup = $_POST['followup'] ?? null;

if(empty($note)) {
    echo json_encode(['success' => false, 'error' => 'Note cannot be empty']);
    exit();
}

// Insert note into health_records or create a notes table
$stmt = $pdo->prepare("
    INSERT INTO health_records (student_id, notes, last_checkup) 
    VALUES (?, ?, CURDATE())
    ON DUPLICATE KEY UPDATE notes = CONCAT(notes, '\n---\n', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i'), ': ', ?)
");
$result = $stmt->execute([$student_id, $note, $note]);

if($result) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
?>
