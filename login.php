<?php
// ============================================
// STUDENT LOGIN GATEWAY — Glassmorphism
// Students log in with EMAIL or PHONE + password
// ============================================

require_once 'config/database.php';
require_once 'includes/security.php';
require_once 'includes/auth_functions.php';
require_once 'includes/rate_limit.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Skip auto-redirect when arriving right after logout
if (!isset($_GET['loggedout']) && isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'student') {
    header('Location: student/dashboard.php');
    exit();
}

$error = '';
$info  = '';
$rate_lock = 0;             // seconds remaining if currently locked
$rate_lock_id = '';         // the identifier that was checked
$identifier = '';

if (isset($_GET['registered'])) $info = 'Account created! Please verify your email and phone.';
if (isset($_GET['reset']))      $info = 'Password reset successfully! Please login.';
if (isset($_GET['timeout']))    $error = 'Your session expired. Please login again.';
if (isset($_GET['loggedout']))  $info  = 'You have been logged out. See you soon!';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
    $identifier = trim($_POST['identifier'] ?? '');
    $client_ip  = RateLimit::clientIp();

    // ── Rate-limit gate ──
    if ($identifier !== '' && RateLimit::isLocked($pdo, $identifier, 'student', $client_ip)) {
        $rate_lock    = RateLimit::secondsUntilUnlock($pdo, $identifier, 'student', $client_ip);
        $rate_lock_id = $identifier;
    } else {
    $password   = $_POST['password'] ?? '';

    if (empty($identifier) || empty($password)) {
        $error = 'Please fill in both email/phone and password.';
    } else {
        // Fresh student trying to register: name + student ID?
        $looksLikeNameId = (strpos($identifier, '|') !== false);

        if ($looksLikeNameId) {
            $student_data = Auth::authenticateStudent($pdo, $identifier);
            if ($student_data['status'] === 'pending_creation') {
                $_SESSION['auth_identifier'] = $student_data['student']['auth_identifier'] ?? $identifier;
                $_SESSION['student_data']    = $student_data['student'];
                session_write_close();
                header('Location: auth/verify_identity.php');
                exit();
            }
            $error = 'No pre-approved record found. Contact administration.';
            RateLimit::recordFailure($pdo, $identifier, 'student', $client_ip);
            $remaining = RateLimit::attemptsRemaining($pdo, $identifier, 'student', $client_ip);
            if ($remaining > 0) $error .= ' (' . $remaining . ' attempt' . ($remaining === 1 ? '' : 's') . ' remaining)';
        } else {
            // Email or phone + password
            $data = Auth::authenticateStudentByContact($pdo, $identifier);

            if ($data['status'] !== 'exists') {
                $error = $data['message'] ?? 'No account found. Please register.';
                RateLimit::recordFailure($pdo, $identifier, 'student', $client_ip);
            } else {
                $user = $data['user'];
                $student = $data['student'];

                if (!password_verify($password, $user['password'])) {
                    $error = 'Invalid password. Please try again.';
                    RateLimit::recordFailure($pdo, $identifier, 'student', $client_ip);
                    $remaining = RateLimit::attemptsRemaining($pdo, $identifier, 'student', $client_ip);
                    if ($remaining > 0) $error .= ' (' . $remaining . ' attempt' . ($remaining === 1 ? '' : 's') . ' remaining)';
                } else {
                    $_SESSION['user_id']       = $user['id'];
                    $_SESSION['role']          = 'student';
                    $_SESSION['student_id']    = $student['id'];
                    $_SESSION['full_name']     = $student['full_name'];
                    $_SESSION['login_time']    = time();
                    $_SESSION['last_activity'] = time();
                    session_write_close();

                    RateLimit::clear($pdo, $identifier, 'student', $client_ip);

                    if ($user['verification_status'] !== 'ACTIVE') {
                        header('Location: verify-student.php');
                        exit();
                    }
                    header('Location: student/dashboard.php');
                    exit();
                }
            }
        }
    }
    }
    }
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Login - DBKIITEC Hostel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/glass-auth.css">
<script src="/hostel_system/assets/js/glass-theme.js"></script>

