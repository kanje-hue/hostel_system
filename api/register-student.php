<?php
// ============================================
// API: REGISTER STUDENT (called from auth/register.php)
// ============================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_functions.php';
require_once __DIR__ . '/../includes/email_service.php';
require_once __DIR__ . '/../includes/sms_service.php';
require_once __DIR__ . '/../includes/security.php';

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

// Validate required fields
$auth_identifier = trim($input['auth_identifier'] ?? '');
$email = filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL);
$phone = preg_replace('/[^0-9+]/', '', $input['phone'] ?? '');
$password = $input['password'] ?? '';
$guardian_name = trim($input['guardian_name'] ?? '');
$guardian_phone = preg_replace('/[^0-9+]/', '', $input['guardian_phone'] ?? '');

if (!$auth_identifier || !$email || !$phone || !$password) {
    http_response_code(400);
    echo json_encode(['error' => 'All required fields must be filled']);
    exit;
}

// Validate password strength
$password_errors = Security::validatePasswordStrength($password);
if (!empty($password_errors)) {
    http_response_code(400);
    echo json_encode(['error' => implode('. ', $password_errors)]);
    exit;
}

try {
    // Register student
    $result = Auth::registerStudent($pdo, [
        'auth_identifier' => $auth_identifier,
        'email' => $email,
        'phone' => $phone,
        'password' => $password,
        'guardian_name' => $guardian_name,
        'guardian_phone' => $guardian_phone
    ]);
    
    if (!$result['success']) {
        http_response_code(400);
        echo json_encode(['error' => $result['message']]);
        exit;
    }
    
    $user_id = $result['user_id'];
    $full_name = $result['full_name'];
    
    // ========================================
    // SEND EMAIL VERIFICATION
    // ========================================
    $email_token = Auth::createVerificationToken($pdo, $user_id, 'EMAIL_VERIFICATION');
    $emailSent = EmailService::sendVerificationEmail($email, $full_name, $email_token);
    
    // ========================================
    // SEND SMS OTP
    // ========================================
    $otp = Auth::createOTP($pdo, $user_id, $phone);
    $expires_at = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);
    $smsSent = SMSService::sendOTP($phone, $otp, $expires_at);
    
    // Set session for auto-login
    $_SESSION['user_id'] = $user_id;
    $_SESSION['role'] = 'student';
    $_SESSION['user_type'] = 'student';
    $_SESSION['full_name'] = $full_name;
    $_SESSION['login_time'] = time();
    
    echo json_encode([
        'success' => true,
        'message' => 'Account created! Please verify your email and phone.',
        'user_id' => $user_id,
        'redirect' => APP_URL . '/verify-student.php',
        'verification_sent' => [
            'email' => $emailSent,
            'sms' => $smsSent
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Register student error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Registration failed: ' . $e->getMessage()]);
}
