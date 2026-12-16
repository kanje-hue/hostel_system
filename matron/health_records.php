<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('matron');

$message = '';
$message_type = '';

// Get all female students for dropdown
$students = $pdo->prepare("
    SELECT s.id, s.full_name, s.reg_number 
    FROM students s
    WHERE s.gender = 'female'
    ORDER BY s.full_name
");
$students->execute();
$students = $students->fetchAll();

// Handle Add/Update Health Record
if(isset($_POST['save_record'])) {
    $student_id = $_POST['student_id'];
    $condition_name = trim($_POST['condition_name'] ?? '');
    $severity = $_POST['severity'] ?? 'low';
    $medication = trim($_POST['medication'] ?? '');
    $treatment_plan = trim($_POST['treatment_plan'] ?? '');
    $emergency_instructions = trim($_POST['emergency_instructions'] ?? '');
    $emergency_contact_primary = trim($_POST['emergency_contact_primary'] ?? '');
    $emergency_contact_secondary = trim($_POST['emergency_contact_secondary'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $last_checkup = $_POST['last_checkup'] ?? null;
    
    if(empty($student_id) || empty($condition_name)) {
        $message = 'Student and condition name are required.';
        $message_type = 'error';
    } else {
        try {
            // Check if record exists
            $check = $pdo->prepare("SELECT id FROM health_records WHERE student_id = ?");
            $check->execute([$student_id]);
            
            if($check->fetch()) {
                // Update existing - removed recorded_by from update
                $stmt = $pdo->prepare("
                    UPDATE health_records SET 
                        condition_name = ?,
                        severity = ?,
                        medication = ?,
                        treatment_plan = ?,
                        emergency_instructions = ?,
                        emergency_contact_primary = ?,
                        emergency_contact_secondary = ?,
                        notes = ?,
                        last_checkup = ?,
                        updated_at = NOW()
                    WHERE student_id = ?
                ");
                $stmt->execute([
                    $condition_name, $severity, $medication, $treatment_plan,
                    $emergency_instructions, $emergency_contact_primary,
                    $emergency_contact_secondary, $notes, $last_checkup,
                    $student_id
                ]);
                $message = "Health record updated successfully!";
                $message_type = 'success';
            } else {
                // Insert new - removed recorded_by
                $stmt = $pdo->prepare("
                    INSERT INTO health_records (
                        student_id, condition_name, severity, medication,
                        treatment_plan, emergency_instructions,
                        emergency_contact_primary, emergency_contact_secondary,
                        notes, last_checkup
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $student_id, $condition_name, $severity, $medication,
                    $treatment_plan, $emergency_instructions,
                    $emergency_contact_primary, $emergency_contact_secondary,
                    $notes, $last_checkup
                ]);
                $message = "Health record added successfully!";
                $message_type = 'success';
            }
        } catch(PDOException $e) {
            $message = "Database error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Handle Delete
if(isset($_GET['delete']) && isset($_GET['student_id'])) {
    $student_id = (int)$_GET['student_id'];
    try {
        $stmt = $pdo->prepare("DELETE FROM health_records WHERE student_id = ?");
        $stmt->execute([$student_id]);
        $message = "Health record deleted successfully!";
        $message_type = 'success';
    } catch(PDOException $e) {
        $message = "Error deleting record: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all health records
$records = [];
try {
    $records = $pdo->prepare("
        SELECT h.*, s.full_name, s.reg_number, s.guardian_name, s.guardian_phone
        FROM health_records h
        JOIN students s ON h.student_id = s.id
        WHERE s.gender = 'female'
        ORDER BY 
            CASE h.severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END,
            s.full_name
    ");
    $records->execute();
    $records = $records->fetchAll();
} catch(PDOException $e) {
    $records = [];
}

// Get edit record
$edit_record = null;
if(isset($_GET['edit']) && isset($_GET['student_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM health_records WHERE student_id = ?");
        $stmt->execute([$_GET['student_id']]);
        $edit_record = $stmt->fetch();
    } catch(PDOException $e) {
        // Ignore
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Health Records - Matron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        * { font-size: 18px !important; }
        body { font-size: 18px !important; color: #1a1a2e !important; }
        .page-content { padding: 20px; max-width: 100%; }
        .container { max-width: 100%; margin: 0; padding: 0; }
        .page-header {
            text-align: center;
            margin-bottom: 25px;
            padding: 20px;
            background: var(--bg-white);
            border-radius: 16px;
            box-shadow: var(--shadow-card);
        }
        .page-header h1 { font-size: 32px !important; font-weight: 800; color: #1a1a2e !important; }
        .page-header p { font-size: 18px !important; color: #333 !important; }
        .form-section {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: var(--shadow-card);
        }
        .form-section h2 {
            font-size: 22px !important;
            font-weight: 700;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 3px solid var(--purple-main);
            color: #1a1a2e !important;
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 15px;
        }
        .form-group { margin-bottom: 15px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            font-size: 18px !important;
            color: #1a1a2e !important;
        }
        .form-group label .required { color: #e94560; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 18px !important;
            background: var(--bg-page);
            color: #1a1a2e !important;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: var(--purple-main);
            outline: none;
            box-shadow: 0 0 0 3px rgba(123,63,228,0.1);
        }
        .form-group textarea { min-height: 80px; resize: vertical; font-size: 18px !important; }
        
        .btn-submit {
            padding: 14px 35px;
            background: var(--grad-dark);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 18px !important;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(123,63,228,0.3); }
        .btn-back {
            padding: 14px 30px;
            background: transparent;
            color: #1a1a2e !important;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            text-decoration: none;
            display: inline-block;
            font-size: 18px !important;
        }
        .btn-back:hover { border-color: var(--purple-main); color: var(--purple-main) !important; }
        .btn-row { display: flex; gap: 15px; margin-top: 20px; flex-wrap: wrap; }
        
        .error-message {
            background: rgba(233,69,96,0.1);
            color: #e94560;
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            border-left: 4px solid #e94560;
            font-size: 18px !important;
        }
        .success-message {
            background: rgba(0,184,148,0.1);
            color: #00b894;
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            border-left: 4px solid #00b894;
            font-size: 18px !important;
        }
        
        .record-card {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: var(--shadow-card);
            border-left: 5px solid var(--purple-main);
        }
        .record-card.critical { border-left-color: #e94560; background: rgba(233,69,96,0.05); }
        .record-card.high { border-left-color: #fd7e14; background: rgba(253,126,20,0.05); }
        .record-card.medium { border-left-color: #fdcb6e; background: rgba(253,203,110,0.05); }
        .record-card.low { border-left-color: #00b894; background: rgba(0,184,148,0.05); }
        
        .record-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }
        .record-header .name { font-size: 22px !important; font-weight: 700; color: #1a1a2e !important; }
        .record-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 10px;
            margin: 10px 0;
            padding: 10px 0;
            border-top: 1px solid var(--border-color);
            border-bottom: 1px solid var(--border-color);
        }
        .record-details .item .label { 
            font-size: 16px !important; 
            color: #555 !important; 
            font-weight: 600;
        }
        .record-details .item .value { 
            font-size: 18px !important; 
            font-weight: 600; 
            color: #1a1a2e !important; 
        }
        .record-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
        
        .severity-badge {
            padding: 6px 18px;
            border-radius: 20px;
            font-size: 16px !important;
            font-weight: 700;
        }
        .severity-critical { background: #e94560; color: white; }
        .severity-high { background: #fd7e14; color: white; }
        .severity-medium { background: #fdcb6e; color: #333; }
        .severity-low { background: #00b894; color: white; }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        .stat-box {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--shadow-card);
        }
        .stat-box .number { font-size: 36px !important; font-weight: 800; color: #1a1a2e !important; }
        .stat-box .label { font-size: 18px !important; color: #555 !important; }
        
        .btn-sm { padding: 8px 18px; font-size: 16px !important; border-radius: 8px; }
        .btn-edit { background: #0984e3; color: white; border: none; padding: 8px 18px; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 16px !important; }
        .btn-delete { background: #e94560; color: white; border: none; padding: 8px 18px; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 16px !important; }
        .btn-view { background: var(--purple-main); color: white; border: none; padding: 8px 18px; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 16px !important; }
        .btn-call { background: #25D366; color: white; border: none; padding: 8px 18px; border-radius: 8px; cursor: pointer; font-size: 16px !important; }
        
        @media (max-width: 992px) {
            .form-grid { grid-template-columns: 1fr 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 768px) {
            .form-grid { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: 1fr; }
            * { font-size: 16px !important; }
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="container">
                <div class="page-header">
                    <h1><i class="fa-solid fa-notes-medical" style="color: var(--purple-main);"></i> Health Records</h1>
                    <p>Manage health records for female students</p>
                </div>

                <?php if($message && $message_type == 'error'): ?>
                    <div class="error-message"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $message; ?></div>
                <?php endif; ?>

                <?php if($message && $message_type == 'success'): ?>
                    <div class="success-message"><i class="fa-solid fa-check-circle"></i> <?php echo $message; ?></div>
                <?php endif; ?>

                <!-- Statistics -->
                <?php
                $critical_count = 0;
                $high_count = 0;
                $medium_count = 0;
                $low_count = 0;
                foreach($records as $r) {
                    if($r['severity'] == 'critical') $critical_count++;
                    elseif($r['severity'] == 'high') $high_count++;
                    elseif($r['severity'] == 'medium') $medium_count++;
                    elseif($r['severity'] == 'low') $low_count++;
                }
                ?>
                <div class="stats-grid">
                    <div class="stat-box"><div class="number" style="color: #e94560;"><?php echo $critical_count; ?></div><div class="label">Critical</div></div>
                    <div class="stat-box"><div class="number" style="color: #fd7e14;"><?php echo $high_count; ?></div><div class="label">High</div></div>
                    <div class="stat-box"><div class="number" style="color: #fdcb6e;"><?php echo $medium_count; ?></div><div class="label">Medium</div></div>
                    <div class="stat-box"><div class="number" style="color: #00b894;"><?php echo $low_count; ?></div><div class="label">Low</div></div>
                </div>

                <!-- Add/Edit Form -->
                <div class="form-section">
                    <h2><i class="fa-solid fa-user-md"></i> <?php echo $edit_record ? 'Edit' : 'Add'; ?> Health Record</h2>
                    <form method="POST">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Student <span class="required">*</span></label>
                                <select name="student_id" required>
                                    <option value="">Select Student</option>
                                    <?php foreach($students as $s): ?>
                                        <option value="<?php echo $s['id']; ?>" <?php echo ($edit_record && $edit_record['student_id'] == $s['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($s['full_name']); ?> (<?php echo $s['reg_number']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Condition Name <span class="required">*</span></label>
                                <input type="text" name="condition_name" value="<?php echo $edit_record['condition_name'] ?? ''; ?>" placeholder="e.g., Asthma, Diabetes" required>
                            </div>
                            <div class="form-group">
                                <label>Severity <span class="required">*</span></label>
                                <select name="severity" required>
                                    <option value="low" <?php echo ($edit_record && $edit_record['severity'] == 'low') ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo ($edit_record && $edit_record['severity'] == 'medium') ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo ($edit_record && $edit_record['severity'] == 'high') ? 'selected' : ''; ?>>High</option>
                                    <option value="critical" <?php echo ($edit_record && $edit_record['severity'] == 'critical') ? 'selected' : ''; ?>>Critical</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Medication</label>
                                <input type="text" name="medication" value="<?php echo $edit_record['medication'] ?? ''; ?>" placeholder="e.g., Inhaler, Insulin">
                            </div>
                            <div class="form-group full-width">
                                <label>Treatment Plan</label>
                                <textarea name="treatment_plan" rows="2" placeholder="Describe the treatment plan..."><?php echo $edit_record['treatment_plan'] ?? ''; ?></textarea>
                            </div>
                            <div class="form-group full-width">
                                <label>Emergency Instructions</label>
                                <textarea name="emergency_instructions" rows="2" placeholder="What to do in case of emergency..."><?php echo $edit_record['emergency_instructions'] ?? ''; ?></textarea>
                            </div>
                            <div class="form-group">
                                <label>Emergency Contact 1</label>
                                <input type="text" name="emergency_contact_primary" value="<?php echo $edit_record['emergency_contact_primary'] ?? ''; ?>" placeholder="Phone number">
                            </div>
                            <div class="form-group">
                                <label>Emergency Contact 2</label>
                                <input type="text" name="emergency_contact_secondary" value="<?php echo $edit_record['emergency_contact_secondary'] ?? ''; ?>" placeholder="Phone number">
                            </div>
                            <div class="form-group">
                                <label>Last Checkup</label>
                                <input type="date" name="last_checkup" value="<?php echo $edit_record['last_checkup'] ?? ''; ?>">
                            </div>
                            <div class="form-group full-width">
                                <label>Notes</label>
                                <textarea name="notes" rows="2" placeholder="Additional notes..."><?php echo $edit_record['notes'] ?? ''; ?></textarea>
                            </div>
                        </div>
                        <div class="btn-row">
                            <button type="submit" name="save_record" class="btn-submit">
                                <i class="fa-solid fa-save"></i> <?php echo $edit_record ? 'Update' : 'Save'; ?> Record
                            </button>
                            <?php if($edit_record): ?>
                                <a href="health_records.php" class="btn-back"><i class="fa-solid fa-times"></i> Cancel Edit</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Records List -->
                <div class="form-section">
                    <h2><i class="fa-solid fa-list"></i> Health Records (<?php echo count($records); ?>)</h2>
                    
                    <?php if(count($records) > 0): ?>
                        <?php foreach($records as $record): ?>
                            <div class="record-card <?php echo $record['severity']; ?>">
                                <div class="record-header">
                                    <div>
                                        <span class="name"><?php echo htmlspecialchars($record['full_name']); ?></span>
                                        <span style="font-size:18px; color:#555;"> - <?php echo $record['reg_number']; ?></span>
                                    </div>
                                    <div>
                                        <span class="severity-badge severity-<?php echo $record['severity']; ?>">
                                            <?php echo strtoupper($record['severity']); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="record-details">
                                    <div class="item">
                                        <div class="label">Condition</div>
                                        <div class="value"><?php echo htmlspecialchars($record['condition_name']); ?></div>
                                    </div>
                                    <div class="item">
                                        <div class="label">Medication</div>
                                        <div class="value"><?php echo $record['medication'] ?: 'None'; ?></div>
                                    </div>
                                    <div class="item">
                                        <div class="label">Guardian</div>
                                        <div class="value"><?php echo htmlspecialchars($record['guardian_name']); ?></div>
                                    </div>
                                    <div class="item">
                                        <div class="label">Guardian Phone</div>
                                        <div class="value"><?php echo $record['guardian_phone']; ?></div>
                                    </div>
                                    <div class="item">
                                        <div class="label">Emergency Contact</div>
                                        <div class="value"><?php echo $record['emergency_contact_primary'] ?: 'Not set'; ?></div>
                                    </div>
                                    <div class="item">
                                        <div class="label">Last Checkup</div>
                                        <div class="value"><?php echo $record['last_checkup'] ? date('M j, Y', strtotime($record['last_checkup'])) : 'Not recorded'; ?></div>
                                    </div>
                                </div>
                                <?php if($record['treatment_plan']): ?>
                                    <div style="margin: 10px 0; font-size:18px; color:#1a1a2e;">
                                        <strong>Treatment Plan:</strong> <?php echo nl2br(htmlspecialchars(substr($record['treatment_plan'], 0, 200))); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if($record['emergency_instructions']): ?>
                                    <div style="margin: 10px 0; font-size:18px; background: rgba(233,69,96,0.05); padding: 10px 14px; border-radius: 8px; color:#1a1a2e;">
                                        <strong><i class="fa-solid fa-ambulance" style="color:#e94560;"></i> Emergency:</strong> <?php echo nl2br(htmlspecialchars(substr($record['emergency_instructions'], 0, 150))); ?>
                                    </div>
                                <?php endif; ?>
                                <div class="record-actions">
                                    <a href="health_records.php?edit=1&student_id=<?php echo $record['student_id']; ?>" class="btn-edit"><i class="fa-solid fa-edit"></i> Edit</a>
                                    <a href="health_records.php?delete=1&student_id=<?php echo $record['student_id']; ?>" class="btn-delete" onclick="return confirm('Delete this health record?')"><i class="fa-solid fa-trash"></i> Delete</a>
                                    <a href="critical_alerts.php" class="btn-view"><i class="fa-solid fa-eye"></i> View Alerts</a>
                                    <button class="btn-call" onclick="makeCall('<?php echo $record['guardian_phone']; ?>')">
                                        <i class="fa-solid fa-phone"></i> Call Guardian
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align:center; padding:50px; color:#555; font-size:20px;">
                            <i class="fa-solid fa-notes-medical fa-3x" style="display:block; margin-bottom:15px; color:#999;"></i>
                            <p>No health records found. Add a new record above.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
function makeCall(phoneNumber) {
    if(phoneNumber && phoneNumber !== 'Not provided' && phoneNumber !== '') {
        window.location.href = 'tel:' + phoneNumber;
    } else {
        alert('No phone number available.');
    }
}
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
