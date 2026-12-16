<?php
// ============================================
// SMS SERVICE (used by VerificationService)
// Same field order as includes/sms_service.php — sender_id → message → mobile
// No APP_ENV gate.
// ============================================

require_once __DIR__ . '/../../config/constants.php';

class SMSService {

    public static function sendOTP($phone, $otp) {
        $phone = self::formatPhoneNumber($phone);
        if (!$phone) {
            self::apiLog("❌ Invalid phone number");
            return false;
        }

        $message = "DBKIITEC Hostel - Your verification code is: {$otp}\n"
                 . "This code expires in 15 minutes.\n"
                 . "Do not share this code with anyone.";

        self::logSMS($phone, $otp);

        return self::sendViaMambo($phone, $message);
    }

    public static function sendPasswordResetOTP($phone, $otp) {
        $phone = self::formatPhoneNumber($phone);
        if (!$phone) return false;

        $message = "DBKIITEC Hostel - Password reset code: {$otp}\n"
                 . "This code expires in 15 minutes.\n"
                 . "Do not share this code with anyone.";

        self::logPasswordResetOTP($phone, $otp);

        return self::sendViaMambo($phone, $message);
    }

    private static function sendViaMambo($phone, $message) {
        $apiToken = MAMBO_API_TOKEN  ?? '';
        $senderId = MAMBO_SENDER_ID  ?? '';
        $baseUrl  = MAMBO_BASE_URL   ?? '';

        if (empty($apiToken) || empty($baseUrl)) {
            self::apiLog("❌ Missing MAMBO_API_TOKEN or MAMBO_BASE_URL");
            return false;
        }

        $url = rtrim($baseUrl, '/') . '/sms/single';

        // ⚠️ FIELD ORDER MATTERS
        $postData = [
            'sender_id' => $senderId,
            'message'   => $message,
            'mobile'    => $phone,
        ];

        $jsonData = json_encode($postData);
        self::apiLog("→ REQUEST  $url");
        self::apiLog("→ BODY     $jsonData");

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonData,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiToken,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        self::apiLog("← HTTP     $httpCode");
        if ($curlErr) self::apiLog("← CURL ERR $curlErr");
        self::apiLog("← RESPONSE $response");

        if ($httpCode === 200 || $httpCode === 201) {
            $data = json_decode($response, true);
            if (isset($data['success']) && $data['success'] === true) {
                self::apiLog("✅ SENT to $phone");
                return true;
            }
        }

        self::apiLog("❌ FAILED to $phone (HTTP $httpCode)");
        return false;
    }

    private static function formatPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (substr($phone, 0, 3) === '255') {
            $phone = '0' . substr($phone, 3);
        }
        if (substr($phone, 0, 1) !== '0') {
            $phone = '0' . $phone;
        }
        if (!preg_match('/^0[0-9]{9}$/', $phone)) {
            return false;
        }
        return $phone;
    }

    private static function logSMS($phone, $otp) {
        $logFile = __DIR__ . '/../../logs/sms.log';
        $logDir  = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);

        $entry  = "========================================\n";
        $entry .= "📱 SMS OTP SENT\n";
        $entry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $entry .= "Phone: $phone\n";
        $entry .= "OTP: $otp\n";
        $entry .= "Expires: " . date('H:i:s', time() + 900) . "\n";
        $entry .= "========================================\n\n";
        @file_put_contents($logFile, $entry, FILE_APPEND);
    }

    private static function logPasswordResetOTP($phone, $otp) {
        $logFile = __DIR__ . '/../../logs/sms.log';
        $logDir  = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);

        $entry  = "========================================\n";
        $entry .= "🔑 PASSWORD RESET OTP\n";
        $entry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $entry .= "Phone: $phone\n";
        $entry .= "OTP: $otp\n";
        $entry .= "========================================\n\n";
        @file_put_contents($logFile, $entry, FILE_APPEND);
    }

    private static function apiLog($line) {
        $logFile = __DIR__ . '/../../logs/sms-api.log';
        $logDir  = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        @file_put_contents(
            $logFile,
            '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n",
            FILE_APPEND
        );
    }
}
