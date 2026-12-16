<?php
require_once __DIR__ . '/../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/attendance_boot.php';

$current_page = 'join_group';
$page_title   = 'Join a Group';
$message = '';
$message_type = '';

// Get the student's att_student record
$stmt = $pdo->prepare("SELECT id, group_id FROM att_students WHERE hostel_user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$att_student = $stmt->fetch();

// If they are already in a group, show a status card instead of redirecting
$already_in_group = false;
$current_group_name = '';
if ($att_student && $att_student['group_id'] !== null) {
    $already_in_group = true;
    $grp = $pdo->prepare("SELECT name FROM att_groups WHERE id = ?");
    $grp->execute([$att_student['group_id']]);
    $grp_row = $grp->fetch();
    $current_group_name = $grp_row ? $grp_row['name'] : 'your group';

    // Leader detection isn't available from att_groups (no leader column).
    // We'll just show "You are a member of..." for everyone.
    $is_leader = false;
}

// Handle Form Submit — block if already in a group
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($already_in_group) {
        $message = 'You already belong to ' . htmlspecialchars($current_group_name) . '. Contact your leader if you need to change groups.';
        $message_type = 'warning';
    } else {
        $group_id = (int)($_POST['group_id'] ?? 0);
        if ($group_id <= 0) {
            $message = 'Please select a group.';
            $message_type = 'danger';
        } else {
            try {
                $check = $pdo->prepare("SELECT id FROM att_group_join_requests WHERE student_user_id = ? AND status = 'pending'");
                $check->execute([$_SESSION['user_id']]);
                if ($check->fetch()) {
                    $message = 'You already have a pending request. Please wait for the leader to approve it.';
                    $message_type = 'warning';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO att_group_join_requests (student_user_id, group_id) VALUES (?, ?)");
                    $stmt->execute([$_SESSION['user_id'], $group_id]);
                    $message = 'Request sent successfully! The group leader will review it shortly.';
                    $message_type = 'success';
                }
            } catch (Exception $e) {
                $message = 'Error: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }
}

// Handle Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $group_id = (int)($_POST['group_id'] ?? 0);
    
    if ($group_id <= 0) {
        $message = 'Please select a group.';
        $message_type = 'danger';
    } else {
        try {
            // Check if they already have a pending request
            $check = $pdo->prepare("SELECT id FROM att_group_join_requests WHERE student_user_id = ? AND status = 'pending'");
            $check->execute([$_SESSION['user_id']]);
            
            if ($check->fetch()) {
                $message = 'You already have a pending request. Please wait for the leader to approve it.';
                $message_type = 'warning';
            } else {
                // Insert the request
                $stmt = $pdo->prepare("INSERT INTO att_group_join_requests (student_user_id, group_id) VALUES (?, ?)");
                $stmt->execute([$_SESSION['user_id'], $group_id]);
                
                $message = 'Request sent successfully! The group leader will review it shortly.';
                $message_type = 'success';
            }
        } catch (Exception $e) {
            $message = 'Error: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Check for existing pending request
$stmt = $pdo->prepare("
    SELECT r.status, g.name AS group_name 
    FROM att_group_join_requests r
    JOIN att_groups g ON r.group_id = g.id
    WHERE r.student_user_id = ?
    ORDER BY r.requested_at DESC LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$request = $stmt->fetch();

// Fetch all groups
$groups = $pdo->query("
    SELECT g.id, g.name, 
           (SELECT COUNT(*) FROM att_students s WHERE s.group_id = g.id) as member_count
    FROM att_groups g 
    ORDER BY g.name ASC
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Join a Group - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
    <div class="main-content">
        <main class="page-content" style="padding: 30px 40px;">
            
            <div class="page-header" style="margin-bottom:24px;">
                <h1 style="font-family:'Poppins',sans-serif; font-weight:800; font-size:26px; color:var(--text-primary);">Join a Group</h1>
                <p style="color:var(--text-muted); font-size:14px;">Select a group to request membership.</p>
            </div>

            <?php if ($message): ?>
                <div style="padding:16px; border-radius:12px; margin-bottom:24px; border-left:4px solid <?= $message_type === 'success' ? '#10b981' : ($message_type === 'danger' ? '#ef4444' : '#f59e0b') ?>; background: <?= $message_type === 'success' ? 'rgba(16,185,129,0.1)' : ($message_type === 'danger' ? 'rgba(239,68,68,0.1)' : 'rgba(245,158,11,0.1)') ?>;">
                    <p style="margin:0; font-weight:600; color:<?= $message_type === 'success' ? '#047857' : ($message_type === 'danger' ? '#b91c1c' : '#b45309') ?>;">
                        <?= htmlspecialchars($message) ?>
                    </p>
                </div>
            <?php endif; ?>


            <?php if ($already_in_group): ?>
                <div class="white-card" style="background:linear-gradient(135deg,#e0f2fe,#f0f9ff); border-radius:16px; padding:40px; text-align:center; box-shadow:var(--shadow-card); border:2px solid #bae6fd;">
                    <i class="fa-solid fa-users" style="font-size:48px; color:#0284c7; margin-bottom:16px;"></i>
                    <h2 style="font-size:22px; font-weight:700; margin-bottom:8px; color:#0c4a6e;">
                        You are a member of
                        <?= htmlspecialchars($current_group_name) ?>
                    </h2>
                    <p style="color:#0369a1; max-width:450px; margin:0 auto;">
                        You already belong to this group. If you want to switch groups, please contact your group leader or the administrator.
                    </p>
                </div>
            <?php else: ?>

            <?php if ($request && $request['status'] === 'pending'): ?>
                
                <div class="white-card" style="background:white; border-radius:16px; padding:40px; text-align:center; box-shadow:var(--shadow-card);">
                    <i class="fa-solid fa-clock-rotate-left" style="font-size:48px; color:#f59e0b; margin-bottom:16px;"></i>
                    <h2 style="font-size:20px; font-weight:700; margin-bottom:8px;">Request Pending</h2>
                    <p style="color:var(--text-muted); max-width:400px; margin:0 auto;">
                        Your request to join <strong><?= htmlspecialchars($request['group_name']) ?></strong> is waiting for approval from the group leader.
                    </p>
                </div>

            <?php elseif ($request && $request['status'] === 'rejected'): ?>
                
                <div class="white-card" style="background:white; border-radius:16px; padding:40px; text-align:center; box-shadow:var(--shadow-card);">
                    <i class="fa-solid fa-circle-xmark" style="font-size:48px; color:#ef4444; margin-bottom:16px;"></i>
                    <h2 style="font-size:20px; font-weight:700; margin-bottom:8px;">Request Declined</h2>
                    <p style="color:var(--text-muted); margin-bottom:20px;">Your request to join <?= htmlspecialchars($request['group_name']) ?> was declined.</p>
                    
                    <!-- Allow them to try again -->
                    <form method="POST" style="max-width:300px; margin:0 auto;">
                        <select name="group_id" required style="width:100%; padding:12px; border:2px solid #eee; border-radius:10px; font-family:inherit; margin-bottom:12px;">
                            <option value="">-- Select another group --</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" style="width:100%; padding:12px; background:var(--grad-dark); color:white; border:none; border-radius:10px; font-weight:700; cursor:pointer;">Request Again</button>
                    </form>
                </div>

            <?php else: ?>
                
                <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:20px;">
                    <?php foreach ($groups as $g): ?>
                        <div class="white-card" style="background:white; border-radius:16px; padding:24px; box-shadow:var(--shadow-card); text-align:center;">
                            <div style="width:60px; height:60px; background:rgba(123,63,228,0.1); border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px;">
                                <i class="fa-solid fa-users" style="font-size:24px; color:var(--purple-main);"></i>
                            </div>
                            <h3 style="font-size:18px; font-weight:700; margin-bottom:4px;"><?= htmlspecialchars($g['name']) ?></h3>
                            <p style="color:var(--text-muted); font-size:13px; margin-bottom:20px;"><?= $g['member_count'] ?> members</p>
                            
                            <form method="POST">
                                <input type="hidden" name="group_id" value="<?= $g['id'] ?>">
                                <button type="submit" style="width:100%; padding:10px; background:rgba(123,63,228,0.1); color:var(--purple-main); border:none; border-radius:10px; font-weight:700; cursor:pointer; transition:all 0.2s;">Request to Join</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php endif; ?>
            <?php endif; ?>
            
        </main>
    </div>
</div>
</body>
</html>
