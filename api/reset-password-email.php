<?php
// ============================================
// API: RESET PASSWORD WITH EMAIL TOKEN
// ============================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/password_reset.php';
require_once __DIR__ . '/../includes/security.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$token = $input['token'] ?? '';
$newPassword = $input['new_password'] ?? '';

if (!$token || !$newPassword) {
    http_response_code(400);
    echo json_encode(['error' => 'Token and new password are required']);
    exit;
}

if (strlen($newPassword) < 8) {
    http_response_code(400);
    echo json_encode(['error' => 'Password must be at least 8 characters']);
    exit;
}

try {
    $result = PasswordReset::resetPasswordWithToken($pdo, $token, $newPassword);
    
    if ($result['success']) {
        echo json_encode([
            'success' => true,
            'message' => $result['message']
        ]);
    } else {
        http_response_code(400);
        echo json_encode(['error' => $result['message']]);
    }
    
} catch (Exception $e) {
    error_log("Reset password (email) error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
