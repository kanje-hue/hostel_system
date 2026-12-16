<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

// ─── Role & leader detection ───
if (!isset($_SESSION['role'])) { $_SESSION['role'] = 'guest'; }
$__role_now = $_SESSION['role'];
$__is_student = ($__role_now === 'student');

// If a student leader opens this page, force their group.
$__leader_forced_group_id = null;
if ($__is_student && isset($pdo) && !empty($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT gl.group_id
            FROM att_students s
            JOIN att_group_leaders gl ON gl.student_id = s.id
            WHERE s.hostel_user_id = ?
            LIMIT 1
        ");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $__leader_forced_group_id = (int)$row['group_id'];
        }
    } catch (Exception $e) { /* ignore */ }
}

// For leaders: override the group_id from the query string and force the period.
if ($__leader_forced_group_id !== null) {
    $_GET['group_id'] = $__leader_forced_group_id;
    $_GET['period']   = 'overall';
}


$group_id = $_GET['group_id'] ?? 0;
$period = $_GET['period'] ?? 'week'; // week, month, overall

if ($group_id) {
    $group = $conn->query("SELECT id, name FROM groups WHERE id = $group_id")->fetch_assoc();
    
    // Get group members with their points
    $members = $conn->query("
        SELECT s.id, s.first_name, s.last_name,
               COALESCE(sps.total_points, 0) as total_points,
               COALESCE(sps.week_points, 0) as week_points,
               COALESCE(sps.month_points, 0) as month_points,
               (SELECT COALESCE(SUM(points), 0) FROM point_transactions WHERE student_id = s.id AND points > 0) as bonus_points,
               (SELECT COALESCE(SUM(points), 0) FROM point_transactions WHERE student_id = s.id AND points < 0) as minus_points,
               (SELECT COUNT(*) FROM point_transactions WHERE student_id = s.id AND awarded_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as activity_count
        FROM students s
        LEFT JOIN student_points_summary sps ON s.id = sps.student_id
        WHERE s.group_id = $group_id
        ORDER BY sps.total_points DESC
    ");
    
    // Group stats
    // Group card stats — one source of truth
    $group_stats = $conn->query("
        SELECT 
            COALESCE((SELECT total_points FROM att_group_points_summary WHERE group_id = $group_id), 0) as total,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE group_id = $group_id AND points > 0), 0) as bonus,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE group_id = $group_id AND points < 0), 0) as minus,
            COUNT(DISTINCT s.id) as active_members
        FROM att_students s
        WHERE s.group_id = $group_id
    ")->fetch_assoc();
}
?>
<div class="gp-wrap">
    <?php if ($group_id && $group): ?>
    <?php if (!$__is_student): ?>
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <a href="?page=group_performance&group_id=<?php echo $group_id; ?>&period=week" class="btn-back" style="padding:8px 20px; font-size:16px; background:<?php echo $period == 'week' ? '#2A9D8F' : '#E5E7EB'; ?>; color:<?php echo $period == 'week' ? 'white' : '#333'; ?>;">Week</a>
            <a href="?page=group_performance&group_id=<?php echo $group_id; ?>&period=month" class="btn-back" style="padding:8px 20px; font-size:16px; background:<?php echo $period == 'month' ? '#2A9D8F' : '#E5E7EB'; ?>; color:<?php echo $period == 'month' ? 'white' : '#333'; ?>;">Month</a>
            <a href="?page=group_performance&group_id=<?php echo $group_id; ?>&period=overall" class="btn-back" style="padding:8px 20px; font-size:16px; background:<?php echo $period == 'overall' ? '#2A9D8F' : '#E5E7EB'; ?>; color:<?php echo $period == 'overall' ? 'white' : '#333'; ?>;">Overall</a>
        </div>
        <?php endif; ?>

    <!-- Group Stats -->
    <div class="gp-stats">
        <div class="stat-card"><div class="stat-value"><?php echo ($group_stats["total"] > 0 ? "+" : "") . number_format($group_stats["total"]); ?></div><div class="stat-label">Total Points</div></div>
        <div class="stat-card"><div class="stat-value" style="color:#10B981;">+<?php echo number_format($group_stats['bonus'] ?? 0); ?></div><div class="stat-label">Bonus Points</div></div>
        <div class="stat-card"><div class="stat-value" style="color:#EF4444;"><?php echo number_format($group_stats['minus'] ?? 0); ?></div><div class="stat-label">Minus Points</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo number_format($group_stats['active_members'] ?? 0); ?></div><div class="stat-label">Active Members</div></div>
    </div>

    <!-- Group-level auto-awarded transactions (bonus / minus from closed sessions) -->
    <?php
    $group_level = $conn->query("
        SELECT pt.points, pt.reason, pt.awarded_at, pc.name AS category_name
        FROM point_transactions pt
        LEFT JOIN point_categories pc ON pc.id = pt.category_id
        WHERE pt.group_id = $group_id AND pt.student_id IS NULL
        ORDER BY pt.awarded_at DESC
        LIMIT 15
    ");
    $gl_rows = [];
    while ($row = $group_level->fetch_assoc()) { $gl_rows[] = $row; }
    ?>
    <?php if (!empty($gl_rows)): ?>
    <div class="card" style="background:#fff; border-radius:16px; padding:20px; margin-bottom:24px;">
        <h3 style="font-size:16px;font-weight:700;color:#1B2A4A;margin:0 0 14px;">
            <i class="fas fa-star" style="color:#2A9D8F"></i> Group-Level Points from Closed Sessions
        </h3>
        <table style="width:100%;border-collapse:collapse;">
            <thead><tr style="border-bottom:2px solid #E5E7EB;">
                <th style="padding:10px;text-align:left;">Date</th>
                <th style="padding:10px;text-align:left;">Category</th>
                <th style="padding:10px;text-align:center;">Points</th>
                <th style="padding:10px;text-align:left;">Reason</th>
            </tr></thead>
            <tbody>
            <?php foreach ($gl_rows as $r): $is_bonus = $r['points'] > 0; ?>
                <tr style="border-bottom:1px solid #F8F9FA;">
                    <td style="padding:10px;font-size:13px;"><?php echo date('M d, H:i', strtotime($r['awarded_at'])); ?></td>
                    <td style="padding:10px;font-size:13px;"><?php echo htmlspecialchars($r['category_name'] ?? 'Auto'); ?></td>
                    <td style="padding:10px;text-align:center;font-weight:700;color:<?php echo $is_bonus ? '#10B981' : '#EF4444'; ?>">
                        <?php echo $is_bonus ? '+' : ''; ?><?php echo (int)$r['points']; ?>
                    </td>
                    <td style="padding:10px;font-size:13px;color:#6B7280;"><?php echo htmlspecialchars($r['reason'] ?? ''); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Member Performance Table -->
    <div class="gp-tablecard">
        <table>
            <thead>
                <tr>
                    <th>Rank</th>
                    <th>Student Name</th>
                    <th>Total Points</th>
                    <th>Bonus</th>
                    <th>Minus</th>
                    <th>Activity</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $rank = 1;
                while($m = $members->fetch_assoc()): 
                    $points = $period == 'week' ? $m['week_points'] : ($period == 'month' ? $m['month_points'] : $m['total_points']);
                    $status = 'Active';
                    $statusColor = '#10B981';
                    if ($m['activity_count'] == 0) {
                        $status = 'Inactive';
                        $statusColor = '#EF4444';
                    } elseif ($points < 0) {
                        $status = 'Needs Improvement';
                        $statusColor = '#F4A261';
                    } elseif ($points > 10) {
                        $status = 'Top Performer';
                        $statusColor = '#2A9D8F';
                    }
                ?>
                <tr>
                    <td><span class="rank-badge rank-<?php echo $rank <= 3 ? $rank : 'other'; ?>"><?php echo $rank++; ?></span></td>
                    <td><strong><?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?></strong></td>
                    <td class="points-positive"><?php echo number_format($points); ?></td>
                    <td style="color:#10B981;">+<?php echo number_format($m['bonus_points']); ?></td>
                    <td style="color:#EF4444;"><?php echo number_format($m['minus_points']); ?></td>
                    <td><?php echo $m['activity_count']; ?> actions</td>
                    <td><span style="background:<?php echo $statusColor; ?>20; color:<?php echo $statusColor; ?>; padding:4px 14px; border-radius:20px; font-weight:600; font-size:14px;"><?php echo $status; ?></span></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <?php else: ?>
    <?php if ($__is_student): ?>
        <div class="card" style="padding:40px; text-align:center; color:#6B7280;">
            <i class="fas fa-info-circle" style="font-size:32px; display:block; margin-bottom:12px;"></i>
            You are not assigned as a leader in any group yet.
        </div>
    <?php else: ?>
    <!-- Group Selector -->
    <h2 class="gp-section-title"><i class="fas fa-users"></i> Select a Group</h2>
    <div class="gp-grid">
        <?php 
        $groups = $conn->query("SELECT id, name FROM groups");
        while($g = $groups->fetch_assoc()): 
        ?>
        <a href="?page=group_performance&group_id=<?php echo $g['id']; ?>" class="gp-card">
            <i class="fas fa-users gp-icon"></i>
            <h3 class="gp-card-title"><?php echo htmlspecialchars($g['name']); ?></h3>
            <p class="gp-card-hint">Click to view performance</p>
        </a>
        <?php endwhile; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>




<style>
/* ─── Group Performance — matches the Attendance Performance Summary style ─── */
.gp-wrap {
    max-width: none !important;
    width: 100% !important;
    margin: 0 !important;
}

/* top row of 4 stat cards — fills the page horizontally */
.gp-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 26px;
    width: 100%;
}
@media (max-width: 900px) { .gp-stats { grid-template-columns: repeat(2, 1fr); } }

