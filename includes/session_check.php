<?php
// ============================================
// SESSION CHECK - For Admin Dashboard
// ============================================

require_once __DIR__ . '/../config/database.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: ../login.php');
    exit();
}

// Check if user has required role
if (isset($required_role) && $_SESSION['role'] !== $required_role) {
    header('Location: ../login.php?error=unauthorized');
    exit();
}

// Get current user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch();

if (!$current_user) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// Update last activity
$_SESSION['last_activity'] = time();
?>
