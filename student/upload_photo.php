<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

// Check if file was uploaded
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['profile_photo'])) {
    $file = $_FILES['profile_photo'];
    
    // Check for upload errors
    if($file['error'] != 0) {
        $_SESSION['message'] = 'Upload error: ' . $file['error'];
        $_SESSION['message_type'] = 'danger';
        header('Location: dashboard.php');
        exit();
    }
    
    // Check file type
    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
    if(!in_array($file['type'], $allowed_types)) {
        $_SESSION['message'] = 'Only JPG, PNG, and GIF images are allowed.';
        $_SESSION['message_type'] = 'danger';
        header('Location: dashboard.php');
        exit();
    }
    
    // Check file size (2MB max)
    if($file['size'] > 2 * 1024 * 1024) {
        $_SESSION['message'] = 'File size must be less than 2MB.';
        $_SESSION['message_type'] = 'danger';
        header('Location: dashboard.php');
        exit();
    }
    
    // Get student ID
    $stmt = $pdo->prepare("SELECT id, profile_photo FROM students WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
    
    if(!$student) {
        $_SESSION['message'] = 'Student record not found.';
        $_SESSION['message_type'] = 'danger';
        header('Location: dashboard.php');
        exit();
    }
    
    // Delete old photo if not default
    if($student['profile_photo'] && $student['profile_photo'] != 'default.png') {
        $old_path = '../uploads/profiles/' . $student['profile_photo'];
        if(file_exists($old_path)) {
            @unlink($old_path);
        }
    }
    
    // Generate unique filename
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $filename = time() . '_' . $_SESSION['user_id'] . '.' . $ext;
    $upload_path = '../uploads/profiles/' . $filename;
    
    // Ensure directory exists
    if(!is_dir('../uploads/profiles/')) {
        mkdir('../uploads/profiles/', 0777, true);
    }
    
    // Move uploaded file
    if(move_uploaded_file($file['tmp_name'], $upload_path)) {
        // Update database
        $stmt = $pdo->prepare("UPDATE students SET profile_photo = ? WHERE user_id = ?");
        $stmt->execute([$filename, $_SESSION['user_id']]);
        
        $_SESSION['message'] = 'Profile photo updated successfully!';
        $_SESSION['message_type'] = 'success';
    } else {
        $_SESSION['message'] = 'Failed to upload photo. Please try again.';
        $_SESSION['message_type'] = 'danger';
    }
} else {
    $_SESSION['message'] = 'No file selected.';
    $_SESSION['message_type'] = 'warning';
}

header('Location: dashboard.php');
exit();
?>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
