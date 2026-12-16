<?php
// ============================================
// MODERN LOGIN PAGE - WITH LIGHT/DARK MODE
// ============================================

require_once 'config/database.php';
require_once 'includes/security.php';
require_once 'includes/auth_functions.php';

session_start();

// If already logged in, redirect
if (Auth::isLoggedIn()) {
    $role = $_SESSION['role'];
    $redirect = Auth::getDashboardUrl($role);
    header("Location: $redirect");
    exit();
}

$error = '';
$identifier = '';

// Handle Login Request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($identifier) || empty($password)) {
        $error = 'Please enter both identifier and password.';
    } else {
        $user_type = Auth::detectUserType($identifier);

        switch ($user_type) {
            case 'staff':
                $staff = Auth::authenticateStaff($pdo, $identifier);
                if ($staff && password_verify($password, $staff['password'])) {
                    $_SESSION['user_id'] = $staff['user_id'];
                    $_SESSION['role'] = $staff['role'];
                    $_SESSION['user_type'] = 'staff';
                    $_SESSION['staff_id'] = $staff['staff_id'];
                    $_SESSION['full_name'] = $staff['full_name'];
                    $_SESSION['login_time'] = time();
                    
                    $stmt = $pdo->prepare("SELECT verification_status, is_email_verified, is_phone_verified FROM users WHERE id = ?");
                    $stmt->execute([$staff['user_id']]);
                    $user = $stmt->fetch();
                    
                    if ($user['verification_status'] !== 'ACTIVE') {
                        $_SESSION['needs_verification'] = true;
                    }
                    
                    $redirect = $staff['role'] === 'matron' ? 'matron/dashboard.php' : 'patron/dashboard.php';
                    header("Location: $redirect");
                    exit();
                } else {
                    $error = 'Invalid staff ID or password.';
                }
                break;

            case 'admin':
                $admin = Auth::authenticateAdmin($pdo, $identifier);
                if ($admin && password_verify($password, $admin['password'])) {
                    $_SESSION['user_id'] = $admin['id'];
                    $_SESSION['role'] = 'admin';
                    $_SESSION['user_type'] = 'admin';
                    $_SESSION['username'] = $admin['username'];
                    $_SESSION['full_name'] = 'Admin';
                    $_SESSION['login_time'] = time();
                    
                    header('Location: admin/dashboard.php');
                    exit();
                } else {
                    $error = 'Invalid admin credentials.';
                }
                break;

            case 'student':
                $student_data = Auth::authenticateStudent($pdo, $identifier);
                
                if ($student_data['status'] === 'pending_creation') {
                    $_SESSION['auth_identifier'] = $identifier;
                    $_SESSION['student_data'] = $student_data['student'];
                    header('Location: auth/register.php');
                    exit();
                } elseif ($student_data['status'] === 'exists') {
                    $student = $student_data['student'];
                    $user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                    $user->execute([$student['user_id']]);
                    $user = $user->fetch();
                    
                    if ($user && password_verify($password, $user['password'])) {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['role'] = 'student';
                        $_SESSION['user_type'] = 'student';
                        $_SESSION['student_id'] = $student['id'];
                        $_SESSION['full_name'] = $student['full_name'];
                        $_SESSION['login_time'] = time();
                        
                        if ($user['verification_status'] !== 'ACTIVE') {
                            header('Location: auth/verify-student.php');
                            exit();
                        }
                        
                        header('Location: student/dashboard.php');
                        exit();
                    } else {
                        $error = 'Invalid password.';
                    }
                } else {
                    $error = 'Student not found. Please contact administration.';
                }
                break;

            default:
                $error = 'Invalid identifier format.';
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
    <title>Login - DBKIITEC Hostel System</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- Auth Styles -->
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="auth-card">
    <!-- Login Form -->
    <div class="auth-form">
        <div class="logo">
            <div class="logo-icon">H</div>
            <span class="logo-text">HostelMS</span>
        </div>
        
        <h1><i class="fas fa-arrow-right-to-bracket"></i> Welcome Back</h1>
        <p class="subtitle">Login to manage your hostel account</p>

        <?php if($error): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

            <div class="input-group">
                <i class="fas fa-user input-icon"></i>
                <input 
                    type="text" 
                    id="identifier" 
                    name="identifier" 
                    placeholder="Student ID | Staff ID | Admin" 
                    value="<?php echo htmlspecialchars($identifier); ?>"
                    required 
                    autofocus
                >
            </div>
            
            <div class="identifier-hint">
                <span class="tag tag-student"><i class="fas fa-graduation-cap"></i> Student: Name | ID</span>
                <span class="tag tag-staff"><i class="fas fa-user-tie"></i> Staff: STF-XXXXX</span>
                <span class="tag tag-admin"><i class="fas fa-user-shield"></i> Admin: admin</span>
            </div>

            <div class="input-group">
                <i class="fas fa-lock input-icon"></i>
                <input 
                    type="password" 
                    id="password" 
                    name="password" 
                    placeholder="Enter your password" 
                    required
                >
                <button type="button" class="toggle-password" onclick="togglePassword()">
                    <i class="fas fa-eye"></i>
                </button>
            </div>

            <button type="submit" class="btn-primary">
                <i class="fas fa-arrow-right-to-bracket"></i>
                Login
            </button>
        </form>

        <div class="form-footer">
            <a href="forgot-password.php"><i class="fas fa-key"></i> Forgot Password?</a>
            <span class="divider">|</span>
            <a href="auth/register.php"><i class="fas fa-user-plus"></i> Create Account</a>
        </div>
        
        <!-- Demo Accounts -->
        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--divider-color);">
            <p style="font-size: 0.7rem; color: var(--text-muted); text-align: center; margin-bottom: 8px;">
                <i class="fas fa-info-circle"></i> Demo Accounts (Click to auto-fill)
            </p>
            <div style="display: flex; flex-wrap: wrap; gap: 6px; justify-content: center;">
                <button onclick="fillLogin('admin', 'admin123')" class="demo-btn" style="background: linear-gradient(135deg, #752092, #C957BC); color: #fff;">
                    <i class="fas fa-user-shield"></i> Admin
                </button>
                <button onclick="fillLogin('STF-00001', 'admin123')" class="demo-btn" style="background: #FFC872; color: #333;">
                    <i class="fas fa-user-tie"></i> Matron
                </button>
                <button onclick="fillLogin('STF-00002', 'admin123')" class="demo-btn" style="background: #C957BC; color: #fff;">
                    <i class="fas fa-user-tie"></i> Patron
                </button>
                <button onclick="fillLogin('John Doe | S-2024001', '')" class="demo-btn" style="background: #752092; color: #fff;">
                    <i class="fas fa-graduation-cap"></i> Student
                </button>
            </div>
        </div>
    </div>
    
    <!-- Hero Image -->
    <div class="auth-hero">
        <img src="assets/images/hero.png" alt="Hostel">
        <div class="hero-overlay">
            <h2><i class="fas fa-home"></i> DBKIITEC Hostel</h2>
            <p>Comfortable living, modern management</p>
        </div>
    </div>
</div>

<!-- Theme Toggle Script -->
<script src="assets/js/auth-theme.js"></script>

<script>
    function togglePassword() {
        const password = document.getElementById('password');
        const btn = document.querySelector('.toggle-password');
        const icon = btn.querySelector('i');
        
        if (password.type === 'password') {
            password.type = 'text';
            icon.className = 'fas fa-eye-slash';
        } else {
            password.type = 'password';
            icon.className = 'fas fa-eye';
        }
    }
    
    function fillLogin(identifier, password) {
        document.getElementById('identifier').value = identifier;
        document.getElementById('password').value = password;
        
        document.getElementById('identifier').style.borderColor = '#752092';
        document.getElementById('password').style.borderColor = '#752092';
        setTimeout(() => {
            document.getElementById('identifier').style.borderColor = '';
            document.getElementById('password').style.borderColor = '';
        }, 1000);
    }
</script>

</body>
</html>
