<?php
// ============================================
// CENTRAL SESSION CONFIGURATION
// Each role gets its own session
// ============================================

/**
 * Initialize a role-specific session
 * Call this at the top of every authenticated page:
 *   require_once '../config/session_config.php';
 *   startRoleSession('admin'); // or 'matron', 'patron', 'student'
 */
function startRoleSession($role) {
    // Map role → unique session name
    $sessionNames = [
        'admin'   => 'HOSTELMS_ADMIN_SESS',
        'matron'  => 'HOSTELMS_MATRON_SESS',
        'patron'  => 'HOSTELMS_PATRON_SESS',
        'student' => 'HOSTELMS_STUDENT_SESS',
    ];

    if (!isset($sessionNames[$role])) {
        die('Invalid role: ' . htmlspecialchars($role));
    }

    // Set the session name BEFORE session_start()
    if (session_status() === PHP_SESSION_NONE) {
        session_name($sessionNames[$role]);

        // Session security settings
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.gc_maxlifetime', 3600); // 1 hour

        session_start();
    }

    // Set role in session for validation
    $_SESSION['role'] = $role;
    if (!headers_sent()) { @setcookie('HOSTELMS_LAST_ROLE', $role, ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']); }
    $_SESSION['last_activity'] = time();

    return true;
}

/**
 * Validate that the current session belongs to the expected role
 * Redirects to login if not
 */
function requireRole($role, $loginUrl = '../login.php') {
    if (session_status() === PHP_SESSION_NONE) {
        // Session wasn't started yet — that's a bug in the calling page
        header('Location: ' . $loginUrl);
        exit();
    }

    // Check 1: session belongs to this role
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== $role) {
        // Wrong role — silently redirect without destroying their session
        header('Location: ' . $loginUrl);
        exit();
    }

    // Check 2: user_id exists
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . $loginUrl);
        exit();
    }

    // Check 3: session timeout (1 hour inactivity)
    if (isset($_SESSION['last_activity'])) {
        $inactive = time() - $_SESSION['last_activity'];
        if ($inactive > 3600) {
            // Expired — destroy THIS session
            $_SESSION = [];
            session_destroy();
            header('Location: ' . $loginUrl . '?timeout=1');
            exit();
        }
    }

    // Update activity timestamp
    $_SESSION['last_activity'] = time();
}

/**
 * Prevent browser from caching authenticated pages
 * Prevents back-button from showing another role's cached page
 */
function noCacheHeaders() {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
}
