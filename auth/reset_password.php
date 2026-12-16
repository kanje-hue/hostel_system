<?php
require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/auth_functions.php';

session_start();

$error = '';
$success = '';
$show_form = true;

// Handle password reset request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token validation failed.';
    } else {
        $email = trim($_POST['email']);
        if (empty($email)) {
            $error = 'Please enter your email address.';
        } elseif (!Security::validateEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            $result = Auth::requestPasswordReset($pdo, $email);
            if ($result['success']) {
                $success = $result['message'];
                $show_form = false;
            } else {
                $error = $result['message'];
            }
        }
    }
}

// Handle token verification and password reset
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    // Verify token
    $stmt = $pdo->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_token_expires > NOW()");
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    
    if (!$user) {
        $error = 'Invalid or expired reset token. Please request a new one.';
        $show_form = true;
    } else {
        $_SESSION['reset_token'] = $token;
        $_SESSION['reset_user_id'] = $user['id'];
        $show_form = false;
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
            if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
                $error = 'Security token validation failed.';
            } else {
                $new_password = $_POST['new_password'];
                $confirm_password = $_POST['confirm_password'];
                
                if (empty($new_password) || empty($confirm_password)) {
                    $error = 'Please fill in both password fields.';
                } elseif ($new_password !== $confirm_password) {
                    $error = 'Passwords do not match.';
                } else {
                    $password_errors = Security::validatePasswordStrength($new_password);
                    if (!empty($password_errors)) {
                        $error = implode('<br>', $password_errors);
                    } else {
                        $result = Auth::resetPassword($pdo, $token, $new_password);
                        if ($result['success']) {
                            $success = $result['message'];
                            $_SESSION['message'] = $success;
                            unset($_SESSION['reset_token']);
                            unset($_SESSION['reset_user_id']);
                            header('Location: login.php?reset=1');
                            exit();
                        } else {
                            $error = $result['message'];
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
    <title>Reset Password - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/growsync.css">
    <style>
        .container { display: flex; justify-content: center; align-items: center; min-height: 100vh; background: var(--bg-page); padding: 20px; }
        .card { background: var(--bg-white); border-radius: 28px; padding: 40px; max-width: 450px; width: 100%; box-shadow: var(--shadow-card); }
        .card-header { text-align: center; margin-bottom: 30px; }
        .card-header h1 { font-size: 28px; font-weight: 800; color: var(--text-primary); }
        .card-header p { color: var(--text-muted); font-size: 14px; margin-top: 4px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 14px; color: var(--text-primary); }
        .form-group .input-wrapper { position: relative; }
        .form-group .input-wrapper i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); }
        .form-group input { width: 100%; padding: 12px 16px 12px 44px; border: 2px solid var(--border-color); border-radius: 12px; font-size: 15px; background: var(--bg-page); color: var(--text-primary); transition: all 0.3s; }
        .form-group input:focus { border-color: var(--purple-main); outline: none; box-shadow: 0 0 0 4px rgba(123, 63, 228, 0.1); }
        .btn-submit { width: 100%; padding: 16px; background: var(--grad-dark); color: #fff; border: none; border-radius: 12px; font-size: 17px; font-weight: 700; cursor: pointer; transition: all 0.3s; }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(123, 63, 228, 0.3); }
        .error-message { background: rgba(233, 69, 96, 0.1); color: #e94560; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #e94560; font-size: 14px; }
        .success-message { background: rgba(0, 184, 148, 0.1); color: #00b894; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #00b894; font-size: 14px; }
        .back-link { text-align: center; margin-top: 15px; }
        .back-link a { color: var(--purple-main); text-decoration: none; font-weight: 600; }
        .back-link a:hover { text-decoration: underline; }
        .password-hint { font-size: 12px; color: var(--text-muted); margin-top: 4px; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="card-header">
            <h1><i class="fa-solid fa-key" style="color: var(--purple-main);"></i> Reset Password</h1>
            <p><?php echo $show_form ? 'Enter your email to receive a reset link.' : 'Enter your new password.'; ?></p>
        </div>

        <?php if ($error): ?>
            <div class="error-message"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="success-message"><i class="fa-solid fa-check-circle"></i> <?php echo $success; ?></div>
        <?php endif; ?>

        <?php if ($show_form && !isset($_GET['token'])): ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                
                <div class="form-group">
                    <label>Email Address</label>
                    <div class="input-wrapper">
                        <i class="fa-regular fa-envelope"></i>
                        <input type="email" name="email" placeholder="your@email.com" required autofocus>
                    </div>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-paper-plane"></i> Send Reset Link
                </button>
            </form>
        <?php elseif (isset($_GET['token']) || isset($_SESSION['reset_token'])): ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                
                <div class="form-group">
                    <label>New Password</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-lock"></i>
                        <input type="password" name="new_password" id="new_password" placeholder="Enter new password" required>
                    </div>
                    <div class="password-hint">
                        <i class="fa-regular fa-circle-info"></i>
                        Min 8 chars, include uppercase, lowercase, number, and special character
                    </div>
                </div>

                <div class="form-group">
                    <label>Confirm Password</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-check-circle"></i>
                        <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm new password" required>
                    </div>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-save"></i> Reset Password
                </button>
            </form>
        <?php endif; ?>

        <div class="back-link">
            <a href="login.php"><i class="fa-solid fa-arrow-left"></i> Back to Login</a>
        </div>
    </div>
</div>
</body>
</html>
