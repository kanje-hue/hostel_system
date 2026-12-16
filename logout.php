<?php
// ============================================
// LOGOUT — role-aware + back-nav safe
// ============================================
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');

require_once __DIR__ . '/config/session_config.php';

// Which portal was this logout for? (query param takes priority)
$portal = $_GET['portal'] ?? null;
$from_back = isset($_GET['from']) && $_GET['from'] === 'back';

$roles = ['admin', 'matron', 'patron', 'student'];
$found_role = $portal && in_array($portal, $roles) ? $portal : null;

// Detect role by inspecting the session cookies
foreach ($roles as $r) {
    if ($found_role && $r !== $found_role) continue; // we already know which one

    $sessionName = 'HOSTELMS_' . strtoupper($r) . '_SESS';
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_name($sessionName);
    @session_start();

    if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === $r) {
        $found_role = $r;
    } else if (!$found_role) {
        session_write_close();
        continue;
    }

    // Clear this session
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();

    if ($found_role) break;
}

// Where to send them?
if (in_array($found_role, ['admin', 'matron', 'patron'], true)) {
    header('Location: /hostel_system/staff-login.php?loggedout=1');
} elseif ($found_role === 'student') {
    header('Location: /hostel_system/login.php?loggedout=1');
} else {
    // Couldn't detect — go to student login as a safe default
    header('Location: /hostel_system/login.php?loggedout=1');
}
exit();
