<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('matron');

// Get all critical health cases for female students
$critical_cases = $pdo->prepare("
    SELECT 
        s.id as student_id,
        s.full_name, 
        s.reg_number, 
        s.phone, 
        s.alternate_phone,
        s.guardian_name, 
        s.guardian_phone, 
        s.guardian_relation,
        s.emergency_contact_name, 
        s.emergency_contact_phone,
        r.room_number, 
        r.floor,
        h.condition_name, 
        h.severity, 
        h.medication,
        h.treatment_plan,
        h.emergency_instructions,
        h.emergency_contact_primary,
        h.emergency_contact_secondary
    FROM students s
    LEFT JOIN rooms r ON s.room_id = r.id
    LEFT JOIN health_records h ON s.id = h.student_id
    WHERE s.gender = 'female'
    AND (h.severity IN ('critical', 'high') OR s.has_health_complications = 'yes')
    ORDER BY 
        CASE WHEN h.severity = 'critical' THEN 1 
             WHEN h.severity = 'high' THEN 2 
             ELSE 3 
        END,
        s.full_name
");
$critical_cases->execute();
$critical_cases = $critical_cases->fetchAll();

$critical_count = count($critical_cases);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Critical Health Alerts - Matron</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .critical-header {
            background: linear-gradient(135deg, #e94560, #c82333);
            color: white;
            padding: 25px;
            border-radius: 20px;
            margin-bottom: 25px;
        }
        .critical-card {
            background: var(--bg-white);
            border-radius: 20px;
            margin-bottom: 25px;
            overflow: hidden;
            box-shadow: var(--shadow-card);
            border-left: 5px solid #e94560;
            transition: transform 0.2s;
        }
        .critical-card:hover { transform: translateY(-3px); }
        .critical-card-header {
            background: rgba(233,69,96,0.08);
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .critical-card-body { padding: 20px; }
        .severity-critical {
            background: #e94560;
            color: white;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
            animation: pulse 1.5s infinite;
        }
        .severity-high {
            background: #fd7e14;
            color: white;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
        }
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .info-section {
            background: var(--bg-page);
            border-radius: 15px;
            padding: 15px;
        }
        .info-section h4 {
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--purple-main);
            font-size: 14px;
        }
        .info-row {
            display: flex;
            margin-bottom: 8px;
            font-size: 13px;
            flex-wrap: wrap;
        }
        .info-label {
            width: 120px;
            font-weight: 600;
            color: var(--text-secondary);
        }
        .info-value { flex: 1; color: var(--text-primary); }
        .action-buttons { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 15px; }
        .btn-call { background: #25D366; color: white; border: none; padding: 8px 16px; border-radius: 30px; cursor: pointer; }
        .btn-emergency { background: #e94560; color: white; border: none; padding: 8px 16px; border-radius: 30px; cursor: pointer; }
        .stats-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
        .stat-card-critical { background: linear-gradient(135deg, #e94560, #c82333); color: white; text-align: center; padding: 20px; border-radius: 20px; }
        .stat-number { font-size: 36px; font-weight: 800; }
        .btn-primary { background: var(--grad-dark); color: #fff; padding: 8px 20px; border-radius: 30px; text-decoration: none; display: inline-block; }
        .no-alerts { text-align: center; padding: 50px; background: var(--bg-white); border-radius: 20px; }
        .no-alerts i { font-size: 48px; color: #00b894; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="critical-header">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                    <div>
                        <h1><i class="fa-solid fa-heartbeat"></i> Critical Health Alerts</h1>
                        <p>Female students requiring immediate medical attention</p>
                    </div>
                    <div><a href="dashboard.php" class="btn-outline" style="background:rgba(255,255,255,0.2); color:white; padding:10px 20px; border-radius:30px; text-decoration:none;"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
                </div>
            </div>

            <div class="stats-row">
                <div class="stat-card-critical"><div class="stat-number"><?php echo $critical_count; ?></div><div class="stat-label">Critical / High Priority</div></div>
                <div class="stat-card-critical" style="background: linear-gradient(135deg, #7B3FE4, #5a2db8);"><div class="stat-number"><?php echo $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'female' AND has_health_complications = 'yes'")->fetchColumn(); ?></div><div class="stat-label">With Health Complications</div></div>
                <div class="stat-card-critical" style="background: linear-gradient(135deg, #00b894, #00997a);"><div class="stat-number"><?php echo $pdo->query("SELECT COUNT(*) FROM students WHERE gender = 'female'")->fetchColumn(); ?></div><div class="stat-label">Total Female Students</div></div>
            </div>

            <?php if(count($critical_cases) > 0): ?>
                <?php foreach($critical_cases as $student): 
                    $severity = $student['severity'] ?? 'high';
                    $severity_class = ($severity == 'critical') ? 'severity-critical' : 'severity-high';
                    $severity_text = ($severity == 'critical') ? 'CRITICAL' : 'HIGH PRIORITY';
                ?>
                <div class="critical-card">
                    <div class="critical-card-header">
                        <div>
                            <h2 style="font-size: 18px;"><?php echo htmlspecialchars($student['full_name']); ?></h2>
                            <p>Reg: <?php echo $student['reg_number']; ?> | Room: <?php echo $student['room_number'] ?? 'Not Assigned'; ?> (<?php echo $student['floor'] ?? '-'; ?> Floor)</p>
                        </div>
                        <div><span class="<?php echo $severity_class; ?>"><i class="fa-solid fa-exclamation-triangle"></i> <?php echo $severity_text; ?></span></div>
                    </div>
                    <div class="critical-card-body">
                        <div class="info-grid">
                            <div class="info-section">
                                <h4><i class="fa-solid fa-stethoscope"></i> Medical Condition</h4>
                                <div class="info-row"><div class="info-label">Condition:</div><div class="info-value"><strong><?php echo htmlspecialchars($student['condition_name'] ?? 'Not specified'); ?></strong></div></div>
                                <div class="info-row"><div class="info-label">Medication:</div><div class="info-value"><?php echo nl2br(htmlspecialchars($student['medication'] ?? 'None')); ?></div></div>
                                <div class="info-row"><div class="info-label">Treatment Plan:</div><div class="info-value"><?php echo nl2br(htmlspecialchars($student['treatment_plan'] ?? 'Not specified')); ?></div></div>
                            </div>
                            <div class="info-section">
                                <h4><i class="fa-solid fa-address-card"></i> Contact Information</h4>
                                <div class="info-row"><div class="info-label">Student Phone:</div><div class="info-value"><?php echo $student['phone'] ?: 'Not provided'; ?></div></div>
                                <div class="info-row"><div class="info-label">Guardian:</div><div class="info-value"><?php echo htmlspecialchars($student['guardian_name']); ?> (<?php echo $student['guardian_phone']; ?>)</div></div>
                                <div class="info-row"><div class="info-label">Emergency:</div><div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_name'] ?: $student['guardian_name']); ?> - <?php echo $student['emergency_contact_primary'] ?: $student['guardian_phone']; ?></div></div>
                            </div>
                            <div class="info-section">
                                <h4><i class="fa-solid fa-briefcase-medical"></i> Emergency Instructions</h4>
                                <div style="background: var(--bg-white); padding: 10px; border-radius: 8px;">
                                    <?php echo nl2br(htmlspecialchars($student['emergency_instructions'] ?? $student['treatment_plan'] ?? 'Monitor student closely. Contact guardian if symptoms worsen.')); ?>
                                </div>
                            </div>
                        </div>
                        <div class="action-buttons">
                            <button class="btn-call" onclick="makeCall('<?php echo $student['phone']; ?>')"><i class="fa-solid fa-phone"></i> Call Student</button>
                            <button class="btn-call" onclick="makeCall('<?php echo $student['guardian_phone']; ?>')"><i class="fa-solid fa-users"></i> Call Guardian</button>
                            <button class="btn-emergency" onclick="emergencyCall('<?php echo $student['emergency_contact_primary'] ?: $student['guardian_phone']; ?>', '<?php echo addslashes($student['full_name']); ?>')"><i class="fa-solid fa-ambulance"></i> Emergency Alert</button>
                            <a href="health_records.php?student=<?php echo $student['student_id']; ?>" class="btn-primary"><i class="fa-solid fa-notes-medical"></i> View Records</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-alerts">
                    <i class="fa-solid fa-check-circle"></i>
                    <h3>No Critical Health Cases</h3>
                    <p>All female students are currently stable.</p>
                </div>
            <?php endif; ?>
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

function emergencyCall(phoneNumber, studentName) {
    if(confirm(`🚨 EMERGENCY ALERT for ${studentName}\n\nProceed with emergency call to ${phoneNumber}?`)) {
        window.location.href = 'tel:' + phoneNumber;
    }
}
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
