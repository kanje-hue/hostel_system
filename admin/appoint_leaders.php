<?php
// ============================================
// APPOINT GROUP LEADERS
// Accessible to: admin, matron, patron
// ============================================
require_once __DIR__ . '/../config/auth_check.php';
protectPage('admin') // allow matron/patron via override;

// Allow matron/patron to access this too (override if role is matron/patron)
$__role_now = $_SESSION['role'] ?? 'admin';
$__allowed  = ['admin', 'matron', 'patron'];
if (!in_array($__role_now, $__allowed, true)) {
    header('Location: /hostel_system/login.php');
    exit();
}

$current_page = 'appoint_leaders';
$message = '';
$message_type = '';

// ── Handle appointment POST ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? '';
    $group_id  = (int)($_POST['group_id'] ?? 0);
    $user_id   = (int)($_POST['user_id'] ?? 0);
    $leader_no = $_POST['leader_type'] ?? 'leader1'; // 'leader1' or 'leader2'

    try {
        if ($action === 'appoint') {
            if ($group_id <= 0 || $user_id <= 0) {
                throw new Exception('Please select both a group and a student.');
            }

            // Ensure the user is a verified student
            $stmt = $pdo->prepare("
                SELECT u.id, u.email, s.full_name
                FROM users u
                LEFT JOIN students s ON s.user_id = u.id
                WHERE u.id = ? AND u.role = 'student' AND u.verification_status = 'ACTIVE'
            ");
            $stmt->execute([$user_id]);
            $student = $stmt->fetch();
            if (!$student) {
                throw new Exception('That account is not an active verified student.');
            }

            $pdo->beginTransaction();

            // Ensure the student has an att_students record (create if missing)
            $stmt = $pdo->prepare("SELECT id FROM att_students WHERE hostel_user_id = ?");
            $stmt->execute([$user_id]);
            $att = $stmt->fetch();

            if ($att) {
                $att_student_id = (int)$att['id'];
                // Optionally move them into the target group
                $pdo->prepare("UPDATE att_students SET group_id = ? WHERE id = ?")
                    ->execute([$group_id, $att_student_id]);
            } else {
                $parts = explode(' ', trim($student['full_name']), 2);
                $pdo->prepare("INSERT INTO att_students (hostel_user_id, first_name, last_name, group_id, class_id) VALUES (?, ?, ?, ?, 1)")
                    ->execute([$user_id, $parts[0], $parts[1] ?? '', $group_id]);
                $att_student_id = (int)$pdo->lastInsertId();
            }

            // Ensure no other row for this group+leader_type
            $pdo->prepare("
                DELETE FROM att_group_leaders
                WHERE group_id = ? AND leader_type = ?
            ")->execute([$group_id, $leader_no]);

            // Insert new appointment
            $pdo->prepare("
                INSERT INTO att_group_leaders (group_id, student_id, leader_type)
                VALUES (?, ?, ?)
            ")->execute([$group_id, $att_student_id, $leader_no]);

            $pdo->commit();
            $message = "✅ " . htmlspecialchars($student['full_name'] ?? $student['email']) . " appointed as " . ($leader_no === 'leader1' ? 'Leader' : 'Assistant Leader') . ".";
            $message_type = 'success';

        } elseif ($action === 'remove') {
            $leader_id = (int)($_POST['leader_id'] ?? 0);
            if ($leader_id > 0) {
                $pdo->prepare("DELETE FROM att_group_leaders WHERE id = ?")->execute([$leader_id]);
                $message = '✅ Leader removed.';
                $message_type = 'success';
            }
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = '❌ ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// ── Fetch all groups with their current leaders ──
$groups = $pdo->query("SELECT id, name FROM att_groups ORDER BY name")->fetchAll();

$leaders_by_group = [];
$stmt = $pdo->query("
    SELECT gl.id, gl.group_id, gl.leader_type, gl.student_id,
           s.first_name, s.last_name, s.hostel_user_id
    FROM att_group_leaders gl
    JOIN att_students s ON s.id = gl.student_id
");
foreach ($stmt->fetchAll() as $row) {
    $leaders_by_group[(int)$row['group_id']][$row['leader_type']] = $row;
}

// ── Fetch all verified students (for the dropdowns) ──
$students_stmt = $pdo->prepare("
    SELECT u.id, u.email, s.full_name
    FROM users u
    LEFT JOIN students s ON s.user_id = u.id
    WHERE u.role = 'student' AND u.verification_status = 'ACTIVE'
    ORDER BY s.full_name
");
$students_stmt->execute();
$students = $students_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Appoint Leaders - HostelMS</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
<link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
<style>
.page-content { padding: 28px 34px; }
.page-header { margin-bottom: 24px; }
.page-header h1 { font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0 0 6px; }
.page-header p { color: var(--text-muted); font-size: 14px; margin: 0; }

.alert { padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; font-size: 14px; }
.alert-success { background: rgba(0,184,148,.12); color: #047857; border-left: 4px solid #00b894; }
.alert-danger  { background: rgba(233,69,96,.10); color: #be185d; border-left: 4px solid #e94560; }

.group-card {
    background: var(--bg-white);
    border-radius: 18px;
    padding: 22px 24px;
    margin-bottom: 18px;
    box-shadow: var(--shadow-card);
}
.group-card-head {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: 18px; padding-bottom: 14px;
    border-bottom: 1px solid var(--border-color);
}
.group-card-head h2 {
    font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0;
    display: flex; align-items: center; gap: 10px;
}
.group-card-head h2 i { color: var(--purple-main); }

.leader-row {
    display: grid;
    grid-template-columns: 160px 1fr auto;
    gap: 14px;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid var(--border-color);
}
.leader-row:last-child { border-bottom: none; }
.leader-row .role-label {
    font-size: 13px; font-weight: 700; color: var(--purple-main);
    display: flex; align-items: center; gap: 8px;
}
.leader-row .current {
    font-size: 14px; color: var(--text-primary); font-weight: 500;
}
.leader-row .current .empty { color: var(--text-muted); font-style: italic; font-weight: 400; }

.form-inline {
    display: flex; gap: 8px; align-items: center; flex-wrap: wrap;
}
.form-inline select {
    padding: 9px 14px; border: 2px solid var(--border-color); border-radius: 10px;
    font-family: inherit; font-size: 13px; background: var(--bg-page);
    color: var(--text-primary); min-width: 220px;
}
.form-inline select:focus { outline: none; border-color: var(--purple-main); }
.btn {
    padding: 9px 18px; border: none; border-radius: 10px; font-weight: 600;
    font-size: 13px; cursor: pointer; font-family: inherit;
    display: inline-flex; align-items: center; gap: 6px;
    transition: transform .15s, box-shadow .15s;
}
.btn:hover { transform: translateY(-1px); }
.btn-primary { background: var(--grad-dark); color: #fff; }
.btn-primary:hover { box-shadow: 0 6px 16px rgba(123,63,228,.3); }
.btn-danger  { background: #e94560; color: #fff; }
.btn-danger:hover { background: #be185d; }
.badge-set { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; background: rgba(0,184,148,.15); color: #047857; }

@media (max-width: 720px) {
    .leader-row { grid-template-columns: 1fr; gap: 8px; }
    .page-content { padding: 18px; }
}
</style>
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
<header class="topbar"></header>
<main class="page-content">

<div class="page-header">
    <h1><i class="fa-solid fa-crown" style="color:var(--purple-main)"></i> Appoint Group Leaders</h1>
    <p>Assign one Leader and one Assistant Leader to each group. Leaders will see extra menu items on their dashboard.</p>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?>"><?= $message ?></div>
<?php endif; ?>

<?php foreach ($groups as $g):
    $gid = (int)$g['id'];
    $l1 = $leaders_by_group[$gid]['leader1'] ?? null;
    $l2 = $leaders_by_group[$gid]['leader2'] ?? null;
?>
<div class="group-card">
    <div class="group-card-head">
        <h2><i class="fa-solid fa-users"></i> <?= htmlspecialchars($g['name']) ?></h2>
    </div>

    <!-- LEADER 1 -->
    <div class="leader-row">
        <div class="role-label"><i class="fa-solid fa-crown"></i> Leader</div>
        <div class="current">
            <?php if ($l1): ?>
                <span class="badge-set"><i class="fa-solid fa-check"></i> <?= htmlspecialchars($l1['first_name'].' '.$l1['last_name']) ?></span>
            <?php else: ?>
                <span class="empty">Not assigned yet</span>
            <?php endif; ?>
        </div>
        <div class="form-inline">
            <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap;">
                <input type="hidden" name="action" value="appoint">
                <input type="hidden" name="group_id" value="<?= $gid ?>">
                <input type="hidden" name="leader_type" value="leader1">
                <select name="user_id" required>
                    <option value="">-- Select verified student --</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['full_name'] ?? $s['email']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary"><i class="fa-solid fa-check"></i> Appoint</button>
            </form>
            <?php if ($l1): ?>
            <form method="POST" onsubmit="return confirm('Remove <?= htmlspecialchars($l1['first_name']) ?> as Leader?')" style="display:inline;">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="leader_id" value="<?= (int)$l1['id'] ?>">
                <button class="btn btn-danger"><i class="fa-solid fa-trash"></i></button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- LEADER 2 / ASSISTANT -->
    <div class="leader-row">
        <div class="role-label"><i class="fa-solid fa-user-tie"></i> Assistant Leader</div>
        <div class="current">
            <?php if ($l2): ?>
                <span class="badge-set"><i class="fa-solid fa-check"></i> <?= htmlspecialchars($l2['first_name'].' '.$l2['last_name']) ?></span>
            <?php else: ?>
                <span class="empty">Not assigned yet</span>
            <?php endif; ?>
        </div>
        <div class="form-inline">
            <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap;">
                <input type="hidden" name="action" value="appoint">
                <input type="hidden" name="group_id" value="<?= $gid ?>">
                <input type="hidden" name="leader_type" value="leader2">
                <select name="user_id" required>
                    <option value="">-- Select verified student --</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary"><i class="fa-solid fa-check"></i> Appoint</button>
            </form>
            <?php if ($l2): ?>
            <form method="POST" onsubmit="return confirm('Remove <?= htmlspecialchars($l2['first_name']) ?> as Assistant Leader?')" style="display:inline;">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="leader_id" value="<?= (int)$l2['id'] ?>">
                <button class="btn btn-danger"><i class="fa-solid fa-trash"></i></button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($groups)): ?>
    <div class="group-card" style="text-align:center; padding:60px 20px; color:var(--text-muted)">
        <i class="fa-solid fa-circle-info" style="font-size:42px; display:block; margin-bottom:14px; color:var(--border-color)"></i>
        No groups found. Create groups in the Attendance System first.
    </div>
<?php endif; ?>

</main>
</div>
</div>
</body>
</html>
