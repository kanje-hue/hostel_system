<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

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

$view_id = (int)($_GET['group_id'] ?? 0);

// ── Level 1: list all groups with a quick snapshot ──
if ($view_id === 0) {
    $groups = $pdo->query("
        SELECT
            g.id, g.name, g.created_at,
            (SELECT COUNT(*) FROM att_students s WHERE s.group_id = g.id) AS member_count,
            COALESCE((SELECT total_points FROM att_group_points_summary WHERE group_id = g.id), 0) AS total_points,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE group_id = g.id AND points > 0), 0) AS bonus_total,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE group_id = g.id AND points < 0), 0) AS minus_total,
            (SELECT COUNT(*) FROM att_sessions) AS total_sessions,
            COALESCE((
                SELECT COUNT(*)
                FROM att_attendance_records a
                JOIN att_students s2 ON s2.id = a.student_id
                WHERE s2.group_id = g.id
            ), 0) AS total_marks,
            COALESCE((
                SELECT COUNT(*)
                FROM att_attendance_records a
                JOIN att_students s2 ON s2.id = a.student_id
                WHERE s2.group_id = g.id AND a.status IN ('present','late')
            ), 0) AS present_marks
        FROM att_groups g
        ORDER BY g.name
    ")->fetchAll();
?>
<div class="page-header">
    <div>
        <h1>Groups &amp; Members</h1>
        <p>Click any group to see all members and their participation record.</p>
    </div>
</div>

