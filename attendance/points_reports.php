<?php
require_once __DIR__ . '/../config/attendance_boot.php';

$date = $_GET['date'] ?? date('Y-m-d');
$sql = "SELECT pt.*, pc.name as category_name, pc.type, s.first_name, s.last_name, g.name as group_name, u.username as awarded_by_name
        FROM point_transactions pt
        JOIN point_categories pc ON pt.category_id = pc.id
        LEFT JOIN students s ON pt.student_id = s.id
        LEFT JOIN groups g ON pt.group_id = g.id
        JOIN users u ON pt.awarded_by = u.id
        WHERE DATE(pt.awarded_at) = '$date'
        ORDER BY pt.awarded_at DESC";
$transactions = $conn->query($sql);
$summary = $conn->query("SELECT COALESCE(SUM(CASE WHEN pc.type = 'bonus' THEN pt.points ELSE 0 END), 0) as bonus, COALESCE(SUM(CASE WHEN pc.type = 'minus' THEN pt.points ELSE 0 END), 0) as minus FROM point_transactions pt JOIN point_categories pc ON pt.category_id = pc.id WHERE DATE(pt.awarded_at) = '$date'")->fetch_assoc();
?>
<div style="margin-bottom:16px;">
    <form method="GET" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end;">
        <input type="hidden" name="page" value="reports">
        <div><label style="font-size:13px; font-weight:600;">Date</label><input type="date" name="date" value="<?php echo $date; ?>" style="padding:8px 12px; border:2px solid #E5E7EB; border-radius:6px; font-size:14px;"></div>
        <button type="submit" class="btn-award" style="background:#2A9D8F; color:white; padding:8px 20px; border:none; border-radius:6px; cursor:pointer;">Filter</button>
        <button onclick="window.print()" class="btn-award" style="background:#1B2A4A; color:white; padding:8px 20px; border:none; border-radius:6px; cursor:pointer;">Print</button>
    </form>
</div>
<div style="display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:16px;">
    <div class="stat-card"><div class="stat-value" style="font-size:24px; color:#10B981;">+<?php echo $summary['bonus']; ?></div><div class="stat-label">Bonus</div></div>
    <div class="stat-card"><div class="stat-value" style="font-size:24px; color:#EF4444;"><?php echo $summary['minus']; ?></div><div class="stat-label">Minus</div></div>
    <div class="stat-card"><div class="stat-value" style="font-size:24px; color:#2A9D8F;"><?php echo $summary['bonus'] + $summary['minus']; ?></div><div class="stat-label">Net</div></div>
</div>
<div class="card">
    <div class="card-title"><i class="fas fa-list"></i> Transactions for <?php echo date('F d, Y', strtotime($date)); ?></div>
    <table>
        <thead><tr><th>Time</th><th>Recipient</th><th>Category</th><th>Points</th><th>Reason</th><th>By</th></tr></thead>
        <tbody>
            <?php if($transactions->num_rows > 0): while($t = $transactions->fetch_assoc()): ?>
            <tr>
                <td><?php echo date('h:i A', strtotime($t['awarded_at'])); ?></td>
                <td><?php echo $t['student_id'] ? $t['first_name'] . ' ' . $t['last_name'] : ($t['group_name'] ? 'Group: ' . $t['group_name'] : 'N/A'); ?></td>
                <td><?php echo $t['category_name']; ?></td>
                <td class="<?php echo $t['points'] > 0 ? 'points-positive' : 'points-negative'; ?>"><?php echo $t['points'] > 0 ? '+' : ''; ?><?php echo $t['points']; ?></td>
                <td><?php echo substr($t['reason'], 0, 50); ?></td>
                <td><?php echo $t['awarded_by_name']; ?></td>
            </tr>
            <?php endwhile; else: ?>
            <tr><td colspan="6" style="text-align:center; padding:30px; color:#6B7280;">No transactions found</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
