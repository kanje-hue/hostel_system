<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$groups = $conn->query("SELECT id, name FROM groups");
$result = [];
while ($group = $groups->fetch_assoc()) {
    // Get leaders
    $leaders = $conn->query("SELECT s.first_name, s.last_name, gl.leader_type FROM group_leaders gl JOIN students s ON gl.student_id = s.id WHERE gl.group_id = {$group['id']}");
    $leader1 = null;
    $leader2 = null;
    while ($leader = $leaders->fetch_assoc()) {
        if ($leader['leader_type'] == 'leader1') $leader1 = $leader['first_name'] . ' ' . $leader['last_name'];
        if ($leader['leader_type'] == 'leader2') $leader2 = $leader['first_name'] . ' ' . $leader['last_name'];
    }
    
    // Get ALL members (removed LIMIT 10)
    $members = $conn->query("SELECT s.id, s.first_name, s.last_name, c.name as class_name FROM students s JOIN classes c ON s.class_id = c.id WHERE s.group_id = {$group['id']} ORDER BY s.first_name");
    $memberList = [];
    while ($member = $members->fetch_assoc()) {
        $memberList[] = $member;
    }
    
    $result[] = [
        'id' => $group['id'],
        'name' => $group['name'],
        'leader1' => $leader1,
        'leader2' => $leader2,
        'members' => $memberList
    ];
}
echo json_encode($result);
?>
