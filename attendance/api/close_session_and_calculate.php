<?php

require_once __DIR__ . '/../../config/attendance_boot.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$session_id = $data['session_id'] ?? 0;

if (!$session_id) {
    echo json_encode(['success' => false, 'error' => 'Session ID required']);
    exit();
}

// Check if session exists and is active
$session_check = $conn->query("SELECT is_active, points_processed FROM sessions WHERE id = $session_id")->fetch_assoc();
if (!$session_check) {
    echo json_encode(['success' => false, 'error' => 'Session not found']);
    exit();
}
if ($session_check['is_active'] == 0) {
    echo json_encode(['success' => false, 'error' => 'Session already closed']);
    exit();
}
// Guard: if points were already calculated for this session, don't do it again
if (!empty($session_check['points_processed'])) {
    echo json_encode(['success' => false, 'error' => 'Points already calculated for this session']);
    exit();
}
// Marker so two concurrent requests can\'t both run: set flag immediately
$conn->query("UPDATE sessions SET points_processed = 1 WHERE id = $session_id");

// Get all groups
$groups = $conn->query("SELECT id, name FROM groups");
$group_performance = [];
$debug_info = [];

// Calculate attendance for each group
while ($group = $groups->fetch_assoc()) {
    $group_id = $group['id'];
    
    // Total students in group
    $total = $conn->query("SELECT COUNT(*) as count FROM students WHERE group_id = $group_id")->fetch_assoc()['count'];
    
    if ($total == 0) {
        continue;
    }
    
    // Present students (present or late count as present for attendance rate)
    $present = $conn->query("
        SELECT COUNT(*) as count 
        FROM attendance_records a
        JOIN students s ON a.student_id = s.id
        WHERE s.group_id = $group_id 
        AND a.session_id = $session_id 
        AND a.status IN ('present', 'late')
    ")->fetch_assoc()['count'];
    
    // Late comers count
    $late = $conn->query("
        SELECT COUNT(*) as count 
        FROM attendance_records a
        JOIN students s ON a.student_id = s.id
        WHERE s.group_id = $group_id 
        AND a.session_id = $session_id 
        AND a.status = 'late'
    ")->fetch_assoc()['count'];
    
    // Calculate attendance rate
    $rate = $total > 0 ? ($present / $total) * 100 : 0;
    
    $group_performance[] = [
        'group_id' => $group_id,
        'group_name' => $group['name'],
        'total' => $total,
        'present' => $present,
        'late' => $late,
        'rate' => round($rate, 2)
    ];
}

// If no groups with students, return error
if (empty($group_performance)) {
    echo json_encode(['success' => false, 'error' => 'No students found in any group']);
    exit();
}

// Sort by attendance rate (highest first)
$attendance_sorted = $group_performance;
usort($attendance_sorted, function($a, $b) {
    return $b['rate'] <=> $a['rate'];
});

// Sort by late comers (highest first)
$late_sorted = $group_performance;
usort($late_sorted, function($a, $b) {
    return $b['late'] <=> $a['late'];
});

// Determine bonus groups (best attendance)
$bonus_groups = [];
$best_rate = $attendance_sorted[0]['rate'] ?? 0;
foreach ($attendance_sorted as $gp) {
    if ($gp['rate'] == $best_rate && $best_rate > 0) {
        $bonus_groups[] = $gp;
    }
}

// Determine minus groups (worst attendance)
$minus_groups = [];
$worst_rate = $attendance_sorted[count($attendance_sorted) - 1]['rate'] ?? 0;
foreach ($attendance_sorted as $gp) {
    if ($gp['rate'] == $worst_rate && $worst_rate < 100) {
        $minus_groups[] = $gp;
    }
}

// Determine late minus groups (most late comers)
$late_minus_groups = [];
$most_late = $late_sorted[0]['late'] ?? 0;
if ($most_late > 0) {
    foreach ($late_sorted as $gp) {
        if ($gp['late'] == $most_late) {
            $late_minus_groups[] = $gp;
        }
    }
}

// Special case: All groups 100% attendance - bonus to all
if ($best_rate == 100 && $worst_rate == 100) {
    $bonus_groups = $group_performance;
    $minus_groups = [];
}

// Special case: All groups 0% attendance - minus to all
if ($best_rate == 0 && $worst_rate == 0) {
    $minus_groups = $group_performance;
    $bonus_groups = [];
}

$bonus_ids = array_column($bonus_groups, 'group_id');
$minus_ids = array_column($minus_groups, 'group_id');
$late_minus_ids = array_column($late_minus_groups, 'group_id');

// Clear existing performance records for this session
$conn->query("DELETE FROM attendance_performance_summary WHERE session_id = $session_id");
// Also purge prior auto-awarded point transactions for this session
$conn->query("DELETE FROM point_transactions WHERE session_id = $session_id AND is_auto = 1");

// STORE IN attendance_performance_summary
foreach ($group_performance as $gp) {
    $is_bonus = in_array($gp['group_id'], $bonus_ids);
    $is_minus = in_array($gp['group_id'], $minus_ids);
    $is_late_minus = in_array($gp['group_id'], $late_minus_ids);
    
    $rank = array_search($gp['group_id'], array_column($attendance_sorted, 'group_id')) + 1;
    
    $perf_type = 'none';
    $points = 0;
    $reason = 'Recorded';
    
    if ($is_bonus) {
        $perf_type = 'bonus';
        $points = 5;
        $reason = "Best attendance: " . round($gp['rate'], 1) . "%";
    } elseif ($is_minus && $gp['rate'] < 60) {
        $perf_type = 'minus';
        $points = -5;
        $reason = "Poor attendance: " . round($gp['rate'], 1) . "%";
    } elseif ($is_late_minus) {
        $perf_type = 'late_penalty';
        $points = -3;
        $reason = "Most late comers: {$gp['late']} late students";
    }
    
    // Insert into attendance_performance_summary
    $sql = "INSERT INTO attendance_performance_summary 
            (session_id, group_id, total_students, present_count, late_count, attendance_rate, rank_position, performance_type, points_awarded, reason)
            VALUES 
            ($session_id, {$gp['group_id']}, {$gp['total']}, {$gp['present']}, {$gp['late']}, {$gp['rate']}, $rank, '$perf_type', $points, '$reason')";
    
    $conn->query($sql);
    $debug_info[] = $sql;
}

// Award BONUS (+5) - Best Attendance - to point_transactions
foreach ($bonus_groups as $gp) {
    $reason = "Best attendance: " . round($gp['rate'], 1) . "%";
    
    // Check if category exists
    $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Perfect Attendance (Group)'")->fetch_assoc();
    if (!$cat) {
        $conn->query("INSERT INTO point_categories (name, type, default_points, max_points) VALUES ('Perfect Attendance (Group)', 'bonus', 5, 5)");
        $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Perfect Attendance (Group)'")->fetch_assoc();
    }
    
    // Add to point_transactions
    $conn->query("
        INSERT INTO point_transactions 
        (group_id, category_id, points, reason, awarded_by, session_id, is_auto, source_type, source_id)
        VALUES 
        ({$gp['group_id']}, {$cat['id']}, 5, '$reason', {$_SESSION['user_id']}, $session_id, 1, 'attendance_bonus', $session_id)
    ");
    
    // Update group points summary
    $conn->query("
        UPDATE group_points_summary SET 
        total_points = total_points + 5,
        week_points = week_points + 5,
        month_points = month_points + 5,
        term_points = term_points + 5
        WHERE group_id = {$gp['group_id']}
    ");
}

// Award MINUS (-5) - Worst Attendance
foreach ($minus_groups as $gp) {
    $reason = "Poor attendance: " . round($gp['rate'], 1) . "%";
    
    $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Poor Attendance'")->fetch_assoc();
    if (!$cat) {
        $conn->query("INSERT INTO point_categories (name, type, default_points, max_points) VALUES ('Poor Attendance', 'minus', 5, 5)");
        $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Poor Attendance'")->fetch_assoc();
    }
    
    $conn->query("
        INSERT INTO point_transactions 
        (group_id, category_id, points, reason, awarded_by, session_id, is_auto, source_type, source_id)
        VALUES 
        ({$gp['group_id']}, {$cat['id']}, -5, '$reason', {$_SESSION['user_id']}, $session_id, 1, 'attendance_minus', $session_id)
    ");
    
    $conn->query("
        UPDATE group_points_summary SET 
        total_points = total_points - 5,
        week_points = week_points - 5,
        month_points = month_points - 5,
        term_points = term_points - 5
        WHERE group_id = {$gp['group_id']}
    ");
}

// Award LATE PENALTY (-3) - Most Late Comers
foreach ($late_minus_groups as $gp) {
    // Skip if already got minus
    if (in_array($gp['group_id'], $minus_ids)) {
        continue;
    }
    
    $reason = "Most late comers: {$gp['late']} late students";
    
    $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Late Coming (Group)'")->fetch_assoc();
    if (!$cat) {
        $conn->query("INSERT INTO point_categories (name, type, default_points, max_points) VALUES ('Late Coming (Group)', 'minus', 3, 3)");
        $cat = $conn->query("SELECT id FROM point_categories WHERE name = 'Late Coming (Group)'")->fetch_assoc();
    }
    
    $conn->query("
        INSERT INTO point_transactions 
        (group_id, category_id, points, reason, awarded_by, session_id, is_auto, source_type, source_id)
        VALUES 
        ({$gp['group_id']}, {$cat['id']}, -3, '$reason', {$_SESSION['user_id']}, $session_id, 1, 'attendance_minus', $session_id)
    ");
    
    $conn->query("
        UPDATE group_points_summary SET 
        total_points = total_points - 3,
        week_points = week_points - 3,
        month_points = month_points - 3,
        term_points = term_points - 3
        WHERE group_id = {$gp['group_id']}
    ");
}

// Close the session
$conn->query("UPDATE sessions SET is_active = 0 WHERE id = $session_id");
$conn->query("UPDATE users SET active_session_id = NULL WHERE id = {$_SESSION['user_id']}");

// ─── Per-student reconciliation (unexcused absences, late streaks) ───
// Runs inline; idempotent because sessions.points_processed is set to 1 later.
@include __DIR__ . '/cron/Process_session_points.php';


// Return summary
$summary = [
    'success' => true,
    'session_id' => $session_id,
    'bonus_groups' => array_column($bonus_groups, 'group_name'),
    'minus_groups' => array_column($minus_groups, 'group_name'),
    'late_minus_groups' => array_column($late_minus_groups, 'group_name'),
    'performance' => $group_performance,
    'debug' => $debug_info
];

echo json_encode($summary);
?>
