<?php
// ============================================
// SECURITY FUNCTIONS
// ============================================

require_once __DIR__ . '/../config/constants.php';

class Security {
    
    // ============================================
    // CSRF PROTECTION
    // ============================================
    
    public static function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    public static function validateCSRFToken($token) {
        if (!isset($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
    
    // ============================================
    // TOKEN & OTP GENERATION
    // ============================================
    
    /**
     * Generate Secure Token (for email verification links)
     */
    public static function generateSecureToken($length = 32) {
        return bin2hex(random_bytes($length));
    }
    
    /**
     * Generate OTP (6-digit)
     */
    public static function generateOTP($length = 6) {
        $otp = '';
        for ($i = 0; $i < $length; $i++) {
            $otp .= random_int(0, 9);
        }
        return $otp;
    }
    
    // ============================================
    // PASSWORD HASHING
    // ============================================
    
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    // ============================================
    // VALIDATION
    // ============================================
    
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    public static function validatePhone($phone) {
        return preg_match('/^\+?[0-9]{7,15}$/', $phone);
    }
    
    public static function validatePasswordStrength($password) {
        $errors = [];
        
        if (strlen($password) < MIN_PASSWORD_LENGTH) {
            $errors[] = "Password must be at least " . MIN_PASSWORD_LENGTH . " characters long";
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter";
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = "Password must contain at least one special character";
        }
        
        return $errors;
    }
    
    // ============================================
    // INPUT SANITIZATION
    // ============================================
    
    public static function sanitize($input, $type = 'string') {
        $input = trim($input);
        
        switch ($type) {
            case 'email':
                return filter_var($input, FILTER_SANITIZE_EMAIL);
            case 'int':
                return filter_var($input, FILTER_VALIDATE_INT) ? (int)$input : 0;
            case 'phone':
                return preg_replace('/[^0-9+\-\s()]/', '', $input);
            default:
                return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
        }
    }
    
    // ============================================
    // CLIENT INFO
    // ============================================
    
    public static function getClientIP() {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
    
    // ============================================
    // JWT (Optional - for future use)
    // ============================================
    
    public static function generateJWT($payload, $secret = JWT_SECRET, $expiryHours = JWT_EXPIRY_HOURS) {
        $header = base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload['exp'] = time() + ($expiryHours * 3600);
        $payload['nonce'] = self::generateSecureToken(16);
        
        $payloadEncoded = base64_encode(json_encode($payload));
        $signature = base64_encode(hash_hmac('sha256', "$header.$payloadEncoded", $secret, true));
        
        return "$header.$payloadEncoded.$signature";
    }
    
    public static function verifyJWT($token, $secret = JWT_SECRET) {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return false;
        
        list($header, $payloadEncoded, $signature) = $parts;
        $expectedSignature = base64_encode(
            hash_hmac('sha256', "$header.$payloadEncoded", $secret, true)
        );
        
        if ($signature !== $expectedSignature) return false;
        
        $payload = json_decode(base64_decode($payloadEncoded), true);
        if (!$payload || !isset($payload['exp']) || $payload['exp'] < time()) {
            return false;
        }
        
        return $payload;
    }
}
?>