<style id="dark-mode-blue-override">
    /* 
     * This only applies when data-theme="dark". 
     * Light mode remains exactly as it was in the original CSS.
     */
    [data-theme="dark"] body.ga-page {
        background: linear-gradient(135deg, #011526 0%, #042a4a 50%, #001a33 100%) !important;
    }
    
    [data-theme="dark"] body.ga-page::before {
        background: radial-gradient(circle at 50% 0%, rgba(0, 150, 255, 0.25) 0%, transparent 60%) !important;
    }
    
    [data-theme="dark"] body.ga-page::after {
        background: radial-gradient(circle at 100% 100%, rgba(0, 50, 100, 0.4) 0%, transparent 60%) !important;
    }
    
    /* Make the glass card look like dark blue glass */
    [data-theme="dark"] .ga-card {
        background: linear-gradient(145deg, rgba(10, 30, 60, 0.7), rgba(5, 15, 30, 0.5)) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
        box-shadow: 0 30px 70px -15px rgba(0, 0, 0, 0.8) !important;
    }
    
    /* Change the accent buttons and badges to blue */
    [data-theme="dark"] .ga-btn { 
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%) !important; 
        box-shadow: 0 14px 30px -10px rgba(37, 99, 235, 0.85) !important;
    }
    
    [data-theme="dark"] .ga-badge { 
        background: linear-gradient(135deg, rgba(59, 130, 246, 0.8), rgba(37, 99, 235, 0.6)) !important; 
    }
    
    [data-theme="dark"] .ga-logo-icon {
        background: linear-gradient(135deg, #3b82f6, #2563eb) !important;
    }
</style>
</head>
<body class="ga-page">

<div class="ga-card">
    <!-- LEFT: image visual -->
    <div class="ga-visual">
        <img src="/hostel_system/assets/images/login-hero.jpeg" alt="DBKIITEC Hostel">
        <div class="ga-visual-text">
            <h2>DBKIITEC Hostel</h2>
            <p>Comfortable living, modern management</p>
        </div>
    </div>

    <!-- RIGHT: form -->
    <div class="ga-form-panel">
        <div class="ga-logo" style="display: flex; align-items: center; gap: 12px; margin-bottom: 24px;">
            <img src="/hostel_system/assets/images/donbosco-logo.png" alt="Don Bosco" style="width: 75px; height: 75px; border-radius: 50%; object-fit: cover; box-shadow: 0 4px 12px rgba(0,0,0,0.15);">
            <div class="ga-logo-text" style="font-size: 22px; font-weight: 800; color: var(--text-primary); line-height: 1.1;">Don Bosco Hostel</div>
        </div>

        <h1 class="ga-title">Welcome back</h1>
        <p class="ga-subtitle">Sign in with your email or phone</p>

        

        <?php if ($error): ?>
            <div class="ga-alert ga-alert-error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>
        <?php if ($info): ?>
            <div class="ga-alert ga-alert-success">
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo htmlspecialchars($info); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($rate_lock > 0): ?>
            <div id="rate-lock-banner" class="ga-alert ga-alert-error" style="display:flex; align-items:flex-start; gap:10px;">
                <i class="fa-solid fa-lock" style="margin-top:3px;"></i>
                <div>
                    <strong>Account temporarily locked.</strong><br>
                    Too many failed attempts. Try again in
                    <span id="rate-countdown" style="font-weight:800;">--:--</span>.
                </div>
            </div>
            <script>
            (function() {
                var s = <?php echo (int)$rate_lock; ?>;
                var el = document.getElementById('rate-countdown');
                if (!el) return;
                function tick() {
                    if (s <= 0) { location.reload(); return; }
                    var m = Math.floor(s/60), x = s%60;
                    el.textContent = m + ':' + (x < 10 ? '0' : '') + x;
                    s--;
                }
                tick();
                setInterval(tick, 1000);
            })();
            </script>
            <?php endif; ?>
<form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <div class="ga-field">
                <label class="ga-field-label">Email or Phone</label>
                <div class="ga-input-wrap">
                    <i class="fa-solid fa-envelope"></i>
                    <input type="text" name="identifier"
                           placeholder="you@example.com or 0759 123 456"
                           value="<?php echo htmlspecialchars($identifier); ?>"
                           required autofocus>
                </div>
                <div class="ga-helper">
                    <i class="fa-solid fa-circle-info"></i>
                    New here? Enter your name + student ID to register.
                </div>
            </div>

            <div class="ga-field">
                <label class="ga-field-label">Password</label>
                <div class="ga-input-wrap">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" name="password" id="gaPw" placeholder="Enter your password" required>
                    <button type="button" class="ga-toggle-pw" onclick="gaTogglePw('gaPw', this)">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="ga-btn">
                <i class="fa-solid fa-right-to-bracket"></i> Sign In
            </button>
        </form>

        <div class="ga-center" style="margin-top:14px;">
            <a href="forgot-password.php" class="ga-link">
                <i class="fa-solid fa-key"></i> Forgot password?
            </a>
        </div>

        <div class="ga-divider"><span>New student?</span></div>

        <a href="auth/verify_identity.php" class="ga-btn-outline">
            <i class="fa-solid fa-user-plus"></i> Create Account
        </a>

        
            
    <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid rgba(0,0,0,0.1);">
        <a href="staff-login.php">
                <i class="fa-solid fa-user-tie"></i> Go to Staff Login
            </a>
    </div>
        </div>
    </div>
</div>

<script>
function gaTogglePw(id, btn) {
    const f = document.getElementById(id);
    const i = btn.querySelector('i');
    if (f.type === 'password') {
        f.type = 'text';
        i.classList.replace('fa-eye','fa-eye-slash');
    } else {
        f.type = 'password';
        i.classList.replace('fa-eye-slash','fa-eye');
    }
}
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
