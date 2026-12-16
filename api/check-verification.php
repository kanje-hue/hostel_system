<?php
// ============================================
// API: Check current user's verification status
// ============================================
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$stmt = $pdo->prepare("SELECT is_email_verified, is_phone_verified, verification_status FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'User not found']);
    exit;
}

echo json_encode([
    'email_verified' => (int)$user['is_email_verified'] === 1,
    'phone_verified' => (int)$user['is_phone_verified'] === 1,
    'status'         => $user['verification_status']
]);
