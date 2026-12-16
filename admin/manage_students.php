<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Build query based on search and filter
$query = "SELECT s.*, u.username, u.email, r.room_number, r.floor 
          FROM students s 
          JOIN users u ON s.user_id = u.id 
          LEFT JOIN rooms r ON s.room_id = r.id 
          WHERE 1=1";
$params = [];

if(!empty($search)) {
    $query .= " AND (s.full_name LIKE ? OR s.reg_number LIKE ? OR s.national_id LIKE ? OR s.phone LIKE ?)";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param, $search_param];
}

if($filter == 'blocked') {
    $query .= " AND s.is_blocked = 1";
} elseif($filter == 'active') {
    $query .= " AND s.is_blocked = 0";
} elseif($filter == 'no_room') {
    $query .= " AND s.room_id IS NULL";
} elseif($filter == 'health') {
    $query .= " AND s.has_health_complications = 'yes'";
} elseif($filter == 'disability') {
    $query .= " AND s.physical_disability = 'yes'";
}

$query .= " ORDER BY s.id DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Students - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .filter-buttons { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
        .filter-btn { padding: 8px 20px; border-radius: 30px; background: var(--bg-page); border: 1px solid var(--border-color); cursor: pointer; }
        .filter-btn.active { background: var(--grad-dark); color: white; border: none; }
        .student-card { background: var(--bg-white); border-radius: 20px; padding: 20px; margin-bottom: 15px; box-shadow: var(--shadow-card); transition: transform 0.2s; }
        .student-card:hover { transform: translateX(5px); }
        .student-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 15px; }
        .student-name { font-size: 18px; font-weight: 700; }
        .student-reg { color: var(--text-muted); font-size: 12px; }
        .student-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin: 15px 0; padding: 15px 0; border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); }
        .student-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .badge-health { background: #e94560; color: white; }
        .badge-disability { background: #6c5ce7; color: white; }
        .badge-blocked { background: #dc3545; color: white; }
        .search-section { display: flex; gap: 15px; margin-bottom: 25px; flex-wrap: wrap; }
        .search-section input { flex: 1; padding: 12px; border: 1px solid var(--border-color); border-radius: 12px; background: var(--bg-page); color: var(--text-primary); }
        .search-section button { padding: 12px 25px; background: var(--grad-dark); color: white; border: none; border-radius: 12px; cursor: pointer; }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'view_students'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
    <div class="main-content">
        <header class="topbar"><?php /* include topbar */ ?></header>
        <main class="page-content">
            <div class="page-header"><div class="page-header-left"><h1>Manage Students</h1><p>View, search, and manage all students</p></div>
            <div class="page-header-actions"><a href="add_student.php" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Student</a></div></div>
            
            <!-- Search Box -->
            <div class="search-section">
                <form method="GET" action="" style="display: flex; gap: 15px; width: 100%; flex-wrap: wrap;">
                    <input type="text" name="search" placeholder="Search by name, registration number, national ID, or phone..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                    <?php if($search): ?><a href="manage_students.php" class="btn-outline">Clear</a><?php endif; ?>
                </form>
            </div>
            
            <!-- Filter Buttons -->
            <div class="filter-buttons">
                <a href="?<?php echo $search ? 'search='.urlencode($search).'&' : ''; ?>filter=all" class="filter-btn <?php echo $filter=='all'?'active':''; ?>">All Students</a>
                <a href="?<?php echo $search ? 'search='.urlencode($search).'&' : ''; ?>filter=active" class="filter-btn <?php echo $filter=='active'?'active':''; ?>">Active</a>
                <a href="?<?php echo $search ? 'search='.urlencode($search).'&' : ''; ?>filter=blocked" class="filter-btn <?php echo $filter=='blocked'?'active':''; ?>">Blocked</a>
                <a href="?<?php echo $search ? 'search='.urlencode($search).'&' : ''; ?>filter=no_room" class="filter-btn <?php echo $filter=='no_room'?'active':''; ?>">No Room Assigned</a>
                <a href="?<?php echo $search ? 'search='.urlencode($search).'&' : ''; ?>filter=health" class="filter-btn <?php echo $filter=='health'?'active':''; ?>">Health Complications</a>
                <a href="?<?php echo $search ? 'search='.urlencode($search).'&' : ''; ?>filter=disability" class="filter-btn <?php echo $filter=='disability'?'active':''; ?>">Physical Disability</a>
            </div>
            
            <!-- Results Count -->
            <p style="margin-bottom: 20px;">Found <strong><?php echo count($students); ?></strong> student(s)</p>
            
            <!-- Student Cards -->
            <?php if(count($students) > 0): ?>
                <?php foreach($students as $student): ?>
                <div class="student-card">
                    <div class="student-header">
                        <div>
                            <span class="student-name"><?php echo htmlspecialchars($student['full_name']); ?></span>
                            <span class="student-reg">(<?php echo $student['reg_number']; ?>)</span>
                        </div>
                        <div>
                            <?php if($student['has_health_complications'] == 'yes'): ?>
                                <span class="badge badge-health">🏥 Health Alert</span>
                            <?php endif; ?>
                            <?php if($student['physical_disability'] == 'yes'): ?>
                                <span class="badge badge-disability">♿ Disability</span>
                            <?php endif; ?>
                            <?php if($student['is_blocked'] == 1): ?>
                                <span class="badge badge-blocked">🚫 Blocked</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="student-details">
                        <div><i class="fa-solid fa-id-card"></i> <strong>National ID:</strong> <?php echo $student['national_id']; ?></div>
                        <div><i class="fa-solid fa-phone"></i> <strong>Phone:</strong> <?php echo $student['phone'] ?: 'N/A'; ?></div>
                        <div><i class="fa-solid fa-envelope"></i> <strong>Email:</strong> <?php echo $student['email']; ?></div>
                        <div><i class="fa-solid fa-user-tie"></i> <strong>Guardian:</strong> <?php echo htmlspecialchars($student['guardian_name']); ?> (<?php echo $student['guardian_phone']; ?>)</div>
                        <div><i class="fa-solid fa-bed"></i> <strong>Room:</strong> <?php echo $student['room_number'] ?? 'Not Assigned'; ?> <?php echo $student['floor'] ? '('.$student['floor'].' Floor)' : ''; ?></div>
                        <div><i class="fa-solid fa-venus-mars"></i> <strong>Gender:</strong> <?php echo ucfirst($student['gender']); ?></div>
                    </div>
                    
                    <div class="student-actions">
                        <a href="view_student.php?id=<?php echo $student['id']; ?>" class="btn-primary"><i class="fa-solid fa-eye"></i> View Full Profile</a>
                        <a href="edit_student.php?id=<?php echo $student['id']; ?>" class="btn-outline"><i class="fa-solid fa-edit"></i> Edit</a>
                        <?php if($student['room_id']): ?>
                            <a href="assign_room.php?id=<?php echo $student['id']; ?>" class="btn-outline"><i class="fa-solid fa-bed"></i> Change Room</a>
                        <?php else: ?>
                            <a href="assign_room.php?id=<?php echo $student['id']; ?>" class="btn-primary"><i class="fa-solid fa-bed"></i> Assign Room</a>
                        <?php endif; ?>
                        <?php if($student['is_blocked'] == 1): ?>
                            <a href="block_student.php?id=<?php echo $student['id']; ?>&action=unblock" class="btn-success" onclick="return confirm('Unblock this student?')"><i class="fa-solid fa-check"></i> Unblock</a>
                        <?php else: ?>
                            <a href="block_student.php?id=<?php echo $student['id']; ?>&action=block" class="btn-danger" onclick="return confirm('Block this student?')"><i class="fa-solid fa-ban"></i> Block</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="analytics-card" style="text-align: center; padding: 50px;">
                    <i class="fa-solid fa-users fa-3x" style="color: var(--text-muted);"></i>
                    <p style="margin-top: 15px;">No students found matching your criteria.</p>
                    <a href="add_student.php" class="btn-primary" style="margin-top: 15px; display: inline-block;">Add New Student</a>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>