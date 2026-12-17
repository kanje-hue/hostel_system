<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

// Role check: only admin / matron / patron
$__role_now = $_SESSION['role'] ?? '';
// Accept any staff role (admin, matron, patron)
if (!in_array($__role_now, ['admin','matron','patron'], true)) {
    // Fallback: check if we have a valid staff session from another role
    $__valid_staff = false;
    foreach (['matron','patron','admin'] as $__r) {
        if (!empty($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['admin','matron','patron'], true)) {
            $__valid_staff = true;
            break;
        }
    }
    if (!$__valid_staff) {
        header('Location: /hostel_system/staff-login.php?timeout=1');
        exit();
    }
}

$message = '';
$message_type = '';

// ── Handle POST ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // CREATE
        if ($action === 'create') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new Exception('Group name is required.');

            $stmt = $pdo->prepare("SELECT id FROM att_groups WHERE name = ?");
            $stmt->execute([$name]);
            if ($stmt->fetch()) throw new Exception('A group with that name already exists.');

            $pdo->prepare("INSERT INTO att_groups (name, created_at) VALUES (?, NOW())")->execute([$name]);
            $gid = (int)$pdo->lastInsertId();

            // Also create a summary row so it appears everywhere
            try {
                $pdo->prepare("INSERT INTO att_group_points_summary (group_id, total_points, week_points, month_points, term_points) VALUES (?, 0, 0, 0, 0)")
                    ->execute([$gid]);
            } catch (Exception $e) { /* table may already have a row */ }

            $message = '✅ Group "' . htmlspecialchars($name) . '" created.';
            $message_type = 'success';
        }

        // RENAME
        elseif ($action === 'rename') {
            $id   = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            if ($id <= 0 || $name === '') throw new Exception('Group ID and name required.');

            $stmt = $pdo->prepare("SELECT id FROM att_groups WHERE name = ? AND id <> ?");
            $stmt->execute([$name, $id]);
            if ($stmt->fetch()) throw new Exception('Another group already uses that name.');

            $pdo->prepare("UPDATE att_groups SET name = ? WHERE id = ?")->execute([$name, $id]);
            $message = '✅ Group renamed to "' . htmlspecialchars($name) . '".';
            $message_type = 'success';
        }

        // DELETE
        elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception('Group ID required.');

            $pdo->beginTransaction();

            // Detach any students currently in this group
            $pdo->prepare("UPDATE att_students SET group_id = NULL WHERE group_id = ?")->execute([$id]);

            // Remove leaders
            $pdo->prepare("DELETE FROM att_group_leaders WHERE group_id = ?")->execute([$id]);

            // Remove summary
            try { $pdo->prepare("DELETE FROM att_group_points_summary WHERE group_id = ?")->execute([$id]); } catch (Exception $e) {}

            // Remove pending join requests
            try { $pdo->prepare("DELETE FROM att_group_join_requests WHERE group_id = ?")->execute([$id]); } catch (Exception $e) {}

            // Detach group from point transactions (keep the transactions, just orphan the group_id)
            $pdo->prepare("UPDATE att_point_transactions SET group_id = NULL WHERE group_id = ?")->execute([$id]);

            // Finally delete the group
            $pdo->prepare("DELETE FROM att_groups WHERE id = ?")->execute([$id]);

            $pdo->commit();
            $message = '✅ Group deleted.';
            $message_type = 'success';
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = '❌ ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// ── Fetch groups with member counts ──
$groups = $pdo->query("
    SELECT g.id, g.name, g.created_at,
           (SELECT COUNT(*) FROM att_students s WHERE s.group_id = g.id) AS member_count
    FROM att_groups g
    ORDER BY g.name
")->fetchAll();
?>
<div class="page-header">
    <div>
        <h1>Create / Edit Groups</h1>
        <p>Add, rename, or remove groups. Changes take effect immediately across the system.</p>
    </div>
</div>

<style>
.ge-card { background: var(--bg-white); border-radius: 16px; padding: 22px; box-shadow: var(--shadow-card); margin-bottom: 22px; }
.ge-card h2 { font-size: 17px; font-weight: 700; color: var(--text-primary); margin: 0 0 14px; display: flex; align-items: center; gap: 10px; }
.ge-card h2 i { color: var(--purple-main); }

.ge-form { display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end; }
.ge-field { flex: 1; min-width: 220px; }
.ge-field label { display: block; font-size: 12px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px; }
.ge-field input {
    width: 100%; padding: 12px 16px; border: 2px solid var(--border-color); border-radius: 12px;
    font-family: inherit; font-size: 15px; background: var(--bg-page); color: var(--text-primary);
}
.ge-field input:focus { outline: none; border-color: var(--purple-main); box-shadow: 0 0 0 4px rgba(123,63,228,.1); }

.ge-btn {
    padding: 12px 22px; border: none; border-radius: 12px;
    font-family: inherit; font-weight: 700; font-size: 14px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px; transition: transform .15s, box-shadow .15s;
}
.ge-btn:hover { transform: translateY(-1px); }
.ge-btn-primary { background: var(--grad-dark); color: #fff; }
.ge-btn-primary:hover { box-shadow: 0 6px 16px rgba(123,63,228,.3); }
.ge-btn-danger { background: #e94560; color: #fff; }
.ge-btn-danger:hover { background: #be185d; }
.ge-btn-edit { background: var(--purple-pale); color: var(--purple-dark); }

.ge-table { width: 100%; border-collapse: collapse; }
.ge-table th { text-align: left; padding: 12px 14px; background: var(--purple-pale); color: var(--purple-dark); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
.ge-table td { padding: 13px 14px; border-bottom: 1px solid var(--border-color); font-size: 14px; color: var(--text-primary); }
.ge-table tr:last-child td { border-bottom: none; }
.ge-table tr:hover td { background: var(--purple-pale); }

.ge-actions { display: flex; gap: 8px; justify-content: flex-end; }
.ge-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; background: var(--purple-pale); color: var(--purple-dark); }

.ge-alert { padding: 14px 18px; border-radius: 12px; margin-bottom: 18px; font-size: 14px; }
.ge-alert-success { background: rgba(0,184,148,.12); color: #047857; border-left: 4px solid #00b894; }
.ge-alert-danger  { background: rgba(233,69,96,.10); color: #be185d; border-left: 4px solid #e94560; }
</style>

<?php if ($message): ?>
    <div class="ge-alert ge-alert-<?= $message_type === 'success' ? 'success' : 'danger' ?>"><?= $message ?></div>
<?php endif; ?>

<div class="ge-card">
    <h2><i class="fa-solid fa-plus"></i> Create New Group</h2>
    <form method="POST" class="ge-form">
        <input type="hidden" name="action" value="create">
        <div class="ge-field">
            <label>Group Name</label>
            <input type="text" name="name" placeholder="e.g. St. Dominic Group" required>
        </div>
        <button type="submit" class="ge-btn ge-btn-primary">
            <i class="fa-solid fa-plus"></i> Create Group
        </button>
    </form>
</div>

<div class="ge-card">
    <h2><i class="fa-solid fa-list"></i> Existing Groups (<?= count($groups) ?>)</h2>
    <?php if (empty($groups)): ?>
        <p style="color: var(--text-muted); text-align: center; padding: 30px 0;">No groups yet. Create one above.</p>
    <?php else: ?>
        <table class="ge-table">
            <thead>
                <tr>
                    <th style="width:60px;">#</th>
                    <th>Group Name</th>
                    <th style="width:140px;">Members</th>
                    <th style="width:160px;">Created</th>
                    <th style="width:220px; text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($groups as $i => $g): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td>
                            <form method="POST" style="display:flex; align-items:center; gap:10px;">
                                <input type="hidden" name="action" value="rename">
                                <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                <input type="text" name="name" value="<?= htmlspecialchars($g['name']) ?>"
                                       style="padding:8px 12px; border:1px solid var(--border-color); border-radius:9px; font-size:14px; font-family:inherit; flex:1; min-width:0;">
                                <button type="submit" class="ge-btn ge-btn-edit" title="Save changes">
                                    <i class="fa-solid fa-check"></i>
                                </button>
                            </form>
                        </td>
                        <td><span class="ge-badge"><?= (int)$g['member_count'] ?></span></td>
                        <td><?= date('M j, Y', strtotime($g['created_at'] ?? 'now')) ?></td>
                        <td>
                            <div class="ge-actions">
                                <form method="POST" onsubmit="return confirm('Delete &quot;<?= htmlspecialchars(addslashes($g['name'])) ?>&quot;?\n\nMembers and leaders will be unassigned. Points history stays but is detached from this group.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                    <button type="submit" class="ge-btn ge-btn-danger">
                                        <i class="fa-solid fa-trash"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
