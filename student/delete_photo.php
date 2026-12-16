<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

$stmt = $pdo->prepare("SELECT profile_photo FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$photo = $stmt->fetchColumn();

if($photo && $photo != 'default.png') {
    @unlink('../uploads/profiles/' . $photo);
    $stmt = $pdo->prepare("UPDATE students SET profile_photo = 'default.png' WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $_SESSION['message'] = 'Profile photo removed.';
    $_SESSION['message_type'] = 'success';
}

header('Location: edit_photo.php');
exit();
?>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
