<?php
// ============================================
// ENVIRONMENT LOADER
// Reads .env file and defines constants
// ============================================

function loadEnv($path) {
    if (!file_exists($path)) {
        error_log("Warning: .env file not found at $path");
        return false;
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    
    foreach ($lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        
        // Remove quotes if present
        $value = trim($value, '"\'');
        
        // Set as environment variable
        if (!isset($_ENV[$key])) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
    
    return true;
}

// Load .env from project root
$envPath = dirname(__DIR__) . '/.env';
loadEnv($envPath);

// ============================================
// DEFINE CONSTANTS FROM ENV
// ============================================

// Database
define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'hostel_system');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');

// Email
define('SMTP_HOST', $_ENV['SMTP_HOST'] ?? '');
define('SMTP_PORT', (int)($_ENV['SMTP_PORT'] ?? 587));
define('SMTP_SECURE', $_ENV['SMTP_SECURE'] ?? 'tls');
define('SMTP_USERNAME', $_ENV['SMTP_USERNAME'] ?? '');
define('SMTP_PASSWORD', $_ENV['SMTP_PASSWORD'] ?? '');
define('SMTP_FROM_EMAIL', $_ENV['SMTP_FROM_EMAIL'] ?? '');
define('SMTP_FROM_NAME', $_ENV['SMTP_FROM_NAME'] ?? 'Hostel System');

// SMS - Mambo
define('SMS_PROVIDER', $_ENV['SMS_PROVIDER'] ?? 'mambo');
define('MAMBO_API_TOKEN', $_ENV['MAMBO_API_TOKEN'] ?? '');
define('MAMBO_BASE_URL', $_ENV['MAMBO_BASE_URL'] ?? '');
define('MAMBO_SENDER_ID', $_ENV['MAMBO_SENDER_ID'] ?? '');

// Security
define('JWT_SECRET', $_ENV['JWT_SECRET'] ?? 'default-secret');
define('JWT_EXPIRY_HOURS', (float)($_ENV['JWT_EXPIRY_HOURS'] ?? 0.25));

// App
define('APP_NAME', $_ENV['APP_NAME'] ?? 'Hostel System');
define('APP_URL', $_ENV['APP_URL'] ?? 'http://localhost/hostel_system');
define('APP_ENV', $_ENV['APP_ENV'] ?? 'development');
define('TIMEZONE', $_ENV['TIMEZONE'] ?? 'Africa/Dar_es_Salaam');

// Rate Limits
define('SMS_TTL_SECONDS', (int)($_ENV['SMS_TTL_SECONDS'] ?? 300));
define('MAX_SMS_ATTEMPTS', (int)($_ENV['MAX_SMS_ATTEMPTS'] ?? 5));
define('SMS_LOCKOUT_MINUTES', (int)($_ENV['SMS_LOCKOUT_MINUTES'] ?? 15));
define('MAX_EMAIL_REQUESTS_PER_HOUR', (int)($_ENV['MAX_EMAIL_REQUESTS_PER_HOUR'] ?? 3));
define('MAX_SMS_REQUESTS_PER_HOUR', (int)($_ENV['MAX_SMS_REQUESTS_PER_HOUR'] ?? 3));
define('MAX_OTP_ATTEMPTS_PER_15MIN', (int)($_ENV['MAX_OTP_ATTEMPTS_PER_15MIN'] ?? 5));

// Set timezone
date_default_timezone_set(TIMEZONE);
?>
