<?php
// ============================================
// ADMIN — DELETE STUDENT (single + bulk)
// Dashboard theme (growsync.css)
// ============================================

require_once '../config/auth_check.php';
protectPage('admin');

// ── Handle POST (actual delete) ──
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token invalid. Please try again.';
    } elseif (($_POST['confirm_text'] ?? '') !== 'DELETE') {
        $error = 'You must type DELETE exactly to confirm.';
    } else {
        $ids = array_filter(array_map('intval', $_POST['student_ids'] ?? []));
        $release = isset($_POST['release_slots']);

        if (empty($ids)) {
            $error = 'No students selected.';
        } else {
            try {
                $pdo->beginTransaction();
                $summary = ['deleted' => [], 'released' => 0];

                foreach ($ids as $sid) {
                    $stmt = $pdo->prepare("
                        SELECT s.id, s.user_id, s.full_name, s.auth_id, s.reg_number,
                               u.email, u.phone
                        FROM students s
                        JOIN users u ON u.id = s.user_id
                        WHERE s.id = ?
                    ");
                    $stmt->execute([$sid]);
                    $stu = $stmt->fetch();

                    if (!$stu) continue;
                    $uid = (int)$stu['user_id'];

                    // Group A — children of students
                    $pdo->prepare("DELETE FROM beds                  WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM bookings              WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM booking_agreements    WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM discipline_records    WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM health_records        WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM invitations           WHERE invited_by = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM leave_requests        WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM payments              WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM room_assignments      WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM room_invites          WHERE invited_by = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM semester_applications WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("DELETE FROM student_block_log     WHERE student_id = ?")->execute([$sid]);
                    $pdo->prepare("UPDATE semester_applications SET reviewed_by = NULL WHERE reviewed_by = ?")->execute([$uid]);

                    // Student row
                    $pdo->prepare("DELETE FROM students WHERE id = ?")->execute([$sid]);

                    // Group B — children of users
                    $pdo->prepare("DELETE FROM login_history       WHERE user_id = ?")->execute([$uid]);
                    $pdo->prepare("DELETE FROM otp_codes         WHERE user_id = ?")->execute([$uid]);
                    $pdo->prepare("DELETE FROM password_resets   WHERE user_id = ?")->execute([$uid]);
                    $pdo->prepare("DELETE FROM verification_codes WHERE user_id = ?")->execute([$uid]);
                    $pdo->prepare("DELETE FROM verification_tokens WHERE user_id = ?")->execute([$uid]);

                    // User row
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);

                    // Optional: release uploaded_students slot
                    if ($release) {
                        $auth_identifier = strtolower(trim($stu['full_name'])) . '|' . $stu['auth_id'];
                        $rel = $pdo->prepare("
                            UPDATE uploaded_students
                            SET is_claimed = 0, claimed_at = NULL
                            WHERE auth_identifier = ? OR student_id = ?
                        ");
                        $rel->execute([$auth_identifier, $stu['auth_id']]);
                        if ($rel->rowCount() > 0) $summary['released']++;
                    }

                    $summary['deleted'][] = [
                        'id' => $sid, 'name' => $stu['full_name'],
                        'email' => $stu['email'], 'phone' => $stu['phone'],
                    ];
                }

                $pdo->commit();

                @file_put_contents(__DIR__ . '/../logs/student_deletions.log',
                    '[' . date('Y-m-d H:i:s') . '] Admin ' . ($_SESSION['user_id'] ?? '?')
                    . ' deleted ' . count($summary['deleted']) . ' student(s). '
                    . 'Released slots: ' . $summary['released'] . '. '
                    . 'Details: ' . json_encode($summary['deleted']) . "\n", FILE_APPEND);

                $success = count($summary['deleted']) . ' student(s) permanently deleted.'
                         . ($release ? ' (' . $summary['released'] . ' pre-approved slot(s) released for re-registration)' : '');
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Deletion failed (rolled back): ' . $e->getMessage();
            }
        }
    }
}

// ── Fetch students for list ──
$search = trim($_GET['q'] ?? '');
$sql = "
    SELECT s.id, s.user_id, s.full_name, s.reg_number, s.auth_id, s.gender, s.phone AS student_phone,
           u.email, u.phone AS user_phone, u.verification_status, u.created_at
    FROM students s
    JOIN users u ON u.id = s.user_id
    WHERE u.role = 'student'
";
$params = [];
if ($search !== '') {
    $sql .= " AND (s.full_name LIKE ? OR s.auth_id LIKE ? OR s.reg_number LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like, $like];
}
$sql .= " ORDER BY s.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

// ── Sidebar badge count ──
$uploaded_count = (int)$pdo->query("SELECT COUNT(*) FROM uploaded_students WHERE is_claimed = 0")->fetchColumn();

// ── Confirmation mode ──
$confirm_ids = [];
if (isset($_GET['ids'])) {
    $confirm_ids = array_filter(array_map('intval', explode(',', $_GET['ids'])));
}
$confirm_students = [];
if (!empty($confirm_ids)) {
    $in = implode(',', array_fill(0, count($confirm_ids), '?'));
    $stmt = $pdo->prepare("
        SELECT s.id, s.full_name, s.auth_id, s.reg_number, u.email, u.phone
        FROM students s
        JOIN users u ON u.id = s.user_id
        WHERE s.id IN ($in)
    ");
    $stmt->execute($confirm_ids);
    $confirm_students = $stmt->fetchAll();
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Delete Students - Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
<style>
.del-panel {
    background: var(--bg-white);
    border-radius: 20px;
    padding: 28px;
    box-shadow: var(--shadow-card);
    margin-bottom: 20px;
}

.del-head { display: flex; align-items: center; gap: 14px; margin-bottom: 24px; flex-wrap: wrap; }
.del-head h1 { margin: 0; font-size: 26px; font-weight: 800; color: var(--text-primary); }
.del-head p { margin: 0; color: var(--text-muted); font-size: 14px; }

.warn-box {
    background: rgba(233,69,96,0.08);
    border-left: 4px solid #e94560;
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 22px;
    font-size: 14px;
    color: var(--text-secondary);
}
.warn-box b { color: var(--text-primary); }
.warn-box i { color: #e94560; margin-right: 8px; }

.confirm-list { border: 1px solid var(--border-color); border-radius: 12px; margin-bottom: 20px; overflow: hidden; }
.confirm-list table { width: 100%; border-collapse: collapse; font-size: 14px; }
.confirm-list th, .confirm-list td { padding: 11px 16px; text-align: left; border-bottom: 1px solid var(--border-color); }
.confirm-list th { background: var(--purple-pale); color: var(--purple-dark); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
.confirm-list tr:last-child td { border-bottom: none; }
.confirm-list tr:hover td { background: var(--purple-pale); }

.field-confirm label { display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; color: var(--text-primary); }
.field-confirm input[type=text] {
    width: 100%; max-width: 300px;
    padding: 13px 18px; font-family: inherit; font-size: 16px;
    letter-spacing: 3px; font-weight: 700;
    color: var(--text-primary); background: var(--bg-page);
    border: 2px solid var(--border-color); border-radius: 12px; outline: none;
    text-align: center; text-transform: uppercase;
}
.field-confirm input:focus { border-color: #e94560; box-shadow: 0 0 0 4px rgba(233,69,96,.15); }

.checkbox-row { display: flex; align-items: flex-start; gap: 12px; margin: 20px 0 26px; }
.checkbox-row input[type=checkbox] { width: 20px; height: 20px; margin-top: 2px; accent-color: var(--purple-main); }
.checkbox-row label { font-size: 14px; color: var(--text-primary); line-height: 1.5; cursor: pointer; }
.checkbox-row small { display: block; color: var(--text-muted); font-size: 12.5px; margin-top: 4px; }
.checkbox-row code { background: var(--purple-pale); padding: 2px 6px; border-radius: 6px; font-size: 12px; }

.confirm-actions { display: flex; gap: 12px; justify-content: flex-end; flex-wrap: wrap; padding-top: 16px; border-top: 1px solid var(--border-color); }

/* Table in list view */
.del-tbl { width: 100%; border-collapse: collapse; font-size: 14px; }
.del-tbl th, .del-tbl td { padding: 12px 12px; text-align: left; border-bottom: 1px solid var(--border-color); }
.del-tbl th { font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: var(--purple-dark); background: var(--purple-pale); }
.del-tbl tr:hover td { background: var(--purple-pale); }
.del-tbl input[type=checkbox] { width: 18px; height: 18px; cursor: pointer; accent-color: var(--purple-main); }

.badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; }
.badge-active   { background: #00b894; color: #fff; }
.badge-pending  { background: #fdcb6e; color: #333; }
.badge-partial  { background: #fd7e14; color: #fff; }

.btn-danger {
    padding: 10px 20px; border: none; border-radius: 12px;
    background: #e94560; color: #fff; font-weight: 700; font-family: inherit;
    font-size: 14px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;
    transition: all 0.2s;
}
.btn-danger:hover { background: #d63852; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(233,69,96,.3); }
.btn-danger:disabled { opacity: .45; cursor: not-allowed; transform: none; box-shadow: none; }

.btn-cancel {
    padding: 10px 22px; border-radius: 12px;
    border: 2px solid var(--border-color); background: transparent; color: var(--text-primary);
    font-weight: 600; font-family: inherit; font-size: 14px; cursor: pointer; text-decoration: none;
    transition: all 0.2s;
}
.btn-cancel:hover { border-color: var(--purple-main); color: var(--purple-main); }

.bulk-bar {
    display: flex; align-items: center; gap: 16px; padding: 16px 4px 4px;
    border-top: 1px solid var(--border-color); margin-top: 16px; flex-wrap: wrap;
}
.bulk-bar .count { color: var(--text-muted); font-size: 14px; font-weight: 600; }

.alert { padding: 16px 20px; border-radius: 14px; margin-bottom: 22px; font-size: 14px; }
.alert-success { background: rgba(0,184,148,.12); color: #047857; border-left: 4px solid #00b894; }
.alert-error   { background: rgba(233,69,96,.10); color: #be185d; border-left: 4px solid #e94560; }

/* Danger button colored differently in confirm screen */
.btn-danger-solid {
    padding: 12px 26px; border-radius: 14px; border: none; cursor: pointer;
    background: linear-gradient(135deg, #e94560, #be185d); color: #fff;
    font-weight: 700; font-family: inherit; font-size: 15px;
    display: inline-flex; align-items: center; gap: 10px;
    box-shadow: 0 10px 25px -8px rgba(233,69,96,.6);
    transition: all 0.2s;
}
.btn-danger-solid:hover { transform: translateY(-2px); box-shadow: 0 14px 32px -8px rgba(233,69,96,.75); }
</style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">

    <!-- ═════════ SIDEBAR ═════════ -->
    <?php $current_page = 'delete_students'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>

    <div class="main-content">
        <header class="topbar"><?php /* keep empty — dashboard controls topbar via its own markup */ ?></header>

        <main class="page-content">

        <?php if (!empty($confirm_students)): ?>

            <!-- ═══════ CONFIRM SCREEN ═══════ -->
            <div class="page-header">
                <div class="page-header-left">
                    <h1><i class="fa-solid fa-triangle-exclamation" style="color:#e94560;"></i> Confirm Deletion</h1>
                    <p><?php echo count($confirm_students); ?> student<?php echo count($confirm_students) === 1 ? '' : 's'; ?> will be permanently deleted</p>
                </div>
                <div class="page-header-actions">
                    <a href="delete_student.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Cancel</a>
                </div>
            </div>

            <div class="del-panel">
                <div class="warn-box">
                    <b>Warning:</b> Every record attached to these students will be removed — beds, payments, leave requests, health records, discipline, bookings, applications, invites, OTP codes, and their login account. <b>This cannot be undone.</b>
                </div>

                <div class="confirm-list">
                    <table>
                        <thead><tr><th>#</th><th>Name</th><th>Student ID</th><th>Email</th><th>Phone</th></tr></thead>
                        <tbody>
                            <?php foreach ($confirm_students as $i => $s): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($s['auth_id'] ?? $s['reg_number'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($s['email']); ?></td>
                                    <td><?php echo htmlspecialchars($s['phone']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <?php foreach ($confirm_students as $s): ?>
                        <input type="hidden" name="student_ids[]" value="<?php echo (int)$s['id']; ?>">
                    <?php endforeach; ?>

                    <div class="field-confirm">
                        <label>Type <b>DELETE</b> in the box below to confirm</label>
                        <input type="text" name="confirm_text" placeholder="DELETE" autocomplete="off" required autofocus>
                    </div>

                    <div class="checkbox-row">
                        <input type="checkbox" id="release" name="release_slots" value="1" checked>
                        <label for="release">
                            <b>Release pre-approved slot</b>
                            <small>Sets <code>uploaded_students.is_claimed = 0</code> so this person can register again with the same name and student ID.</small>
                        </label>
                    </div>

                    <div class="confirm-actions">
                        <a href="delete_student.php" class="btn-cancel">Cancel</a>
                        <button type="submit" class="btn-danger-solid">
                            <i class="fa-solid fa-trash"></i> Permanently Delete
                        </button>
                    </div>
                </form>
            </div>

        <?php else: ?>

            <!-- ═══════ LIST SCREEN ═══════ -->
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Delete Students</h1>
                    <p>Permanently remove students and all their records</p>
                </div>
            </div>

            <?php if ($success): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($success); ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <!-- Search -->
            <div class="del-panel">
                <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; width: 100%;">
                    <input type="text" name="q" placeholder="Search by name, student ID, email, phone..."
                           value="<?php echo htmlspecialchars($search); ?>"
                           style="flex:1; min-width:240px; padding:14px 18px; border:2px solid var(--border-color); border-radius:12px; font-family:inherit; font-size:15px; background:var(--bg-page); color:var(--text-primary);">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                    <?php if ($search !== ''): ?><a href="delete_student.php" class="btn-outline">Clear</a><?php endif; ?>
                </form>
            </div>

            <!-- Student list -->
            <div class="del-panel">
                <p style="color: var(--text-muted); font-size: 14px; margin: 0 0 16px;">
                    Found <strong style="color: var(--text-primary);"><?php echo count($students); ?></strong> student(s)
                </p>

                <?php if (empty($students)): ?>
                    <p style="text-align:center; padding: 40px 0; color: var(--text-muted);">
                        <i class="fa-regular fa-inbox" style="font-size: 42px; display:block; margin-bottom: 14px;"></i>
                        No students found.
                    </p>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table class="del-tbl">
                            <thead>
                                <tr>
                                    <th style="width:40px;"><input type="checkbox" id="selAll"></th>
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>Student ID</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Gender</th>
                                    <th>Status</th>
                                    <th style="width:90px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $i => $s):
                                    $status = $s['verification_status'] ?? 'PENDING';
                                    $cls = $status === 'ACTIVE' ? 'active' : ($status === 'PARTIALLY_VERIFIED' ? 'partial' : 'pending');
                                ?>
                                    <tr>
                                        <td><input type="checkbox" name="ids_cb" value="<?php echo (int)$s['id']; ?>"></td>
                                        <td><?php echo $i + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($s['auth_id'] ?? $s['reg_number'] ?? '—'); ?></td>
                                        <td><?php echo htmlspecialchars($s['email']); ?></td>
                                        <td><?php echo htmlspecialchars($s['user_phone'] ?: $s['student_phone']); ?></td>
                                        <td><?php echo $s['gender'] === 'male' ? 'Male' : ($s['gender'] === 'female' ? 'Female' : '—'); ?></td>
                                        <td><span class="badge badge-<?php echo $cls; ?>"><?php echo htmlspecialchars($status); ?></span></td>
                                        <td>
                                            <a href="delete_student.php?ids=<?php echo (int)$s['id']; ?>"
                                               style="color:#e94560; text-decoration:none; font-weight:700; font-size:13px;">
                                                <i class="fa-solid fa-trash"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="bulk-bar">
                        <span class="count" id="selCount">0 selected</span>
                        <button type="button" class="btn-danger" id="bulkBtn" disabled>
                            <i class="fa-solid fa-trash"></i> Delete Selected
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <script>
                const selAll = document.getElementById('selAll');
                const cbs = document.querySelectorAll('input[name="ids_cb"]');
                const cnt = document.getElementById('selCount');
                const bulkBtn = document.getElementById('bulkBtn');

                function refresh() {
                    const n = document.querySelectorAll('input[name="ids_cb"]:checked').length;
                    if (cnt) cnt.textContent = n + ' selected';
                    if (bulkBtn) bulkBtn.disabled = n === 0;
                    if (selAll) selAll.checked = n > 0 && n === cbs.length;
                }
                if (selAll) selAll.addEventListener('change', () => {
                    cbs.forEach(c => c.checked = selAll.checked);
                    refresh();
                });
                cbs.forEach(c => c.addEventListener('change', refresh));
                refresh();

                if (bulkBtn) bulkBtn.addEventListener('click', () => {
                    const ids = Array.from(document.querySelectorAll('input[name="ids_cb"]:checked')).map(c => c.value);
                    if (ids.length === 0) return;
                    window.location.href = 'delete_student.php?ids=' + ids.join(',');
                });
            </script>

        <?php endif; ?>

        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
