<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

// Get student details
$stmt = $pdo->prepare("SELECT s.* FROM students s WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get all leave requests
$leaves = $pdo->prepare("
    SELECT l.*, 
           CASE 
               WHEN l.leave_type = 'personal' THEN 'Personal'
               WHEN l.leave_type = 'holiday' THEN 'Holiday'
               ELSE 'Unknown'
           END as leave_type_display,
           CASE 
               WHEN l.reviewer_role = 'matron' THEN 'Matron'
               WHEN l.reviewer_role = 'patron' THEN 'Patron'
               ELSE 'N/A'
           END as reviewer_display
    FROM leave_requests l
    WHERE l.student_id = ?
    ORDER BY l.created_at DESC
");
$leaves->execute([$student['id']]);
$leaves = $leaves->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Leave History - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .leave-item { background: var(--bg-white); border-radius: 16px; padding: 20px; margin-bottom: 15px; border-left: 4px solid #fdcb6e; }
        .leave-item.approved { border-left-color: #010705; }
        .leave-item.rejected { border-left-color: #060001; }
        .leave-item .status-badge { padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-approved { background: #010705; color: white; }
        .badge-pending { background: #fdcb6e; color: #333; }
        .badge-rejected { background: #050101; color: white; }
        .badge-personal { background: #010204; color: white; padding: 2px 10px; border-radius: 20px; font-size: 11px; }
        .badge-holiday { background: #fdcb6e; color: #333; padding: 2px 10px; border-radius: 20px; font-size: 11px; }
        .filter-bar { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .filter-btn { padding: 8px 20px; border-radius: 30px; border: 1px solid var(--border-color); background: transparent; cursor: pointer; font-size: 14px; }
        .filter-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <?php require_once '_sidebar.php'; ?>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Leave History</h1><p>View all your leave requests</p></div>
                <div class="page-header-actions">
                    <?php if($student['room_id']): ?>
                        <a href="leave_request.php" class="btn-primary"><i class="fa-solid fa-plus"></i> New Request</a>
                    <?php endif; ?>
                    <a href="dashboard.php" class="btn-outline">Back</a>
                </div>
            </div>

            <div class="filter-bar">
                <button class="filter-btn active" data-filter="all">All</button>
                <button class="filter-btn" data-filter="pending">Pending</button>
                <button class="filter-btn" data-filter="approved">Approved</button>
                <button class="filter-btn" data-filter="rejected">Rejected</button>
            </div>

            <?php if(count($leaves) > 0): ?>
                <?php foreach($leaves as $leave): 
                    $status_class = $leave['status'];
                    $type_class = $leave['leave_type'];
                ?>
                <div class="leave-item <?php echo $status_class; ?>" data-status="<?php echo $status_class; ?>">
                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                        <div>
                            <span class="badge-<?php echo $type_class; ?>"><?php echo $leave['leave_type_display']; ?></span>
                            <span class="status-badge badge-<?php echo $status_class; ?>"><?php echo ucfirst($status_class); ?></span>
                        </div>
                        <div>
                            <small>Reviewer: <?php echo $leave['reviewer_display']; ?></small>
                            <?php if($leave['approved_date']): ?>
                                <br><small>Approved: <?php echo date('M j, Y', strtotime($leave['approved_date'])); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="margin: 10px 0;">
                        <strong><?php echo htmlspecialchars($leave['destination']); ?></strong><br>
                        <small><?php echo date('M j, Y', strtotime($leave['start_date'])); ?> - <?php echo date('M j, Y', strtotime($leave['end_date'])); ?></small>
                    </div>
                    <div><small><strong>Reason:</strong> <?php echo htmlspecialchars(substr($leave['reason'], 0, 100)); ?><?php echo strlen($leave['reason']) > 100 ? '...' : ''; ?></small></div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="text-align:center; padding:60px; background:var(--bg-white); border-radius:20px;">
                    <i class="fa-regular fa-calendar fa-4x" style="color:var(--text-muted);"></i>
                    <p style="margin-top:15px;">No leave requests found.</p>
                    <?php if($student['room_id']): ?>
                        <a href="leave_request.php" class="btn-primary" style="margin-top:15px; display:inline-block;">Request Leave</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script>
document.querySelectorAll('.filter-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const filter = this.dataset.filter;
        document.querySelectorAll('.leave-item').forEach(item => {
            if(filter === 'all' || item.dataset.status === filter) {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });
    });
});
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
