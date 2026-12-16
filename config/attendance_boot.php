<?php
// ============================================================
// ATTENDANCE MODULE BOOTSTRAP — v2
// Fixes: session mishandling in AJAX context
// ============================================================

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session_config.php';

// ─── 1. Which session name applies? ───
// Inspect the requested script AND the cookies so we pick ONE session.
$__att_script = $_SERVER['SCRIPT_NAME'] ?? '';

// If the request came from an AJAX/fetch (Accept: application/json or XHR), 
// look at which HOSTELMS_*_SESS cookie is present.
$__att_role = null;

// Path-based hints
if (strpos($__att_script, '/admin/')    !== false) $__att_role = 'admin';
elseif (strpos($__att_script, '/matron/')  !== false) $__att_role = 'matron';
elseif (strpos($__att_script, '/patron/')  !== false) $__att_role = 'patron';
elseif (strpos($__att_script, '/student/') !== false) $__att_role = 'student';
elseif (strpos($__att_script, '/attendance/') !== false) {
    // Attendance pages: pick whichever session cookie is present
    foreach (['admin','matron','patron','student'] as $r) {
        if (!empty($_COOKIE['HOSTELMS_' . strtoupper($r) . '_SESS'])) {
            $__att_role = $r;
            break;
        }
    }
    // If no cookie yet, default to admin (the login redirect will sort it)
    if ($__att_role === null) $__att_role = 'admin';
}

if ($__att_role === null) $__att_role = 'admin';

// ─── 2. Start exactly ONE session ───
if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_' . strtoupper($__att_role) . '_SESS');
    session_start();
}

// ─── 3. Auth check ───
// BUT: if this looks like an AJAX call and the session is empty, return JSON 401
// (not an HTML redirect — that breaks fetch parsing).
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
        header('Location: /hostel_system/staff-login.php?timeout=1');
    } else {
        header('Location: /hostel_system/login.php?timeout=1');
    }
    exit();
}

// ─── 4. Helpers ───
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

// ─── 5. Load the DB shim ───
if (!function_exists('getConnection')) {
    function getConnection() {
        global $conn;
        return $conn;
    }
}

require_once __DIR__ . '/attendance_db_bridge.php';
