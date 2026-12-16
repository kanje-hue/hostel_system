<?php
require_once __DIR__ . '/../config/attendance_boot.php';






$start_date = $_GET['start_date'] ?? date('Y-m-d');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$selected_session = $_GET['session_id'] ?? '';
$show_archive = $_GET['show_archive'] ?? 'false';

$all_sessions = $conn->query("SELECT id, session_date, session_time, description, is_active, created_at FROM sessions ORDER BY created_at DESC");

$groups_result = $conn->query("SELECT id, name FROM groups");
$all_groups = [];
while ($g = $groups_result->fetch_assoc()) {
    $all_groups[] = $g;
}

$session_info = null;
if ($selected_session) {
    $info = $conn->query("SELECT session_date, session_time, description FROM sessions WHERE id = $selected_session");
    $session_info = $info->fetch_assoc();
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
        
        $total = $conn->query("SELECT COUNT(*) as count FROM students WHERE group_id = $group_id")->fetch_assoc()['count'];
        $stats = $conn->query("
            SELECT 
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late,
                COUNT(CASE WHEN a.status = 'excused' THEN 1 END) as excused,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent
            FROM attendance_records a
            JOIN students s ON a.student_id = s.id
            WHERE s.group_id = $group_id AND a.session_id = $selected_session
        ")->fetch_assoc();
        
        $present = $stats['present'] ?? 0;
        $late = $stats['late'] ?? 0;
        $excused = $stats['excused'] ?? 0;
        $absent = $stats['absent'] ?? 0;
        $marked = $present + $late + $excused;
        $unmarked = $total - $marked;
        $total_absent = $absent + $unmarked;
        
        $group_summary[$group_name] = [
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'excused' => $excused,
            'absent' => $total_absent
        ];
        
        $total_present_all += $present;
        $total_late_all += $late;
        $total_excused_all += $excused;
        $total_absent_all += $total_absent;
        $total_students_all += $total;
        
        $absent_query = $conn->query("
            SELECT s.id, s.first_name, s.last_name, c.name as class_name
            FROM students s
            JOIN classes c ON s.class_id = c.id
            WHERE s.group_id = $group_id
            AND NOT EXISTS (
                SELECT 1 FROM attendance_records a 
                WHERE a.student_id = s.id AND a.session_id = $selected_session
            )
        ");
        $absent_list = [];
        while ($row = $absent_query->fetch_assoc()) {
            $absent_list[] = $row;
        }
        $absent_by_group[$group_name] = $absent_list;
        
        $late_query = $conn->query("
            SELECT s.id, s.first_name, s.last_name, c.name as class_name, a.marked_at
            FROM students s
            JOIN classes c ON s.class_id = c.id
            JOIN attendance_records a ON s.id = a.student_id
            WHERE s.group_id = $group_id AND a.session_id = $selected_session AND a.status = 'late'
        ");
        $late_list = [];
        while ($row = $late_query->fetch_assoc()) {
            $late_list[] = $row;
        }
        $late_by_group[$group_name] = $late_list;
    }
}

if ($selected_session) {
    $stats = $conn->query("
        SELECT 
            COUNT(DISTINCT s.id) as total_students,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent
        FROM students s
        LEFT JOIN attendance_records a ON s.id = a.student_id AND a.session_id = $selected_session
    ")->fetch_assoc();
} else {
    $stats = $conn->query("
        SELECT 
            COUNT(DISTINCT s.id) as total_students,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent
        FROM students s
        LEFT JOIN attendance_records a ON s.id = a.student_id
        WHERE DATE(a.marked_at) BETWEEN '$start_date' AND '$end_date'
    ")->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Statistics - CCM Attendance</title>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Open Sans', sans-serif; background: #eef1f6; }
        .header { background: #16283f; color: white; padding: 16px 30px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .header h1 { font-size: 22px; font-weight: 700; }
        .back-btn { background: rgba(255,255,255,0.1); padding: 8px 20px; border-radius: 8px; text-decoration: none; color: white; transition: 0.3s; font-size: 14px; font-weight: 600; }
        .back-btn:hover { background: #f5a623; }
        .container { max-width: 1400px; margin: 0 auto; padding: 24px; }
        .filter-bar { background: white; border-radius: 12px; padding: 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; }
        .filter-form { display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 160px; }
        .filter-group label { display: block; font-size: 12px; font-weight: 700; color: #94a0b3; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
        .filter-group input, .filter-group select { width: 100%; padding: 10px 14px; border: 2px solid #e6ebf2; border-radius: 8px; font-size: 14px; font-family: 'Open Sans', sans-serif; transition: 0.3s; }
        .filter-group input:focus, .filter-group select:focus { outline: none; border-color: #f5a623; }
        .filter-btn { background: #f5a623; color: white; padding: 10px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 700; font-size: 14px; font-family: 'Open Sans', sans-serif; }
        .filter-btn:hover { background: #e2900d; }
        .toggle-btn { background: #16283f; color: white; padding: 10px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 700; font-size: 14px; font-family: 'Open Sans', sans-serif; display: inline-flex; align-items: center; gap: 6px; }
        .toggle-btn:hover { background: #0f1f30; }
        .stats-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 24px; }
        .stat-card { background: white; border-radius: 12px; padding: 18px; text-align: center; border-left: 4px solid #f5a623; border: 1px solid #e6ebf2; }
        .stat-value { font-size: 30px; font-weight: 800; color: #16283f; }
        .stat-label { font-size: 13px; color: #94a0b3; margin-top: 4px; font-weight: 600; }
        .chart-container { background: white; border-radius: 12px; padding: 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; }
        .chart-container canvas { max-height: 280px; }
        .sessions-archive { background: white; border-radius: 12px; padding: 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; }
        .archive-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
        .archive-title { font-size: 18px; font-weight: 700; color: #16283f; display: flex; align-items: center; gap: 10px; }
        .sessions-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 12px; max-height: 350px; overflow-y: auto; }
        .session-item { background: #f7fafc; border-radius: 10px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; cursor: pointer; transition: 0.2s; border: 1px solid #e6ebf2; }
        .session-item:hover { background: #16283f; color: white; transform: translateY(-2px); }
        .session-item:hover .session-date, .session-item:hover .session-time, .session-item:hover .session-desc { color: white; }
        .session-date { font-weight: 700; font-size: 15px; color: #16283f; }
        .session-time { font-size: 13px; color: #94a0b3; }
        .session-desc { font-size: 13px; color: #f5a623; }
        .session-status { font-size: 12px; padding: 3px 10px; border-radius: 16px; background: #f0f7e6; color: #276749; font-weight: 600; }
        .hidden { display: none !important; }
        .absent-section, .late-section { background: white; border-radius: 12px; padding: 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; }
        .section-title { font-size: 18px; font-weight: 700; color: #16283f; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .group-card { margin-bottom: 16px; border: 1px solid #e6ebf2; border-radius: 10px; overflow: hidden; }
        .group-header { background: #16283f; color: white; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
        .group-header .group-title { font-weight: 700; font-size: 16px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .group-header .group-stats { display: flex; gap: 10px; flex-wrap: wrap; font-size: 13px; }
        .group-header .group-stats span { background: rgba(255,255,255,0.15); padding: 2px 10px; border-radius: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e6ebf2; font-size: 14px; }
        th { background: #f7fafc; font-weight: 700; color: #16283f; }
        .badge { padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .badge-absent { background: #fde8e8; color: #c53030; }
        .badge-late { background: #fef3e2; color: #b7791f; }
        .empty-state { padding: 24px; text-align: center; color: #276749; font-size: 16px; }
        @media (max-width: 768px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } .sessions-list { grid-template-columns: 1fr; } .filter-form { flex-direction: column; } }
        @media print { .header, .filter-bar, .filter-btn, .back-btn { display: none; } body { background: white; } }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/accordion-sidebar.css">
    <link rel="stylesheet" href="/hostel_system/assets/css/accordion-sidebar-override.css">
</head>
<body>

<?php $current_page = 'reports.php'; ?>
<div class="as-layout">
    <?php include __DIR__ . '/../includes/attendance_sidebar.php'; ?>
    <main class="as-main">
        <a href="/hostel_system/admin/dashboard.php" class="as-back">
            <i class="fa-solid fa-arrow-left"></i> Back to Hostel Dashboard
        </a>

    <div class="header">
        <h1><i class="fas fa-chart-line"></i> Reports & Statistics</h1>
        <a href="index.php?page=attendance_dashboard" class="back-btn"><i class="fas fa-arrow-left"></i> Back</a>
    </div>
    
    <div class="container" id="reportContent">
        <div class="filter-bar">
            <form method="GET" class="filter-form" id="reportForm">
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
                        <?php 
                        $sessions_list = $conn->query("SELECT id, session_date, session_time, description FROM sessions ORDER BY created_at DESC");
                        while($s = $sessions_list->fetch_assoc()): 
                        ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo $selected_session == $s['id'] ? 'selected' : ''; ?>>
                                <?php echo date('M d, Y', strtotime($s['session_date'])) . ' at ' . $s['session_time'] . ' - ' . $s['description']; ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <button type="submit" class="filter-btn"><i class="fas fa-chart-line"></i> Generate Report</button>
            </form>
        </div>

        <div style="margin-bottom: 20px;">
            <button class="toggle-btn" onclick="toggleArchive()">
                <i class="fas fa-calendar-alt"></i> <span id="archiveToggleText">Show Session Archive</span>
            </button>
        </div>

        <div class="sessions-archive hidden" id="sessionsArchive">
            <div class="archive-header">
                <div class="archive-title">
                    <i class="fas fa-calendar-alt"></i> Session Archive
                    <span style="font-size: 13px; font-weight: normal; color: #94a0b3;">Click any session to view report</span>
                </div>
            </div>
            <div class="sessions-list" id="sessionsList">
                <?php 
                $all_sessions->data_seek(0);
                while($session = $all_sessions->fetch_assoc()): 
                ?>
                    <div class="session-item" onclick="viewSession(<?php echo $session['id']; ?>)">
                        <div>
                            <div class="session-date"><i class="far fa-calendar-alt"></i> <?php echo date('F d, Y', strtotime($session['session_date'])); ?></div>
                            <div class="session-time"><i class="far fa-clock"></i> <?php echo date('h:i A', strtotime($session['session_time'])); ?></div>
                            <div class="session-desc"><i class="fas fa-tag"></i> <?php echo htmlspecialchars($session['description']); ?></div>
                        </div>
                        <div>
                            <span class="session-status">
                                <?php echo $session['is_active'] ? 'Active' : 'Expired'; ?>
                            </span>
                        </div>
                    </div>
                <?php endwhile; ?>
                <?php if($all_sessions->num_rows == 0): ?>
                    <div style="text-align: center; padding: 24px; color: #94a0b3; font-size: 15px;">No sessions created yet.</div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card"><div class="stat-value"><?php echo number_format($stats['total_students'] ?? 0); ?></div><div class="stat-label">Total Students</div></div>
            <div class="stat-card"><div class="stat-value" style="color:#276749;"><?php echo number_format($stats['present'] ?? 0); ?></div><div class="stat-label">Present</div></div>
            <div class="stat-card"><div class="stat-value" style="color:#b7791f;"><?php echo number_format($stats['late'] ?? 0); ?></div><div class="stat-label">Late</div></div>
            <div class="stat-card"><div class="stat-value" style="color:#94a0b3;"><?php echo number_format($stats['excused'] ?? 0); ?></div><div class="stat-label">Excused</div></div>
            <div class="stat-card"><div class="stat-value" style="color:#e05c5c;"><?php echo number_format($stats['absent'] ?? 0); ?></div><div class="stat-label">Absent</div></div>
        </div>
        
        <div class="chart-container">
            <canvas id="attendanceChart"></canvas>
        </div>
        
        <?php if($selected_session && $session_info): ?>
            <div style="background: white; border-radius: 12px; padding: 16px 20px; margin-bottom: 24px; border: 1px solid #e6ebf2; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <div>
                    <strong style="font-size: 17px; color: #16283f;"><?php echo date('F d, Y', strtotime($session_info['session_date'])); ?></strong>
                    <span style="font-size: 15px; color: #94a0b3; margin-left: 10px;"><?php echo date('h:i A', strtotime($session_info['session_time'])); ?></span>
                    <span style="font-size: 14px; color: #f5a623; margin-left: 10px;"><?php echo htmlspecialchars($session_info['description']); ?></span>
                </div>
                <div>
                    <span style="background: #f0f7e6; color: #276749; padding: 4px 14px; border-radius: 16px; font-weight: 600; font-size: 13px;">
                        <i class="fas fa-users"></i> <?php echo $total_students_all; ?> Students
                    </span>
                </div>
            </div>
            
            <div class="late-section">
                <div class="section-title">
                    <i class="fas fa-clock"></i> Late Comers by Group
                    <span style="font-size: 14px; font-weight: 600; color: #b7791f; margin-left: auto;">
                        Total Late: <?php echo $total_late_all; ?>
                    </span>
                </div>
                <?php 
                $has_late = false;
                foreach($late_by_group as $group_name => $late_list): 
                    $summary = $group_summary[$group_name] ?? ['total' => 0, 'present' => 0, 'late' => 0, 'excused' => 0, 'absent' => 0];
                    if(count($late_list) > 0) $has_late = true;
                ?>
                    <div class="group-card">
                        <div class="group-header">
                            <div class="group-title">
                                <i class="fas fa-users"></i> <?php echo $group_name; ?>
                            </div>
                            <div class="group-stats">
                                <span>Total: <?php echo $summary['total']; ?></span>
                                <span>Present: <?php echo $summary['present']; ?></span>
                                <span>Late: <?php echo $summary['late']; ?></span>
                                <span>Excused: <?php echo $summary['excused']; ?></span>
                                <span>Absent: <?php echo $summary['absent']; ?></span>
                            </div>
                        </div>
                        <div class="group-students">
                            <?php if(count($late_list) > 0): ?>
                                <table>
                                    <thead><tr><th>#</th><th>Student Name</th><th>Class</th><th>Time</th></tr></thead>
                                    <tbody>
                                        <?php $i=1; foreach($late_list as $student): ?>
                                            <tr><td><?php echo $i++; ?></td><td><?php echo $student['first_name'] . ' ' . $student['last_name']; ?></td><td><?php echo $student['class_name']; ?></td><td><?php echo date('h:i A', strtotime($student['marked_at'])); ?></td></tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="empty-state">No late comers in this group</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(!$has_late): ?>
                    <div class="empty-state" style="text-align: center; padding: 30px;"><i class="fas fa-check-circle" style="font-size: 40px; color: #276749;"></i><p style="margin-top: 10px; font-size: 17px;">No late comers for this session!</p></div>
                <?php endif; ?>
            </div>
            
            <div class="absent-section">
                <div class="section-title">
                    <i class="fas fa-user-graduate"></i> Absent Students by Group
                    <span style="font-size: 14px; font-weight: 600; color: #e05c5c; margin-left: auto;">
                        Total Absent: <?php echo $total_absent_all; ?>
                    </span>
                </div>
                <?php 
                $has_absent = false;
                foreach($absent_by_group as $group_name => $absent_list): 
                    $summary = $group_summary[$group_name] ?? ['total' => 0, 'present' => 0, 'late' => 0, 'excused' => 0, 'absent' => 0];
                    if(count($absent_list) > 0) $has_absent = true;
                ?>
                    <div class="group-card">
                        <div class="group-header">
                            <div class="group-title">
                                <i class="fas fa-users"></i> <?php echo $group_name; ?>
                            </div>
                            <div class="group-stats">
                                <span>Total: <?php echo $summary['total']; ?></span>
                                <span>Present: <?php echo $summary['present']; ?></span>
                                <span>Late: <?php echo $summary['late']; ?></span>
                                <span>Excused: <?php echo $summary['excused']; ?></span>
                                <span>Absent: <?php echo $summary['absent']; ?></span>
                            </div>
                        </div>
                        <div class="group-students">
                            <?php if(count($absent_list) > 0): ?>
                                <table>
                                    <thead><tr><th>#</th><th>Student Name</th><th>Class</th></tr></thead>
                                    <tbody>
                                        <?php $i=1; foreach($absent_list as $student): ?>
                                            <tr><td><?php echo $i++; ?></td><td><?php echo $student['first_name'] . ' ' . $student['last_name']; ?></td><td><?php echo $student['class_name']; ?></td></tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="empty-state">All students present in this group</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(!$has_absent): ?>
                    <div class="empty-state" style="text-align: center; padding: 30px;"><i class="fas fa-check-circle" style="font-size: 40px; color: #276749;"></i><p style="margin-top: 10px; font-size: 17px;">All students were present for this session!</p></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function toggleArchive() {
            const archive = document.getElementById('sessionsArchive');
            const toggleText = document.getElementById('archiveToggleText');
            if (archive.classList.contains('hidden')) {
                archive.classList.remove('hidden');
                toggleText.textContent = 'Hide Session Archive';
            } else {
                archive.classList.add('hidden');
                toggleText.textContent = 'Show Session Archive';
            }
        }

        function viewSession(sessionId) {
            const url = new URL(window.location.href);
            url.searchParams.set('session_id', sessionId);
            window.location.href = url.toString();
        }

        const ctx = document.getElementById('attendanceChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Present', 'Late', 'Excused', 'Absent'],
                datasets: [{
                    label: 'Attendance Count',
                    data: [<?php echo $stats['present'] ?? 0; ?>, <?php echo $stats['late'] ?? 0; ?>, <?php echo $stats['excused'] ?? 0; ?>, <?php echo $stats['absent'] ?? 0; ?>],
                    backgroundColor: ['#276749', '#b7791f', '#94a0b3', '#e05c5c'],
                    borderRadius: 6,
                    borderSkipped: false
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: true, 
                plugins: { 
                    legend: { 
                        position: 'bottom', 
                        labels: { font: { size: 13, family: 'Open Sans' } } 
                    } 
                },
                scales: { 
                    y: { 
                        beginAtZero: true, 
                        title: { display: true, text: 'Number of Students', font: { size: 13, family: 'Open Sans' } },
                        ticks: { font: { size: 12, family: 'Open Sans' } }
                    },
                    x: { ticks: { font: { size: 12, family: 'Open Sans' } } }
                }
            }
        });

        document.getElementById('session_select')?.addEventListener('change', function() {
            document.getElementById('reportForm').submit();
        });
    </script>
<script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
    </main>
</div>
</body>
</html>
