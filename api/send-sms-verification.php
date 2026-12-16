<?php
// ============================================
// API: Send SMS OTP — student verification
// Uses HOSTELMS_STUDENT_SESS
// ============================================
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_functions.php';
require_once __DIR__ . '/../includes/sms_service.php';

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
    $stmt = $pdo->prepare("SELECT id, phone, is_phone_verified FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['error' => 'User not found']);
        exit;
    }
    if ($user['is_phone_verified']) {
        http_response_code(400);
        echo json_encode(['error' => 'Phone already verified']);
        exit;
    }
    if (!$user['phone']) {
        http_response_code(400);
        echo json_encode(['error' => 'No phone number on file']);
        exit;
    }

    $otp = Auth::createOTP($pdo, $user_id, $user['phone']);
    $expiry_seconds = defined('OTP_EXPIRY_SECONDS') ? OTP_EXPIRY_SECONDS : 900;
    $expires_at = date('Y-m-d H:i:s', time() + $expiry_seconds);

    $sent = SMSService::sendOTP($user['phone'], $otp, $expires_at);

    if (!$sent) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to send SMS. Check balance and try again.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Verification code sent to your phone.',
        'expires_in' => (int)($expiry_seconds / 60),
        'expires_at' => $expires_at
    ]);
} catch (Exception $e) {
    error_log("SMS verification error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
}
