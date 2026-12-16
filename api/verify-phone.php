<?php
// ============================================
// API: Verify Phone OTP
// ============================================
require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_functions.php';

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$phone = preg_replace('/[^0-9+]/', '', $input['phone'] ?? '');
$otp   = preg_replace('/[^0-9]/', '', $input['otp'] ?? '');

if (!$phone || !$otp || strlen($otp) !== 6) {
    http_response_code(400);
    echo json_encode(['error' => 'Phone and 6-digit OTP are required']);
    exit;
}

try {
    $result = Auth::verifyPhone($pdo, $phone, $otp);
    if ($result['success']) {
        $_SESSION['is_phone_verified'] = true;
        echo json_encode(['success' => true, 'message' => 'Phone verified successfully', 'user_id' => $result['user_id']]);
    } else {
        http_response_code(400);
        echo json_encode(['error' => $result['message']]);
    }
} catch (Exception $e) {
    error_log("Verify phone error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
