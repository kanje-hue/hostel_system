<?php
require_once 'config/database.php';

echo "<h1>Uploaded Students</h1>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Full Name</th><th>Student ID</th><th>Auth Identifier</th><th>Claimed</th></tr>";

$stmt = $pdo->query("SELECT * FROM uploaded_students ORDER BY id");
while ($row = $stmt->fetch()) {
    echo "<tr>";
    echo "<td>" . $row['id'] . "</td>";
    echo "<td>" . htmlspecialchars($row['full_name']) . "</td>";
    echo "<td>" . $row['student_id'] . "</td>";
    echo "<td>" . $row['auth_identifier'] . "</td>";
    echo "<td>" . ($row['is_claimed'] ? '✅ Claimed' : '❌ Available') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Count
$total = $pdo->query("SELECT COUNT(*) FROM uploaded_students")->fetchColumn();
$claimed = $pdo->query("SELECT COUNT(*) FROM uploaded_students WHERE is_claimed = 1")->fetchColumn();
$available = $pdo->query("SELECT COUNT(*) FROM uploaded_students WHERE is_claimed = 0")->fetchColumn();

echo "<p>Total: $total | Claimed: $claimed | Available: $available</p>";
echo '<p><a href="login.php">Back to Login</a></p>';
?>
