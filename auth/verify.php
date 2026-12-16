<?php
require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/auth_functions.php';

session_start();

if (!isset($_SESSION['temp_user_id']) && !isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['temp_user_id'] ?? $_SESSION['user_id'];
$type = $_GET['type'] ?? 'email';
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token validation failed.';
    } else {
        $code = trim($_POST['code'] ?? '');
        if (empty($code)) {
            $error = 'Please enter the verification code.';
        } else {
            $result = Auth::verifyUser($pdo, $user_id, $type, $code);
            if ($result['success']) {
                $success = $result['message'];
                // Check if fully verified
                $stmt = $pdo->prepare("SELECT email_verified, phone_verified FROM students WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $student = $stmt->fetch();
                if ($student && $student['email_verified'] && $student['phone_verified']) {
                    $_SESSION['message'] = 'Account fully verified! You can now login.';
                    header('Location: ../login.php');
                    exit();
                }
            } else {
                $error = $result['message'];
            }
        }
    }
}

if (isset($_GET['resend'])) {
    Auth::sendVerificationCode($pdo, $user_id, $type);
    $success = 'New verification code sent to your ' . $type . '.';
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Account - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/growsync.css">
    <style>
        .container { display: flex; justify-content: center; align-items: center; min-height: 100vh; background: var(--bg-page); padding: 20px; }
        .card { background: var(--bg-white); border-radius: 28px; padding: 40px; max-width: 450px; width: 100%; box-shadow: var(--shadow-card); text-align: center; }
        .card h1 { font-size: 28px; font-weight: 800; color: var(--text-primary); }
        .card p { color: var(--text-muted); font-size: 14px; margin: 8px 0 20px; }
        .code-input-group { display: flex; gap: 10px; justify-content: center; margin: 20px 0; }
        .code-input { width: 50px; height: 60px; text-align: center; font-size: 24px; font-weight: 700; border: 2px solid var(--border-color); border-radius: 12px; background: var(--bg-page); color: var(--text-primary); }
        .code-input:focus { border-color: var(--purple-main); outline: none; box-shadow: 0 0 0 4px rgba(123, 63, 228, 0.1); }
        .btn-verify { width: 100%; padding: 16px; background: var(--grad-dark); color: #fff; border: none; border-radius: 12px; font-size: 17px; font-weight: 700; cursor: pointer; transition: all 0.3s; }
        .btn-verify:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(123, 63, 228, 0.3); }
        .btn-resend { background: transparent; border: none; color: var(--purple-main); font-weight: 600; cursor: pointer; margin-top: 12px; }
        .btn-resend:hover { text-decoration: underline; }
        .error { background: rgba(233, 69, 96, 0.1); color: #e94560; padding: 14px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #e94560; }
        .success { background: rgba(0, 184, 148, 0.1); color: #00b894; padding: 14px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #00b894; }
        .icon-large { font-size: 60px; color: var(--purple-main); margin-bottom: 15px; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="icon-large">
            <i class="fa-regular fa-<?php echo $type === 'email' ? 'envelope' : 'message'; ?>"></i>
        </div>
        
        <h1>Verify Your <?php echo ucfirst($type); ?></h1>
        <p>Enter the 6-digit code sent to your <?php echo $type; ?></p>

        <?php if ($error): ?>
            <div class="error"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="success"><i class="fa-solid fa-check-circle"></i> <?php echo $success; ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            
            <div class="code-input-group" id="codeGroup">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric" autofocus>
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
                <input type="text" class="code-input" maxlength="1" pattern="[0-9]" inputmode="numeric">
            </div>
            <input type="hidden" name="code" id="fullCode">

            <button type="submit" class="btn-verify">
                <i class="fa-solid fa-check"></i> Verify
            </button>
        </form>

        <button class="btn-resend" onclick="location.href='?resend=1&type=<?php echo $type; ?>'">
            <i class="fa-regular fa-rotate-right"></i> Resend Code
        </button>

        <div style="margin-top: 15px; font-size: 13px; color: var(--text-muted);">
            <a href="login.php" style="color: var(--purple-main);">Back to Login</a>
        </div>
    </div>
</div>

<script>
const inputs = document.querySelectorAll('.code-input');
const fullCode = document.getElementById('fullCode');

inputs.forEach((input, index) => {
    input.addEventListener('input', function() {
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
});

function updateFullCode() {
    let code = '';
    inputs.forEach(input => { code += input.value || ''; });
    fullCode.value = code;
}

document.addEventListener('keyup', function() {
    let allFilled = true;
    inputs.forEach(input => { if (!input.value) allFilled = false; });
    if (allFilled && inputs[5].value) {
        document.querySelector('form').submit();
    }
});
</script>
</body>
</html>
