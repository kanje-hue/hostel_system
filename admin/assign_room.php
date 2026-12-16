<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

$student_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$student = $pdo->prepare("SELECT s.*, r.room_number as current_room FROM students s LEFT JOIN rooms r ON s.room_id = r.id WHERE s.id = ?");
$student->execute([$student_id]);
$student = $student->fetch();

if(!$student) {
    header('Location: manage_students.php');
    exit();
}

$error = '';
$success = '';
$beds = [];

// Get available rooms
$rooms = $pdo->prepare("
    SELECT r.*, 
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds
    FROM rooms r
    WHERE r.status = 'available' 
    AND r.is_store = 0
    AND (r.gender_allowed = 'both' OR r.gender_allowed = ?)
    AND (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') > 0
    ORDER BY r.floor, r.room_number
");
$rooms->execute([$student['gender']]);
$rooms = $rooms->fetchAll();

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $room_id = $_POST['room_id'];
    $bed_id = $_POST['bed_id'];
    
    if(empty($room_id) || empty($bed_id)) {
        $error = 'Please select both a room and a bed.';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Remove from old room if any
            if($student['room_id']) {
                $pdo->prepare("UPDATE beds SET status = 'available', student_id = NULL WHERE student_id = ?")->execute([$student['id']]);
                $pdo->prepare("UPDATE rooms SET occupied = occupied - 1 WHERE id = ?")->execute([$student['room_id']]);
            }
            
            // Assign to new room
            $pdo->prepare("UPDATE students SET room_id = ? WHERE id = ?")->execute([$room_id, $student_id]);
            $pdo->prepare("UPDATE beds SET status = 'occupied', student_id = ? WHERE id = ?")->execute([$student['id'], $bed_id]);
            $pdo->prepare("UPDATE rooms SET occupied = occupied + 1 WHERE id = ?")->execute([$room_id]);
            
            $pdo->commit();
            $success = "Student assigned to room successfully!";
            
            // Refresh student data
            $student = $pdo->prepare("SELECT s.*, r.room_number as current_room FROM students s LEFT JOIN rooms r ON s.room_id = r.id WHERE s.id = ?");
            $student->execute([$student_id]);
            $student = $student->fetch();
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Assignment failed: " . $e->getMessage();
        }
    }
}

// If a room is selected, get its available beds
if(isset($_POST['room_id']) && !empty($_POST['room_id'])) {
    $beds = $pdo->prepare("SELECT * FROM beds WHERE room_id = ? AND status = 'available'");
    $beds->execute([$_POST['room_id']]);
    $beds = $beds->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Assign Room - <?php echo htmlspecialchars($student['full_name']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .form-section { background: var(--bg-white); border-radius: 20px; padding: 25px; margin-bottom: 25px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 600; font-size: 15px; }
        .form-group select, .form-group input { width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 12px; background: var(--bg-page); color: var(--text-primary); font-size: 16px; }
        .alert-success { background: rgba(0,184,148,0.1); border-left: 4px solid #00b894; padding: 15px; border-radius: 12px; color: #00b894; margin-bottom: 20px; }
        .alert-danger { background: rgba(233,69,96,0.1); border-left: 4px solid #e94560; padding: 15px; border-radius: 12px; color: #e94560; margin-bottom: 20px; }
        .btn-primary { background: var(--purple-main); color: white; padding: 12px 30px; border: none; border-radius: 12px; font-size: 16px; cursor: pointer; }
        .btn-outline { background: transparent; color: var(--text-primary); padding: 12px 30px; border: 2px solid var(--border-color); border-radius: 12px; font-size: 16px; cursor: pointer; text-decoration: none; display: inline-block; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Assign Room</h1><p>Assign a room to <?php echo htmlspecialchars($student['full_name']); ?></p></div>
                <div class="page-header-actions"><a href="view_student.php?id=<?php echo $student_id; ?>" class="btn-outline">Back to Profile</a></div>
            </div>

            <?php if($error): ?><div class="alert-danger"><?php echo $error; ?></div><?php endif; ?>
            <?php if($success): ?><div class="alert-success"><?php echo $success; ?></div><?php endif; ?>

            <div class="form-section">
                <h3>Student Information</h3>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px;">
                    <div><strong>Name:</strong> <?php echo htmlspecialchars($student['full_name']); ?></div>
                    <div><strong>Reg Number:</strong> <?php echo $student['reg_number']; ?></div>
                    <div><strong>Gender:</strong> <?php echo ucfirst($student['gender']); ?></div>
                    <div><strong>Current Room:</strong> <?php echo $student['current_room'] ?? 'Not assigned'; ?></div>
                </div>
            </div>

            <div class="form-section">
                <h3>Assign New Room</h3>
                <form method="POST" id="assignForm">
                    <div class="form-group">
                        <label>Select Room</label>
                        <select name="room_id" id="roomSelect" class="form-control" required>
                            <option value="">-- Select Room --</option>
                            <?php foreach($rooms as $room): ?>
                            <option value="<?php echo $room['id']; ?>" data-gender="<?php echo $room['gender_allowed']; ?>">
                                Room <?php echo $room['room_number']; ?> (<?php echo $room['floor']; ?> Floor) - <?php echo $room['available_beds']; ?> beds available
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Select Bed</label>
                        <select name="bed_id" id="bedSelect" class="form-control" required>
                            <option value="">-- Select Room First --</option>
                        </select>
                    </div>

                    <div style="display:flex;gap:15px;margin-top:20px;">
                        <button type="submit" class="btn-primary">Assign Room</button>
                        <a href="view_student.php?id=<?php echo $student_id; ?>" class="btn-outline">Cancel</a>
                    </div>
                </form>
            </div>
        </main>
    </div>
</div>

<script>
document.getElementById('roomSelect').addEventListener('change', function() {
    const roomId = this.value;
    const bedSelect = document.getElementById('bedSelect');
    
    if(roomId) {
        // Show loading
        bedSelect.innerHTML = '<option value="">Loading beds...</option>';
        
        fetch('api/get_beds.php?room_id=' + roomId)
            .then(response => response.json())
            .then(data => {
                bedSelect.innerHTML = '<option value="">-- Select Bed --</option>';
                if(data.length > 0) {
                    data.forEach(bed => {
                        bedSelect.innerHTML += `<option value="${bed.id}">${bed.bed_number} (${bed.bed_type} bunk) - Available</option>`;
                    });
                } else {
                    bedSelect.innerHTML = '<option value="">No beds available in this room</option>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                bedSelect.innerHTML = '<option value="">Error loading beds</option>';
            });
    } else {
        bedSelect.innerHTML = '<option value="">-- Select Room First --</option>';
    }
});
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
