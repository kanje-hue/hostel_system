<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('patron');

// Check if table exists
try {
    $table_check = $pdo->query("SHOW TABLES LIKE 'discipline_records'");
    if($table_check->rowCount() == 0) {
        die("Table 'discipline_records' does not exist. Please create it first.");
    }
} catch(PDOException $e) {
    die("Database error: " . $e->getMessage());
}

// Get records
$records = [];
try {
    $stmt = $pdo->prepare("
        SELECT d.*, s.full_name, s.reg_number 
        FROM discipline_records d
        JOIN students s ON d.student_id = s.id
        WHERE d.recorded_by_role = 'patron'
        ORDER BY d.recorded_date DESC
    ");
    $stmt->execute();
    $records = $stmt->fetchAll();
} catch(PDOException $e) {
    die("Error loading records: " . $e->getMessage());
}

// Get students for dropdown
$students = $pdo->query("SELECT id, full_name, reg_number FROM students ORDER BY full_name")->fetchAll();

// Define discipline titles (same as matron)
$discipline_titles = [
    'Academic Offenses' => [
        'Cheating in Examinations',
        'Plagiarism / Copying Work',
        'Falsification of Academic Records',
        'Missing Classes Without Permission',
        'Unauthorized Use of Academic Materials'
    ],
    'Conduct Violations' => [
        'Disrespectful Behavior to Staff',
        'Disrespectful Behavior to Fellow Students',
        'Misconduct During College Events',
        'Unauthorized Use of College Property',
        'Improper Dress Code Violation'
    ],
    'Room/Hostel Offenses' => [
        'Room Damage / Property Damage',
        'Unhygienic Room Conditions',
        'Unauthorized Room Change',
        'Hostel Rules Violation',
        'Loud Noise / Disturbance',
        'Late Return to Hostel',
        'Hostel Gate Pass Violation'
    ],
    'Serious Offenses' => [
        'Fighting / Physical Altercation',
        'Bullying / Harassment',
        'Dating / Sexual Misconduct - NOT ALLOWED',
        'Sexual Offenses - Strictly Prohibited',
        'Substance Abuse / Drugs',
        'Alcohol Consumption on Campus',
        'Possession of Weapons',
        'Theft / Stealing'
    ],
    'Technology & Communication' => [
        'Cyber Bullying',
        'Unauthorized Use of College Computers',
        'Misuse of College Network',
        'Recording Lectures Without Permission',
        'Defamatory Statements on Social Media'
    ],
    'Other Offenses' => [
        'Other - General Misconduct',
        'Other - Uncooperative Behavior',
        'Other - Violation of College Policy'
    ]
];

// Handle Add
if(isset($_POST['add_discipline'])) {
    $student_id = $_POST['student_id'];
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $letter_type = $_POST['letter_type'];
    $status = $_POST['status'];
    $file_name = null;
    
    // Handle file upload
    if(isset($_FILES['letter_file']) && $_FILES['letter_file']['error'] == 0) {
        $upload_dir = '../uploads/discipline/';
        if(!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_name = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $_FILES['letter_file']['name']);
        $upload_path = $upload_dir . $file_name;
        
        if(!move_uploaded_file($_FILES['letter_file']['tmp_name'], $upload_path)) {
            if(!copy($_FILES['letter_file']['tmp_name'], $upload_path)) {
                $file_name = null;
            }
        }
    }
    
    // Map status to valid values for students table
    $student_status = $status;
    if($status == 'active') $student_status = 'disciplinary';
    elseif($status == 'pending') $student_status = 'warning';
    elseif($status == 'archived') $student_status = 'clear';
    
    $stmt = $pdo->prepare("
        INSERT INTO discipline_records (
            student_id, title, description, letter_file, letter_type, status,
            recorded_by, recorded_by_role, recorded_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE())
    ");
    $stmt->execute([$student_id, $title, $description, $file_name, $letter_type, $status, $_SESSION['user_id'], 'patron']);
    
    $stmt = $pdo->prepare("UPDATE students SET discipline_status = ? WHERE id = ?");
    $stmt->execute([$student_status, $student_id]);
    
    $_SESSION['message'] = 'Record added successfully!';
    header('Location: discipline.php');
    exit();
}

// Handle Resolve
if(isset($_GET['resolve'])) {
    $id = (int)$_GET['id'];
    $pdo->prepare("UPDATE discipline_records SET status = 'resolved', resolution_date = CURDATE() WHERE id = ?")->execute([$id]);
    $_SESSION['message'] = 'Record resolved!';
    header('Location: discipline.php');
    exit();
}

// Handle Delete
if(isset($_GET['delete'])) {
    $id = (int)$_GET['id'];
    $check = $pdo->prepare("SELECT recorded_by_role, letter_file FROM discipline_records WHERE id = ?");
    $check->execute([$id]);
    $record = $check->fetch();
    
    if($record && $record['recorded_by_role'] == 'patron') {
        if($record['letter_file']) {
            @unlink('../uploads/discipline/' . $record['letter_file']);
        }
        $pdo->prepare("DELETE FROM discipline_records WHERE id = ?")->execute([$id]);
        $_SESSION['message'] = 'Record deleted!';
    } else {
        $_SESSION['message'] = 'You can only delete records created by Patron.';
    }
    header('Location: discipline.php');
    exit();
}

$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Discipline Management - Patron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { background: #f4f6f9; font-family: 'Poppins', sans-serif; padding: 20px; font-size: 16px; }
        .container { max-width: 1300px; margin: 0 auto; }
        .card { background: white; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .btn { padding: 12px 24px; border: none; border-radius: 10px; cursor: pointer; font-weight: 600; font-size: 16px; transition: all 0.3s; }
        .btn-primary { background: linear-gradient(135deg, #6c5ce7, #a8a4ff); color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(108,92,231,0.3); }
        .btn-success { background: #00b894; color: white; }
        .btn-success:hover { background: #00997a; transform: translateY(-2px); }
        .btn-danger { background: #ac7830; color: white; }
        .btn-danger:hover { background: #a48c1f; transform: translateY(-2px); }
        .btn-sm { padding: 6px 16px; font-size: 14px; border-radius: 8px; }
        .btn-pdf { background: #0984e3; color: white; padding: 6px 14px; border: none; border-radius: 8px; cursor: pointer; font-size: 13px; text-decoration: none; display: inline-block; transition: all 0.3s; }
        .btn-pdf:hover { background: #0770c4; transform: translateY(-2px); }
        .badge { padding: 5px 14px; border-radius: 30px; font-size: 13px; font-weight: 600; }
        .badge-active { background: #b69528; color: white; }
        .badge-resolved { background: #00b894; color: white; }
        .badge-pending { background: #fdcb6e; color: #333; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-disciplinary { background: #e94560; color: white; }
        .badge-suspended { background: #6c5ce7; color: white; }
        .badge-expelled { background: #2d0a6b; color: white; }
        .badge-clear { background: #00b894; color: white; }
        table { width: 100%; border-collapse: collapse; font-size: 15px; }
        th { text-align: left; padding: 14px; background: linear-gradient(135deg, #6c5ce7, #a8a4ff); color: white; font-size: 15px; }
        td { padding: 14px; border-bottom: 1px solid #e9ecef; }
        tr:hover td { background: #f8f9fa; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: white; border-radius: 20px; padding: 35px; width: 95%; max-width: 600px; max-height: 90vh; overflow-y: auto; }
        .modal-content h3 { font-size: 24px; font-weight: 700; color: #2D0A6B; margin-bottom: 25px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; font-size: 16px; color: #333; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 12px 16px; border: 2px solid #e9ecef; border-radius: 10px; font-size: 16px; transition: all 0.3s; font-family: 'Poppins', sans-serif; background: #fafafa; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: #6c5ce7; outline: none; box-shadow: 0 0 0 3px rgba(108,92,231,0.1); background: white; }
        .form-group textarea { min-height: 100px; resize: vertical; }
        .form-group select { appearance: none; background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12"><path fill="%236c5ce7" d="M6 8L1 3h10z"/></svg>'); background-repeat: no-repeat; background-position: right 15px center; background-size: 12px; }
        .form-group select optgroup { font-weight: 700; color: #2D0A6B; font-size: 15px; }
        .form-group select option { font-weight: 400; padding: 8px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 32px; font-weight: 800; color: #2D0A6B; margin: 0; }
        .header p { font-size: 17px; color: #6c7293; margin: 5px 0 0; }
        .alert-success { background: #d4edda; color: #155724; padding: 16px 20px; border-radius: 10px; margin-bottom: 20px; font-size: 16px; border-left: 4px solid #00b894; }
        .tab-btn { padding: 12px 24px; border: 2px solid #e9ecef; background: transparent; cursor: pointer; border-radius: 30px; margin-right: 12px; font-weight: 600; font-size: 16px; transition: all 0.3s; }
        .tab-btn:hover { border-color: #6c5ce7; }
        .tab-btn.active { background: #6c5ce7; color: white; border-color: #6c5ce7; }
        .record-item { padding: 14px; margin-bottom: 12px; background: #f8f9fa; border-radius: 10px; border-left: 4px solid #e94560; }
        .record-item.resolved { border-left-color: #00b894; }
        .record-item .record-title { font-weight: 600; font-size: 18px; color: #2D0A6B; }
        .record-item .record-meta { font-size: 15px; color: #6c7293; }
        .close-modal { cursor: pointer; font-size: 30px; color: #6c7293; transition: all 0.3s; }
        .close-modal:hover { color: #2D0A6B; transform: rotate(90deg); }
        .modal-actions { display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px; padding-top: 20px; border-top: 1px solid #e9ecef; }
        .btn-cancel { background: transparent; color: #6c7293; border: 2px solid #e9ecef; padding: 12px 28px; border-radius: 10px; font-weight: 600; font-size: 16px; cursor: pointer; transition: all 0.3s; }
        .btn-cancel:hover { border-color: #6c5ce7; color: #6c5ce7; }
        .btn-save { background: linear-gradient(135deg, #6c5ce7, #a8a4ff); color: white; padding: 12px 28px; border-radius: 10px; border: none; font-weight: 600; font-size: 16px; cursor: pointer; transition: all 0.3s; }
        .btn-save:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(108,92,231,0.3); }
        .file-hint { font-size: 13px; color: #999; margin-top: 5px; }
        .required-star { color: #c7eae3; }
        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .modal-content { width: 95%; padding: 20px; }
            table { font-size: 13px; }
            th, td { padding: 10px; }
            .tab-btn { width: 100%; margin-bottom: 8px; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1><i class="fa-solid fa-gavel" style="color: #6c5ce7;"></i> Discipline Management</h1>
            <p>Manage student discipline records - Patron</p>
        </div>
        <button class="btn btn-primary" onclick="document.getElementById('addModal').style.display='flex'">
            <i class="fa-solid fa-plus"></i> Add Record
        </button>
    </div>

    <?php if($message): ?>
        <div class="alert-success"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <div style="margin-bottom: 25px;">
        <button class="tab-btn active" onclick="showTab('students')">Students</button>
        <button class="tab-btn" onclick="showTab('records')">All Records</button>
    </div>

    <div id="tabStudents">
        <div class="card">
            <p style="font-size: 17px; font-weight: 600; color: #333;"><strong>Total Records:</strong> <?php echo count($records); ?></p>
            <?php if(count($records) > 0): ?>
                <?php
                $student_ids = array_unique(array_column($records, 'student_id'));
                foreach($student_ids as $sid):
                    $s = $pdo->prepare("SELECT full_name, reg_number, discipline_status FROM students WHERE id = ?");
                    $s->execute([$sid]);
                    $student = $s->fetch();
                    if($student):
                ?>
                <div style="padding:14px; border-left: 4px solid #e94560; margin-bottom:12px; background:#f8f9fa; border-radius:10px;">
                    <strong style="font-size: 18px;"><?php echo htmlspecialchars($student['full_name']); ?></strong> - <?php echo $student['reg_number']; ?>
                    <span class="badge badge-<?php echo $student['discipline_status'] ?? 'clear'; ?>" style="margin-left:10px;"><?php echo ucfirst($student['discipline_status'] ?? 'Clear'); ?></span>
                </div>
                <?php endif; endforeach; ?>
            <?php else: ?>
                <p style="font-size: 16px; color: #6c7293;">No discipline records found.</p>
            <?php endif; ?>
        </div>
    </div>

    <div id="tabRecords" style="display:none;">
        <div class="card">
            <?php if(count($records) > 0): ?>
                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Letter</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($records as $r): ?>
                            <tr>
                                <td><strong style="font-size: 16px;"><?php echo htmlspecialchars($r['full_name']); ?></strong></td>
                                <td style="font-size: 15px;"><?php echo htmlspecialchars(substr($r['title'], 0, 35)); ?>...</td>
                                <td><span class="badge badge-<?php echo $r['letter_type']; ?>" style="font-size: 13px;"><?php echo ucfirst($r['letter_type']); ?></span></td>
                                <td><span class="badge badge-<?php echo $r['status']; ?>" style="font-size: 13px;"><?php echo ucfirst($r['status']); ?></span></td>
                                <td style="font-size: 15px;"><?php echo date('M j, Y', strtotime($r['recorded_date'])); ?></td>
                                <td>
                                    <?php if($r['letter_file']): ?>
                                        <a href="../uploads/discipline/<?php echo $r['letter_file']; ?>" target="_blank" class="btn-pdf"><i class="fa-solid fa-file-pdf"></i> View</a>
                                    <?php else: ?>
                                        <span style="color:#999; font-size:14px;">No file</span>
                                    <?php endif; ?>
                                </td>
                                <td style="display:flex; gap:8px; flex-wrap:wrap;">
                                    <?php if($r['status'] != 'resolved'): ?>
                                        <a href="?resolve=1&id=<?php echo $r['id']; ?>" class="btn btn-success btn-sm" onclick="return confirm('Resolve this record?')">Resolve</a>
                                    <?php endif; ?>
                                    <a href="?delete=1&id=<?php echo $r['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this record?')">Delete</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="font-size: 16px; color: #6c7293;">No records found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:25px;">
            <h3 style="margin:0;"><i class="fa-solid fa-gavel" style="color:#6c5ce7;"></i> Add Discipline Record</h3>
            <span onclick="document.getElementById('addModal').style.display='none'" class="close-modal">&times;</span>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label>Student <span class="required-star">*</span></label>
                <select name="student_id" required>
                    <option value="">-- Select Student --</option>
                    <?php foreach($students as $s): ?>
                        <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['full_name']); ?> (<?php echo $s['reg_number']; ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Offense Title <span class="required-star">*</span></label>
                <select name="title" required>
                    <option value="">-- Select Offense Category --</option>
                    <?php foreach($discipline_titles as $category => $titles): ?>
                        <optgroup label="<?php echo $category; ?>">
                            <?php foreach($titles as $title): ?>
                                <option value="<?php echo htmlspecialchars($title); ?>"><?php echo htmlspecialchars($title); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Description <span class="required-star">*</span></label>
                <textarea name="description" rows="4" required placeholder="Provide detailed description of the incident..."></textarea>
            </div>
            
            <div class="form-group">
                <label>Letter Type <span class="required-star">*</span></label>
                <select name="letter_type" required>
                    <option value="warning"> Warning</option>
                    <option value="disciplinary"> Disciplinary</option>
                    <option value="suspension"> Suspension</option>
                    <option value="expulsion"> Expulsion</option>
                    <option value="other"> Other</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Status <span class="required-star">*</span></label>
                <select name="status" required>
                    <option value="active"> Active</option>
                    <option value="pending"> Pending</option>
                    <option value="archived"> Archived</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>PDF Letter (optional)</label>
                <input type="file" name="letter_file" accept=".pdf">
                <div class="file-hint"><i class="fa-solid fa-info-circle"></i> Max 5MB, PDF only</div>
            </div>
            
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="document.getElementById('addModal').style.display='none'">Cancel</button>
                <button type="submit" name="add_discipline" class="btn-save"><i class="fa-solid fa-save"></i> Save Record</button>
            </div>
        </form>
    </div>
</div>

<script>
function showTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    if(tab === 'students') {
        document.querySelectorAll('.tab-btn')[0].classList.add('active');
        document.getElementById('tabStudents').style.display = 'block';
        document.getElementById('tabRecords').style.display = 'none';
    } else {
        document.querySelectorAll('.tab-btn')[1].classList.add('active');
        document.getElementById('tabStudents').style.display = 'none';
        document.getElementById('tabRecords').style.display = 'block';
    }
}

window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
}
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
