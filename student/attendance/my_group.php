<?php
require_once __DIR__ . '/../../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/_leader_guard.php';

$current_page = 'my_group';
$page_title   = 'My Group Performance';

// Group stats
$stmt = $pdo->prepare("
    SELECT COALESCE(total_points,0) AS total_points,
           COALESCE(week_points,0)  AS week_points,
           COALESCE(month_points,0) AS month_points
    FROM att_group_points_summary
    WHERE group_id = ?
");
$stmt->execute([$LEADER_GROUP_ID]);
$stats = $stmt->fetch() ?: ['total_points'=>0,'week_points'=>0,'month_points'=>0];

// Members with individual points
$stmt = $pdo->prepare("
    SELECT s.id, s.first_name, s.last_name,
           COALESCE(sps.total_points,0) AS total_points
    FROM att_students s
    LEFT JOIN att_student_points_summary sps ON sps.student_id = s.id
    WHERE s.group_id = ?
    ORDER BY sps.total_points DESC, s.first_name
");
$stmt->execute([$LEADER_GROUP_ID]);
$members = $stmt->fetchAll();

// Recent attendance for this group (last 14 days)
$stmt = $pdo->prepare("
    SELECT a.status, a.marked_at, se.session_date, se.description
    FROM att_attendance_records a
    JOIN att_students s ON a.student_id = s.id
    LEFT JOIN att_sessions se ON se.id = a.session_id
    WHERE s.group_id = ?
      AND a.marked_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
    ORDER BY a.marked_at DESC
    LIMIT 30
");
$stmt->execute([$LEADER_GROUP_ID]);
$recent = $stmt->fetchAll();

include __DIR__ . '/_leader_head.php';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1><?= htmlspecialchars($LEADER_GROUP_NAME) ?></h1>
        <p>Group performance overview</p>
    </div>
</div>

<style>
.stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:20px; margin-bottom:26px; }
.stat-box  { background:var(--bg-white); border-radius:16px; padding:22px; box-shadow:var(--shadow-card); }
.stat-box .label { font-size:12px; color:var(--text-muted); font-weight:600; text-transform:uppercase; letter-spacing:.5px; }
.stat-box .value { font-size:32px; font-weight:800; color:var(--purple-main); margin-top:6px; line-height:1; }
.card { background:var(--bg-white); border-radius:16px; padding:24px; box-shadow:var(--shadow-card); margin-bottom:22px; }
.card h2 { font-size:18px; font-weight:700; color:var(--text-primary); margin-bottom:16px; display:flex; align-items:center; gap:10px; }
.card h2 i { color:var(--purple-main); }
table { width:100%; border-collapse:collapse; }
th { text-align:left; padding:11px 12px; background:var(--purple-pale); color:var(--purple-dark); font-weight:700; font-size:12px; text-transform:uppercase; letter-spacing:.5px; }
td { padding:12px; border-bottom:1px solid var(--border-color); font-size:14px; color:var(--text-primary); }
tr:last-child td { border-bottom:none; }
tr:hover td { background:var(--purple-pale); }
.pill { display:inline-block; padding:3px 11px; border-radius:14px; font-size:11px; font-weight:700; }
.pill.present { background:#00b894; color:#fff; }
.pill.late    { background:#fdcb6e; color:#333; }
.pill.absent  { background:#e94560; color:#fff; }
.pill.excused { background:#6c5ce7; color:#fff; }
.empty { text-align:center; padding:40px 20px; color:var(--text-muted); }
</style>

<div class="stat-grid">
    <div class="stat-box"><div class="label">Total Points</div><div class="value"><?= number_format((int)$stats['total_points']) ?></div></div>
    <div class="stat-box"><div class="label">This Week</div><div class="value"><?= number_format((int)$stats['week_points']) ?></div></div>
    <div class="stat-box"><div class="label">This Month</div><div class="value"><?= number_format((int)$stats['month_points']) ?></div></div>
</div>

<div class="card">
    <h2><i class="fa-solid fa-users"></i> Group Members</h2>
    <?php if (empty($members)): ?>
        <div class="empty"><i class="fa-regular fa-user" style="font-size:32px;display:block;margin-bottom:10px;"></i>No members yet.</div>
    <?php else: ?>
        <table>
            <thead><tr><th style="width:60px;">#</th><th>Name</th><th style="text-align:right;">Points</th></tr></thead>
            <tbody>
            <?php foreach ($members as $i => $m):
                $pts = (int)$m['total_points'];
                $color = $pts >= 0 ? '#10b981' : '#ef4444';
            ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><strong><?= htmlspecialchars($m['first_name'].' '.$m['last_name']) ?></strong></td>
                    <td style="text-align:right;font-weight:700;color:<?= $color ?>">
                        <?= $pts >= 0 ? '+' : '' ?><?= $pts ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="card">
    <h2><i class="fa-solid fa-clock-rotate-left"></i> Recent Attendance (last 14 days)</h2>
    <?php if (empty($recent)): ?>
        <div class="empty"><i class="fa-regular fa-calendar" style="font-size:32px;display:block;margin-bottom:10px;"></i>No attendance records yet.</div>
    <?php else: ?>
        <table>
            <thead><tr><th>Date</th><th>Session</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r):
                $cls = strtolower($r['status']);
            ?>
                <tr>
                    <td><?= htmlspecialchars($r['session_date'] ?? date('Y-m-d', strtotime($r['marked_at']))) ?></td>
                    <td><?= htmlspecialchars($r['description'] ?? 'Session') ?></td>
                    <td><span class="pill <?= $cls ?>"><?= strtoupper($cls) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/_leader_foot.php'; ?>
