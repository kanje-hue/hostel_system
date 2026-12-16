<?php
// ============================================
// FORGOT PASSWORD — Two-step flow (Glassmorphism)
// Step 1: enter email/phone → send link or OTP
// Step 2 (phone only): enter OTP + new password
// ============================================
require_once 'config/database.php';
require_once 'includes/security.php';
require_once 'includes/password_reset.php';
require_once 'includes/rate_limit.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_GUEST_SESS');
    session_start();
}

$error = '';
$success = '';
$rate_lock = 0;
$rate_lock_id = '';
$tab = $_POST['tab'] ?? $_GET['tab'] ?? 'email';
$step = $_POST['step'] ?? '1';   // 1 = request, 2 = verify OTP
$identifier = '';

// ---------- STEP 2 — phone OTP verify + password reset ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
    $error = 'Security check failed. Please refresh and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === '2' && $tab === 'phone') {
    $identifier = trim($_POST['identifier'] ?? '');  // phone
    $otp = preg_replace('/[^0-9]/', '', $_POST['otp'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($otp) !== 6) {
        $error = 'Please enter the 6-digit code.';
    } elseif (strlen($new_password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($new_password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $pwErrors = Security::validatePasswordStrength($new_password);
        if (!empty($pwErrors)) {
            $error = implode('<br>', $pwErrors);
        } else {
            $result = PasswordReset::resetPasswordWithOTP($pdo, $identifier, $otp, $new_password);
            if ($result['success']) {
                header('Location: login.php?reset=1');
                exit();
            } else {
                $error = $result['message'];
            }
        }
    }
}

// ---------- STEP 1 — request reset link / OTP ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === '1') {
    $client_ip = RateLimit::clientIp();
    if ($identifier !== '' && RateLimit::isLocked($pdo, $identifier, 'reset', $client_ip)) {
        $rate_lock = RateLimit::secondsUntilUnlock($pdo, $identifier, 'reset', $client_ip);
        $step = '1'; // stay on step 1
    } else {
    $identifier = trim($_POST['identifier'] ?? '');

    if (empty($identifier)) {
        $error = 'Please enter your ' . ($tab === 'email' ? 'email address' : 'phone number') . '.';
    } else {
        if ($tab === 'email') {
            $result = PasswordReset::requestResetByEmail($pdo, $identifier);
        } else {
            $result = PasswordReset::requestResetByPhone($pdo, $identifier);
        }

        if ($result['success']) {
            if (isset($client_ip)) RateLimit::clear($pdo, $identifier, 'reset', $client_ip);
            if ($tab === 'phone') {
                $success = 'We sent a 6-digit code to ' . htmlspecialchars($identifier) . '. Enter it below.';
                $step = '2';
            } else {
                $success = $result['message'];
            }
        } else {
            $error = $result['message'];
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
<title>Forgot Password - DBKIITEC Hostel</title>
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

        <?php if ($rate_lock > 0): ?>
            <div id="rate-lock-banner" class="ga-alert ga-alert-error" style="display:flex; align-items:flex-start; gap:10px;">
                <i class="fa-solid fa-lock" style="margin-top:3px;"></i>
                <div>
                    <strong>Too many requests.</strong><br>
                    Please wait
                    <span id="rate-countdown" style="font-weight:800;">--:--</span>
                    before trying again.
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
<?php if ($step === '2' && $tab === 'phone'): ?>

            <!-- ═══════ STEP 2 (phone) ═══════ -->
            <h1 class="ga-title">Enter Verification Code</h1>
            <p class="ga-subtitle">We sent a 6-digit code to <strong><?php echo htmlspecialchars($identifier); ?></strong></p>
            <div class="step-badge s2"><i class="fa-solid fa-shield-halved"></i> STEP 2 OF 2</div>

            <?php if ($error): ?>
                <div class="ga-alert ga-alert-error"><i class="fa-solid fa-circle-exclamation"></i> <span><?php echo $error; ?></span></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="ga-alert ga-alert-success"><i class="fa-solid fa-circle-check"></i> <span><?php echo $success; ?></span></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="step" value="2">
                <input type="hidden" name="tab" value="phone">
                <input type="hidden" name="identifier" value="<?php echo htmlspecialchars($identifier); ?>">

                <div class="ga-field">
                    <label class="ga-field-label">6-Digit Code</label>
                    <div class="otp-row" id="otpRow">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="0" autofocus>
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="1">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="2">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="3">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="4">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="5">
                    </div>
                    <input type="hidden" name="otp" id="otpHidden">
                </div>

                <div class="ga-field">
                    <label class="ga-field-label">New Password</label>
                    <div class="ga-input-wrap">
                        <i class="fa-solid fa-lock"></i>
                        <input type="password" name="new_password" id="pw1" placeholder="New password" required>
                        <button type="button" class="ga-toggle-pw" onclick="gaTogglePw('pw1', this)"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="ga-helper"><i class="fa-solid fa-circle-info"></i> Min 8 chars, upper, lower, number & symbol</div>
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

            <div class="ga-footer">
                <a href="forgot-password.php?tab=phone"><i class="fa-solid fa-arrow-left"></i> Start Over</a>
            </div>

        <?php else: ?>

            <!-- ═══════ STEP 1 ═══════ -->
            <h1 class="ga-title">Forgot Password</h1>
            <p class="ga-subtitle">Reset via email link or SMS code</p>
            <div class="step-badge s1"><i class="fa-solid fa-key"></i> RECOVERY</div>

            <?php if ($error): ?>
                <div class="ga-alert ga-alert-error"><i class="fa-solid fa-circle-exclamation"></i> <span><?php echo $error; ?></span></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="ga-alert ga-alert-success"><i class="fa-solid fa-circle-check"></i> <span><?php echo $success; ?></span></div>
            <?php endif; ?>

            <div class="tabs">
                <button type="button" class="tab <?php echo $tab === 'email' ? 'active' : ''; ?>" onclick="switchTab('email')"><i class="fa-solid fa-envelope"></i> Email</button>
                <button type="button" class="tab <?php echo $tab === 'phone' ? 'active' : ''; ?>" onclick="switchTab('phone')"><i class="fa-solid fa-mobile-screen"></i> Phone</button>
            </div>

            <form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="step" value="1">
                <input type="hidden" name="tab" id="tabInput" value="<?php echo htmlspecialchars($tab); ?>">

                <div class="ga-field">
                    <label class="ga-field-label" id="identifierLabel"><?php echo $tab === 'email' ? 'Email Address' : 'Phone Number'; ?></label>
                    <div class="ga-input-wrap">
                        <i class="fa-solid <?php echo $tab === 'email' ? 'fa-envelope' : 'fa-mobile-screen'; ?>" id="identifierIcon"></i>
                        <input type="text" name="identifier" id="identifierField"
                               placeholder="<?php echo $tab === 'email' ? 'you@example.com' : '0759 123 456'; ?>"
                               value="<?php echo htmlspecialchars($identifier); ?>"
                               required autofocus>
                    </div>
                </div>

                <button type="submit" class="ga-btn" id="submitBtn">
                    <i class="fa-solid fa-paper-plane"></i> <span id="submitLabel">Send Reset <?php echo $tab === 'email' ? 'Link' : 'Code'; ?></span>
                </button>
            </form>

            <div class="ga-footer">
                <div style="margin-bottom:10px;">Remember your password?</div>
                <a href="login.php"><i class="fa-solid fa-arrow-left"></i> Back to Login</a>
            </div>

        <?php endif; ?>
    </div>
</div>

<script>
function switchTab(t) {
    document.getElementById('tabInput').value = t;
    document.querySelectorAll('.tab').forEach(el => el.classList.toggle('active', el.getAttribute('onclick').includes("'" + t + "'")));
    document.getElementById('identifierLabel').textContent = t === 'email' ? 'Email Address' : 'Phone Number';
    document.getElementById('identifierField').placeholder = t === 'email' ? 'you@example.com' : '0759 123 456';
    document.getElementById('identifierField').value = '';
    document.getElementById('identifierIcon').className = 'fa-solid ' + (t === 'email' ? 'fa-envelope' : 'fa-mobile-screen');
    document.getElementById('submitLabel').textContent = 'Send Reset ' + (t === 'email' ? 'Link' : 'Code');
}

function gaTogglePw(id, btn) {
    const f = document.getElementById(id);
    const i = btn.querySelector('i');
    if (f.type === 'password') { f.type = 'text'; i.classList.replace('fa-eye','fa-eye-slash'); }
    else { f.type = 'password'; i.classList.replace('fa-eye-slash','fa-eye'); }
}

// OTP boxes → hidden field
const otpBoxes = document.querySelectorAll('.otp-box');
const otpHidden = document.getElementById('otpHidden');
otpBoxes.forEach((box, i) => {
    box.addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g,'');
        if (this.value && i < otpBoxes.length - 1) otpBoxes[i+1].focus();
        updateHidden();
    });
    box.addEventListener('keydown', function(e) {
        if (e.key === 'Backspace' && !this.value && i > 0) otpBoxes[i-1].focus();
    });
    box.addEventListener('paste', function(e) {
        e.preventDefault();
        const t = (e.clipboardData || window.clipboardData).getData('text').replace(/[^0-9]/g,'').slice(0,6);
        t.split('').forEach((c, idx) => { if (otpBoxes[idx]) otpBoxes[idx].value = c; });
        otpBoxes[Math.min(t.length, 5)].focus();
        updateHidden();
    });
});
function updateHidden() {
    if (!otpHidden) return;
    otpHidden.value = Array.from(otpBoxes).map(b => b.value).join('');
}
</script>
</body>
</html>
