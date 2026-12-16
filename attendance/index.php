<?php
// ============================================================
// ATTENDANCE SYSTEM — Parent Shell
// Combines the accordion sidebar (new) with the original
// fragment-inclusion pattern from ccm_attendance/index.php
// ============================================================

require_once __DIR__ . '/../config/attendance_boot.php';

// ── Route: which fragment to include? ──
$current_page = $_GET['page'] ?? 'charts_dashboard';

// ── Whitelist of allowed fragments (safety) ──
$allowed = [
    'attendance_summary',
    'group_performance',
    'charts_dashboard',
    'attendance_dashboard',
    'take_attendance',
    'groups_management',
    'groups_edit',
    'points_dashboard',
    'points_analytics',
    'points_reports',
    'attendance_reports',
    'reports',
    'attendance_performance_summary',
    'set_leaders',
    'award_points',
];
if (!in_array($current_page, $allowed, true)) {
    $current_page = 'charts_dashboard';
}

// ── Fragment path ──
$fragment = __DIR__ . '/pages/' . $current_page . '.php';
if (!file_exists($fragment)) {
    // Fall back to a page that IS there
    if (file_exists(__DIR__ . '/pages/charts_dashboard.php')) {
        $fragment = __DIR__ . '/pages/charts_dashboard.php';
        $current_page = 'charts_dashboard';
    }
}

// ── Page titles (matched to the accordion menu) ──
$titles = [
    'charts_dashboard' => 'Charts Dashboard',
    'reports' => 'Reports & Statistics',
    'charts_dashboard'               => 'Attendance Dashboard',
    'attendance_dashboard'           => 'Attendance Dashboard',
    'take_attendance'                => 'Take Attendance',
    'groups_management'              => 'Groups & Members',
    'groups_edit'                    => 'Create / Edit Groups',
    'points_dashboard'               => 'Points Dashboard',
    'points_analytics'               => 'Points Analytics',
    'points_reports'                 => 'Points Reports',
    'attendance_reports'             => 'Attendance Reports',
    'reports'                        => 'Reports',
    'attendance_performance_summary' => 'Attendance Performance Summary',
    'set_leaders'                    => 'Set Group Leaders',
    'award_points'                   => 'Award Points',
];
$page_title = $titles[$current_page] ?? 'Attendance';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — Attendance System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
            <style>
        /* Base page styles that fragments expect */
        body { margin: 0; font-family: 'Poppins', sans-serif; background: #f0eef5; color: #1a1a2e; }
        .as-main { padding: 30px 34px; max-width: 1400px; }

        /* Fragment-friendly utilities (mirrors what ccm_attendance/index.php provided) */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 4px 20px rgba(123,63,228,.08); display: flex; justify-content: space-between; align-items: center; }
        .stat-card h3 { font-size: 13px; text-transform: uppercase; color: #8888aa; font-weight: 600; margin: 0 0 6px; letter-spacing: .5px; }
        .stat-card .stat-number { font-size: 32px; font-weight: 800; color: #7b3fe4; line-height: 1; }
        .stat-icon { font-size: 26px; color: #7b3fe4; opacity: .25; }

        .activities-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .activity-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 20px rgba(123,63,228,.06); }
        .activity-title { display: flex; justify-content: space-between; align-items: center; font-weight: 600; color: #1a1a2e; margin-bottom: 10px; }

        .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; }
        .badge-success { background: #d1fae5; color: #065f46; }
        .badge-warning { background: #fed7aa; color: #92400e; }
        .badge-info    { background: #dbeafe; color: #1e40af; }

        .progress-bar { background: #e8e4f0; border-radius: 6px; height: 8px; overflow: hidden; }
        .progress-fill { background: linear-gradient(90deg,#7b3fe4,#b57bee); height: 100%; transition: width .4s; }

        .btn-primary, .action-btn {
            background: linear-gradient(135deg,#7b3fe4,#b57bee); color: #fff;
            padding: 10px 18px; border: none; border-radius: 10px;
            font-weight: 600; font-size: 14px; cursor: pointer; font-family: inherit;
            display: inline-flex; align-items: center; gap: 8px; text-decoration: none;
        }
        .btn-primary:hover, .action-btn:hover { opacity: .92; }

        table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(123,63,228,.06); margin-bottom: 20px; }
        th { background: #f5f3ff; color: #4a1a9e; padding: 14px; text-align: left; font-weight: 700; font-size: 13px; }
        td { padding: 12px 14px; border-bottom: 1px solid #f0eef5; }

        .card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 4px 20px rgba(123,63,228,.06); margin-bottom: 20px; }

        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 26px; flex-wrap: wrap; gap: 14px; }
        .page-header h1 { font-size: 26px; font-weight: 800; margin: 0; color: #1a1a2e; }
        .page-header p { margin: 4px 0 0; color: #8888aa; font-size: 14px; }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>

<?php $__active_page = $current_page; ?>
<div class="dashboard-shell">
    <?php $current_page = $__active_page; include __DIR__ . '/../includes/app_sidebar.php'; ?>
    <div class="main-content"><main class="page-content" style="padding:28px 34px;">
        <a href="/hostel_system/admin/dashboard.php" class="as-back" style="display:inline-flex;align-items:center;gap:8px;padding:8px 14px;margin-bottom:18px;border-radius:10px;background:#fff;color:#4b5563;text-decoration:none;font-size:13px;font-weight:500;box-shadow:0 2px 6px rgba(0,0,0,.05);">
            <i class="fa-solid fa-arrow-left"></i> Back to Hostel Dashboard
        </a>

        <div class="page-header">
            <div>
                <h1><?php echo htmlspecialchars($page_title); ?></h1>
            </div>
        </div>

        <?php
        // ── Include the fragment (original file, unmodified) ──
        if (file_exists($fragment)) {
            include $fragment;
        } else {
            echo '<div class="card"><p>This section is not yet available.</p></div>';
        }
        ?>
    </main>
</div>

<script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
