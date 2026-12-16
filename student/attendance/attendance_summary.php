<?php
require_once __DIR__ . '/../../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/_leader_guard.php';

$current_page = 'attendance_summary';
$page_title   = 'Attendance Summary';

// Same shape as the admin summary, but scoped to this leader's group.

// Overall stats for this group
$stmt = $pdo->prepare("
    SELECT
        COUNT(DISTINCT a.session_id) AS total_sessions,
        COUNT(*)                     AS total_records,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN a.status = 'late'    THEN 1 ELSE 0 END) AS late_count,
        SUM(CASE WHEN a.status = 'absent'  THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) AS excused_count
    FROM att_attendance_records a
    JOIN att_students s ON s.id = a.student_id
    WHERE s.group_id = ?
");
$stmt->execute([$LEADER_GROUP_ID]);
$stats = $stmt->fetch() ?: [];

$total = (int)($stats['total_records'] ?? 0);
$present_pct = $total > 0 ? round(((int)$stats['present_count'] / $total) * 100) : 0;
$late_pct    = $total > 0 ? round(((int)$stats['late_count']    / $total) * 100) : 0;
$absent_pct  = $total > 0 ? round(((int)$stats['absent_count']  / $total) * 100) : 0;
$excused_pct = $total > 0 ? round(((int)$stats['excused_count'] / $total) * 100) : 0;

// Per-session breakdown for this group
$stmt = $pdo->prepare("
    SELECT
        se.id AS session_id,
        se.session_date,
        se.session_time,
        se.description,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN a.status = 'late'    THEN 1 ELSE 0 END) AS late_count,
        SUM(CASE WHEN a.status = 'absent'  THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) AS excused_count,
        COUNT(a.id) AS marked_count
    FROM att_sessions se
    LEFT JOIN att_attendance_records a ON a.session_id = se.id
    LEFT JOIN att_students s ON s.id = a.student_id AND s.group_id = ?
    GROUP BY se.id
    HAVING marked_count > 0
    ORDER BY se.session_date DESC, se.session_time DESC
    LIMIT 25
");
$stmt->execute([$LEADER_GROUP_ID]);
$sessions = $stmt->fetchAll();

include __DIR__ . '/_leader_head.php';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Attendance Summary</h1>
        <p><strong><?= htmlspecialchars($LEADER_GROUP_NAME) ?></strong> &middot; recent sessions</p>
    </div>
</div>

<style>
.stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:20px; margin-bottom:26px; }
.stat-box  { background:var(--bg-white); border-radius:16px; padding:22px; box-shadow:var(--shadow-card); }
.stat-box .label { font-size:12px; color:var(--text-muted); font-weight:600; text-transform:uppercase; letter-spacing:.5px; }
.stat-box .value { font-size:32px; font-weight:800; margin-top:6px; line-height:1; }
.stat-box.green .value  { color:#10b981; }
.stat-box.yellow .value { color:#d97706; }
.stat-box.red .value    { color:#ef4444; }
.stat-box.blue .value   { color:#7b3fe4; }

.card { background:var(--bg-white); border-radius:16px; padding:24px; box-shadow:var(--shadow-card); margin-bottom:22px; }
.card h2 { font-size:18px; font-weight:700; color:var(--text-primary); margin-bottom:16px; display:flex; align-items:center; gap:10px; }
.card h2 i { color:var(--purple-main); }
table { width:100%; border-collapse:collapse; }
th { text-align:left; padding:11px 12px; background:var(--purple-pale); color:var(--purple-dark); font-weight:700; font-size:12px; text-transform:uppercase; letter-spacing:.5px; }
td { padding:12px; border-bottom:1px solid var(--border-color); font-size:14px; color:var(--text-primary); }
tr:last-child td { border-bottom:none; }
tr:hover td { background:var(--purple-pale); }
.pill { display:inline-block; padding:3px 11px; border-radius:14px; font-size:11px; font-weight:700; margin-right:4px; }
.pill.present { background:#00b894; color:#fff; }
.pill.late    { background:#fdcb6e; color:#333; }
.pill.absent  { background:#e94560; color:#fff; }
.pill.excused { background:#6c5ce7; color:#fff; }
.empty { text-align:center; padding:44px 20px; color:var(--text-muted); }
</style>

<div class="stat-grid">
    <div class="stat-box blue">
        <div class="label">Sessions</div>
        <div class="value"><?= (int)($stats['total_sessions'] ?? 0) ?></div>
    </div>
    <div class="stat-box green">
        <div class="label">Present</div>
        <div class="value"><?= $present_pct ?>%</div>
    </div>
    <div class="stat-box yellow">
        <div class="label">Late</div>
        <div class="value"><?= $late_pct ?>%</div>
    </div>
    <div class="stat-box red">
        <div class="label">Absent</div>
        <div class="value"><?= $absent_pct ?>%</div>
    </div>
</div>

<div class="card">
    <h2><i class="fa-solid fa-list-check"></i> Recent Sessions</h2>
    <?php if (empty($sessions)): ?>
        <div class="empty"><i class="fa-regular fa-calendar" style="font-size:32px;display:block;margin-bottom:10px;"></i>No attendance recorded for your group yet.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Session</th>
                    <th style="text-align:right;">Breakdown</th>
                    <th style="text-align:right;">Total marked</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($sessions as $s): ?>
                <tr>
                    <td><?= htmlspecialchars($s['session_date']) ?><br><span style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars(substr((string)$s['session_time'],0,5)) ?></span></td>
                    <td><?= htmlspecialchars($s['description'] ?? 'Session') ?></td>
                    <td style="text-align:right;white-space:nowrap;">
                        <?php if ((int)$s['present_count'] > 0): ?><span class="pill present">P: <?= (int)$s['present_count'] ?></span><?php endif; ?>
                        <?php if ((int)$s['late_count'] > 0):    ?><span class="pill late">L: <?= (int)$s['late_count'] ?></span><?php endif; ?>
                        <?php if ((int)$s['absent_count'] > 0):  ?><span class="pill absent">A: <?= (int)$s['absent_count'] ?></span><?php endif; ?>
                        <?php if ((int)$s['excused_count'] > 0): ?><span class="pill excused">E: <?= (int)$s['excused_count'] ?></span><?php endif; ?>
                    </td>
                    <td style="text-align:right;font-weight:700;"><?= (int)$s['marked_count'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/_leader_foot.php'; ?>
