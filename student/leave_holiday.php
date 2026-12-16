<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

$stmt = $pdo->prepare("SELECT s.*, u.username FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if($student['is_blocked']) {
    $_SESSION['message'] = 'Your account is blocked. You cannot request leave.';
    header('Location: dashboard.php');
    exit();
}

$gender = $student['gender'];
$reviewer_role = ($gender == 'female') ? 'matron' : 'patron';

// Check holiday leave settings
$holiday_settings = $pdo->prepare("SELECT * FROM holiday_leave_settings WHERE role = ?");
$holiday_settings->execute([$reviewer_role]);
$holiday_setting = $holiday_settings->fetch();
$holiday_open = $holiday_setting && $holiday_setting['is_open'] == 1;

if(!$holiday_open) {
    $_SESSION['message'] = 'Holiday leave is currently closed.';
    header('Location: leave_request.php');
    exit();
}

// Check pending leave
$pending_check = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE student_id = ? AND status = 'pending'");
$pending_check->execute([$student['id']]);
$has_pending = $pending_check->fetchColumn() > 0;

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if($has_pending) {
        $error = 'You already have a pending leave request.';
    } else {
        $student_course = trim($_POST['student_course']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $destination = trim($_POST['destination']);
        $staying_with = $_POST['staying_with'];
        $staying_with_other = ($staying_with == 'other') ? trim($_POST['staying_with_other']) : null;
        $guardian_during_leave = trim($_POST['guardian_during_leave']);
        $guardian_phone = trim($_POST['guardian_phone_during_leave']);
        $guardian_address = trim($_POST['guardian_address_during_leave']);
        $reason = trim($_POST['reason']);
        
        if(empty($start_date) || empty($end_date) || empty($destination) || empty($reason)) {
            $error = 'Please fill in all required fields.';
        } elseif($start_date > $end_date) {
            $error = 'Start date cannot be after end date.';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO leave_requests (
                    student_id, student_course, start_date, end_date, destination, 
                    staying_with, staying_with_other, guardian_during_leave, 
                    guardian_phone_during_leave, guardian_address_during_leave, 
                    reason, reviewer_role, status, leave_type
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'holiday')
            ");
            $stmt->execute([
                $student['id'], $student_course, $start_date, $end_date, $destination,
                $staying_with, $staying_with_other, $guardian_during_leave,
                $guardian_phone, $guardian_address, $reason, $reviewer_role
            ]);
            $success = 'Holiday leave request submitted successfully! Waiting for approval from ' . ucfirst($reviewer_role) . '.';
        }
    }
}

