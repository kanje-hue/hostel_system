<?php
// Simple test page. Migrate URL: /hostel_system/attendance_test/test_bridge.php
require_once __DIR__ . '/../config/attendance_boot.php';

header('Content-Type: text/plain; charset=utf-8');
echo "════════ ATTENDANCE BRIDGE TEST ════════\n\n";

echo "Session user_id: " . ($_SESSION['user_id'] ?? 'NONE') . "\n";
echo "Session role:    " . ($_SESSION['role'] ?? 'NONE') . "\n";
echo "Current role:    " . attCurrentRole() . "\n";
echo "att() prefix:    " . att('students') . "\n\n";

// Test 1 — direct query via $conn
echo "── Test 1: \$conn->query('SELECT COUNT(*) FROM students') ──\n";
$r = $conn->query("SELECT COUNT(*) AS c FROM students");
$row = $r->fetch_assoc();
echo "Att students count: " . ($row['c'] ?? 'ERROR') . "  (expected 164)\n\n";

// Test 2 — hostel users table via $conn (should be rewritten to att_users)
echo "── Test 2: \$conn->query('SELECT COUNT(*) FROM users') ──\n";
$r = $conn->query("SELECT COUNT(*) AS c FROM users");
$row = $r->fetch_assoc();
echo "Att users count: " . ($row['c'] ?? 'ERROR') . "  (expected 3)\n\n";

// Test 3 — groups
echo "── Test 3: \$conn->query('SELECT id, name FROM groups') ──\n";
$r = $conn->query("SELECT id, name FROM groups");
while ($row = $r->fetch_assoc()) {
    echo "  Group: {$row['id']} → {$row['name']}\n";
}
echo "\n";

// Test 4 — hostel students table should NOT be touched
echo "── Test 4: direct \$pdo query on real hostel students ──\n";
$stmt = $pdo->query("SELECT COUNT(*) FROM students");
echo "Hostel students: " . $stmt->fetchColumn() . "  (should be 0 or whatever hostel had)\n\n";

// Test 5 — getCurrentAdmin
echo "── Test 5: getCurrentAdmin() ──\n";
$admin = getCurrentAdmin();
if ($admin) {
    echo "  id: {$admin['id']}, username: {$admin['username']}, role: {$admin['role']}\n";
} else {
    echo "  (no admin found — you are probably a student)\n";
}
echo "\n";

// Test 6 — studentLeaderInfo (only if student)
if (attCurrentRole() === 'student') {
    echo "── Test 6: studentLeaderInfo() ──\n";
    $info = studentLeaderInfo($pdo, (int)$_SESSION['user_id']);
    if ($info) {
        echo "  Is leader: YES — group '{$info['group_name']}' (role: {$info['leader_type']})\n";
    } else {
        echo "  Is leader: no (regular student)\n";
    }
}

echo "\n════════ END TEST ════════\n";
