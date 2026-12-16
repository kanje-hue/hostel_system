<?php
// ============================================
// MODERN VERIFICATION PAGE - WITH LIGHT/DARK MODE
// ============================================

require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/services/VerificationService.php';

session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php');
    exit();
}

$userId = $_SESSION['user_id'];
$verification = new VerificationService($pdo);

// Get user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$message = '';
$error = '';
$emailSent = false;
$smsSent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_email') {
        $result = $verification->sendEmailVerification($userId);
        if ($result['success']) {
            $message = $result['message'];
            $emailSent = true;
        } else {
            $error = $result['message'];
        }
    }
    
    if ($action === 'send_sms') {
        $phone = $_POST['phone'] ?? $user['phone'];
        $result = $verification->sendSMSVerification($userId, $phone);
        if ($result['success']) {
            $message = $result['message'];
            $smsSent = true;
        } else {
            $error = $result['message'];
        }
    }
    
    if ($action === 'verify_email') {
        $token = $_POST['token'] ?? '';
        $result = $verification->verifyEmail($token);
        if ($result['success']) {
            $message = $result['message'];
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
        } else {
            $error = $result['message'];
        }
    }
    
    if ($action === 'verify_phone') {
        $phone = $_POST['phone'] ?? $user['phone'];
        $otp = $_POST['otp'] ?? '';
        $result = $verification->verifyPhone($phone, $otp);
        if ($result['success']) {
            $message = $result['message'];
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
        } else {
            $error = $result['message'];
        }
    }
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Verify Account - DBKIITEC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body>
<div class="auth-card" style="max-width: 800px; margin: 30px auto;">
    <div class="auth-form" style="padding: 40px;">
        <div class="logo">
            <div class="logo-icon">H</div>
            <span class="logo-text">HostelMS</span>
        </div>
        <h1><i class="fas fa-shield-alt" style="color: var(--purple-dark);"></i> Verify Your Account</h1>
        <p class="subtitle">Complete verification to access all features</p>

        <?php if($message): ?>
            <div class="message success"><i class="fas fa-check-circle"></i> <?php echo $message; ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="message error"><i class="fas fa-exclamation-circle"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if($user['verification_status'] === 'ACTIVE'): ?>
            <div class="verified-banner">
                <i class="fas fa-check-circle"></i>
                <h3>🎉 Account Fully Verified!</h3>
                <p>You have full access to the system.</p>
                <a href="../student/dashboard.php" class="btn-primary" style="display: inline-block; text-decoration: none; margin-top: 10px; padding: 12px 30px;">
                    <i class="fas fa-arrow-right"></i> Go to Dashboard
                </a>
            </div>
        <?php else: ?>

        <div class="status-grid">
            <div class="status-item <?php echo $user['is_email_verified'] ? 'verified' : 'pending'; ?>">
                <i class="fas <?php echo $user['is_email_verified'] ? 'fa-envelope-circle-check' : 'fa-envelope'; ?>"></i>
                <h3>Email</h3>
                <p><?php echo htmlspecialchars($user['email']); ?></p>
                <span class="badge <?php echo $user['is_email_verified'] ? 'badge-success' : 'badge-warning'; ?>">
                    <?php echo $user['is_email_verified'] ? '✅ Verified' : '⏳ Pending'; ?>
                </span>
                <?php if(!$user['is_email_verified']): ?>
                    <form method="POST" style="margin-top: 15px;">
                        <input type="hidden" name="action" value="send_email">
                        <button type="submit" class="btn-primary" style="padding: 10px 16px; font-size: 0.85rem;">
                            <i class="fas fa-paper-plane"></i> Send Email
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="status-item <?php echo $user['is_phone_verified'] ? 'verified' : 'pending'; ?>">
                <i class="fas <?php echo $user['is_phone_verified'] ? 'fa-circle-check' : 'fa-phone'; ?>"></i>
                <h3>Phone</h3>
                <p><?php echo htmlspecialchars($user['phone'] ?? 'Not set'); ?></p>
                <span class="badge <?php echo $user['is_phone_verified'] ? 'badge-success' : 'badge-warning'; ?>">
                    <?php echo $user['is_phone_verified'] ? '✅ Verified' : '⏳ Pending'; ?>
                </span>
                <?php if(!$user['is_phone_verified']): ?>
                    <form method="POST" style="margin-top: 15px;">
                        <input type="hidden" name="action" value="send_sms">
                        <input type="hidden" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                        <button type="submit" class="btn-primary" style="padding: 10px 16px; font-size: 0.85rem;">
                            <i class="fas fa-sms"></i> Send SMS
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if(!$user['is_phone_verified'] && $smsSent): ?>
        <div class="otp-section">
            <h3><i class="fas fa-key" style="color: var(--purple-dark);"></i> Enter OTP</h3>
            <p style="font-size: 14px; color: var(--text-muted);">Check your phone for the 6-digit code</p>
            <form method="POST">
                <input type="hidden" name="action" value="verify_phone">
                <input type="hidden" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                <div class="otp-input-group">
                    <div class="input-group" style="flex: 1; margin: 0;">
                        <i class="fas fa-qrcode input-icon"></i>
                        <input type="text" name="otp" placeholder="Enter 6-digit code" maxlength="6" pattern="[0-9]{6}" required>
                    </div>
                    <button type="submit" class="btn-primary" style="padding: 14px 24px; white-space: nowrap;">
                        <i class="fas fa-check"></i> Verify OTP
                    </button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if(!$user['is_email_verified'] && $emailSent): ?>
        <div class="otp-section">
            <h3><i class="fas fa-envelope" style="color: var(--purple-dark);"></i> Check Your Email</h3>
            <p style="font-size: 14px; color: var(--text-muted);">Click the verification link sent to your email</p>
            <form method="POST">
                <input type="hidden" name="action" value="verify_email">
                <div class="input-group">
                    <i class="fas fa-link input-icon"></i>
                    <input type="text" name="token" placeholder="Paste the token from email" required>
                </div>
                <button type="submit" class="btn-primary">
                    <i class="fas fa-check"></i> Verify Email
                </button>
            </form>
        </div>
        <?php endif; ?>

        <?php endif; ?>

        <div class="form-footer" style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--divider-color);">
            <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            <span class="divider">|</span>
            <a href="../student/dashboard.php"><i class="fas fa-arrow-right"></i> Skip for now</a>
        </div>
    </div>
</div>
<script src="../assets/js/auth-theme.js"></script>
</body>
</html>
