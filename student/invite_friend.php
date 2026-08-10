<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../login.php');
    exit();
}

$stmt = $pdo->prepare("
    SELECT s.*, r.room_number, r.floor, 
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'occupied') as occupied_beds,
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds
    FROM students s
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if(!$student['room_id']) {
    $_SESSION['message'] = 'You need to book a room first before inviting friends.';
    header('Location: book_room.php');
    exit();
}

$available_spaces = $student['available_beds'];
$error = '';
$success = '';
$invite_link = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $invite_email = trim($_POST['invite_email']);
    $invite_name = trim($_POST['invite_name']);
    
    if(empty($invite_email)) {
        $error = 'Please enter friend\'s email address.';
    } elseif($available_spaces <= 0) {
        $error = 'No available spaces in your room.';
    } else {
        $token = bin2hex(random_bytes(32));
        $expiry = date('Y-m-d', strtotime('+7 days'));
        
        $stmt = $pdo->prepare("
            INSERT INTO invitations (room_id, invited_by, invited_email, invited_name, token, expires_at, status)
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([$student['room_id'], $student['id'], $invite_email, $invite_name, $token, $expiry]);
        
        $invite_link = "http://" . $_SERVER['HTTP_HOST'] . "/hostel_system/student/accept_invite.php?token=" . $token;
        $success = "Invitation created! Share the link with your friend.";
    }
}

// Get pending invitations
$invites = $pdo->prepare("
    SELECT * FROM invitations 
    WHERE invited_by = ? AND status = 'pending'
    ORDER BY created_at DESC
");
$invites->execute([$student['id']]);
$pending_invites = $invites->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invite Friend - HostelMS</title>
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
            <div class="page-header"><div class="page-header-left"><h1>Invite a Friend</h1><p>Invite friends to join your room</p></div><div class="page-header-actions"><a href="dashboard.php" class="btn-outline">Back</a></div></div>
            
            <div class="analytics-card" style="margin-bottom: 25px;"><h3>Your Room: <?php echo $student['room_number']; ?></h3><p><?php echo $student['occupied_beds']; ?>/6 beds occupied | <?php echo $available_spaces; ?> spaces available</p><div class="progress-bar"><div class="progress-fill primary" style="width: <?php echo ($student['occupied_beds'] / 6) * 100; ?>%"></div></div></div>
            
            <?php if($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
            <?php if($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
                <div class="invite-link-box" style="background: var(--bg-page); padding: 15px; border-radius: 12px; margin-bottom: 20px;"><p><strong>Share this link with your friend:</strong></p><code style="word-break: break-all;"><?php echo $invite_link; ?></code><div style="margin-top: 10px;"><button class="btn-primary" onclick="copyLink()"><i class="fa-solid fa-copy"></i> Copy Link</button><a href="https://wa.me/?text=<?php echo urlencode("Join me in Room {$student['room_number']}! Click this link: " . $invite_link); ?>" target="_blank" class="btn-success" style="display: inline-block; padding: 10px 20px; border-radius: 12px; background: #25D366; color: white; margin-left: 10px;"><i class="fab fa-whatsapp"></i> WhatsApp</a></div></div>
            <?php endif; ?>
            
            <div class="form-section" style="background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 25px;">
                <h3>Send Invitation</h3>
                <form method="POST">
                    <div class="form-grid" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <div class="form-group"><label>Friend's Email *</label><input type="email" name="invite_email" class="form-control" required placeholder="friend@example.com"></div>
                        <div class="form-group"><label>Friend's Name</label><input type="text" name="invite_name" class="form-control" placeholder="Optional"></div>
                    </div>
                    <button type="submit" class="btn-primary" <?php echo $available_spaces <= 0 ? 'disabled' : ''; ?>><i class="fa-solid fa-paper-plane"></i> Send Invitation</button>
                </form>
            </div>
            
            <?php if(count($pending_invites) > 0): ?>
            <div class="form-section" style="background: var(--bg-white); border-radius: 20px; padding: 25px;">
                <h3>Pending Invitations</h3>
                <table class="data-table"><thead><tr><th>Invited Email</th><th>Name</th><th>Sent</th><th>Expires</th><th>Status</th></tr></thead>
                <tbody><?php foreach($pending_invites as $invite): ?>
                    <tr><td><?php echo $invite['invited_email']; ?></td><td><?php echo $invite['invited_name'] ?: '-'; ?></td><td><?php echo date('M j', strtotime($invite['created_at'])); ?></td><td><?php echo $invite['expires_at']; ?></td><td><span class="badge badge-warning">Pending</span></td></tr>
                <?php endforeach; ?></tbody></table>
            </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<script>
function copyLink() {
    const link = '<?php echo $invite_link; ?>';
    navigator.clipboard.writeText(link);
    alert('Invite link copied to clipboard!');
}
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>