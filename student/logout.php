<?php
// ============================================
// LOGOUT HANDLER
// ============================================

session_start();

// Determine which login page to redirect to
$is_student = isset($_SESSION['role']) && $_SESSION['role'] === 'student';

// Clear all session variables
$_SESSION = array();

// Delete session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect to the appropriate login page
header('Location: ' . ($is_student ? 'login.php' : 'staff-login.php'));
exit();
