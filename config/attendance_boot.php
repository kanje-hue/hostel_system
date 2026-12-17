<?php
// ============================================================
// ATTENDANCE MODULE BOOTSTRAP — v3
// Robust role detection:
//   1. Check session cookies (most recently active first)
//   2. If only one staff cookie has a valid session, use it
//   3. Only fall back to admin as a last resort
// ============================================================

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session_config.php';

$__att_script = $_SERVER['SCRIPT_NAME'] ?? '';
$__att_role   = null;

// ─── 1. Path-based hints ───
if (strpos($__att_script, '/admin/')    !== false) $__att_role = 'admin';
elseif (strpos($__att_script, '/matron/')  !== false) $__att_role = 'matron';
elseif (strpos($__att_script, '/patron/')  !== false) $__att_role = 'patron';
elseif (strpos($__att_script, '/student/') !== false) $__att_role = 'student';

// ─── 2. Detect the role from the session cookies ───
// Each probe opens ONE role's session using that role's own cookie id, reads it and
// closes it. (The old loop reused the previous session id after session_name() changed,
// so a stale cookie could make a valid login look empty.)
if (!function_exists('att_session_id')) {
    function att_session_id($role) {
        $v = $_COOKIE['HOSTELMS_' . strtoupper($role) . '_SESS'] ?? '';
        return preg_match('/^[A-Za-z0-9,-]{16,128}$/', $v) ? $v : '';
    }
}
if (!function_exists('att_probe_session')) {
    function att_probe_session($role) {
        $sid = att_session_id($role);
        if ($sid === '') return [];
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        session_name('HOSTELMS_' . strtoupper($role) . '_SESS');
        session_id($sid);
        @session_start(['read_and_close' => true]);
        $d = (isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : [];
        $_SESSION = [];
        return $d;
    }
}

if ($__att_role === null && (
        strpos($__att_script, '/attendance/') !== false ||
        strpos($__att_script, '/api/') !== false)) {

    $__order = ['matron', 'patron', 'admin', 'student'];
    $__last  = $_COOKIE['HOSTELMS_LAST_ROLE'] ?? '';
    if (in_array($__last, $__order, true)) array_unshift($__order, $__last);

    foreach ($__order as $__r) {
        $__d = att_probe_session($__r);
        if (!empty($__d['user_id']) && ($__d['role'] ?? '') === $__r) { $__att_role = $__r; break; }
    }
    if ($__att_role === null) $__att_role = 'admin';
}
if ($__att_role === null) $__att_role = 'admin';

// ─── 3. Start the chosen session with that role's own cookie id ───
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
session_name('HOSTELMS_' . strtoupper($__att_role) . '_SESS');
session_id(att_session_id($__att_role));
session_start();
if (!empty($_SESSION['user_id'])) {
    @setcookie('HOSTELMS_LAST_ROLE', $__att_role, ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
}

// ─── 4. Auth check ───
$__is_ajax = (
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
) || (
    isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false
) || (
    strpos($__att_script, '/api/') !== false
);

if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    if ($__is_ajax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Not authenticated', 'redirect' => '/hostel_system/login.php']);
        exit();
    }
    if (in_array($__att_role, ['admin','matron','patron'], true)) {
        header('Location: /hostel_system/staff-login.php?timeout=1&role=' . urlencode($__att_role));
    } else {
        header('Location: /hostel_system/login.php?timeout=1');
    }
    exit();
}

// ─── 5. Helpers ───
if (!function_exists('att')) {
    function att($name) { return 'att_' . $name; }
}

if (!function_exists('studentLeaderInfo')) {
    function studentLeaderInfo(PDO $pdo, int $user_id): ?array {
        try {
            $sql = "SELECT gl.group_id, gl.leader_type, g.name AS group_name
                    FROM att_students s
                    JOIN att_group_leaders gl ON gl.student_id = s.id
                    JOIN att_groups g          ON g.id = gl.group_id
                    WHERE s.hostel_user_id = ?
                    LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$user_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) {
            error_log("studentLeaderInfo error: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('getCurrentAdmin')) {
    function getCurrentAdmin(): ?array {
        global $pdo;
        if (empty($_SESSION['user_id'])) return null;
        $stmt = $pdo->prepare("SELECT id, username, email, role FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$u) return null;
        return [
            'id'       => $u['id'],
            'username' => $u['username'],
            'email'    => $u['email'],
            'role'     => $u['role'],
        ];
    }
}

if (!function_exists('attCurrentRole')) {
    function attCurrentRole(): string { return $_SESSION['role'] ?? 'guest'; }
}

// ─── 6. Load DB bridge ───
if (!function_exists('getConnection')) {
    function getConnection() {
        global $conn;
        return $conn;
    }
}

require_once __DIR__ . '/attendance_db_bridge.php';
