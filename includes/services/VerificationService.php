<?php
// ============================================
// VERIFICATION SERVICE
// ============================================

require_once __DIR__ . '/../security.php';
require_once __DIR__ . '/../services/EmailService.php';
require_once __DIR__ . '/../services/SMSService.php';

class VerificationService {
    
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    // ============================================
    // CREATE VERIFICATION TOKEN
    // ============================================
    
    public function createToken($userId, $type, $expiryMinutes = 15) {
        $token = Security::generateSecureToken();
        $expires_at = date('Y-m-d H:i:s', time() + ($expiryMinutes * 60));
        
        // Delete old tokens
        $stmt = $this->pdo->prepare("
            DELETE FROM verification_tokens 
            WHERE user_id = ? AND type = ? AND is_used = 0
        ");
        $stmt->execute([$userId, $type]);
        
        // Create new token
        $stmt = $this->pdo->prepare("
            INSERT INTO verification_tokens (user_id, token, type, expires_at)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $token, $type, $expires_at]);
        
        return $token;
    }
    
    // ============================================
    // VERIFY TOKEN
    // ============================================
    
    public function verifyToken($token, $type) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM verification_tokens 
            WHERE token = ? AND type = ? AND is_used = 0 AND expires_at > NOW()
        ");
        $stmt->execute([$token, $type]);
        return $stmt->fetch();
    }
    
    public function markTokenAsUsed($token) {
        $stmt = $this->pdo->prepare("UPDATE verification_tokens SET is_used = 1 WHERE token = ?");
        return $stmt->execute([$token]);
    }
    
    // ============================================
    // CREATE OTP
    // ============================================
    
    public function createOTP($userId, $phone) {
        $otp = Security::generateOTP(6);
        $expires_at = date('Y-m-d H:i:s', time() + 900); // 15 minutes
        
        // Delete old OTPs
        $stmt = $this->pdo->prepare("DELETE FROM otp_codes WHERE user_id = ? AND is_used = 0");
        $stmt->execute([$userId]);
        
        // Create new OTP
        $stmt = $this->pdo->prepare("
            INSERT INTO otp_codes (user_id, phone, otp, expires_at)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $phone, $otp, $expires_at]);
        
        return $otp;
    }
    
    // ============================================
    // VERIFY OTP
    // ============================================
    
    public function verifyOTP($phone, $otp) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM otp_codes 
            WHERE phone = ? AND otp = ? AND is_used = 0 AND expires_at > NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$phone, $otp]);
        return $stmt->fetch();
    }
    
    public function markOTPAsUsed($otpId) {
        $stmt = $this->pdo->prepare("UPDATE otp_codes SET is_used = 1 WHERE id = ?");
        return $stmt->execute([$otpId]);
    }
    
    // ============================================
    // SEND VERIFICATION EMAIL
    // ============================================
    
    public function sendEmailVerification($userId) {
        // Get user info
        $stmt = $this->pdo->prepare("
            SELECT u.*, s.full_name 
            FROM users u
            LEFT JOIN students s ON s.user_id = u.id
            WHERE u.id = ?
        ");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'User not found.'];
        }
        
        if ($user['is_email_verified']) {
            return ['success' => false, 'message' => 'Email already verified.'];
        }
        
        // Create token (15 minutes expiry)
        $token = $this->createToken($userId, 'EMAIL_VERIFICATION', 15);
        
        // Send email
        $name = $user['full_name'] ?? $user['username'];
        $emailSent = EmailService::sendVerificationEmail($user['email'], $name, $token);
        
        if (!$emailSent) {
            return ['success' => false, 'message' => 'Failed to send verification email.'];
        }
        
        return ['success' => true, 'message' => 'Verification email sent. Expires in 15 minutes.'];
    }
    
    // ============================================
    // SEND SMS OTP
    // ============================================
    
    public function sendSMSVerification($userId, $phone) {
        // Get user info
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'User not found.'];
        }
        
        if ($user['is_phone_verified']) {
            return ['success' => false, 'message' => 'Phone already verified.'];
        }
        
        // Create OTP
        $otp = $this->createOTP($userId, $phone);
        
        // Send SMS
        $smsSent = SMSService::sendOTP($phone, $otp);
        
        if (!$smsSent) {
            return ['success' => false, 'message' => 'Failed to send verification SMS.'];
        }
        
        return ['success' => true, 'message' => 'Verification code sent to your phone. Expires in 15 minutes.'];
    }
    
    // ============================================
    // VERIFY EMAIL
    // ============================================
    
    public function verifyEmail($token) {
        $verification = $this->verifyToken($token, 'EMAIL_VERIFICATION');
        
        if (!$verification) {
            return ['success' => false, 'message' => 'Invalid or expired verification token.'];
        }
        
        // Mark token as used
        $this->markTokenAsUsed($token);
        
        // Update user
        $stmt = $this->pdo->prepare("UPDATE users SET is_email_verified = 1 WHERE id = ?");
        $stmt->execute([$verification['user_id']]);
        
        // Update verification status
        $this->updateVerificationStatus($verification['user_id']);
        
        return ['success' => true, 'message' => 'Email verified successfully.', 'user_id' => $verification['user_id']];
    }
    
    // ============================================
    // VERIFY PHONE
    // ============================================
    
    public function verifyPhone($phone, $otp) {
        $verification = $this->verifyOTP($phone, $otp);
        
        if (!$verification) {
            return ['success' => false, 'message' => 'Invalid or expired OTP.'];
        }
        
        // Mark OTP as used
        $this->markOTPAsUsed($verification['id']);
        
        // Update user
        $stmt = $this->pdo->prepare("UPDATE users SET is_phone_verified = 1, phone = ? WHERE id = ?");
        $stmt->execute([$phone, $verification['user_id']]);
        
        // Update verification status
        $this->updateVerificationStatus($verification['user_id']);
        
        return ['success' => true, 'message' => 'Phone verified successfully.', 'user_id' => $verification['user_id']];
    }
    
    // ============================================
    // UPDATE VERIFICATION STATUS
    // ============================================
    
    private function updateVerificationStatus($userId) {
        $stmt = $this->pdo->prepare("
            SELECT is_email_verified, is_phone_verified FROM users WHERE id = ?
        ");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        $status = 'PENDING';
        if ($user['is_email_verified'] && $user['is_phone_verified']) {
            $status = 'ACTIVE';
        } elseif ($user['is_email_verified'] || $user['is_phone_verified']) {
            $status = 'PARTIALLY_VERIFIED';
        }
        
        $stmt = $this->pdo->prepare("UPDATE users SET verification_status = ? WHERE id = ?");
        $stmt->execute([$status, $userId]);
        
        return $status;
    }
    
    // ============================================
    // CHECK IF FULLY VERIFIED
    // ============================================
    
    public function isFullyVerified($userId) {
        $stmt = $this->pdo->prepare("SELECT verification_status FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $status = $stmt->fetchColumn();
        return $status === 'ACTIVE';
    }
}
