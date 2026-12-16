<?php
// ============================================
// PASSWORD RESET FUNCTIONS
// ============================================

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/sms_service.php';
require_once __DIR__ . '/../config/constants.php';

class PasswordReset {
    
    /**
     * Request reset via email
     */
    public static function requestResetByEmail($pdo, $email) {
        $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'No account found with this email.'];
        }
        
        $token = Security::generateSecureToken();
        $expires_at = date('Y-m-d H:i:s', time() + (15 * 60));
        
        // Delete old email reset tokens
        $stmt = $pdo->prepare("DELETE FROM password_resets WHERE user_id = ? AND type = 'email' AND is_used = 0");
        $stmt->execute([$user['id']]);
        
        // Insert new token
        $stmt = $pdo->prepare("
            INSERT INTO password_resets (user_id, token, type, expires_at, sent_at)
            VALUES (?, ?, 'email', ?, NOW())
        ");
        $stmt->execute([$user['id'], $token, $expires_at]);
        
        // Build reset link
        $resetLink = APP_URL . '/reset-password.php?token=' . urlencode($token) . '&type=email';
        
        // Send email
        $emailSent = EmailService::sendPasswordResetEmail($user['email'], $user['username'], $resetLink);
        
        if (!$emailSent) {
            return ['success' => false, 'message' => 'Failed to send reset email.'];
        }
        
        return [
            'success' => true,
            'message' => 'Password reset link sent to your email. It expires in 15 minutes.',
            'expires_in' => 15,
            'expires_at' => $expires_at
        ];
    }
    
    /**
     * Request reset via phone
     */
    public static function requestResetByPhone($pdo, $phone) {
        $phone = preg_replace('/[^0-9+]/', '', $phone);
        
        $stmt = $pdo->prepare("SELECT id, username, phone FROM users WHERE phone = ?");
        $stmt->execute([$phone]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'No account found with this phone number.'];
        }
        
        $otp = Security::generateOTP(6);
        $expires_at = date('Y-m-d H:i:s', time() + (15 * 60));
        
        // Delete old phone reset tokens
        $stmt = $pdo->prepare("DELETE FROM password_resets WHERE user_id = ? AND type = 'phone' AND is_used = 0");
        $stmt->execute([$user['id']]);
        
        // Insert new OTP
        $stmt = $pdo->prepare("
            INSERT INTO password_resets (user_id, token, type, expires_at, sent_at)
            VALUES (?, ?, 'phone', ?, NOW())
        ");
        $stmt->execute([$user['id'], $otp, $expires_at]);
        
        // Send SMS (logged to sms.log in development)
        SMSService::sendPasswordResetOTP($phone, $otp);
        
        return [
            'success' => true,
            'message' => 'OTP sent to your phone. It expires in 15 minutes.',
            'expires_in' => 15,
            'expires_at' => $expires_at
        ];
    }
    
    /**
     * Reset password with OTP (phone method)
     */
    public static function resetPasswordWithOTP($pdo, $phone, $otp, $newPassword) {
        $phone = preg_replace('/[^0-9+]/', '', $phone);
        
        $stmt = $pdo->prepare("
            SELECT * FROM password_resets 
            WHERE token = ? AND type = 'phone' AND is_used = 0 AND expires_at > NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$otp]);
        $reset = $stmt->fetch();
        
        if (!$reset) {
            return ['success' => false, 'message' => 'Invalid or expired OTP.'];
        }
        
        // Find user by phone
        $stmt = $pdo->prepare("SELECT id FROM users WHERE phone = ?");
        $stmt->execute([$phone]);
        $user = $stmt->fetch();
        
        if (!$user || $user['id'] != $reset['user_id']) {
            return ['success' => false, 'message' => 'User not found.'];
        }
        
        $hashed_password = Security::hashPassword($newPassword);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$hashed_password, $user['id']]);
        
        $stmt = $pdo->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?");
        $stmt->execute([$reset['id']]);
        
        return ['success' => true, 'message' => 'Password reset successfully! You can now login.'];
    }
    
    /**
     * Reset password with token (email method)
     */
    public static function resetPasswordWithToken($pdo, $token, $newPassword) {
        $stmt = $pdo->prepare("
            SELECT * FROM password_resets 
            WHERE token = ? AND type = 'email' AND is_used = 0 AND expires_at > NOW()
        ");
        $stmt->execute([$token]);
        $reset = $stmt->fetch();
        
        if (!$reset) {
            return ['success' => false, 'message' => 'Invalid or expired reset link.'];
        }
        
        $hashed_password = Security::hashPassword($newPassword);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$hashed_password, $reset['user_id']]);
        
        $stmt = $pdo->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?");
        $stmt->execute([$reset['id']]);
        
        return ['success' => true, 'message' => 'Password reset successfully! You can now login.'];
    }
}
?>