.gp-stats .stat-card {
    background: var(--bg-white);
    border-radius: 14px;
    padding: 26px 20px;
    text-align: center;
    box-shadow: var(--shadow-card);
}
.gp-stats .stat-value {
    font-family: 'Poppins', sans-serif;
    font-size: 34px;
    font-weight: 800;
    color: var(--purple-main);
    line-height: 1;
}
.gp-stats .stat-label {
    font-size: 11px;
    color: var(--text-muted);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-top: 10px;
}

/* wrapper for the group-level table and the members table — full width */
.gp-tablecard {
    background: var(--bg-white);
    border-radius: 16px;
    padding: 24px;
    box-shadow: var(--shadow-card);
    margin-bottom: 22px;
    width: 100%;
    overflow-x: auto;
}
.gp-tablecard table {
    width: 100%;
    border-collapse: collapse;
}
.gp-tablecard th {
    text-align: left;
    padding: 12px 14px;
    background: var(--purple-pale);
    color: var(--purple-dark);
    font-family: 'Poppins', sans-serif;
    font-weight: 700;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .5px;
}
.gp-tablecard td {
    padding: 14px;
    border-bottom: 1px solid var(--border-color);
    font-size: 15px;
    color: var(--text-primary);
}
.gp-tablecard tr:last-child td { border-bottom: none; }
.gp-tablecard tr:hover td { background: var(--purple-pale); }
.gp-tablecard h3 {
    font-family: 'Poppins', sans-serif;
    font-size: 18px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0 0 16px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.gp-tablecard h3 i { color: var(--purple-main); }

/* group selector grid — 2 per row filling the page */
.gp-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 22px;
    margin-bottom: 24px;
    width: 100%;
}
@media (max-width: 780px) { .gp-grid { grid-template-columns: 1fr; } }

