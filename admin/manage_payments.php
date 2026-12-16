<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');
require_once '../config/database.php';
require_once __DIR__ . '/payment_trigger.php';

// Active semester / year (single source of truth)
$_active = $pdo->query("SELECT academic_year, current_semester FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$active_semester      = (int)($_active['current_semester'] ?? 1);
$active_academic_year = $_active['academic_year'] ?? '2026/2027';

// Handle CSV Upload
if (isset($_POST['upload_payments']) && isset($_FILES['payment_file'])) {
    $file = $_FILES['payment_file'];
    $semester = $active_semester;
    $academic_year = $active_academic_year;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($file['error'] !== UPLOAD_ERR_OK || $ext !== 'csv') {
        $_SESSION['message'] = 'Please upload a valid CSV file.';
        $_SESSION['message_type'] = 'danger';
        header('Location: manage_payments.php');
        exit();
    }

    $content = file_get_contents($file['tmp_name']);
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $firstLine = strtok($content, "\r\n");
    $delim = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

    $findByReg  = $pdo->prepare("SELECT id FROM students WHERE TRIM(reg_number) = ? LIMIT 1");
    $findByName = $pdo->prepare("SELECT id FROM students WHERE LOWER(TRIM(full_name)) = LOWER(?) LIMIT 1");
    $checkPay   = $pdo->prepare("SELECT id, original_amount, paid_amount FROM payments WHERE student_id = ? AND semester = ? AND academic_year = ? LIMIT 1");
    $updPay     = $pdo->prepare("UPDATE payments SET original_amount = ?, paid_amount = ?, amount = ?, status = ?, payment_date = NOW() WHERE id = ?");
    $insPay     = $pdo->prepare("INSERT INTO payments (student_id, original_amount, paid_amount, amount, semester, academic_year, status, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");

    $updated = 0; $skipped = []; $queuedAny = false;
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $content);
    rewind($stream);

    try {
        $pdo->beginTransaction();
        while (($row = fgetcsv($stream, 0, $delim)) !== false) {
            if (count($row) < 2) continue;
            $c0 = trim($row[0] ?? '');
            $c1 = trim($row[1] ?? '');
            $c3 = trim($row[3] ?? '');
            if ($c0 === '' && $c1 === '') continue;

            $joined = strtolower(implode(' ', $row));
            if (strpos($joined, 'template') !== false || strpos($joined, 'reg number') !== false
                || strpos($joined, 'full name') !== false || strpos($joined, 'semester') !== false) continue;

            $amount = ($c3 === '') ? 0.0 : (float)str_replace(',', '', $c3);

            // find student: reg number in either of the first two columns, then name
            $student = false;
            foreach ([$c0, $c1] as $v) {
                if ($v === '') continue;
                $findByReg->execute([$v]);
                if ($student = $findByReg->fetch()) break;
            }
            if (!$student) {
                foreach ([$c0, $c1] as $v) {
                    if ($v === '') continue;
                    $findByName->execute([$v]);
                    if ($student = $findByName->fetch()) break;
                }
            }
            if (!$student) { $skipped[] = $c0 ?: $c1; continue; }

            $checkPay->execute([$student['id'], $semester, $academic_year]);
            $existing = $checkPay->fetch();

            if ($existing) {
                $bill = $amount > 0 ? $amount : (float)$existing['original_amount'];
                $paid = (float)$existing['paid_amount'];
                $bal  = $bill - $paid;
                $st   = $bal <= 0 ? 'paid' : 'pending';
                $updPay->execute([$bill, $paid, $bal, $st, $existing['id']]);
            } else {
                $bill = $amount; $paid = 0; $bal = $bill;
                $st   = $bal <= 0 ? 'paid' : 'pending';
                $insPay->execute([$student['id'], $bill, $paid, $bal, $semester, $academic_year, $st]);
            }
            $oldBill = $existing ? (float)$existing['original_amount'] : 0.0;
            $oldPaid = $existing ? (float)$existing['paid_amount'] : 0.0;
            if (!$existing || abs($bill - $oldBill) > 0.001 || abs($paid - $oldPaid) > 0.001) {
                queuePaymentNotification($pdo, $student['id'], max($paid - $oldPaid, 0), $bill, $paid, $bal);
                $queuedAny = true;
            }
            $updated++;
        }
        $pdo->commit();
        if (!empty($queuedAny)) kickNotificationWorker();
        $msg = "$updated student(s) updated for Semester $semester, $academic_year.";
        if ($skipped) $msg .= ' Not found: ' . htmlspecialchars(implode(', ', array_slice($skipped, 0, 5)));
        $_SESSION['message'] = $msg;
        $_SESSION['message_type'] = $updated > 0 ? 'success' : 'danger';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('CSV payment upload error: ' . $e->getMessage());
        $_SESSION['message'] = 'Upload failed: ' . $e->getMessage();
        $_SESSION['message_type'] = 'danger';
    }
    fclose($stream);
    header('Location: manage_payments.php');
    exit();
}

