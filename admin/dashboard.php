<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Get statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$total_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE is_store = 0")->fetchColumn();
$occupied_beds = $pdo->query("SELECT COUNT(*) FROM beds WHERE status = 'occupied'")->fetchColumn();
$pending_payments = $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();
$pending_bookings = $pdo->query("SELECT COUNT(*) FROM beds WHERE status = 'booked_pending'")->fetchColumn();
$blocked_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'blocked'")->fetchColumn();

// Get recent students
$recent_students = $pdo->query("
    SELECT s.id, s.full_name, s.reg_number, s.created_at
    FROM students s
    ORDER BY s.id DESC LIMIT 5
")->fetchAll();

// Get pending payments list
$pending_payments_list = $pdo->query("
    SELECT p.*, s.full_name, s.reg_number
    FROM payments p
    JOIN students s ON p.student_id = s.id
    WHERE p.status = 'pending'
    ORDER BY p.id DESC LIMIT 5
")->fetchAll();

// Get pending bookings list
$pending_bookings_list = $pdo->query("
    SELECT b.*, s.full_name, s.reg_number, r.room_number
    FROM beds b
    JOIN students s ON b.booked_by = s.id
    JOIN rooms r ON b.room_id = r.id
    WHERE b.status = 'booked_pending'
    ORDER BY b.id DESC LIMIT 5
")->fetchAll();

// Get available rooms count
$available_rooms = $pdo->query("
    SELECT COUNT(DISTINCT r.id) 
    FROM rooms r
    WHERE r.status = 'available' 
    AND r.is_store = 0
    AND EXISTS (SELECT 1 FROM beds WHERE room_id = r.id AND status = 'available')
")->fetchColumn();

// Get boys/girls rooms count
$boys_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE gender_allowed = 'boys' AND is_store = 0")->fetchColumn();
$girls_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE gender_allowed = 'girls' AND is_store = 0")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .stat-card { cursor: pointer; transition: all 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); cursor: pointer; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: var(--bg-white); border-radius: 20px; width: 90%; max-width: 800px; max-height: 80vh; overflow-y: auto; padding: 20px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding-bottom: 15px; border-bottom: 1px solid var(--border-color); }
        .close-modal { cursor: pointer; font-size: 28px; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { padding: 12px; text-align: left; border-bottom: 1px solid var(--border-color); }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-success { background: #00b894; color: white; }
        .badge-warning { background: #fdcb6e; color: #333; }
        .badge-danger { background: #e94560; color: white; }
        .badge-info { background: #0984e3; color: white; }
        .search-section { margin-bottom: 25px; }
        .search-input-wrapper { display: flex; gap: 15px; align-items: center; background: var(--bg-white); border-radius: 60px; padding: 5px 20px; box-shadow: var(--shadow-card); }
        .search-input-wrapper i { font-size: 18px; color: var(--text-muted); }
        .search-input-wrapper input { flex: 1; padding: 14px 0; border: none; background: transparent; font-size: 15px; color: var(--text-primary); outline: none; }
        .search-input-wrapper input::placeholder { color: var(--text-muted); }
        .search-shortcut { background: var(--bg-page); padding: 5px 12px; border-radius: 30px; font-size: 12px; color: var(--text-muted); }
        .search-results { margin-top: 20px; }
        .search-result-card { background: var(--bg-white); border-radius: 16px; padding: 15px; margin-bottom: 12px; cursor: pointer; transition: all 0.2s; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .search-result-card:hover { transform: translateX(5px); background: var(--purple-pale); }
        .result-info h4 { font-size: 16px; margin-bottom: 5px; }
        .result-info p { font-size: 13px; color: var(--text-muted); margin: 2px 0; }
        .result-badges { display: flex; gap: 8px; flex-wrap: wrap; }
        .no-results { text-align: center; padding: 40px; background: var(--bg-white); border-radius: 20px; }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: rgba(0,184,148,0.1); color: #00b894; border: 1px solid #00b894; }
        .alert-danger { background: rgba(233,69,96,0.1); color: #e94560; border: 1px solid #e94560; }
    </style>
</head>
<body>

<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="sidebar-logo"><div class="logo-icon">H</div><div class="logo-text">HostelMS<sup>™</sup></div></div>
        <div class="sidebar-label">MENU</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item active"><span class="nav-icon"><i class="fa-solid fa-table-cells-large"></i></span><span>Dashboard</span></a>
            <a href="manage_rooms.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-building"></i></span><span>Manage Rooms</span></a>
            <a href="manage_students.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-users"></i></span><span>Manage Students</span></a>
            <a href="analytics.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span><span>Analytics</span></a>
            <a href="settings.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-gear"></i></span><span>Settings</span></a>
            <a href="help.php" class="nav-item"><span class="nav-icon"><i class="fa-regular fa-circle-question"></i></span><span>Help</span></a>
        </nav>
        <div class="sidebar-label">GENERAL</div>
        <nav class="sidebar-nav">
            <a href="../logout.php" class="nav-item"><span class="nav-icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-search">
                <span class="search-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                <input type="text" id="globalSearch" placeholder="Search students by name, reg number, national ID..." />
                <span class="search-shortcut">⌘ K</span>
            </div>
            <div class="topbar-spacer"></div>
            <div class="topbar-actions">
                <button class="theme-toggle" onclick="toggleTheme()"><i id="theme-icon" class="fas fa-moon"></i><span id="theme-text">Light Mode</span></button>
                <div class="topbar-icon-btn"><i class="fa-regular fa-envelope"></i></div>
                <div class="topbar-icon-btn"><i class="fa-regular fa-bell"></i><span class="badge-dot"></span></div>
                <div class="topbar-user"><div class="user-avatar">A</div><div class="user-info"><div class="user-name">Admin</div><div class="user-email">admin@hostel.com</div></div></div>
            </div>
        </header>

        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Dashboard</h1><p>Manage hostel operations, rooms, and students.</p></div>
                <div class="page-header-actions"><button class="btn-primary" onclick="location.href='add_student.php'"><i class="fa-solid fa-plus"></i> Add Student</button></div>
            </div>

            <!-- Search Results Section -->
            <div id="searchResults" class="search-results" style="display:none;"></div>

            <!-- Stat Cards -->
            <div class="stat-cards">
                <div class="stat-card total" onclick="showModal('students')"><div class="stat-card-top"><span class="stat-card-label">Total Students</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $total_students; ?></div></div>
                <div class="stat-card running" onclick="showModal('rooms')"><div class="stat-card-top"><span class="stat-card-label">Available Rooms</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $available_rooms; ?></div><div class="stat-card-sub">/ <?php echo $total_rooms; ?> total</div></div>
                <div class="stat-card ended" onclick="showModal('occupied_beds')"><div class="stat-card-top"><span class="stat-card-label">Occupied Beds</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $occupied_beds; ?></div><div class="stat-card-sub">6 beds per room</div></div>
                <div class="stat-card pending" onclick="showModal('pending_payments')"><div class="stat-card-top"><span class="stat-card-label">Pending Payments</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $pending_payments; ?></div></div>
            </div>

            <div class="stat-cards" style="margin-top:-10px;">
                <div class="stat-card pending" onclick="showModal('pending_bookings')"><div class="stat-card-top"><span class="stat-card-label">Pending Bookings</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $pending_bookings; ?></div><div class="stat-card-sub">Awaiting payment</div></div>
                <div class="stat-card ended" onclick="showModal('boys_rooms')"><div class="stat-card-top"><span class="stat-card-label">Boys Rooms</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $boys_rooms; ?></div></div>
                <div class="stat-card running" onclick="showModal('girls_rooms')"><div class="stat-card-top"><span class="stat-card-label">Girls Rooms</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $girls_rooms; ?></div></div>
                <div class="stat-card total" onclick="showModal('blocked_rooms')"><div class="stat-card-top"><span class="stat-card-label">Blocked Rooms</span><span class="stat-card-arrow"><i class="fa-solid fa-arrow-up-right"></i></span></div><div class="stat-card-value"><?php echo $blocked_rooms; ?></div></div>
            </div>

            <!-- Middle Row -->
            <div class="middle-row">
                <div class="analytics-card">
                    <div class="analytics-card-header"><div><h2>Recent <span>Registrations</span></h2></div></div>
                    <table class="data-table"><thead><tr><th>Name</th><th>Reg Number</th><th>Date</th><th>Action</th></tr></thead>
                    <tbody><?php foreach($recent_students as $s): ?>
                        <tr><td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong></td><td><?php echo $s['reg_number']; ?></td><td><?php echo date('M j, Y', strtotime($s['created_at'])); ?></td><td><button class="btn-primary btn-sm" onclick="viewStudent(<?php echo $s['id']; ?>)">View</button></td></tr>
                    <?php endforeach; ?></tbody></table>
                </div>
                <div class="meeting-card"><div class="meeting-card-header"><div class="meeting-icon"><i class="fa-solid fa-bolt"></i></div><div class="meeting-meta"><div class="meeting-tag">Quick Actions</div></div></div>
                <div class="meeting-title">Manage rooms, students, and payments</div>
                <button class="btn-start-meeting" onclick="location.href='manage_rooms.php'">Manage Rooms</button>
                <button class="btn-outline" onclick="location.href='manage_students.php'" style="margin-top:10px;">Manage Students</button></div>
            </div>

            <!-- Bottom Row -->
            <div class="bottom-row">
                <div class="team-card"><div class="team-card-header"><h2>Pending Payments</h2><button class="btn-add-member" onclick="location.href='payments.php'">View All</button></div>
                <div class="member-grid"><?php foreach($pending_payments_list as $p): ?>
                    <div class="member-card"><div class="member-info"><div class="member-avatar"><?php echo strtoupper(substr($p['full_name'],0,1)); ?></div><div><div class="member-name"><?php echo htmlspecialchars($p['full_name']); ?></div><div class="member-task">Amount: <span>TSh <?php echo number_format($p['amount'],0); ?></span></div></div></div><span class="status-badge pending">Pending</span></div>
                <?php endforeach; ?></div></div>
                <div class="time-tracker-card"><div class="tracker-label"><span>Session</span> Tracker</div><div class="tracker-time" id="tracker-display"><?php echo isset($_SESSION['login_time']) ? gmdate("H:i:s", time() - $_SESSION['login_time']) : '00:00:00'; ?></div>
                <div class="tracker-wave"><?php for($i=0;$i<12;$i++): ?><div class="wave-bar" style="height:<?php echo rand(30,100); ?>%"></div><?php endfor; ?></div>
                <div class="tracker-controls"><button class="tracker-btn" id="btn-pause"><i class="fa-solid fa-pause"></i></button><button class="tracker-btn stop" id="btn-stop"><i class="fa-solid fa-stop"></i></button></div></div>
            </div>
        </main>
    </div>
</div>

<!-- Modal for displaying lists -->
<div id="dataModal" class="modal"><div class="modal-content"><div class="modal-header"><h2 id="modalTitle">List</h2><span class="close-modal" onclick="closeModal()">&times;</span></div><div class="modal-body" id="modalBody"></div></div></div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
let totalSeconds = <?php echo isset($_SESSION['login_time']) ? time() - $_SESSION['login_time'] : 0; ?>;
let running = true;
const display = document.getElementById('tracker-display');
function formatTime(sec) { let h=Math.floor(sec/3600), m=Math.floor((sec%3600)/60), s=sec%60; return String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(s).padStart(2,'0'); }
function updateTimer() { if(running) { totalSeconds++; display.textContent = formatTime(totalSeconds); } }
setInterval(updateTimer, 1000);
document.getElementById('btn-pause').addEventListener('click', function() { running = !running; this.innerHTML = running ? '<i class="fa-solid fa-pause"></i>' : '<i class="fa-solid fa-play"></i>'; document.querySelectorAll('.wave-bar').forEach(bar => bar.style.animationPlayState = running ? 'running' : 'paused'); });
document.getElementById('btn-stop').addEventListener('click', function() { running = false; totalSeconds = 0; display.textContent = '00:00:00'; document.getElementById('btn-pause').innerHTML = '<i class="fa-solid fa-play"></i>'; });

function showModal(type) {
    let title = '', url = '';
    switch(type) {
        case 'students': title = 'All Students'; url = 'api/get_students.php'; break;
        case 'rooms': title = 'Available Rooms'; url = 'api/get_available_rooms.php'; break;
        case 'occupied_beds': title = 'Occupied Beds'; url = 'api/get_occupied_beds.php'; break;
        case 'pending_payments': title = 'Pending Payments'; url = 'api/get_pending_payments.php'; break;
        case 'pending_bookings': title = 'Pending Bookings (Awaiting Payment)'; url = 'api/get_pending_bookings.php'; break;
        case 'boys_rooms': title = 'Boys Only Rooms'; url = 'api/get_boys_rooms.php'; break;
        case 'girls_rooms': title = 'Girls Only Rooms'; url = 'api/get_girls_rooms.php'; break;
        case 'blocked_rooms': title = 'Blocked Rooms'; url = 'api/get_blocked_rooms.php'; break;
    }
    document.getElementById('modalTitle').innerHTML = title;
    fetch(url).then(r=>r.text()).then(data=>{ document.getElementById('modalBody').innerHTML = data; });
    document.getElementById('dataModal').style.display = 'flex';
}
function closeModal() { document.getElementById('dataModal').style.display = 'none'; }
function viewStudent(id) { window.location.href = 'view_student.php?id=' + id; }

// Real-time search with Enter key to view full profile
let searchTimeout;
const searchInput = document.getElementById('globalSearch');
const searchResults = document.getElementById('searchResults');
let currentSearchResults = [];

searchInput.addEventListener('keyup', function(e) {
    clearTimeout(searchTimeout);
    const query = this.value.trim();
    
    // Handle Enter key - go to first result or search page
    if(e.key === 'Enter' && query.length > 1) {
        if(currentSearchResults.length === 1) {
            viewStudent(currentSearchResults[0].id);
        } else if(currentSearchResults.length > 1) {
            window.location.href = 'manage_students.php?search=' + encodeURIComponent(query);
        }
        return;
    }
    
    if(query.length > 1) {
        searchTimeout = setTimeout(function() {
            fetch('api/search_students.php?q=' + encodeURIComponent(query))
                .then(response => response.json())
                .then(data => {
                    currentSearchResults = data;
                    if(data.length > 0) {
                        let html = '<div class="analytics-card"><div class="card-header"><h3><i class="fa-solid fa-magnifying-glass"></i> Search Results for "' + escapeHtml(query) + '"</h3><a href="manage_students.php?search=' + encodeURIComponent(query) + '">View All Results →</a></div><div class="card-body">';
                        data.slice(0, 5).forEach(student => {
                            let statusBadge = student.is_blocked ? '<span class="badge badge-danger">Blocked</span>' : '<span class="badge badge-success">Active</span>';
                            let healthBadge = student.has_health_complications ? '<span class="badge badge-warning">⚠️ Health</span>' : '';
                            html += `
                                <div class="search-result-card" onclick="viewStudent(${student.id})">
                                    <div class="result-info">
                                        <h4>${escapeHtml(student.full_name)}</h4>
                                        <p><i class="fa-solid fa-id-card"></i> ${student.reg_number} | <i class="fa-solid fa-phone"></i> ${student.phone || 'N/A'}</p>
                                    </div>
                                    <div class="result-badges">${statusBadge} ${healthBadge} <span class="btn-outline" style="padding:5px 15px;">View →</span></div>
                                </div>
                            `;
                        });
                        if(data.length > 5) html += '<p style="text-align:center; margin-top:10px;"><a href="manage_students.php?search=' + encodeURIComponent(query) + '">+ ' + (data.length - 5) + ' more results</a></p>';
                        html += '</div></div>';
                        searchResults.innerHTML = html;
                        searchResults.style.display = 'block';
                    } else {
                        searchResults.innerHTML = `<div class="no-results"><i class="fa-solid fa-user-slash fa-3x"></i><h3>No students found</h3><p>No results for "${escapeHtml(query)}"</p><button class="btn-primary" onclick="location.href='add_student.php'">Add Student</button></div>`;
                        searchResults.style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    searchResults.innerHTML = '<div class="alert alert-danger">Error performing search. Please try again.</div>';
                    searchResults.style.display = 'block';
                });
        }, 300);
    } else {
        searchResults.style.display = 'none';
        currentSearchResults = [];
    }
});
</script>
</body>
</html>