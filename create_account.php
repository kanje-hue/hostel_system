<?php
require_once 'config/database.php';
require_once 'includes/security.php';
require_once 'includes/auth_functions.php';

session_start();

// Check if student data exists in session
if (!isset($_SESSION['auth_identifier']) || !isset($_SESSION['student_data'])) {
    header('Location: login.php');
    exit();
}

$student_data = $_SESSION['student_data'];
$auth_identifier = $_SESSION['auth_identifier'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $guardian_name = trim($_POST['guardian_name'] ?? '');
    $guardian_phone = trim($_POST['guardian_phone'] ?? '');
    $agree_terms = isset($_POST['agree_terms']);

    if (empty($email) || empty($phone) || empty($password) || empty($confirm_password)) {
        $error = 'Please fill in all required fields.';
    } elseif (!Security::validateEmail($email)) {
        $error = 'Please enter a valid email address.';
    } elseif (!Security::validatePhone($phone)) {
        $error = 'Please enter a valid phone number.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } elseif (!$agree_terms) {
        $error = 'You must agree to the terms and conditions.';
    } else {
        $password_errors = Security::validatePasswordStrength($password);
        if (!empty($password_errors)) {
            $error = implode('<br>', $password_errors);
        } else {
            $data = [
                'auth_identifier' => $auth_identifier,
                'student_id' => $student_data['student_id'] ?? '',
                'email' => $email,
                'phone' => $phone,
                'password' => $password,
                'guardian_name' => $guardian_name,
                'guardian_phone' => $guardian_phone
            ];
            
            $result = Auth::createStudentAccount($pdo, $data);

            if ($result['success']) {
                $success = 'Account created successfully!';
                // Auto-login
                $_SESSION['user_id'] = $result['user_id'];
                $_SESSION['role'] = 'student';
                $_SESSION['user_type'] = 'student';
                $_SESSION['full_name'] = $student_data['full_name'];
                $_SESSION['login_time'] = time();
                
                unset($_SESSION['auth_identifier']);
                unset($_SESSION['student_data']);
                
                header('Location: student/complete_profile.php');
                exit();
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
    <title>Create Account - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .container { display: flex; justify-content: center; align-items: center; min-height: 100vh; background: var(--bg-page); padding: 20px; }
        .card { background: var(--bg-white); border-radius: 28px; padding: 45px 40px; max-width: 520px; width: 100%; box-shadow: var(--shadow-card); }
        .card h1 { text-align: center; font-size: 28px; font-weight: 800; color: var(--text-primary); }
        .card .subtitle { text-align: center; color: var(--text-muted); font-size: 14px; margin-bottom: 25px; }
        .student-info { background: var(--purple-pale); border-radius: 12px; padding: 15px 20px; margin-bottom: 25px; }
        .student-info p { margin: 4px 0; font-size: 14px; }
        .student-info strong { color: var(--purple-main); }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 14px; color: var(--text-primary); }
        .form-group label .required { color: #e94560; }
        .form-group .input-wrapper { position: relative; }
        .form-group .input-wrapper i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); }
        .form-group input { width: 100%; padding: 12px 16px 12px 44px; border: 2px solid var(--border-color); border-radius: 12px; font-size: 15px; background: var(--bg-page); color: var(--text-primary); transition: all 0.3s; }
        .form-group input:focus { border-color: var(--purple-main); outline: none; box-shadow: 0 0 0 4px rgba(123,63,228,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .terms-group { display: flex; align-items: flex-start; gap: 12px; margin: 15px 0 20px; }
        .terms-group input[type="checkbox"] { width: 20px; height: 20px; margin-top: 2px; flex-shrink: 0; cursor: pointer; }
        .terms-group label { font-size: 14px; color: var(--text-secondary); cursor: pointer; }
        .terms-group a { color: var(--purple-main); font-weight: 600; text-decoration: none; }
        .btn-submit { width: 100%; padding: 16px; background: var(--grad-dark); color: #fff; border: none; border-radius: 12px; font-size: 17px; font-weight: 700; cursor: pointer; transition: all 0.3s; }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(123,63,228,0.3); }
        .error-message { background: rgba(233,69,96,0.1); color: #e94560; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #e94560; font-size: 14px; }
        .success-message { background: rgba(0,184,148,0.1); color: #00b894; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #00b894; font-size: 14px; }
        .password-hint { font-size: 12px; color: var(--text-muted); margin-top: 4px; }
        .back-link { text-align: center; margin-top: 18px; }
        .back-link a { color: var(--purple-main); text-decoration: none; font-weight: 600; }
        .back-link a:hover { text-decoration: underline; }
        @media (max-width: 480px) { .card { padding: 30px 20px; } .form-row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <h1><i class="fa-solid fa-user-plus" style="color: var(--purple-main);"></i> Create Account</h1>
        <p class="subtitle">Complete your account registration</p>

        <?php if ($error): ?>
            <div class="error-message"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="success-message"><i class="fa-solid fa-check-circle"></i> <?php echo $success; ?></div>
        <?php endif; ?>

        <div class="student-info">
            <p><i class="fa-regular fa-user"></i> <strong>Name:</strong> <?php echo htmlspecialchars($student_data['full_name']); ?></p>
            <p><i class="fa-regular fa-id-card"></i> <strong>Student ID:</strong> <?php echo htmlspecialchars($student_data['student_id']); ?></p>
        </div>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

            <div class="form-row">
                <div class="form-group">
                    <label>Email Address <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <i class="fa-regular fa-envelope"></i>
                        <input type="email" name="email" placeholder="your@email.com" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Phone Number <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-phone"></i>
                        <input type="tel" name="phone" placeholder="+255 700 000 000" required>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Password <span class="required">*</span></label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" name="password" id="password" placeholder="Create a strong password" required>
                </div>
                <div class="password-hint">
                    <i class="fa-regular fa-circle-info"></i> Min 8 chars, include uppercase, lowercase, number, and special character
                </div>
            </div>

            <div class="form-group">
                <label>Confirm Password <span class="required">*</span></label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-check-circle"></i>
                    <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter password" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Guardian Name</label>
                    <div class="input-wrapper">
                        <i class="fa-regular fa-user"></i>
                        <input type="text" name="guardian_name" placeholder="Guardian's full name">
                    </div>
                </div>
                <div class="form-group">
                    <label>Guardian Phone</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-phone"></i>
                        <input type="tel" name="guardian_phone" placeholder="Guardian's phone number">
                    </div>
                </div>
            </div>

            <div class="terms-group">
                <input type="checkbox" name="agree_terms" id="agreeTerms" required>
                <label for="agreeTerms">
                    I agree to the <a href="#" target="_blank">Terms and Conditions</a>
                </label>
            </div>

            <button type="submit" class="btn-submit">
                <i class="fa-solid fa-user-check"></i> Create Account
            </button>
        </form>

        <div class="back-link">
            <a href="login.php"><i class="fa-solid fa-arrow-left"></i> Back to Login</a>
        </div>
    </div>
</div>
</body>
</html>
