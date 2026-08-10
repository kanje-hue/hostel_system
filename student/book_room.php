<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../login.php');
    exit();
}

$stmt = $pdo->prepare("SELECT s.*, r.room_number as current_room FROM students s LEFT JOIN rooms r ON s.room_id = r.id WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if($student['room_id']) {
    $_SESSION['message'] = 'You already have a room assigned.';
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';
$selected_room = null;
$selected_room_beds = [];

// Handle room selection to show beds
if(isset($_GET['room_id'])) {
    $selected_room_id = (int)$_GET['room_id'];
    $room_stmt = $pdo->prepare("
        SELECT r.*, 
               (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds
        FROM rooms r
        WHERE r.id = ? AND r.status = 'available' 
        AND (r.gender_allowed = 'both' OR r.gender_allowed = ?)
    ");
    $room_stmt->execute([$selected_room_id, $student['gender']]);
    $selected_room = $room_stmt->fetch();
    
    if($selected_room) {
        $beds_stmt = $pdo->prepare("
            SELECT b.* FROM beds b 
            WHERE b.room_id = ? AND b.status = 'available'
            ORDER BY b.bed_number
        ");
        $beds_stmt->execute([$selected_room_id]);
        $selected_room_beds = $beds_stmt->fetchAll();
    }
}

// Handle booking
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bed_id'])) {
    $bed_id = $_POST['bed_id'];
    $room_id = $_POST['room_id'];
    
    // Verify bed is still available
    $check = $pdo->prepare("SELECT status FROM beds WHERE id = ? AND status = 'available'");
    $check->execute([$bed_id]);
    if($check->fetch()) {
        try {
            $pdo->beginTransaction();
            $expiry = date('Y-m-d', strtotime('+7 days'));
            $pdo->prepare("UPDATE beds SET status = 'booked_pending', booked_by = ?, booking_expiry = ? WHERE id = ?")->execute([$_SESSION['user_id'], $expiry, $bed_id]);
            $pdo->prepare("INSERT INTO bookings (student_id, room_id, booking_status, expires_at) VALUES (?, ?, 'pending_payment', ?)")->execute([$student['id'], $room_id, $expiry]);
            $pdo->commit();
            $_SESSION['message'] = 'Room booked! You have 7 days to complete payment.';
            header('Location: dashboard.php');
            exit();
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Booking failed: " . $e->getMessage();
        }
    } else {
        $error = 'This bed is no longer available.';
    }
}

// Get available rooms grouped by floor
$available_rooms = $pdo->prepare("
    SELECT r.*, 
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds,
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'occupied') as occupied_beds
    FROM rooms r
    WHERE r.status = 'available' 
    AND r.is_store = 0
    AND (r.gender_allowed = 'both' OR r.gender_allowed = ?)
    AND (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') > 0
    ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)
");
$available_rooms->execute([$student['gender']]);
$rooms_by_floor = [];
foreach($available_rooms->fetchAll() as $room) {
    $rooms_by_floor[$room['floor']][] = $room;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Book a Room - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .room-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
            cursor: pointer;
            transition: all 0.2s;
            border: 2px solid transparent;
        }
        .room-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
        .room-card.selected { border-color: var(--purple-main); background: rgba(123,63,228,0.05); }
        .beds-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 20px;
        }
        .bed-option {
            background: var(--bg-page);
            border: 2px solid var(--border-color);
            border-radius: 12px;
            padding: 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .bed-option:hover { transform: scale(1.02); border-color: var(--purple-main); }
        .bed-option.selected { background: var(--purple-main); color: white; border-color: var(--purple-main); }
        .bed-option.occupied {
            background: #e94560;
            border-color: #e94560;
            color: white;
            cursor: not-allowed;
            opacity: 0.7;
        }
        .bed-type-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
            margin-top: 5px;
        }
        .bed-type-top { background: #0984e3; color: white; }
        .bed-type-bottom { background: #00b894; color: white; }
        .floor-title {
            font-size: 24px;
            font-weight: 700;
            margin: 30px 0 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--purple-main);
        }
        .booking-summary {
            position: sticky;
            bottom: 20px;
            background: var(--bg-white);
            border-radius: 20px;
            padding: 20px;
            margin-top: 30px;
            box-shadow: var(--shadow-lg);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            border: 1px solid var(--border-color);
        }
        @media (max-width: 768px) {
            .beds-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Book a Room</h1><p>Select a room and bed to book</p></div>
                <div class="page-header-actions"><a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
            </div>

            <?php if($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <?php if($selected_room): ?>
                <!-- Selected Room Details -->
                <div class="chart-card">
                    <div class="chart-title">
                        <span><i class="fa-solid fa-door-open"></i> Room <?php echo $selected_room['room_number']; ?> (<?php echo $selected_room['floor']; ?> Floor)</span>
                        <a href="book_room.php" class="btn-outline btn-sm">← Change Room</a>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px,1fr)); gap: 15px; margin-bottom: 20px;">
                        <div><strong>Gender:</strong> <?php echo ucfirst($selected_room['gender_allowed']); ?></div>
                        <div><strong>Available Beds:</strong> <?php echo $selected_room['available_beds']; ?>/6</div>
                        <div><strong>Occupied Beds:</strong> <?php echo $selected_room['occupied_beds']; ?>/6</div>
                    </div>
                    
                    <div class="beds-grid">
                        <?php foreach($selected_room_beds as $bed): ?>
                            <div class="bed-option <?php echo $bed['status'] == 'occupied' ? 'occupied' : ''; ?>" 
                                 onclick="<?php echo $bed['status'] == 'available' ? "selectBed(this, {$bed['id']})" : ''; ?>"
                                 data-bed-id="<?php echo $bed['id']; ?>">
                                <i class="fa-solid fa-bed fa-2x"></i>
                                <div style="font-weight: 700; margin-top: 8px;"><?php echo $bed['bed_number']; ?></div>
                                <div class="bed-type-badge bed-type-<?php echo $bed['bed_type']; ?>">
                                    <i class="fa-solid fa-arrow-<?php echo $bed['bed_type'] == 'top' ? 'up' : 'down'; ?>"></i> <?php echo ucfirst($bed['bed_type']); ?> Bunk
                                </div>
                                <div style="font-size: 11px; margin-top: 5px;">
                                    <?php
                                    if($bed['status'] == 'available') echo '<span style="color:#00b894;">✓ Available</span>';
                                    elseif($bed['status'] == 'occupied') echo '<span style="color:#e94560;">✗ Occupied</span>';
                                    else echo '<span style="color:#fdcb6e;">⏳ Pending</span>';
                                    ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <form method="POST" id="bookingForm">
                        <input type="hidden" name="room_id" value="<?php echo $selected_room['id']; ?>">
                        <input type="hidden" name="bed_id" id="selectedBedId" required>
                        
                        <div class="booking-summary">
                            <div>
                                <strong>Selected: </strong>
                                <span id="selectedDisplay">No bed selected</span>
                            </div>
                            <button type="submit" class="btn-primary" id="confirmBtn" disabled>
                                <i class="fa-solid fa-check-circle"></i> Confirm Booking
                            </button>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <!-- Room Selection View -->
                <?php foreach($rooms_by_floor as $floor => $rooms): ?>
                    <h2 class="floor-title"><?php echo $floor; ?> Floor</h2>
                    <div class="stat-cards">
                        <?php foreach($rooms as $room): 
                            $availability = $room['available_beds'] . ' bed(s) available';
                            $occupancy_percent = ($room['occupied_beds'] / 6) * 100;
                        ?>
                        <div class="room-card" onclick="location.href='?room_id=<?php echo $room['id']; ?>'">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                                <h3 style="margin: 0;">Room <?php echo $room['room_number']; ?></h3>
                                <span class="badge badge-success"><?php echo $availability; ?></span>
                            </div>
                            <div class="progress-bar" style="margin: 15px 0;">
                                <div class="progress-fill primary" style="width: <?php echo $occupancy_percent; ?>%"></div>
                            </div>
                            <div style="display: flex; justify-content: space-between; font-size: 12px; color: var(--text-muted);">
                                <span><i class="fa-solid fa-venus-mars"></i> <?php echo ucfirst($room['gender_allowed']); ?></span>
                                <span><i class="fa-solid fa-bed"></i> <?php echo $room['occupied_beds']; ?>/6 occupied</span>
                            </div>
                            <button class="btn-primary" style="margin-top: 15px; width: 100%;">Select Room</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                
                <?php if(count($rooms_by_floor) == 0): ?>
                    <div class="chart-card" style="text-align: center; padding: 50px;">
                        <i class="fa-solid fa-bed fa-3x" style="color: var(--text-muted);"></i>
                        <p style="margin-top: 15px;">No rooms available at the moment. Please check back later.</p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
let selectedBedElement = null;
let selectedBedId = null;

function selectBed(element, bedId) {
    if(selectedBedElement) {
        selectedBedElement.classList.remove('selected');
    }
    element.classList.add('selected');
    selectedBedElement = element;
    selectedBedId = bedId;
    
    document.getElementById('selectedBedId').value = bedId;
    document.getElementById('selectedDisplay').innerHTML = element.querySelector('.bed-number')?.innerText + ' (' + element.querySelector('.bed-type-badge')?.innerText + ')';
    document.getElementById('confirmBtn').disabled = false;
}
</script>
</body>
</html>