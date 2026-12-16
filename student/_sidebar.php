<?php
$current_page = basename($_SERVER['PHP_SELF']);
if (!isset($student) && isset($pdo)) {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch() ?: [];
}
include __DIR__ . '/../includes/app_sidebar.php';
