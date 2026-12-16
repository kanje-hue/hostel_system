<?php
require_once __DIR__ . '/../../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/_leader_guard.php';
require_once __DIR__ . '/../../config/database.php';

$current_page = 'add_member';
$page_title   = 'Add Member';
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int)($_POST['user_id'] ?? 0);

    if ($user_id <= 0) {
        $message = 'Please select a student.';
        $message_type = 'danger';
    } else {
        try {
            // Ensure this user is a verified hostel student
            $stmt = $pdo->prepare("
    SELECT u.id, u.email, u.verification_status, u.role,
           s.full_name
    FROM users u
    LEFT JOIN students s ON s.user_id = u.id
    WHERE u.id = ? AND u.role = 'student'
");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            if (!$user || $user['verification_status'] !== 'ACTIVE') {
                throw new Exception('That account is not an active verified student.');
            }

            // Attach to att_students under this leader's group
            $stmt = $pdo->prepare("SELECT id FROM att_students WHERE hostel_user_id = ?");
            $stmt->execute([$user_id]);
            $att = $stmt->fetch();

            if ($att) {
                $pdo->prepare("UPDATE att_students SET group_id = ? WHERE id = ?")
                    ->execute([$LEADER_GROUP_ID, $att['id']]);
            } else {
                $parts = explode(' ', trim($user['full_name'] ?? 'Member'), 2);
                $pdo->prepare("INSERT INTO att_students (hostel_user_id, first_name, last_name, group_id, class_id) VALUES (?, ?, ?, ?, 1)")
                    ->execute([$user_id, $parts[0], $parts[1] ?? '', $LEADER_GROUP_ID]);
            }

            // Mark any pending request as approved
            $pdo->prepare("
                UPDATE att_group_join_requests
                SET status = 'approved', reviewed_at = NOW(), reviewed_by = ?
                WHERE student_user_id = ? AND status = 'pending'
            ")->execute([(int)$_SESSION['user_id'], $user_id]);

            $message = htmlspecialchars($user['full_name']) . ' added to ' . htmlspecialchars($LEADER_GROUP_NAME) . '.';
            $message_type = 'success';
        } catch (Exception $e) {
            $message = 'Error: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// List of verified students NOT already in this group
$stmt = $pdo->prepare("
    SELECT u.id, u.email, s.full_name,
           (SELECT COUNT(*) FROM att_students s2 WHERE s2.hostel_user_id = u.id AND s2.group_id = ?) AS already_in
    FROM users u
    LEFT JOIN students s ON s.user_id = u.id
    WHERE u.role = 'student' AND u.verification_status = 'ACTIVE'
    ORDER BY s.full_name ASC
");
$stmt->execute([$LEADER_GROUP_ID]);
$students = array_filter($stmt->fetchAll(), fn($s) => (int)$s['already_in'] === 0);

include __DIR__ . '/_leader_head.php';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Add Member</h1>
        <p>Add a verified hostel student to <strong><?= htmlspecialchars($LEADER_GROUP_NAME) ?></strong></p>
    </div>
</div>

<style>
.card { background:var(--bg-white); border-radius:16px; padding:26px; box-shadow:var(--shadow-card); max-width:640px; }
.form-group { margin-bottom:18px; }
.form-group label { display:block; font-size:13px; font-weight:600; color:var(--text-primary); margin-bottom:8px; }
.form-group select, .form-group input {
    width:100%; padding:13px 16px; border:2px solid var(--border-color); border-radius:12px;
    font-size:15px; font-family:inherit; background:var(--bg-page); color:var(--text-primary);
}
.form-group select:focus, .form-group input:focus { outline:none; border-color:var(--purple-main); box-shadow:0 0 0 4px rgba(123,63,228,.1); }
.btn { padding:13px 26px; border:none; border-radius:12px; background:var(--grad-dark); color:#fff; font-size:15px; font-weight:700; cursor:pointer; font-family:inherit; }
.btn:hover { transform:translateY(-1px); box-shadow:0 8px 20px rgba(123,63,228,.3); }
.alert { padding:14px 18px; border-radius:12px; margin-bottom:20px; font-size:14px; }
.alert-success { background:rgba(0,184,148,.12); color:#047857; border-left:4px solid #00b894; }
.alert-danger  { background:rgba(233,69,96,.10); color:#be185d; border-left:4px solid #e94560; }
.help { font-size:12px; color:var(--text-muted); margin-top:6px; }
.empty-note { color:var(--text-muted); font-size:14px; }
</style>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?>"><?= $message ?></div>
<?php endif; ?>

<div class="card">
    <?php if (empty($students)): ?>
        <p class="empty-note"><i class="fa-solid fa-circle-info" style="color:var(--purple-main)"></i>
            No available students to add. All verified students are already assigned to a group, or no one else has registered yet.</p>
    <?php else: ?>
        <form method="POST">
            <div class="form-group">
                <label>Choose a student</label>
                <select name="user_id" required>
                    <option value="">-- Select verified student --</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int)$s['id'] ?>">
                            <?= htmlspecialchars($s['full_name']) ?> — <?= htmlspecialchars($s['email'] ?? '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="help"><i class="fa-solid fa-lock"></i> Only students who have created and verified their hostel account are listed.</div>
            </div>
            <button type="submit" class="btn"><i class="fa-solid fa-user-plus"></i> Add to <?= htmlspecialchars($LEADER_GROUP_NAME) ?></button>
        </form>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/_leader_foot.php'; ?>
