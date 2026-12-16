<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

// Get attendance performance data
$stats = $conn->query("
    SELECT 
        COUNT(DISTINCT session_id) as total_sessions,
        SUM(CASE WHEN performance_type = 'bonus' THEN 1 ELSE 0 END) as total_bonuses,
        SUM(CASE WHEN performance_type = 'minus' THEN 1 ELSE 0 END) as total_minuses,
        SUM(CASE WHEN performance_type = 'late_penalty' THEN 1 ELSE 0 END) as total_late_penalties,
        COALESCE(SUM(CASE WHEN performance_type = 'bonus' THEN points_awarded ELSE 0 END), 0) as total_bonus_points,
        COALESCE(SUM(CASE WHEN performance_type = 'minus' THEN points_awarded ELSE 0 END), 0) as total_minus_points,
        COALESCE(SUM(CASE WHEN performance_type = 'late_penalty' THEN points_awarded ELSE 0 END), 0) as total_late_points
    FROM attendance_performance_summary
")->fetch_assoc();

// Get group performance
$group_performance = $conn->query("
        SELECT 
            g.id, 
            g.name,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE group_id = g.id AND points > 0), 0) as total_bonus,
            COALESCE((SELECT SUM(points) FROM att_point_transactions WHERE group_id = g.id AND points < 0), 0) as total_minus,
            COALESCE((SELECT total_points FROM att_group_points_summary WHERE group_id = g.id), 0) as net_points
        FROM att_groups g
        ORDER BY net_points DESC
    ");