<style>
.vg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; }
.vg-card {
    background: var(--bg-white); border-radius: 18px; padding: 22px;
    box-shadow: var(--shadow-card); text-decoration: none; color: inherit;
    display: block; transition: transform .15s, box-shadow .15s;
    border: 1px solid transparent;
}
.vg-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: var(--purple-soft); }
.vg-card-head { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; }
.vg-card h2 { font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0 0 4px; }
.vg-card .members { font-size: 13px; color: var(--text-muted); }
.vg-badge {
    display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 700;
    background: var(--purple-pale); color: var(--purple-dark);
}
.vg-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; }
.vg-stat { text-align: center; padding: 10px 6px; background: var(--bg-page); border-radius: 10px; }
.vg-stat .n { font-size: 18px; font-weight: 800; }
.vg-stat .l { font-size: 10px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .5px; margin-top: 2px; }
.vg-stat.points .n { color: var(--purple-main); }
.vg-stat.bonus  .n { color: #10b981; }
.vg-stat.minus  .n { color: #ef4444; }

.vg-att-bar { margin-top: 14px; }
.vg-att-bar .bar { background: #e8e4f0; border-radius: 6px; height: 8px; overflow: hidden; }
.vg-att-bar .fill { background: linear-gradient(90deg,#7b3fe4,#b57bee); height: 100%; }
.vg-att-bar .meta { display: flex; justify-content: space-between; font-size: 12px; color: var(--text-muted); margin-top: 6px; }
</style>

<div class="vg-grid">
    <?php foreach ($groups as $g):
        $att_pct = $g['total_marks'] > 0 ? round(($g['present_marks'] / $g['total_marks']) * 100) : 0;
        $net = (int)$g['total_points'];
    ?>
    <a class="vg-card" href="?page=groups_management&group_id=<?= (int)$g['id'] ?>">
        <div class="vg-card-head">
            <div>
                <h2><i class="fa-solid fa-users" style="color:var(--purple-main)"></i> <?= htmlspecialchars($g['name']) ?></h2>
                <div class="members"><?= (int)$g['member_count'] ?> members</div>
            </div>
            <span class="vg-badge"><?= $net >= 0 ? '+' : '' ?><?= $net ?> pts</span>
        </div>

        <div class="vg-stats">
            <div class="vg-stat points"><div class="n"><?= (int)$g['member_count'] ?></div><div class="l">Members</div></div>
            <div class="vg-stat bonus"><div class="n">+<?= (int)$g['bonus_total'] ?></div><div class="l">Bonus</div></div>
            <div class="vg-stat minus"><div class="n"><?= (int)$g['minus_total'] ?></div><div class="l">Minus</div></div>
        </div>

        <div class="vg-att-bar">
            <div class="bar"><div class="fill" style="width: <?= $att_pct ?>%"></div></div>
            <div class="meta">
                <span>Attendance: <?= $att_pct ?>%</span>
                <span><?= (int)$g['present_marks'] ?> / <?= (int)$g['total_marks'] ?> marks</span>
            </div>
        </div>
    </a>
    <?php endforeach; ?>
</div>

<?php if (empty($groups)): ?>
    <div class="vg-card" style="text-align:center; padding:60px 20px; color:var(--text-muted);">
        <i class="fa-regular fa-folder-open" style="font-size:42px; display:block; margin-bottom:14px; color:var(--border-color);"></i>
        No groups yet. Create one in Create / Edit Groups.
    </div>
<?php endif; ?>

<?php
// ──────────────────────────────────────────────
// Level 2: single group view with all members
// ──────────────────────────────────────────────
} else {

    $stmt = $pdo->prepare("SELECT id, name FROM att_groups WHERE id = ?");
    $stmt->execute([$view_id]);
    $group = $stmt->fetch();

    if (!$group) {
        echo '<div class="page-header"><div><h1>Group not found</h1></div></div>';
        echo '<a href="?page=groups_management" class="vg-back">← Back to groups</a>';
        return;
    }

    // Total sessions counted
    $total_sessions = (int)$pdo->query("SELECT COUNT(*) FROM att_sessions")->fetchColumn();

    // Members + their full stats
    $stmt = $pdo->prepare("
        SELECT
            s.id, s.first_name, s.last_name,
            COALESCE(sps.total_points, 0) AS personal_points,
            COALESCE((SELECT COUNT(*) FROM att_attendance_records a WHERE a.student_id = s.id), 0) AS total_marks,
            COALESCE((SELECT COUNT(*) FROM att_attendance_records a WHERE a.student_id = s.id AND a.status = 'present'), 0) AS present_count,
            COALESCE((SELECT COUNT(*) FROM att_attendance_records a WHERE a.student_id = s.id AND a.status = 'late'), 0) AS late_count,
            COALESCE((SELECT COUNT(*) FROM att_attendance_records a WHERE a.student_id = s.id AND a.status = 'absent'), 0) AS absent_count,
            COALESCE((SELECT COUNT(*) FROM att_attendance_records a WHERE a.student_id = s.id AND a.status = 'excused'), 0) AS excused_count,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE student_id = s.id AND points > 0), 0) AS bonus_points,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE student_id = s.id AND points < 0), 0) AS minus_points,
            (SELECT COUNT(*) FROM att_point_transactions WHERE student_id = s.id) AS transaction_count,
            (SELECT MAX(awarded_at) FROM att_point_transactions WHERE student_id = s.id) AS last_activity
        FROM att_students s
        LEFT JOIN att_student_points_summary sps ON sps.student_id = s.id
        WHERE s.group_id = ?
        ORDER BY s.first_name, s.last_name
    ");
    $stmt->execute([$view_id]);
    $members = $stmt->fetchAll();
?>
<style>
.vg-back { display: inline-flex; align-items: center; gap: 8px; padding: 9px 16px; margin-bottom: 18px; background: var(--bg-white); color: var(--text-secondary); border-radius: 10px; text-decoration: none; font-size: 13px; font-weight: 500; box-shadow: var(--shadow-card); }
.vg-back:hover { color: var(--purple-main); }
.vg-detail-card { background: var(--bg-white); border-radius: 18px; padding: 24px; box-shadow: var(--shadow-card); margin-bottom: 20px; }
.vg-table { width: 100%; border-collapse: collapse; }
.vg-table th {
    text-align: left; padding: 11px 12px; background: var(--purple-pale); color: var(--purple-dark);
    font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; white-space: nowrap;
}
.vg-table td { padding: 12px; border-bottom: 1px solid var(--border-color); font-size: 14px; color: var(--text-primary); vertical-align: middle; }
.vg-table tr:last-child td { border-bottom: none; }
.vg-table tr:hover td { background: var(--purple-pale); }
.vg-pill { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; margin-right: 4px; }
.vg-pill.green  { background: rgba(16,185,129,.15); color: #059669; }
.vg-pill.yellow { background: rgba(217,119,6,.15);  color: #b45309; }
.vg-pill.red    { background: rgba(239,68,68,.15);  color: #dc2626; }
.vg-pill.purple { background: rgba(123,63,228,.15); color: #6d28d9; }
.vg-pill.gray   { background: rgba(107,114,128,.15);color: #4b5563; }
.vg-pts-pos { color: #10b981; font-weight: 700; }
.vg-pts-neg { color: #ef4444; font-weight: 700; }
.vg-group-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 22px; }
.vg-group-head h1 { font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0; }
.vg-group-head .meta { font-size: 13px; color: var(--text-muted); }
.vg-summary-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 22px; }
.vg-summary-box { background: var(--bg-white); border-radius: 14px; padding: 16px; box-shadow: var(--shadow-card); text-align: center; }
.vg-summary-box .v { font-size: 26px; font-weight: 800; color: var(--purple-main); line-height: 1; }
.vg-summary-box .l { font-size: 11px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .5px; margin-top: 6px; }
.vg-empty { text-align: center; padding: 60px 20px; color: var(--text-muted); }
.vg-empty i { font-size: 42px; display: block; margin-bottom: 12px; color: var(--border-color); }
</style>

<div class="vg-group-head">
    <div>
        <h1><i class="fa-solid fa-users" style="color:var(--purple-main)"></i> <?= htmlspecialchars($group['name']) ?></h1>
        <div class="meta"><?= count($members) ?> members &middot; <?= $total_sessions ?> sessions recorded</div>
    </div>
    <a href="?page=groups_management" class="vg-back"><i class="fa-solid fa-arrow-left"></i> All groups</a>
</div>

<div class="vg-summary-row">
    <div class="vg-summary-box"><div class="v"><?= count($members) ?></div><div class="l">Total Members</div></div>
    <div class="vg-summary-box"><div class="v" style="color:#10b981">+<?= array_sum(array_column($members, 'bonus_points')) ?></div><div class="l">Group Bonus Pool</div></div>
    <div class="vg-summary-box"><div class="v" style="color:#ef4444"><?= array_sum(array_column($members, 'minus_points')) ?></div><div class="l">Group Minus Pool</div></div>
    <div class="vg-summary-box"><div class="v"><?= $total_sessions ?></div><div class="l">Total Sessions</div></div>
</div>

<div class="vg-detail-card">
    <?php if (empty($members)): ?>
        <div class="vg-empty">
            <i class="fa-regular fa-user"></i>
            No members assigned to this group yet.
        </div>
    <?php else: ?>
        <div style="overflow-x:auto">
        <table class="vg-table">
            <thead>
                <tr>
                    <th style="width:40px;">#</th>
                    <th>Student</th>
                    <th>Attendance</th>
                    <th>Present / Late / Absent / Excused</th>
                    <th style="text-align:right;">Bonus</th>
                    <th style="text-align:right;">Minus</th>
                    <th style="text-align:right;">Personal Pts</th>
                    <th style="text-align:right;">Last Activity</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $i => $m):
                    $total = max(1, (int)$m['total_marks']);
                    $att_pct = round(((int)$m['present_count'] + (int)$m['late_count']) / $total * 100);
                ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name']) ?></strong></td>
                        <td>
                            <span class="vg-pill <?= $att_pct >= 80 ? 'green' : ($att_pct >= 50 ? 'yellow' : 'red') ?>">
                                <?= $att_pct ?>% (<?= (int)$m['present_count'] + (int)$m['late_count'] ?>/<?= (int)$m['total_marks'] ?>)
                            </span>
                        </td>
                        <td style="white-space:nowrap;">
                            <span class="vg-pill green">P: <?= (int)$m['present_count'] ?></span>
                            <span class="vg-pill yellow">L: <?= (int)$m['late_count'] ?></span>
                            <span class="vg-pill red">A: <?= (int)$m['absent_count'] ?></span>
                            <span class="vg-pill purple">E: <?= (int)$m['excused_count'] ?></span>
                        </td>
                        <td style="text-align:right;" class="vg-pts-pos">
                            <?= (int)$m['bonus_points'] > 0 ? '+' . (int)$m['bonus_points'] : '—' ?>
                        </td>
                        <td style="text-align:right;" class="vg-pts-neg">
                            <?= (int)$m['minus_points'] < 0 ? (int)$m['minus_points'] : '—' ?>
                        </td>
                        <td style="text-align:right;"><strong><?= (int)$m['personal_points'] ?></strong></td>
                        <td style="text-align:right; color: var(--text-muted); font-size: 13px;">
                            <?= $m['last_activity'] ? date('M j, H:i', strtotime($m['last_activity'])) : '—' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
<?php } ?>
