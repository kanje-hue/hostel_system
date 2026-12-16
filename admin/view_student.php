<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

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

// Get discipline records
$discipline_records = $pdo->prepare("
    SELECT d.*, u.username as recorded_by_name
    FROM discipline_records d
    JOIN users u ON d.recorded_by = u.id
    WHERE d.student_id = ?
    ORDER BY d.recorded_date DESC
");
$discipline_records->execute([$student_id]);
$discipline_records = $discipline_records->fetchAll();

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
        .badge-status { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-active { background: #e94560; color: white; }
        .badge-resolved { background: #00b894; color: white; }
        .badge-pending { background: #fdcb6e; color: #333; }
        .badge-clear { background: #00b894; color: white; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-disciplinary { background: #e94560; color: white; }
        .badge-suspended { background: #6c5ce7; color: white; }
        .badge-expelled { background: #2d0a6b; color: white; }
        .discipline-item { background: var(--bg-page); border-radius: 12px; padding: 15px; margin-bottom: 12px; border-left: 4px solid #e94560; }
        .discipline-item.resolved { border-left-color: #00b894; }
        .btn-pdf { background: #e94560; color: white; padding: 4px 12px; border-radius: 8px; text-decoration: none; font-size: 12px; }
        .btn-pdf:hover { background: #c82333; }
        .discipline-count { background: #e94560; color: white; padding: 2px 10px; border-radius: 20px; font-size: 12px; margin-left: 10px; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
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
                    <div class="info-row"><div class="info-label">Email:</div><div class="info-value"><?php echo $student['email']; ?></div></div>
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
                    <div class="info-row"><div class="info-label">Status:</div><div class="info-value"><?php echo $student['is_blocked'] ? '<span class="badge-status badge-active">Blocked</span>' : '<span class="badge-status badge-clear">Active</span>'; ?></div></div>
                    <div class="info-row"><div class="info-label">Discipline Status:</div><div class="info-value"><span class="badge-status badge-<?php echo $student['discipline_status'] ?? 'clear'; ?>"><?php echo ucfirst($student['discipline_status'] ?? 'Clear'); ?></span></div></div>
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

            <!-- Discipline Records Section -->
            <div class="info-card">
                <h3>
                    <i class="fa-solid fa-gavel"></i> Discipline Records
                    <?php if(count($discipline_records) > 0): ?>
                        <span class="discipline-count"><?php echo count($discipline_records); ?></span>
                    <?php endif; ?>
                </h3>
                <?php if(count($discipline_records) > 0): ?>
                    <?php foreach($discipline_records as $record): ?>
                    <div class="discipline-item <?php echo $record['status'] == 'resolved' ? 'resolved' : ''; ?>">
                        <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                            <div>
                                <strong><?php echo htmlspecialchars($record['title']); ?></strong>
                                <span class="badge-status badge-<?php echo $record['letter_type']; ?>"><?php echo ucfirst($record['letter_type']); ?></span>
                                <span class="badge-status badge-<?php echo $record['status']; ?>"><?php echo ucfirst($record['status']); ?></span>
                            </div>
                            <div>
                                <small><?php echo date('M j, Y', strtotime($record['recorded_date'])); ?> by <?php echo ucfirst($record['recorded_by_name']); ?></small>
                            </div>
                        </div>
                        <p style="margin:8px 0;"><?php echo htmlspecialchars($record['description']); ?></p>
                        <?php if($record['letter_file']): ?>
                            <a href="../uploads/discipline/<?php echo $record['letter_file']; ?>" target="_blank" class="btn-pdf"><i class="fa-solid fa-file-pdf"></i> View Letter (PDF)</a>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:var(--text-muted);">No discipline records found for this student.</p>
                <?php endif; ?>
            </div>

            <!-- Payment History -->
            <div class="info-card">
                <h3><i class="fa-solid fa-credit-card"></i> Payment History</h3>
                <?php if(count($payments) > 0): ?>
                    <table class="data-table"><thead><tr><th>Date</th><th>Amount</th><th>Semester</th><th>Status</th></tr></thead>
                    <tbody><?php foreach($payments as $p): ?>
                        <tr><td><?php echo $p['payment_date'] ?: 'N/A'; ?></td><td>TSh <?php echo number_format($p['amount'],0); ?></td><td><?php echo $p['semester']; ?></td><td><span class="badge badge-<?php echo $p['status'] == 'paid' ? 'success' : 'warning'; ?>"><?php echo ucfirst($p['status']); ?></span></td></tr>
                    <?php endforeach; ?></tbody></table>
                <?php else: ?>
                    <p>No payment records found.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
