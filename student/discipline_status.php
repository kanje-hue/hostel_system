<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get discipline records
$records = $pdo->prepare("
    SELECT d.*, 
           CASE d.recorded_by_role
               WHEN 'matron' THEN 'Matron'
               WHEN 'patron' THEN 'Patron'
               WHEN 'admin' THEN 'Administration'
               ELSE d.recorded_by_role
           END as recorded_by_display
    FROM discipline_records d
    WHERE d.student_id = ?
    ORDER BY d.recorded_date DESC
");
$records->execute([$student['id']]);
$records = $records->fetchAll();

$status = $student['discipline_status'] ?? 'clear';
$profile_photo = $student['profile_photo'] ?? 'default.png';

$status_colors = [
    'clear' => '#00b894',
    'warning' => '#fdcb6e',
    'disciplinary' => '#e94560',
    'suspended' => '#6c5ce7',
    'expelled' => '#2d0a6b'
];
$status_color = $status_colors[$status] ?? '#00b894';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Discipline Status - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .status-hero {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 24px;
            padding: 40px;
            text-align: center;
            margin-bottom: 25px;
        }
        .status-hero .status-value {
            font-size: 42px;
            font-weight: 800;
            padding: 10px 30px;
            border-radius: 50px;
            background: <?php echo $status_color; ?>;
            display: inline-block;
            margin: 15px 0;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 24px;
        }
        .discipline-card {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 5px solid #e94560;
            box-shadow: var(--shadow-card);
        }
        .discipline-card.resolved { border-left-color: #00b894; opacity: 0.85; }
        .discipline-card.pending { border-left-color: #fdcb6e; }
        .discipline-card .title { font-size: 17px; font-weight: 700; margin-bottom: 8px; color: var(--text-primary); }
        .discipline-card .meta { font-size: 13px; color: var(--text-muted); margin-bottom: 10px; }
        .discipline-card .desc { font-size: 14px; color: var(--text-secondary); line-height: 1.6; margin-bottom: 10px; }
        .badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-active { background: #e94560; color: white; }
        .badge-pending { background: #fdcb6e; color: #333; }
        .badge-resolved { background: #00b894; color: white; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-disciplinary { background: #e94560; color: white; }
        .badge-suspension { background: #6c5ce7; color: white; }
        .badge-expulsion { background: #2d0a6b; color: white; }
        .badge-other { background: #6c757d; color: white; }
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: var(--bg-white);
            border-radius: 20px;
            box-shadow: var(--shadow-card);
        }
        .empty-state i {
            font-size: 60px;
            color: #00b894;
            margin-bottom: 15px;
        }
        .empty-state h3 { font-size: 22px; margin-bottom: 8px; color: var(--text-primary); }
        .empty-state p { color: var(--text-muted); }
        .pdf-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #0984e3;
            color: white;
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 13px;
            text-decoration: none;
            font-weight: 600;
        }
        .pdf-link:hover { background: #0770c4; }
        .info-banner {
            background: rgba(108,92,231,0.08);
            border-left: 4px solid var(--purple-main);
            padding: 14px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            color: var(--text-secondary);
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'discipline_status.php'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-user">
                    <div class="user-avatar"><img src="../uploads/profiles/<?php echo $profile_photo; ?>" alt="Profile" style="width:100%; height:100%; object-fit:cover; border-radius:50%;" onerror="this.src='../assets/images/default.png'"></div>
                    <div class="user-info"><div class="user-name"><?php echo htmlspecialchars($student['full_name']); ?></div><div class="user-email"><?php echo $student['reg_number']; ?></div></div>
                </div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Discipline Status</h1>
                    <p>Your conduct record and any disciplinary actions</p>
                </div>
                <div class="page-header-actions">
                    <a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
                </div>
            </div>

            <!-- Status Hero -->
            <div class="status-hero">
                <i class="fa-solid fa-balance-scale" style="font-size: 48px; opacity: 0.9;"></i>
                <div style="margin-top: 15px; font-size: 14px; opacity: 0.9;">Your Current Status</div>
                <div class="status-value"><?php echo ucfirst($status); ?></div>
                <div style="font-size: 14px; opacity: 0.9;">
                    <?php if ($status == 'clear'): ?>
                        You have no active disciplinary issues. Keep up the good conduct!
                    <?php elseif ($status == 'warning'): ?>
                        You have an active warning. Please review the details below.
                    <?php elseif ($status == 'disciplinary'): ?>
                        You have an active disciplinary case. Contact administration for details.
                    <?php elseif ($status == 'suspended'): ?>
                        Your account is suspended. Please contact administration immediately.
                    <?php elseif ($status == 'expelled'): ?>
                        You have been expelled from the hostel.
                    <?php endif; ?>
                </div>
            </div>

            <div class="info-banner">
                <i class="fa-solid fa-circle-info"></i>
                Discipline records are added by the Matron, Patron, or Administration. If you believe a record is incorrect, contact the hostel office.
            </div>

            <h3 style="margin-bottom: 15px;"><i class="fa-solid fa-list"></i> Discipline Records (<?php echo count($records); ?>)</h3>

            <?php if (count($records) > 0): ?>
                <?php foreach ($records as $r): ?>
                    <div class="discipline-card <?php echo $r['status']; ?>">
                        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                            <div class="title"><?php echo htmlspecialchars($r['title']); ?></div>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <span class="badge badge-<?php echo $r['letter_type']; ?>">
                                    <?php echo ucfirst($r['letter_type']); ?>
                                </span>
                                <span class="badge badge-<?php echo $r['status']; ?>">
                                    <?php echo ucfirst($r['status']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="meta">
                            <i class="fa-regular fa-calendar"></i>
                            Recorded on <?php echo date('F j, Y', strtotime($r['recorded_date'])); ?>
                            by <strong><?php echo $r['recorded_by_display']; ?></strong>
                        </div>
                        <div class="desc"><?php echo nl2br(htmlspecialchars($r['description'])); ?></div>
                        <?php if (!empty($r['letter_file'])): ?>
                            <a href="../uploads/discipline/<?php echo htmlspecialchars($r['letter_file']); ?>" target="_blank" class="pdf-link">
                                <i class="fa-solid fa-file-pdf"></i> View Official Letter
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($r['resolution_date']) && $r['status'] == 'resolved'): ?>
                            <div style="margin-top: 10px; font-size: 13px; color: #00b894;">
                                <i class="fa-solid fa-check-circle"></i> Resolved on <?php echo date('F j, Y', strtotime($r['resolution_date'])); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fa-solid fa-check-circle"></i>
                    <h3>Clean Record</h3>
                    <p>You have no discipline records. Keep up the excellent conduct!</p>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
    <script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
