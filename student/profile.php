<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Get student details
$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.email 
    FROM students s
    JOIN users u ON s.user_id = u.id
    WHERE s.user_id = ?
");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: ../login.php');
    exit();
}

// Handle profile update
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $national_id = trim($_POST['national_id'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $course = trim($_POST['course'] ?? '');
    $academic_year = trim($_POST['academic_year'] ?? '');
    $semester = (int)($_POST['semester'] ?? 0);
    $phone = trim($_POST['phone'] ?? '');
    $guardian_name = trim($_POST['guardian_name'] ?? '');
    $guardian_phone = trim($_POST['guardian_phone'] ?? '');
    
    // Validation
    if(empty($national_id)) {
        $error = 'National ID is required.';
    } elseif(empty($gender)) {
        $error = 'Please select your gender.';
    } elseif(empty($course)) {
        $error = 'Please enter your course/program.';
    } elseif(empty($academic_year)) {
        $error = 'Please select academic year.';
    } elseif(empty($semester) || !in_array($semester, [1, 2])) {
        $error = 'Please select a valid semester (1 or 2).';
    } elseif(empty($phone)) {
        $error = 'Phone number is required.';
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE students SET 
                    national_id = ?,
                    gender = ?,
                    course = ?,
                    academic_year = ?,
                    current_semester = ?,
                    phone = ?,
                    guardian_name = ?,
                    guardian_phone = ?
                WHERE user_id = ?
            ");
            $stmt->execute([
                $national_id,
                $gender,
                $course,
                $academic_year,
                $semester,
                $phone,
                $guardian_name,
                $guardian_phone,
                $user_id
            ]);
            
            $success = 'Profile updated successfully!';
            
            // Refresh student data
            $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $student = $stmt->fetch();
            
        } catch(PDOException $e) {
            $error = 'Update failed: ' . $e->getMessage();
        }
    }
}

// Get current academic year options
$current_year = date('Y');
$year_options = [];
for($i = -1; $i <= 1; $i++) {
    $start = $current_year + $i;
    $end = $start + 1;
    $year_options[] = $start . '-' . $end;
}

