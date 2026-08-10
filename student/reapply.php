<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../login.php');
    exit();
}

// Get student details
$stmt = $pdo->prepare("
    SELECT s.*, u.username 
    FROM students s 
    JOIN users u ON s.user_id = u.id 
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: ../login.php');
    exit();
}

// Check if student has agreed to rules
if($student['agreed_to_rules'] != 1) {
    header('Location: rules_agreement.php');
    exit();
}

// Get semester settings
$settings = $pdo->query("SELECT * FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$current_semester = $settings['current_semester'] ?? 1;
$total_semesters = $student['total_semesters'] ?? 6;

// Check if student already applied for this semester
$existing_application = $pdo->prepare("
    SELECT * FROM semester_applications 
    WHERE student_id = ? AND semester = ? 
    ORDER BY id DESC LIMIT 1
");
$existing_application->execute([$student['id'], $current_semester]);
$application = $existing_application->fetch();

$error = '';
$success = '';
$show_form = true;

// If already approved, show message
if($application && $application['status'] == 'approved') {
    $show_form = false;
    $success = 'Your application for Semester ' . $current_semester . ' has been approved! You can now book a room.';
} elseif($application && $application['status'] == 'pending') {
    $show_form = false;
    $success = 'Your application is pending review. Please check back later.';
} elseif($application && $application['status'] == 'rejected') {
    $show_form = true;
    $error = 'Your previous application was rejected. You can submit a new application.';
}

// Handle form submission
if($_SERVER['REQUEST_METHOD'] == 'POST' && $show_form) {
    // Update parent information
    $mother_name = trim($_POST['mother_name']);
    $mother_phone = trim($_POST['mother_phone']);
    $mother_occupation = trim($_POST['mother_occupation']);
    $father_name = trim($_POST['father_name']);
    $father_phone = trim($_POST['father_phone']);
    $father_occupation = trim($_POST['father_occupation']);
    $parent_residence = trim($_POST['parent_residence']);
    $student_email = trim($_POST['student_email']);
    
    // Application details
    $semester = (int)$_POST['semester'];
    $application_reason = trim($_POST['application_reason']);
    
    // Signature and declaration
    $signature = trim($_POST['signature']);
    $full_name = trim($_POST['full_name']);
    $agree_declaration = isset($_POST['agree_declaration']) ? 1 : 0;
    
    if($agree_declaration != 1) {
        $error = 'You must agree to the declaration to submit your application.';
    } elseif($signature !== $full_name) {
        $error = 'Your signature must match your full name exactly.';
    } elseif(empty($application_reason)) {
        $error = 'Please provide a reason for your application.';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Update student information with parent details
            $stmt = $pdo->prepare("
                UPDATE students SET 
                    mother_name = ?, mother_phone = ?, mother_occupation = ?,
                    father_name = ?, father_phone = ?, father_occupation = ?,
                    parent_residence = ?, student_email = ?, current_semester = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $mother_name, $mother_phone, $mother_occupation,
                $father_name, $father_phone, $father_occupation,
                $parent_residence, $student_email, $semester, $student['id']
            ]);
            
            // Insert or update application
            if($application) {
                $stmt = $pdo->prepare("
                    UPDATE semester_applications 
                    SET semester = ?, application_reason = ?, status = 'pending', created_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$semester, $application_reason, $application['id']]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO semester_applications (student_id, semester, application_reason, status)
                    VALUES (?, ?, ?, 'pending')
                ");
                $stmt->execute([$student['id'], $semester, $application_reason]);
            }
            
            // Update student application status
            $pdo->prepare("
                UPDATE students SET application_status = 'pending', application_reason = ?, application_date = NOW()
                WHERE id = ?
            ")->execute([$application_reason, $student['id']]);
            
            $pdo->commit();
            $success = 'Application submitted successfully! Awaiting approval.';
            $show_form = false;
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Submission failed: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Hostel Application - Semester <?php echo $current_semester; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .form-section {
            background: var(--bg-white);
            border-radius: 24px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-card);
        }
        .form-section h3 {
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--purple-main);
            font-size: 18px;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            font-size: 13px;
        }
        .form-group label .required {
            color: #e94560;
        }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            background: var(--bg-page);
            color: var(--text-primary);
            font-size: 14px;
            transition: all 0.3s;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: var(--purple-main);
            box-shadow: 0 0 0 3px rgba(123,63,228,0.1);
        }
        .declaration-box {
            background: var(--bg-page);
            border-radius: 16px;
            padding: 20px;
            margin: 20px 0;
        }
        .declaration-item {
            display: flex;
            gap: 12px;
            margin-bottom: 15px;
            padding: 8px;
        }
        .declaration-item i {
            color: var(--purple-main);
            margin-top: 3px;
        }
        .signature-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 20px;
        }
        .signature-input {
            font-family: 'Courier New', monospace;
            font-size: 16px;
            letter-spacing: 1px;
        }
        .alert-success {
            background: rgba(0,184,148,0.1);
            color: #00b894;
            padding: 15px;
            border-radius: 12px;
            border-left: 4px solid #00b894;
            margin-bottom: 20px;
        }
        @media (max-width: 768px) {
            .signature-row { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Hostel Application Form</h1>
                    <p>Semester <?php echo $current_semester; ?> of <?php echo $total_semesters; ?> | Academic Year: <?php echo $settings['academic_year'] ?? '2024/2025'; ?></p>
                </div>
                <div class="page-header-actions">
                    <a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
                </div>
            </div>

            <?php if($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <?php if($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>

            <?php if($show_form): ?>
            <form method="POST">
                <!-- Student Information Section -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-user-graduate"></i> Student Information</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Full Name *</label>
                            <input type="text" value="<?php echo htmlspecialchars($student['full_name']); ?>" readonly style="background: var(--bg-card);">
                        </div>
                        <div class="form-group">
                            <label>Registration Number *</label>
                            <input type="text" value="<?php echo $student['reg_number']; ?>" readonly style="background: var(--bg-card);">
                        </div>
                        <div class="form-group">
                            <label>National ID *</label>
                            <input type="text" value="<?php echo $student['national_id']; ?>" readonly style="background: var(--bg-card);">
                        </div>
                        <div class="form-group">
                            <label>Student Email *</label>
                            <input type="email" name="student_email" class="form-control" value="<?php echo $student['student_email'] ?: $student['email']; ?>" required placeholder="your.email@example.com">
                        </div>
                        <div class="form-group">
                            <label>Phone Number *</label>
                            <input type="tel" name="phone" class="form-control" value="<?php echo $student['phone']; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Gender *</label>
                            <input type="text" value="<?php echo ucfirst($student['gender']); ?>" readonly style="background: var(--bg-card);">
                        </div>
                        <div class="form-group">
                            <label>Course/Program *</label>
                            <input type="text" name="course" class="form-control" value="<?php echo $student['course'] ?? ''; ?>" required placeholder="e.g., Computer Science">
                        </div>
                        <div class="form-group">
                            <label>Applying for Semester *</label>
                            <select name="semester" class="form-control" required>
                                <option value="<?php echo $current_semester; ?>">Semester <?php echo $current_semester; ?> (Current)</option>
                                <?php for($i = $current_semester + 1; $i <= $total_semesters; $i++): ?>
                                    <option value="<?php echo $i; ?>">Semester <?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Mother's Information -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-female"></i> Mother's Information</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Mother's Full Name</label>
                            <input type="text" name="mother_name" class="form-control" value="<?php echo htmlspecialchars($student['mother_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label>Mother's Phone Number</label>
                            <input type="tel" name="mother_phone" class="form-control" value="<?php echo $student['mother_phone'] ?? ''; ?>">
                        </div>
                        <div class="form-group">
                            <label>Mother's Occupation</label>
                            <input type="text" name="mother_occupation" class="form-control" value="<?php echo htmlspecialchars($student['mother_occupation'] ?? ''); ?>" placeholder="e.g., Teacher, Business, Homemaker">
                        </div>
                    </div>
                </div>

                <!-- Father's Information -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-male"></i> Father's Information</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Father's Full Name</label>
                            <input type="text" name="father_name" class="form-control" value="<?php echo htmlspecialchars($student['father_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label>Father's Phone Number</label>
                            <input type="tel" name="father_phone" class="form-control" value="<?php echo $student['father_phone'] ?? ''; ?>">
                        </div>
                        <div class="form-group">
                            <label>Father's Occupation</label>
                            <input type="text" name="father_occupation" class="form-control" value="<?php echo htmlspecialchars($student['father_occupation'] ?? ''); ?>" placeholder="e.g., Engineer, Farmer, Business">
                        </div>
                    </div>
                </div>

                <!-- Parent/Guardian Information -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-house-chimney"></i> Parent/Guardian Residence & Contact</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Home/Residence Address *</label>
                            <textarea name="parent_residence" class="form-control" rows="2" required placeholder="Full residential address of parents/guardian"><?php echo htmlspecialchars($student['parent_residence'] ?? $student['home_address'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Guardian/Alternate Contact Name</label>
                            <input type="text" name="guardian_name" class="form-control" value="<?php echo htmlspecialchars($student['guardian_name']); ?>">
                        </div>
                        <div class="form-group">
                            <label>Guardian Phone Number</label>
                            <input type="tel" name="guardian_phone" class="form-control" value="<?php echo $student['guardian_phone']; ?>">
                        </div>
                    </div>
                </div>

                <!-- Health Information -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-heartbeat"></i> Health Information</h3>
                    <div class="form-group">
                        <label>Do you have any health complications? *</label>
                        <select name="has_health_complications" class="form-control" required>
                            <option value="no" <?php echo $student['has_health_complications'] == 'no' ? 'selected' : ''; ?>>No</option>
                            <option value="yes" <?php echo $student['has_health_complications'] == 'yes' ? 'selected' : ''; ?>>Yes</option>
                        </select>
                    </div>
                    <div class="form-group" id="healthDetailsGroup" style="display: <?php echo $student['has_health_complications'] == 'yes' ? 'block' : 'none'; ?>;">
                        <label>Please provide details of your health condition</label>
                        <textarea name="health_details" class="form-control" rows="3" placeholder="Describe any allergies, chronic conditions, medications, or special requirements"><?php echo htmlspecialchars($student['health_details']); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Do you have any physical disability? *</label>
                        <select name="physical_disability" class="form-control" required>
                            <option value="no" <?php echo $student['physical_disability'] == 'no' ? 'selected' : ''; ?>>No</option>
                            <option value="yes" <?php echo $student['physical_disability'] == 'yes' ? 'selected' : ''; ?>>Yes (will be assigned to ground floor)</option>
                        </select>
                    </div>
                    <div class="form-group" id="disabilityDetailsGroup" style="display: <?php echo $student['physical_disability'] == 'yes' ? 'block' : 'none'; ?>;">
                        <label>Disability Details</label>
                        <textarea name="disability_details" class="form-control" rows="2" placeholder="Describe the disability and any special requirements"><?php echo htmlspecialchars($student['disability_details']); ?></textarea>
                    </div>
                </div>

                <!-- Reason for Application -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-pen"></i> Reason for Application</h3>
                    <div class="form-group">
                        <label>Why do you need hostel accommodation? *</label>
                        <textarea name="application_reason" class="form-control" rows="4" required placeholder="Please provide a detailed explanation of why you need hostel accommodation for this semester..."><?php echo htmlspecialchars($application ? $application['application_reason'] : ''); ?></textarea>
                    </div>
                </div>

                <!-- Declaration Section -->
                <div class="form-section">
                    <h3><i class="fa-solid fa-file-signature"></i> Declaration</h3>
                    <div class="declaration-box">
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div>I have carefully read and understood all the rules and regulations of the hostel. I will follow rules and regulations and subsequent changes/directions if any as laid down by the management.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div>I understand that a suitable action can be taken against me if I do not abide by the rules and regulations of the hostel. If I leave the hostel either on my own or I am expelled from the hostel in the midst of the semester, I will not be entitled to claim any refund.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div>I certify that the information provided above is true to the best of my knowledge and belief. I further declare that anything happen to me or any kind of mishaps occur outside/inside of the hostel due to my negligence/fault, the hostel authority will not be responsible for that.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div>I understand that in case of any natural calamities, the management will not be responsible for any losses and damages.</div>
                        </div>
                    </div>

                    <div class="form-group" style="margin: 15px 0;">
                        <div class="checkbox-group">
                            <input type="checkbox" name="agree_declaration" value="1" id="agreeDeclaration" required style="width: 20px; height: 20px; margin-right: 10px;">
                            <label for="agreeDeclaration">I hereby confirm that I have read, understood, and agree to the above declaration *</label>
                        </div>
                    </div>

                    <div class="signature-row">
                        <div class="form-group">
                            <label>Full Name (as signature) *</label>
                            <input type="text" name="full_name" id="fullName" class="form-control signature-input" 
                                   value="<?php echo htmlspecialchars($student['full_name']); ?>" 
                                   placeholder="Type your full name as signature" required>
                        </div>
                        <div class="form-group">
                            <label>Confirm Signature *</label>
                            <input type="text" name="signature" id="signature" class="form-control signature-input" 
                                   placeholder="Re-type your full name to confirm" required>
                            <div id="signatureMatch" style="font-size: 12px; margin-top: 5px;"></div>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" class="btn-outline" onclick="history.back()">Cancel</button>
                    <button type="submit" class="btn-primary" id="submitBtn" disabled>
                        <i class="fa-solid fa-paper-plane"></i> Submit Application
                    </button>
                </div>
            </form>
            <?php endif; ?>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
// Show/hide health details based on selection
document.querySelector('select[name="has_health_complications"]').addEventListener('change', function() {
    document.getElementById('healthDetailsGroup').style.display = this.value === 'yes' ? 'block' : 'none';
});

document.querySelector('select[name="physical_disability"]').addEventListener('change', function() {
    document.getElementById('disabilityDetailsGroup').style.display = this.value === 'yes' ? 'block' : 'none';
});

// Signature match check
const fullName = document.getElementById('fullName');
const signature = document.getElementById('signature');
const signatureMatch = document.getElementById('signatureMatch');
const submitBtn = document.getElementById('submitBtn');
const agreeCheckbox = document.getElementById('agreeDeclaration');

function checkMatch() {
    const agreeChecked = agreeCheckbox ? agreeCheckbox.checked : true;
    if(signature.value.length > 0 && fullName.value.length > 0 && agreeChecked) {
        if(signature.value === fullName.value) {
            signatureMatch.innerHTML = '✓ Signatures match!';
            signatureMatch.style.color = '#00b894';
            submitBtn.disabled = false;
        } else {
            signatureMatch.innerHTML = '✗ Signatures do not match';
            signatureMatch.style.color = '#e94560';
            submitBtn.disabled = true;
        }
    } else {
        signatureMatch.innerHTML = agreeChecked ? '' : 'Please agree to the declaration';
        submitBtn.disabled = true;
    }
}

if(fullName) fullName.addEventListener('keyup', checkMatch);
if(signature) signature.addEventListener('keyup', checkMatch);
if(agreeCheckbox) agreeCheckbox.addEventListener('change', checkMatch);
</script>
</body>
</html>