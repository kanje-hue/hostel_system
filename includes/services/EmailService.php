<?php
// ============================================
// EMAIL SERVICE
// ============================================

require_once __DIR__ . '/../../config/constants.php';

class EmailService {
    
    public static function sendVerificationEmail($to, $name, $token) {
        $verificationLink = APP_URL . '/verify-email.php?token=' . urlencode($token);
        
        $subject = 'DBKIITEC - Verify Your Email';
        $html = self::getVerificationTemplate($name, $verificationLink);
        
        // Log email
        self::logEmail($to, $name, $verificationLink);
        
        // Return true in development
        if (APP_ENV === 'development') {
            return true;
        }
        
        return self::sendRealEmail($to, $subject, $html);
    }
    
    public static function sendPasswordResetEmail($to, $name, $resetLink) {
        $subject = 'DBKIITEC - Password Reset Request';
        $html = self::getPasswordResetTemplate($name, $resetLink);
        
        self::logPasswordReset($to, $name, $resetLink);
        
        if (APP_ENV === 'development') {
            return true;
        }
        
        return self::sendRealEmail($to, $subject, $html);
    }
    
    private static function sendRealEmail($to, $subject, $html) {
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">",
            'Reply-To: ' . SMTP_FROM_EMAIL,
            'X-Mailer: PHP/' . phpversion()
        ];
        
