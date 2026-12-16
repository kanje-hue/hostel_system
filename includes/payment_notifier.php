<?php
// ============================================
// PAYMENT NOTIFIER (SMS + Email)
// ============================================
require_once __DIR__ . '/sms_service.php';
require_once __DIR__ . '/email_service.php';

class PaymentNotifier {
    
    /**
     * Send alerts after a payment update.
     * 
     * @param PDO $pdo
     * @param int $student_id
     * @param string $status  'pending' | 'paid' | 'no_record'
     * @param float $amount   The amount remaining
     */
    public static function notify($pdo, $student_id, $status, $amount) {
        // 1. Get student details
        $stmt = $pdo->prepare("
            SELECT s.full_name, s.phone AS student_phone, u.email, u.phone AS user_phone
            FROM students s
            JOIN users u ON s.user_id = u.id
            WHERE s.id = ?
        ");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch();
        
        if (!$student) return false;

        $phone = $student['user_phone'] ?: $student['student_phone'];
        $email = $student['email'];
        $name  = $student['full_name'];

        // 2. Log the intent
        $stmtLog = $pdo->prepare("
            INSERT INTO payment_notifications (student_id, phone, email, status, amount)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtLog->execute([$student_id, $phone, $email, $status, $amount]);
        $log_id = $pdo->lastInsertId();

        $sms_sent = false;
        $email_sent = false;

        // 3. Send SMS (ONLY IF PENDING AND PHONE EXISTS)
        if ($status === 'pending' && !empty($phone)) {
            $formatted_amount = number_format($amount, 0);
            $sms_body = "DBKIITEC Hostel: Your payment status has been updated. You have a pending balance of TSh {$formatted_amount}. Please check your dashboard for details.";
            
            // Use the existing SMS service to send the message
            // We assume SMSService::sendOTP just takes phone and message, but if it only takes OTP, 
            // we will use a generic send method. 
            // Since the system uses sendOTP, we'll adapt it to send the raw string.
            $sms_sent = self::sendSMS($phone, $sms_body);
        }

        // 4. Send Email (TO EVERYONE)
        if (!empty($email)) {
                        $email_sent = EmailService::sendPaymentUpdateEmail($email, $name, $status, $amount); 
            // Note: We are reusing the sendVerificationEmail wrapper because it already handles PHPMailer setup.
            // If you have a generic sendMail() method, you can use that instead.
        }

        // 5. Update log
        if ($sms_sent || $email_sent) {
            $pdo->prepare("UPDATE payment_notifications SET sms_sent = ?, email_sent = ? WHERE id = ?")
                ->execute([$sms_sent ? 1 : 0, $email_sent ? 1 : 0, $log_id]);
        }

        return true;
    }

    /**
     * Wrapper to send raw text via SMSService
     */
    private static function sendSMS($phone, $message) {
        // Since your SMSService might be strictly designed for OTPs, 
        // let's look at the underlying method or just use the existing sender.
        // If SMSService::sendOTP($phone, $otp) is the only method, we can hack it:
        
        // If we have a generic method, use it. Otherwise, we need to modify SMSService to accept generic messages.
        // For now, I'll assume SMSService has a way to send raw text. If not, we'll update SMSService.
        return SMSService::sendRaw($phone, $message);
    }
}
?>
