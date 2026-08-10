<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Handle bulk actions
if(isset($_POST['bulk_action'])) {
    $action = $_POST['bulk_action_type'];
    $room_ids = $_POST['room_ids'] ?? [];
    
    if(count($room_ids) > 0) {
        $placeholders = implode(',', array_fill(0, count($room_ids), '?'));
        if($action == 'block') {
            $pdo->prepare("UPDATE rooms SET status = 'blocked' WHERE id IN ($placeholders)")->execute($room_ids);
            $_SESSION['message'] = count($room_ids) . ' room(s) blocked.';
        } elseif($action == 'unblock') {
            $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id IN ($placeholders)")->execute($room_ids);
            $_SESSION['message'] = count($room_ids) . ' room(s) unblocked.';
        } elseif($action == 'maintenance') {
            $pdo->prepare("UPDATE rooms SET status = 'maintenance' WHERE id IN ($placeholders)")->execute($room_ids);
            $_SESSION['message'] = count($room_ids) . ' room(s) set to maintenance.';
        } elseif($action == 'set_boys') {
            $pdo->prepare("UPDATE rooms SET gender_allowed = 'boys' WHERE id IN ($placeholders)")->execute($room_ids);
            $_SESSION['message'] = count($room_ids) . ' room(s) set to Boys Only.';
        } elseif($action == 'set_girls') {
            $pdo->prepare("UPDATE rooms SET gender_allowed = 'girls' WHERE id IN ($placeholders)")->execute($room_ids);
            $_SESSION['message'] = count($room_ids) . ' room(s) set to Girls Only.';
        } elseif($action == 'set_both') {
            $pdo->prepare("UPDATE rooms SET gender_allowed = 'both' WHERE id IN ($placeholders)")->execute($room_ids);
            $_SESSION['message'] = count($room_ids) . ' room(s) set to Both Genders.';
        }
        header('Location: manage_rooms.php');
        exit();
    }
}

// Handle single room gender update
if(isset($_POST['set_gender'])) {
    $room_id = $_POST['room_id'];
    $gender = $_POST['gender_allowed'];
    $pdo->prepare("UPDATE rooms SET gender_allowed = ? WHERE id = ?")->execute([$gender, $room_id]);
    header('Location: manage_rooms.php');
    exit();
}

// Handle single room status toggle
if(isset($_GET['toggle_room'])) {
    $room_id = $_GET['id'];
    $new_status = $_GET['toggle_room'];
    $pdo->prepare("UPDATE rooms SET status = ? WHERE id = ?")->execute([$new_status, $room_id]);
    header('Location: manage_rooms.php');
    exit();
}

