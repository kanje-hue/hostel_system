<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

$student_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$action = isset($_GET['action']) ? $_GET['action'] : '';

if($student_id && $action) {
    if($action == 'block') {
        $reason = isset($_GET['reason']) ? $_GET['reason'] : 'Blocked by administrator';
        $stmt = $pdo->prepare("UPDATE students SET is_blocked = 1, blocked_reason = ?, blocked_date = CURDATE(), blocked_by = 'admin' WHERE id = ?");
        $stmt->execute([$reason, $student_id]);
        $_SESSION['message'] = 'Student has been blocked successfully.';
    } elseif($action == 'unblock') {
        $stmt = $pdo->prepare("UPDATE students SET is_blocked = 0, blocked_reason = NULL, blocked_date = NULL, blocked_by = NULL WHERE id = ?");
        $stmt->execute([$student_id]);
        $_SESSION['message'] = 'Student has been unblocked successfully.';
    }
    header('Location: view_student.php?id=' . $student_id);
    exit();
} elseif($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['block_student'])) {
    $student_id = $_POST['student_id'];
    $reason = $_POST['reason'];
    $release_date = $_POST['release_date'] ?: null;
    $stmt = $pdo->prepare("UPDATE students SET is_blocked = 1, blocked_reason = ?, blocked_date = CURDATE(), expected_release_date = ?, blocked_by = 'admin' WHERE id = ?");
    $stmt->execute([$reason, $release_date, $student_id]);
    $_SESSION['message'] = 'Student has been blocked.';
    header('Location: manage_students.php');
    exit();
}

$student = $pdo->prepare("SELECT full_name FROM students WHERE id = ?");
$student->execute([$student_id]);
$student_name = $student->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Block Student</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header"><div class="page-header-left"><h1>Block Student</h1><p>Block <?php echo htmlspecialchars($student_name); ?> from hostel activities</p></div></div>
            <div class="form-section">
                <form method="POST">
                    <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
                    <div class="form-group"><label>Reason for Blocking</label><textarea name="reason" class="form-control" rows="3" required placeholder="Enter reason for blocking this student..."></textarea></div>
                    <div class="form-group"><label>Expected Release Date (Optional)</label><input type="date" name="release_date" class="form-control"></div>
                    <div class="alert alert-warning"><i class="fa-solid fa-exclamation-triangle"></i> Blocked students cannot book rooms, request leave, or access certain facilities.</div>
                    <button type="submit" name="block_student" class="btn-primary">Block Student</button>
                    <a href="manage_students.php" class="btn-outline">Cancel</a>
                </form>
            </div>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>