.gp-card {
    background: var(--bg-white);
    border-radius: 18px;
    padding: 30px 26px;
    box-shadow: var(--shadow-card);
    text-decoration: none;
    color: inherit;
    text-align: center;
    transition: transform .15s, box-shadow .15s;
    border: 1px solid transparent;
}
.gp-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-hover);
    border-color: var(--purple-soft);
}
.gp-icon {
    font-size: 46px;
    color: var(--purple-main);
    display: block;
    margin-bottom: 16px;
}
.gp-card-title {
    font-family: 'Poppins', sans-serif;
    font-size: 20px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0;
}
.gp-card-hint {
    color: var(--text-muted);
    font-size: 14px;
    margin-top: 8px;
}
.gp-section-title {
    font-family: 'Poppins', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0 0 22px;
    display: flex;
    align-items: center;
    gap: 12px;
}
.gp-section-title i { color: var(--purple-main); }

/* period buttons */
.gp-period {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 22px;
    justify-content: flex-end;
}
.gp-period a {
    padding: 10px 22px;
    font-size: 14px;
    font-weight: 700;
    border-radius: 10px;
    text-decoration: none;
    background: var(--bg-white);
    color: var(--text-secondary);
    border: 1px solid var(--border-color);
    transition: all .15s;
}
.gp-period a:hover { border-color: var(--purple-main); color: var(--purple-main); }
.gp-period a.active { background: var(--grad-dark); color: #fff; border-color: transparent; }
</style>

</div>