// Get previous holiday leave requests
$leaves = $pdo->prepare("
    SELECT l.*, 
           CASE 
               WHEN l.reviewer_role = 'matron' THEN 'Matron' 
               ELSE 'Patron' 
           END as reviewer_name
    FROM leave_requests l 
    WHERE l.student_id = ? AND l.leave_type = 'holiday'
    ORDER BY l.created_at DESC 
    LIMIT 10
");
$leaves->execute([$student['id']]);
$leaves = $leaves->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Holiday Leave Request - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .form-section { background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 25px; box-shadow: var(--shadow-card); }
        .form-section h3 { margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group label .required { color: #e94560; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 12px; background: var(--bg-page); color: var(--text-primary); font-family: inherit; }
        .holiday-info { background: rgba(253,203,110,0.12); border-left: 4px solid #fdcb6e; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; }
        @media (max-width: 768px) { .form-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <?php require_once '_sidebar.php'; ?>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1><i class="fa-solid fa-umbrella-beach" style="color: var(--accent-warning);"></i> Holiday Leave Request</h1><p>Submit a holiday leave request</p></div>
                <div class="page-header-actions"><a href="leave_request.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
            </div>

            <?php if($holiday_setting && ($holiday_setting['start_date'] || $holiday_setting['end_date'])): ?>
            <div class="holiday-info">
                <i class="fa-solid fa-info-circle"></i> <strong>Holiday Period:</strong>
                <?php if($holiday_setting['start_date']): ?>
                    <?php echo date('M j, Y', strtotime($holiday_setting['start_date'])); ?>
                <?php endif; ?>
                <?php if($holiday_setting['end_date']): ?>
                    to <?php echo date('M j, Y', strtotime($holiday_setting['end_date'])); ?>
                <?php endif; ?>
                <?php if($holiday_setting['deadline_date']): ?>
                    <br><strong>Deadline:</strong> <?php echo date('M j, Y', strtotime($holiday_setting['deadline_date'])); ?>
                <?php endif; ?>
                <?php if($holiday_setting['notes']): ?>
                    <br><small><?php echo htmlspecialchars($holiday_setting['notes']); ?></small>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
            <?php if($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>

            <?php if(!$has_pending): ?>
            <form method="POST">
                <div class="form-section">
                    <h3><i class="fa-solid fa-user-graduate"></i> Student Information</h3>
                    <div class="form-grid">
                        <div class="form-group"><label>Full Name</label><input type="text" value="<?php echo htmlspecialchars($student['full_name']); ?>" disabled style="background: var(--bg-card);"></div>
                        <div class="form-group"><label>Registration Number</label><input type="text" value="<?php echo $student['reg_number']; ?>" disabled style="background: var(--bg-card);"></div>
                        <div class="form-group"><label>Course/Program *</label><input type="text" name="student_course" value="<?php echo $student['course'] ?? ''; ?>" required></div>
                        <div class="form-group"><label>Student ID</label><input type="text" value="<?php echo $student['national_id']; ?>" disabled style="background: var(--bg-card);"></div>
                    </div>
                </div>

                <div class="form-section">
                    <h3><i class="fa-solid fa-calendar-alt"></i> Leave Details</h3>
                    <div class="form-grid">
                        <div class="form-group"><label>Start Date *</label><input type="date" name="start_date" required></div>
                        <div class="form-group"><label>End Date *</label><input type="date" name="end_date" required></div>
                        <div class="form-group"><label>Destination *</label><input type="text" name="destination" placeholder="e.g., Dar es Salaam, Arusha" required></div>
                        <div class="form-group"><label>Staying With *</label>
                            <select name="staying_with" id="staying_with" required>
                                <option value="">-- Select --</option>
                                <option value="parents">Parents</option>
                                <option value="guardian">Guardian</option>
                                <option value="friends">Friends</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="form-group" id="other_group" style="display:none;"><label>Please specify</label><input type="text" name="staying_with_other"></div>
                    </div>
                </div>

                <div class="form-section">
                    <h3><i class="fa-solid fa-phone-alt"></i> Guardian / Emergency Contact During Leave</h3>
                    <div class="form-grid">
                        <div class="form-group"><label>Contact Person Name *</label><input type="text" name="guardian_during_leave" required></div>
                        <div class="form-group"><label>Contact Phone Number *</label><input type="tel" name="guardian_phone_during_leave" required></div>
                        <div class="form-group"><label>Contact Address *</label><textarea name="guardian_address_during_leave" rows="2" required></textarea></div>
                    </div>
                </div>

                <div class="form-section">
                    <h3><i class="fa-solid fa-file-alt"></i> Reason for Leave</h3>
                    <div class="form-group"><label>Reason *</label><textarea name="reason" rows="4" required></textarea></div>
                </div>

                <button type="submit" class="btn-primary" style="padding: 14px 40px; font-size: 16px;"><i class="fa-solid fa-paper-plane"></i> Submit Holiday Leave</button>
            </form>
            <?php endif; ?>

            <!-- Previous Holiday Leaves -->
            <div class="form-section" style="margin-top:30px;">
                <h3><i class="fa-solid fa-history"></i> Holiday Leave History</h3>
                <?php if(count($leaves) > 0): ?>
                    <table class="data-table">
                        <thead><tr><th>Period</th><th>Destination</th><th>Reviewer</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach($leaves as $l): ?>
                            <tr>
                                <td><?php echo date('M j', strtotime($l['start_date'])); ?> - <?php echo date('M j', strtotime($l['end_date'])); ?></td>
                                <td><?php echo htmlspecialchars($l['destination']); ?></td>
                                <td><?php echo $l['reviewer_name']; ?></td>
                                <td><span class="badge badge-<?php echo $l['status'] == 'approved' ? 'success' : ($l['status'] == 'pending' ? 'warning' : 'danger'); ?>"><?php echo ucfirst($l['status']); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No holiday leave requests found.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<script>
document.getElementById('staying_with').addEventListener('change', function() {
    document.getElementById('other_group').style.display = this.value === 'other' ? 'block' : 'none';
});
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
