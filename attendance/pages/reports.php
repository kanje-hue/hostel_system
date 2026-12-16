<?php
require_once __DIR__ . '/../../config/attendance_boot.php';

$start_date = $_GET['start_date'] ?? date('Y-m-d');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$selected_session = $_GET['session_id'] ?? '';
$show_archive = $_GET['show_archive'] ?? 'false';

$all_sessions = $pdo->query("SELECT id, session_date, session_time, description, is_active, created_at FROM att_sessions ORDER BY created_at DESC");
$groups_result = $pdo->query("SELECT id, name FROM att_groups");
$all_groups = $groups_result->fetchAll();

$session_info = null;
if ($selected_session) {
    $stmt = $pdo->prepare("SELECT session_date, session_time, description FROM att_sessions WHERE id = ?");
    $stmt->execute([$selected_session]);
    $session_info = $stmt->fetch();
}

$absent_by_group = [];
$late_by_group = [];
$group_summary = [];
$total_present_all = 0;
$total_late_all = 0;
$total_absent_all = 0;
$total_excused_all = 0;
$total_students_all = 0;

if ($selected_session) {
    foreach ($all_groups as $group) {
        $group_id = $group['id'];
        $group_name = $group['name'];
        
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM att_students WHERE group_id = ?");
        $stmt->execute([$group_id]);
        $total = $stmt->fetchColumn();
        
        $stmt = $pdo->prepare("
            SELECT 
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent
            FROM att_attendance_records a
            JOIN att_students s ON a.student_id = s.id
            WHERE s.group_id = ? AND a.session_id = ?
        ");
        $stmt->execute([$group_id, $selected_session]);
        $stats = $stmt->fetch();
        
        $present = (int)($stats['present'] ?? 0);
        $late = (int)($stats['late'] ?? 0);
        $excused = (int)($stats['excused'] ?? 0);
        $absent = (int)($stats['absent'] ?? 0);
        $marked = $present + $late + $excused;
        $unmarked = $total - $marked;
        $total_absent = $absent + $unmarked;
        
        $group_summary[$group_name] = ['total' => $total, 'present' => $present, 'late' => $late, 'excused' => $excused, 'absent' => $total_absent];
        $total_present_all += $present;
        $total_late_all += $late;
        $total_excused_all += $excused;
        $total_absent_all += $total_absent;
        $total_students_all += $total;
        
        $stmt = $pdo->prepare("
            SELECT s.id, s.first_name, s.last_name, c.name as class_name
            FROM att_students s
            LEFT JOIN att_classes c ON s.class_id = c.id
            WHERE s.group_id = ? AND NOT EXISTS (SELECT 1 FROM att_attendance_records a WHERE a.student_id = s.id AND a.session_id = ?)
        ");
        $stmt->execute([$group_id, $selected_session]);
        $absent_by_group[$group_name] = $stmt->fetchAll();
        
        $stmt = $pdo->prepare("
            SELECT s.id, s.first_name, s.last_name, c.name as class_name, a.marked_at
            FROM att_students s
            LEFT JOIN att_classes c ON s.class_id = c.id
            JOIN att_attendance_records a ON s.id = a.student_id
            WHERE s.group_id = ? AND a.session_id = ? AND a.status = 'late'
        ");
        $stmt->execute([$group_id, $selected_session]);
        $late_by_group[$group_name] = $stmt->fetchAll();
    }
}

if ($selected_session) {
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT s.id) as total_students,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent
        FROM att_students s
        LEFT JOIN att_attendance_records a ON s.id = a.student_id AND a.session_id = ?
    ");
    $stmt->execute([$selected_session]);
    $stats = $stmt->fetch();
} else {
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT s.id) as total_students,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent
        FROM att_students s
        LEFT JOIN att_attendance_records a ON s.id = a.student_id
        WHERE DATE(a.marked_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $stats = $stmt->fetch();
}
?>
<style>
    /* Original Layout Styles */
    .container { max-width: 1400px; margin: 0 auto; padding: 24px; }
    .filter-bar { background: white; border-radius: 12px; padding: 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; }
    .filter-form { display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end; }
    .filter-group { flex: 1; min-width: 160px; }
    .filter-group label { display: block; font-size: 12px; font-weight: 700; color: #94a0b3; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
    .filter-group input, .filter-group select { width: 100%; padding: 10px 14px; border: 2px solid #e6ebf2; border-radius: 8px; font-size: 14px; font-family: 'Poppins', sans-serif; transition: 0.3s; }
    .filter-btn { background: #f5a623; color: white; padding: 10px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 700; font-size: 14px; font-family: 'Poppins', sans-serif; }
    .stats-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 24px; }
    .stat-card-old { background: white; border-radius: 12px; padding: 18px; text-align: center; border-left: 4px solid #f5a623; border: 1px solid #e6ebf2; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
    .stat-value-old { font-size: 30px; font-weight: 800; color: #16283f; }
    .stat-label-old { font-size: 13px; color: #94a0b3; margin-top: 4px; font-weight: 600; }
    .chart-container { background: white; border-radius: 12px; padding: 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; }
    .group-card { margin-bottom: 16px; border: 1px solid #e6ebf2; border-radius: 10px; overflow: hidden; background: white; }
    .group-header { background: #16283f; color: white; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
    .group-header .group-title { font-weight: 700; font-size: 16px; }
    .group-header .group-stats { display: flex; gap: 10px; flex-wrap: wrap; font-size: 13px; }
    .group-header .group-stats span { background: rgba(255,255,255,0.15); padding: 2px 10px; border-radius: 12px; }
    .table-old { width: 100%; border-collapse: collapse; }
    .table-old th, .table-old td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e6ebf2; font-size: 14px; }
    .table-old th { background: #f7fafc; font-weight: 700; color: #16283f; }
    .empty-state { padding: 24px; text-align: center; color: #276749; font-size: 16px; }
</style>

<div class="container">
    <div class="filter-bar">
        <form method="GET" class="filter-form" id="reportForm">
            <input type="hidden" name="page" value="reports">
            <div class="filter-group">
                <label>Start Date</label>
                <input type="date" name="start_date" value="<?php echo $start_date; ?>" id="start_date">
            </div>
            <div class="filter-group">
                <label>End Date</label>
                <input type="date" name="end_date" value="<?php echo $end_date; ?>" id="end_date">
            </div>
            <div class="filter-group">
                <label>Select Session</label>
                <select name="session_id" id="session_select">
                    <option value="">-- All Sessions --</option>
                    <?php while($s = $all_sessions->fetch()): ?>
                        <option value="<?php echo $s['id']; ?>" <?php echo $selected_session == $s['id'] ? 'selected' : ''; ?>>
                            <?php echo date('M d, Y', strtotime($s['session_date'])) . ' at ' . $s['session_time'] . ' - ' . $s['description']; ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <button type="submit" class="filter-btn"><i class="fas fa-chart-line"></i> Generate Report</button>
        </form>
    </div>

    <div class="stats-grid">
        <div class="stat-card-old"><div class="stat-value-old"><?php echo number_format($stats['total_students'] ?? 0); ?></div><div class="stat-label-old">Total Students</div></div>
        <div class="stat-card-old"><div class="stat-value-old" style="color:#276749;"><?php echo number_format($stats['present'] ?? 0); ?></div><div class="stat-label-old">Present</div></div>
        <div class="stat-card-old"><div class="stat-value-old" style="color:#b7791f;"><?php echo number_format($stats['late'] ?? 0); ?></div><div class="stat-label-old">Late</div></div>
        <div class="stat-card-old"><div class="stat-value-old" style="color:#94a0b3;"><?php echo number_format($stats['excused'] ?? 0); ?></div><div class="stat-label-old">Excused</div></div>
        <div class="stat-card-old"><div class="stat-value-old" style="color:#e05c5c;"><?php echo number_format($stats['absent'] ?? 0); ?></div><div class="stat-label-old">Absent</div></div>
    </div>
    
    <div class="chart-container">
        <canvas id="attendanceChart" style="max-height: 280px;"></canvas>
    </div>
    
    <?php if($selected_session && $session_info): ?>
        <div class="late-section" style="background:white; border-radius:12px; padding:20px; margin-bottom:24px; border:1px solid #e6ebf2;">
            <h3 style="font-size:18px; font-weight:700; color:#16283f; margin-bottom:16px;">Late Comers by Group</h3>
            <?php foreach($late_by_group as $group_name => $late_list): ?>
                <?php if(count($late_list) > 0): ?>
                <div class="group-card">
                    <div class="group-header">
                        <div class="group-title"><?php echo $group_name; ?></div>
                    </div>
                    <table class="table-old">
                        <thead><tr><th>Student Name</th><th>Class</th><th>Time</th></tr></thead>
                        <tbody>
                            <?php foreach($late_list as $student): ?>
                                <tr><td><?php echo $student['first_name'] . ' ' . $student['last_name']; ?></td><td><?php echo $student['class_name']; ?></td><td><?php echo date('h:i A', strtotime($student['marked_at'])); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        
        <div class="absent-section" style="background:white; border-radius:12px; padding:20px; margin-bottom:24px; border:1px solid #e6ebf2;">
            <h3 style="font-size:18px; font-weight:700; color:#16283f; margin-bottom:16px;">Absentees by Group</h3>
            <?php foreach($absent_by_group as $group_name => $absent_list): ?>
                <?php if(count($absent_list) > 0): ?>
                <div class="group-card">
                    <div class="group-header">
                        <div class="group-title"><?php echo $group_name; ?></div>
                    </div>
                    <table class="table-old">
                        <thead><tr><th>Student Name</th><th>Class</th></tr></thead>
                        <tbody>
                            <?php foreach($absent_list as $student): ?>
                                <tr><td><?php echo $student['first_name'] . ' ' . $student['last_name']; ?></td><td><?php echo $student['class_name']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
    new Chart(document.getElementById('attendanceChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: ['Present', 'Late', 'Excused', 'Absent'],
            datasets: [{
                data: [<?php echo $stats['present'] ?? 0; ?>, <?php echo $stats['late'] ?? 0; ?>, <?php echo $stats['excused'] ?? 0; ?>, <?php echo $stats['absent'] ?? 0; ?>],
                backgroundColor: ['#276749', '#b7791f', '#94a0b3', '#e05c5c'],
                borderRadius: 6
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });

    document.getElementById('session_select')?.addEventListener('change', function() {
        document.getElementById('reportForm').submit();
    });
</script>
