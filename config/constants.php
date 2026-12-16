<?php
// ============================================
// SYSTEM CONSTANTS
// ============================================

require_once __DIR__ . '/env_loader.php';

// Authentication Settings
define('MAX_LOGIN_ATTEMPTS', 3);
define('LOCKOUT_TIME', 300);
define('SESSION_TIMEOUT', 300);
define('OTP_LENGTH', 6);
define('OTP_EXPIRY_SECONDS', 900); // 15 minutes
define('TOKEN_EXPIRY_MINUTES', 15); // 15 minutes for email token

// Password Requirements
define('MIN_PASSWORD_LENGTH', 8);

// Staff ID Prefix
define('STAFF_ID_PREFIX', 'STF-');

// Student ID Prefix
define('STUDENT_ID_PREFIX', 'S-');

// Roles
define('ROLE_ADMIN', 'admin');
define('ROLE_MATRON', 'matron');
define('ROLE_PATRON', 'patron');
define('ROLE_STUDENT', 'student');

// Verification Types
define('VERIFY_EMAIL', 'EMAIL_VERIFICATION');
define('VERIFY_PHONE', 'PHONE_VERIFICATION');
define('VERIFY_RESET', 'PASSWORD_RESET');
?>