        $headersString = implode("\r\n", $headers);
        return mail($to, $subject, $html, $headersString);
    }
    
    private static function getVerificationTemplate($name, $link) {
        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Your Email - DBKIITEC</title>
    <style>
        body { font-family: 'Times New Roman', Times, serif; margin: 0; padding: 0; background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); line-height: 1.6; }
        .container { max-width: 600px; margin: 30px auto; padding: 0; background: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden; }
        .header { background: #07B2D9; color: #000000; padding: 35px 30px; text-align: center; border-bottom: 4px solid #0598b8; }
        .header h1 { font-family: 'Times New Roman', Times, serif; font-size: 28px; margin: 0; font-weight: bold; color: #000000; }
        .header .subtitle { font-family: 'Times New Roman', Times, serif; font-size: 16px; color: #000000; opacity: 0.8; margin-top: 8px; font-style: italic; }
        .content { padding: 35px 30px; background: #ffffff; color: #333333; }
        .content p { font-family: 'Times New Roman', Times, serif; font-size: 16px; color: #444444; margin-bottom: 15px; }
        .button-container { text-align: center; margin: 30px 0; }
        .button { display: inline-block; padding: 14px 45px; background: #07B2D9; color: #000000 !important; text-decoration: none; border-radius: 50px; font-size: 17px; font-weight: bold; box-shadow: 0 4px 15px rgba(7,178,217,0.35); }
        .link-box { background: #f0f8fa; padding: 12px 15px; border-radius: 8px; border-left: 4px solid #07B2D9; word-break: break-all; font-size: 14px; }
        .link-box a { color: #07B2D9; text-decoration: none; }
        .warning { color: #dc3545; font-weight: bold; font-size: 14px; margin-top: 10px; }
        .footer { background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); padding: 20px 30px; text-align: center; border-top: 1px solid #e0e6ed; }
        .footer p { font-family: 'Times New Roman', Times, serif; font-size: 13px; color: #666666; margin: 5px 0; }
        .footer .org-name { font-weight: bold; color: #07B2D9; font-size: 15px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>DBKIITEC Hostel System</h1>
            <div class="subtitle">Secure Email Verification</div>
        </div>
        <div class="content">
            <p>Dear <strong>{$name}</strong>,</p>
            <p>Thank you for registering with <strong>DBKIITEC Hostel Management System</strong>.</p>
            <p>Please verify your email by clicking the button below:</p>
            <div class="button-container">
                <a href="{$link}" class="button">Verify Email</a>
            </div>
            <p>Or copy this link: <a href="{$link}">{$link}</a></p>
            <p class="warning">⚠️ This link expires in 15 minutes.</p>
        </div>
        <div class="footer">
            <p class="org-name">DBKIITEC Hostel Management System</p>
            <p>Dar es Salaam, Tanzania</p>
            <p>&copy; 2026 DBKIITEC. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
HTML;
    }
    
    private static function getPasswordResetTemplate($name, $link) {
        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Reset - DBKIITEC</title>
    <style>
        body { font-family: 'Times New Roman', Times, serif; margin: 0; padding: 0; background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); line-height: 1.6; }
        .container { max-width: 600px; margin: 30px auto; padding: 0; background: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden; }
        .header { background: #07B2D9; color: #000000; padding: 35px 30px; text-align: center; border-bottom: 4px solid #0598b8; }
        .header h1 { font-family: 'Times New Roman', Times, serif; font-size: 28px; margin: 0; font-weight: bold; color: #000000; }
        .header .subtitle { font-family: 'Times New Roman', Times, serif; font-size: 16px; color: #000000; opacity: 0.8; margin-top: 8px; font-style: italic; }
        .content { padding: 35px 30px; background: #ffffff; color: #333333; }
        .content p { font-family: 'Times New Roman', Times, serif; font-size: 16px; color: #444444; margin-bottom: 15px; }
        .button-container { text-align: center; margin: 30px 0; }
        .button { display: inline-block; padding: 14px 45px; background: #07B2D9; color: #000000 !important; text-decoration: none; border-radius: 50px; font-size: 17px; font-weight: bold; box-shadow: 0 4px 15px rgba(7,178,217,0.35); }
        .link-box { background: #f0f8fa; padding: 12px 15px; border-radius: 8px; border-left: 4px solid #07B2D9; word-break: break-all; font-size: 14px; }
        .link-box a { color: #07B2D9; text-decoration: none; }
        .warning { color: #dc3545; font-weight: bold; font-size: 14px; margin-top: 10px; }
        .footer { background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); padding: 20px 30px; text-align: center; border-top: 1px solid #e0e6ed; }
        .footer p { font-family: 'Times New Roman', Times, serif; font-size: 13px; color: #666666; margin: 5px 0; }
        .footer .org-name { font-weight: bold; color: #07B2D9; font-size: 15px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>DBKIITEC Hostel System</h1>
            <div class="subtitle">Password Reset</div>
        </div>
        <div class="content">
            <p>Dear <strong>{$name}</strong>,</p>
            <p>We received a request to reset your password.</p>
            <p>Click the button below to reset your password:</p>
            <div class="button-container">
                <a href="{$link}" class="button">Reset Password</a>
            </div>
            <p>Or copy this link: <a href="{$link}">{$link}</a></p>
            <p class="warning">⚠️ This link expires in 15 minutes.</p>
        </div>
        <div class="footer">
            <p class="org-name">DBKIITEC Hostel Management System</p>
            <p>Dar es Salaam, Tanzania</p>
            <p>&copy; 2026 DBKIITEC. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
HTML;
    }
    
    private static function logEmail($to, $name, $link) {
        $logFile = __DIR__ . '/../../logs/email.log';
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        
        $logEntry = "========================================\n";
        $logEntry .= "📧 EMAIL SENT\n";
        $logEntry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $logEntry .= "To: $to\n";
        $logEntry .= "Name: $name\n";
        $logEntry .= "Link: $link\n";
        $logEntry .= "========================================\n\n";
        file_put_contents($logFile, $logEntry, FILE_APPEND);
    }
    
    private static function logPasswordReset($to, $name, $link) {
        $logFile = __DIR__ . '/../../logs/password_reset.log';
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        
        $logEntry = "========================================\n";
        $logEntry .= "🔑 PASSWORD RESET\n";
        $logEntry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $logEntry .= "To: $to\n";
        $logEntry .= "Name: $name\n";
        $logEntry .= "Link: $link\n";
        $logEntry .= "========================================\n\n";
        file_put_contents($logFile, $logEntry, FILE_APPEND);
    }
}
