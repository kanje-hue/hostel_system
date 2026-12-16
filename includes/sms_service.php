<?php
// ============================================
// SMS SERVICE — Live Mambo sender
// Field order matches Mambo docs: sender_id → message → mobile
// No APP_ENV gate — always tries to send.
// Logs every request + response to logs/sms-api.log
// ============================================

require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/simple_sms_logger.php';

class SMSService {

    /**
     * Send OTP — logs locally AND sends via Mambo
     */
    public static function sendOTP($phone, $otp, $expires_at = null) {
        if (!$expires_at) {
            $expires_at = date('Y-m-d H:i:s', time() + 900);
        }

        // 1. Always log the OTP locally (for debugging / record)
        SimpleSMSLogger::logOTP($phone, $otp, $expires_at);

        // 2. Send via Mambo (real)
        $sent = self::sendViaMambo($phone, self::buildMessage($otp, $expires_at));

        return $sent;
    }

    /**
     * Send Password Reset OTP
     */
    public static function sendPasswordResetOTP($phone, $otp) {
        $expires_at = date('Y-m-d H:i:s', time() + 900);

        SimpleSMSLogger::logOTP($phone, $otp, $expires_at);

        return self::sendViaMambo($phone, self::buildResetMessage($otp, $expires_at));
    }

    private static function buildMessage($otp, $expires_at) {
        $expiryTime = date('H:i:s', strtotime($expires_at));
        return "DBKIITEC Hostel - Your verification code is: {$otp}\n"
             . "This code expires at {$expiryTime}.\n"
             . "Do not share this code with anyone.";
    }

    private static function buildResetMessage($otp, $expires_at) {
        $expiryTime = date('H:i:s', strtotime($expires_at));
        return "DBKIITEC Hostel - Password reset code: {$otp}\n"
             . "This code expires at {$expiryTime}.\n"
             . "Do not share this code with anyone.";
    }

    /**
     * Send via Mambo SMS API
     * Field order: sender_id → message → mobile  (as per Mambo docs)
     */
    private static function sendViaMambo($phone, $message) {
        $phone = self::formatPhoneNumber($phone);
        if (!$phone) {
            self::apiLog("❌ Invalid phone number");
            return false;
        }

        $apiToken = MAMBO_API_TOKEN ?? '';
        $senderId = MAMBO_SENDER_ID ?? '';
        $baseUrl  = MAMBO_BASE_URL  ?? '';

        if (empty($apiToken) || empty($baseUrl)) {
            self::apiLog("❌ Missing MAMBO_API_TOKEN or MAMBO_BASE_URL");
            return false;
        }

        $url = rtrim($baseUrl, '/') . '/sms/single';

        // ⚠️ FIELD ORDER MATTERS — matches Mambo docs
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
                $msgId = $data['message_id'] ?? $data['sms_parts'] ?? 'n/a';
                self::apiLog("✅ SENT to $phone (id: $msgId)");
                return true;
            }
            self::apiLog("⚠️  HTTP $httpCode but success flag missing");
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

    /**
     * Append a line to logs/sms-api.log
     */
    private static function apiLog($line) {
        $logFile = __DIR__ . '/../logs/sms-api.log';
        $logDir  = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        @file_put_contents(
            $logFile,
            '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n",
            FILE_APPEND
        );
    }

    /**
     * Send a raw text message (used for notifications)
     */
    public static function sendRaw($phone, $message) {
        $phone = self::formatPhoneNumber($phone);
        if (!$phone) return false;
        
        // Log the raw message
        $logFile = __DIR__ . '/../logs/sms.log';
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        
        $entry = "========================================\n";
        $entry .= "📱 SMS NOTIFICATION\n";
        $entry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $entry .= "Phone: $phone\n";
        $entry .= "Message: $message\n";
        $entry .= "========================================\n\n";
        @file_put_contents($logFile, $entry, FILE_APPEND);

        return self::sendViaMambo($phone, $message);
    }

}
