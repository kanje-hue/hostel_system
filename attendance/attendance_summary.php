<?php
require_once __DIR__ . '/../config/attendance_boot.php';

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
    SELECT g.id, g.name,
           COUNT(CASE WHEN aps.performance_type = 'bonus' THEN 1 END) as bonus_count,
           COUNT(CASE WHEN aps.performance_type = 'minus' THEN 1 END) as minus_count,
           COUNT(CASE WHEN aps.performance_type = 'late_penalty' THEN 1 END) as late_penalty_count,
           COALESCE(SUM(CASE WHEN aps.performance_type = 'bonus' THEN aps.points_awarded ELSE 0 END), 0) as total_bonus,
           COALESCE(SUM(CASE WHEN aps.performance_type = 'minus' THEN aps.points_awarded ELSE 0 END), 0) as total_minus,
           COALESCE(SUM(CASE WHEN aps.performance_type = 'late_penalty' THEN aps.points_awarded ELSE 0 END), 0) as total_late_penalty,
           AVG(aps.attendance_rate) as avg_attendance
    FROM groups g
    LEFT JOIN attendance_performance_summary aps ON g.id = aps.group_id
    GROUP BY g.id
    ORDER BY total_bonus DESC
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
<div style="max-width: 1400px; margin: 0 auto;">

    <!-- Stats Cards -->
    <div style="display:grid; grid-template-columns:repeat(5,1fr); gap:16px; margin-bottom:28px;">
        <div class="stat-card">
            <div class="stat-value" style="font-size:28px;"><?php echo $stats['total_sessions'] ?? 0; ?></div>
            <div class="stat-label">Sessions Analyzed</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:28px; color:#10B981;"><?php echo $stats['total_bonuses'] ?? 0; ?></div>
            <div class="stat-label">🏆 Bonuses Awarded</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:28px; color:#EF4444;"><?php echo $stats['total_minuses'] ?? 0; ?></div>
            <div class="stat-label">📉 Minuses Given</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:28px; color:#d97706;"><?php echo $stats['total_late_penalties'] ?? 0; ?></div>
            <div class="stat-label">⏰ Late Penalties</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="font-size:28px; color:#2A9D8F;"><?php echo round($stats['avg_attendance_rate'] ?? 0, 1); ?>%</div>
            <div class="stat-label">Avg Attendance Rate</div>
        </div>
    </div>

    <!-- Group Attendance Performance Summary -->
    <div class="card" style="padding:24px; margin-bottom:24px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:20px; color:#1B2A4A; margin-bottom:16px;">
            <i class="fas fa-trophy" style="color:#2A9D8F;"></i> Group Attendance Performance
        </h3>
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
                    $group_performance->data_seek(0);
                    while($gp = $group_performance->fetch_assoc()): 
                        $net = $gp['total_bonus'] + $gp['total_minus'] + $gp['total_late_penalty'];
                    ?>
                    <tr style="border-bottom:1px solid #F8F9FA;">
                        <td style="padding:12px; font-weight:600; color:#1B2A4A;">
                            <?php echo $rank <= 3 ? '🏆 ' : ''; ?><?php echo htmlspecialchars($gp['name']); ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#10B981; font-weight:600;">
                            <?php echo $gp['bonus_count']; ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#EF4444; font-weight:600;">
                            <?php echo $gp['minus_count']; ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#d97706; font-weight:600;">
                            <?php echo $gp['late_penalty_count']; ?>
                        </td>
                        <td style="padding:12px; text-align:center; color:#2A9D8F; font-weight:600;">
                            <?php echo round($gp['avg_attendance'], 1); ?>%
                        </td>
                        <td style="padding:12px; text-align:center; color:<?php echo $net >= 0 ? '#10B981' : '#EF4444'; ?>; font-weight:700;">
                            <?php echo $net >= 0 ? '+' : ''; ?><?php echo $net; ?>
                        </td>
                    </tr>
                    <?php $rank++; endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Detailed Performance Records -->
    <div class="card" style="padding:24px;">
        <h3 style="font-family:'Poppins',sans-serif; font-size:20px; color:#1B2A4A; margin-bottom:16px;">
            <i class="fas fa-history" style="color:#2A9D8F;"></i> Session Performance Details
        </h3>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:2px solid #E5E7EB;">
                        <th style="padding:12px; text-align:left;">Session</th>
                        <th style="padding:12px; text-align:left;">Group</th>
                        <th style="padding:12px; text-align:center;">Attendance</th>
                        <th style="padding:12px; text-align:center;">Result</th>
                        <th style="padding:12px; text-align:center;">Points</th>
                        <th style="padding:12px; text-align:left;">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $details->data_seek(0);
                    while($row = $details->fetch_assoc()): 
                        $is_bonus = $row['performance_type'] == 'bonus';
                        $is_late = $row['performance_type'] == 'late_penalty';
                    ?>
                    <tr style="border-bottom:1px solid #F8F9FA;">
                        <td style="padding:12px; font-size:13px;">
                            <?php echo date('M d', strtotime($row['session_date'])); ?><br>
                            <span style="font-size:11px; color:#6B7280;"><?php echo $row['session_time']; ?></span>
                        </td>
                        <td style="padding:12px; font-weight:600;"><?php echo htmlspecialchars($row['group_name']); ?></td>
                        <td style="padding:12px; text-align:center; font-weight:600;">
                            <?php echo $row['present_count']; ?>/<?php echo $row['total_students']; ?>
                            <br><span style="font-size:12px; color:#6B7280;">(<?php echo round($row['attendance_rate'], 1); ?>%)</span>
                        </td>
                        <td style="padding:12px; text-align:center;">
                            <span style="padding:4px 12px; border-radius:20px; font-weight:600; font-size:13px; <?php 
                                if ($is_bonus) echo 'background:#10B98120; color:#10B981;'; 
                                elseif ($is_late) echo 'background:#FEF3C7; color:#d97706;'; 
                                else echo 'background:#EF444420; color:#EF4444;'; 
                            ?>">
                                <?php 
                                if ($is_bonus) echo '🏆 BONUS'; 
                                elseif ($is_late) echo '⏰ LATE';
                                else echo '📉 MINUS'; 
                                ?>
                            </span>
                        </td>
                        <td style="padding:12px; text-align:center; font-weight:700; <?php echo $is_bonus ? 'color:#10B981;' : 'color:#EF4444;'; ?>">
                            <?php echo $is_bonus ? '+' : ''; ?><?php echo $row['points_awarded']; ?>
                        </td>
                        <td style="padding:12px; font-size:13px; color:#6B7280;">
                            <?php echo htmlspecialchars($row['reason']); ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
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
</div>
