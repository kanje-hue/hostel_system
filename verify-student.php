<?php
// ============================================
// VERIFY ACCOUNT — Email + Phone (Glassmorphism)
// Inline OTP — no modal that can fail to open
// ============================================

require_once 'config/database.php';
require_once 'includes/auth_functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT u.*, s.full_name FROM users u LEFT JOIN students s ON s.user_id = u.id WHERE u.id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

if ($user['verification_status'] === 'ACTIVE') {
    header('Location: student/dashboard.php');
    exit();
}

$email_verified = (int)$user['is_email_verified'] === 1;
$phone_verified = (int)$user['is_phone_verified'] === 1;
$user_phone = $user['phone'];
$user_email = $user['email'];
$display_name = $user['full_name'] ?? $user['username'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify Account - DBKIITEC Hostel</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/hostel_system/assets/css/glass-auth.css">
<script src="/hostel_system/assets/js/glass-theme.js"></script>
</head>
<body class="ga-page">

<div class="verify-wrap">
    <div class="verify-head">
        <h1>Verify Your Account</h1>
        <p>Hello, <strong><?php echo htmlspecialchars($display_name); ?></strong>! Complete both to unlock your dashboard.</p>

        <div class="progress-row">
            <div class="progress-pill done"><i class="fa-solid fa-check"></i> Registered</div>
            <div class="progress-pill active"><i class="fa-solid fa-shield-halved"></i> Verifying</div>
            <div class="progress-pill"><i class="fa-solid fa-user-check"></i> Profile</div>
            <div class="progress-pill"><i class="fa-solid fa-bed"></i> Book Room</div>
        </div>
    </div>

    <div class="success-banner" id="successBanner">
        <i class="fa-solid fa-circle-check"></i>
        <h2>Both Verifications Complete!</h2>
        <p>Redirecting you to complete your profile...</p>
    </div>

    <div class="verify-cards">

        <!-- EMAIL CARD -->
        <div class="v-card <?php echo $email_verified ? 'verified' : 'pending'; ?>" id="emailCard">
            <div class="v-icon"><i class="fa-solid <?php echo $email_verified ? 'fa-envelope-circle-check' : 'fa-envelope'; ?>"></i></div>
            <h3>Email Verification</h3>
            <div class="v-contact"><?php echo htmlspecialchars($user_email); ?></div>
            <div class="v-badge <?php echo $email_verified ? 'verified' : 'pending'; ?>" id="emailBadge">
                <?php echo $email_verified ? '<i class="fa-solid fa-check"></i> Verified' : '<i class="fa-solid fa-clock"></i> Pending'; ?>
            </div>

            <?php if (!$email_verified): ?>
                <button class="v-btn" id="sendEmailBtn" onclick="sendEmail()">
                    <i class="fa-solid fa-paper-plane"></i> Send Verification Email
                </button>
                <div id="emailMsg" class="otp-msg" style="margin-top:12px;"></div>
                <div style="font-size:12px; color:var(--ga-text-muted); text-align:center; margin-top:8px;">
                    Check your inbox and click the link.
                </div>
            <?php else: ?>
                <div style="font-weight:800; font-size:15px; text-align:center;">
                    <i class="fa-solid fa-circle-check"></i> Email Verified
                </div>
            <?php endif; ?>
        </div>

        <!-- PHONE CARD -->
        <div class="v-card <?php echo $phone_verified ? 'verified' : 'pending'; ?>" id="phoneCard">
            <div class="v-icon"><i class="fa-solid <?php echo $phone_verified ? 'fa-mobile-screen-button' : 'fa-mobile-screen'; ?>"></i></div>
            <h3>Phone Verification</h3>
            <div class="v-contact"><?php echo htmlspecialchars($user_phone); ?></div>
            <div class="v-badge <?php echo $phone_verified ? 'verified' : 'pending'; ?>" id="phoneBadge">
                <?php echo $phone_verified ? '<i class="fa-solid fa-check"></i> Verified' : '<i class="fa-solid fa-clock"></i> Pending'; ?>
            </div>

            <?php if (!$phone_verified): ?>
                <button class="v-btn" id="sendPhoneBtn" onclick="sendSms()">
                    <i class="fa-solid fa-comment-sms"></i> Send SMS Code
                </button>

                <!-- INLINE OTP INPUT (hidden until SMS sent) -->
                <div class="otp-inline" id="otpBlock">
                    <div class="otp-inline-title"><i class="fa-solid fa-key"></i> Enter the 6-digit code</div>
                    <div class="otp-row">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="0" autofocus>
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="1">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="2">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="3">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="4">
                        <input type="text" class="otp-box" maxlength="1" inputmode="numeric" data-i="5">
                    </div>
                    <div class="otp-msg" id="otpMsg"></div>
                    <button class="v-btn" id="verifyOtpBtn" onclick="submitOtp()" disabled>
                        <i class="fa-solid fa-check"></i> Verify Code
                    </button>
                    <div class="otp-timer" id="otpTimer"></div>
                </div>
            <?php else: ?>
                <div style="font-weight:800; font-size:15px; text-align:center;">
                    <i class="fa-solid fa-circle-check"></i> Phone Verified
                </div>
            <?php endif; ?>
        </div>

    </div>

    <div class="verify-foot">
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</div>

<script>
const USER_PHONE = <?php echo json_encode($user_phone); ?>;

// ═══════════════════════════════════
// Email
// ═══════════════════════════════════
async function sendEmail() {
    const btn = document.getElementById('sendEmailBtn');
    const msg = document.getElementById('emailMsg');
    btn.disabled = true;
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="fa-solid fa-spinner ga-spin"></i> Sending...';
    msg.textContent = '';
    msg.className = 'otp-msg';

    try {
        const r = await fetch('api/send-email-verification.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({}) });
        const d = await r.json();
        if (d.success) {
            msg.textContent = '✅ Email sent! Check your inbox.';
            msg.className = 'otp-msg ok';
            btn.innerHTML = '<i class="fa-solid fa-check"></i> Email Sent';
        } else {
            msg.textContent = d.error || 'Failed to send email';
            msg.className = 'otp-msg err';
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    } catch (e) {
        msg.textContent = 'Network error';
        msg.className = 'otp-msg err';
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

// ═══════════════════════════════════
// Phone
// ═══════════════════════════════════
let otpTimer = null;

async function sendSms() {
    const btn = document.getElementById('sendPhoneBtn');
    btn.disabled = true;
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="fa-solid fa-spinner ga-spin"></i> Sending...';

    try {
        const r = await fetch('api/send-sms-verification.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({}) });
        const d = await r.json();
        if (d.success) {
            document.getElementById('otpBlock').classList.add('show');
            btn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Resend Code';
            btn.disabled = false;
            document.querySelector('.otp-box[data-i="0"]').focus();
            startTimer(d.expires_at);
        } else {
            alert(d.error || 'Failed to send SMS');
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    } catch (e) {
        alert('Network error');
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

function startTimer(expiresAtStr) {
    if (otpTimer) clearInterval(otpTimer);
    const endsAt = new Date(expiresAtStr.replace(' ', 'T')).getTime();
    const el = document.getElementById('otpTimer');
    function tick() {
        const left = endsAt - Date.now();
        if (left <= 0) {
            clearInterval(otpTimer);
            el.textContent = '⚠️ Code expired. Please resend.';
            el.style.color = 'var(--ga-danger)';
            document.getElementById('verifyOtpBtn').disabled = true;
            return;
        }
        const m = Math.floor(left/60000), s = Math.floor((left%60000)/1000);
        el.textContent = 'Expires in ' + m + ':' + String(s).padStart(2,'0');
        el.style.color = '';
    }
    tick();
    otpTimer = setInterval(tick, 1000);
}

// OTP box navigation
const otpBoxes = document.querySelectorAll('.otp-box');
otpBoxes.forEach((box, i) => {
    box.addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g,'');
        if (this.value && i < otpBoxes.length - 1) otpBoxes[i+1].focus();
        updateVerifyBtn();
    });
    box.addEventListener('keydown', function(e) {
        if (e.key === 'Backspace' && !this.value && i > 0) otpBoxes[i-1].focus();
    });
    box.addEventListener('paste', function(e) {
        e.preventDefault();
        const t = (e.clipboardData || window.clipboardData).getData('text').replace(/[^0-9]/g,'').slice(0,6);
        t.split('').forEach((c, idx) => { if (otpBoxes[idx]) otpBoxes[idx].value = c; });
        otpBoxes[Math.min(t.length, 5)].focus();
        updateVerifyBtn();
    });
});

function updateVerifyBtn() {
    const code = Array.from(otpBoxes).map(b => b.value).join('');
    document.getElementById('verifyOtpBtn').disabled = code.length !== 6;
}

async function submitOtp() {
    const code = Array.from(otpBoxes).map(b => b.value).join('');
    if (code.length !== 6) return;

    const btn = document.getElementById('verifyOtpBtn');
    const msg = document.getElementById('otpMsg');
    btn.disabled = true;
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="fa-solid fa-spinner ga-spin"></i> Verifying...';
    msg.textContent = '';
    msg.className = 'otp-msg';

    try {
        const r = await fetch('api/verify-phone.php', {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ phone: USER_PHONE, otp: code })
        });
        const d = await r.json();
        if (d.success) {
            msg.textContent = '✅ Phone verified!';
            msg.className = 'otp-msg ok';
            const card = document.getElementById('phoneCard');
            card.classList.remove('pending'); card.classList.add('verified');
            document.getElementById('phoneBadge').className = 'v-badge verified';
            document.getElementById('phoneBadge').innerHTML = '<i class="fa-solid fa-check"></i> Verified';
            document.getElementById('otpBlock').style.display = 'none';
            document.getElementById('sendPhoneBtn').style.display = 'none';
            const done = document.createElement('div');
            done.style = 'font-weight:800; font-size:15px; text-align:center;';
            done.innerHTML = '<i class="fa-solid fa-circle-check"></i> Phone Verified';
            card.appendChild(done);
            checkAllVerified();
        } else {
            msg.textContent = d.error || 'Invalid code';
            msg.className = 'otp-msg err';
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    } catch (e) {
        msg.textContent = 'Network error';
        msg.className = 'otp-msg err';
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

function checkAllVerified() {
    const e = document.getElementById('emailCard').classList.contains('verified');
    const p = document.getElementById('phoneCard').classList.contains('verified');
    if (e && p) {
        document.getElementById('successBanner').classList.add('show');
        setTimeout(() => window.location.href = 'student/complete_profile.php', 2500);
    }
}

// Poll every 5s to auto-detect email verification (user may click link in another tab)
setInterval(async () => {
    try {
        const r = await fetch('api/check-verification.php');
        const d = await r.json();
        if (d.email_verified && !document.getElementById('emailCard').classList.contains('verified')) {
            window.location.reload();
        }
    } catch(e) {}
}, 5000);
</script>
</body>
</html>
