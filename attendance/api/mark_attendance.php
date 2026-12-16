<?php
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$student_id = $data['student_id'];
$session_id = $data['session_id'];
$status = $data['status'];

// Check if already marked
$check = $conn->query("SELECT status FROM attendance_records WHERE student_id = $student_id AND session_id = $session_id");
if ($check->num_rows > 0) {
    $existing = $check->fetch_assoc();
    echo json_encode(['success' => true, 'already_marked' => true, 'existing_status' => $existing['status']]);
    exit();
}

// Get student info
$student = $conn->query("SELECT s.group_id FROM students s WHERE s.id = $student_id")->fetch_assoc();
$group_id = $student['group_id'];

// Mark attendance
$sql = "INSERT INTO attendance_records (student_id, session_id, status, marked_by) VALUES (?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iisi", $student_id, $session_id, $status, $_SESSION['user_id']);
$stmt->execute();

// Check for perfect attendance after marking
$total_students = $conn->query("SELECT COUNT(*) as count FROM students WHERE group_id = $group_id")->fetch_assoc()['count'];
$marked_count = $conn->query("SELECT COUNT(*) as count FROM attendance_records WHERE session_id = $session_id AND student_id IN (SELECT id FROM students WHERE group_id = $group_id)")->fetch_assoc()['count'];

if ($marked_count == $total_students) {
    $absent_count = $conn->query("SELECT COUNT(*) as count FROM attendance_records a 
                                   JOIN students s ON a.student_id = s.id 
                                   WHERE a.session_id = $session_id AND s.group_id = $group_id AND a.status = 'absent'")->fetch_assoc()['count'];
    
    if ($absent_count == 0) {
        $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Perfect Attendance (Group)'")->fetch_assoc();
        if ($cat) {
            $points = 8;
            $conn->query("INSERT INTO point_transactions (group_id, category_id, points, reason, awarded_by, session_id, is_auto) 
                          VALUES ($group_id, {$cat['id']}, $points, 'Auto: Perfect attendance for session', {$_SESSION['user_id']}, $session_id, 1)");
            $conn->query("UPDATE group_points_summary SET 
                          total_points = total_points + $points, week_points = week_points + $points, 
                          month_points = month_points + $points, term_points = term_points + $points 
                          WHERE group_id = $group_id");
        }
    }
}

echo json_encode(['success' => true, 'already_marked' => false]);
?>