$floors = ['Ground', 'First', 'Second', 'Top'];
$rooms_by_floor = [];
foreach($floors as $floor) {
    $stmt = $pdo->prepare("
        SELECT r.*, 
               (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'occupied') as occupied_beds,
               (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'booked_pending') as pending_beds,
               (SELECT COUNT(*) FROM beds WHERE room_id = r.id AND status = 'available') as available_beds
        FROM rooms r
        WHERE r.floor = ? AND r.is_store = 0
        ORDER BY CAST(r.room_number AS UNSIGNED)
    ");
    $stmt->execute([$floor]);
    $rooms_by_floor[$floor] = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Rooms - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .bulk-bar { background: var(--bg-white); border-radius: 16px; padding: 20px; margin-bottom: 25px; display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
        .bulk-bar select { padding: 10px 15px; border-radius: 12px; border: 1px solid var(--border-color); background: var(--bg-page); }
        .bulk-bar button { padding: 10px 25px; }
        .select-all { margin-right: 10px; }
        .room-select-checkbox { margin-right: 10px; transform: scale(1.2); cursor: pointer; }
        .room-card { position: relative; }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="sidebar-logo"><div class="logo-icon">H</div><div class="logo-text">HostelMS<sup>™</sup></div></div>
        <div class="sidebar-label">MENU</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
            <a href="manage_rooms.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-building"></i></span><span>Manage Rooms</span></a>
            <a href="manage_students.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-users"></i></span><span>Manage Students</span></a>
            <a href="analytics.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
        </nav>
        <div class="sidebar-label">GENERAL</div>
        <nav class="sidebar-nav"><a href="../logout.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a></nav>
        <div class="sidebar-spacer"></div>
    </aside>

    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header"><div class="page-header-left"><h1>Manage Rooms</h1><p>View, edit, and manage all rooms with bulk actions</p></div></div>
            
            <?php if(isset($_SESSION['message'])): ?>
                <div class="alert alert-success"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
            <?php endif; ?>
            
            <!-- Bulk Actions Bar -->
            <form method="POST" id="bulkForm" class="bulk-bar">
                <input type="checkbox" id="selectAll" class="select-all"> <label for="selectAll">Select All</label>
                <select name="bulk_action_type" required>
                    <option value="">-- Bulk Actions --</option>
                    <option value="block">🚫 Block Selected Rooms</option>
                    <option value="unblock">✅ Unblock Selected Rooms</option>
                    <option value="maintenance">🔧 Set Maintenance</option>
                    <option disabled>──────────</option>
                    <option value="set_boys">🔵 Set as Boys Only</option>
                    <option value="set_girls">🟠 Set as Girls Only</option>
                    <option value="set_both">🟢 Set as Both Genders</option>
                </select>
                <button type="submit" name="bulk_action" class="btn-primary">Apply to Selected</button>
            </form>

            <?php foreach($floors as $floor): if(count($rooms_by_floor[$floor]) > 0): ?>
            <h2 class="floor-title"><?php echo $floor; ?> Floor</h2>
            <div class="stat-cards">
                <?php foreach($rooms_by_floor[$floor] as $room): 
                    $status_class = $room['status'] == 'available' ? 'status-available' : 'status-blocked';
                    $gender_class = 'gender-' . $room['gender_allowed'];
                    $total_beds = 6;
                    $occupied = $room['occupied_beds'];
                    $available = $room['available_beds'];
                    $pending = $room['pending_beds'];
                ?>
                <div class="room-card" style="background: var(--bg-white); border-radius: 20px; padding: 20px; box-shadow: var(--shadow-card);">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                        <input type="checkbox" name="room_ids[]" form="bulkForm" value="<?php echo $room['id']; ?>" class="room-select-checkbox">
                        <span class="room-number" style="font-size: 22px; font-weight: 700;">Room <?php echo $room['room_number']; ?></span>
                        <span class="status-badge <?php echo $status_class; ?>"><?php echo ucfirst($room['status']); ?></span>
                        <span class="gender-badge <?php echo $gender_class; ?>"><?php echo ucfirst($room['gender_allowed']); ?></span>
                    </div>
                    <div><strong>Beds:</strong> <?php echo $occupied; ?>/<?php echo $total_beds; ?> occupied | <?php echo $pending; ?> pending | <?php echo $available; ?> available</div>
                    <div class="progress-bar" style="margin: 10px 0;"><div class="progress-fill <?php echo $occupied == $total_beds ? 'danger' : 'primary'; ?>" style="width: <?php echo ($occupied / $total_beds) * 100; ?>%"></div></div>
                    <div class="beds-grid" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 10px;">
                        <?php
                        $beds = $pdo->prepare("SELECT * FROM beds WHERE room_id = ? ORDER BY bed_number");
                        $beds->execute([$room['id']]);
                        while($bed = $beds->fetch()):
                            $bed_class = $bed['status'] == 'available' ? '#00b894' : ($bed['status'] == 'booked_pending' ? '#fdcb6e' : '#e94560');
                        ?>
                        <div style="background: <?php echo $bed_class; ?>; padding: 8px; border-radius: 10px; text-align: center; color: white; font-size: 12px;">
                            <i class="fa-solid fa-bed"></i> <?php echo $bed['bed_number']; ?><br><small><?php echo $bed['status'] == 'available' ? 'Free' : ($bed['status'] == 'booked_pending' ? 'Booked' : 'Occupied'); ?></small>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    <div style="margin-top: 15px; display: flex; gap: 10px; flex-wrap: wrap;">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">
                            <select name="gender_allowed" onchange="this.form.submit()" class="btn-outline" style="padding: 5px 12px; font-size: 12px;">
                                <option value="both" <?php echo $room['gender_allowed']=='both'?'selected':''; ?>>🟢 Both</option>
                                <option value="boys" <?php echo $room['gender_allowed']=='boys'?'selected':''; ?>>🔵 Boys</option>
                                <option value="girls" <?php echo $room['gender_allowed']=='girls'?'selected':''; ?>>🟠 Girls</option>
                            </select>
                        </form>
                        <?php if($room['status'] == 'available'): ?>
                            <a href="?toggle_room=blocked&id=<?php echo $room['id']; ?>" class="btn-outline" style="background:#e94560; color:white;">Block</a>
                        <?php else: ?>
                            <a href="?toggle_room=available&id=<?php echo $room['id']; ?>" class="btn-primary">Unblock</a>
                        <?php endif; ?>
                        <a href="room_details.php?id=<?php echo $room['id']; ?>" class="btn-outline"><i class="fa-solid fa-eye"></i> Details</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; endforeach; ?>
        </main>
    </div>
</div>

<script>
document.getElementById('selectAll').addEventListener('change', function() {
    document.querySelectorAll('.room-select-checkbox').forEach(cb => cb.checked = this.checked);
});
</script>
<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>