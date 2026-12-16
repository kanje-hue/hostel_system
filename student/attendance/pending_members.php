<?php
require_once __DIR__ . '/../../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/_leader_guard.php';
require_once __DIR__ . '/../../config/database.php';

$current_page = 'pending_members';
$page_title   = 'Pending Members';
$message = '';
$message_type = '';

// Ensure pending requests table exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS att_group_join_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_user_id INT NOT NULL,
            group_id INT NOT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            reviewed_at TIMESTAMP NULL,
            reviewed_by INT NULL,
            review_note VARCHAR(255) NULL,
            UNIQUE KEY uniq_pending (student_user_id, group_id),
            INDEX idx_group_status (group_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) { /* already exists */ }

// Handle approve/reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $req_id = (int)($_POST['request_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($req_id && in_array($action, ['approve','reject'], true)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT r.*, s.hostel_user_id
                FROM att_group_join_requests r
                LEFT JOIN att_students s ON s.hostel_user_id = r.student_user_id
                WHERE r.id = ? AND r.group_id = ? AND r.status = 'pending'
            ");
            $stmt->execute([$req_id, $LEADER_GROUP_ID]);
            $req = $stmt->fetch();

            if (!$req) {
                $message = 'Request not found or already reviewed.';
                $message_type = 'danger';
                $pdo->rollBack();
            } else {
                if ($action === 'approve') {
                    // Attach the hostel user to this group's att_students (create if missing, else update group_id)
                    $stmt = $pdo->prepare("SELECT id FROM att_students WHERE hostel_user_id = ?");
                    $stmt->execute([$req['student_user_id']]);
                    $att = $stmt->fetch();

                    if ($att) {
                        $pdo->prepare("UPDATE att_students SET group_id = ? WHERE id = ?")
                            ->execute([$LEADER_GROUP_ID, $att['id']]);
                    } else {
                        // Look up student name from hostel DB
                        $s = $pdo->prepare("SELECT full_name FROM students WHERE user_id = ?");
                        $s->execute([$req['student_user_id']]);
                        $srow = $s->fetch();
                        $parts = explode(' ', trim($srow['full_name'] ?? 'Member'), 2);
                        $pdo->prepare("INSERT INTO att_students (hostel_user_id, first_name, last_name, group_id, class_id) VALUES (?, ?, ?, ?, 1)")
                            ->execute([$req['student_user_id'], $parts[0], $parts[1] ?? '', $LEADER_GROUP_ID]);
                    }
                }

                $pdo->prepare("
                    UPDATE att_group_join_requests
                    SET status = ?, reviewed_at = NOW(), reviewed_by = ?
                    WHERE id = ?
                ")->execute([$action === 'approve' ? 'approved' : 'rejected', (int)$_SESSION['user_id'], $req_id]);

                $pdo->commit();
                $message = 'Request ' . $action . 'd successfully.';
                $message_type = 'success';
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = 'Error: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Fetch pending
$stmt = $pdo->prepare("
    SELECT r.id, r.requested_at, r.student_user_id,
           u.email, u.phone, s.full_name
    FROM att_group_join_requests r
    LEFT JOIN users u ON u.id = r.student_user_id
    LEFT JOIN students s ON s.user_id = r.student_user_id
    WHERE r.group_id = ? AND r.status = 'pending'
    ORDER BY r.requested_at ASC
");
$stmt->execute([$LEADER_GROUP_ID]);
$pending = $stmt->fetchAll();

include __DIR__ . '/_leader_head.php';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Pending Members</h1>
        <p>Approve or reject join requests for <strong><?= htmlspecialchars($LEADER_GROUP_NAME) ?></strong></p>
    </div>
</div>

<style>
.card { background:var(--bg-white); border-radius:16px; padding:24px; box-shadow:var(--shadow-card); }
.alert { padding:14px 18px; border-radius:12px; margin-bottom:20px; font-size:14px; }
.alert-success { background:rgba(0,184,148,.12); color:#047857; border-left:4px solid #00b894; }
.alert-danger  { background:rgba(233,69,96,.10); color:#be185d; border-left:4px solid #e94560; }
table { width:100%; border-collapse:collapse; }
th { text-align:left; padding:11px 12px; background:var(--purple-pale); color:var(--purple-dark); font-weight:700; font-size:12px; text-transform:uppercase; letter-spacing:.5px; }
td { padding:13px 12px; border-bottom:1px solid var(--border-color); font-size:14px; color:var(--text-primary); }
tr:last-child td { border-bottom:none; }
tr:hover td { background:var(--purple-pale); }
.btn { padding:7px 16px; border:none; border-radius:9px; font-weight:600; font-size:13px; cursor:pointer; font-family:inherit; }
.btn-approve { background:#00b894; color:#fff; }
.btn-approve:hover { background:#059669; }
.btn-reject  { background:#e94560; color:#fff; margin-left:6px; }
.btn-reject:hover { background:#be185d; }
.empty { text-align:center; padding:50px 20px; color:var(--text-muted); }
.empty i { font-size:42px; display:block; margin-bottom:12px; color:var(--border-color); }
</style>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="card">
    <?php if (empty($pending)): ?>
        <div class="empty">
            <i class="fa-regular fa-inbox"></i>
            No pending join requests.
        </div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Requested</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pending as $r): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($r['full_name'] ?? 'Unknown') ?></strong></td>
                    <td><?= htmlspecialchars($r['email'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($r['phone'] ?? '—') ?></td>
                    <td><?= date('M d, Y H:i', strtotime($r['requested_at'])) ?></td>
                    <td style="text-align:right; white-space:nowrap;">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                            <button name="action" value="approve" class="btn btn-approve"><i class="fa-solid fa-check"></i> Approve</button>
                            <button name="action" value="reject"  class="btn btn-reject"><i class="fa-solid fa-xmark"></i> Reject</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/_leader_foot.php'; ?>