// Get detailed records
$details = $conn->query("
    SELECT aps.*, g.name as group_name, s.session_date, s.session_time
    FROM attendance_performance_summary aps
    JOIN groups g ON aps.group_id = g.id
    JOIN sessions s ON aps.session_id = s.id
    ORDER BY aps.created_at DESC
    LIMIT 20
");

$has_data = ($stats['total_sessions'] ?? 0) > 0;
?>
<div class="aps-wrap">

    <!-- Stats Cards -->
    <div class="aps-stats aps-stats-4">
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_sessions'] ?? 0; ?></div>
            <div class="aps-stat-label">Sessions Analyzed</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_bonuses'] ?? 0; ?></div>
            <div class="aps-stat-label">Bonuses Awarded</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_minuses'] ?? 0; ?></div>
            <div class="aps-stat-label">Minuses Given</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_late_penalties'] ?? 0; ?></div>
            <div class="aps-stat-label">Late Penalties</div>
        </div>
    </div>

    <?php if (!$has_data): ?>
    <div style="background:#FEF3C7; border:1px solid #F59E0B; border-radius:8px; padding:16px; margin-bottom:16px; text-align:center;">
        <p style="font-size:16px; font-weight:600; color:#92400E;">
            <i class="fas fa-info-circle"></i> No attendance performance data yet. Close a session to generate data.
        </p>
    </div>
    <?php endif; ?>

    <!-- Group Performance -->
    <div class="aps-card">
        <h3 class="aps-h3"><i class="fas fa-trophy"></i> Group Attendance Performance</h3>
        <table>
            <thead>
                <tr>
                    <th>Group</th>
                    <th style="text-align:center;">Bonuses</th>
                    <th style="text-align:center;">Minuses</th>
                    <th style="text-align:center;">Late Penalties</th>
                    <th style="text-align:center;">Avg Attendance</th>
                    <th style="text-align:center;">Net</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $has_groups = false;
                while($gp = $group_performance->fetch_assoc()): 
                    $has_groups = true;
                    $net = (int)$gp['net_points'];
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($gp['name']); ?></strong></td>
                    <td style="text-align:center; color:#10B981;"><?php echo (int)$gp['total_bonus'] > 0 ? '+'.$gp['total_bonus'] : '0'; ?></td>
                    <td style="text-align:center; color:#EF4444;"><?php echo $gp['total_minus']; ?></td>
                    <td style="text-align:center; font-weight:700; color:<?php echo $net >= 0 ? '#10B981' : '#EF4444'; ?>;">
                        <?php echo $net >= 0 ? '+' : ''; ?><?php echo $net; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php if(!$has_groups): ?>
                <tr><td colspan="4" style="text-align:center; padding:30px; color:#6B7280;">No data</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Session Details -->
    <div class="aps-card">
        <h3 class="aps-h3"><i class="fas fa-history"></i> Session Details</h3>
        <table>
            <thead>
                <tr>
                    <th>Session</th>
                    <th>Group</th>
                    <th style="text-align:center;">Type</th>
                    <th style="text-align:center;">Points</th>
                    <th>Reason</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $has_details = false;
                while($row = $details->fetch_assoc()): 
                    $has_details = true;
                    $is_bonus = $row['performance_type'] == 'bonus';
                    $is_late = $row['performance_type'] == 'late_penalty';
                ?>
                <tr>
                    <td><?php echo date('M d', strtotime($row['session_date'])); ?><br><span style="font-size:12px; color:#6B7280;"><?php echo $row['session_time']; ?></span></td>
                    <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                    <td style="text-align:center;">
                        <span style="padding:2px 10px; border-radius:12px; font-size:13px; font-weight:600; <?php 
                            if($is_bonus) echo 'background:#10B98120; color:#10B981;'; 
                            elseif($is_late) echo 'background:#FEF3C7; color:#d97706;'; 
                            else echo 'background:#EF444420; color:#EF4444;'; 
                        ?>">
                            <?php if($is_bonus) echo 'Bonus'; elseif($is_late) echo 'Late Penalty'; else echo 'Minus'; ?>
                        </span>
                    </td>
                    <td style="text-align:center; font-weight:700; <?php echo $is_bonus ? 'color:#10B981;' : 'color:#EF4444;'; ?>">
                        <?php echo $is_bonus ? '+' : ''; ?><?php echo $row['points_awarded']; ?>
                    </td>
                    <td style="font-size:14px; color:#6B7280;"><?php echo htmlspecialchars($row['reason']); ?></td>
                </tr>
                <?php endwhile; ?>
                <?php if(!$has_details): ?>
                <tr><td colspan="5" style="text-align:center; padding:30px; color:#6B7280;">No attendance performance records yet</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>




<style>
/* ─── Attendance Performance Summary — page-width + bolder numbers ─── */
.aps-wrap { max-width: none !important; width: 100% !important; margin: 0 !important; }

.aps-stats { display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; margin-bottom: 26px; width: 100%; }
.aps-stats-4 { grid-template-columns: repeat(4, 1fr); }
@media (max-width: 1000px) { .aps-stats, .aps-stats-4 { grid-template-columns: repeat(2, 1fr); } }

.aps-stat,
.aps-stats .stat-card {
    background: var(--bg-white);
    border-radius: 16px;
    padding: 28px 20px;
    text-align: center;
    box-shadow: var(--shadow-card);
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-height: 120px;
}

.aps-stat-value,
.aps-stats .stat-value,
.aps-stats .stat-value * {
    font-family: 'Poppins', sans-serif !important;
    font-size: 36px !important;
    font-weight: 800 !important;
    color: var(--purple-main) !important;
    line-height: 1 !important;
    letter-spacing: -0.5px;
}

.aps-stat-label,
.aps-stats .stat-label {
    font-family: 'Poppins', sans-serif;
    font-size: 11px !important;
    font-weight: 700 !important;
    color: var(--text-muted) !important;
    text-transform: uppercase !important;
    letter-spacing: .6px !important;
    margin-top: 12px !important;
}

.aps-card { background: var(--bg-white); border-radius: 16px; padding: 24px; box-shadow: var(--shadow-card); margin-bottom: 22px; overflow-x: auto; width: 100%; }
.aps-h3 { font-family: 'Poppins', sans-serif; font-size: 20px; font-weight: 800; color: var(--text-primary); margin: 0 0 18px; display: flex; align-items: center; gap: 12px; }
.aps-h3 i { color: var(--purple-main); }

.aps-card table { width: 100%; border-collapse: collapse; }
.aps-card th { text-align: left; padding: 12px 14px; background: var(--purple-pale); color: var(--purple-dark); font-family: 'Poppins', sans-serif; font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; white-space: nowrap; }
.aps-card td { padding: 14px; border-bottom: 1px solid var(--border-color); font-size: 15px; color: var(--text-primary); }
.aps-card tr:last-child td { border-bottom: none; }
.aps-card tr:hover td { background: var(--purple-pale); }
</style>

</div>