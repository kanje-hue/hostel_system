<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

// Get active year/semester
$_active = $pdo->query("SELECT academic_year, current_semester FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$active_year = $_active['academic_year'] ?? '2026-2027';
$active_semester = (int)($_active['current_semester'] ?? 1);

$message = '';
$message_type = '';
$uploaded_count = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['students_csv'])) {
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Security token validation failed.';
        $message_type = 'danger';
    } else {
        $file = $_FILES['students_csv'];
        
        if ($file['error'] !== 0) {
            $message = 'File upload error.';
            $message_type = 'danger';
        } else {
            // Read the raw file to handle BOM and weird encodings
            $content = file_get_contents($file['tmp_name']);
            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // Strip BOM
            $lines = preg_split('/\r\n|\r|\n/', $content);
            
            foreach ($lines as $line) {
                if (trim($line) === '') continue;
                
                $data = str_getcsv($line);
                if (count($data) < 2) continue;
                
                $full_name = trim($data[0] ?? '');
                $student_id = trim($data[1] ?? '');
                
                // SKIP HEADERS: If it contains these words, it's not a real student
                if (stripos($full_name, 'Full Name') !== false) continue;
                if (stripos($student_id, 'Student ID') !== false) continue;
                if (stripos($student_id, 'Number') !== false) continue;
                if (stripos($full_name, 'Semester') !== false) continue;
                
                if (!empty($full_name) && !empty($student_id)) {
                    $auth_identifier = strtolower($full_name) . '|' . $student_id;
                    
                    $check = $pdo->prepare("SELECT id FROM uploaded_students WHERE auth_identifier = ? OR student_id = ?");
                    $check->execute([$auth_identifier, $student_id]);
                    
                    if (!$check->fetch()) {
                        $stmt = $pdo->prepare("
                            INSERT INTO uploaded_students (full_name, student_id, auth_identifier, uploaded_by, academic_year, semester)
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$full_name, $student_id, $auth_identifier, $_SESSION['user_id'], $active_year, $active_semester]);
                        $uploaded_count++;
                    }
                }
            }
            
            $message = "Successfully uploaded $uploaded_count student(s)!";
            $message_type = "success";
        }
    }
}

