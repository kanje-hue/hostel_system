<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('matron');

// Check table exists
$table_exists = false;
try {
    $pdo->query("SELECT 1 FROM discipline_records LIMIT 1");
    $table_exists = true;
} catch(PDOException $e) {
    $table_exists = false;
}

$message = '';
$error = '';

// Handle Add Discipline
if(isset($_POST['add_discipline']) && $table_exists) {
    $student_id = $_POST['student_id'];
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $letter_type = $_POST['letter_type'];
    $status = $_POST['status'];
    $file_name = null;
    
    if(isset($_FILES['letter_file']) && $_FILES['letter_file']['error'] == 0) {
        $upload_dir = '../uploads/discipline/';
        if(!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $file_name = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $_FILES['letter_file']['name']);
        move_uploaded_file($_FILES['letter_file']['tmp_name'], $upload_dir . $file_name);
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO discipline_records (
            student_id, title, description, letter_file, letter_type, status,
            recorded_by, recorded_by_role, recorded_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE())
    ");
    $stmt->execute([$student_id, $title, $description, $file_name, $letter_type, $status, $_SESSION['user_id'], 'matron']);
    
    $pdo->prepare("UPDATE students SET discipline_status = ? WHERE id = ?")->execute([$status, $student_id]);
    
    $message = 'Discipline record added successfully!';
    header('Location: discipline_full.php?msg=' . urlencode($message));
    exit();
}

// Handle Resolve
if(isset($_GET['resolve']) && $table_exists) {
    $id = (int)$_GET['id'];
    $pdo->prepare("UPDATE discipline_records SET status = 'resolved', resolution_date = CURDATE() WHERE id = ?")->execute([$id]);
    $message = 'Record resolved!';
    header('Location: discipline_full.php?msg=' . urlencode($message));
    exit();
}

// Handle Delete
if(isset($_GET['delete']) && $table_exists) {
    $id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT letter_file FROM discipline_records WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch();
    if($record && $record['letter_file']) {
        @unlink('../uploads/discipline/' . $record['letter_file']);
    }
    $pdo->prepare("DELETE FROM discipline_records WHERE id = ?")->execute([$id]);
    $message = 'Record deleted!';
    header('Location: discipline_full.php?msg=' . urlencode($message));
    exit();
}

// Get data
$records = [];
$students = [];
$students_with_discipline = [];

if($table_exists) {
    try {
        $records = $pdo->query("
            SELECT d.*, s.full_name, s.reg_number, s.room_number, u.username as recorded_by_name
            FROM discipline_records d
            JOIN students s ON d.student_id = s.id
            JOIN users u ON d.recorded_by = u.id
            ORDER BY d.recorded_date DESC
        ")->fetchAll();
        
        $students = $pdo->query("SELECT id, full_name, reg_number FROM students ORDER BY full_name")->fetchAll();
        
        $students_with_discipline = $pdo->query("
            SELECT s.id, s.full_name, s.reg_number, s.room_number, s.discipline_status,
                   COUNT(d.id) as total_records
            FROM students s
            JOIN discipline_records d ON s.id = d.student_id
            GROUP BY s.id
            ORDER BY s.full_name
        ")->fetchAll();
    } catch(PDOException $e) {
        $error = "Error loading data: " . $e->getMessage();
    }
}

if(isset($_GET['msg'])) {
    $message = $_GET['msg'];
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Discipline - Matron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { background: var(--bg-page); font-family: 'Poppins', sans-serif; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .card { background: var(--bg-white); border-radius: 16px; padding: 20px; margin-bottom: 20px; box-shadow: var(--shadow-card); }
        .btn-primary { background: #6c5ce7; color: white; padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; }
        .btn-success { background: #00b894; color: white; padding: 5px 12px; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; }
        .btn-danger { background: #e94560; color: white; padding: 5px 12px; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; }
        .btn-pdf { background: #0984e3; color: white; padding: 4px 10px; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; text-decoration: none; display: inline-block; }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-active { background: #e94560; color: white; }
        .badge-resolved { background: #00b894; color: white; }
        .badge-pending { background: #fdcb6e; color: #333; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-disciplinary { background: #e94560; color: white; }
        .badge-suspended { background: #6c5ce7; color: white; }
        .badge-expelled { background: #2d0a6b; color: white; }
        .student-item { padding: 15px; margin-bottom: 15px; background: var(--bg-white); border-radius: 12px; border-left: 4px solid #e94560; }
        .student-item.clear { border-left-color: #00b894; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 12px; background: #6c5ce7; color: white; }
        td { padding: 12px; border-bottom: 1px solid #ddd; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: white; border-radius: 20px; padding: 30px; width: 90%; max-width: 500px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; }
        .tab-btn { padding: 10px 20px; border: 1px solid #ddd; background: transparent; cursor: pointer; border-radius: 8px; margin-right: 10px; font-weight: 600; }
        .tab-btn.active { background: #6c5ce7; color: white; border-color: #6c5ce7; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        @media (max-width: 768px) { .modal-content { width: 95%; } }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="container">
                <?php if(!$table_exists): ?>
                    <div class="alert alert-danger">
                        <strong>Error:</strong> The discipline_records table does not exist. Please run the SQL setup.
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <div><h1>Discipline Management</h1><p>Manage student discipline records</p></div>
                    <div>
                        <button class="btn-primary" onclick="document.getElementById('addModal').style.display='flex'"><i class="fa-solid fa-plus"></i> Add Record</button>
                    </div>
                </div>

                <?php if($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
                <?php if($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

                <?php if($table_exists): ?>
                <div style="margin-bottom:20px;">
                    <button class="tab-btn active" onclick="showTab('students')" id="tabStudentsBtn">Students with Records</button>
                    <button class="tab-btn" onclick="showTab('records')" id="tabRecordsBtn">All Records</button>
                </div>

                <div id="tabStudents">
                    <?php if(count($students_with_discipline) > 0): ?>
                        <?php foreach($students_with_discipline as $s): ?>
                        <div class="student-item <?php echo $s['discipline_status'] == 'clear' ? 'clear' : ''; ?>">
                            <div style="display:flex; justify-content:space-between; flex-wrap:wrap;">
                                <div>
                                    <strong><?php echo htmlspecialchars($s['full_name']); ?></strong><br>
                                    <small>Reg: <?php echo $s['reg_number']; ?> | Room: <?php echo $s['room_number'] ?? 'N/A'; ?></small>
                                </div>
                                <div>
                                    <span class="badge badge-<?php echo $s['discipline_status'] ?? 'clear'; ?>"><?php echo ucfirst($s['discipline_status'] ?? 'Clear'); ?></span>
                                    <span class="badge" style="background:#6c5ce7;color:white;"><?php echo $s['total_records']; ?> record(s)</span>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="card" style="text-align:center;padding:40px;">
                            <i class="fa-solid fa-check-circle fa-3x" style="color:#00b894;"></i>
                            <p style="margin-top:15px;">No discipline records found.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tabRecords" style="display:none;">
                    <div class="card" style="overflow-x:auto;">
                        <table>
                            <thead><tr><th>Student</th><th>Title</th><th>Type</th><th>Status</th><th>Date</th><th>Letter</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach($records as $r): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($r['full_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars(substr($r['title'],0,30)); ?>...</td>
                                    <td><span class="badge badge-<?php echo $r['letter_type']; ?>"><?php echo ucfirst($r['letter_type']); ?></span></td>
                                    <td><span class="badge badge-<?php echo $r['status']; ?>"><?php echo ucfirst($r['status']); ?></span></td>
                                    <td><?php echo date('M j, Y', strtotime($r['recorded_date'])); ?></td>
                                    <td><?php if($r['letter_file']): ?><a href="../uploads/discipline/<?php echo $r['letter_file']; ?>" target="_blank" class="btn-pdf"><i class="fa-solid fa-file-pdf"></i> View</a><?php else: ?><span style="color:#999;">No file</span><?php endif; ?></td>
                                    <td>
                                        <?php if($r['status'] != 'resolved'): ?><a href="?resolve=1&id=<?php echo $r['id']; ?>" class="btn-success" onclick="return confirm('Mark as resolved?')">Resolve</a><?php endif; ?>
                                        <a href="?delete=1&id=<?php echo $r['id']; ?>" class="btn-danger" onclick="return confirm('Delete?')">Delete</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<!-- Add Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
            <h3><i class="fa-solid fa-gavel"></i> Add Discipline Record</h3>
            <span onclick="document.getElementById('addModal').style.display='none'" style="cursor:pointer; font-size:28px;">&times;</span>
        </div>
        <form method="POST" enctype="multipart/form-data" action="discipline_full.php">
            <div class="form-group">
                <label>Student *</label>
                <select name="student_id" required>
                    <option value="">-- Select --</option>
                    <?php foreach($students as $s): ?>
                        <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['full_name']); ?> (<?php echo $s['reg_number']; ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Title *</label><input type="text" name="title" required></div>
            <div class="form-group"><label>Description *</label><textarea name="description" rows="3" required></textarea></div>
            <div class="form-group"><label>Type *</label><select name="letter_type" required><option value="warning">Warning</option><option value="disciplinary">Disciplinary</option><option value="suspension">Suspension</option><option value="expulsion">Expulsion</option><option value="other">Other</option></select></div>
            <div class="form-group"><label>Status *</label><select name="status" required><option value="active">Active</option><option value="pending">Pending</option><option value="archived">Archived</option></select></div>
            <div class="form-group"><label>PDF Letter</label><input type="file" name="letter_file" accept=".pdf"></div>
            <button type="submit" name="add_discipline" class="btn-primary" style="width:100%;"><i class="fa-solid fa-save"></i> Save</button>
        </form>
    </div>
</div>

<script>
function showTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    if(tab === 'students') {
        document.getElementById('tabStudentsBtn').classList.add('active');
        document.getElementById('tabStudents').style.display = 'block';
        document.getElementById('tabRecords').style.display = 'none';
    } else {
        document.getElementById('tabRecordsBtn').classList.add('active');
        document.getElementById('tabStudents').style.display = 'none';
        document.getElementById('tabRecords').style.display = 'block';
    }
}
// Set initial tab
document.getElementById('tabStudentsBtn').classList.add('active');
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
