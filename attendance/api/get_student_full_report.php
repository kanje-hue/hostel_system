<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$student_id = $_GET['id'] ?? 0;
if (!$student_id) {
    echo json_encode(['error' => 'No student ID provided']);
    exit();
}

// Get student info
$student = $conn->query("
    SELECT s.id, s.first_name, s.last_name, g.name as group_name, c.name as class_name
    FROM students s
    JOIN groups g ON s.group_id = g.id
    JOIN classes c ON s.class_id = c.id
    WHERE s.id = $student_id
")->fetch_assoc();

if (!$student) {
    echo json_encode(['error' => 'Student not found']);
    exit();
}

// Get attendance summary
$summary = $conn->query("
    SELECT 
        COUNT(DISTINCT sess.id) as total_sessions,
        COUNT(DISTINCT CASE WHEN a.status IN ('present', 'late') THEN a.session_id END) as present_days,
        COUNT(DISTINCT CASE WHEN a.status = 'late' THEN a.session_id END) as late_days,
        COUNT(DISTINCT CASE WHEN a.status = 'absent' THEN a.session_id END) as absent_days,
        COUNT(DISTINCT CASE WHEN a.status = 'excused' THEN a.session_id END) as excused_days
    FROM students s
    LEFT JOIN attendance_records a ON s.id = a.student_id
    LEFT JOIN sessions sess ON a.session_id = sess.id
    WHERE s.id = $student_id
")->fetch_assoc();

$total = $summary['total_sessions'] ?: 0;
$present = $summary['present_days'] ?: 0;
$summary['attendance_rate'] = $total > 0 ? round(($present / $total) * 100) : 0;

// Get individual sessions
$sessions = $conn->query("
    SELECT sess.session_date, sess.session_time, a.status
    FROM attendance_records a
    JOIN sessions sess ON a.session_id = sess.id
    WHERE a.student_id = $student_id
    ORDER BY sess.session_date DESC, sess.session_time DESC
");

$session_list = [];
while ($row = $sessions->fetch_assoc()) {
    $session_list[] = $row;
}
$summary['sessions'] = $session_list;

echo json_encode(array_merge($student, $summary));
?>
