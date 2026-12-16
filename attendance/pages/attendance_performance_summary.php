<?php
// Get all sessions with attendance performance data
$sessions = $conn->query("
    SELECT DISTINCT session_id, 
           (SELECT session_date FROM sessions WHERE id = session_id) as session_date,
           (SELECT session_time FROM sessions WHERE id = session_id) as session_time,
           (SELECT description FROM sessions WHERE id = session_id) as description
    FROM attendance_performance_summary 
    ORDER BY session_id DESC
    LIMIT 20
");

// Get performance summary by group
$group_performance = $conn->query("
        SELECT 
            g.id, 
            g.name,
            COUNT(CASE WHEN aps.performance_type = 'bonus' THEN 1 END) as bonus_count,
            COUNT(CASE WHEN aps.performance_type = 'minus' THEN 1 END) as minus_count,
            COUNT(CASE WHEN aps.performance_type = 'late_penalty' THEN 1 END) as late_penalty_count,
            ROUND(COALESCE(AVG(aps.attendance_rate), 0), 1) as avg_attendance,
            COALESCE((SELECT total_points FROM att_group_points_summary WHERE group_id = g.id), 0) as net_points
        FROM att_groups g
        LEFT JOIN att_attendance_performance_summary aps ON g.id = aps.group_id
        GROUP BY g.id
        ORDER BY net_points DESC
    ");

// Get detailed performance records
$details = $conn->query("
    SELECT aps.*, g.name as group_name, 
           (SELECT session_date FROM sessions WHERE id = aps.session_id) as session_date,
           (SELECT session_time FROM sessions WHERE id = aps.session_id) as session_time
    FROM attendance_performance_summary aps
    JOIN groups g ON aps.group_id = g.id
    ORDER BY aps.created_at DESC
    LIMIT 30
");

// Get summary statistics
$stats = $conn->query("
    SELECT 
        COUNT(DISTINCT session_id) as total_sessions,
        COUNT(*) as total_records,
        SUM(CASE WHEN performance_type = 'bonus' THEN 1 ELSE 0 END) as total_bonuses,
        SUM(CASE WHEN performance_type = 'minus' THEN 1 ELSE 0 END) as total_minuses,
        SUM(CASE WHEN performance_type = 'late_penalty' THEN 1 ELSE 0 END) as total_late_penalties,
        AVG(attendance_rate) as avg_attendance_rate
    FROM attendance_performance_summary
")->fetch_assoc();
?>
<div class="aps-wrap">

    <!-- Stats Cards -->
    <div class="aps-stats">
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_sessions'] ?? 0; ?></div>
            <div class="aps-stat-label">Sessions Analyzed</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_bonuses'] ?? 0; ?></div>
            <div class="aps-stat-label">🏆 Bonuses Awarded</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_minuses'] ?? 0; ?></div>
            <div class="aps-stat-label">📉 Minuses Given</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo $stats['total_late_penalties'] ?? 0; ?></div>
            <div class="aps-stat-label">⏰ Late Penalties</div>
        </div>
        <div class="aps-stat">
            <div class="aps-stat-value"><?php echo round($stats['avg_attendance_rate'] ?? 0, 1); ?>%</div>
            <div class="aps-stat-label">Avg Attendance Rate</div>
        </div>
    </div>

    <!-- Group Attendance Performance Summary -->
    <div class="aps-card">
        <h3 class="aps-h3"><i class="fas fa-trophy"></i> Group Attendance Performance</h3>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:2px solid #E5E7EB;">
                        <th style="padding:12px; text-align:left;">Group</th>
                        <th style="padding:12px; text-align:center;">🏆 Bonuses</th>
                        <th style="padding:12px; text-align:center;">📉 Minuses</th>
                        <th style="padding:12px; text-align:center;">⏰ Late Penalties</th>
                        <th style="padding:12px; text-align:center;">📊 Avg Attendance</th>
                        <th style="padding:12px; text-align:center;">💫 Net Points</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $rank = 1;
                    while($gp = $group_performance->fetch_assoc()): 
                        $net = (int)$gp['net_points'];
                    ?>
                    <tr style="border-bottom:1px solid #F8F9FA;">
                        <td style="padding:12px; font-weight:600; color:#1B2A4A;">
                            <?php echo $rank <= 3 ? '🏆 ' : ''; ?><?php echo htmlspecialchars($gp['name']); ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#10B981; font-weight:600;">
                            <?php echo (int)$gp['bonus_count']; ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#EF4444; font-weight:600;">
                            <?php echo (int)$gp['minus_count']; ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#d97706; font-weight:600;">
                            <?php echo (int)$gp['late_penalty_count']; ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#2A9D8F; font-weight:600;">
                            <?php echo $gp['avg_attendance']; ?>%
                        </td>
                        <td style="padding:12px; text-align:center; color:<?php echo $net >= 0 ? '#10B981' : '#EF4444'; ?>; font-weight:700;">
                            <?php echo $net >= 0 ? '+' : ''; ?><?php echo $net; ?>
                        </td>
                    </tr>
                    <?php $rank++; endwhile; ?>
                    <?php if($details->num_rows == 0): ?>
                    <tr>
                        <td colspan="6" style="padding:40px; text-align:center; color:#6B7280;">
                            No attendance performance records yet. Close a session to generate data.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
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