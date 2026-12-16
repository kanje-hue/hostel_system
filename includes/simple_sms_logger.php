<?php
// ============================================
// SIMPLE SMS OTP LOGGER
// Writes OTPs to a simple log file
// Just like the working verification system
// ============================================

class SimpleSMSLogger {
    
    /**
     * Log an SMS OTP to the file
     * This is what the browser will read
     */
    public static function logOTP($phone, $otp, $expires_at = null) {
        if (!$expires_at) {
            $expires_at = date('Y-m-d H:i:s', time() + 900); // 15 min
        }
        
        $logFile = __DIR__ . '/../logs/sms.log';
        $logDir = dirname($logFile);
        
        // Ensure directory exists
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        
        // Format the entry exactly like your working system
        $entry = "========================================\n";
        $entry .= "📱 SMS OTP SENT\n";
        $entry .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $entry .= "Phone: {$phone}\n";
        $entry .= "OTP: {$otp}\n";
        $entry .= "Expires: " . date('H:i:s', strtotime($expires_at)) . "\n";
        $entry .= "========================================\n\n";
        
        // Write — with proper error handling
        $result = file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
        
        // Log the result to PHP error log for debugging
        if ($result === false) {
            error_log("SMS LOGGER FAILED: Could not write to $logFile");
            error_log("  - Directory writable: " . (is_writable($logDir) ? 'YES' : 'NO'));
            error_log("  - File writable: " . (file_exists($logFile) && is_writable($logFile) ? 'YES' : 'NO'));
            error_log("  - Last error: " . print_r(error_get_last(), true));
            return false;
        }
        
        error_log("SMS LOGGER SUCCESS: Wrote $result bytes to $logFile");
        return true;
    }
    
    /**
     * Get the last OTP for a phone number (for display on page)
     */
    public static function getLastOTP($phone = null) {
        $logFile = __DIR__ . '/../logs/sms.log';
        if (!file_exists($logFile)) {
            return null;
        }
        
        $content = file_get_contents($logFile);
        $blocks = explode("========================================", $content);
        
        // Reverse to get most recent first
        $blocks = array_reverse($blocks);
        
        foreach ($blocks as $block) {
            if (empty(trim($block))) continue;
            
            if (preg_match('/OTP:\s*(\d{6})/', $block, $otpMatch)) {
                $otp = $otpMatch[1];
                
                $blockPhone = null;
                if (preg_match('/Phone:\s*(\S+)/', $block, $phoneMatch)) {
                    $blockPhone = $phoneMatch[1];
                }
                
                // If phone filter matches, return this
                if (!$phone || !$blockPhone || $blockPhone === $phone) {
                    $time = null;
                    if (preg_match('/Time:\s*([\d\-\s:]+)/', $block, $timeMatch)) {
                        $time = trim($timeMatch[1]);
                    }
                    
                    return [
                        'otp' => $otp,
                        'phone' => $blockPhone,
                        'time' => $time
                    ];
                }
            }
        }
        
        return null;
    }
}
