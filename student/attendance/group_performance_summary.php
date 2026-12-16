<?php
// ============================================================
// LEADER — Attendance Performance Summary (all groups)
// Same data as admin/staff. Read-only. No filters, no actions.
// ============================================================
require_once __DIR__ . '/../../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/_leader_guard.php';
require_once __DIR__ . '/../../config/database.php';

// The fragment below uses $conn (legacy shim). Load the attendance boot so $conn exists.
if (!class_exists('LegacyConnection')) {
    require_once __DIR__ . '/../../config/attendance_boot.php';
}

$current_page = 'attendance_performance_summary';
$page_title   = 'Attendance Performance Summary';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page_title) ?> - HostelMS</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
<link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
<style>
/* Support styles needed by the included fragment */
.page-content { padding: 28px 34px; }
.page-header { margin-bottom: 22px; }
.page-header h1 { font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0 0 6px; }
.page-header p  { color: var(--text-muted); font-size: 14px; margin: 0; }

.card { background: var(--bg-white); border-radius: 16px; padding: 22px; box-shadow: var(--shadow-card); margin-bottom: 20px; }
.card-title { font-size: 18px; font-weight: 700; color: var(--text-primary); margin-bottom: 16px; display: flex; align-items: center; gap: 10px; }

.stat-card { background: var(--bg-white); border-radius: 16px; padding: 20px; box-shadow: var(--shadow-card); text-align: center; }
.stat-card .stat-value { font-size: 32px; font-weight: 800; color: var(--purple-main); line-height: 1; }
.stat-card .stat-label { font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .5px; margin-top: 8px; }

table { width: 100%; border-collapse: collapse; }
th { text-align: left; padding: 11px 12px; background: var(--purple-pale); color: var(--purple-dark); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
td { padding: 12px; border-bottom: 1px solid var(--border-color); font-size: 14px; color: var(--text-primary); }
tr:last-child td { border-bottom: none; }
tr:hover td { background: var(--purple-pale); }
</style>
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__ . '/../../includes/app_sidebar.php'; ?>
<div class="main-content">
<header class="topbar"></header>
<main class="page-content">

<div class="page-header">
    <h1><i class="fa-solid fa-list-check" style="color:var(--purple-main)"></i> Attendance Performance Summary</h1>
    <p>Auto-awarded points from session attendance &mdash; all groups</p>
</div>

<?php
// Include the exact fragment the admin/staff view uses.
// Same file, same queries, same table.
$__frag = __DIR__ . '/../../attendance/pages/attendance_performance_summary.php';
if (file_exists($__frag)) {
    include $__frag;
} else {
    echo '<div class="card"><p style="color:var(--text-muted)">Attendance performance data is not available yet.</p></div>';
}
?>

</main>
</div>
</div>
</body>
</html>
