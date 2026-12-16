<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('matron');

// Handle bulk actions
if(isset($_POST['bulk_action']) && isset($_POST['selected_leaves'])) {
    $action = $_POST['bulk_action'];
    $selected = $_POST['selected_leaves'];
    $notes = $_POST['bulk_notes'] ?? '';
    
    if(count($selected) > 0) {
        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        $status = ($action == 'approve') ? 'approved' : 'rejected';
        
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                UPDATE leave_requests 
                SET status = ?, approved_by = ?, approved_date = CURDATE(), notes = ?
                WHERE id IN ($placeholders)
            ");
            $stmt->execute(array_merge([$status, $_SESSION['user_id'], $notes], $selected));
            $pdo->commit();
            $_SESSION['message'] = count($selected) . ' leave request(s) ' . $status . ' successfully!';
            header('Location: leave_approvals.php');
            exit();
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = 'Error: ' . $e->getMessage();
            header('Location: leave_approvals.php');
            exit();
        }
    }
}

// Handle single leave action
if(isset($_POST['action']) && isset($_POST['leave_id'])) {
    $leave_id = $_POST['leave_id'];
    $action = $_POST['action'];
    $status = ($action == 'approve') ? 'approved' : 'rejected';
    $notes = $_POST['notes'] ?? '';
    
    try {
        $stmt = $pdo->prepare("
            UPDATE leave_requests 
            SET status = ?, approved_by = ?, approved_date = CURDATE(), notes = ?
            WHERE id = ?
        ");
        $stmt->execute([$status, $_SESSION['user_id'], $notes, $leave_id]);
        $_SESSION['message'] = 'Leave request ' . $status . ' successfully!';
        header('Location: leave_approvals.php');
        exit();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header('Location: leave_approvals.php');
        exit();
    }
}

// Handle holiday settings
if(isset($_POST['update_holiday_settings'])) {
    $is_open = isset($_POST['is_open']) ? 1 : 0;
    $start_date = $_POST['start_date'] ?: null;
    $end_date = $_POST['end_date'] ?: null;
    $deadline_date = $_POST['deadline_date'] ?: null;
    $notes = $_POST['notes'] ?? '';
    
    $stmt = $pdo->prepare("
        UPDATE holiday_leave_settings 
        SET is_open = ?, start_date = ?, end_date = ?, deadline_date = ?, notes = ?, updated_by = ?
        WHERE role = 'matron'
    ");
    $stmt->execute([$is_open, $start_date, $end_date, $deadline_date, $notes, $_SESSION['user_id']]);
    
    if($stmt->rowCount() == 0) {
        $stmt = $pdo->prepare("
            INSERT INTO holiday_leave_settings (role, is_open, start_date, end_date, deadline_date, notes, updated_by)
            VALUES ('matron', ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$is_open, $start_date, $end_date, $deadline_date, $notes, $_SESSION['user_id']]);
    }
    
    $_SESSION['message'] = 'Holiday leave settings updated!';
    header('Location: leave_approvals.php');
    exit();
}

// Get pending leave requests for girls
$pending_leaves = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number, s.phone, s.guardian_name, s.guardian_phone,
           r.room_number, r.floor,
           CASE 
               WHEN l.staying_with = 'parents' THEN 'Parents'
               WHEN l.staying_with = 'guardian' THEN 'Guardian'
               WHEN l.staying_with = 'friends' THEN 'Friends'
               ELSE l.staying_with_other
           END as staying_with_display,
           CASE 
               WHEN l.leave_type = 'personal' THEN 'Personal/Individual'
               WHEN l.leave_type = 'holiday' THEN 'Holiday'
               ELSE 'Unknown'
           END as leave_type_display
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.status = 'pending' AND l.reviewer_role = 'matron'
    ORDER BY 
        CASE l.leave_type WHEN 'holiday' THEN 1 WHEN 'personal' THEN 2 END,
        l.created_at ASC
");
$pending_leaves->execute();
$pending_leaves = $pending_leaves->fetchAll();

// Get approved leave requests for sheet
$approved_leaves = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number, s.phone,
           r.room_number
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.status = 'approved' AND l.reviewer_role = 'matron'
    ORDER BY l.approved_date DESC
");
$approved_leaves->execute();
$approved_leaves = $approved_leaves->fetchAll();

// Get holiday settings
$settings = $pdo->prepare("SELECT * FROM holiday_leave_settings WHERE role = 'matron'");
$settings->execute();
$holiday_settings = $settings->fetch();

// Get history
$history = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number,
           CASE 
               WHEN l.leave_type = 'personal' THEN 'Personal'
               WHEN l.leave_type = 'holiday' THEN 'Holiday'
           END as type_display
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    WHERE l.reviewer_role = 'matron' AND l.status != 'pending'
    ORDER BY l.approved_date DESC LIMIT 20
");
$history->execute();
$history = $history->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Leave Approvals - Matron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { font-size: 16px; }
        .leave-card { 
            background: var(--bg-white); 
            border-radius: 20px; 
            padding: 25px; 
            margin-bottom: 20px; 
            border-left: 6px solid #fdcb6e;
            box-shadow: var(--shadow-card);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .leave-card:hover { transform: translateX(5px); box-shadow: var(--shadow-hover); }
        .bulk-bar { 
            background: var(--bg-white); 
            border-radius: 20px; 
            padding: 25px; 
            margin-bottom: 25px; 
            display: flex; 
            align-items: center; 
            gap: 15px; 
            flex-wrap: wrap; 
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
        }
        .bulk-bar select, .bulk-bar input { 
            padding: 14px 18px; 
            border-radius: 14px; 
            border: 1px solid var(--border-color); 
            background: var(--bg-page); 
            font-size: 16px; 
            font-weight: 500;
            min-width: 200px;
        }
        .bulk-bar button { padding: 14px 28px; border-radius: 14px; font-size: 16px; font-weight: 600; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { 
            background: var(--bg-white); 
            border-radius: 28px; 
            width: 95%; 
            max-width: 580px; 
            padding: 35px; 
            box-shadow: 0 25px 60px rgba(0,0,0,0.3);
        }
        .tab-btn { 
            padding: 14px 30px; 
            border-radius: 30px; 
            background: transparent; 
            border: 2px solid var(--border-color); 
            cursor: pointer; 
            margin-right: 12px; 
            font-size: 17px; 
            font-weight: 600; 
            transition: all 0.3s;
        }
        .tab-btn:hover { border-color: var(--purple-main); }
        .tab-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }
        .badge { padding: 6px 14px; border-radius: 30px; font-size: 14px; font-weight: 600; }
        .badge-personal { background: #0984e3; color: white; padding: 4px 12px; border-radius: 20px; font-size: 13px; }
        .badge-holiday { background: #fdcb6e; color: #333; padding: 4px 12px; border-radius: 20px; font-size: 13px; }
        .btn-sm { font-size: 15px; padding: 10px 22px; border-radius: 12px; }
        .btn-primary { background: var(--purple-main); color: white; border: none; padding: 12px 24px; border-radius: 14px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .btn-primary:hover { background: #5a4bd1; transform: translateY(-2px); }
        .btn-success { background: #00b894; color: white; border: none; padding: 12px 24px; border-radius: 14px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .btn-success:hover { background: #00997a; transform: translateY(-2px); }
        .btn-danger { background: #e94560; color: white; border: none; padding: 12px 24px; border-radius: 14px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .btn-danger:hover { background: #c82333; transform: translateY(-2px); }
        .btn-outline { background: transparent; color: var(--text-primary); border: 2px solid var(--border-color); padding: 12px 24px; border-radius: 14px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .btn-outline:hover { border-color: var(--purple-main); color: var(--purple-main); }
        .sheet-btn { background: #00b894; color: white; padding: 12px 24px; border-radius: 14px; border: none; cursor: pointer; font-size: 16px; font-weight: 600; transition: all 0.3s; }
        .sheet-btn:hover { background: #00997a; transform: translateY(-2px); }
        .print-btn { background: #6c5ce7; color: white; padding: 12px 24px; border-radius: 14px; border: none; cursor: pointer; font-size: 16px; font-weight: 600; transition: all 0.3s; }
        .print-btn:hover { background: #5a4bd1; transform: translateY(-2px); }
        .bulk-select-all { transform: scale(1.3); margin-right: 12px; cursor: pointer; }
        .leave-checkbox { transform: scale(1.3); cursor: pointer; }
        .alert-success { background: #d4edda; color: #155724; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #28a745; font-size: 16px; }
        .alert-danger { background: #f8d7da; color: #721c24; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #dc3545; font-size: 16px; }
        .page-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 25px; }
        .page-header-left h1 { font-size: 36px; font-weight: 800; }
        .page-header-left p { font-size: 18px; color: var(--text-muted); }
        .page-header-actions { display: flex; gap: 12px; flex-wrap: wrap; }
        @media (max-width: 768px) { .bulk-bar { flex-direction: column; align-items: stretch; } .bulk-bar select { min-width: auto; } }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Leave Approvals</h1>
                    <p>Review and manage student leave requests (Girls)</p>
                </div>
                <div class="page-header-actions">
                    <button class="sheet-btn" onclick="window.open('leave_sheet.php','_blank')">
                        <i class="fa-solid fa-file-excel"></i> Leave Sheet
                    </button>
                    <button class="btn-outline" onclick="showHolidayModal()">
                        <i class="fa-solid fa-umbrella-beach"></i> Holiday Settings
                    </button>
                </div>
            </div>

            <?php if(isset($_SESSION['message'])): ?>
                <div class="alert alert-success"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
            <?php endif; ?>
            <?php if(isset($_SESSION['error'])): ?>
                <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
            <?php endif; ?>

            <!-- Tabs -->
            <div style="margin-bottom: 25px;">
                <button class="tab-btn active" data-tab="pending">Pending (<?php echo count($pending_leaves); ?>)</button>
                <button class="tab-btn" data-tab="approved">Approved Sheet</button>
                <button class="tab-btn" data-tab="history">History</button>
            </div>

            <!-- Bulk Actions Bar -->
            <form method="POST" id="bulkForm" class="bulk-bar">
                <input type="checkbox" id="selectAll" class="bulk-select-all">
                <label for="selectAll" style="font-weight:600; font-size:16px;">Select All</label>
                <select name="bulk_action" required>
                    <option value="">-- Bulk Actions --</option>
                    <option value="approve">✅ Approve Selected</option>
                    <option value="reject">❌ Reject Selected</option>
                </select>
                <input type="text" name="bulk_notes" placeholder="Bulk Notes (optional)" style="flex:1; min-width:200px; padding:14px 18px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-page); font-size:16px;">
                <button type="submit" class="btn-primary">Apply</button>
            </form>

            <!-- Pending Tab -->
            <div id="pendingTab">
                <?php if(count($pending_leaves) > 0): ?>
                    <?php foreach($pending_leaves as $leave): ?>
                    <div class="leave-card">
                        <div style="display:flex; justify-content:space-between; flex-wrap:wrap; margin-bottom:12px;">
                            <div>
                                <span style="font-size:20px; font-weight:700;"><?php echo htmlspecialchars($leave['full_name']); ?></span>
                                <span class="<?php echo $leave['leave_type'] == 'holiday' ? 'badge-holiday' : 'badge-personal'; ?>" style="margin-left:10px;"><?php echo $leave['leave_type_display']; ?></span><br>
                                <span style="font-size:16px; color:var(--text-muted);">Reg: <?php echo $leave['reg_number']; ?> | Room: <?php echo $leave['room_number'] ?? 'N/A'; ?></span>
                            </div>
                            <div>
                                <input type="checkbox" name="selected_leaves" form="bulkForm" value="<?php echo $leave['id']; ?>" class="leave-checkbox">
                            </div>
                        </div>
                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px,1fr)); gap:12px; margin-bottom:12px; font-size:16px;">
                            <div><i class="fa-regular fa-calendar"></i> <?php echo date('M j', strtotime($leave['start_date'])); ?> - <?php echo date('M j', strtotime($leave['end_date'])); ?></div>
                            <div><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($leave['destination']); ?></div>
                            <div><i class="fa-solid fa-users"></i> Staying: <?php echo $leave['staying_with_display']; ?></div>
                            <div><i class="fa-solid fa-phone"></i> Contact: <?php echo htmlspecialchars($leave['guardian_phone_during_leave'] ?? $leave['guardian_phone']); ?></div>
                        </div>
                        <div style="display:flex; gap:12px; flex-wrap:wrap;">
                            <button class="btn-primary btn-sm" onclick="showReviewModal(<?php echo $leave['id']; ?>, '<?php echo addslashes($leave['full_name']); ?>')"><i class="fa-solid fa-eye"></i> Review</button>
                            <button class="btn-success btn-sm" onclick="quickApprove(<?php echo $leave['id']; ?>)"><i class="fa-solid fa-check"></i> Approve</button>
                            <button class="btn-danger btn-sm" onclick="quickReject(<?php echo $leave['id']; ?>)"><i class="fa-solid fa-times"></i> Reject</button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align:center; padding:60px; background:var(--bg-white); border-radius:20px;">
                        <i class="fa-solid fa-check-circle fa-4x" style="color:#00b894;"></i>
                        <p style="margin-top:20px; font-size:18px;">No pending leave requests.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Approved Tab -->
            <div id="approvedTab" style="display:none;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap;">
                    <h2 style="font-size: 26px; font-weight: 700;"><i class="fa-solid fa-file-lines"></i> Approved Leave Sheet</h2>
                    <div>
                        <button class="print-btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
                        <button class="sheet-btn" onclick="window.open('leave_sheet.php?download=pdf','_blank')"><i class="fa-solid fa-download"></i> PDF</button>
                    </div>
                </div>
                <div style="overflow-x:auto; background:var(--bg-white); border-radius:20px; padding:20px;">
                    <table style="width:100%; border-collapse:collapse; font-size:16px;">
                        <thead>
                            <tr style="background:var(--purple-main); color:white;">
                                <th style="padding:15px; border:1px solid #333; font-size:15px;">#</th>
                                <th style="padding:15px; border:1px solid #333; font-size:15px;">Student Name</th>
                                <th style="padding:15px; border:1px solid #333; font-size:15px;">Reg Number</th>
                                <th style="padding:15px; border:1px solid #333; font-size:15px;">Room</th>
                                <th style="padding:15px; border:1px solid #333; font-size:15px;">Destination</th>
                                <th style="padding:15px; border:1px solid #333; background:#e94560; color:white; font-size:15px;">Date Leaving</th>
                                <th style="padding:15px; border:1px solid #333; background:#e94560; color:white; font-size:15px;">Departure Time</th>
                                <th style="padding:15px; border:1px solid #333; background:#e94560; color:white; font-size:15px;">Date Returning</th>
                                <th style="padding:15px; border:1px solid #333; background:#e94560; color:white; font-size:15px;">Return Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; foreach($approved_leaves as $leave): ?>
                            <tr>
                                <td style="padding:12px; border:1px solid var(--border-color); text-align:center;"><?php echo $counter++; ?></td>
                                <td style="padding:12px; border:1px solid var(--border-color); font-weight:600;"><?php echo htmlspecialchars($leave['full_name']); ?></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><?php echo $leave['reg_number']; ?></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><?php echo $leave['room_number'] ?? 'N/A'; ?></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><?php echo htmlspecialchars($leave['destination']); ?></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><span style="color:#e94560; font-weight:700; font-size:18px;">______</span></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><span style="color:#e94560; font-weight:700; font-size:18px;">______</span></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><span style="color:#e94560; font-weight:700; font-size:18px;">______</span></td>
                                <td style="padding:12px; border:1px solid var(--border-color);"><span style="color:#e94560; font-weight:700; font-size:18px;">______</span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- History Tab -->
            <div id="historyTab" style="display:none;">
                <div style="background:var(--bg-white); border-radius:20px; padding:20px;">
                    <table style="width:100%; border-collapse:collapse; font-size:16px;">
                        <thead>
                            <tr style="background:var(--purple-main); color:white;">
                                <th style="padding:15px;">Student</th>
                                <th>Type</th>
                                <th>Period</th>
                                <th>Status</th>
                                <th>Approved</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($history as $h): ?>
                            <tr>
                                <td style="padding:12px; border-bottom:1px solid var(--border-color); font-weight:600;"><?php echo htmlspecialchars($h['full_name']); ?></td>
                                <td style="padding:12px; border-bottom:1px solid var(--border-color);"><span class="<?php echo $h['leave_type'] == 'holiday' ? 'badge-holiday' : 'badge-personal'; ?>"><?php echo $h['type_display']; ?></span></td>
                                <td style="padding:12px; border-bottom:1px solid var(--border-color);"><?php echo date('M j', strtotime($h['start_date'])); ?> - <?php echo date('M j', strtotime($h['end_date'])); ?></td>
                                <td style="padding:12px; border-bottom:1px solid var(--border-color);"><span class="badge badge-<?php echo $h['status']; ?>" style="font-size:14px;"><?php echo ucfirst($h['status']); ?></span></td>
                                <td style="padding:12px; border-bottom:1px solid var(--border-color);"><?php echo $h['approved_date'] ? date('M j, Y', strtotime($h['approved_date'])) : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Review Modal -->
<div id="reviewModal" class="modal">
    <div class="modal-content">
        <div style="display:flex; justify-content:space-between; margin-bottom:20px; padding-bottom:15px; border-bottom:2px solid var(--purple-main);">
            <h3 style="margin:0;"><i class="fa-solid fa-file-pen" style="color:var(--purple-main);"></i> Review Leave</h3>
            <span onclick="closeModal()" style="cursor:pointer; font-size:32px; color:var(--text-muted);">&times;</span>
        </div>
        <form method="POST">
            <input type="hidden" name="leave_id" id="reviewLeaveId">
            <div class="form-group" style="margin-bottom:20px;">
                <label style="display:block; margin-bottom:8px; font-size:16px; font-weight:600;">Notes / Remarks</label>
                <textarea name="notes" class="form-control" rows="4" style="width:100%; padding:14px; border:2px solid var(--border-color); border-radius:14px; font-size:16px; background:var(--bg-page); color:var(--text-primary);"></textarea>
            </div>
            <div style="display:flex; gap:12px; margin-top:20px; justify-content:flex-end;">
                <button type="button" class="btn-outline" onclick="closeModal()" style="font-size:16px; padding:12px 28px;">Cancel</button>
                <button type="submit" name="action" value="reject" class="btn-danger" style="font-size:16px; padding:12px 28px;"><i class="fa-solid fa-times"></i> Reject</button>
                <button type="submit" name="action" value="approve" class="btn-success" style="font-size:16px; padding:12px 28px;"><i class="fa-solid fa-check"></i> Approve</button>
            </div>
        </form>
    </div>
</div>

<!-- Holiday Settings Modal -->
<div id="holidayModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:25px; padding-bottom:18px; border-bottom:3px solid var(--purple-main);">
            <h3 style="margin:0; font-size:26px; font-weight:700;">
                <i class="fa-solid fa-umbrella-beach" style="color:var(--purple-main);"></i> Holiday Leave Settings
            </h3>
            <span onclick="closeHolidayModal()" style="cursor:pointer; font-size:32px; color:var(--text-muted);">&times;</span>
        </div>
        <form method="POST">
            <div style="background:var(--bg-page); border-radius:16px; padding:20px; margin-bottom:25px;">
                <label style="display:flex; align-items:center; gap:15px; font-size:18px; font-weight:600; cursor:pointer;">
                    <input type="checkbox" name="is_open" value="1" <?php echo ($holiday_settings && $holiday_settings['is_open'] == 1) ? 'checked' : ''; ?> style="width:22px; height:22px; cursor:pointer;">
                    <span>Enable Holiday Leave Requests</span>
                </label>
            </div>
            
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
                <div class="form-group">
                    <label style="display:block; margin-bottom:8px; font-size:16px; font-weight:600;">Holiday Period Start</label>
                    <input type="date" name="start_date" class="form-control" value="<?php echo $holiday_settings['start_date'] ?? ''; ?>" style="width:100%; padding:14px; border:2px solid var(--border-color); border-radius:14px; font-size:16px; background:var(--bg-page); color:var(--text-primary);">
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:8px; font-size:16px; font-weight:600;">Holiday Period End</label>
                    <input type="date" name="end_date" class="form-control" value="<?php echo $holiday_settings['end_date'] ?? ''; ?>" style="width:100%; padding:14px; border:2px solid var(--border-color); border-radius:14px; font-size:16px; background:var(--bg-page); color:var(--text-primary);">
                </div>
            </div>
            
            <div class="form-group" style="margin:20px 0;">
                <label style="display:block; margin-bottom:8px; font-size:16px; font-weight:600;">Application Deadline</label>
                <input type="date" name="deadline_date" class="form-control" value="<?php echo $holiday_settings['deadline_date'] ?? ''; ?>" style="width:100%; padding:14px; border:2px solid var(--border-color); border-radius:14px; font-size:16px; background:var(--bg-page); color:var(--text-primary);">
            </div>
            
            <div class="form-group" style="margin-bottom:25px;">
                <label style="display:block; margin-bottom:8px; font-size:16px; font-weight:600;">Notes / Instructions</label>
                <textarea name="notes" class="form-control" rows="3" style="width:100%; padding:14px; border:2px solid var(--border-color); border-radius:14px; font-size:16px; background:var(--bg-page); color:var(--text-primary);"><?php echo htmlspecialchars($holiday_settings['notes'] ?? ''); ?></textarea>
            </div>
            
            <div style="display:flex; gap:15px; justify-content:flex-end; padding-top:15px; border-top:2px solid var(--border-color);">
                <button type="button" class="btn-outline" onclick="closeHolidayModal()" style="font-size:16px; padding:12px 30px;">Cancel</button>
                <button type="submit" name="update_holiday_settings" class="btn-primary" style="font-size:16px; padding:12px 30px;">Save Settings</button>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('selectAll').addEventListener('change', function() {
    document.querySelectorAll('.leave-checkbox').forEach(cb => cb.checked = this.checked);
});

document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const tab = this.dataset.tab;
        document.getElementById('pendingTab').style.display = tab === 'pending' ? 'block' : 'none';
        document.getElementById('approvedTab').style.display = tab === 'approved' ? 'block' : 'none';
        document.getElementById('historyTab').style.display = tab === 'history' ? 'block' : 'none';
    });
});

function showReviewModal(id, name) {
    document.getElementById('reviewLeaveId').value = id;
    document.getElementById('reviewModal').style.display = 'flex';
}

function closeModal() { document.getElementById('reviewModal').style.display = 'none'; }
function showHolidayModal() { document.getElementById('holidayModal').style.display = 'flex'; }
function closeHolidayModal() { document.getElementById('holidayModal').style.display = 'none'; }

function quickApprove(id) {
    if(confirm('Approve this leave request?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="leave_id" value="${id}"><input type="hidden" name="action" value="approve"><input type="hidden" name="notes" value="Approved">`;
        document.body.appendChild(form);
        form.submit();
    }
}

function quickReject(id) {
    if(confirm('Reject this leave request?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="leave_id" value="${id}"><input type="hidden" name="action" value="reject"><input type="hidden" name="notes" value="Rejected">`;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
