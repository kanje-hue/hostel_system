<?php
require_once __DIR__ . '/../../config/attendance_boot.php';
header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

// Search only students who have a group assigned
$stmt = $pdo->prepare("
    SELECT s.id, s.first_name, s.last_name, g.name as group_name, c.name as class_name
    FROM att_students s
    JOIN att_groups g ON s.group_id = g.id
    LEFT JOIN att_classes c ON s.class_id = c.id
    WHERE s.group_id IS NOT NULL 
      AND (s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?)
    ORDER BY s.first_name ASC
    LIMIT 10
");
$like = "%$q%";
$stmt->execute([$like, $like, $like]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($students);
