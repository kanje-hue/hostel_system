<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

$student_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.email, r.room_number, r.floor, 
           (SELECT bed_number FROM beds WHERE student_id = s.id LIMIT 1) as bed_number
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: manage_students.php');
    exit();
}

// Get payment history
$payments = $pdo->prepare("SELECT * FROM payments WHERE student_id = ? ORDER BY id DESC");
$payments->execute([$student_id]);
$payments = $payments->fetchAll();

// Get leave requests
$leaves = $pdo->prepare("SELECT * FROM leave_requests WHERE student_id = ? ORDER BY created_at DESC");
$leaves->execute([$student_id]);
$leaves = $leaves->fetchAll();

// Get health records
$health = $pdo->prepare("SELECT * FROM health_records WHERE student_id = ?");
$health->execute([$student_id]);
$health = $health->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Details - <?php echo htmlspecialchars($student['full_name']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .info-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 20px; box-shadow: var(--shadow-card); }
        .info-card h3 { margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--purple-main); }
        .info-row { display: flex; padding: 8px 0; border-bottom: 1px solid var(--border-color); }
        .info-label { width: 150px; font-weight: 600; }
        .info-value { flex: 1; }
        .health-critical { background: rgba(233,69,96,0.1); border-left: 4px solid #e94560; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* include sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* include topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Student Details</h1><p>Complete information for <?php echo htmlspecialchars($student['full_name']); ?></p></div>
                <div class="page-header-actions">
                    <a href="edit_student.php?id=<?php echo $student_id; ?>" class="btn-primary"><i class="fa-solid fa-edit"></i> Edit</a>
                    <a href="manage_students.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
                </div>
            </div>
            
            <div class="info-grid">
                <!-- Personal Information -->
                <div class="info-card">
                    <h3><i class="fa-solid fa-user"></i> Personal Information</h3>
                    <div class="info-row"><div class="info-label">Full Name:</div><div class="info-value"><?php echo htmlspecialchars($student['full_name']); ?></div></div>
                    <div class="info-row"><div class="info-label">Registration Number:</div><div class="info-value"><?php echo $student['reg_number']; ?></div></div>
                    <div class="info-row"><div class="info-label">National ID:</div><div class="info-value"><?php echo $student['national_id']; ?></div></div>
                    <div class="info-row"><div class="info-label">Date of Birth:</div><div class="info-value"><?php echo $student['date_of_birth'] ?: 'N/A'; ?></div></div>
                    <div class="info-row"><div class="info-label">Gender:</div><div class="info-value"><?php echo ucfirst($student['gender']); ?></div></div>
                    <div class="info-row"><div class="info-label">Phone:</div><div class="info-value"><?php echo $student['phone'] ?: 'N/A'; ?></div></div>
                    <div class="info-row"><div class="info-label">Alternate Phone:</div><div class="info-value"><?php echo $student['alternate_phone'] ?: 'N/A'; ?></div></div>
                    <div class="info-row"><div class="info-label">Email:</div><div class="info-value"><?php echo $student['email']; ?></div></div>
                    <div class="info-row"><div class="info-label">Home Address:</div><div class="info-value"><?php echo nl2br(htmlspecialchars($student['home_address'] ?: 'N/A')); ?></div></div>
                </div>
                
                <!-- Guardian & Emergency -->
                <div class="info-card">
                    <h3><i class="fa-solid fa-family"></i> Guardian Information</h3>
                    <div class="info-row"><div class="info-label">Guardian Name:</div><div class="info-value"><?php echo htmlspecialchars($student['guardian_name']); ?></div></div>
                    <div class="info-row"><div class="info-label">Guardian Phone:</div><div class="info-value"><?php echo $student['guardian_phone']; ?></div></div>
                    <div class="info-row"><div class="info-label">Guardian Relation:</div><div class="info-value"><?php echo $student['guardian_relation'] ?: 'N/A'; ?></div></div>
                    <h3 style="margin-top: 20px;"><i class="fa-solid fa-ambulance"></i> Emergency Contact</h3>
                    <div class="info-row"><div class="info-label">Contact Name:</div><div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_name'] ?: 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label">Contact Phone:</div><div class="info-value"><?php echo $student['emergency_contact_phone'] ?: 'N/A'; ?></div></div>
                    <div class="info-row"><div class="info-label">Relation:</div><div class="info-value"><?php echo $student['emergency_contact_relation'] ?: 'N/A'; ?></div></div>
                </div>
                
                <!-- Room & Status -->
                <div class="info-card">
                    <h3><i class="fa-solid fa-bed"></i> Room Information</h3>
                    <div class="info-row"><div class="info-label">Room Number:</div><div class="info-value"><?php echo $student['room_number'] ?? 'Not Assigned'; ?></div></div>
                    <div class="info-row"><div class="info-label">Floor:</div><div class="info-value"><?php echo $student['floor'] ?? 'N/A'; ?></div></div>
                    <div class="info-row"><div class="info-label">Bed Number:</div><div class="info-value"><?php echo $student['bed_number'] ?? 'Not Assigned'; ?></div></div>
                    <div class="info-row"><div class="info-label">Status:</div><div class="info-value"><?php echo $student['is_blocked'] ? '<span class="badge badge-blocked">Blocked</span>' : '<span class="badge-success" style="background:#00b894; color:white; padding:4px 12px; border-radius:20px;">Active</span>'; ?></div></div>
                    <?php if($student['is_blocked']): ?>
                        <div class="info-row"><div class="info-label">Block Reason:</div><div class="info-value"><?php echo htmlspecialchars($student['blocked_reason']); ?></div></div>
                        <div class="info-row"><div class="info-label">Expected Release:</div><div class="info-value"><?php echo $student['expected_release_date'] ?: 'Not specified'; ?></div></div>
                    <?php endif; ?>
                </div>
                
                <!-- Health Information -->
                <div class="info-card <?php echo $student['has_health_complications'] == 'yes' ? 'health-critical' : ''; ?>">
                    <h3><i class="fa-solid fa-heartbeat"></i> Health Information</h3>
                    <div class="info-row"><div class="info-label">Health Complications:</div><div class="info-value"><?php echo $student['has_health_complications'] == 'yes' ? 'Yes' : 'No'; ?></div></div>
                    <?php if($student['has_health_complications'] == 'yes' && $student['health_details']): ?>
                        <div class="info-row"><div class="info-label">Health Details:</div><div class="info-value"><?php echo nl2br(htmlspecialchars($student['health_details'])); ?></div></div>
                    <?php endif; ?>
                    <div class="info-row"><div class="info-label">Physical Disability:</div><div class="info-value"><?php echo $student['physical_disability'] == 'yes' ? 'Yes' : 'No'; ?></div></div>
                    <?php if($student['physical_disability'] == 'yes' && $student['disability_details']): ?>
                        <div class="info-row"><div class="info-label">Disability Details:</div><div class="info-value"><?php echo nl2br(htmlspecialchars($student['disability_details'])); ?></div></div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Payment History -->
            <div class="info-card">
                <h3><i class="fa-solid fa-credit-card"></i> Payment History</h3>
                <?php if(count($payments) > 0): ?>
                    <table class="data-table"><thead><tr><th>Date</th><th>Amount</th><th>Semester</th><th>Status</th><th>Transaction ID</th></tr></thead>
                    <tbody><?php foreach($payments as $p): ?>
                        <tr><td><?php echo $p['payment_date'] ?: 'N/A'; ?></td><td>TSh <?php echo number_format($p['amount'],0); ?></td><td><?php echo $p['semester']; ?></td><td><span class="badge badge-<?php echo $p['status'] == 'paid' ? 'success' : 'warning'; ?>"><?php echo ucfirst($p['status']); ?></span></td><td><?php echo $p['transaction_id'] ?: '-'; ?></td></tr>
                    <?php endforeach; ?></tbody></table>
                <?php else: ?>
                    <p>No payment records found.</p>
                <?php endif; ?>
                <a href="add_payment.php?student_id=<?php echo $student_id; ?>" class="btn-primary" style="margin-top:15px; display:inline-block;"><i class="fa-solid fa-plus"></i> Add Payment</a>
            </div>
            
            <!-- Leave Requests -->
            <div class="info-card">
                <h3><i class="fa-solid fa-calendar-alt"></i> Leave Requests</h3>
                <?php if(count($leaves) > 0): ?>
                    <table class="data-table"><thead><tr><th>Request Date</th><th>Leave Period</th><th>Reason</th><th>Status</th></tr></thead>
                    <tbody><?php foreach($leaves as $l): ?>
                        <tr><td><?php echo date('M j, Y', strtotime($l['created_at'])); ?></td><td><?php echo $l['start_date']; ?> to <?php echo $l['end_date']; ?></td><td><?php echo substr($l['reason'], 0, 50); ?>...</td><td><span class="badge badge-<?php echo $l['status'] == 'approved' ? 'success' : ($l['status'] == 'pending' ? 'warning' : 'danger'); ?>"><?php echo ucfirst($l['status']); ?></span></td></tr>
                    <?php endforeach; ?></tbody></table>
                <?php else: ?>
                    <p>No leave requests found.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>