// Get filters
$current_semester = isset($_GET['semester']) ? (int)$_GET['semester'] : $active_semester;
$current_academic_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : $active_academic_year;
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$gender_filter = isset($_GET['gender']) ? $_GET['gender'] : 'all';

// Get students based on filters
$query = "
    SELECT s.id, s.full_name, s.reg_number, s.gender,
           p.id AS payment_id, p.original_amount, p.paid_amount, p.amount AS balance,
           p.status, p.semester, p.academic_year
    FROM students s
    LEFT JOIN payments p ON s.id = p.student_id AND p.semester = ? AND p.academic_year = ?
    WHERE 1=1
";
$params = [$current_semester, $current_academic_year];

if ($gender_filter == 'boys') {
    $query .= " AND s.gender = 'male'";
} elseif ($gender_filter == 'girls') {
    $query .= " AND s.gender = 'female'";
}

if ($filter == 'paid') {
    $query .= " AND p.status = 'paid'";
} elseif ($filter == 'pending') {
    $query .= " AND p.status = 'pending'";
} elseif ($filter == 'no_record') {
    $query .= " AND p.id IS NULL";
}

if (!empty($search)) {
    $query .= " AND (s.full_name LIKE ? OR s.reg_number LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$query .= " ORDER BY s.gender, s.full_name";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll();

$message = $_SESSION['message'] ?? '';
$message_type = $_SESSION['message_type'] ?? '';
unset($_SESSION['message']);
unset($_SESSION['message_type']);

// Calculate statistics
$total_students = count($students);
$paid_count = 0;
$pending_count = 0;
$no_record_count = 0;

foreach($students as $s) {
    if($s['status'] == 'paid') $paid_count++;
    elseif($s['status'] == 'pending') $pending_count++;
    else $no_record_count++;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Manage Payments - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { font-size: 18px; background: #f4f6f9; }
        .main-content { margin-left: 0 !important; padding: 30px 40px; }
        .page-content { max-width: 1400px; margin: 0 auto; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px; }
        .stat-box { background: var(--bg-white); border-radius: 20px; padding: 25px; text-align: center; box-shadow: 0 4px 20px rgba(0,0,0,0.06); }
        .stat-number { font-size: 42px; font-weight: 800; }
        .stat-label { font-size: 16px; color: var(--text-muted); margin-top: 5px; }
        .badge-paid { background: #00b894; color: white; padding: 6px 16px; border-radius: 30px; font-size: 14px; font-weight: 600; display: inline-block; }
        .badge-pending { background: #fdcb6e; color: #333; padding: 6px 16px; border-radius: 30px; font-size: 14px; font-weight: 600; display: inline-block; }
        .badge-no-record { background: #6c757d; color: white; padding: 6px 16px; border-radius: 30px; font-size: 14px; font-weight: 600; display: inline-block; }
        .filter-bar { display: flex; gap: 12px; margin-bottom: 25px; flex-wrap: wrap; align-items: center; font-size: 16px; }
        .filter-btn { padding: 10px 24px; border-radius: 30px; border: 2px solid var(--border-color); background: transparent; cursor: pointer; font-size: 16px; font-weight: 600; transition: all 0.3s; text-decoration: none; color: var(--text-primary); }
        .filter-btn:hover { border-color: var(--purple-main); }
        .filter-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }
        .filter-btn .count { background: rgba(0,0,0,0.08); padding: 0 10px; border-radius: 12px; font-size: 13px; margin-left: 6px; }
        .filter-btn.active .count { background: rgba(255,255,255,0.2); }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: white; border-radius: 24px; padding: 35px; width: 95%; max-width: 520px; max-height: 90vh; overflow-y: auto; }
        .modal-content h3 { font-size: 26px; font-weight: 700; margin-bottom: 25px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; font-size: 16px; }
        .form-group input, .form-group select { width: 100%; padding: 14px 18px; border: 2px solid var(--border-color); border-radius: 12px; font-size: 16px; background: var(--bg-page); }
        .form-group input:focus, .form-group select:focus { border-color: var(--purple-main); outline: none; }
        .btn { padding: 14px 28px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; font-size: 16px; transition: all 0.3s; }
        .btn-primary { background: #6c5ce7; color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(108,92,231,0.3); }
        .btn-sm { padding: 8px 18px; font-size: 14px; }
        .btn-close-modal { background: transparent; color: var(--text-muted); border: 2px solid var(--border-color); padding: 12px 24px; }
        .btn-close-modal:hover { border-color: var(--purple-main); color: var(--purple-main); }
        .btn-success { background: #00b894; color: white; }
        .btn-success:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,184,148,0.3); }
        .csv-upload { display: flex; gap: 15px; flex-wrap: wrap; align-items: center; background: var(--bg-page); padding: 25px; border-radius: 16px; margin-bottom: 25px; }
        .csv-upload input[type="file"] { padding: 12px 18px; border: 1px solid var(--border-color); border-radius: 10px; background: white; font-size: 16px; }
        .csv-upload select { padding: 12px 18px; border: 1px solid var(--border-color); border-radius: 10px; background: white; font-size: 16px; }
        .modal-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 25px; padding-top: 20px; border-top: 1px solid var(--border-color); }
        .alert-success { background: #d4edda; color: #155724; padding: 18px 24px; border-radius: 14px; margin-bottom: 25px; border-left: 4px solid #28a745; font-size: 16px; }
        .alert-danger { background: #f8d7da; color: #721c24; padding: 18px 24px; border-radius: 14px; margin-bottom: 25px; border-left: 4px solid #dc3545; font-size: 16px; }
        .table-container { overflow-x: auto; background: var(--bg-white); border-radius: 20px; padding: 25px; box-shadow: 0 4px 20px rgba(0,0,0,0.06); }
        table { width: 100%; border-collapse: collapse; font-size: 16px; }
        th { text-align: left; padding: 16px 14px; background: linear-gradient(135deg, #6c5ce7, #a8a4ff); color: white; font-weight: 600; font-size: 15px; }
        td { padding: 16px 14px; border-bottom: 1px solid #e9ecef; font-size: 15px; }
        tr:hover td { background: #f8f9fa; }
        .close-modal { cursor: pointer; font-size: 32px; color: var(--text-muted); transition: all 0.3s; }
        .close-modal:hover { color: var(--text-primary); }
        .gender-tabs { display: flex; gap: 12px; margin-bottom: 20px; }
        .gender-btn { padding: 10px 28px; border-radius: 30px; border: 2px solid var(--border-color); background: transparent; cursor: pointer; font-weight: 600; font-size: 16px; text-decoration: none; color: var(--text-primary); }
        .gender-btn.active { background: var(--purple-main); color: white; border-color: var(--purple-main); }
        .semester-select { padding: 12px 20px; border: 1px solid var(--border-color); border-radius: 10px; font-size: 16px; background: var(--bg-page); }
        .upload-instruction { font-size: 15px; color: var(--text-secondary); background: var(--bg-page); padding: 14px 20px; border-radius: 10px; margin-bottom: 12px; }
        .header-actions { display: flex; gap: 12px; flex-wrap: wrap; }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        .page-header h1 { font-size: 36px; font-weight: 800; }
        .page-header p { font-size: 18px; color: var(--text-muted); }
        .semester-filter { background: var(--bg-white); border-radius: 16px; padding: 18px 24px; margin-bottom: 25px; display: flex; gap: 20px; flex-wrap: wrap; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.04); }
        .semester-filter label { font-weight: 600; font-size: 16px; }
        .search-box { display: flex; gap: 12px; flex: 1; min-width: 280px; }
        .search-box input { flex: 1; padding: 12px 18px; border: 1px solid var(--border-color); border-radius: 10px; font-size: 16px; background: var(--bg-page); }
        .search-box input:focus { outline: none; border-color: var(--purple-main); }
        .academic-year-input { padding: 12px 20px; border: 1px solid var(--border-color); border-radius: 10px; font-size: 16px; background: var(--bg-page); min-width: 150px; }
        .academic-year-input:focus { outline: none; border-color: var(--purple-main); }
        @media (max-width: 768px) { 
            .stats-grid { grid-template-columns: repeat(2, 1fr); } 
            .filter-bar { flex-direction: column; } 
            .main-content { padding: 20px; }
            .page-header { flex-direction: column; align-items: flex-start; }
            .gender-tabs { flex-wrap: wrap; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell" style="display:block;">
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Manage Payments</h1>
                    <p>Update student payment statuses for Semester <strong><?php echo $current_semester; ?></strong>, <strong><?php echo $current_academic_year; ?></strong></p>
                </div>
                <div class="header-actions">
                    <button class="btn btn-primary" onclick="document.getElementById('addModal').style.display='flex'">Add Payment</button>
                    <button class="btn btn-success" onclick="location.href='download_template.php?gender=boys&semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>'">Boys Template</button>
                    <button class="btn btn-success" onclick="location.href='download_template.php?gender=girls&semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>'">Girls Template</button>
                </div>
            </div>

            <?php if($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>

            <!-- Semester & Academic Year Filter -->
            <div class="semester-filter">
                <label>Academic Year:</label>
                <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: center;">
                    <input type="text" name="academic_year" class="academic-year-input" placeholder="e.g., 2024-2025" value="<?php echo htmlspecialchars($current_academic_year); ?>">
                    <label>Semester:</label>
                    <select name="semester" class="semester-select" onchange="this.form.submit()">
                        <option value="1" <?php echo $current_semester == 1 ? 'selected' : ''; ?>>Semester 1</option>
                        <option value="2" <?php echo $current_semester == 2 ? 'selected' : ''; ?>>Semester 2</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">View</button>
                    <?php if($current_academic_year != $active_academic_year): ?>
                        <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $active_academic_year; ?>&gender=<?php echo $gender_filter; ?>&filter=<?php echo $filter; ?>" class="btn" style="background:#e9ecef; padding:10px 20px;">Reset to Current</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-box"><div class="stat-number" style="color:var(--purple-main);"><?php echo $total_students; ?></div><div class="stat-label">Total Students</div></div>
                <div class="stat-box"><div class="stat-number" style="color:#00b894;"><?php echo $paid_count; ?></div><div class="stat-label">Paid</div></div>
                <div class="stat-box"><div class="stat-number" style="color:#fdcb6e;"><?php echo $pending_count; ?></div><div class="stat-label">Pending</div></div>
                <div class="stat-box"><div class="stat-number" style="color:#6c757d;"><?php echo $no_record_count; ?></div><div class="stat-label">No Record</div></div>
            </div>

            <!-- Gender Tabs -->
            <div class="gender-tabs">
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=all&filter=<?php echo $filter; ?>" class="gender-btn <?php echo $gender_filter == 'all' ? 'active' : ''; ?>">All Students</a>
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=boys&filter=<?php echo $filter; ?>" class="gender-btn <?php echo $gender_filter == 'boys' ? 'active' : ''; ?>">Boys</a>
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=girls&filter=<?php echo $filter; ?>" class="gender-btn <?php echo $gender_filter == 'girls' ? 'active' : ''; ?>">Girls</a>
            </div>

            <!-- Filters -->
            <div class="filter-bar">
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=<?php echo $gender_filter; ?>&filter=all" class="filter-btn <?php echo $filter == 'all' ? 'active' : ''; ?>">All <span class="count"><?php echo $total_students; ?></span></a>
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=<?php echo $gender_filter; ?>&filter=paid" class="filter-btn <?php echo $filter == 'paid' ? 'active' : ''; ?>">Paid <span class="count"><?php echo $paid_count; ?></span></a>
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=<?php echo $gender_filter; ?>&filter=pending" class="filter-btn <?php echo $filter == 'pending' ? 'active' : ''; ?>">Pending <span class="count"><?php echo $pending_count; ?></span></a>
                <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=<?php echo $gender_filter; ?>&filter=no_record" class="filter-btn <?php echo $filter == 'no_record' ? 'active' : ''; ?>">No Record <span class="count"><?php echo $no_record_count; ?></span></a>
                
                <form method="GET" class="search-box">
                    <input type="hidden" name="semester" value="<?php echo $current_semester; ?>">
                    <input type="hidden" name="academic_year" value="<?php echo $current_academic_year; ?>">
                    <input type="hidden" name="gender" value="<?php echo $gender_filter; ?>">
                    <input type="hidden" name="filter" value="<?php echo $filter; ?>">
                    <input type="text" name="search" placeholder="Search by name or reg..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary" style="padding:10px 24px;">Search</button>
                    <?php if($search): ?>
                        <a href="manage_payments.php?semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>&gender=<?php echo $gender_filter; ?>&filter=<?php echo $filter; ?>" class="btn" style="background:#e9ecef; padding:10px 20px;">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- CSV Upload -->
            <div style="background: var(--bg-white); border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">
                <h3 style="font-size: 22px; font-weight: 700; margin-bottom: 10px;">Upload Payment Update</h3>
                <div class="upload-instruction">
                    <strong>
How it works:</strong> Leave AMOUNT blank for <strong>Paid</strong> students. Enter the AMOUNT for students who haven't paid (<strong>Pending</strong>). The system will auto-detect the status.
                </div>
                <form method="POST" enctype="multipart/form-data" class="csv-upload">
                    <input type="file" name="payment_file" accept=".csv" required>
                    <input type="hidden" name="semester" value="<?php echo $current_semester; ?>">
                    <input type="hidden" name="academic_year" value="<?php echo $current_academic_year; ?>">
                    <button type="submit" name="upload_payments" class="btn btn-primary">Upload</button>
    <button type="button" onclick="openManualPaymentModal()" style="background:#10b981; color:white; padding:10px 20px; border-radius:10px; border:none; font-weight:700; cursor:pointer; margin-left:auto; display:flex; align-items:center; gap:8px; box-shadow:0 4px 12px rgba(16,185,129,0.3);">
        <i class="fa-solid fa-plus-circle"></i> New Student Update
    </button>

                    <a href="#" onclick="location.href='download_template.php?gender=<?php echo $gender_filter; ?>&semester=<?php echo $current_semester; ?>&academic_year=<?php echo $current_academic_year; ?>'" style="font-size:15px; color: var(--purple-main); font-weight:600;">Download Template</a>
                </form>
            </div>

            <!-- Student List -->
            <div class="table-container">
                <table>
                    
    <thead>
        <tr>
            <th>#</th>
            <th>Student</th>
            <th>Reg Number</th>
            <th>Gender</th>
            <th>Pending (Bill)</th>
            <th>Paid</th>
            <th>Balance</th>
            <th>Semester</th>
            <th>Academic Year</th>
            <th>Action</th>
        </tr>
    </thead>
                    
    
    
    <tbody>
        <?php $i=1; foreach($students as $s): ?>
        <tr>
            <td><?php echo $i++; ?></td>
            <td style="font-weight:600;"><?php echo htmlspecialchars($s['full_name']); ?></td>
            <td><?php echo htmlspecialchars($s['reg_number'] ?? '-'); ?></td>
            <td><?php echo htmlspecialchars(ucfirst($s['gender'] ?? '-')); ?></td>
            <td><strong>TSh <?php echo number_format($s['original_amount'] ?? 0); ?></strong></td>
            <td><span style="color:#00b894; font-weight:700;">+ TSh <?php echo number_format($s['paid_amount'] ?? 0); ?></span></td>
            <td><span style="color:#e94560; font-weight:700;">TSh <?php echo number_format($s['balance'] ?? 0); ?></span></td>
            <td><?php echo htmlspecialchars($s['semester'] ?? $current_semester); ?></td>
            <td><?php echo htmlspecialchars($s['academic_year'] ?? $current_academic_year); ?></td>
            <td>
                <?php if($s['payment_id']): ?>
                    <button class="btn btn-primary btn-sm" onclick="editPayment(<?php echo $s['id']; ?>, <?php echo $s['original_amount'] ?? 0; ?>, '<?php echo $s['status'] ?? 'pending'; ?>')">Edit</button>
                <?php else: ?>
                    <button class="btn btn-primary btn-sm" onclick="editPayment(<?php echo $s['id']; ?>, 0, 'pending')">Add</button>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($students)): ?>
        <tr><td colspan="10" style="text-align:center; padding:20px; color:var(--text-muted);">No students found.</td></tr>
        <?php endif; ?>
    </tbody>
                </table>
            </div>
        
<!-- Manual Payment Modal -->
<div id="manualPaymentModal" class="modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
    <div style="background:var(--bg-white); width:100%; max-width:500px; border-radius:20px; padding:30px; box-shadow:var(--shadow-card); position:relative;">
        <button onclick="closeManualPaymentModal()" style="position:absolute; top:15px; right:15px; background:none; border:none; font-size:24px; cursor:pointer; color:var(--text-muted);">&times;</button>
        <h2 style="font-size:20px; font-weight:800; margin-bottom:20px;"><i class="fa-solid fa-file-invoice-dollar" style="color:#10b981;"></i> Manual Payment Update</h2>
        
        <form id="manualPaymentForm" onsubmit="submitManualPayment(event)">
            <div class="form-group" style="margin-bottom:15px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Select Student <span style="color:red;">*</span></label>
                <select id="manual_student_select" required style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
                    <option value="">-- Choose a student --</option>
                    <?php
                    $__all_students = $pdo->query("SELECT id, full_name, reg_number FROM students ORDER BY full_name ASC")->fetchAll();
                    foreach ($__all_students as $__s) {
                        echo '<option value="' . $__s['id'] . '">' . htmlspecialchars($__s['full_name']) . ' (' . htmlspecialchars($__s['reg_number'] ?? 'N/A') . ')</option>';
                    }
                    ?>
                </select>
            </div>

            
            <div class="form-group" style="margin-bottom:15px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Pending Amount (Original Bill) <span style="color:red;">*</span></label>
                <input type="number" id="manual_pending_amount" required min="0" placeholder="e.g. 20000" style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
            </div>

            <div class="form-group" style="margin-bottom:25px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Paid Amount (New Payment) <span style="color:red;">*</span></label>
                <input type="number" id="manual_paid_amount" min="0" placeholder="e.g. 5000" style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
                <small style="color:var(--text-muted); font-size:11px;">This will be added to their total paid amount.</small>
            </div>


            <button type="submit" style="width:100%; padding:15px; background:var(--grad-dark); color:white; border:none; border-radius:12px; font-weight:700; font-size:16px; cursor:pointer;">
                <i class="fa-solid fa-save"></i> Save Payment Record
            </button>
        </form>
    </div>
</div>

<script>
function openManualPaymentModal() {
    document.getElementById('manualPaymentModal').style.display = 'flex';
    document.getElementById('manualPaymentForm').reset();
    document.getElementById('manual_display_name').textContent = '-';
    document.getElementById('manual_display_reg').textContent = '-';
}

function closeManualPaymentModal() {
    document.getElementById('manualPaymentModal').style.display = 'none';
}

function fillStudentDetails() {
    const select = document.getElementById('manual_student_select');
    const option = select.options[select.selectedIndex];
    
    if (select.value) {
        document.getElementById('manual_display_name').textContent = option.getAttribute('data-name');
        document.getElementById('manual_display_reg').textContent = option.getAttribute('data-reg');
    } else {
        document.getElementById('manual_display_name').textContent = '-';
        document.getElementById('manual_display_reg').textContent = '-';
    }
}

function submitManualPayment(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.innerHTML = 'Saving...';
    btn.disabled = true;

    const studentId = document.getElementById('manual_student_select').value;
    const pendingAmount = document.getElementById('manual_pending_amount').value;
    const paidAmount = document.getElementById('manual_paid_amount').value;

    // We will post to a new API endpoint
    fetch('manual_payment_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ student_id: studentId, pending_amount: pendingAmount, paid_amount: paidAmount })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('✅ Payment updated successfully!');
            location.reload();
        } else {
            alert('❌ Error: ' + data.error);
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    })
    .catch(err => {
        alert('❌ Network Error');
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
}
</script>


<!-- Manual Payment Modal -->
<div id="manualPaymentModal" class="modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
    <div style="background:var(--bg-white); width:100%; max-width:500px; border-radius:20px; padding:30px; box-shadow:var(--shadow-card); position:relative;">
        <button onclick="closeManualPaymentModal()" style="position:absolute; top:15px; right:15px; background:none; border:none; font-size:24px; cursor:pointer; color:var(--text-muted);">&times;</button>
        <h2 style="font-size:20px; font-weight:800; margin-bottom:20px;"><i class="fa-solid fa-file-invoice-dollar" style="color:#10b981;"></i> Manual Payment Update</h2>
        
        <form id="manualPaymentForm" onsubmit="submitManualPayment(event)">
            
            <div class="form-group" style="margin-bottom:15px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Pending Amount (Original Bill) <span style="color:red;">*</span></label>
                <input type="number" id="manual_pending_amount" required min="0" placeholder="e.g. 20000" style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
            </div>

            <div class="form-group" style="margin-bottom:25px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Paid Amount (New Payment) <span style="color:red;">*</span></label>
                <input type="number" id="manual_paid_amount" min="0" placeholder="e.g. 5000" style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
                <small style="color:var(--text-muted); font-size:11px;">This will be added to their total paid amount.</small>
            </div>


            <button type="submit" style="width:100%; padding:15px; background:var(--grad-dark); color:white; border:none; border-radius:12px; font-weight:700; font-size:16px; cursor:pointer;">
                <i class="fa-solid fa-save"></i> Save Payment Record
            </button>
        </form>
    </div>
</div>

<script>
function openManualPaymentModal() {
    document.getElementById('manualPaymentModal').style.display = 'flex';
    document.getElementById('manualPaymentForm').reset();
    document.getElementById('manual_display_name').textContent = '-';
    document.getElementById('manual_display_reg').textContent = '-';
}

function closeManualPaymentModal() {
    document.getElementById('manualPaymentModal').style.display = 'none';
}

function fillStudentDetails() {
    const select = document.getElementById('manual_student_select');
    const option = select.options[select.selectedIndex];
    
    if (select.value) {
        document.getElementById('manual_display_name').textContent = option.getAttribute('data-name');
        document.getElementById('manual_display_reg').textContent = option.getAttribute('data-reg');
    } else {
        document.getElementById('manual_display_name').textContent = '-';
        document.getElementById('manual_display_reg').textContent = '-';
    }
}

function submitManualPayment(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.innerHTML = 'Saving...';
    btn.disabled = true;

    const studentId = document.getElementById('manual_student_select').value;
    const pendingAmount = document.getElementById('manual_pending_amount').value;
    const paidAmount = document.getElementById('manual_paid_amount').value;

    // We will post to a new API endpoint
    fetch('manual_payment_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ student_id: studentId, pending_amount: pendingAmount, paid_amount: paidAmount })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('✅ Payment updated successfully!');
            location.reload();
        } else {
            alert('❌ Error: ' + data.error);
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    })
    .catch(err => {
        alert('❌ Network Error');
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
}
</script>


<!-- Manual Payment Modal -->
<div id="manualPaymentModal" class="modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
    <div style="background:var(--bg-white); width:100%; max-width:500px; border-radius:20px; padding:30px; box-shadow:var(--shadow-card); position:relative;">
        <button onclick="closeManualPaymentModal()" style="position:absolute; top:15px; right:15px; background:none; border:none; font-size:24px; cursor:pointer; color:var(--text-muted);">&times;</button>
        <h2 style="font-size:20px; font-weight:800; margin-bottom:20px;"><i class="fa-solid fa-file-invoice-dollar" style="color:#10b981;"></i> Manual Payment Update</h2>
        
        <form id="manualPaymentForm" onsubmit="submitManualPayment(event)">
            
            <div class="form-group" style="margin-bottom:15px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Pending Amount (Original Bill) <span style="color:red;">*</span></label>
                <input type="number" id="manual_pending_amount" required min="0" placeholder="e.g. 20000" style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
            </div>

            <div class="form-group" style="margin-bottom:25px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;">Paid Amount (New Payment) <span style="color:red;">*</span></label>
                <input type="number" id="manual_paid_amount" min="0" placeholder="e.g. 5000" style="width:100%; padding:12px; border:2px solid var(--border-color); border-radius:10px;">
                <small style="color:var(--text-muted); font-size:11px;">This will be added to their total paid amount.</small>
            </div>


            <button type="submit" style="width:100%; padding:15px; background:var(--grad-dark); color:white; border:none; border-radius:12px; font-weight:700; font-size:16px; cursor:pointer;">
                <i class="fa-solid fa-save"></i> Save Payment Record
            </button>
        </form>
    </div>
</div>

<script>
function openManualPaymentModal() {
    document.getElementById('manualPaymentModal').style.display = 'flex';
    document.getElementById('manualPaymentForm').reset();
    document.getElementById('manual_display_name').textContent = '-';
    document.getElementById('manual_display_reg').textContent = '-';
}

function closeManualPaymentModal() {
    document.getElementById('manualPaymentModal').style.display = 'none';
}

function fillStudentDetails() {
    const select = document.getElementById('manual_student_select');
    const option = select.options[select.selectedIndex];
    
    if (select.value) {
        document.getElementById('manual_display_name').textContent = option.getAttribute('data-name');
        document.getElementById('manual_display_reg').textContent = option.getAttribute('data-reg');
    } else {
        document.getElementById('manual_display_name').textContent = '-';
        document.getElementById('manual_display_reg').textContent = '-';
    }
}

function submitManualPayment(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.innerHTML = 'Saving...';
    btn.disabled = true;

    const studentId = document.getElementById('manual_student_select').value;
    const pendingAmount = document.getElementById('manual_pending_amount').value;
    const paidAmount = document.getElementById('manual_paid_amount').value;

    fetch('manual_payment_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ student_id: studentId, pending_amount: pendingAmount, paid_amount: paidAmount })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('✅ Payment updated successfully!');
            location.reload();
        } else {
            alert('❌ Error: ' + data.error);
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    })
    .catch(err => {
        alert('❌ Network Error');
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
}
</script>

</main>
    </div>
</div>

<!-- Add Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:25px;">
            <h3>Add/Update Payment</h3>
            <span onclick="document.getElementById('addModal').style.display='none'" class="close-modal">&times;</span>
        </div>
        <form method="POST">
<input type="hidden" name="payment_id" id="modal_payment_id" value="">
            <div class="form-group">
                <label>Student</label>
                <select name="student_id" id="studentSelect" required>
                    <option value="">-- Select Student --</option>
                    <?php foreach($students as $s): ?>
                        <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['full_name']); ?> (<?php echo $s['reg_number']; ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status" required>
                    <option value="paid">Paid</option>
                    <option value="pending">Pending</option>
                </select>
            </div>
            <div class="form-group">
                <label>Amount (TSh)</label>
                <input type="number" name="amount" id="modal_amount" step="1000" placeholder="e.g., 500000" required>
            </div>

            <!-- NEW: Payment Clearing Section -->
            <div style="background:#f0fdf4; padding:15px; border-radius:10px; border:1px solid #bbf7d0; margin-bottom:20px;">
                <label style="color:#166534; font-weight:700; font-size:14px; display:block; margin-bottom:8px;">
                    <i class="fa-solid fa-money-bill-transfer"></i> Log a Payment Received
                </label>
                <div style="display:flex; gap:10px;">
                    <input type="number" id="amount_paid_input" step="500" placeholder="Amount Paid (TSh)" style="flex:1; padding:10px; border:1px solid #86efac; border-radius:8px;">
                    <button type="button" class="btn-success" id="clearPaymentBtn" onclick="logPartialPayment()" style="background:#10b981; color:white; border:none; padding:10px 20px; border-radius:8px; font-weight:700; cursor:pointer;">
                        Clear
                    </button>
                </div>
                <div style="font-size:11px; color:#166534; margin-top:6px; opacity:0.8;">
                    Entering a value here will subtract it from the main amount and log it as Paid.
                </div>
            </div>
            <div class="form-group">
                <label>Semester</label>
                <select name="semester" required>
                    <option value="1">Semester 1</option>
                    <option value="2">Semester 2</option>
                </select>
            </div>
            <div class="form-group">
                <label>Academic Year</label>
                <input type="text" name="academic_year" class="academic-year-input" placeholder="e.g., 2024-2025" value="<?php echo htmlspecialchars($current_academic_year); ?>" required>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-close-modal" onclick="document.getElementById('addModal').style.display='none'">Cancel</button>
                <button type="submit" name="update_payment" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>

    function editPayment(id, amount, status) {
        // Set the student dropdown
        document.getElementById('studentSelect').value = id;
        
        // Set the hidden payment ID for the clear function
        document.getElementById('modal_payment_id').value = id;
        
        // Pre-fill the current amount in the main input
        document.getElementById('modal_amount').value = amount;
        
        // Reset the "Amount Paid" input
        document.getElementById('amount_paid_input').value = '';
        
        document.getElementById('addModal').style.display = 'flex';
    }


window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
}

    function logPartialPayment() {
        const paymentId = document.getElementById('modal_payment_id').value;
        const amountPaid = document.getElementById('amount_paid_input').value;
        const btn = document.getElementById('clearPaymentBtn');
        
        if (!paymentId) { alert('Please select a student first.'); return; }
        if (!amountPaid || amountPaid <= 0) { alert('Please enter a valid amount.'); return; }

        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '...';

        fetch('clear_payment_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ payment_id: paymentId, amount_paid: amountPaid })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                alert(`✅ Payment cleared! New balance: TSh ${res.new_balance}`);
                location.reload();
            } else {
                alert('❌ Error: ' + res.error);
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        })
        .catch(err => {
            alert('❌ Network Error: ' + err.message);
            btn.disabled = false;
            btn.innerHTML = originalText;
        });
    }

</script>
<script src="/hostel_system/assets/js/theme.js">
    function logPartialPayment() {
        const paymentId = document.getElementById('modal_payment_id').value;
        const amountPaid = document.getElementById('amount_paid_input').value;
        const btn = document.getElementById('clearPaymentBtn');
        
        if (!paymentId) { alert('Please select a student first.'); return; }
        if (!amountPaid || amountPaid <= 0) { alert('Please enter a valid amount.'); return; }

        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '...';

        fetch('clear_payment_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ payment_id: paymentId, amount_paid: amountPaid })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                alert(`✅ Payment cleared! New balance: TSh ${res.new_balance}`);
                location.reload();
            } else {
                alert('❌ Error: ' + res.error);
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        })
        .catch(err => {
            alert('❌ Network Error: ' + err.message);
            btn.disabled = false;
            btn.innerHTML = originalText;
        });
    }

</script>
<script src="/hostel_system/assets/js/no-bfcache.js">
    function logPartialPayment() {
        const paymentId = document.getElementById('modal_payment_id').value;
        const amountPaid = document.getElementById('amount_paid_input').value;
        const btn = document.getElementById('clearPaymentBtn');
        
        if (!paymentId) { alert('Please select a student first.'); return; }
        if (!amountPaid || amountPaid <= 0) { alert('Please enter a valid amount.'); return; }

        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '...';

        fetch('clear_payment_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ payment_id: paymentId, amount_paid: amountPaid })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                alert(`✅ Payment cleared! New balance: TSh ${res.new_balance}`);
                location.reload();
            } else {
                alert('❌ Error: ' + res.error);
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        })
        .catch(err => {
            alert('❌ Network Error: ' + err.message);
            btn.disabled = false;
            btn.innerHTML = originalText;
        });
    }

</script>

<script>
// PAYMENT_EDIT_OVERRIDE: all modal actions go through payment_edit_api.php
function sendEdit(payload, btn) {
    const old = btn ? btn.innerHTML : '';
    if (btn) { btn.innerHTML = 'Saving...'; btn.disabled = true; }
    fetch('payment_edit_api.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) { location.reload(); }
        else { alert('❌ ' + d.error); if (btn) { btn.innerHTML = old; btn.disabled = false; } }
    })
    .catch(() => { alert('❌ Network error'); if (btn) { btn.innerHTML = old; btn.disabled = false; } });
}

// Edit/Add button on a row: open modal, Pending by default, amount blank
function editPayment(id, amount, status) {
    const modal = document.getElementById('addModal');
    const sel = document.getElementById('studentSelect');
    if (sel) sel.value = id;
    const form = modal.querySelector('form');
    if (form) {
        const st = form.querySelector('[name="status"]');
        const am = form.querySelector('[name="amount"]');
        if (st) st.value = 'pending';
        if (am) am.value = '';
    }
    const paidInput = document.getElementById('amount_paid_input');
    if (paidInput) paidInput.value = '';
    modal.style.display = 'flex';
}

// "Log a Payment Received" button
function logPartialPayment() {
    const sid = document.getElementById('studentSelect').value;
    const amt = document.getElementById('amount_paid_input').value;
    if (!sid) { alert('Please select a student.'); return; }
    if (!amt || amt <= 0) { alert('Please enter a valid amount.'); return; }
    sendEdit({student_id: sid, log_amount: amt}, document.getElementById('clearPaymentBtn'));
}

// Main Save button of the modal form
document.addEventListener('submit', function (e) {
    const modal = document.getElementById('addModal');
    if (!modal || !modal.contains(e.target)) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const f = new FormData(e.target);
    const btn = e.target.querySelector('[type="submit"]');
    sendEdit({
        student_id: f.get('student_id'),
        status: f.get('status'),
        amount: f.get('amount')
    }, btn);
}, true);
</script>
</body>
</html>
