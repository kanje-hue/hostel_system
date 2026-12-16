<?php
// ============================================================
// LEADER — Group Performance
// Reuses the exact same fragment the admin sees.
// The fragment itself detects student+leader and locks to their group.
// No admin tabs, no group picker.
// ============================================================

require_once __DIR__ . '/../../config/auth_check.php';
protectPage('student');
require_once __DIR__ . '/_leader_guard.php';       // ensures student is a leader
require_once __DIR__ . '/../../config/attendance_boot.php';

$current_page = 'group_performance';
$page_title   = 'My Group Performance';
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
/* Support styles the fragment expects */
.page-content { padding: 28px 34px; max-width: none !important; width: 100% !important; }
.main-content { max-width: none !important; width: 100% !important; flex: 1 !important; min-width: 0 !important; }
.dashboard-shell { display: flex !important; width: 100% !important; min-height: 100vh; }

/* Make sure the fragment's own containers fill the space */
.table-container,
.card { max-width: none !important; }
.page-header { margin-bottom: 22px; }
.page-header h1 { font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0 0 6px; }

.stat-card { background: var(--bg-white); border-radius: 16px; padding: 20px; box-shadow: var(--shadow-card); text-align: center; }
.stat-card .stat-value { font-size: 32px; font-weight: 800; color: var(--purple-main); line-height: 1; }
.stat-card .stat-label { font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .5px; margin-top: 8px; }

.card { background: var(--bg-white); border-radius: 16px; padding: 22px; box-shadow: var(--shadow-card); margin-bottom: 20px; }
.card-title { font-size: 18px; font-weight: 700; color: var(--text-primary); margin-bottom: 16px; display: flex; align-items: center; gap: 10px; }

/* ── Full-width override for the fragment's outer 1400px cap ── */
.leader-gp-fullwidth,
.leader-gp-fullwidth > div,
.leader-gp-fullwidth > div > div {
    max-width: none !important;
    width: 100% !important;
}
.leader-gp-fullwidth > div {
    margin: 0 !important;
}
.leader-gp-fullwidth * {
    max-width: 100%;
}

table { width: 100%; border-collapse: collapse; }
th { text-align: left; padding: 11px 12px; background: var(--purple-pale); color: var(--purple-dark); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
td { padding: 12px; border-bottom: 1px solid var(--border-color); font-size: 14px; color: var(--text-primary); }
tr:last-child td { border-bottom: none; }
tr:hover td { background: var(--purple-pale); }

.points-positive { color: #10b981; font-weight: 700; }
.points-negative { color: #ef4444; font-weight: 700; }

/* Ensure the fragment's own inline cards look right in this layout */
.table-container { background: var(--bg-white); border-radius: 16px; padding: 22px; box-shadow: var(--shadow-card); margin-bottom: 20px; }
.table-container table { width: 100%; }
</style>
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__ . '/../../includes/app_sidebar.php'; ?>
<div class="main-content">
<header class="topbar"></header>
<main class="page-content">

<?php
// The fragment lives two levels up. Load it here. It contains all the
// role detection and (because we're a student) forces the leader's group.
echo '<div class="leader-gp-fullwidth">';
$__frag = __DIR__ . '/../../attendance/pages/group_performance.php';
if (file_exists($__frag)) {
    include $__frag;
} else {
    echo '<div class="card"><p style="color:var(--text-muted)">Group performance data is not available.</p></div>';
}
echo '</div>';
?>

</main>
</div>
</div>
</body>
</html>
