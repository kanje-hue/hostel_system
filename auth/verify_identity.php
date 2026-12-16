<?php
// ============================================
// STUDENT REGISTRATION - STEP 1: VERIFY IDENTITY
// ============================================

require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/auth_functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_STUDENT_SESS');
    session_start();
}

// If already logged in, redirect to dashboard
if (Auth::isLoggedIn()) {
    header('Location: /hostel_system/' . Auth::getDashboardUrl($_SESSION['role'] ?? 'student'));
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
    $full_name = trim($_POST['full_name'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');

    if (empty($full_name) || empty($student_id)) {
        $error = 'Please enter both your Full Name and Student ID.';
    } else {
        $auth_identifier = strtolower($full_name) . '|' . $student_id;

        // Check in uploaded_students
        $stmt = $pdo->prepare("
            SELECT * FROM uploaded_students 
            WHERE auth_identifier = ? AND is_claimed = 0
        ");
        $stmt->execute([$auth_identifier]);
        $student = $stmt->fetch();

        if ($student) {
            // Identity verified — store in session for next step
            $_SESSION['auth_identifier'] = $auth_identifier;
            $_SESSION['student_data'] = $student;
            header('Location: /hostel_system/auth/create_account.php');
            exit();
        } else {
            // Check if already registered
            $stmt = $pdo->prepare("
                SELECT s.id FROM students s 
                WHERE s.auth_id = ? OR LOWER(s.full_name) = LOWER(?)
            ");
            $stmt->execute([$student_id, $full_name]);
            if ($stmt->fetch()) {
                $error = 'This account already exists. Please go back and login.';
            } else {
                $error = 'Student not found. Please check your Full Name and Student ID, or contact administration.';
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
    <title>Verify Your Identity - DBKIITEC Hostel</title>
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
            max-width: 460px;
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
        .step:not(.active) .step-num {
            background: var(--border-color);
        }
        .info-box {
            background: rgba(108,92,231,0.08);
            border-left: 4px solid var(--purple-main);
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 22px;
            font-size: 14px;
            color: var(--text-secondary);
        }
        .info-box i { color: var(--purple-main); margin-right: 6px; }
        .form-group { margin-bottom: 20px; }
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
    </style>
</head>
<body>
<div class="card">
    <div class="card-header">
        <div class="icon-circle">
            <i class="fa-solid fa-user-check"></i>
        </div>
        <h1>Verify Your Identity</h1>
        <p>Enter your details exactly as provided by admin</p>
    </div>

    <div class="step-indicator">
        <div class="step active">
            <span class="step-num">1</span> Verify Identity
        </div>
        <div class="step">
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

    <div class="info-box">
        <i class="fa-solid fa-info-circle"></i>
        Your <strong>Full Name</strong> and <strong>Student Number</strong> must match the information provided by the college administration.
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

        <div class="form-group">
            <label>Full Name <span class="required">*</span></label>
            <div class="input-wrapper">
                <i class="fa-solid fa-user"></i>
                <input type="text" name="full_name"
                       placeholder="John Doe"
                       value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                       required autofocus>
            </div>
        </div>

        <div class="form-group">
            <label>Student ID <span class="required">*</span></label>
            <div class="input-wrapper">
                <i class="fa-solid fa-id-card"></i>
                <input type="text" name="student_id"
                       placeholder="e.g. 20 or 34"
                       value="<?php echo htmlspecialchars($_POST['student_id'] ?? ''); ?>"
                       required>
            </div>
        </div>

        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-shield-halved"></i> Verify Identity
        </button>
    </form>

    <div class="back-link">
        <a href="/hostel_system/login.php">
            <i class="fa-solid fa-arrow-left"></i> Back to Login
        </a>
    </div>
</div>
</body>
</html>
