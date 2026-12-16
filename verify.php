<?php
// ============================================
// VERIFICATION PAGE - WITH FULL DEBUGGING
// ============================================

require_once 'config/database.php';
session_start();

// Check if user is logged in
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";
$display_code = "";
$selected_type = "email";
$is_verified = false;
$debug_lines = array();

// Get student info
$stmt = $pdo->prepare("
    SELECT s.*, u.email, u.is_verified, u.phone
    FROM students s
    JOIN users u ON s.user_id = u.id
    WHERE s.user_id = ?
");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

// Check if already verified
if($student['is_verified'] == 1) {
    $_SESSION['message'] = 'Your account is already verified!';
    $_SESSION['message_type'] = 'success';
    header('Location: student/dashboard.php');
    exit();
}

// ============================================
// SEND CODE
// ============================================
if(isset($_POST['send_code'])) {
    $type = $_POST['type'] ?? 'email';
    $selected_type = $type;
    
    $code = str_pad(rand(100000, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 600);
    
    try {
        $stmt = $pdo->prepare("DELETE FROM verification_codes WHERE user_id = ? AND is_used = 0");
        $stmt->execute([$user_id]);
        
        $stmt = $pdo->prepare("
            INSERT INTO verification_codes (user_id, code, type, expires_at) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $code, $type, $expires]);
        
        $display_code = $code;
        $message = "✓ Verification code sent!";
        $message_type = "success";
        $debug_lines[] = "Code generated: $code for user: $user_id";
        $debug_lines[] = "Expires at: $expires";
        
    } catch(PDOException $e) {
        $message = "Database error: " . $e->getMessage();
        $message_type = "error";
        $debug_lines[] = "ERROR: " . $e->getMessage();
    }
}

// ============================================
// VERIFY CODE - WITH DEBUGGING
// ============================================
if(isset($_POST['verify'])) {
    $code = trim($_POST['code'] ?? '');
    $type = $_POST['type'] ?? 'email';
    $selected_type = $type;
    
    $debug_lines[] = "=== VERIFY ATTEMPT ===";
    $debug_lines[] = "Code entered: '$code'";
    $debug_lines[] = "Type: '$type'";
    $debug_lines[] = "User ID: $user_id";
    
    if(empty($code)) {
        $message = "Please enter the verification code";
        $message_type = "error";
    } elseif(strlen($code) != 6) {
        $message = "Please enter a 6-digit code";
        $message_type = "error";
    } else {
        try {
            // First, show all codes for this user
            $stmt = $pdo->prepare("
                SELECT * FROM verification_codes 
                WHERE user_id = ? 
                ORDER BY id DESC LIMIT 5
            ");
            $stmt->execute([$user_id]);
            $all_codes = $stmt->fetchAll();
            $debug_lines[] = "All codes in DB: " . count($all_codes);
            foreach($all_codes as $c) {
                $debug_lines[] = "  ID: {$c['id']}, Code: {$c['code']}, Type: {$c['type']}, Used: {$c['is_used']}, Expires: {$c['expires_at']}";
            }
            
            // Check the specific code
            $stmt = $pdo->prepare("
                SELECT * FROM verification_codes 
                WHERE user_id = ? AND code = ? AND type = ? AND is_used = 0 AND expires_at > NOW()
            ");
            $stmt->execute([$user_id, $code, $type]);
            $verification = $stmt->fetch();
            $debug_lines[] = "Specific code search: " . ($verification ? "FOUND" : "NOT FOUND");
            
            if($verification) {
                $debug_lines[] = "Found code ID: {$verification['id']}, Code: {$verification['code']}";
                
                $stmt = $pdo->prepare("UPDATE verification_codes SET is_used = 1 WHERE id = ?");
                $stmt->execute([$verification['id']]);
                
                $stmt = $pdo->prepare("UPDATE users SET is_verified = 1 WHERE id = ?");
                $stmt->execute([$user_id]);
                
                $is_verified = true;
                $_SESSION['message'] = '✅ Account verified successfully!';
                $_SESSION['message_type'] = 'success';
                
                echo '<meta http-equiv="refresh" content="2;url=student/dashboard.php">';
            } else {
                // Check if code exists but is used or expired
                $stmt = $pdo->prepare("
                    SELECT * FROM verification_codes 
                    WHERE user_id = ? AND code = ? AND type = ?
                    ORDER BY id DESC LIMIT 1
                ");
                $stmt->execute([$user_id, $code, $type]);
                $existing = $stmt->fetch();
                $debug_lines[] = "Existing code search: " . ($existing ? "FOUND" : "NOT FOUND");
                
                if($existing) {
                    $debug_lines[] = "Existing code - Used: {$existing['is_used']}, Expires: {$existing['expires_at']}";
                    if($existing['is_used'] == 1) {
                        $message = "This code has already been used. Please request a new one.";
                    } elseif(strtotime($existing['expires_at']) < time()) {
                        $message = "This code has expired. Please request a new one.";
                    } else {
                        $message = "Invalid code. Please try again.";
                    }
                } else {
                    $message = "Invalid or expired code. Please request a new one.";
                }
                $message_type = "error";
            }
        } catch(PDOException $e) {
            $message = "Database error: " . $e->getMessage();
            $message_type = "error";
            $debug_lines[] = "PDOException: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Account - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .container { display: flex; justify-content: center; align-items: center; min-height: 100vh; background: var(--bg-page); padding: 20px; }
        .card { background: var(--bg-white); border-radius: 24px; padding: 40px; max-width: 550px; width: 100%; box-shadow: var(--shadow-card); }
        .card h1 { font-size: 26px; font-weight: 800; color: var(--text-primary); text-align: center; }
        .card .subtitle { color: var(--text-muted); font-size: 14px; text-align: center; margin-bottom: 25px; }
        
        .alert { padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: rgba(0,184,148,0.1); color: #00b894; border-left: 4px solid #00b894; }
        .alert.error { background: rgba(233,69,96,0.1); color: #e94560; border-left: 4px solid #e94560; }
        
        .code-display {
            background: var(--purple-pale);
            border: 3px solid var(--purple-main);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            margin: 15px 0;
        }
        .code-display .label { font-size: 13px; color: var(--text-muted); }
        .code-display .code {
            font-size: 44px;
            font-weight: 800;
            color: var(--purple-main);
            letter-spacing: 12px;
            font-family: 'Courier New', monospace;
            padding: 10px 0;
        }
        
        .code-input-group {
            display: flex;
            gap: 10px;
            justify-content: center;
            margin: 20px 0;
        }
        .code-input {
            width: 50px;
            height: 60px;
            text-align: center;
            font-size: 24px;
            font-weight: 700;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            background: var(--bg-page);
            color: var(--text-primary);
        }
        .code-input:focus {
            border-color: var(--purple-main);
            outline: none;
            box-shadow: 0 0 0 4px rgba(123,63,228,0.1);
        }
        .type-selector {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        .type-btn {
            flex: 1;
            padding: 12px;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            background: transparent;
            cursor: pointer;
            font-weight: 600;
            color: var(--text-primary);
        }
        .type-btn.active {
            border-color: var(--purple-main);
            background: var(--purple-pale);
            color: var(--purple-main);
        }
        .btn-verify {
            width: 100%;
            padding: 16px;
            background: var(--grad-dark);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 17px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-verify:disabled { opacity: 0.6; cursor: not-allowed; }
        .btn-verify:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(123,63,228,0.3); }
        .btn-send {
            width: 100%;
            padding: 14px;
            background: transparent;
            color: var(--purple-main);
            border: 2px solid var(--purple-main);
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 10px;
        }
        .btn-send:hover { background: var(--purple-main); color: white; }
        
        .verified-success {
            background: rgba(0,184,148,0.15);
            border: 2px solid #00b894;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            margin: 15px 0;
        }
        .verified-success i { font-size: 48px; color: #00b894; display: block; margin-bottom: 10px; }
        .verified-success h3 { color: #00b894; margin: 0; }
        
        .back-link { text-align: center; margin-top: 18px; }
        .back-link a { color: var(--purple-main); text-decoration: none; font-weight: 600; }
        .contact-info {
            background: var(--bg-page);
            padding: 12px 16px;
            border-radius: 10px;
            margin: 10px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
        }
        .contact-info .label { color: var(--text-muted); }
        .contact-info .value { font-weight: 600; color: var(--text-primary); }
        
        .test-notice {
            background: rgba(253,203,110,0.15);
            border: 1px solid #fdcb6e;
            border-radius: 12px;
            padding: 12px 16px;
            margin: 10px 0;
            font-size: 13px;
            color: #856404;
        }
        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-bottom: 20px;
        }
        .step {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
        }
        .step .num {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }
        .step.done .num { background: #00b894; color: white; }
        .step.active .num { background: var(--purple-main); color: white; }
        .step.pending .num { background: var(--bg-page); color: var(--text-muted); }
        
        .debug-section {
            background: #1a1a2e;
            color: #00ff00;
            padding: 15px;
            border-radius: 8px;
            font-size: 12px;
            font-family: monospace;
            margin-top: 15px;
            max-height: 300px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-break: break-all;
            display: none;
        }
        .debug-section.show { display: block; }
        .debug-toggle {
            background: transparent;
            border: 1px solid var(--border-color);
            color: var(--text-muted);
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 11px;
            cursor: pointer;
            margin-top: 10px;
        }
        .debug-toggle:hover {
            border-color: var(--purple-main);
            color: var(--purple-main);
        }
        .debug-section .line { padding: 2px 0; border-bottom: 1px solid rgba(0,255,0,0.1); }
        .debug-section .line.error { color: #ff6b6b; }
        .debug-section .line.success { color: #51cf66; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <h1><i class="fa-solid fa-shield-halved" style="color: var(--purple-main);"></i> Verify Account</h1>
        <p class="subtitle">Step 2 of 4 - Verify your identity</p>

        <div class="step-indicator">
            <div class="step done"><span class="num">✓</span> Profile</div>
            <div class="step active"><span class="num">2</span> Verify</div>
            <div class="step pending"><span class="num">3</span> Rules</div>
            <div class="step pending"><span class="num">4</span> Book</div>
        </div>

        <?php if($message): ?>
            <div class="alert <?php echo $message_type; ?>"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if($is_verified): ?>
            <div class="verified-success">
                <i class="fa-solid fa-check-circle"></i>
                <h3>✅ Account Verified!</h3>
                <p>Your account has been successfully verified.</p>
                <p style="margin-top:10px; font-size:13px; color:#856404;">Redirecting to dashboard...</p>
            </div>
        <?php endif; ?>

        <?php if(!$is_verified): ?>
        <div class="test-notice">
            <i class="fa-solid fa-info-circle"></i>
            <strong>How it works:</strong> Click "Send Code" → Enter the 6-digit code → Click "Verify"
        </div>

        <div class="contact-info">
            <span class="label">📧 Email:</span>
            <span class="value"><?php echo htmlspecialchars($student['email'] ?? 'Not set'); ?></span>
        </div>
        <div class="contact-info">
            <span class="label">📱 Phone:</span>
            <span class="value"><?php echo htmlspecialchars($student['phone'] ?? 'Not set'); ?></span>
        </div>

        <?php if($display_code): ?>
            <div class="code-display">
                <div class="label">🔑 Your 6-Digit Verification Code</div>
                <div class="code"><?php echo $display_code; ?></div>
                <div style="font-size:12px; color:var(--text-muted);">Enter this code below to verify</div>
            </div>
        <?php else: ?>
            <div style="text-align:center; padding:10px; color:var(--text-muted); font-size:14px;">
                <i class="fa-regular fa-clock"></i> Click "Send Code" to get your verification code
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="type-selector">
                <button type="button" class="type-btn <?php echo $selected_type == 'email' ? 'active' : ''; ?>" data-type="email" onclick="setType('email')">
                    <i class="fa-regular fa-envelope"></i> Email
                </button>
                <button type="button" class="type-btn <?php echo $selected_type == 'phone' ? 'active' : ''; ?>" data-type="phone" onclick="setType('phone')">
                    <i class="fa-solid fa-phone"></i> Phone
                </button>
            </div>
            <input type="hidden" name="type" id="sendType" value="<?php echo $selected_type; ?>">
            <button type="submit" name="send_code" class="btn-send">
                <i class="fa-regular fa-paper-plane"></i> Send Verification Code
            </button>
        </form>

        <form method="POST" style="margin-top:20px;">
            <input type="hidden" name="type" id="verifyType" value="<?php echo $selected_type; ?>">

            <div class="code-input-group">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric" autofocus>
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
            </div>
            <input type="hidden" name="code" id="fullCode">

            <button type="submit" name="verify" class="btn-verify" id="verifyBtn" disabled>
                <i class="fa-solid fa-check"></i> Verify Code
            </button>
        </form>

        <button class="debug-toggle" onclick="toggleDebug()">
            <i class="fa-solid fa-bug"></i> Show Debug Info
        </button>
        <div class="debug-section" id="debugSection">
            <?php foreach($debug_lines as $line): ?>
                <div class="line"><?php echo htmlspecialchars($line); ?></div>
            <?php endforeach; ?>
            <?php if(empty($debug_lines)): ?>
                <div class="line">No debug info yet. Try sending a code first.</div>
            <?php endif; ?>
        </div>

        <?php endif; ?>

        <div class="back-link">
            <a href="student/dashboard.php"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        </div>
    </div>
</div>

<script>
const inputs = document.querySelectorAll('.code-input');
const fullCode = document.getElementById('fullCode');
const verifyBtn = document.getElementById('verifyBtn');

inputs.forEach((input, index) => {
    input.addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g, '');
        if (this.value.length === 1 && index < inputs.length - 1) {
            inputs[index + 1].focus();
        }
        updateFullCode();
    });
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Backspace' && this.value.length === 0 && index > 0) {
            inputs[index - 1].focus();
        }
    });
    input.addEventListener('focus', function() { this.select(); });
});

function updateFullCode() {
    let code = '';
    inputs.forEach(input => { code += input.value || ''; });
    fullCode.value = code;
    
    if (code.length === 6) {
        verifyBtn.disabled = false;
        verifyBtn.style.background = 'linear-gradient(135deg, #00b894, #00a381)';
    } else {
        verifyBtn.disabled = true;
        verifyBtn.style.background = '';
    }
}

function setType(type) {
    document.querySelectorAll('.type-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.type === type);
    });
    document.getElementById('sendType').value = type;
    document.getElementById('verifyType').value = type;
    
    inputs.forEach(input => { input.value = ''; });
    fullCode.value = '';
    verifyBtn.disabled = true;
    verifyBtn.style.background = '';
    inputs[0].focus();
}

function toggleDebug() {
    const debug = document.getElementById('debugSection');
    debug.classList.toggle('show');
}
</script>
</body>
</html>
