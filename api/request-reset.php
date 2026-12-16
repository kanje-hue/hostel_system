<?php
// ============================================
// API: REQUEST PASSWORD RESET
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
$identifier = trim($input['identifier'] ?? '');
$method = $input['method'] ?? 'email';

if (!$identifier) {
    http_response_code(400);
    echo json_encode(['error' => 'Email or phone number is required']);
    exit;
}

try {
    if ($method === 'email') {
        $result = PasswordReset::requestResetByEmail($pdo, $identifier);
    } else {
        $result = PasswordReset::requestResetByPhone($pdo, $identifier);
    }
    
    if ($result['success']) {
        echo json_encode([
            'success' => true,
            'message' => $result['message'],
            'expires_in' => $result['expires_in'] ?? 15,
            'expires_at' => $result['expires_at'] ?? null
        ]);
    } else {
        http_response_code(400);
        echo json_encode(['error' => $result['message']]);
    }
    
} catch (Exception $e) {
    error_log("Request reset error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
