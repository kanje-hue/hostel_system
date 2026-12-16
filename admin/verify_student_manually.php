<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    
    if ($user_id) {
        try {
            $pdo->beginTransaction();
            
            // Mark both verified
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    is_email_verified = 1, 
                    is_phone_verified = 1, 
                    verification_status = 'ACTIVE',
                    is_verified = 1
                WHERE id = ?
            ");
            $stmt->execute([$user_id]);
            
            // Mark any pending tokens as used
            $stmt = $pdo->prepare("UPDATE verification_tokens SET is_used = 1 WHERE user_id = ? AND is_used = 0");
            $stmt->execute([$user_id]);
            
            $stmt = $pdo->prepare("UPDATE otp_codes SET is_used = 1 WHERE user_id = ? AND is_used = 0");
            $stmt->execute([$user_id]);
            
            $pdo->commit();
            $message = 'Student manually verified!';
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

// Get pending students
$pending = $pdo->query("
    SELECT u.id, u.email, u.phone, u.is_email_verified, u.is_phone_verified, 
           u.verification_status, s.full_name, s.auth_id
    FROM users u
    JOIN students s ON s.user_id = u.id
    WHERE u.verification_status != 'ACTIVE' AND u.role = 'student'
    ORDER BY u.created_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manually Verify Students</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { padding: 30px; background: var(--bg-page); }
        .container { max-width: 1000px; margin: 0 auto; }
        .card { background: white; border-radius: 16px; padding: 25px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: var(--purple-main); color: white; }
        .badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge.pending { background: #fdcb6e; color: #333; }
        .badge.partial { background: #fd7e14; color: white; }
        .btn { padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; font-weight: 600; }
        .btn-verify { background: #00b894; color: white; }
        .btn-danger { background: #e94560; color: white; }
        .alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; }
        .alert-success { background: rgba(0,184,148,0.1); color: #00b894; }
        .alert-error { background: rgba(233,69,96,0.1); color: #e94560; }
    </style>
</head>
<body>
<div class="container">
    <h1 style="margin-bottom: 20px;"><i class="fa-solid fa-user-check"></i> Manually Verify Students</h1>
    <p style="color: #666; margin-bottom: 25px;">Use this page when a student has legitimate verification problems (e.g., email delivery failures).</p>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo $error; ?></div>
    <?php endif; ?>
    
    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Email ✓</th>
                    <th>Phone ✓</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($pending) === 0): ?>
                    <tr><td colspan="7" style="text-align: center; padding: 30px;">No pending students. 🎉</td></tr>
                <?php else: ?>
                    <?php foreach ($pending as $s): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong><br><small><?php echo $s['reg_number']; ?></small></td>
                        <td><?php echo htmlspecialchars($s['email']); ?></td>
                        <td><?php echo htmlspecialchars($s['phone']); ?></td>
                        <td><?php echo $s['is_email_verified'] ? '✅' : '❌'; ?></td>
                        <td><?php echo $s['is_phone_verified'] ? '✅' : '❌'; ?></td>
                        <td>
                            <span class="badge <?php echo $s['verification_status'] === 'PARTIALLY_VERIFIED' ? 'partial' : 'pending'; ?>">
                                <?php echo $s['verification_status']; ?>
                            </span>
                        </td>
                        <td>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Manually verify this student? This bypasses email/phone verification.');">
                                <input type="hidden" name="user_id" value="<?php echo $s['id']; ?>">
                                <button type="submit" class="btn btn-verify">
                                    <i class="fa-solid fa-check"></i> Force Verify
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
