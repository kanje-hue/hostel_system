<?php
require_once '../config/database.php';
session_start();

header('Content-Type: application/json');

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'matron') {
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