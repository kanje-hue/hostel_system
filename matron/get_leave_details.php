<?php
// ============================================
// AJAX — leave request details (HTML fragment)
// Matron only. No redirect.
// ============================================

require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_MATRON_SESS');
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'matron') {
    http_response_code(403);
    exit('<p>Unauthorized</p>');
}


$stmt = $pdo->prepare("
    SELECT l.*, s.full_name, s.reg_number, s.phone, s.guardian_name, s.guardian_phone,
           r.room_number, r.floor
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.id = ?
");
$stmt->execute([$id]);
$leave = $stmt->fetch();

if(!$leave) { echo "<p>Leave request not found.</p>"; exit(); }
?>
<div class="leave-details">
    <div style="display: grid; grid-template-columns: repeat(2,1fr); gap: 15px; margin-bottom: 20px;">
        <div><strong>Student:</strong> <?php echo htmlspecialchars($leave['full_name']); ?></div>
        <div><strong>Reg Number:</strong> <?php echo $leave['reg_number']; ?></div>
        <div><strong>Room:</strong> <?php echo $leave['room_number'] ?? 'N/A'; ?> (<?php echo $leave['floor']; ?> Floor)</div>
        <div><strong>Course:</strong> <?php echo htmlspecialchars($leave['student_course']); ?></div>
        <div><strong>Leave Period:</strong> <?php echo date('M j, Y', strtotime($leave['start_date'])); ?> - <?php echo date('M j, Y', strtotime($leave['end_date'])); ?></div>
        <div><strong>Destination:</strong> <?php echo htmlspecialchars($leave['destination']); ?></div>
        <div><strong>Staying With:</strong> <?php echo $leave['staying_with'] == 'other' ? $leave['staying_with_other'] : ucfirst($leave['staying_with']); ?></div>
        <div><strong>Contact During Leave:</strong> <?php echo htmlspecialchars($leave['guardian_during_leave']); ?> - <?php echo $leave['guardian_phone_during_leave']; ?></div>
        <div><strong>Address During Leave:</strong> <?php echo nl2br(htmlspecialchars(substr($leave['guardian_address_during_leave'], 0, 100))); ?></div>
        <div><strong>Reason:</strong> <?php echo nl2br(htmlspecialchars(substr($leave['reason'], 0, 150))); ?></div>
        <div><strong>Student Phone:</strong> <?php echo $leave['phone']; ?></div>
        <div><strong>Guardian Phone:</strong> <?php echo $leave['guardian_phone']; ?></div>
    </div>
    <div class="form-group"><label>Notes/Remarks</label><textarea id="review_notes" class="form-control" rows="2" placeholder="Add any notes or remarks..."></textarea></div>
    <div style="display: flex; gap: 10px; margin-top: 20px;">
        <button class="btn-primary" onclick="approveLeave(<?php echo $leave['id']; ?>)"><i class="fa-solid fa-check"></i> Approve</button>
        <button class="btn-danger" onclick="rejectLeave(<?php echo $leave['id']; ?>)"><i class="fa-solid fa-times"></i> Reject</button>
        <button class="btn-outline" onclick="closeLeaveModal()">Cancel</button>
    </div>
</div>