// Fetch uploaded students
$students = $pdo->prepare("
    SELECT us.*, u.username as uploaded_by_name 
    FROM uploaded_students us
    LEFT JOIN users u ON us.uploaded_by = u.id
    ORDER BY us.uploaded_at DESC
");
$students->execute();
$students = $students->fetchAll();

$total = count($students);
$claimed = count(array_filter($students, fn($s) => $s['is_claimed'] == 1));
$unclaimed = $total - $claimed;
$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Students - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/growsync.css">
    <style>
        .upload-section { background: var(--bg-white); border-radius: 20px; padding: 30px; margin-bottom: 30px; box-shadow: var(--shadow-card); }
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 25px; }
        .stat-box { background: var(--bg-page); border-radius: 16px; padding: 20px; text-align: center; }
        .stat-box .number { font-size: 36px; font-weight: 800; color: var(--purple-main); }
        .stat-box .label { font-size: 14px; color: var(--text-muted); margin-top: 4px; }
        .student-list table { width: 100%; border-collapse: collapse; }
        .student-list th { text-align: left; padding: 12px 16px; background: var(--purple-main); color: #fff; font-weight: 600; }
        .student-list td { padding: 12px 16px; border-bottom: 1px solid var(--border-color); }
        .student-list tr:hover td { background: var(--purple-pale); }
        .badge-claimed { background: #00b894; color: #fff; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-unclaimed { background: #fdcb6e; color: #333; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .template-download { margin-top: 15px; padding: 15px; background: var(--bg-page); border-radius: 12px; }
        .btn-download { background: #0984e3; color: white; padding: 10px 20px; border: none; border-radius: 10px; cursor: pointer; font-weight: 600; }
        .btn-download:hover { background: #0770c4; }
        @media (max-width: 768px) { .stats-grid { grid-template-columns: 1fr; } .student-list table { font-size: 13px; } }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'upload_students'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
    <div class="main-content">
        <main class="page-content" style="padding:30px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
                <div>
                    <h1 style="font-size:28px; font-weight:800;">Upload Students</h1>
                    <p style="color:var(--text-muted);">Upload student data for account creation</p>
                </div>
                <a href="manage_students.php" class="btn" style="background:var(--bg-white); border:1px solid var(--border-color); text-decoration:none; padding:10px 20px; border-radius:10px;">&larr; Back</a>
            </div>

            <?php if($message): ?>
                <div style="padding:15px; margin-bottom:20px; border-radius:10px; background:<?php echo $message_type == 'success' ? 'rgba(0,184,148,0.1)' : 'rgba(233,69,96,0.1)'; ?>; color:<?php echo $message_type == 'success' ? '#00b894' : '#e94560'; ?>; border-left:4px solid <?php echo $message_type == 'success' ? '#00b894' : '#e94560'; ?>;">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <div class="upload-section">
                <h2 style="font-size:20px; font-weight:700; margin-bottom:15px;"><i class="fa-solid fa-upload"></i> Upload Student CSV</h2>
                <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Upload a CSV file with student names and ID numbers. Students will use these to create their accounts.</p>
                
                <form method="POST" enctype="multipart/form-data" style="display:flex; gap:10px;">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="file" name="students_csv" accept=".csv" required style="flex:1; padding:10px; border:1px solid var(--border-color); border-radius:10px;">
                    <button type="submit" class="btn" style="background:var(--grad-dark); color:#fff; padding:10px 30px; border:none; border-radius:10px; font-weight:700; cursor:pointer;"><i class="fa-solid fa-upload"></i> Upload</button>
                </form>

                <div class="template-download" style="margin-top:20px;">
                    <p style="font-weight:600; font-size:14px;"><i class="fa-solid fa-file-csv"></i> CSV Format:</p>
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:10px;">Column 1: Full Name, Column 2: Student ID (Number)</p>
                    <div style="background:var(--bg-white); padding:10px; border-radius:8px; font-family:monospace; font-size:13px; margin-bottom:10px;">
                        John Doe,20
                    </div>
                    <button class="btn-download" onclick="downloadTemplate()"><i class="fa-solid fa-download"></i> Download Template</button>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-box"><div class="number"><?php echo $total; ?></div><div class="label">Total Uploaded</div></div>
                <div class="stat-box"><div class="number" style="color:#fdcb6e;"><?php echo $unclaimed; ?></div><div class="label">Unclaimed</div></div>
                <div class="stat-box"><div class="number" style="color:#00b894;"><?php echo $claimed; ?></div><div class="label">Claimed</div></div>
            </div>

            <div class="student-list" style="background:var(--bg-white); border-radius:20px; padding:20px; box-shadow:var(--shadow-card);">
                <h3 style="font-size:18px; font-weight:700; margin-bottom:15px;"><i class="fa-solid fa-list"></i> Uploaded Students</h3>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Full Name</th>
                            <th>Student ID</th>
                            <th>Uploaded By</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $i=1; foreach($students as $s): ?>
                        <tr>
                            <td><?php echo $i++; ?></td>
                            <td style="font-weight:600;"><?php echo htmlspecialchars($s['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($s['student_id']); ?></td>
                            <td><?php echo htmlspecialchars($s['uploaded_by_name'] ?? 'admin'); ?></td>
                            <td><?php echo date('M d, Y', strtotime($s['uploaded_at'])); ?></td>
                            <td>
                                <?php if($s['is_claimed']): ?>
                                    <span class="badge-claimed">Claimed</span>
                                <?php else: ?>
                                    <span class="badge-unclaimed">Pending</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($students)): ?>
                        <tr><td colspan="6" style="text-align:center; padding:20px; color:var(--text-muted);">No students uploaded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</div>
<script>
function downloadTemplate() {
    // Force it to be a clean CSV without hidden characters
    const csvContent = "Full Name,Student ID\nJohn Doe,20\nJane Smith,34";
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'student_template.csv';
    a.click();
    URL.revokeObjectURL(url);
}
</script>
</body>
</html>
