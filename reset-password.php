<?php
// ============================================
// RESET PASSWORD — email token OR phone OTP (Glassmorphism)
// ============================================
require_once 'config/database.php';
require_once 'includes/security.php';
require_once 'includes/password_reset.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_GUEST_SESS');
    session_start();
}

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$type  = $_GET['type']  ?? ($_POST['mode'] ?? 'email');
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
    $mode = $_POST['mode'] ?? 'email';
    $new_password = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($new_password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($new_password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $pwErrors = Security::validatePasswordStrength($new_password);
        if (!empty($pwErrors)) {
            $error = implode('<br>', $pwErrors);
        } else {
            if ($mode === 'email') {
                $result = PasswordReset::resetPasswordWithToken($pdo, $token, $new_password);
            } else {
                $phone = preg_replace('/[^0-9+]/', '', $_POST['phone'] ?? '');
                $otp   = preg_replace('/[^0-9]/', '', $_POST['otp'] ?? '');
                $result = PasswordReset::resetPasswordWithOTP($pdo, $phone, $otp, $new_password);
            }
            if ($result['success']) {
                header('Location: login.php?reset=1');
                exit();
            } else {
                $error = $result['message'];
            }
        }
    }
    }
}

// Validate email token
$token_valid = false;
if ($type === 'email' && $token) {
    $stmt = $pdo->prepare("SELECT id FROM password_resets WHERE token = ? AND type = 'email' AND is_used = 0 AND expires_at > NOW()");
    $stmt->execute([$token]);
    $token_valid = (bool)$stmt->fetch();
    if (!$token_valid && !$error) {
        $error = 'This reset link is invalid or has expired. Please request a new one.';
    }
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password - DBKIITEC Hostel</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/hostel_system/assets/css/glass-auth.css">
<script src="/hostel_system/assets/js/glass-theme.js"></script>

<style id="dark-mode-blue-override">
    /* 
     * This only applies when data-theme="dark". 
     * Light mode remains exactly as it was.
     */
    [data-theme="dark"] body.ga-page {
        background: linear-gradient(135deg, #011526 0%, #042a4a 50%, #001a33 100%) !important;
    }
    
    /* Glowing blue decorative circle at the top */
    [data-theme="dark"] body.ga-page::before {
        content: '';
        position: fixed;
        top: -15%;
        left: 50%;
        transform: translateX(-50%);
        width: 600px;
        height: 600px;
        background: radial-gradient(circle, rgba(0, 150, 255, 0.25) 0%, transparent 60%) !important;
        border-radius: 50%;
        pointer-events: none;
        z-index: 0;
    }
    
    /* Glowing blue decorative circle at the bottom right */
    [data-theme="dark"] body.ga-page::after {
        content: '';
        position: fixed;
        bottom: -15%;
        right: -10%;
        width: 500px;
        height: 500px;
        background: radial-gradient(circle, rgba(0, 100, 255, 0.15) 0%, transparent 60%) !important;
        border-radius: 50%;
        pointer-events: none;
        z-index: 0;
    }
    
    /* Dark blue frosted glass for the single card */
    [data-theme="dark"] .ga-card {
        background: linear-gradient(145deg, rgba(10, 30, 60, 0.7), rgba(5, 15, 30, 0.5)) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
        box-shadow: 0 30px 70px -15px rgba(0, 0, 0, 0.8), inset 0 1px 0 rgba(255,255,255,0.1) !important;
    }
    
    /* Change the accent buttons to blue */
    [data-theme="dark"] .ga-btn { 
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%) !important; 
        box-shadow: 0 14px 30px -10px rgba(37, 99, 235, 0.85) !important;
    }
    
    /* Change the tab active states to blue */
    [data-theme="dark"] .ga-page .tab.active {
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%) !important;
        box-shadow: 0 8px 18px -6px rgba(37, 99, 235, 0.9) !important;
    }

    /* Change the logo icon */
    [data-theme="dark"] .ga-logo-icon {
        background: linear-gradient(135deg, #3b82f6, #2563eb) !important;
    }
</style>
</head>
<body class="ga-page">

<div class="ga-card single">
    <div class="ga-form-panel">
        <div class="ga-logo">
            <div class="ga-logo-icon">H</div>
            <div class="ga-logo-text">HostelMS<sup>™</sup></div>
        </div>

        <h1 class="ga-title">Reset Password</h1>
        <p class="ga-subtitle">Choose a new password for your account</p>

        <div class="ga-badge"><i class="fa-solid fa-lock"></i> New Password</div>

        <?php if ($error): ?>
            <div class="ga-alert ga-alert-error"><i class="fa-solid fa-circle-exclamation"></i> <span><?php echo $error; ?></span></div>
        <?php endif; ?>

        <?php if ($type === 'email' && !$token_valid): ?>
            <div class="ga-alert ga-alert-info">
                <i class="fa-solid fa-circle-info"></i>
                <span>Request a new link from <a href="forgot-password.php" class="ga-link">forgot-password</a>.</span>
            </div>
        <?php else: ?>

        <form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="mode" value="<?php echo htmlspecialchars($type); ?>">
            <?php if ($type === 'email'): ?>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
            <?php endif; ?>

            <?php if ($type === 'phone'): ?>
                <div class="ga-field">
                    <label class="ga-field-label">Phone Number</label>
                    <div class="ga-input-wrap">
                        <i class="fa-solid fa-mobile-screen"></i>
                        <input type="text" name="phone" placeholder="0759 123 456" value="<?php echo htmlspecialchars($_GET['phone'] ?? ($_POST['phone'] ?? '')); ?>" required>
                    </div>
                </div>
                <div class="ga-field">
                    <label class="ga-field-label">6-Digit Code</label>
                    <div class="ga-input-wrap">
                        <i class="fa-solid fa-key"></i>
                        <input type="text" name="otp" placeholder="123456" maxlength="6" inputmode="numeric" required>
                    </div>
                </div>
            <?php endif; ?>

            <div class="ga-field">
                <label class="ga-field-label">New Password</label>
                <div class="ga-input-wrap">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" name="new_password" id="pw1" placeholder="Enter new password" required>
                    <button type="button" class="ga-toggle-pw" onclick="gaTogglePw('pw1', this)"><i class="fa-solid fa-eye"></i></button>
                </div>
                <div class="ga-helper"><i class="fa-solid fa-circle-info"></i> Min 8 chars with upper, lower, number & special</div>
            </div>

            <div class="ga-field">
                <label class="ga-field-label">Confirm Password</label>
                <div class="ga-input-wrap">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" name="confirm_password" id="pw2" placeholder="Re-enter password" required>
                    <button type="button" class="ga-toggle-pw" onclick="gaTogglePw('pw2', this)"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <button type="submit" class="ga-btn"><i class="fa-solid fa-check"></i> Reset Password</button>
        </form>

        <?php endif; ?>

        <div class="ga-footer">
            <a href="login.php"><i class="fa-solid fa-arrow-left"></i> Back to Login</a>
        </div>
    </div>
</div>

<script>
function gaTogglePw(id, btn) {
    const f = document.getElementById(id);
    const i = btn.querySelector('i');
    if (f.type === 'password') { f.type = 'text'; i.classList.replace('fa-eye','fa-eye-slash'); }
    else { f.type = 'password'; i.classList.replace('fa-eye-slash','fa-eye'); }
}
</script>
</body>
</html>
