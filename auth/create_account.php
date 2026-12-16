<?php
// ============================================
// STUDENT REGISTRATION - STEP 2: CREATE ACCOUNT
// ============================================

require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/auth_functions.php';
require_once '../includes/email_service.php';
require_once '../includes/sms_service.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    session_start();
}

// Must have verified identity in step 1
if (!isset($_SESSION['auth_identifier']) || !isset($_SESSION['student_data'])) {
    header('Location: /hostel_system/auth/verify_identity.php');
    exit();
}

$student_data = $_SESSION['student_data'];
$auth_identifier = $_SESSION['auth_identifier'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $errors = [];
    if (empty($email) || !Security::validateEmail($email)) $errors[] = 'Please enter a valid email address.';
    if (empty($phone)) $errors[] = 'Phone number is required.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm_password) $errors[] = 'Passwords do not match.';

    $strength_errors = Security::validatePasswordStrength($password);
    $errors = array_merge($errors, $strength_errors);

    if (empty($errors)) {
        $result = Auth::registerStudent($pdo, [
            'auth_identifier' => $auth_identifier,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'guardian_name' => '',
            'guardian_phone' => ''
        ]);

        if ($result['success']) {
            $user_id = $result['user_id'];
            $full_name = $result['full_name'];

            // Send email verification
            $email_token = Auth::createVerificationToken($pdo, $user_id, 'EMAIL_VERIFICATION');
            EmailService::sendVerificationEmail($email, $full_name, $email_token);

            // Send SMS OTP
            $otp = Auth::createOTP($pdo, $user_id, $phone);
            $expires_at = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);
            SMSService::sendOTP($phone, $otp, $expires_at);

            // Auto-login
            $_SESSION['user_id'] = $user_id;
            $_SESSION['role'] = 'student';
            $_SESSION['user_type'] = 'student';
            $_SESSION['full_name'] = $full_name;
            $_SESSION['login_time'] = time();

            unset($_SESSION['auth_identifier']);
            unset($_SESSION['student_data']);

            header('Location: /hostel_system/verify-student.php');
            exit();
        } else {
            $error = $result['message'];
        }
    } else {
        $error = implode('<br>', $errors);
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
    <title>Create Account - DBKIITEC Hostel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--bg-page);
            padding: 20px;
        }
        .card {
            background: var(--bg-white);
            border-radius: 28px;
            padding: 45px 40px;
            max-width: 520px;
            width: 100%;
            box-shadow: var(--shadow-card);
        }
        .card-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .card-header .icon-circle {
            width: 70px;
            height: 70px;
            background: var(--grad-dark);
            border-radius: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 30px;
            margin-bottom: 15px;
        }
        .card-header h1 {
            font-size: 24px;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 6px;
        }
        .card-header p {
            color: var(--text-muted);
            font-size: 14px;
        }
        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }
        .step {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
            background: var(--bg-page);
            color: var(--text-muted);
        }
        .step.done {
            background: #00b894;
            color: white;
        }
        .step.active {
            background: var(--purple-main);
            color: white;
        }
        .step-num {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: rgba(255,255,255,0.3);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 700;
        }
        .step:not(.active):not(.done) .step-num {
            background: var(--border-color);
        }
        .student-summary {
            background: rgba(0,184,148,0.08);
            border-left: 4px solid #00b894;
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 22px;
            font-size: 14px;
        }
        .student-summary p { margin: 3px 0; color: var(--text-secondary); }
        .student-summary strong { color: var(--text-primary); }
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
            color: var(--text-primary);
        }
        .form-group label .required { color: #e94560; }
        .form-group .input-wrapper { position: relative; }
        .form-group .input-wrapper i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
        }
        .form-group input {
            width: 100%;
            padding: 14px 16px 14px 46px;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            font-size: 15px;
            background: var(--bg-page);
            color: var(--text-primary);
            font-family: inherit;
            transition: all 0.3s;
        }
        .form-group input:focus {
            border-color: var(--purple-main);
            outline: none;
            box-shadow: 0 0 0 4px rgba(123,63,228,0.1);
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        .btn-primary {
            width: 100%;
            padding: 16px;
            background: var(--grad-dark);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.3s;
            margin-top: 10px;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(123,63,228,0.3);
        }
        .error-message {
            background: rgba(233,69,96,0.1);
            color: #e94560;
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #e94560;
            font-size: 14px;
        }
        .password-hint {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 6px;
        }
        .password-toggle {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: none;
            cursor: pointer;
            color: var(--text-muted);
            font-size: 16px;
            padding: 6px;
            z-index: 2;
        }
        .password-toggle:hover { color: var(--purple-main); }
        .form-group input[type="password"] { padding-right: 50px; }
        .back-link {
            text-align: center;
            margin-top: 22px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
        }
        .back-link a {
            color: var(--purple-main);
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }
        .back-link a:hover { text-decoration: underline; }
        @media (max-width: 480px) {
            .card { padding: 30px 22px; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="card">
    <div class="card-header">
        <div class="icon-circle">
            <i class="fa-solid fa-user-plus"></i>
        </div>
        <h1>Create Your Account</h1>
        <p>Fill in your contact details and set a password</p>
    </div>

    <div class="step-indicator">
        <div class="step done">
            <span class="step-num"><i class="fa-solid fa-check"></i></span> Verified
        </div>
        <div class="step active">
            <span class="step-num">2</span> Create Account
        </div>
        <div class="step">
            <span class="step-num">3</span> Verify Contact
        </div>
    </div>

    <?php if($error): ?>
        <div class="error-message">
            <i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <div class="student-summary">
        <p><i class="fa-solid fa-circle-check" style="color:#00b894;"></i> <strong>Identity Verified</strong></p>
        <p><strong>Name:</strong> <?php echo htmlspecialchars($student_data['full_name']); ?></p>
        <p><strong>Student ID:</strong> <?php echo htmlspecialchars($student_data['student_id']); ?></p>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

        <div class="form-row">
            <div class="form-group">
                <label>Email Address <span class="required">*</span></label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-envelope"></i>
                    <input type="email" name="email"
                           placeholder="your@email.com"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           required>
                </div>
            </div>
            <div class="form-group">
                <label>Phone Number <span class="required">*</span></label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-phone"></i>
                    <input type="tel" name="phone"
                           placeholder="0759120964"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                           required>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Password <span class="required">*</span></label>
            <div class="input-wrapper">
                <i class="fa-solid fa-lock"></i>
                <input type="password" name="password" id="passwordField1"
                       placeholder="Create a strong password"
                       required>
                <button type="button" class="password-toggle" onclick="togglePasswordVisibility('passwordField1', 'passwordIcon1')">
                    <i class="fa-solid fa-eye" id="passwordIcon1"></i>
                </button>
            </div>
            <div class="password-hint">
                <i class="fa-solid fa-info-circle"></i>
                Min 8 characters with uppercase, lowercase, number and special character
            </div>
        </div>

        <div class="form-group">
            <label>Confirm Password <span class="required">*</span></label>
            <div class="input-wrapper">
                <i class="fa-solid fa-lock"></i>
                <input type="password" name="confirm_password" id="passwordField2"
                       placeholder="Re-enter your password"
                       required>
                <button type="button" class="password-toggle" onclick="togglePasswordVisibility('passwordField2', 'passwordIcon2')">
                    <i class="fa-solid fa-eye" id="passwordIcon2"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-user-check"></i> Create Account
        </button>
    </form>

    <div class="back-link">
        <a href="/hostel_system/auth/verify_identity.php">
            <i class="fa-solid fa-arrow-left"></i> Back to Identity Verification
        </a>
    </div>
</div>

<script>
function togglePasswordVisibility(fieldId, iconId) {
    const field = document.getElementById(fieldId);
    const icon = document.getElementById(iconId);
    
    if (field.type === 'password') {
        field.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        field.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}
</script>
</body>
</html>
