<?php
// ============================================
// CENTRAL AUTHENTICATION CHECK
// Loads everything a protected page needs:
//   - database connection ($pdo)
//   - role-specific session
//   - Security class (CSRF, hashing, validation)
//   - Auth class (login helpers)
//   - $csrf_token convenience variable
//
// Usage in any protected page:
//   require_once '../config/auth_check.php';
//   protectPage('admin');   // or 'matron','patron','student'
// ============================================

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth_functions.php';

/**
 * Protect a page — verifies the user has the correct role session
 *
 * @param string $required_role 'admin' | 'matron' | 'patron' | 'student'
 */
function protectPage($required_role) {

    // ── Enforce no-cache headers (prevents browser Back from showing stale pages)
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
    }

    // Login URL — always absolute from web root
    $login_url = '/hostel_system/login.php';

    // Start the correct role-specific session
    startRoleSession($required_role);

    // Apply no-cache headers (prevents back-button role confusion)
    noCacheHeaders();

    // Validate session belongs to this role, not timed out, has user_id
    requireRole($required_role, $login_url);

    // Extra checks for student role
    global $pdo;
    if ($required_role === 'student') {
        if (!isset($_SESSION['user_id'])) {
            session_destroy();
            header('Location: ' . $login_url);
            exit();
        }

        $stmt = $pdo->prepare("SELECT id, is_blocked FROM students WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $student = $stmt->fetch();

        if (!$student) {
            session_destroy();
            header('Location: ' . $login_url);
            exit();
        }
    }

    // Convenience: make $csrf_token available to every protected page.
    // Safe to regenerate — returns the existing token if one already exists.
    if (!isset($GLOBALS['csrf_token'])) {
        $GLOBALS['csrf_token'] = Security::generateCSRFToken();
    }
}
