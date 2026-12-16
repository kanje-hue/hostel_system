<?php
// ============================================================
// LEADER GUARD — self-sufficient leader check
// ============================================================

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: /hostel_system/login.php');
    exit();
}

// Make sure $pdo is available
if (!isset($pdo)) {
    require_once __DIR__ . '/../../config/database.php';
}

// Define studentLeaderInfo() if it isn't already (attendance_boot normally defines it)
if (!function_exists('studentLeaderInfo')) {
    function studentLeaderInfo(PDO $pdo, int $user_id): ?array {
        try {
            $stmt = $pdo->prepare("
                SELECT gl.group_id, gl.leader_type, g.name AS group_name
                FROM att_students s
                JOIN att_group_leaders gl ON gl.student_id = s.id
                JOIN att_groups g          ON g.id = gl.group_id
                WHERE s.hostel_user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) {
            error_log('studentLeaderInfo: ' . $e->getMessage());
            return null;
        }
    }
}

$__leader = studentLeaderInfo($pdo, (int)$_SESSION['user_id']);
if (!$__leader) {
    header('Location: /hostel_system/student/dashboard.php');
    exit();
}

$LEADER_GROUP_ID   = (int)$__leader['group_id'];
$LEADER_GROUP_NAME = $__leader['group_name'];
$LEADER_TYPE       = $__leader['leader_type'];   // 'leader1' or 'leader2'
