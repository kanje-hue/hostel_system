<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/attendance_boot.php';

$groups = $conn->query("SELECT id, name FROM groups");
$result = [];
while ($group = $groups->fetch_assoc()) {
    $members = $conn->query("SELECT id, first_name, last_name, class_id, 
                              (SELECT name FROM classes WHERE id = class_id) as class_name 
                              FROM students WHERE group_id = {$group['id']} ORDER BY first_name");
    $memberList = [];
    while ($member = $members->fetch_assoc()) {
        $memberList[] = $member;
    }
    $result[] = [
        'id' => $group['id'],
        'name' => $group['name'],
        'members' => $memberList
    ];
}
echo json_encode($result);
?>
