<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

// ============================================
// Get student details
// ============================================
$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.email, u.verification_status
    FROM students s 
    JOIN users u ON s.user_id = u.id 
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if(!$student) {
    header('Location: ../login.php');
    exit();
}

// ============================================
// GUARD 1: Must be verified
// ============================================
if ($student['verification_status'] !== 'ACTIVE') {
    $_SESSION['message'] = 'Please complete verification before booking a room.';
    $_SESSION['message_type'] = 'warning';
    header('Location: ../verify-student.php');
    exit();
}

// ============================================
// GUARD 2: Must have completed profile
// ============================================
if ($student['profile_completed'] != 1) {
    $_SESSION['message'] = 'Please complete your profile before booking a room.';
    $_SESSION['message_type'] = 'warning';
    header('Location: complete_profile.php');
    exit();
}

// ============================================
// GUARD 3: Must have agreed to rules
// ============================================
if ($student['agreed_to_rules'] != 1) {
    $_SESSION['message'] = 'Please review and accept the hostel rules before booking a room.';
    $_SESSION['message_type'] = 'warning';
    header('Location: ../rules_agreement.php');
    exit();
}

// ============================================
// GUARD 4: Already has a room → send to dashboard
// ============================================
if(!empty($student['room_id'])) {
    $_SESSION['message'] = 'You already have a room assigned.';
    $_SESSION['message_type'] = 'info';
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';

// ============================================
// HANDLE BOOKING SUBMISSION
// ============================================
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bed_id'], $_POST['room_id'])) {
    $bed_id = (int)$_POST['bed_id'];
    $room_id = (int)$_POST['room_id'];

    try {
        $pdo->beginTransaction();

        // Lock the bed row for update to prevent race conditions
        $check = $pdo->prepare("
            SELECT id FROM beds 
            WHERE id = ? AND room_id = ? AND status = 'available' 
            FOR UPDATE
        ");
        $check->execute([$bed_id, $room_id]);
        $bed = $check->fetch();

        if (!$bed) {
            throw new Exception('This bed is no longer available. Please pick another.');
        }

        // Assign bed to student
        $pdo->prepare("UPDATE beds SET status = 'occupied', student_id = ? WHERE id = ?")
            ->execute([$student['id'], $bed_id]);

        // Assign room to student
        $pdo->prepare("UPDATE students SET room_id = ? WHERE id = ?")
            ->execute([$room_id, $student['id']]);

        // Increment room occupied counter
        $pdo->prepare("UPDATE rooms SET occupied = occupied + 1 WHERE id = ?")
            ->execute([$room_id]);

        $pdo->commit();

        // Get room number for message
        $room = $pdo->prepare("SELECT room_number FROM rooms WHERE id = ?");
        $room->execute([$room_id]);
        $room_number = $room->fetchColumn();

        $_SESSION['message'] = 'Room booked successfully! You are now assigned to Room ' . $room_number;
        $_SESSION['message_type'] = 'success';
        header('Location: dashboard.php');
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// ============================================
// GET SELECTED ROOM (if any)
// ============================================
$selected_room = null;
$selected_room_beds = [];
$selected_room_occupants = [];

$is_disabled = ($student['physical_disability'] ?? 'no') === 'yes';
$floor_filter = $is_disabled ? "AND r.floor = 'Ground'" : "";

if (isset($_GET['room_id'])) {
    $selected_room_id = (int)$_GET['room_id'];

    $room_stmt = $pdo->prepare("
        SELECT r.*,
               (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds,
               (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'occupied') as occupied_beds
        FROM rooms r
        WHERE r.id = ? 
          AND r.status = 'available' 
          AND (r.gender_allowed = 'both' OR r.gender_allowed = ?)
          $floor_filter
    ");
    $room_stmt->execute([$selected_room_id, $student['gender']]);
    $selected_room = $room_stmt->fetch();

    if ($selected_room) {
        // Get all beds in this room
        $beds_stmt = $pdo->prepare("
            SELECT b.*, 
                   s.full_name as occupant_name,
                   s.reg_number as occupant_reg
            FROM beds b
            LEFT JOIN students s ON b.student_id = s.id
            WHERE b.room_id = ?
            ORDER BY b.bed_number
        ");
        $beds_stmt->execute([$selected_room_id]);
        $selected_room_beds = $beds_stmt->fetchAll();

        // Get current occupants (roommates)
        $occ_stmt = $pdo->prepare("
            SELECT s.full_name, s.reg_number, s.phone, s.course,
                   b.bed_number
            FROM students s
            JOIN beds b ON b.student_id = s.id
            WHERE s.room_id = ? AND b.status = 'occupied'
            ORDER BY b.bed_number
        ");
        $occ_stmt->execute([$selected_room_id]);
        $selected_room_occupants = $occ_stmt->fetchAll();
    }
}

// ============================================
// GET ALL AVAILABLE ROOMS
// ============================================
$rooms_stmt = $pdo->prepare("
    SELECT r.*,
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds,
           (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'occupied') as occupied_beds,
           (SELECT COUNT(*) FROM students WHERE room_id = r.id) as student_count
    FROM rooms r
    WHERE r.status = 'available'
      AND r.is_store = 0
      AND (r.gender_allowed = 'both' OR r.gender_allowed = ?)
      AND (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') > 0
      $floor_filter
    ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)
");
$rooms_stmt->execute([$student['gender']]);

$rooms_by_floor = [];
foreach ($rooms_stmt->fetchAll() as $room) {
    $rooms_by_floor[$room['floor']][] = $room;
}

$profile_photo = $student['profile_photo'] ?? 'default.png';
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
        /* ROOM LIST */
        .room-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .room-card {
            background: var(--bg-white);
            border-radius: 18px;
            padding: 22px;
            cursor: pointer;
            transition: all 0.25s ease;
            border: 2px solid var(--border-color);
            box-shadow: var(--shadow-card);
            position: relative;
            overflow: hidden;
        }
        .room-card:hover {
            transform: translateY(-4px);
            border-color: var(--purple-main);
            box-shadow: 0 12px 32px rgba(108,92,231,0.18);
        }
        .room-card .room-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }
        .room-card .room-number {
            font-size: 22px;
            font-weight: 800;
            color: var(--text-primary);
        }
        .room-card .floor-tag {
            font-size: 11px;
            font-weight: 700;
            padding: 3px 12px;
            border-radius: 20px;
            background: rgba(108,92,231,0.12);
            color: var(--purple-main);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .room-card .room-badges {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .room-card .badge {
            font-size: 12px;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 20px;
        }
        .badge-success { background: rgba(0,184,148,0.15); color: #00b894; }
        .badge-info { background: rgba(9,132,227,0.15); color: #0984e3; }
        .badge-warning { background: rgba(253,203,110,0.2); color: #b78a00; }
        .room-card .progress-track {
            height: 6px;
            background: var(--bg-page);
            border-radius: 10px;
            overflow: hidden;
            margin-bottom: 8px;
        }
        .room-card .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea, #764ba2);
            border-radius: 10px;
            transition: width 0.3s ease;
        }
        .room-card .occupancy-text {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 16px;
        }
        .room-card .select-btn {
            width: 100%;
            padding: 11px;
            background: var(--grad-dark);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            font-family: inherit;
        }
        .room-card .select-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(108,92,231,0.3);
        }

        .floor-title {
            font-size: 22px;
            font-weight: 800;
            margin: 30px 0 20px;
            padding-bottom: 12px;
            border-bottom: 3px solid var(--purple-main);
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .floor-title .floor-icon {
            color: var(--purple-main);
        }

        /* ROOM DETAIL - BEDS */
        .room-detail-card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 28px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-card);
        }
        .room-detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            padding-bottom: 18px;
            border-bottom: 2px solid var(--purple-main);
            margin-bottom: 22px;
        }
        .room-detail-header h2 {
            font-size: 24px;
            font-weight: 800;
            color: var(--text-primary);
        }
        .room-detail-header .sub {
            font-size: 14px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        .beds-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .bed-option {
            background: var(--bg-page);
            border: 2px solid var(--border-color);
            border-radius: 14px;
            padding: 18px 14px;
            text-align: center;
            cursor: pointer;
            transition: all 0.25s ease;
            position: relative;
        }
        .bed-option:hover:not(.occupied) {
            transform: translateY(-3px);
            border-color: var(--purple-main);
            box-shadow: 0 8px 24px rgba(108,92,231,0.15);
        }
        .bed-option.selected {
            background: linear-gradient(135deg, #6c5ce7, #a8a4ff);
            color: white;
            border-color: var(--purple-main);
            transform: translateY(-3px);
            box-shadow: 0 10px 28px rgba(108,92,231,0.3);
        }
        .bed-option.occupied {
            background: rgba(233,69,96,0.08);
            border-color: rgba(233,69,96,0.25);
            cursor: not-allowed;
            opacity: 0.85;
        }
        .bed-option .bed-icon {
            font-size: 28px;
            margin-bottom: 8px;
            display: block;
        }
        .bed-option .bed-number-label {
            font-weight: 800;
            font-size: 16px;
            color: var(--text-primary);
        }
        .bed-option.selected .bed-number-label { color: white; }
        .bed-option.occupied .bed-number-label { color: #b30000; }
        .bed-option .bed-type-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            margin-top: 8px;
        }
        .bed-type-top { background: #0984e3; color: white; }
        .bed-type-bottom { background: #00b894; color: white; }
        .bed-option .occupant-name {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px dashed var(--border-color);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .bed-option.selected .occupant-name { color: rgba(255,255,255,0.8); }
        .bed-option.occupied .occupant-name { color: #b30000; }

        /* BOOKING SUMMARY BAR */
        .booking-summary {
            position: sticky;
            bottom: 20px;
            background: var(--bg-white);
            border-radius: 16px;
            padding: 20px 26px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            border: 2px solid var(--purple-main);
            z-index: 20;
        }
        .booking-summary .selected-info {
            font-size: 15px;
            color: var(--text-secondary);
        }
        .booking-summary .selected-info strong { color: var(--text-primary); }
        .booking-summary .selected-info .value { color: var(--purple-main); font-weight: 700; }
        .confirm-btn {
            padding: 14px 34px;
            background: var(--grad-dark);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .confirm-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(108,92,231,0.3);
        }
        .confirm-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            background: #999;
        }

        /* OCCUPANTS LIST */
        .occupants-list {
            background: rgba(108,92,231,0.05);
            border-radius: 14px;
            padding: 18px 22px;
            border-left: 4px solid var(--purple-main);
            margin-bottom: 25px;
        }
        .occupants-list h4 {
            font-size: 15px;
            font-weight: 700;
            color: var(--purple-main);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .occupant-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            flex-wrap: wrap;
            gap: 8px;
        }
        .occupant-row:last-child { border-bottom: none; }
        .occupant-row .occ-info strong { font-size: 14px; color: var(--text-primary); }
        .occupant-row .occ-info small { font-size: 12px; color: var(--text-muted); }
        .occupant-row .occ-bed {
            font-size: 12px;
            font-weight: 700;
            padding: 3px 12px;
            border-radius: 20px;
            background: var(--purple-main);
            color: white;
        }

        .empty-state {
            text-align: center;
            padding: 60px 30px;
            background: var(--bg-white);
            border-radius: 20px;
            box-shadow: var(--shadow-card);
        }
        .empty-state i {
            font-size: 60px;
            color: var(--purple-main);
            opacity: 0.4;
            margin-bottom: 15px;
            display: block;
        }
        .empty-state h3 { font-size: 20px; color: var(--text-primary); margin-bottom: 8px; }
        .empty-state p { color: var(--text-muted); font-size: 14px; }

        .alert-error {
            background: rgba(233,69,96,0.1);
            border-left: 4px solid #e94560;
            color: #e94560;
            padding: 16px 22px;
            border-radius: 12px;
            margin-bottom: 22px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        @media (max-width: 768px) {
            .room-grid { grid-template-columns: 1fr; }
            .beds-grid { grid-template-columns: repeat(2, 1fr); }
            .booking-summary { flex-direction: column; text-align: center; }
        }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'book_room.php'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
        <header class="topbar">
            <div class="topbar-search"><span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span><input type="text" placeholder="Search..."><span class="search-shortcut">⌘ K</span></div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-user">
                    <div class="user-avatar"><img src="../uploads/profiles/<?php echo $profile_photo; ?>" alt="Profile" style="width:100%; height:100%; object-fit:cover; border-radius:50%;" onerror="this.src='../assets/images/default.png'"></div>
                    <div class="user-info"><div class="user-name"><?php echo htmlspecialchars($student['full_name']); ?></div><div class="user-email"><?php echo $student['reg_number']; ?></div></div>
                </div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Book a Room</h1>
                    <p><?php echo $selected_room ? 'Select a bed in Room ' . htmlspecialchars($selected_room['room_number']) : 'Choose a room to see available beds and occupants'; ?></p>
                </div>
                <div class="page-header-actions">
                    <?php if ($selected_room): ?>
                        <a href="book_room.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Change Room</a>
                    <?php endif; ?>
                    <a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-home"></i> Dashboard</a>
                </div>
            </div>

            <?php if ($is_disabled): ?>
            <div style="background: rgba(108,92,231,0.1); border-left: 4px solid #6c5ce7; padding: 15px 20px; border-radius: 12px; margin-bottom: 22px;">
                <i class="fa-solid fa-wheelchair" style="color: #6c5ce7;"></i>
                <strong>Accessibility Notice:</strong> Only Ground Floor rooms are shown for your safety.
            </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert-error"><i class="fa-solid fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <!-- ══════════════════════════════════════════════ -->
            <!-- VIEW 1: ROOM DETAIL (with beds + occupants)   -->
            <!-- ══════════════════════════════════════════════ -->
            <?php if ($selected_room): ?>
                <div class="room-detail-card">
                    <div class="room-detail-header">
                        <div>
                            <h2><i class="fa-solid fa-door-open" style="color: var(--purple-main);"></i> Room <?php echo htmlspecialchars($selected_room['room_number']); ?></h2>
                            <div class="sub">
                                <i class="fa-solid fa-layer-group"></i> <?php echo htmlspecialchars($selected_room['floor']); ?> Floor
                                &nbsp;|&nbsp; <i class="fa-solid fa-venus-mars"></i> <?php echo ucfirst($selected_room['gender_allowed']); ?>
                                &nbsp;|&nbsp; <i class="fa-solid fa-bed"></i> <?php echo $selected_room['occupied_beds']; ?>/<?php echo $selected_room['capacity']; ?> occupied
                            </div>
                        </div>
                    </div>

                    <?php if (count($selected_room_occupants) > 0): ?>
                    <div class="occupants-list">
                        <h4><i class="fa-solid fa-users"></i> Current Roommates (<?php echo count($selected_room_occupants); ?>)</h4>
                        <?php foreach ($selected_room_occupants as $occ): ?>
                            <div class="occupant-row">
                                <div class="occ-info">
                                    <strong><?php echo htmlspecialchars($occ['full_name']); ?></strong><br>
                                    <small>Reg: <?php echo htmlspecialchars($occ['reg_number']); ?><?php echo $occ['course'] ? ' | ' . htmlspecialchars($occ['course']) : ''; ?></small>
                                </div>
                                <span class="occ-bed"><?php echo htmlspecialchars($occ['bed_number']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                        <div style="background: rgba(0,184,148,0.08); border-left: 4px solid #00b894; padding: 14px 20px; border-radius: 12px; margin-bottom: 22px; font-size: 14px; color: #00a381;">
                            <i class="fa-solid fa-star"></i>
                            <strong>This room is empty!</strong> You'll be the first occupant if you book here.
                        </div>
                    <?php endif; ?>

                    <h3 style="font-size: 17px; font-weight: 700; margin-bottom: 15px; color: var(--text-primary);">
                        <i class="fa-solid fa-bed"></i> Select a Bed
                    </h3>
                    <div class="beds-grid" id="bedsGrid">
                        <?php foreach ($selected_room_beds as $bed):
                            $is_available = $bed['status'] === 'available';
                            $class = $is_available ? '' : 'occupied';
                        ?>
                            <div class="bed-option <?php echo $class; ?>"
                                 data-bed-id="<?php echo (int)$bed['id']; ?>"
                                 data-bed-number="<?php echo htmlspecialchars($bed['bed_number']); ?>"
                                 <?php if ($is_available): ?>onclick="selectBed(this)"<?php endif; ?>>
                                <i class="fa-solid fa-bed bed-icon"></i>
                                <div class="bed-number-label"><?php echo htmlspecialchars($bed['bed_number']); ?></div>
                                <div class="bed-type-badge bed-type-<?php echo $bed['bed_type']; ?>">
                                    <?php echo ucfirst($bed['bed_type']); ?> Bunk
                                </div>
                                <?php if (!$is_available && $bed['occupant_name']): ?>
                                    <div class="occupant-name">
                                        <i class="fa-solid fa-user"></i> <?php echo htmlspecialchars($bed['occupant_name']); ?>
                                    </div>
                                <?php elseif ($is_available): ?>
                                    <div class="occupant-name" style="color: #00b894;">Available</div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <form method="POST" id="bookingForm">
                        <input type="hidden" name="room_id" value="<?php echo (int)$selected_room['id']; ?>">
                        <input type="hidden" name="bed_id" id="selectedBedId">
                        <div class="booking-summary">
                            <div class="selected-info">
                                <strong>Selected Bed:</strong>
                                <span class="value" id="selectedDisplay">None</span>
                            </div>
                            <button type="submit" class="confirm-btn" id="confirmBtn" disabled>
                                <i class="fa-solid fa-check-circle"></i> Confirm Booking
                            </button>
                        </div>
                    </form>
                </div>
            <?php else: ?>

                <!-- ══════════════════════════════════════════════ -->
                <!-- VIEW 2: ROOM LIST                             -->
                <!-- ══════════════════════════════════════════════ -->
                <?php if (count($rooms_by_floor) > 0): ?>
                    <?php foreach ($rooms_by_floor as $floor => $rooms): ?>
                        <h2 class="floor-title">
                            <i class="fa-solid fa-layer-group floor-icon"></i>
                            <?php echo htmlspecialchars($floor); ?> Floor
                            <?php if ($floor === 'Ground'): ?>
                                <span style="font-size: 12px; color: #6c5ce7; background: rgba(108,92,231,0.12); padding: 3px 12px; border-radius: 20px; font-weight: 700;">
                                    ♿ Accessible
                                </span>
                            <?php endif; ?>
                            <span style="font-size: 14px; color: var(--text-muted); font-weight: 500; margin-left: auto;">
                                <?php echo count($rooms); ?> room<?php echo count($rooms) !== 1 ? 's' : ''; ?>
                            </span>
                        </h2>
                        <div class="room-grid">
                            <?php foreach ($rooms as $room):
                                $occupancy_pct = $room['capacity'] > 0 ? ($room['occupied_beds'] / $room['capacity']) * 100 : 0;
                            ?>
                                <div class="room-card" onclick="location.href='?room_id=<?php echo (int)$room['id']; ?>'">
                                    <div class="room-header">
                                        <div class="room-number">Room <?php echo htmlspecialchars($room['room_number']); ?></div>
                                        <span class="floor-tag"><?php echo htmlspecialchars($room['floor']); ?></span>
                                    </div>

                                    <div class="room-badges">
                                        <span class="badge badge-success">
                                            <i class="fa-solid fa-check-circle"></i> <?php echo $room['available_beds']; ?> available
                                        </span>
                                        <?php if ($room['student_count'] > 0): ?>
                                        <span class="badge badge-info">
                                            <i class="fa-solid fa-users"></i> <?php echo $room['student_count']; ?> inside
                                        </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="progress-track">
                                        <div class="progress-fill" style="width: <?php echo $occupancy_pct; ?>%;"></div>
                                    </div>
                                    <div class="occupancy-text">
                                        <?php echo $room['occupied_beds']; ?>/<?php echo $room['capacity']; ?> beds occupied
                                        &nbsp;|&nbsp; <?php echo ucfirst($room['gender_allowed']); ?>
                                    </div>

                                    <button class="select-btn" onclick="event.stopPropagation(); location.href='?room_id=<?php echo (int)$room['id']; ?>'">
                                        <i class="fa-solid fa-arrow-right"></i> View & Select Bed
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-bed"></i>
                        <h3>No Rooms Available</h3>
                        <p>
                            <?php if ($is_disabled): ?>
                                No accessible rooms are currently available. Please contact administration.
                            <?php else: ?>
                                All rooms are currently full. Please check back later or contact administration.
                            <?php endif; ?>
                        </p>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        </main>
    </div>
</div>

<script>
let currentSelection = null;

function selectBed(element) {
    // Deselect previous
    if (currentSelection) currentSelection.classList.remove('selected');

    // Select new
    element.classList.add('selected');
    currentSelection = element;

    const bedId = element.dataset.bedId;
    const bedNumber = element.dataset.bedNumber;

    document.getElementById('selectedBedId').value = bedId;
    document.getElementById('selectedDisplay').textContent = bedNumber;
    document.getElementById('confirmBtn').disabled = false;
}
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
    <script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
