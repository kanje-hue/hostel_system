<?php
require_once '../config/database.php';
session_start();

$token = isset($_GET['token']) ? $_GET['token'] : '';
$message = '';
$error = '';

$stmt = $pdo->prepare("
    SELECT i.*, r.room_number, r.floor, r.gender_allowed, r.capacity,
           s.full_name as inviter_name, s.guardian_phone
    FROM invitations i
    JOIN rooms r ON i.room_id = r.id
    JOIN students s ON i.invited_by = s.id
    WHERE i.token = ? AND i.status = 'pending' AND i.expires_at >= CURDATE()
");
$stmt->execute([$token]);
$invite = $stmt->fetch();

if(!$invite) {
    $error = 'Invalid or expired invitation link.';
}

if($_SERVER['REQUEST_METHOD'] == 'POST' && $invite) {
    $action = $_POST['action'];
    
    if($action == 'accept') {
        // Check if room still has space
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as occupied FROM beds b
            JOIN rooms r ON b.room_id = r.id
            WHERE r.id = ? AND b.status = 'occupied'
        ");
        $stmt->execute([$invite['room_id']]);
        $occupied = $stmt->fetchColumn();
        $available = $invite['capacity'] - $occupied;
        
        if($available > 0) {
            if(isset($_SESSION['user_id'])) {
                // User is logged in, check if they are a student
                $stmt = $pdo->prepare("SELECT id, room_id FROM students WHERE user_id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $existing = $stmt->fetch();
                
                if($existing && $existing['room_id']) {
                    $error = 'You already have a room assigned.';
                } else {
                    // Update the invitation and assign room
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE invitations SET status = 'accepted' WHERE token = ?")->execute([$token]);
                    $pdo->prepare("UPDATE students SET room_id = ? WHERE user_id = ?")->execute([$invite['room_id'], $_SESSION['user_id']]);
                    $pdo->prepare("UPDATE beds SET status = 'occupied', student_id = ? WHERE room_id = ? AND status = 'available' LIMIT 1")->execute([$_SESSION['user_id'], $invite['room_id']]);
                    $pdo->commit();
                    $_SESSION['message'] = "You have successfully joined Room {$invite['room_number']}!";
                    header('Location: dashboard.php');
                    exit();
                }
            } else {
                // Redirect to login with invite token
                $_SESSION['invite_token'] = $token;
                header('Location: ../login.php?invite=' . $token);
                exit();
            }
        } else {
            $error = 'Sorry, this room is now full.';
            $pdo->prepare("UPDATE invitations SET status = 'expired' WHERE token = ?")->execute([$token]);
        }
    } elseif($action == 'reject') {
        $pdo->prepare("UPDATE invitations SET status = 'rejected' WHERE token = ?")->execute([$token]);
        $message = 'You have declined the invitation.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Accept Invitation - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
</head>
<body class="bg-light">
<div class="container" style="display: flex; justify-content: center; align-items: center; min-height: 100vh;">
    <div style="background: var(--bg-white); border-radius: 24px; padding: 40px; max-width: 500px; text-align: center; box-shadow: var(--shadow-card);">
        <i class="fa-solid fa-door-open fa-4x" style="color: var(--purple-main);"></i>
        
        <?php if($error): ?>
            <h2 style="color: var(--accent-danger); margin: 20px 0;">Invalid Invitation</h2>
            <p><?php echo $error; ?></p>
            <a href="../login.php" class="btn-primary" style="display: inline-block; margin-top: 20px;">Go to Login</a>
        <?php elseif($message): ?>
            <h2 style="color: var(--accent-success); margin: 20px 0;">Invitation <?php echo $message == 'You have declined the invitation.' ? 'Declined' : 'Accepted'; ?></h2>
            <p><?php echo $message; ?></p>
            <a href="../login.php" class="btn-primary" style="display: inline-block; margin-top: 20px;">Go to Login</a>
        <?php elseif($invite): ?>
            <h2 style="margin: 20px 0;">Room Invitation</h2>
            <p><strong><?php echo htmlspecialchars($invite['inviter_name']); ?></strong> has invited you to join Room <strong><?php echo $invite['room_number']; ?></strong> on the <?php echo $invite['floor']; ?> Floor.</p>
            <div class="info" style="background: var(--bg-page); padding: 15px; border-radius: 12px; margin: 20px 0; text-align: left;">
                <p><i class="fa-solid fa-bed"></i> <strong>Room Details:</strong></p>
                <p>Gender: <?php echo ucfirst($invite['gender_allowed']); ?></p>
                <p>Capacity: <?php echo $invite['capacity']; ?> students</p>
                <p><i class="fa-solid fa-phone"></i> Inviter's Contact: <?php echo $invite['guardian_phone']; ?></p>
            </div>
            <p>Expires on: <?php echo $invite['expires_at']; ?></p>
            <form method="POST" style="margin-top: 25px;">
                <button type="submit" name="action" value="accept" class="btn-primary" style="padding: 12px 30px;"><i class="fa-solid fa-check"></i> Accept & Join</button>
                <button type="submit" name="action" value="reject" class="btn-outline" style="padding: 12px 30px; margin-left: 10px;"><i class="fa-solid fa-times"></i> Decline</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>