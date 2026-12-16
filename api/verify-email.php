<?php
// ============================================
// API: VERIFY EMAIL
// Handles email verification link clicks
// ============================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_functions.php';

$token = $_GET['token'] ?? '';
$error = '';
$success = '';

if (!$token) {
    $error = 'No verification token provided.';
} else {
    try {
        $result = Auth::verifyEmail($pdo, $token);
        
        if ($result['success']) {
            $success = 'Your email has been verified successfully!';
            
            // Auto-login if session exists
            if (isset($result['user_id'])) {
                $_SESSION['user_id'] = $result['user_id'];
            }
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        error_log("Verify email error: " . $e->getMessage());
        $error = 'An error occurred during verification.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification - DBKIITEC</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Times New Roman', Times, serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e8edf5 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            background: #ffffff;
            border-radius: 16px;
            padding: 50px 40px;
            max-width: 500px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.1);
            text-align: center;
        }
        .icon {
            font-size: 72px;
            margin-bottom: 20px;
        }
        .icon.success { color: #28a745; }
        .icon.error { color: #dc3545; }
        h1 {
            font-size: 28px;
            color: #333333;
            margin-bottom: 15px;
            font-weight: bold;
        }
        p {
            font-size: 17px;
            color: #555555;
            line-height: 1.6;
            margin-bottom: 25px;
        }
        .btn {
            display: inline-block;
            padding: 14px 40px;
            background: #07B2D9;
            color: #000000;
            text-decoration: none;
            border-radius: 50px;
            font-size: 17px;
            font-weight: bold;
            transition: all 0.3s ease;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 25px rgba(7, 178, 217, 0.4);
        }
    </style>
</head>
<body>
    <div class="card">
        <?php if ($success): ?>
            <div class="icon success">&#10004;</div>
            <h1>Email Verified!</h1>
            <p><?php echo htmlspecialchars($success); ?></p>
            <p style="color: #777; font-size: 15px;">Please return to your verification dashboard to verify your phone number.</p>
            <a href="<?php echo APP_URL; ?>/verify-student.php" class="btn">Continue to Verification</a>
        <?php else: ?>
            <div class="icon error">&#10006;</div>
            <h1>Verification Failed</h1>
            <p><?php echo htmlspecialchars($error); ?></p>
            <a href="<?php echo APP_URL; ?>/verify-student.php" class="btn">Try Again</a>
        <?php endif; ?>
    </div>
</body>
</html>
