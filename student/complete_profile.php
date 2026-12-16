<?php
require_once '../config/auth_check.php';
protectPage('student');
require_once '../config/database.php';
require_once '../includes/security.php';

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';
$is_editable = true;

// 1. GET ACTIVE ACADEMIC YEAR FROM ADMIN SETTINGS (Top level)
$active_settings = $pdo->query("SELECT academic_year, current_semester FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$admin_active_year = $active_settings['academic_year'] ?? '2026/2027';
$admin_active_semester = (int)($active_settings['current_semester'] ?? 1);

// 2. Get student details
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

// Check if profile is already completed
$is_completed = !empty($student['national_id']) && 
                !empty($student['gender']) && 
                !empty($student['course']) && 
                !empty($student['date_of_birth']) &&
                !empty($student['father_name']) &&
                !empty($student['mother_name']);

if($is_completed && !isset($_GET['edit'])) {
    $is_editable = false;
}

// 3. Handle form submission
if($_SERVER['REQUEST_METHOD'] == 'POST' && $is_editable) {
    $reg_number = trim($_POST['reg_number'] ?? '');
    $national_id = trim($_POST['national_id'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $alternate_phone = trim($_POST['alternate_phone'] ?? '');
    $course = trim($_POST['course'] ?? '');
    // Force Admin settings
    $academic_year = $admin_active_year;
    $semester = $admin_active_semester;
    
    $father_name = trim($_POST['father_name'] ?? '');
    $father_phone = trim($_POST['father_phone'] ?? '');
    $mother_name = trim($_POST['mother_name'] ?? '');
    $mother_phone = trim($_POST['mother_phone'] ?? '');
    $guardian_name = trim($_POST['guardian_name'] ?? '');
    $guardian_phone = trim($_POST['guardian_phone'] ?? '');
    $guardian_relation = trim($_POST['guardian_relation'] ?? '');
    $home_address = trim($_POST['home_address'] ?? '');
    $emergency_name = trim($_POST['emergency_name'] ?? '');
    $emergency_phone = trim($_POST['emergency_phone'] ?? '');
    $emergency_relation = trim($_POST['emergency_relation'] ?? '');
    $has_health_complications = isset($_POST['has_health_complications']) ? 'yes' : 'no';
    $health_details = trim($_POST['health_details'] ?? '');
    $physical_disability = isset($_POST['physical_disability']) ? 'yes' : 'no';
    $disability_details = trim($_POST['disability_details'] ?? '');
    $allergies = trim($_POST['allergies'] ?? '');
    $medications = trim($_POST['medications'] ?? '');
    $emergency_instructions = trim($_POST['emergency_instructions'] ?? '');
    $agree_declaration = isset($_POST['agree_declaration']) ? 1 : 0;
    $signature = trim($_POST['signature'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    
    $errors = [];
    
    if(empty($reg_number)) $errors[] = 'Registration Number is required.';
    if(empty($national_id)) $errors[] = 'National ID is required.';
    if(empty($date_of_birth)) $errors[] = 'Date of Birth is required.';
    if(empty($gender)) $errors[] = 'Please select your gender.';
    if(empty($phone)) $errors[] = 'Phone number is required.';
    if(empty($course)) $errors[] = 'Course/Program is required.';
    if(empty($father_name)) $errors[] = 'Father\'s name is required.';
    if(empty($father_phone)) $errors[] = 'Father\'s phone is required.';
    if(empty($mother_name)) $errors[] = 'Mother\'s name is required.';
    if(empty($mother_phone)) $errors[] = 'Mother\'s phone is required.';
    if(empty($guardian_name)) $errors[] = 'Guardian name is required.';
    if(empty($guardian_phone)) $errors[] = 'Guardian phone is required.';
    if(empty($emergency_name)) $errors[] = 'Emergency contact name is required.';
    if(empty($emergency_phone)) $errors[] = 'Emergency contact phone is required.';
    if($agree_declaration != 1) $errors[] = 'You must agree to the declaration.';
    if(empty($signature) || $signature !== $full_name) $errors[] = 'Your signature must match your full name exactly.';
    
    if(!empty($errors)) {
        $error = implode('<br>', $errors);
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE students SET 
                    reg_number = ?,
                    national_id = ?, date_of_birth = ?, gender = ?, phone = ?, alternate_phone = ?,
                    course = ?, academic_year = ?, current_semester = ?,
                    father_name = ?, father_phone = ?, mother_name = ?, mother_phone = ?,
                    guardian_name = ?, guardian_phone = ?, guardian_relation = ?, home_address = ?,
                    emergency_contact_name = ?, emergency_contact_phone = ?, emergency_contact_relation = ?,
                    has_health_complications = ?, health_details = ?, physical_disability = ?, disability_details = ?,
                    allergies = ?, medications = ?, emergency_instructions = ?,
                    profile_completed = 1, profile_completed_date = NOW()
                WHERE user_id = ?
            ");
            $stmt->execute([
                $reg_number,
                $national_id, $date_of_birth, $gender, $phone, $alternate_phone,
                $course, $academic_year, $semester,
                $father_name, $father_phone, $mother_name, $mother_phone,
                $guardian_name, $guardian_phone, $guardian_relation, $home_address,
                $emergency_name, $emergency_phone, $emergency_relation,
                $has_health_complications, $health_details, $physical_disability, $disability_details,
                $allergies, $medications, $emergency_instructions,
                $user_id
            ]);
            
            $success = '✅ Profile completed successfully!';
            $is_editable = false;
            $is_completed = true;
            
            // Refresh student data
            $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $student = $stmt->fetch();
            
            // Redirect to rules agreement
            header('Location: ../rules_agreement.php');
            exit();
            
        } catch(PDOException $e) {
            $error = 'Update failed: ' . $e->getMessage();
        }
    }
}

$profile_photo = $student['profile_photo'] ?? 'default.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Your Profile - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .page-content { padding: 20px 30px !important; max-width: 100% !important; width: 100% !important; }
        .container { max-width: 100%; margin: 0; padding: 0; width: 100%; }
        .page-header { text-align: center; margin-bottom: 25px; padding: 20px 30px; background: var(--bg-white); border-radius: 16px; box-shadow: var(--shadow-card); width: 100%; }
        .page-header h1 { font-size: 28px; font-weight: 800; background: linear-gradient(135deg, #667eea, #764ba2); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .page-header p { color: var(--text-muted); font-size: 15px; }
        .page-header .steps { display: flex; justify-content: center; gap: 12px; margin-top: 12px; flex-wrap: wrap; }
        .page-header .step { display: flex; align-items: center; gap: 6px; padding: 6px 16px; border-radius: 30px; font-size: 12px; font-weight: 600; }
        .step-active { background: var(--purple-main); color: white; }
        .step-done { background: #00b894; color: white; }
        .step-pending { background: var(--bg-page); color: var(--text-muted); }
        .form-section { background: var(--bg-white); border-radius: 16px; padding: 25px 30px; margin-bottom: 20px; box-shadow: var(--shadow-card); width: 100%; }
        .form-section h2 { font-size: 18px; font-weight: 700; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 3px solid var(--purple-main); color: var(--text-primary); display: flex; align-items: center; gap: 10px; }
        .form-section h2 i { color: var(--purple-main); }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; }
        .form-group { margin-bottom: 15px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; font-size: 13px; color: var(--text-primary); }
        .form-group label .required { color: #e94560; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 14px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; background: var(--bg-page); color: var(--text-primary); font-family: inherit; transition: all 0.3s; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--purple-main); outline: none; box-shadow: 0 0 0 3px rgba(123,63,228,0.1); }
        .form-group textarea { min-height: 70px; resize: vertical; }
        .form-group .checkbox-group { display: flex; align-items: center; gap: 10px; padding: 10px 14px; background: var(--bg-page); border-radius: 10px; border: 2px solid var(--border-color); }
        .form-group .checkbox-group input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; }
        .form-group .checkbox-group label { margin: 0; cursor: pointer; font-weight: 500; font-size: 13px; }
        .declaration-box { background: var(--bg-page); border-radius: 12px; padding: 15px 20px; margin: 15px 0; }
        .declaration-item { display: flex; gap: 10px; margin-bottom: 8px; padding: 8px 12px; background: var(--bg-white); border-radius: 8px; }
        .declaration-item i { color: var(--purple-main); font-size: 16px; margin-top: 2px; }
        .declaration-item .text { font-size: 13px; color: var(--text-secondary); }
        .signature-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: 12px; }
        .signature-input { font-family: 'Courier New', monospace; font-size: 16px; letter-spacing: 1px; text-transform: uppercase; }
        .signature-match { font-size: 12px; margin-top: 4px; font-weight: 600; }
        .signature-match.match { color: #00b894; }
        .signature-match.no-match { color: #e94560; }
        .btn-row { display: flex; gap: 15px; margin-top: 20px; flex-wrap: wrap; }
        .btn-submit { padding: 14px 40px; background: var(--grad-dark); color: #fff; border: none; border-radius: 12px; font-size: 16px; font-weight: 700; cursor: pointer; transition: all 0.3s; flex: 1; }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 8px 30px rgba(123,63,228,0.35); }
        .btn-submit:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
        .btn-back { padding: 14px 25px; background: transparent; color: var(--text-primary); border: 2px solid var(--border-color); border-radius: 12px; font-size: 15px; font-weight: 600; cursor: pointer; transition: all 0.3s; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-back:hover { border-color: var(--purple-main); color: var(--purple-main); }
        .error-message { background: rgba(233,69,96,0.1); color: #e94560; padding: 14px 18px; border-radius: 12px; margin-bottom: 15px; border-left: 4px solid #e94560; font-size: 14px; }
        .success-message { background: rgba(0,184,148,0.1); color: #00b894; padding: 14px 18px; border-radius: 12px; margin-bottom: 15px; border-left: 4px solid #00b894; font-size: 14px; }
        .view-only { background: var(--bg-page); border-radius: 12px; padding: 20px; text-align: center; }
        .view-only i { font-size: 40px; color: #00b894; display: block; margin-bottom: 12px; }
        .parent-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .parent-grid .form-section-child { background: var(--bg-page); border-radius: 12px; padding: 15px 20px; }
        .parent-grid .form-section-child h4 { font-size: 15px; font-weight: 700; color: var(--purple-main); margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
        .locked-input { background: #e9ecef !important; cursor: not-allowed; color: #6c757d; font-weight: 600; }
        
        @media (max-width: 992px) { .form-grid { grid-template-columns: 1fr 1fr; } .parent-grid { grid-template-columns: 1fr; } }
        @media (max-width: 768px) {
            .form-grid { grid-template-columns: 1fr; }
            .signature-row { grid-template-columns: 1fr; }
            .page-header .steps { flex-direction: column; align-items: center; }
            .page-header .step { width: 100%; justify-content: center; }
            .form-section { padding: 15px 18px; }
            .page-content { padding: 15px !important; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'complete_profile.php'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-user">
                    <div class="user-avatar"><img src="../uploads/profiles/<?php echo $profile_photo; ?>" alt="Profile" style="width:100%; height:100%; object-fit:cover; border-radius:50%;" onerror="this.src='../assets/images/default.png'"></div>
                    <div class="user-info"><div class="user-name"><?php echo htmlspecialchars($student['full_name']); ?></div><div class="user-email"><?php echo $student['reg_number']; ?></div></div>
                </div>
            </div>
        </header>

        <main class="page-content">
            <div class="container">
                <div class="page-header">
                    <h1><i class="fa-solid fa-clipboard-list" style="color: var(--purple-main);"></i> Complete Your Profile</h1>
                    <p>Please provide all required information. This information is important for your hostel registration.</p>
                    
                    <div class="steps">
                        <span class="step step-done"><i class="fa-solid fa-check-circle"></i> Registered</span>
                        <span class="step step-done"><i class="fa-solid fa-check-circle"></i> Verified</span>
                        <span class="step step-active"><i class="fa-solid fa-pen"></i> Step 3: Profile</span>
                        <span class="step step-pending"><i class="fa-solid fa-gavel"></i> Step 4: Rules</span>
                        <span class="step step-pending"><i class="fa-solid fa-bed"></i> Step 5: Book Room</span>
                    </div>
                </div>

                <?php if($error): ?>
                    <div class="error-message"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?></div>
                <?php endif; ?>

                <?php if($success): ?>
                    <div class="success-message">
                        <i class="fa-solid fa-check-circle"></i> <?php echo $success; ?>
                    </div>
                <?php endif; ?>

                <?php if($is_completed && !$is_editable): ?>
                    <div class="view-only">
                        <i class="fa-solid fa-check-circle"></i>
                        <h3>✅ Profile Complete!</h3>
                        <p>Your profile was completed on <?php echo date('F j, Y', strtotime($student['profile_completed_date'] ?? 'now')); ?>.</p>
                        <p style="margin-top:10px;">To request changes, please contact the administration.</p>
                        <a href="dashboard.php" class="btn-back" style="margin-top:15px;"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
                    </div>
                <?php endif; ?>

                <?php if($is_editable): ?>
                <form method="POST" id="profileForm">
                    <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">

                    <div class="form-section">
                        <h2><i class="fa-solid fa-user"></i> Personal Information</h2>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" value="<?php echo htmlspecialchars($student['full_name']); ?>" disabled style="background: var(--bg-card);">
                            </div>
                            <!-- ONLY ONE Registration Number Field, editable -->
                            <div class="form-group">
                                <label>Registration Number <span class="required">*</span></label>
                                <input type="text" name="reg_number" value="<?php echo htmlspecialchars($student['reg_number'] ?? ''); ?>" placeholder="e.g. 20" required>
                            </div>
                            <div class="form-group">
                                <label>National ID <span class="required">*</span></label>
                                <input type="text" name="national_id" value="<?php echo htmlspecialchars($student['national_id'] ?? ''); ?>" placeholder="e.g., 123456789" required>
                            </div>
                            <div class="form-group">
                                <label>Date of Birth <span class="required">*</span></label>
                                <input type="date" name="date_of_birth" value="<?php echo $student['date_of_birth'] ?? ''; ?>" required>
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
                                <label>Phone Number <span class="required">*</span></label>
                                <input type="tel" name="phone" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>" placeholder="+255 700 000 000" required>
                            </div>
                            <div class="form-group">
                                <label>Alternate Phone Number</label>
                                <input type="tel" name="alternate_phone" value="<?php echo htmlspecialchars($student['alternate_phone'] ?? ''); ?>" placeholder="+255 700 000 000">
                            </div>
                            <div class="form-group">
                                <label>Email Address</label>
                                <input type="email" value="<?php echo $student['email']; ?>" disabled style="background: var(--bg-card);">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fa-solid fa-graduation-cap"></i> Academic Information</h2>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Course/Program <span class="required">*</span></label>
                                <input type="text" name="course" value="<?php echo htmlspecialchars($student['course'] ?? ''); ?>" placeholder="e.g., Computer Science" required>
                            </div>
                            <!-- LOCKED Academic Year -->
                            <div class="form-group">
                                <label>Academic Year (Locked)</label>
                                <input type="text" value="<?php echo htmlspecialchars($admin_active_year); ?>" class="locked-input" readonly>
                            </div>
                            <!-- LOCKED Semester -->
                            <div class="form-group">
                                <label>Semester (Locked)</label>
                                <input type="text" value="Semester <?php echo $admin_active_semester; ?>" class="locked-input" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fa-solid fa-people-arrows"></i> Parent Information</h2>
                        <div class="parent-grid">
                            <div class="form-section-child">
                                <h4><i class="fa-solid fa-male"></i> Father's Information</h4>
                                <div class="form-group"><label>Father's Full Name <span class="required">*</span></label><input type="text" name="father_name" value="<?php echo htmlspecialchars($student['father_name'] ?? ''); ?>" required></div>
                                <div class="form-group"><label>Father's Phone <span class="required">*</span></label><input type="tel" name="father_phone" value="<?php echo htmlspecialchars($student['father_phone'] ?? ''); ?>" required></div>
                            </div>
                            <div class="form-section-child">
                                <h4><i class="fa-solid fa-female"></i> Mother's Information</h4>
                                <div class="form-group"><label>Mother's Full Name <span class="required">*</span></label><input type="text" name="mother_name" value="<?php echo htmlspecialchars($student['mother_name'] ?? ''); ?>" required></div>
                                <div class="form-group"><label>Mother's Phone <span class="required">*</span></label><input type="tel" name="mother_phone" value="<?php echo htmlspecialchars($student['mother_phone'] ?? ''); ?>" required></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fa-solid fa-house-chimney"></i> Guardian & Address</h2>
                        <div class="form-grid">
                            <div class="form-group"><label>Guardian Name <span class="required">*</span></label><input type="text" name="guardian_name" value="<?php echo htmlspecialchars($student['guardian_name'] ?? ''); ?>" required></div>
                            <div class="form-group"><label>Guardian Phone <span class="required">*</span></label><input type="tel" name="guardian_phone" value="<?php echo htmlspecialchars($student['guardian_phone'] ?? ''); ?>" required></div>
                            <div class="form-group"><label>Guardian Relation</label><input type="text" name="guardian_relation" value="<?php echo htmlspecialchars($student['guardian_relation'] ?? ''); ?>" placeholder="e.g., Uncle, Aunt"></div>
                            <div class="form-group full-width"><label>Home Address</label><textarea name="home_address" rows="2"><?php echo htmlspecialchars($student['home_address'] ?? ''); ?></textarea></div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fa-solid fa-ambulance"></i> Emergency Contact</h2>
                        <div class="form-grid">
                            <div class="form-group"><label>Emergency Contact Name <span class="required">*</span></label><input type="text" name="emergency_name" value="<?php echo htmlspecialchars($student['emergency_contact_name'] ?? ''); ?>" required></div>
                            <div class="form-group"><label>Emergency Contact Phone <span class="required">*</span></label><input type="tel" name="emergency_phone" value="<?php echo htmlspecialchars($student['emergency_contact_phone'] ?? ''); ?>" required></div>
                            <div class="form-group"><label>Relation</label><input type="text" name="emergency_relation" value="<?php echo htmlspecialchars($student['emergency_contact_relation'] ?? ''); ?>"></div>
                        </div>
                    </div>

                    <div class="form-section" style="border-left: 4px solid #e94560;">
                        <h2><i class="fa-solid fa-heartbeat" style="color: #e94560;"></i> Health Information</h2>
                        <div class="form-grid">
                            <div class="form-group">
                                <div class="checkbox-group">
                                    <input type="checkbox" name="has_health_complications" id="has_health" <?php echo ($student['has_health_complications'] ?? '') == 'yes' ? 'checked' : ''; ?>>
                                    <label for="has_health">Has health complications</label>
                                </div>
                                <div id="healthDetails" style="<?php echo ($student['has_health_complications'] ?? '') == 'yes' ? 'display:block;' : 'display:none;'; ?> margin-top:10px;">
                                    <textarea name="health_details" rows="2" placeholder="Describe..."><?php echo htmlspecialchars($student['health_details'] ?? ''); ?></textarea>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="checkbox-group">
                                    <input type="checkbox" name="physical_disability" id="has_disability" <?php echo ($student['physical_disability'] ?? '') == 'yes' ? 'checked' : ''; ?>>
                                    <label for="has_disability">Has physical disability</label>
                                </div>
                                <div id="disabilityDetails" style="<?php echo ($student['physical_disability'] ?? '') == 'yes' ? 'display:block;' : 'display:none;'; ?> margin-top:10px;">
                                    <textarea name="disability_details" rows="2" placeholder="Describe..."><?php echo htmlspecialchars($student['disability_details'] ?? ''); ?></textarea>
                                </div>
                            </div>
                            <div class="form-group full-width"><label>Allergies (if any)</label><textarea name="allergies" rows="2"><?php echo htmlspecialchars($student['allergies'] ?? ''); ?></textarea></div>
                            <div class="form-group full-width"><label>Current Medications</label><textarea name="medications" rows="2"><?php echo htmlspecialchars($student['medications'] ?? ''); ?></textarea></div>
                            <div class="form-group full-width"><label>Emergency Instructions</label><textarea name="emergency_instructions" rows="2"><?php echo htmlspecialchars($student['emergency_instructions'] ?? ''); ?></textarea></div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fa-solid fa-file-signature"></i> Declaration</h2>
                        <div class="declaration-box">
                            <div class="declaration-item"><i class="fa-solid fa-check-circle"></i><div class="text">I certify that all information provided above is true and complete.</div></div>
                            <div class="declaration-item"><i class="fa-solid fa-check-circle"></i><div class="text">I understand that providing false information may result in disciplinary action.</div></div>
                            <div class="declaration-item"><i class="fa-solid fa-check-circle"></i><div class="text">I consent to the use of my health information for medical and safety purposes.</div></div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-group">
                                <input type="checkbox" name="agree_declaration" id="agree_declaration" value="1" required>
                                <label for="agree_declaration">I agree to the above declaration <span class="required">*</span></label>
                            </div>
                        </div>
                        <div class="signature-row">
                            <div class="form-group">
                                <label>Full Name (as signature) <span class="required">*</span></label>
                                <input type="text" name="full_name" id="fullName" class="signature-input" value="<?php echo htmlspecialchars($student['full_name']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Confirm Signature <span class="required">*</span></label>
                                <input type="text" name="signature" id="signature" class="signature-input" required>
                                <div id="signatureMatch" class="signature-match"></div>
                            </div>
                        </div>
                    </div>

                    <div class="btn-row">
                        <button type="submit" class="btn-submit" id="submitBtn" disabled>
                            <i class="fa-solid fa-check-double"></i> Save Profile & Continue
                        </button>
                        <a href="dashboard.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Cancel</a>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<script>
document.getElementById('has_health')?.addEventListener('change', function() {
    document.getElementById('healthDetails').style.display = this.checked ? 'block' : 'none';
});
document.getElementById('has_disability')?.addEventListener('change', function() {
    document.getElementById('disabilityDetails').style.display = this.checked ? 'block' : 'none';
});

const fullName = document.getElementById('fullName');
const signature = document.getElementById('signature');
const signatureMatch = document.getElementById('signatureMatch');
const submitBtn = document.getElementById('submitBtn');
const agreeCheckbox = document.getElementById('agree_declaration');

function checkMatch() {
    const agreeChecked = agreeCheckbox ? agreeCheckbox.checked : false;
    const nameVal = fullName ? fullName.value.trim() : '';
    const sigVal = signature ? signature.value.trim() : '';
    
    if (sigVal.length > 0 && nameVal.length > 0 && agreeChecked) {
        if (sigVal === nameVal) {
            signatureMatch.textContent = '✓ Signatures match!';
            signatureMatch.className = 'signature-match match';
            submitBtn.disabled = false;
        } else {
            signatureMatch.textContent = '✗ Signatures do not match';
            signatureMatch.className = 'signature-match no-match';
            submitBtn.disabled = true;
        }
    } else {
        signatureMatch.textContent = agreeChecked ? '' : 'Please agree to the declaration first';
        submitBtn.disabled = true;
    }
}

if (fullName) fullName.addEventListener('keyup', checkMatch);
if (signature) signature.addEventListener('keyup', checkMatch);
if (agreeCheckbox) agreeCheckbox.addEventListener('change', checkMatch);
setTimeout(checkMatch, 100);
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
<script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
