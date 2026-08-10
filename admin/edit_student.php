<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

$student_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.email 
    FROM students s 
    JOIN users u ON s.user_id = u.id 
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: manage_students.php');
    exit();
}

$rooms = $pdo->query("SELECT id, room_number, floor FROM rooms WHERE is_store = 0 ORDER BY floor, room_number")->fetchAll();
$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $national_id = trim($_POST['national_id']);
    $reg_number = trim($_POST['reg_number']);
    $date_of_birth = $_POST['date_of_birth'];
    $gender = $_POST['gender'];
    $phone = trim($_POST['phone']);
    $alternate_phone = trim($_POST['alternate_phone']);
    $guardian_name = trim($_POST['guardian_name']);
    $guardian_phone = trim($_POST['guardian_phone']);
    $guardian_relation = trim($_POST['guardian_relation']);
    $home_address = trim($_POST['home_address']);
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_phone = trim($_POST['emergency_phone']);
    $emergency_relation = trim($_POST['emergency_relation']);
    $physical_disability = isset($_POST['physical_disability']) ? 'yes' : 'no';
    $disability_details = trim($_POST['disability_details']);
    $has_health_complications = isset($_POST['has_health_complications']) ? 'yes' : 'no';
    $health_details = trim($_POST['health_details']);
    
    try {
        $stmt = $pdo->prepare("
            UPDATE students SET 
                full_name = ?, national_id = ?, reg_number = ?, date_of_birth = ?, gender = ?,
                phone = ?, alternate_phone = ?, guardian_name = ?, guardian_phone = ?, guardian_relation = ?,
                home_address = ?, emergency_contact_name = ?, emergency_contact_phone = ?, emergency_contact_relation = ?,
                physical_disability = ?, disability_details = ?, has_health_complications = ?, health_details = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $full_name, $national_id, $reg_number, $date_of_birth, $gender,
            $phone, $alternate_phone, $guardian_name, $guardian_phone, $guardian_relation,
            $home_address, $emergency_name, $emergency_phone, $emergency_relation,
            $physical_disability, $disability_details, $has_health_complications, $health_details, $student_id
        ]);
        $success = "Student information updated successfully!";
        
        // Refresh student data
        $stmt = $pdo->prepare("SELECT s.*, u.username, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch();
    } catch(PDOException $e) {
        $error = "Update failed: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Student - <?php echo htmlspecialchars($student['full_name']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .form-section { background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 25px; box-shadow: var(--shadow-card); }
        .form-section h3 { margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-page); color: var(--text-primary); }
        .btn-submit { background: var(--grad-dark); color: white; padding: 14px 30px; border: none; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: rgba(0,184,148,0.1); color: #00b894; border: 1px solid #00b894; }
        .alert-danger { background: rgba(233,69,96,0.1); color: #e94560; border: 1px solid #e94560; }
        .checkbox-group { display: flex; align-items: center; gap: 10px; margin: 15px 0; }
        .checkbox-group input { width: auto; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar content */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar content */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Edit Student</h1><p>Update information for <?php echo htmlspecialchars($student['full_name']); ?></p></div>
                <div class="page-header-actions"><a href="view_student.php?id=<?php echo $student_id; ?>" class="btn-outline"><i class="fa-solid fa-eye"></i> View Profile</a><a href="manage_students.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
            </div>
            
            <?php if($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
            <?php if($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-section"><h3><i class="fa-solid fa-user"></i> Personal Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Full Name *</label><input type="text" name="full_name" value="<?php echo htmlspecialchars($student['full_name']); ?>" required></div>
                    <div class="form-group"><label>National ID *</label><input type="text" name="national_id" value="<?php echo $student['national_id']; ?>" required></div>
                    <div class="form-group"><label>Registration Number *</label><input type="text" name="reg_number" value="<?php echo $student['reg_number']; ?>" required></div>
                    <div class="form-group"><label>Date of Birth</label><input type="date" name="date_of_birth" value="<?php echo $student['date_of_birth']; ?>"></div>
                    <div class="form-group"><label>Gender</label><select name="gender"><option value="male" <?php echo $student['gender']=='male'?'selected':''; ?>>Male</option><option value="female" <?php echo $student['gender']=='female'?'selected':''; ?>>Female</option><option value="other" <?php echo $student['gender']=='other'?'selected':''; ?>>Other</option></select></div>
                    <div class="form-group"><label>Phone Number</label><input type="tel" name="phone" value="<?php echo $student['phone']; ?>"></div>
                    <div class="form-group"><label>Alternate Phone</label><input type="tel" name="alternate_phone" value="<?php echo $student['alternate_phone']; ?>"></div>
                    <div class="form-group"><label>Home Address</label><textarea name="home_address" rows="2"><?php echo htmlspecialchars($student['home_address']); ?></textarea></div>
                </div></div>
                
                <div class="form-section"><h3><i class="fa-solid fa-family"></i> Guardian Information</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Guardian Name *</label><input type="text" name="guardian_name" value="<?php echo htmlspecialchars($student['guardian_name']); ?>" required></div>
                    <div class="form-group"><label>Guardian Phone *</label><input type="tel" name="guardian_phone" value="<?php echo $student['guardian_phone']; ?>" required></div>
                    <div class="form-group"><label>Guardian Relation</label><input type="text" name="guardian_relation" value="<?php echo $student['guardian_relation']; ?>"></div>
                </div></div>
                
                <div class="form-section"><h3><i class="fa-solid fa-ambulance"></i> Emergency Contact</h3>
                <div class="form-grid">
                    <div class="form-group"><label>Emergency Name</label><input type="text" name="emergency_name" value="<?php echo htmlspecialchars($student['emergency_contact_name']); ?>"></div>
                    <div class="form-group"><label>Emergency Phone</label><input type="tel" name="emergency_phone" value="<?php echo $student['emergency_contact_phone']; ?>"></div>
                    <div class="form-group"><label>Emergency Relation</label><input type="text" name="emergency_relation" value="<?php echo $student['emergency_contact_relation']; ?>"></div>
                </div></div>
                
                <div class="form-section"><h3><i class="fa-solid fa-heartbeat"></i> Health & Disability</h3>
                <div class="checkbox-group"><input type="checkbox" name="physical_disability" id="disability" <?php echo $student['physical_disability']=='yes'?'checked':''; ?>><label>Physical Disability</label></div>
                <div class="form-group" id="disability_details" style="display:<?php echo $student['physical_disability']=='yes'?'block':'none'; ?>;"><label>Disability Details</label><textarea name="disability_details" rows="2"><?php echo htmlspecialchars($student['disability_details']); ?></textarea></div>
                <div class="checkbox-group"><input type="checkbox" name="has_health_complications" id="health" <?php echo $student['has_health_complications']=='yes'?'checked':''; ?>><label>Health Complications</label></div>
                <div class="form-group" id="health_details" style="display:<?php echo $student['has_health_complications']=='yes'?'block':'none'; ?>;"><label>Health Details</label><textarea name="health_details" rows="2"><?php echo htmlspecialchars($student['health_details']); ?></textarea></div>
                </div>
                
                <button type="submit" class="btn-submit"><i class="fa-solid fa-save"></i> Save Changes</button>
            </form>
        </main>
    </div>
</div>
<script>
document.getElementById('disability').addEventListener('change', function() { document.getElementById('disability_details').style.display = this.checked ? 'block' : 'none'; });
document.getElementById('health').addEventListener('change', function() { document.getElementById('health_details').style.display = this.checked ? 'block' : 'none'; });
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>