$profile_photo = $student['profile_photo'] ?? 'default.png';
$is_complete = !empty($student['national_id']) && 
               !empty($student['gender']) && 
               !empty($student['course']) && 
               !empty($student['academic_year']) && 
               !empty($student['current_semester']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .container { max-width: 800px; margin: 30px auto; padding: 0 20px; }
        .profile-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 24px;
            padding: 30px;
            color: white;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 25px;
            flex-wrap: wrap;
        }
        .profile-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255,255,255,0.3);
        }
        .profile-header h1 { font-size: 24px; font-weight: 700; }
        .profile-header p { opacity: 0.9; }
        .btn-edit-photo {
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 6px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: 500;
            font-size: 13px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-edit-photo:hover { background: rgba(255,255,255,0.35); }
        
        .profile-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 30px;
            box-shadow: var(--shadow-card);
            margin-bottom: 25px;
        }
        .profile-card h2 {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--purple-main);
            color: var(--text-primary);
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 14px;
            color: var(--text-primary);
        }
        .form-group label .required { color: #e94560; }
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            font-size: 15px;
            background: var(--bg-page);
            color: var(--text-primary);
            transition: all 0.3s;
        }
        .form-group input:focus, .form-group select:focus {
            border-color: var(--purple-main);
            outline: none;
            box-shadow: 0 0 0 4px rgba(123,63,228,0.1);
        }
        .form-group select { appearance: auto; }
        .form-group .hint {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
        }
        .btn-save {
            padding: 14px 40px;
            background: var(--grad-dark);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(123,63,228,0.3);
        }
        .btn-back {
            padding: 14px 30px;
            background: transparent;
            color: var(--text-primary);
            border: 2px solid var(--border-color);
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }
        .btn-back:hover { border-color: var(--purple-main); color: var(--purple-main); }
        .btn-row {
            display: flex;
            gap: 15px;
            margin-top: 20px;
            flex-wrap: wrap;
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
        .success-message {
            background: rgba(0,184,148,0.1);
            color: #00b894;
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #00b894;
            font-size: 14px;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        .status-complete { background: #00b894; color: white; }
        .status-incomplete { background: #fdcb6e; color: #333; }
        
        .view-mode {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        .view-item {
            padding: 12px;
            background: var(--bg-page);
            border-radius: 10px;
        }
        .view-item .label {
            font-size: 12px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .view-item .value {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin-top: 4px;
        }
        @media (max-width: 768px) {
            .form-grid { grid-template-columns: 1fr; }
            .view-mode { grid-template-columns: 1fr; }
            .profile-header { flex-direction: column; text-align: center; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'profile.php'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-icon-btn"><i class="fa-regular fa-bell"></i><span class="badge-dot"></span></div>
                <div class="topbar-user">
                    <div class="user-avatar"><img src="../uploads/profiles/<?php echo $profile_photo; ?>" alt="Profile" style="width:100%; height:100%; object-fit:cover; border-radius:50%;" onerror="this.src='../assets/images/default.png'"></div>
                    <div class="user-info"><div class="user-name"><?php echo htmlspecialchars($student['full_name']); ?></div><div class="user-email"><?php echo $student['reg_number']; ?></div></div>
                </div>
            </div>
        </header>

        <main class="page-content">
            <div class="container">
                <!-- Profile Header -->
                <div class="profile-header">
                    <img src="../uploads/profiles/<?php echo $profile_photo; ?>" alt="Profile" class="profile-photo" onerror="this.src='../assets/images/default.png'">
                    <div style="flex:1;">
                        <h1><?php echo htmlspecialchars($student['full_name']); ?></h1>
                        <p>Reg: <?php echo $student['reg_number']; ?> 
                        <?php if($student['course']): ?> | <?php echo htmlspecialchars($student['course']); ?><?php endif; ?>
                        <?php if($student['academic_year']): ?> | <?php echo $student['academic_year']; ?><?php endif; ?>
                        </p>
                        <div style="margin-top:8px;">
                            <a href="edit_photo.php" class="btn-edit-photo"><i class="fa-solid fa-camera"></i> Edit Photo</a>
                            <span class="status-badge <?php echo $is_complete ? 'status-complete' : 'status-incomplete'; ?>" style="margin-left:10px;">
                                <?php echo $is_complete ? '✅ Profile Complete' : '⚠️ Incomplete'; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <?php if($error): ?>
                    <div class="error-message"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?></div>
                <?php endif; ?>

                <?php if($success): ?>
                    <div class="success-message"><i class="fa-solid fa-check-circle"></i> <?php echo $success; ?></div>
                <?php endif; ?>

                <!-- Profile Form -->
                <div class="profile-card">
                    <h2><i class="fa-solid fa-user-edit" style="color: var(--purple-main);"></i> Edit Profile</h2>
                    
                    <form method="POST">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>National ID <span class="required">*</span></label>
                                <input type="text" name="national_id" value="<?php echo htmlspecialchars($student['national_id'] ?? ''); ?>" placeholder="e.g., 123456789" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Gender <span class="required">*</span></label>
                                <select name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="male" <?php echo ($student['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo ($student['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo ($student['gender'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Course/Program <span class="required">*</span></label>
                                <input type="text" name="course" value="<?php echo htmlspecialchars($student['course'] ?? ''); ?>" placeholder="e.g., Computer Science" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Academic Year <span class="required">*</span></label>
                                <select name="academic_year" required>
                                    <option value="">Select Academic Year</option>
                                    <?php foreach($year_options as $year): ?>
                                        <option value="<?php echo $year; ?>" <?php echo ($student['academic_year'] ?? '') == $year ? 'selected' : ''; ?>>
                                            <?php echo $year; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="hint">Academic year runs from October to October</div>
                            </div>
                            
                            <div class="form-group">
                                <label>Semester <span class="required">*</span></label>
                                <select name="semester" required>
                                    <option value="">Select Semester</option>
                                    <option value="1" <?php echo ($student['current_semester'] ?? 0) == 1 ? 'selected' : ''; ?>>Semester 1</option>
                                    <option value="2" <?php echo ($student['current_semester'] ?? 0) == 2 ? 'selected' : ''; ?>>Semester 2</option>
                                </select>
                                <div class="hint">Two semesters per academic year</div>
                            </div>
                            
                            <div class="form-group">
                                <label>Phone Number <span class="required">*</span></label>
                                <input type="tel" name="phone" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>" placeholder="+255 700 000 000" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Guardian Name</label>
                                <input type="text" name="guardian_name" value="<?php echo htmlspecialchars($student['guardian_name'] ?? ''); ?>" placeholder="Guardian's full name">
                            </div>
                            
                            <div class="form-group">
                                <label>Guardian Phone</label>
                                <input type="tel" name="guardian_phone" value="<?php echo htmlspecialchars($student['guardian_phone'] ?? ''); ?>" placeholder="Guardian's phone number">
                            </div>
                        </div>
                        
                        <div class="btn-row">
                            <button type="submit" class="btn-save"><i class="fa-solid fa-save"></i> Save Profile</button>
                            <a href="dashboard.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
                        </div>
                    </form>
                </div>

                <!-- Current Information -->
                <div class="profile-card">
                    <h2><i class="fa-solid fa-info-circle" style="color: var(--purple-main);"></i> Current Information</h2>
                    <div class="view-mode">
                        <div class="view-item">
                            <div class="label">Full Name</div>
                            <div class="value"><?php echo htmlspecialchars($student['full_name']); ?></div>
                        </div>
                        <div class="view-item">
                            <div class="label">Registration Number</div>
                            <div class="value"><?php echo $student['reg_number']; ?></div>
                        </div>
                        <div class="view-item">
                            <div class="label">Email</div>
                            <div class="value"><?php echo $student['email']; ?></div>
                        </div>
                        <div class="view-item">
                            <div class="label">Student ID</div>
                            <div class="value"><?php echo $student['auth_id'] ?? 'Not set'; ?></div>
                        </div>
                        <?php if($student['room_number']): ?>
                        <div class="view-item">
                            <div class="label">Room</div>
                            <div class="value">Room <?php echo $student['room_number']; ?> (<?php echo $student['floor']; ?> Floor)</div>
                        </div>
                        <?php endif; ?>
                        <?php if($student['bed_number']): ?>
                        <div class="view-item">
                            <div class="label">Bed</div>
                            <div class="value"><?php echo $student['bed_number']; ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
    <script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
