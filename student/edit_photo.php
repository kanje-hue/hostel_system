<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

// Get student details
$stmt = $pdo->prepare("SELECT id, profile_photo FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

$profile_photo = $student['profile_photo'] ?? 'default.png';
$message = '';
$message_type = '';

if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['profile_photo'])) {
    $file = $_FILES['profile_photo'];
    
    if($file['error'] != 0) {
        $message = 'Upload error. Please try again.';
        $message_type = 'danger';
    } elseif(!in_array($file['type'], ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'])) {
        $message = 'Only JPG, PNG, and GIF images are allowed.';
        $message_type = 'danger';
    } elseif($file['size'] > 2 * 1024 * 1024) {
        $message = 'File size must be less than 2MB.';
        $message_type = 'danger';
    } else {
        // Delete old photo
        if($student['profile_photo'] && $student['profile_photo'] != 'default.png') {
            @unlink('../uploads/profiles/' . $student['profile_photo']);
        }
        
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = time() . '_' . $_SESSION['user_id'] . '.' . $ext;
        $upload_path = '../uploads/profiles/' . $filename;
        
        if(!is_dir('../uploads/profiles/')) {
            mkdir('../uploads/profiles/', 0777, true);
        }
        
        if(move_uploaded_file($file['tmp_name'], $upload_path)) {
            $stmt = $pdo->prepare("UPDATE students SET profile_photo = ? WHERE user_id = ?");
            $stmt->execute([$filename, $_SESSION['user_id']]);
            $message = 'Profile photo updated successfully!';
            $message_type = 'success';
            $profile_photo = $filename;
        } else {
            $message = 'Failed to upload photo. Please try again.';
            $message_type = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Photo - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { background: var(--bg-page); font-family: 'Poppins', sans-serif; }
        .container { max-width: 500px; margin: 50px auto; padding: 20px; }
        .card { background: var(--bg-white); border-radius: 24px; padding: 30px; box-shadow: var(--shadow-card); }
        .profile-photo { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid var(--purple-main); margin: 0 auto 20px; display: block; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; }
        .form-group input[type="file"] { width: 100%; padding: 12px; border: 2px solid var(--border-color); border-radius: 12px; background: var(--bg-page); }
        .btn { padding: 12px 24px; border: none; border-radius: 12px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .btn-primary { background: var(--purple-main); color: white; width: 100%; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(108,92,231,0.3); }
        .btn-outline { background: transparent; border: 2px solid var(--border-color); color: var(--text-primary); margin-top: 10px; width: 100%; }
        .btn-outline:hover { border-color: var(--purple-main); color: var(--purple-main); }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
        .alert-danger { background: #f8d7da; color: #721c24; border-left: 4px solid #dc3545; }
        .header { text-align: center; margin-bottom: 25px; }
        .header h1 { font-size: 24px; font-weight: 700; color: var(--text-primary); }
        .header p { color: var(--text-muted); font-size: 14px; }
        .btn-remove { background: #e94560; color: white; border: none; padding: 10px 20px; border-radius: 12px; cursor: pointer; font-weight: 600; transition: all 0.3s; margin-top: 10px; width: 100%; }
        .btn-remove:hover { background: #c82333; transform: translateY(-2px); }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="header">
            <h1><i class="fa-solid fa-camera" style="color: var(--purple-main);"></i> Edit Profile Photo</h1>
            <p>Upload a new profile photo</p>
        </div>

        <?php if($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
        <?php endif; ?>

        <img src="../uploads/profiles/<?php echo $profile_photo; ?>" 
             alt="Profile" class="profile-photo"
             onerror="this.src='../assets/images/default.png'">

        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label>Choose Photo</label>
                <input type="file" name="profile_photo" accept="image/*" required>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-upload"></i> Upload Photo</button>
        </form>

        <?php if($profile_photo != 'default.png'): ?>
            <form action="delete_photo.php" method="POST" onsubmit="return confirm('Are you sure you want to remove your profile photo?')">
                <button type="submit" class="btn-remove"><i class="fa-solid fa-trash"></i> Remove Photo</button>
            </form>
        <?php endif; ?>

        <a href="dashboard.php" class="btn btn-outline" style="text-align:center; text-decoration:none; display:block; margin-top:10px;">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
