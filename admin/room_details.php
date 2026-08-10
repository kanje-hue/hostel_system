<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

$room_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Get room information
$room = $pdo->prepare("
    SELECT r.*, 
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'occupied') as occupied_count,
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_count,
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'booked_pending') as pending_count
    FROM rooms r
    WHERE r.id = ?
");
$room->execute([$room_id]);
$room = $room->fetch();

if(!$room) {
    header('Location: manage_rooms.php');
    exit();
}

// Get all students in this room with their details
$students = $pdo->prepare("
    SELECT s.id, s.full_name, s.reg_number, s.phone, s.gender,
           s.has_health_complications, s.physical_disability, s.health_details, s.disability_details,
           s.guardian_name, s.guardian_phone,
           b.bed_number, b.bed_type, b.status as bed_status
    FROM students s
    JOIN beds b ON s.user_id = b.student_id
    WHERE b.room_id = ? AND b.status = 'occupied'
    ORDER BY b.bed_number
");
$students->execute([$room_id]);
$students = $students->fetchAll();

// Get all beds in the room with status
$beds = $pdo->prepare("
    SELECT b.*, 
           s.full_name, s.reg_number, s.has_health_complications, s.physical_disability,
           s.guardian_phone
    FROM beds b
    LEFT JOIN students s ON b.student_id = s.user_id
    WHERE b.room_id = ?
    ORDER BY b.bed_number
");
$beds->execute([$room_id]);
$beds = $beds->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Room Details - Room <?php echo $room['room_number']; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .room-header {
            background: linear-gradient(135deg, var(--purple-main), var(--purple-mid));
            color: white;
            padding: 25px;
            border-radius: 20px;
            margin-bottom: 25px;
        }
        .beds-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        .bed-card {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 15px;
            text-align: center;
            transition: transform 0.2s;
            border: 2px solid var(--border-color);
            position: relative;
        }
        .bed-card:hover { transform: translateY(-5px); }
        .bed-available { border-color: #00b894; background: rgba(0,184,148,0.05); }
        .bed-occupied { border-color: #e94560; background: rgba(233,69,96,0.05); }
        .bed-pending { border-color: #fdcb6e; background: rgba(253,203,110,0.05); }
        .bed-number {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .bed-type {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .bed-type-top { background: #0984e3; color: white; }
        .bed-type-bottom { background: #00b894; color: white; }
        .health-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: help;
        }
        .health-critical { background: #e94560; color: white; animation: pulse 1.5s infinite; }
        .health-disability { background: #6c5ce7; color: white; }
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        .student-info {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--border-color);
            font-size: 12px;
        }
        .student-card {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 15px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            border-left: 4px solid var(--purple-main);
        }
        .student-card.critical { border-left-color: #e94560; background: rgba(233,69,96,0.05); }
        .student-card.disability { border-left-color: #6c5ce7; background: rgba(108,92,231,0.05); }
        .stats-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 20px;
            text-align: center;
        }
        .stat-number { font-size: 32px; font-weight: 800; }
        .stat-label { font-size: 12px; color: var(--text-muted); }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <!-- Room Header -->
            <div class="room-header">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                    <div>
                        <h1><i class="fa-solid fa-door-open"></i> Room <?php echo $room['room_number']; ?></h1>
                        <p><?php echo $room['floor']; ?> Floor | <?php echo ucfirst($room['gender_allowed']); ?> Only | Status: <?php echo ucfirst($room['status']); ?></p>
                    </div>
                    <div>
                        <a href="manage_rooms.php" class="btn-outline" style="background: rgba(255,255,255,0.2); color: white;"><i class="fa-solid fa-arrow-left"></i> Back to Rooms</a>
                    </div>
                </div>
            </div>

            <!-- Statistics -->
            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-number" style="color: #00b894;"><?php echo $room['occupied_count']; ?></div>
                    <div class="stat-label">Occupied Beds</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: #fdcb6e;"><?php echo $room['pending_count']; ?></div>
                    <div class="stat-label">Pending Bookings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: #0984e3;"><?php echo $room['available_count']; ?></div>
                    <div class="stat-label">Available Beds</div>
                </div>
            </div>

            <!-- Beds Visualization -->
            <h2 style="margin-bottom: 20px;"><i class="fa-solid fa-bed"></i> Bed Layout</h2>
            <div class="beds-grid">
                <?php foreach($beds as $bed): 
                    $bed_class = '';
                    $bed_status_text = '';
                    if($bed['status'] == 'available') {
                        $bed_class = 'bed-available';
                        $bed_status_text = 'Available';
                    } elseif($bed['status'] == 'occupied') {
                        $bed_class = 'bed-occupied';
                        $bed_status_text = 'Occupied';
                    } elseif($bed['status'] == 'booked_pending') {
                        $bed_class = 'bed-pending';
                        $bed_status_text = 'Booked - Pending Payment';
                    }
                    
                    $has_health = $bed['has_health_complications'] == 'yes';
                    $has_disability = $bed['physical_disability'] == 'yes';
                ?>
                <div class="bed-card <?php echo $bed_class; ?>">
                    <?php if($has_health): ?>
                        <div class="health-badge health-critical" title="Critical Health Condition: <?php echo htmlspecialchars($bed['health_details']); ?>">
                            <i class="fa-solid fa-heartbeat"></i>
                        </div>
                    <?php elseif($has_disability): ?>
                        <div class="health-badge health-disability" title="Physical Disability: <?php echo htmlspecialchars($bed['disability_details']); ?>">
                            <i class="fa-solid fa-wheelchair"></i>
                        </div>
                    <?php endif; ?>
                    <div class="bed-number"><?php echo $bed['bed_number']; ?></div>
                    <div class="bed-type <?php echo $bed['bed_type'] == 'top' ? 'bed-type-top' : 'bed-type-bottom'; ?>">
                        <i class="fa-solid fa-arrow-<?php echo $bed['bed_type'] == 'top' ? 'up' : 'down'; ?>"></i> <?php echo ucfirst($bed['bed_type']); ?> Bunk
                    </div>
                    <div class="status-text"><?php echo $bed_status_text; ?></div>
                    <?php if($bed['status'] == 'occupied' && $bed['full_name']): ?>
                    <div class="student-info">
                        <strong><?php echo htmlspecialchars($bed['full_name']); ?></strong><br>
                        Reg: <?php echo $bed['reg_number']; ?><br>
                        <i class="fa-solid fa-phone"></i> <?php echo $bed['guardian_phone']; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Occupants List -->
            <h2 style="margin-bottom: 20px;"><i class="fa-solid fa-users"></i> Room Occupants (<?php echo count($students); ?>/6)</h2>
            <?php if(count($students) > 0): ?>
                <?php foreach($students as $student): 
                    $is_critical = $student['has_health_complications'] == 'yes';
                    $is_disability = $student['physical_disability'] == 'yes';
                    $card_class = '';
                    if($is_critical) $card_class = 'critical';
                    elseif($is_disability) $card_class = 'disability';
                ?>
                <div class="student-card <?php echo $card_class; ?>">
                    <div>
                        <strong><i class="fa-solid fa-user"></i> <?php echo htmlspecialchars($student['full_name']); ?></strong><br>
                        <small>Reg: <?php echo $student['reg_number']; ?> | Bed: <?php echo $student['bed_number']; ?> (<?php echo ucfirst($student['bed_type']); ?> bunk)</small>
                    </div>
                    <div>
                        <?php if($is_critical): ?>
                            <span class="badge badge-danger"><i class="fa-solid fa-heartbeat"></i> Critical Health</span>
                        <?php endif; ?>
                        <?php if($is_disability): ?>
                            <span class="badge badge-primary"><i class="fa-solid fa-wheelchair"></i> Disability</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <button class="btn-primary btn-sm" onclick="viewStudent(<?php echo $student['id']; ?>)">
                            <i class="fa-solid fa-eye"></i> View Profile
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="chart-card" style="text-align: center; padding: 40px;">
                    <i class="fa-solid fa-bed fa-3x" style="color: var(--text-muted);"></i>
                    <p style="margin-top: 15px;">No students currently assigned to this room.</p>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
<script>
function viewStudent(id) {
    window.location.href = 'view_student.php?id=' + id;
}
</script>
</body>
</html>