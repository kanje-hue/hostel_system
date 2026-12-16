<?php
// ============================================
// API: Send Email Verification Link
// ============================================
require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_functions.php';
require_once __DIR__ . '/../includes/email_service.php';

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    session_start();
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$user_id = $_SESSION['user_id'] ?? $input['user_id'] ?? 0;

if (!$user_id) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, email, username, is_email_verified FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['error' => 'User not found']);
        exit;
    }
    if ($user['is_email_verified']) {
        http_response_code(400);
        echo json_encode(['error' => 'Email already verified']);
        exit;
    }

    $token = Auth::createVerificationToken($pdo, $user_id, 'EMAIL_VERIFICATION');

    $stmt = $pdo->prepare("SELECT full_name FROM students WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $student = $stmt->fetch();
    $name = $student['full_name'] ?? $user['username'];

    $ok = EmailService::sendVerificationEmail($user['email'], $name, $token);
    if (!$ok) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to send email']);
        exit;
    }

    echo json_encode(['success' => true, 'message' => 'Verification email sent. Check your inbox.']);
} catch (Exception $e) {
    error_log("Send email verification error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
