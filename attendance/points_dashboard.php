<?php
require_once __DIR__ . '/../config/attendance_boot.php';






$admin = getCurrentAdmin();

// Get total points statistics for dashboard
$total_points = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions")->fetch_assoc()['total'];
$total_bonus = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions WHERE points > 0")->fetch_assoc()['total'];
$total_minus = $conn->query("SELECT COALESCE(SUM(points), 0) as total FROM point_transactions WHERE points < 0")->fetch_assoc()['total'];

// Get outstanding students
$best_performers = $conn->query("
    SELECT s.id, s.first_name, s.last_name, g.name as group_name,
           COALESCE(sps.total_points, 0) as points
    FROM students s
    JOIN groups g ON s.group_id = g.id
    LEFT JOIN student_points_summary sps ON s.id = sps.student_id
    ORDER BY sps.total_points DESC
    LIMIT 5
");

$worst_performers = $conn->query("
    SELECT s.id, s.first_name, s.last_name, g.name as group_name,
           COALESCE(sps.total_points, 0) as points
    FROM students s
    JOIN groups g ON s.group_id = g.id
    LEFT JOIN student_points_summary sps ON s.id = sps.student_id
    ORDER BY sps.total_points ASC
    LIMIT 5
");

// Get group rankings
$group_ranking = $conn->query("
    SELECT g.id, g.name, COALESCE(gps.total_points, 0) as points,
           COALESCE(gps.week_points, 0) as week_points,
           COALESCE(gps.month_points, 0) as month_points
    FROM groups g
    LEFT JOIN group_points_summary gps ON g.id = gps.group_id
    ORDER BY gps.total_points DESC
");

// Get all groups for dropdown
$all_groups = $conn->query("SELECT id, name FROM groups");

// Get recent transactions
$recent = $conn->query("
    SELECT pt.*, pc.name as category_name, pc.type,
           s.first_name, s.last_name, g.name as group_name,
           u.username as awarded_by_name
    FROM point_transactions pt
    JOIN point_categories pc ON pt.category_id = pc.id
    LEFT JOIN students s ON pt.student_id = s.id
    LEFT JOIN groups g ON pt.group_id = g.id
    JOIN users u ON pt.awarded_by = u.id
    ORDER BY pt.awarded_at DESC
    LIMIT 10
");

$page = $_GET['page'] ?? 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Points System – Chuo Cha Maisha</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            background-color: #F8F9FA;
            font-family: 'Inter', sans-serif;
            color: #333333;
            min-height: 100vh;
            font-size: 18px;
        }
        h1 { font-size: 32px; font-weight: 700; }
        h2 { font-size: 28px; font-weight: 600; }
        h3 { font-size: 24px; font-weight: 600; }
        p, span, div, a, li, td, th { font-size: 18px; }
        label, input, select, button, textarea { font-size: 18px; font-family: 'Inter', sans-serif; }
        .small-text { font-size: 16px; }

        .header {
            background: #FFFFFF;
            padding: 20px 35px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #E5E7EB;
            position: sticky;
            top: 0;
            z-index: 100;
            flex-wrap: wrap;
            gap: 15px;
        }
        .header-logo {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            font-size: 26px;
            color: #1B2A4A;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .header-logo i { color: #2A9D8F; font-size: 32px; }
        .header-nav {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        .header-nav a {
            font-size: 17px;
            font-weight: 500;
            color: #6B7280;
            text-decoration: none;
            transition: color 0.2s;
            padding: 8px 14px;
            border-radius: 8px;
        }
        .header-nav a:hover { color: #2A9D8F; background: #F8F9FA; }
        .header-nav a.active { color: #2A9D8F; background: #F8F9FA; font-weight: 600; }
        
        .btn-award {
            color: #FFFFFF;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-weight: 500;
            font-size: 16px;
            cursor: pointer;
            transition: background 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-award.bonus { background: #10B981; }
        .btn-award.bonus:hover { background: #059669; }
        .btn-award.minus { background: #EF4444; }
        .btn-award.minus:hover { background: #dc2626; }
        .btn-manage-categories {
            color: #FFFFFF;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-weight: 500;
            font-size: 16px;
            cursor: pointer;
            transition: background 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #6B7280;
        }
        .btn-manage-categories:hover { background: #4B5563; }
        
        .btn-dashboard-return {
            color: #FFFFFF;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-weight: 500;
            font-size: 16px;
            cursor: pointer;
            transition: background 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #1B2A4A;
        }
        .btn-dashboard-return:hover { background: #0f1f3d; }

        .page-container { max-width: 1400px; margin: 0 auto; padding: 35px; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 28px; }
        .stat-card { background: #FFFFFF; border-radius: 14px; padding: 24px; text-align: center; border-left: 4px solid #2A9D8F; border: 1px solid #E5E7EB; }
        .stat-value { font-size: 36px; font-weight: 800; color: #1B2A4A; font-family: 'Poppins', sans-serif; }
        .stat-label { font-size: 16px; color: #6B7280; margin-top: 6px; font-weight: 600; }
        .card { background: #FFFFFF; border-radius: 14px; padding: 24px; border: 1px solid #E5E7EB; margin-bottom: 24px; }
        .card-title { font-family: 'Poppins', sans-serif; font-weight: 600; font-size: 22px; color: #1B2A4A; margin-bottom: 18px; display: flex; align-items: center; gap: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #F8F9FA; padding: 12px 14px; text-align: left; font-size: 15px; color: #6B7280; font-weight: 600; border-bottom: 2px solid #E5E7EB; }
        td { padding: 12px 14px; font-size: 17px; border-bottom: 1px solid #F8F9FA; }
        .points-positive { color: #10B981; font-weight: 600; }
        .points-negative { color: #EF4444; font-weight: 600; }
        .rank-badge { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; font-weight: 700; font-size: 15px; }
        .rank-1 { background: #F4A261; color: #FFFFFF; }
        .rank-2 { background: #E5E7EB; color: #333333; }
        .rank-3 { background: #D1D5DB; color: #333333; }
        .rank-other { background: #F8F9FA; color: #6B7280; }

        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal.open { display: flex; }
        .modal-content { background: #FFFFFF; border-radius: 16px; padding: 35px; max-width: 540px; width: 90%; max-height: 85vh; overflow-y: auto; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 18px; border-bottom: 2px solid #E5E7EB; }
        .modal-header h3 { font-family: 'Poppins', sans-serif; font-weight: 600; font-size: 24px; color: #1B2A4A; }
        .modal-close { background: none; border: none; font-size: 28px; cursor: pointer; color: #6B7280; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: 16px; font-weight: 600; color: #333333; margin-bottom: 6px; }
        .form-group select, .form-group input, .form-group textarea { width: 100%; padding: 12px 16px; border: 2px solid #E5E7EB; border-radius: 8px; font-size: 17px; }
        .form-group select:focus, .form-group input:focus, .form-group textarea:focus { outline: none; border-color: #2A9D8F; }
        .form-group textarea { resize: vertical; min-height: 70px; }
        .btn-submit { background: #2A9D8F; color: #FFFFFF; border: none; padding: 14px; border-radius: 8px; font-family: 'Inter', sans-serif; font-weight: 600; font-size: 18px; cursor: pointer; width: 100%; }
        .btn-submit:hover { background: #238276; }
        .btn-submit.minus { background: #EF4444; }
        .btn-submit.minus:hover { background: #dc2626; }
        .btn-submit.bonus { background: #10B981; }
        .btn-submit.bonus:hover { background: #059669; }
        .search-suggestions { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 2px solid #E5E7EB; border-radius: 8px; max-height: 250px; overflow-y: auto; z-index: 1001; display: none; margin-top: 4px; }
        .suggestion-item { padding: 12px 16px; cursor: pointer; border-bottom: 1px solid #F8F9FA; display: flex; justify-content: space-between; font-size: 17px; }
        .suggestion-item:hover { background: #F8F9FA; }

        @media (max-width: 768px) {
            .header { padding: 15px 20px; }
            .page-container { padding: 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .header-nav { gap: 10px; }
            .header-nav a { font-size: 15px; padding: 6px 10px; }
            .btn-award, .btn-manage-categories, .btn-dashboard-return { padding: 8px 16px; font-size: 14px; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/accordion-sidebar.css">
    <link rel="stylesheet" href="/hostel_system/assets/css/accordion-sidebar-override.css">
</head>
<body>

<?php $current_page = 'points_dashboard.php'; ?>
<div class="as-layout">
    <?php include __DIR__ . '/../includes/attendance_sidebar.php'; ?>
    <main class="as-main">
        <a href="/hostel_system/admin/dashboard.php" class="as-back">
            <i class="fa-solid fa-arrow-left"></i> Back to Hostel Dashboard
        </a>


    <!-- ===== HEADER ===== -->
    <header class="header">
        <div class="header-logo">
            <i class="fas fa-star-of-life"></i> Points System
        </div>
        <nav class="header-nav">
            <a href="points_dashboard.php" class="<?php echo $page == 'dashboard' ? 'active' : ''; ?>"><i class="fas fa-th-large"></i> Dashboard</a>
            <a href="points_dashboard.php?page=analytics" class="<?php echo $page == 'analytics' ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i> Analytics</a>
            <a href="points_dashboard.php?page=reports" class="<?php echo $page == 'reports' ? 'active' : ''; ?>"><i class="fas fa-file-alt"></i> Reports</a>
            <a href="points_dashboard.php?page=group_performance" class="<?php echo $page == 'group_performance' ? 'active' : ''; ?>"><i class="fas fa-chart-simple"></i> Group Performance</a>
            <a href="points_dashboard.php?page=attendance_summary" class="<?php echo $page == 'attendance_summary' ? 'active' : ''; ?>"><i class="fas fa-calendar-check"></i> Attendance Summary</a>
            
            <button class="btn-award bonus" onclick="openAwardModal('bonus')"><i class="fas fa-plus-circle"></i> Bonus</button>
            <button class="btn-award minus" onclick="openAwardModal('minus')"><i class="fas fa-minus-circle"></i> Minus</button>
            <button class="btn-manage-categories" onclick="openCategoryModal()"><i class="fas fa-cog"></i> Categories</button>
            <a href="index.php?page=attendance_dashboard" class="btn-dashboard-return"><i class="fas fa-arrow-left"></i> Attendance Dashboard</a>
        </nav>
    </header>

    <!-- ===== PAGE CONTENT ===== -->
    <div class="page-container">

    <?php
    if ($page == 'analytics') {
        include 'pages/points_analytics.php';
    } elseif ($page == 'reports') {
        include 'pages/points_reports.php';
    } elseif ($page == 'group_performance') {
        include 'pages/group_performance.php';
    } elseif ($page == 'attendance_summary') {
        include 'pages/attendance_summary.php';
    } else {
        // DASHBOARD
    ?>
    
    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?php echo abs($total_points); ?></div><div class="stat-label">Total Points</div></div>
        <div class="stat-card"><div class="stat-value" style="color:#10B981;">+<?php echo $total_bonus; ?></div><div class="stat-label">Total Bonus</div></div>
        <div class="stat-card"><div class="stat-value" style="color:#EF4444;"><?php echo $total_minus; ?></div><div class="stat-label">Total Minus</div></div>
        <div class="stat-card"><div class="stat-value" style="color:#2A9D8F;"><?php echo $total_bonus + $total_minus; ?></div><div class="stat-label">Net Points</div></div>
    </div>

    <!-- Outstanding Performers -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:24px; margin-bottom:24px;">
        <div class="card" style="border-left:4px solid #10B981;">
            <div class="card-title" style="color:#10B981;"><i class="fas fa-arrow-up"></i> Top Performers</div>
            <?php $rank = 1; while($p = $best_performers->fetch_assoc()): ?>
            <div style="display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #F8F9FA;">
                <span><strong>#<?php echo $rank++; ?></strong> <?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?> <span style="color:#6B7280; font-size:15px;">(<?php echo htmlspecialchars($p['group_name']); ?>)</span></span>
                <span class="points-positive">+<?php echo $p['points']; ?></span>
            </div>
            <?php endwhile; ?>
        </div>
        <div class="card" style="border-left:4px solid #EF4444;">
            <div class="card-title" style="color:#EF4444;"><i class="fas fa-arrow-down"></i> Needs Improvement</div>
            <?php $rank = 1; while($p = $worst_performers->fetch_assoc()): ?>
            <div style="display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #F8F9FA;">
                <span><strong>#<?php echo $rank++; ?></strong> <?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?> <span style="color:#6B7280; font-size:15px;">(<?php echo htmlspecialchars($p['group_name']); ?>)</span></span>
                <span class="points-negative"><?php echo $p['points']; ?></span>
            </div>
            <?php endwhile; ?>
        </div>
    </div>

    <!-- Group Rankings -->
    <div class="card">
        <div class="card-title"><i class="fas fa-trophy" style="color:#F4A261;"></i> Group Rankings</div>
        <table>
            <thead><tr><th>Rank</th><th>Group</th><th>Total Points</th><th>This Week</th><th>This Month</th></tr></thead>
            <tbody>
                <?php $rank = 1; while($g = $group_ranking->fetch_assoc()): ?>
                <tr>
                    <td><span class="rank-badge rank-<?php echo $rank <= 3 ? $rank : 'other'; ?>"><?php echo $rank++; ?></span></td>
                    <td><strong><?php echo htmlspecialchars($g['name']); ?></strong></td>
                    <td class="points-positive"><?php echo number_format($g['points']); ?></td>
                    <td><?php echo number_format($g['week_points']); ?></td>
                    <td><?php echo number_format($g['month_points']); ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <!-- Recent Activity -->
    <div class="card">
        <div class="card-title"><i class="fas fa-history" style="color:#2A9D8F;"></i> Recent Activity</div>
        <?php $has = false; while($t = $recent->fetch_assoc()): $has = true; $is_bonus = $t['points'] > 0; ?>
        <div style="display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #F8F9FA;">
            <div>
                <strong><?php echo $t['student_id'] ? $t['first_name'] . ' ' . $t['last_name'] : ($t['group_name'] ? 'Group: ' . $t['group_name'] : 'N/A'); ?></strong>
                <span style="color:#6B7280; font-size:15px; margin-left:8px;"><?php echo $t['category_name']; ?></span>
                <br><span style="font-size:14px; color:#6B7280;"><?php echo date('M d, h:i A', strtotime($t['awarded_at'])); ?></span>
            </div>
            <span class="<?php echo $is_bonus ? 'points-positive' : 'points-negative'; ?>"><?php echo $is_bonus ? '+' : ''; ?><?php echo $t['points']; ?></span>
        </div>
        <?php endwhile; if(!$has): ?>
        <div style="text-align:center; padding:40px; color:#6B7280; font-size:18px;">No transactions yet</div>
        <?php endif; ?>
    </div>

    <?php } // end dashboard ?>

    </div>

    <!-- ===== AWARD POINTS MODAL ===== -->
    <div id="awardModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle"><i class="fas fa-gift" style="color:#2A9D8F;"></i> Award Points</h3>
                <button class="modal-close" onclick="closeAwardModal()">&times;</button>
            </div>
            <form id="pointsForm" method="POST" action="#">
                <div class="form-group">
                    <label>Recipient Type</label>
                    <select name="recipient_type" id="recipient_type" required>
                        <option value="">Select Type</option>
                        <option value="student">Individual Student</option>
                        <option value="group">Whole Group</option>
                    </select>
                </div>
                <div class="form-group" id="studentSelectGroup" style="display:none;">
                    <label>Search Student</label>
                    <div style="position:relative;">
                        <input type="text" id="studentSearch" placeholder="Type name..." autocomplete="off">
                        <div id="studentSuggestions" class="search-suggestions"></div>
                    </div>
                    <input type="hidden" name="student_id" id="selectedStudentId">
                    <div id="selectedStudentDisplay" style="margin-top:8px; padding:8px 12px; background:#F8F9FA; border-radius:6px; display:none;">
                        <span id="selectedStudentName"></span>
                        <span id="selectedStudentInfo" style="color:#6B7280; margin-left:8px;"></span>
                        <button type="button" onclick="clearStudentSelection()" style="background:#EF4444; color:white; border:none; border-radius:4px; padding:2px 8px; cursor:pointer;">✕</button>
                    </div>
                </div>
                <div class="form-group" id="groupSelectGroup" style="display:none;">
                    <label>Select Group</label>
                    <select name="group_id" id="group_select_points">
                        <option value="">Select Group</option>
                        <?php while($g = $all_groups->fetch_assoc()): ?>
                            <option value="<?php echo $g['id']; ?>"><?php echo htmlspecialchars($g['name']); ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category_id" id="category_select" required>
                        <option value="">Select Category</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Points (max 8 for individuals, 100 for groups)</label>
                    <input type="number" name="points" id="points_value" placeholder="Leave empty for default" min="1" max="8">
                </div>
                <div class="form-group">
                    <label>Reason (optional)</label>
                    <textarea name="reason" id="reason" placeholder="Why are you awarding these points?"></textarea>
                </div>
                <button type="submit" class="btn-submit" id="submitBtn"><i class="fas fa-save"></i> Award Points</button>
            </form>
        </div>
    </div>

    <!-- ===== CATEGORY MODAL ===== -->
    <div id="categoryModal" class="modal">
        <div class="modal-content">
            <div class="modal-header"><h3><i class="fas fa-tag" style="color:#2A9D8F;"></i> Manage Categories</h3><button class="modal-close" onclick="closeCategoryModal()">&times;</button></div>
            <div style="background:#F8F9FA; padding:16px; border-radius:8px; margin-bottom:16px;">
                <h4 style="font-size:18px; font-weight:600; margin-bottom:12px;"><i class="fas fa-plus-circle" style="color:#2A9D8F;"></i> Add Category</h4>
                <form id="categoryForm">
                    <input type="hidden" id="category_id" value="0">
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="font-size:14px;">Name</label>
                            <input type="text" id="category_name" placeholder="e.g. Volunteering" style="font-size:16px; padding:10px 14px;">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="font-size:14px;">Type</label>
                            <select id="category_type_select" style="font-size:16px; padding:10px 14px;">
                                <option value="bonus">Bonus (+)</option>
                                <option value="minus">Minus (-)</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="font-size:14px;">Points</label>
                            <input type="number" id="category_points" placeholder="5" min="1" max="8" style="font-size:16px; padding:10px 14px;">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="font-size:14px;">Max Points</label>
                            <input type="number" id="category_max_points" placeholder="8" min="1" max="8" value="8" style="font-size:16px; padding:10px 14px;">
                        </div>
                    </div>
                    <button type="submit" class="btn-submit" style="margin-top:12px; font-size:17px; padding:12px;"><i class="fas fa-plus-circle"></i> Add Category</button>
                </form>
            </div>
            <div id="categoryList" style="max-height:250px; overflow-y:auto;"></div>
        </div>
    </div>

    <script>
        let currentAwardType = 'bonus';

        // ===== OPEN AWARD MODAL =====
        function openAwardModal(type) {
            currentAwardType = type || 'bonus';
            document.getElementById('awardModal').classList.add('open');
            
            const modalTitle = document.getElementById('modalTitle');
            const submitBtn = document.getElementById('submitBtn');
            
            if (type === 'bonus') {
                modalTitle.innerHTML = '<i class="fas fa-plus-circle" style="color:#10B981;"></i> Award Bonus Points';
                submitBtn.className = 'btn-submit bonus';
                submitBtn.innerHTML = '<i class="fas fa-plus-circle"></i> Award Bonus Points';
            } else {
                modalTitle.innerHTML = '<i class="fas fa-minus-circle" style="color:#EF4444;"></i> Award Minus Points';
                submitBtn.className = 'btn-submit minus';
                submitBtn.innerHTML = '<i class="fas fa-minus-circle"></i> Award Minus Points';
            }
            
            // Load categories
            loadCategories(type);
            
            // Reset form
            document.getElementById('studentSearch').value = '';
            document.getElementById('selectedStudentId').value = '';
            document.getElementById('selectedStudentDisplay').style.display = 'none';
            document.getElementById('studentSuggestions').style.display = 'none';
            document.getElementById('recipient_type').value = '';
            document.getElementById('studentSelectGroup').style.display = 'none';
            document.getElementById('groupSelectGroup').style.display = 'none';
            document.getElementById('points_value').value = '';
            document.getElementById('reason').value = '';
        }

        function closeAwardModal() { 
            document.getElementById('awardModal').classList.remove('open'); 
        }

        function closeCategoryModal() { 
            document.getElementById('categoryModal').classList.remove('open'); 
        }

        // Close modal on outside click
        document.getElementById('awardModal').addEventListener('click', function(e) { 
            if (e.target === this) closeAwardModal(); 
        });
        document.getElementById('categoryModal').addEventListener('click', function(e) { 
            if (e.target === this) closeCategoryModal(); 
        });

        // ===== LOAD CATEGORIES =====
        function loadCategories(type) {
            fetch('api/get_point_categories.php?type=' + type)
                .then(r => r.json())
                .then(cats => {
                    const select = document.getElementById('category_select');
                    select.innerHTML = '<option value="">Select Category</option>';
                    cats.forEach(c => {
                        const sign = c.type === 'bonus' ? '+' : '';
                        select.innerHTML += '<option value="' + c.id + '" data-default="' + c.default_points + '">' + c.name + ' (' + sign + c.default_points + ' pts)</option>';
                    });
                })
                .catch(err => {
                    console.error('Error loading categories:', err);
                });
        }

        // ===== RECIPIENT TYPE =====
        document.getElementById('recipient_type').addEventListener('change', function() {
            const type = this.value;
            document.getElementById('studentSelectGroup').style.display = type === 'student' ? 'block' : 'none';
            document.getElementById('groupSelectGroup').style.display = type === 'group' ? 'block' : 'none';
            if (type === 'student') {
                document.getElementById('studentSearch').focus();
                document.getElementById('points_value').max = 8;
            } else if (type === 'group') {
                document.getElementById('points_value').max = 100;
            }
        });

        // ===== STUDENT SEARCH =====
        document.getElementById('studentSearch').addEventListener('input', function() {
            const q = this.value;
            if (q.length < 2) { 
                document.getElementById('studentSuggestions').style.display = 'none'; 
                return; 
            }
            
            fetch('api/search_students.php?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    if (data.length > 0) {
                        document.getElementById('studentSuggestions').style.display = 'block';
                        document.getElementById('studentSuggestions').innerHTML = data.map(s => 
                            '<div class="suggestion-item" onclick="selectStudent(' + s.id + ', \'' + s.first_name + ' ' + s.last_name + '\', \'' + s.group_name + ' - ' + s.class_name + '\')">' +
                                '<span>' + s.first_name + ' ' + s.last_name + '</span>' +
                                '<span style="color:#6B7280; font-size:15px;">' + s.group_name + ' - ' + s.class_name + '</span>' +
                            '</div>'
                        ).join('');
                    } else {
                        document.getElementById('studentSuggestions').style.display = 'none';
                    }
                })
                .catch(err => {
                    console.error('Error searching students:', err);
                });
        });

        function selectStudent(id, name, info) {
            document.getElementById('selectedStudentId').value = id;
            document.getElementById('selectedStudentName').textContent = name;
            document.getElementById('selectedStudentInfo').textContent = info;
            document.getElementById('selectedStudentDisplay').style.display = 'block';
            document.getElementById('studentSuggestions').style.display = 'none';
            document.getElementById('studentSearch').value = name;
        }

        function clearStudentSelection() {
            document.getElementById('selectedStudentId').value = '';
            document.getElementById('selectedStudentDisplay').style.display = 'none';
            document.getElementById('studentSearch').value = '';
            document.getElementById('studentSearch').focus();
        }

        // ===== CATEGORY SELECT =====
        document.getElementById('category_select').addEventListener('change', function() {
            const option = this.options[this.selectedIndex];
            const defaultPoints = option.dataset.default || 0;
            document.getElementById('points_value').placeholder = 'Default: ' + defaultPoints + ' pts';
        });

        // ===== FORM SUBMIT =====
        document.getElementById('pointsForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Get form values
            const recipientType = document.getElementById('recipient_type').value;
            const studentId = document.getElementById('selectedStudentId').value || null;
            const groupId = document.getElementById('group_select_points').value || null;
            const categoryId = document.getElementById('category_select').value;
            const points = document.getElementById('points_value').value || null;
            const reason = document.getElementById('reason').value || '';

            // Validate
            if (!recipientType) {
                alert('Please select a recipient type');
                return;
            }

            if (recipientType === 'student' && !studentId) {
                alert('Please search and select a student');
                return;
            }

            if (recipientType === 'group' && !groupId) {
                alert('Please select a group');
                return;
            }

            if (!categoryId) {
                alert('Please select a category');
                return;
            }

            // Build data
            const data = {
                recipient_type: recipientType,
                student_id: studentId,
                group_id: groupId,
                category_id: categoryId,
                points: points,
                reason: reason
            };

            console.log('Sending data:', data);

            // Send request
            fetch('api/add_points.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(res => {
                console.log('Response:', res);
                if (res.success) {
                    alert('✅ Points awarded successfully! ' + (res.points > 0 ? '+' : '') + res.points + ' points');
                    closeAwardModal();
                    window.location.reload();
                } else {
                    alert('❌ Error: ' + (res.error || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error('Error:', err);
                alert('❌ Error: ' + err.message);
            });
        });

        // ===== CATEGORY MANAGEMENT =====
        function openCategoryModal() {
            document.getElementById('categoryModal').classList.add('open');
            loadCategoryList();
            document.getElementById('category_id').value = 0;
            document.getElementById('category_name').value = '';
            document.getElementById('category_points').value = '';
            document.getElementById('category_max_points').value = 8;
            document.getElementById('category_type_select').value = 'bonus';
        }

        function loadCategoryList() {
            fetch('api/get_all_categories.php')
                .then(r => r.json())
                .then(cats => {
                    const container = document.getElementById('categoryList');
                    if (cats.length === 0) { 
                        container.innerHTML = '<p style="text-align:center; color:#6B7280; padding:20px;">No categories yet</p>'; 
                        return; 
                    }
                    container.innerHTML = cats.map(c => 
                        '<div style="display:flex; justify-content:space-between; align-items:center; padding:10px 14px; border-bottom:1px solid #E5E7EB;">' +
                            '<div>' +
                                '<span style="font-weight:600; font-size:17px;">' + c.name + '</span>' +
                                '<span style="color:#6B7280; font-size:15px; margin-left:10px;">' + (c.type === 'bonus' ? '+' : '-') + c.default_points + ' pts</span>' +
                            '</div>' +
                            '<div style="display:flex; gap:8px;">' +
                                '<button onclick="editCategory(' + c.id + ', \'' + c.name + '\', ' + c.default_points + ', \'' + c.type + '\')" style="background:#F4A261; color:white; border:none; border-radius:4px; padding:6px 12px; cursor:pointer; font-size:14px;"><i class="fas fa-edit"></i></button>' +
                                '<button onclick="deleteCategory(' + c.id + ', \'' + c.name + '\')" style="background:#EF4444; color:white; border:none; border-radius:4px; padding:6px 12px; cursor:pointer; font-size:14px;"><i class="fas fa-trash"></i></button>' +
                            '</div>' +
                        '</div>'
                    ).join('');
                })
                .catch(err => {
                    console.error('Error loading categories:', err);
                });
        }

        function editCategory(id, name, points, type) {
            document.getElementById('category_id').value = id;
            document.getElementById('category_name').value = name;
            document.getElementById('category_points').value = points;
            document.getElementById('category_max_points').value = 8;
            document.getElementById('category_type_select').value = type;
            document.getElementById('categoryForm').querySelector('button').innerHTML = '<i class="fas fa-save"></i> Update Category';
        }

        function deleteCategory(id, name) {
            if (!confirm('Delete "' + name + '"? This cannot be undone if there are transactions.')) return;
            fetch('api/delete_category.php', { 
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' }, 
                body: JSON.stringify({ id: id }) 
            })
            .then(r => r.json())
            .then(res => { 
                if (res.success) { 
                    alert('Deleted!'); 
                    loadCategoryList(); 
                } else { 
                    alert('Error: ' + (res.error || 'Unknown error')); 
                } 
            });
        }

        document.getElementById('categoryForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const id = document.getElementById('category_id').value;
            const type = document.getElementById('category_type_select').value;
            const name = document.getElementById('category_name').value.trim();
            const points = parseInt(document.getElementById('category_points').value);
            const maxPoints = parseInt(document.getElementById('category_max_points').value) || 8;
            
            if (!name || !points) { 
                alert('Please fill in all fields'); 
                return; 
            }
            
            const url = id > 0 ? 'api/update_category.php' : 'api/add_category.php';
            const data = { name: name, type: type, points: points, max_points: maxPoints };
            if (id > 0) data.id = id;
            
            fetch(url, { 
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' }, 
                body: JSON.stringify(data) 
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) { 
                    alert('Category saved!'); 
                    loadCategoryList(); 
                    document.getElementById('category_name').value = ''; 
                    document.getElementById('category_points').value = ''; 
                    document.getElementById('categoryForm').querySelector('button').innerHTML = '<i class="fas fa-plus-circle"></i> Add Category'; 
                } else { 
                    alert('Error: ' + (res.error || 'Unknown error')); 
                }
            });
        });
    </script>

<script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
    </main>
</div>
</body>
</html>
