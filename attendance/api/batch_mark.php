<?php
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$type = $data['type'] ?? 'group';
$id = $data['id'] ?? 0;
$session_id = $data['session_id'] ?? 0;
$status = $data['status'] ?? 'present';
$group_id = $data['group_id'] ?? null;
$class_id = $data['class_id'] ?? null;

if (!$session_id) {
    echo json_encode(['success' => false, 'error' => 'Session ID required']);
    exit();
}

// Build WHERE clause based on filters
$where = "";
if ($group_id && $group_id != 'all') {
    $where = " AND s.group_id = " . intval($group_id);
}
if ($class_id && $class_id != 'all') {
    $where = " AND s.class_id = " . intval($class_id);
}

// Get students matching the criteria
$students = $conn->query("
    SELECT s.id 
    FROM students s
    WHERE 1=1 $where
");

$marked_count = 0;
while ($student = $students->fetch_assoc()) {
    $student_id = $student['id'];
    
    // Check if already marked
    $check = $conn->query("SELECT id FROM attendance_records WHERE student_id = $student_id AND session_id = $session_id");
    if ($check->num_rows > 0) {
        // Update existing
        $conn->query("UPDATE attendance_records SET status = '$status', marked_by = {$_SESSION['user_id']}, marked_at = NOW() WHERE student_id = $student_id AND session_id = $session_id");
    } else {
        // Insert new
        $conn->query("INSERT INTO attendance_records (student_id, session_id, status, marked_by) VALUES ($student_id, $session_id, '$status', {$_SESSION['user_id']})");
    }
    $marked_count++;
}

echo json_encode([
    'success' => true,
    'marked_count' => $marked_count,
    'group_id' => $group_id,
    'class_id' => $class_id,
    'status' => $status
]);
?>
