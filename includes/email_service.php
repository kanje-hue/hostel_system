<?php
// ============================================
// EMAIL SERVICE - PHPMailer + Gmail SMTP
// Works on localhost AND any production server
// ============================================

require_once __DIR__ . '/../config/env_loader.php';

// Load PHPMailer
$phpmailer_path = __DIR__ . '/../PHPMailer/src/';
require_once $phpmailer_path . 'Exception.php';
require_once $phpmailer_path . 'PHPMailer.php';
require_once $phpmailer_path . 'SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

class EmailService {
    
    /**
     * Setup PHPMailer with Gmail SMTP
     */
    private static function getMailer() {
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->Timeout    = 30;
        $mail->SMTPDebug  = SMTP::DEBUG_OFF; // Set to DEBUG_SERVER for testing
        
        // Disable SSL verification for XAMPP (self-signed certs)
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ];
        
        // From address
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        
        // Character encoding
        $mail->CharSet = 'UTF-8';
        
        return $mail;
    }
    
    /**
     * Send Verification Email
     */
    public static function sendVerificationEmail($to, $name, $token) {
        try {
            $verificationLink = APP_URL . '/api/verify-email.php?token=' . urlencode($token);
            
            $mail = self::getMailer();
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = 'DBKIITEC - Verify Your Email';
            $mail->Body    = self::getVerificationTemplate($name, $verificationLink);
            $mail->AltBody = "Please verify your email: $verificationLink";
            
            $result = $mail->send();
            self::logEmail($to, $name, $verificationLink, 'SENT');
            
            return $result;
            
        } catch (Exception $e) {
            $error = isset($mail) ? $mail->ErrorInfo : $e->getMessage();
            error_log("PHPMailer Error: " . $error);
            self::logEmail($to, $name, '', 'FAILED: ' . $error);
            return false;
        }
    }
    
    /**
     * Send Password Reset Email
     */
    public static function sendPasswordResetEmail($to, $name, $resetLink) {
        try {
            $mail = self::getMailer();
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = 'DBKIITEC - Password Reset Request';
            $mail->Body    = self::getPasswordResetTemplate($name, $resetLink);
            $mail->AltBody = "Reset your password: $resetLink";
            
            $result = $mail->send();
            self::logPasswordReset($to, $name, $resetLink, 'SENT');
            
            return $result;
            
        } catch (Exception $e) {
            $error = isset($mail) ? $mail->ErrorInfo : $e->getMessage();
            error_log("PHPMailer Error: " . $error);
            self::logPasswordReset($to, $name, '', 'FAILED: ' . $error);
            return false;
        }
    }
    
    /**
     * Email Verification Template
     */
    private static function getVerificationTemplate($name, $link) {
        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Verify Your Email - DBKIITEC</title>
</head>
<body style="font-family: Times New Roman, Times, serif; margin: 0; padding: 0; background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); line-height: 1.6;">
    <div style="max-width: 600px; margin: 30px auto; background: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden;">
        <div style="background: #07B2D9; color: #000000; padding: 35px 30px; text-align: center; border-bottom: 4px solid #0598b8;">
            <h1 style="font-size: 28px; margin: 0; font-weight: bold; color: #000000;">DBKIITEC Hostel System</h1>
            <div style="font-size: 16px; color: #000000; opacity: 0.8; margin-top: 8px; font-style: italic;">Secure Email Verification</div>
        </div>
        <div style="padding: 35px 30px; background: #ffffff; color: #333333;">
            <p style="font-size: 18px; font-weight: bold; color: #333333;">Dear ' . htmlspecialchars($name) . ',</p>
            <p style="font-size: 16px; color: #444444;">Thank you for registering with the <strong>DBKIITEC Hostel Management System</strong>.</p>
            <p style="font-size: 16px; color: #444444;">To complete your registration, please verify your email address by clicking the button below:</p>
            <div style="text-align: center; margin: 30px 0 25px 0;">
                <a href="' . $link . '" style="display: inline-block; padding: 14px 45px; background: #07B2D9; color: #000000 !important; text-decoration: none; border-radius: 50px; font-size: 17px; font-weight: bold;">Verify Email Address</a>
            </div>
            <p style="font-size: 15px; color: #555;">Or copy and paste this link into your browser:</p>
            <div style="background: #f0f8fa; padding: 12px 15px; border-radius: 8px; border-left: 4px solid #07B2D9; word-break: break-all; font-size: 14px; color: #555555;">
                <a href="' . $link . '" style="color: #07B2D9; text-decoration: none;">' . $link . '</a>
            </div>
            <p style="color: #dc3545; font-weight: bold; font-size: 14px; margin-top: 10px;">This verification link will expire in 15 minutes.</p>
            <p style="font-size: 14px; color: #777777;">If you did not create an account with DBKIITEC, please ignore this email.</p>
        </div>
        <div style="background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); padding: 20px 30px; text-align: center; border-top: 1px solid #e0e6ed;">
            <p style="font-size: 15px; color: #07B2D9; font-weight: bold; margin: 5px 0;">DBKIITEC Hostel Management System</p>
            <p style="font-size: 13px; color: #666666; margin: 5px 0;">Dar es Salaam, Tanzania</p>
            <p style="font-size: 13px; color: #666666; margin: 5px 0;">&copy; 2026 DBKIITEC. All rights reserved.</p>
        </div>
    </div>
</body>
</html>';
    }
    
    /**
     * Password Reset Template
     */
    private static function getPasswordResetTemplate($name, $link) {
        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Password Reset - DBKIITEC</title>
</head>
<body style="font-family: Times New Roman, Times, serif; margin: 0; padding: 0; background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); line-height: 1.6;">
    <div style="max-width: 600px; margin: 30px auto; background: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden;">
        <div style="background: #07B2D9; color: #000000; padding: 35px 30px; text-align: center; border-bottom: 4px solid #0598b8;">
            <h1 style="font-size: 28px; margin: 0; font-weight: bold; color: #000000;">DBKIITEC Hostel System</h1>
            <div style="font-size: 16px; color: #000000; opacity: 0.8; margin-top: 8px; font-style: italic;">Password Reset Request</div>
        </div>
        <div style="padding: 35px 30px; background: #ffffff; color: #333333;">
            <p style="font-size: 18px; font-weight: bold; color: #333333;">Dear ' . htmlspecialchars($name) . ',</p>
            <p style="font-size: 16px; color: #444444;">We received a request to reset your password for your <strong>DBKIITEC Hostel Management System</strong> account.</p>
            <p style="font-size: 16px; color: #444444;">To reset your password, please click the button below:</p>
            <div style="text-align: center; margin: 30px 0 25px 0;">
                <a href="' . $link . '" style="display: inline-block; padding: 14px 45px; background: #07B2D9; color: #000000 !important; text-decoration: none; border-radius: 50px; font-size: 17px; font-weight: bold;">Reset Password</a>
            </div>
            <p style="font-size: 15px; color: #555;">Or copy and paste this link into your browser:</p>
            <div style="background: #f0f8fa; padding: 12px 15px; border-radius: 8px; border-left: 4px solid #07B2D9; word-break: break-all; font-size: 14px; color: #555555;">
                <a href="' . $link . '" style="color: #07B2D9; text-decoration: none;">' . $link . '</a>
            </div>
            <p style="color: #dc3545; font-weight: bold; font-size: 14px; margin-top: 10px;">This password reset link will expire in 15 minutes.</p>
            <p style="font-size: 14px; color: #777777;">If you did not request a password reset, please ignore this email.</p>
        </div>
        <div style="background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); padding: 20px 30px; text-align: center; border-top: 1px solid #e0e6ed;">
            <p style="font-size: 15px; color: #07B2D9; font-weight: bold; margin: 5px 0;">DBKIITEC Hostel Management System</p>
            <p style="font-size: 13px; color: #666666; margin: 5px 0;">Dar es Salaam, Tanzania</p>
            <p style="font-size: 13px; color: #666666; margin: 5px 0;">&copy; 2026 DBKIITEC. All rights reserved.</p>
        </div>
    </div>
</body>
</html>';
    }
    
    /**
     * Log Email Sent
     */
    private static function logEmail($to, $name, $link, $status = 'SENT') {
        $logFile = __DIR__ . '/../logs/email.log';
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        
        $logEntry = "========================================\n";
        $logEntry .= "📧 DBKIITEC - EMAIL $status\n";
        $logEntry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $logEntry .= "To: $to\n";
        $logEntry .= "Name: $name\n";
        if ($link) $logEntry .= "Link: $link\n";
        $logEntry .= "========================================\n\n";
        
        @file_put_contents($logFile, $logEntry, FILE_APPEND);
    }
    
    /**
     * Log Password Reset
     */
    private static function logPasswordReset($to, $name, $link, $status = 'SENT') {
        $logFile = __DIR__ . '/../logs/password_reset.log';
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        
        $logEntry = "========================================\n";
        $logEntry .= "🔑 DBKIITEC - PASSWORD RESET $status\n";
        $logEntry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $logEntry .= "To: $to\n";
        $logEntry .= "Name: $name\n";
        if ($link) $logEntry .= "Link: $link\n";
        $logEntry .= "========================================\n\n";
        
        @file_put_contents($logFile, $logEntry, FILE_APPEND);
    }

    /**
     * Send Payment Update Email
     */
    public static function sendPaymentUpdateEmail($to, $name, $status, $amount) {
        try {
            $mail = self::getMailer();
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = 'DBKIITEC - Payment Update Notice';
            $mail->Body    = self::getPaymentTemplate($name, $status, $amount);
            $mail->AltBody = "Your payment status has been updated to: $status. Amount remaining: TSh $amount";
            
            $result = $mail->send();
            
            // Reuse the log function but with a custom subject line
            $logFile = __DIR__ . '/../logs/email.log';
            $logDir = dirname($logFile);
            if (!is_dir($logDir)) mkdir($logDir, 0777, true);
            
            $logEntry = "========================================\n";
            $logEntry .= "💳 PAYMENT EMAIL SENT\n";
            $logEntry .= "Time: " . date('Y-m-d H:i:s') . "\n";
            $logEntry .= "To: $to\n";
            $logEntry .= "Status: $status\n";
            $logEntry .= "Amount: $amount\n";
            $logEntry .= "========================================\n\n";
            @file_put_contents($logFile, $logEntry, FILE_APPEND);
            
            return $result;
        } catch (Exception $e) {
            error_log("Payment Email Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Payment Update Template
     */
    private static function getPaymentTemplate($name, $status, $amount) {
        $status_text = ucfirst($status);
        $amount_text = number_format($amount, 0);
        $color = ($status === 'pending') ? '#f5a623' : '#00b894';
        
        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Payment Update - DBKIITEC</title>
</head>
<body style="font-family: Times New Roman, Times, serif; margin: 0; padding: 0; background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); line-height: 1.6;">
    <div style="max-width: 600px; margin: 30px auto; background: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden;">
        
        <div style="background: #07B2D9; color: #000000; padding: 35px 30px; text-align: center; border-bottom: 4px solid #0598b8;">
            <h1 style="font-size: 28px; margin: 0; font-weight: bold; color: #000000;">DBKIITEC Hostel System</h1>
            <div style="font-size: 16px; color: #000000; opacity: 0.8; margin-top: 8px; font-style: italic;">Payment Update Notice</div>
        </div>
        
        <div style="padding: 35px 30px; background: #ffffff; color: #333333;">
            <p style="font-size: 18px; font-weight: bold; color: #333333;">Dear ' . htmlspecialchars($name) . ',</p>
            
            <p style="font-size: 16px; color: #444444;">The hostel administration has recently updated your payment records.</p>
            
            <div style="background: #f0f8fa; padding: 20px; border-radius: 8px; border-left: 4px solid ' . $color . '; margin: 25px 0;">
                <table style="width: 100%; font-size: 16px; border-collapse: collapse;">
                    <tr>
                        <td style="padding: 8px 0; color: #555;">Current Status:</td>
                        <td style="padding: 8px 0; font-weight: bold; color: ' . $color . '; text-transform: uppercase;">' . $status_text . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 0; color: #555;">Amount Remaining:</td>
                        <td style="padding: 8px 0; font-weight: bold; color: #333;">TSh ' . $amount_text . '</td>
                    </tr>
                </table>
            </div>

            <p style="font-size: 16px; color: #444444;">Please log in to your student dashboard to view your full payment history and details.</p>
            
            <div style="text-align: center; margin: 30px 0 25px 0;">
                <a href="http://localhost/hostel_system/login.php" style="display: inline-block; padding: 14px 45px; background: #07B2D9; color: #000000 !important; text-decoration: none; border-radius: 50px; font-size: 17px; font-weight: bold;">Go to Dashboard</a>
            </div>
            
            <p style="font-size: 14px; color: #777777;">If you believe this is an error, please contact the hostel administration immediately.</p>
        </div>
        
        <div style="background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%); padding: 20px 30px; text-align: center; border-top: 1px solid #e0e6ed;">
            <p style="font-size: 15px; color: #07B2D9; font-weight: bold; margin: 5px 0;">DBKIITEC Hostel Management System</p>
            <p style="font-size: 13px; color: #666666; margin: 5px 0;">Dar es Salaam, Tanzania</p>
            <p style="font-size: 13px; color: #666666; margin: 5px 0;">&copy; 2026 DBKIITEC. All rights reserved.</p>
        </div>
    </div>
</body>
</html>';
    }


    /**
     * Payment detail email: paid now, bill, total paid, balance
     */
    public static function sendPaymentDetailEmail($to, $name, $paid_now, $bill, $paid_total, $balance) {
        try {
            $f = function($n) { return 'TSh ' . number_format((float)$n, 0); };
            $color = ($balance <= 0) ? '#00b894' : '#f5a623';
            $headline = ($paid_now > 0)
                ? 'We have received your payment of <strong>' . $f($paid_now) . '</strong>.'
                : 'Your hostel payment record has been updated.';
            $state = ($balance <= 0) ? 'FULLY PAID' : 'BALANCE PENDING';
            $body = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
              . '<body style="font-family: Times New Roman, Times, serif; margin:0; padding:0; background:#f5f7fa; line-height:1.6;">'
              . '<div style="max-width:600px; margin:30px auto; background:#fff; border-radius:12px; box-shadow:0 4px 20px rgba(0,0,0,0.08); overflow:hidden;">'
              . '<div style="background:#07B2D9; color:#000; padding:30px; text-align:center; border-bottom:4px solid #0598b8;">'
              . '<h1 style="font-size:26px; margin:0;">DBKIITEC Hostel System</h1>'
              . '<div style="font-style:italic; margin-top:6px;">Payment Update Notice</div></div>'
              . '<div style="padding:30px; color:#333;">'
              . '<p style="font-size:18px; font-weight:bold;">Dear ' . htmlspecialchars($name) . ',</p>'
              . '<p style="font-size:16px;">' . $headline . '</p>'
              . '<div style="background:#f0f8fa; padding:20px; border-radius:8px; border-left:4px solid ' . $color . '; margin:20px 0;">'
              . '<table style="width:100%; font-size:16px; border-collapse:collapse;">'
              . '<tr><td style="padding:8px 0; color:#555;">Total bill:</td><td style="padding:8px 0; font-weight:bold;">' . $f($bill) . '</td></tr>'
              . '<tr><td style="padding:8px 0; color:#555;">Paid so far:</td><td style="padding:8px 0; font-weight:bold; color:#00b894;">' . $f($paid_total) . '</td></tr>'
              . '<tr><td style="padding:8px 0; color:#555;">Balance remaining:</td><td style="padding:8px 0; font-weight:bold; color:' . $color . ';">' . $f($balance) . '</td></tr>'
              . '<tr><td style="padding:8px 0; color:#555;">Status:</td><td style="padding:8px 0; font-weight:bold; color:' . $color . ';">' . $state . '</td></tr>'
              . '</table></div>'
              . '<p style="font-size:14px; color:#777;">If you believe this is an error, please contact the hostel administration.</p>'
              . '</div>'
              . '<div style="background:#f5f7fa; padding:18px; text-align:center; border-top:1px solid #e0e6ed; font-size:13px; color:#666;">'
              . 'DBKIITEC Hostel Management System &middot; Dar es Salaam, Tanzania</div>'
              . '</div></body></html>';

            $mail = self::getMailer();
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = 'DBKIITEC - Payment Update: Balance ' . $f($balance);
            $mail->Body    = $body;
            $mail->AltBody = "Bill: " . $f($bill) . ". Paid so far: " . $f($paid_total) . ". Balance: " . $f($balance) . ".";
            return $mail->send();
        } catch (Throwable $e) {
            error_log("Payment detail email error: " . $e->getMessage());
            return false;
        }
    }

}
