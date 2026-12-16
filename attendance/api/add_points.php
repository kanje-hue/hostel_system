<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

$recipient_type = $data['recipient_type'] ?? '';
$student_id = $data['student_id'] ?? null;
$group_id = $data['group_id'] ?? null;
$category_id = $data['category_id'] ?? 0;
$points = $data['points'] ?? null;
$reason = $data['reason'] ?? '';

// Validate
if (!$recipient_type) {
    echo json_encode(['success' => false, 'error' => 'Recipient type is required']);
    exit();
}

if ($recipient_type == 'student' && !$student_id) {
    echo json_encode(['success' => false, 'error' => 'Student is required']);
    exit();
}

if ($recipient_type == 'group' && !$group_id) {
    echo json_encode(['success' => false, 'error' => 'Group is required']);
    exit();
}

if (!$category_id) {
    echo json_encode(['success' => false, 'error' => 'Category is required']);
    exit();
}

// Get category info
$cat = $conn->query("SELECT type, default_points, max_points FROM point_categories WHERE id = $category_id")->fetch_assoc();
if (!$cat) {
    echo json_encode(['success' => false, 'error' => 'Category not found']);
    exit();
}

// Determine points
if ($points === null || $points === '') {
    $points = $cat['default_points'];
} else {
    $points = intval($points);
    // Apply max limit
    $max_points = intval($cat['max_points'] ?? 8);
    if (abs($points) > $max_points) {
        $points = $cat['type'] == 'bonus' ? $max_points : -$max_points;
    }
}

// Ensure correct sign
if ($cat['type'] == 'minus' && $points > 0) {
    $points = -$points;
}
if ($cat['type'] == 'bonus' && $points < 0) {
    $points = abs($points);
}

// Get group_id if student is selected
if ($recipient_type == 'student' && $student_id) {
    $student = $conn->query("SELECT group_id FROM students WHERE id = $student_id")->fetch_assoc();
    $group_id = $student ? $student['group_id'] : null;
}

// Insert transaction
$sql = "INSERT INTO point_transactions (student_id, group_id, category_id, points, reason, awarded_by, is_auto, source_type) 
        VALUES (?, ?, ?, ?, ?, ?, 0, 'manual')";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iiiisi", $student_id, $group_id, $category_id, $points, $reason, $_SESSION['user_id']);
$stmt->execute();

// NOTE: The math is now handled by Database Triggers. 
// Do not manually UPDATE the summary tables here, or it will double-count.


// Update group points summary to stay in sync
if ($group_id) {
    $conn->query("UPDATE att_group_points_summary SET 
                  total_points = (SELECT COALESCE(SUM(points), 0) FROM att_point_transactions WHERE group_id = $group_id),
                  week_points = (SELECT COALESCE(SUM(points), 0) FROM att_point_transactions WHERE group_id = $group_id AND awarded_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)),
                  month_points = (SELECT COALESCE(SUM(points), 0) FROM att_point_transactions WHERE group_id = $group_id AND awarded_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)),
                  term_points = (SELECT COALESCE(SUM(points), 0) FROM att_point_transactions WHERE group_id = $group_id)
                  WHERE group_id = $group_id");
}

echo json_encode(['success' => true, 'points' => $points]);
?>
