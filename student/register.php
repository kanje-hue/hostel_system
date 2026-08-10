<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Get rooms for assignment
$rooms = $pdo->query("SELECT id, room_number, floor FROM rooms WHERE is_store = 0 AND status = 'available' ORDER BY floor, room_number")->fetchAll();

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Basic Information
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $full_name = trim($_POST['full_name']);
    $national_id = trim($_POST['national_id']);
    $reg_number = trim($_POST['reg_number']);
    $student_email = trim($_POST['student_email']);
    $date_of_birth = $_POST['date_of_birth'];
    $gender = $_POST['gender'];
    $phone = trim($_POST['phone']);
    $alternate_phone = trim($_POST['alternate_phone']);
    
    // Parent Information
    $mother_name = trim($_POST['mother_name']);
    $mother_phone = trim($_POST['mother_phone']);
    $mother_occupation = trim($_POST['mother_occupation']);
    $father_name = trim($_POST['father_name']);
    $father_phone = trim($_POST['father_phone']);
    $father_occupation = trim($_POST['father_occupation']);
    $parent_residence = trim($_POST['parent_residence']);
    
    // Guardian Information
    $guardian_name = trim($_POST['guardian_name']);
    $guardian_phone = trim($_POST['guardian_phone']);
    $guardian_relation = trim($_POST['guardian_relation']);
    $home_address = trim($_POST['home_address']);
    
    // Emergency Contact
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_phone = trim($_POST['emergency_phone']);
    $emergency_relation = trim($_POST['emergency_relation']);
    
    // Health Information
    $physical_disability = isset($_POST['physical_disability']) ? 'yes' : 'no';
    $disability_details = trim($_POST['disability_details']);
    $has_health_complications = isset($_POST['has_health_complications']) ? 'yes' : 'no';
    $health_details = trim($_POST['health_details']);
    
    // Course and Semester
    $course = trim($_POST['course']);
    $current_semester = (int)$_POST['current_semester'];
    $total_semesters = (int)$_POST['total_semesters'];
    
    // Room assignment
    $room_id = !empty($_POST['room_id']) ? $_POST['room_id'] : null;
    
    if(empty($username) || empty($email) || empty($password) || empty($full_name) || empty($national_id) || empty($reg_number)) {
        $error = 'Please fill in all required fields';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert into users table
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'student')");
            $stmt->execute([$username, $email, $hashed_password]);
            $user_id = $pdo->lastInsertId();
            
            // Insert into students table with all fields
            $stmt = $pdo->prepare("
                INSERT INTO students (
                    user_id, full_name, national_id, reg_number, student_email, date_of_birth, gender,
                    phone, alternate_phone, course, current_semester, total_semesters,
                    mother_name, mother_phone, mother_occupation, father_name, father_phone, father_occupation,
                    parent_residence, guardian_name, guardian_phone, guardian_relation, home_address,
                    emergency_contact_name, emergency_contact_phone, emergency_contact_relation,
                    physical_disability, disability_details, has_health_complications, health_details, room_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $user_id, $full_name, $national_id, $reg_number, $student_email, $date_of_birth, $gender,
                $phone, $alternate_phone, $course, $current_semester, $total_semesters,
                $mother_name, $mother_phone, $mother_occupation, $father_name, $father_phone, $father_occupation,
                $parent_residence, $guardian_name, $guardian_phone, $guardian_relation, $home_address,
                $emergency_name, $emergency_phone, $emergency_relation,
                $physical_disability, $disability_details, $has_health_complications, $health_details, $room_id
            ]);
            
            // Update room occupancy if room assigned
            if($room_id) {
                $pdo->prepare("UPDATE rooms SET occupied = occupied + 1 WHERE id = ?")->execute([$room_id]);
            }
            
            $pdo->commit();
            $success = "Student '$full_name' registered successfully!";
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            if($e->errorInfo[1] == 1062) {
                $error = 'Username, Email, National ID, or Registration Number already exists!';
            } else {
                $error = 'Registration failed: ' . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register Student - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .form-section { background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 25px; }
        .form-section h3 { margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-page); color: var(--text-primary); }
        .required:after { content: " *"; color: #e94560; }
        .checkbox-group { display: flex; align-items: center; gap: 10px; margin: 15px 0; }
    </style>
</head>
<body>
<!-- Similar structure as before but with all the new fields -->
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Register New Student</h1><p>Complete student registration form</p></div>
                <div class="page-header-actions"><a href="manage_students.php" class="btn-outline">Back</a></div>
            </div>
            
            <?php if($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
            <?php if($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
            
            <form method="POST">
                <!-- Account Information -->
                <div class="form-section"><h3><i class="fa-solid fa-lock"></i> Account Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label class="required">Username</label><input type="text" name="username" required></div>
                    <div class="form-group"><label class="required">Email</label><input type="email" name="email" required></div>
                    <div class="form-group"><label class="required">Password</label><input type="password" name="password" required></div>
                </div></div>
                
                <!-- Personal Information -->
                <div class="form-section"><h3><i class="fa-solid fa-user"></i> Personal Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label class="required">Full Name</label><input type="text" name="full_name" required></div>
                    <div class="form-group"><label class="required">National ID</label><input type="text" name="national_id" required></div>
                    <div class="form-group"><label class="required">Registration Number</label><input type="text" name="reg_number" required></div>
                    <div class="form-group"><label>Student Email</label><input type="email" name="student_email" placeholder="student@example.com"></div>
                    <div class="form-group"><label>Date of Birth</label><input type="date" name="date_of_birth"></div>
                    <div class="form-group"><label class="required">Gender</label><select name="gender" required><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></div>
                    <div class="form-group"><label>Phone Number</label><input type="tel" name="phone"></div>
                    <div class="form-group"><label>Alternate Phone</label><input type="tel" name="alternate_phone"></div>
                    <div class="form-group"><label>Course/Program</label><input type="text" name="course" placeholder="e.g., Computer Science"></div>
                    <div class="form-group"><label>Current Semester</label><select name="current_semester"><option value="1">Semester 1</option><option value="2">Semester 2</option><option value="3">Semester 3</option><option value="4">Semester 4</option><option value="5">Semester 5</option><option value="6">Semester 6</option></select></div>
                    <div class="form-group"><label>Total Semesters</label><select name="total_semesters"><option value="6">6 Semesters (3 Years)</option><option value="8">8 Semesters (4 Years)</option></select></div>
                </div></div>
                
                <!-- Mother's Information -->
                <div class="form-section"><h3><i class="fa-solid fa-female"></i> Mother's Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Mother's Full Name</label><input type="text" name="mother_name"></div>
                    <div class="form-group"><label>Mother's Phone</label><input type="tel" name="mother_phone"></div>
                    <div class="form-group"><label>Mother's Occupation</label><input type="text" name="mother_occupation"></div>
                </div></div>
                
                <!-- Father's Information -->
                <div class="form-section"><h3><i class="fa-solid fa-male"></i> Father's Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Father's Full Name</label><input type="text" name="father_name"></div>
                    <div class="form-group"><label>Father's Phone</label><input type="tel" name="father_phone"></div>
                    <div class="form-group"><label>Father's Occupation</label><input type="text" name="father_occupation"></div>
                </div></div>
                
                <!-- Guardian & Residence -->
                <div class="form-section"><h3><i class="fa-solid fa-house"></i> Guardian & Residence Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Parent/Guardian Residence Address</label><textarea name="parent_residence" rows="2"></textarea></div>
                    <div class="form-group"><label>Guardian Name</label><input type="text" name="guardian_name"></div>
                    <div class="form-group"><label>Guardian Phone</label><input type="tel" name="guardian_phone"></div>
                    <div class="form-group"><label>Guardian Relation</label><input type="text" name="guardian_relation" placeholder="e.g., Father, Mother, Uncle"></div>
                    <div class="form-group"><label>Home Address</label><textarea name="home_address" rows="2"></textarea></div>
                </div></div>
                
                <!-- Emergency Contact -->
                <div class="form-section"><h3><i class="fa-solid fa-ambulance"></i> Emergency Contact</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Emergency Contact Name</label><input type="text" name="emergency_name"></div>
                    <div class="form-group"><label>Emergency Contact Phone</label><input type="tel" name="emergency_phone"></div>
                    <div class="form-group"><label>Emergency Relation</label><input type="text" name="emergency_relation"></div>
                </div></div>
                
                <!-- Health & Disability -->
                <div class="form-section"><h3><i class="fa-solid fa-heartbeat"></i> Health & Disability Information</h3>
                <div class="checkbox-group"><input type="checkbox" name="physical_disability" id="disability"><label>Student has physical disability</label></div>
                <div class="form-group" id="disability_details" style="display:none;"><label>Disability Details</label><textarea name="disability_details" rows="2"></textarea></div>
                <div class="checkbox-group"><input type="checkbox" name="has_health_complications" id="health"><label>Student has health complications</label></div>
                <div class="form-group" id="health_details" style="display:none;"><label>Health Details</label><textarea name="health_details" rows="2"></textarea></div>
                </div>
                
                <!-- Room Assignment -->
                <div class="form-section"><h3><i class="fa-solid fa-bed"></i> Room Assignment</h3>
                <div class="form-group"><label>Assign Room (Optional)</label>
                <select name="room_id"><option value="">-- Select Room --</option>
                <?php foreach($rooms as $room): ?><option value="<?php echo $room['id']; ?>">Room <?php echo $room['room_number']; ?> (<?php echo $room['floor']; ?> Floor)</option><?php endforeach; ?>
                </select></div></div>
                
                <button type="submit" class="btn-primary"><i class="fa-solid fa-save"></i> Register Student</button>
            </form>
        </main>
    </div>
</div>
<script>
document.getElementById('disability').addEventListener('change', function() {
    document.getElementById('disability_details').style.display = this.checked ? 'block' : 'none';
});
document.getElementById('health').addEventListener('change', function() {
    document.getElementById('health_details').style.display = this.checked ? 'block' : 'none';
});
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>