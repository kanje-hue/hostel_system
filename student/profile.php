<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../login.php');
    exit();
}

$stmt = $pdo->prepare("SELECT s.*, u.username, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: ../login.php');
    exit();
}

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $phone = trim($_POST['phone']);
    $alternate_phone = trim($_POST['alternate_phone']);
    $guardian_name = trim($_POST['guardian_name']);
    $guardian_phone = trim($_POST['guardian_phone']);
    $guardian_relation = trim($_POST['guardian_relation']);
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_phone = trim($_POST['emergency_phone']);
    $emergency_relation = trim($_POST['emergency_relation']);
    
    $stmt = $pdo->prepare("
        UPDATE students SET 
            phone = ?, alternate_phone = ?, guardian_name = ?, guardian_phone = ?, guardian_relation = ?,
            emergency_contact_name = ?, emergency_contact_phone = ?, emergency_contact_relation = ?
        WHERE id = ?
    ");
    $stmt->execute([$phone, $alternate_phone, $guardian_name, $guardian_phone, $guardian_relation,
                    $emergency_name, $emergency_phone, $emergency_relation, $student['id']]);
    $success = "Profile updated successfully!";
    
    // Refresh data
    $stmt = $pdo->prepare("SELECT s.*, u.username, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Profile - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .profile-section { background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 25px; box-shadow: var(--shadow-card); }
        .profile-section h3 { margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; }
        .info-item { padding: 10px 0; border-bottom: 1px solid var(--border-color); }
        .info-label { font-weight: 600; width: 140px; display: inline-block; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group input { width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-page); color: var(--text-primary); }
        .btn-save { background: var(--grad-dark); color: white; padding: 12px 30px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: rgba(0,184,148,0.1); color: #00b894; border: 1px solid #00b894; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header"><div class="page-header-left"><h1>My Profile</h1><p>View and update your personal information</p></div><div class="page-header-actions"><a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a></div></div>
            
            <?php if($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
            
            <div class="profile-section"><h3><i class="fa-solid fa-user"></i> Personal Information (Read Only)</h3>
            <div class="info-grid"><div class="info-item"><span class="info-label">Full Name:</span> <?php echo htmlspecialchars($student['full_name']); ?></div><div class="info-item"><span class="info-label">Registration Number:</span> <?php echo $student['reg_number']; ?></div><div class="info-item"><span class="info-label">National ID:</span> <?php echo $student['national_id']; ?></div><div class="info-item"><span class="info-label">Gender:</span> <?php echo ucfirst($student['gender']); ?></div><div class="info-item"><span class="info-label">Date of Birth:</span> <?php echo $student['date_of_birth'] ?: 'N/A'; ?></div><div class="info-item"><span class="info-label">Email:</span> <?php echo $student['email']; ?></div><div class="info-item"><span class="info-label">Username:</span> <?php echo $student['username']; ?></div></div></div>
            
            <div class="profile-section"><h3><i class="fa-solid fa-address-card"></i> Contact Information</h3>
            <form method="POST">
                <div class="info-grid">
                    <div class="form-group"><label>Phone Number</label><input type="tel" name="phone" value="<?php echo $student['phone']; ?>"></div>
                    <div class="form-group"><label>Alternate Phone</label><input type="tel" name="alternate_phone" value="<?php echo $student['alternate_phone']; ?>"></div>
                    <div class="form-group"><label>Guardian Name</label><input type="text" name="guardian_name" value="<?php echo htmlspecialchars($student['guardian_name']); ?>"></div>
                    <div class="form-group"><label>Guardian Phone</label><input type="tel" name="guardian_phone" value="<?php echo $student['guardian_phone']; ?>"></div>
                    <div class="form-group"><label>Guardian Relation</label><input type="text" name="guardian_relation" value="<?php echo $student['guardian_relation']; ?>"></div>
                    <div class="form-group"><label>Emergency Contact Name</label><input type="text" name="emergency_name" value="<?php echo htmlspecialchars($student['emergency_contact_name']); ?>"></div>
                    <div class="form-group"><label>Emergency Contact Phone</label><input type="tel" name="emergency_phone" value="<?php echo $student['emergency_contact_phone']; ?>"></div>
                    <div class="form-group"><label>Emergency Contact Relation</label><input type="text" name="emergency_relation" value="<?php echo $student['emergency_contact_relation']; ?>"></div>
                </div>
                <button type="submit" class="btn-save" style="margin-top: 20px;"><i class="fa-solid fa-save"></i> Update Profile</button>
            </form></div>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>