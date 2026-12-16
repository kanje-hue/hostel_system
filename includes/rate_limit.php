<?php
// ============================================
// RATE LIMIT — account + per-portal IP lockout
// ============================================
// Rules:
//   • 5 failed attempts in 15 minutes on EITHER identifier OR (portal+IP) → lock
//   • Successful login clears both counters for identifier+IP+portal
//   • Fail-open on DB errors

class RateLimit {

    public const MAX_ATTEMPTS   = 5;
    public const WINDOW_MINUTES = 15;

    /** Return remaining attempts for this identifier + portal + IP. */
    public static function attemptsRemaining($pdo, $identifier, $portal, $ip) {
        try {
            $windowStart = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);

            $sql = "SELECT
                    SUM(CASE WHEN identifier = ? AND portal = ? THEN 1 ELSE 0 END) AS by_id,
                    SUM(CASE WHEN ip_address = ? AND portal = ? THEN 1 ELSE 0 END) AS by_ip
                FROM login_attempts
                WHERE success = 0 AND attempted_at >= ?
                  AND ((identifier = ? AND portal = ?) OR (ip_address = ? AND portal = ?))";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $identifier, $portal,
                $ip, $portal,
                $windowStart,
                $identifier, $portal,
                $ip, $portal
            ]);
            $row = $stmt->fetch();
            $used = max((int)$row['by_id'], (int)$row['by_ip']);
            return max(0, self::MAX_ATTEMPTS - $used);
        } catch (Exception $e) {
            error_log("RateLimit::attemptsRemaining: " . $e->getMessage());
            return self::MAX_ATTEMPTS; // fail-open
        }
    }

    /** True if identifier OR (portal+IP) is locked. */
    public static function isLocked($pdo, $identifier, $portal, $ip) {
        return self::attemptsRemaining($pdo, $identifier, $portal, $ip) <= 0;
    }

    /** Seconds until unlock. */
    public static function secondsUntilUnlock($pdo, $identifier, $portal, $ip) {
        try {
            $windowStart = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);

            $sql = "SELECT MIN(attempted_at) AS oldest
                    FROM login_attempts
                    WHERE success = 0 AND attempted_at >= ?
                      AND ((identifier = ? AND portal = ?) OR (ip_address = ? AND portal = ?))";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$windowStart, $identifier, $portal, $ip, $portal]);
            $row = $stmt->fetch();
            if (!$row || !$row['oldest']) return 0;

            if (!self::isLocked($pdo, $identifier, $portal, $ip)) return 0;

            $unlockTime = strtotime($row['oldest']) + self::WINDOW_MINUTES * 60;
            return max(0, $unlockTime - time());
        } catch (Exception $e) {
            error_log("RateLimit::secondsUntilUnlock: " . $e->getMessage());
            return 0;
        }
    }

    /** Record a failed attempt. */
    public static function recordFailure($pdo, $identifier, $portal, $ip) {
        try {
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
            $stmt = $pdo->prepare("
                INSERT INTO login_attempts (identifier, portal, ip_address, user_agent, success)
                VALUES (?, ?, ?, ?, 0)
            ");
            $stmt->execute([$identifier, $portal, $ip, $ua]);

            self::logIfNewlyLocked($pdo, $identifier, $portal, $ip);
            self::garbageCollect($pdo);
        } catch (Exception $e) {
            error_log("RateLimit::recordFailure: " . $e->getMessage());
        }
    }

    /** Clear counters after successful login (same identifier + portal + IP). */
    public static function clear($pdo, $identifier, $portal, $ip) {
        try {
            $stmt = $pdo->prepare("
                DELETE FROM login_attempts
                WHERE success = 0
                  AND (
                    (identifier = ? AND portal = ?)
                    OR (ip_address = ? AND portal = ?)
                  )
            ");
            $stmt->execute([$identifier, $portal, $ip, $portal]);
        } catch (Exception $e) {
            error_log("RateLimit::clear: " . $e->getMessage());
        }
    }

    /** Best-effort client IP. */
    public static function clientIp() {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $first = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
            return substr(trim($first), 0, 45);
        }
        return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    }

    private static function garbageCollect($pdo) {
        if (random_int(1, 10) !== 1) return;
        try {
            $cutoff = date('Y-m-d H:i:s', time() - 24 * 3600);
            $pdo->prepare("DELETE FROM login_attempts WHERE attempted_at < ?")->execute([$cutoff]);
        } catch (Exception $e) { }
    }

    private static function logIfNewlyLocked($pdo, $identifier, $portal, $ip) {
        try {
            $windowStart = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts
                WHERE success = 0 AND attempted_at >= ? AND identifier = ? AND portal = ?");
            $stmt->execute([$windowStart, $identifier, $portal]);
            $n = (int)$stmt->fetchColumn();
            if ($n === self::MAX_ATTEMPTS) {
                $line = sprintf("[%s] LOCKOUT  portal=%s  id=%s  ip=%s\n",
                    date('Y-m-d H:i:s'), $portal, $identifier, $ip);
                @file_put_contents(__DIR__ . '/../logs/rate_limit.log', $line, FILE_APPEND);
            }
        } catch (Exception $e) { }
    }
}
