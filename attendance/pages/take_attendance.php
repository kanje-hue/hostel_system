<?php

require_once __DIR__ . '/../../config/attendance_boot.php';



$admin = getCurrentAdmin();

// Check for active session
$active_session = null;
if (isset($_SESSION['user_id'])) {
    $result = $conn->query("SELECT active_session_id FROM users WHERE id = {$_SESSION['user_id']}");
    $row = $result->fetch_assoc();
    if ($row['active_session_id']) {
        $sess = $conn->query("SELECT * FROM sessions WHERE id = {$row['active_session_id']} AND is_active = 1");
        if ($sess->num_rows > 0) {
            $active_session = $sess->fetch_assoc();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Attendance - CCM Attendance</title>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Open Sans', sans-serif;
            background: #eef1f6;
            min-height: 100vh;
            color: #16283f;
        }
        .header {
            background: #16283f;
            color: white;
            padding: 16px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .header h1 {
            font-size: 22px;
            font-weight: 700;
        }
        .header h1 i { margin-right: 10px; color: #f5a623; }
        .back-btn {
            background: rgba(255,255,255,0.1);
            padding: 8px 20px;
            border-radius: 8px;
            text-decoration: none;
            color: white;
            transition: 0.3s;
            font-size: 14px;
            font-weight: 500;
        }
        .back-btn:hover { background: #f5a623; }
        .container { max-width: 1200px; margin: 0 auto; padding: 25px; }
        .session-card {
            background: #ffffff;
            border-radius: 14px;
            padding: 24px 28px;
            margin-bottom: 24px;
            box-shadow: 0 10px 24px rgba(22,40,63,0.06);
        }
        .session-title {
            font-size: 15px;
            font-weight: 700;
            color: #94a0b3;
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .session-controls {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        .session-select { flex: 2; min-width: 260px; }
        .session-select label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #16283f;
            margin-bottom: 6px;
        }
        .session-select select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e6ebf2;
            border-radius: 10px;
            font-size: 15px;
            font-family: 'Open Sans', sans-serif;
            background: white;
            transition: 0.3s;
        }
        .session-select select:focus { outline: none; border-color: #f5a623; }
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: 'Open Sans', sans-serif;
        }
        .btn-primary { background: #16283f; color: white; }
        .btn-primary:hover { background: #0f1f30; transform: translateY(-1px); }
        .btn-danger { background: #e05c5c; color: white; }
        .btn-danger:hover { background: #c94545; }
        .active-session-bar {
            margin-top: 14px;
            padding: 12px 18px;
            background: #f0f7e6;
            border-radius: 10px;
            color: #276749;
            font-size: 15px;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .active-session-bar .close-btn {
            background: #e05c5c;
            color: white;
            border: none;
            padding: 8px 18px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
        }
        .active-session-bar .close-btn:hover { background: #c94545; }
        .active-session-bar .info-text {
            font-size: 13px;
            font-weight: 400;
            color: #276749;
            opacity: 0.8;
        }
        .attendance-area {
            background: #ffffff;
            border-radius: 14px;
            padding: 28px;
            box-shadow: 0 10px 24px rgba(22,40,63,0.06);
        }
        .search-section { margin-bottom: 28px; }
        .search-label {
            font-size: 18px;
            font-weight: 700;
            color: #16283f;
            margin-bottom: 14px;
            display: block;
        }
        .search-box { position: relative; }
        .search-box input {
            width: 100%;
            padding: 16px 20px;
            font-size: 20px;
            border: 2px solid #e6ebf2;
            border-radius: 12px;
            font-family: 'Open Sans', sans-serif;
            font-weight: 500;
            transition: 0.3s;
        }
        .search-box input:focus { outline: none; border-color: #f5a623; }
        .suggestions {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 2px solid #e6ebf2;
            border-radius: 12px;
            max-height: 350px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
            margin-top: 6px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        }
        .suggestion-item {
            padding: 14px 20px;
            cursor: pointer;
            border-bottom: 1px solid #e6ebf2;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 17px;
            transition: 0.2s;
        }
        .suggestion-item:hover,
        .suggestion-item.selected {
            background: #f5a623;
            color: white;
        }
        .suggestion-name { font-weight: 600; }
        .suggestion-info { font-size: 14px; opacity: 0.7; }
        .suggestion-status {
            font-size: 13px;
            font-weight: 600;
            padding: 2px 12px;
            border-radius: 16px;
        }
        .suggestion-status.present { background: #f0f7e6; color: #276749; }
        .suggestion-status.late { background: #fef3e2; color: #b7791f; }
        .suggestion-status.absent { background: #fde8e8; color: #c53030; }
        .status-section { margin-bottom: 28px; }
        .status-title {
            font-size: 16px;
            font-weight: 600;
            color: #94a0b3;
            margin-bottom: 14px;
        }
        .status-buttons {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
        }
        .status-btn {
            flex: 1;
            min-width: 140px;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.3s;
            border: 2px solid transparent;
            background: #f7fafc;
            color: #16283f;
        }
        .status-btn.active {
            background: #f5a623;
            color: white;
            transform: scale(1.02);
        }
        .status-btn.present.active { background: #16283f; }
        .status-btn.late.active { background: #f5a623; }
        .status-btn.excused.active { background: #e05c5c; }
        .late-mode-btn {
            min-width: 160px;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.3s;
            background: #f5a623;
            color: white;
            border: 2px solid transparent;
        }
        .late-mode-btn.active { background: #e2900d; transform: scale(1.02); }
        .batch-section {
            background: #f7fafc;
            border-radius: 12px;
            padding: 18px 20px;
            margin-bottom: 24px;
            border: 1px solid #e6ebf2;
        }
        .batch-section h3 {
            font-size: 16px;
            font-weight: 700;
            color: #16283f;
            margin-bottom: 10px;
        }
        .batch-controls {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }
        .batch-controls select {
            padding: 8px 14px;
            border: 2px solid #e6ebf2;
            border-radius: 8px;
            font-size: 14px;
            font-family: 'Open Sans', sans-serif;
            background: white;
            min-width: 150px;
        }
        .batch-controls select:focus { outline: none; border-color: #f5a623; }
        .batch-controls .btn-sm {
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            font-family: 'Open Sans', sans-serif;
            color: white;
        }
        .batch-controls .btn-sm.present { background: #16283f; }
        .batch-controls .btn-sm.present:hover { background: #0f1f30; }
        .batch-controls .btn-sm.late { background: #f5a623; }
        .batch-controls .btn-sm.late:hover { background: #e2900d; }
        .batch-controls .btn-sm.absent { background: #e05c5c; }
        .batch-controls .btn-sm.absent:hover { background: #c94545; }
        .batch-hint { font-size: 13px; color: #94a0b3; }
        .recent-section {
            margin-top: 20px;
            padding: 18px;
            background: #f7fafc;
            border-radius: 12px;
        }
        .recent-title {
            font-size: 15px;
            font-weight: 600;
            color: #94a0b3;
            margin-bottom: 10px;
        }
        .recent-marked {
            font-size: 17px;
            font-weight: 500;
            color: #16283f;
        }
        .recent-marked .already { color: #e05c5c; }
        .recent-marked .success { color: #276749; }
        .no-session {
            text-align: center;
            padding: 60px 30px;
            color: #94a0b3;
        }
        .no-session i {
            font-size: 56px;
            margin-bottom: 18px;
            display: block;
            color: #e6ebf2;
        }
        .no-session p { font-size: 18px; }
        @media (max-width: 768px) {
            .container { padding: 16px; }
            .header { padding: 12px 16px; }
            .header h1 { font-size: 18px; }
            .search-box input { font-size: 18px; padding: 14px 16px; }
            .status-btn { font-size: 16px; padding: 14px; min-width: 100px; }
            .session-card { padding: 18px; }
            .attendance-area { padding: 20px; }
            .batch-controls { flex-direction: column; align-items: stretch; }
            .batch-controls select { width: 100%; }
            .active-session-bar { flex-direction: column; align-items: stretch; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1><i class="fas fa-fingerprint"></i> Take Attendance</h1>
        <a href="index.php?page=attendance_dashboard" class="back-btn"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    </div>
    <div class="container">
        <div class="session-card">
            <div class="session-title"><i class="fas fa-calendar-alt"></i> Select Session</div>
            <div class="session-controls">
                <div class="session-select">
                    <label>Choose Active Session</label>
                    <select id="session_select">
                        <option value="">-- No Active Session --</option>
                        <?php if ($active_session): ?>
                        <option value="<?php echo $active_session['id']; ?>" selected>
                            <?php echo date('F d, Y', strtotime($active_session['session_date'])); ?> at <?php echo date('h:i A', strtotime($active_session['session_time'])); ?> - <?php echo htmlspecialchars($active_session['description']); ?>
                        </option>
                        <?php endif; ?>
                    </select>
                </div>
                <button class="btn btn-primary" onclick="createSession()"><i class="fas fa-plus"></i> Create New Session</button>
            </div>
            <?php if ($active_session): ?>
            <div class="active-session-bar">
                <div>
                    <i class="fas fa-check-circle"></i> Currently active: <?php echo date('F d, Y', strtotime($active_session['session_date'])); ?> at <?php echo date('h:i A', strtotime($active_session['session_time'])); ?>
                    <span class="info-text">- <?php echo htmlspecialchars($active_session['description']); ?></span>
                    <span class="info-text">(Stays active until you end it)</span>
                </div>
                <button class="close-btn" onclick="closeSession(<?php echo $active_session['id']; ?>)">
                    <i class="fas fa-times"></i> End Session
                </button>
            </div>
            <?php endif; ?>
        </div>
        <div id="attendanceArea" class="attendance-area" style="<?php echo $active_session ? 'display:block;' : 'display:none;'; ?>">
            <?php if ($active_session): ?>
            <div class="batch-section">
                <h3><i class="fas fa-users"></i> Batch Attendance</h3>
                <div class="batch-controls">
                    <select id="batch_group_select">
                        <option value="all">All Groups</option>
                        <?php 
                        $groups = $conn->query("SELECT id, name FROM groups ORDER BY name");
                        while($g = $groups->fetch_assoc()): 
                        ?>
                        <option value="<?php echo $g['id']; ?>"><?php echo htmlspecialchars($g['name']); ?></option>
                        <?php endwhile; ?>
                    </select>
                    <select id="batch_class_select">
                        <option value="all">All Classes</option>
                        <?php 
                        $classes = $conn->query("SELECT id, name FROM classes ORDER BY name");
                        while($c = $classes->fetch_assoc()): 
                        ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                        <?php endwhile; ?>
                    </select>
                    <button class="btn-sm present" onclick="batchMark('present')">All Present</button>
                    <button class="btn-sm late" onclick="batchMark('late')">All Late</button>
                    <button class="btn-sm absent" onclick="batchMark('absent')">All Absent</button>
                    <span class="batch-hint">Affects students matching selection</span>
                </div>
            </div>
            <?php endif; ?>
            <div class="search-section">
                <span class="search-label"><i class="fas fa-search"></i> Search Student</span>
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="Type student name (first few letters)..." autocomplete="off">
                    <div id="suggestions" class="suggestions"></div>
                </div>
            </div>
            <div class="status-section">
                <div class="status-title"><i class="fas fa-flag-checkered"></i> Attendance Status</div>
                <div class="status-buttons">
                    <div class="status-btn present active" data-status="present" onclick="setStatus('present')">Present</div>
                    <div class="status-btn late" data-status="late" onclick="setStatus('late')">Late</div>
                    <div class="status-btn excused" data-status="excused" onclick="setStatus('excused')">Excused</div>
                    <div id="lateToggle" class="late-mode-btn" onclick="toggleLateMode()">Late Mode: OFF</div>
                </div>
            </div>
            <div class="recent-section">
                <div class="recent-title"><i class="fas fa-history"></i> Recently Marked</div>
                <div class="recent-marked" id="recentMarked">No attendance recorded yet</div>
            </div>
        </div>
        <div id="noSessionMsg" class="attendance-area" style="text-align:center;<?php echo $active_session ? 'display:none;' : 'display:block;'; ?>">
            <div class="no-session">
                <i class="fas fa-calendar-plus"></i>
                <p>Please select or create a session to start taking attendance</p>
                <button class="btn btn-primary" onclick="createSession()" style="margin-top: 18px;">
                    <i class="fas fa-plus"></i> Create New Session
                </button>
            </div>
        </div>
    </div>
    <script>
        let currentSessionId = <?php echo $active_session ? $active_session['id'] : 'null'; ?>;
        let currentStatus = 'present';
        let lateMode = false;
        let selectedSuggestionIndex = -1;
        let currentSuggestions = [];
        function loadSessions() {
            fetch('api/get_sessions.php')
                .then(response => response.json())
                .then(data => {
                    const select = document.getElementById('session_select');
                    const currentValue = currentSessionId;
                    select.innerHTML = '<option value="">-- Select Session --</option>';
                    data.forEach(session => {
                        const statusIcon = session.is_active ? '🟢' : '🔴';
                        const selected = session.id == currentValue ? 'selected' : '';
                        select.innerHTML += `<option value="${session.id}" ${selected}>${statusIcon} ${session.session_date} ${session.session_time} - ${session.description || 'Session'}</option>`;
                    });
                });
        }
        function createSession() {
            const date = prompt("Enter session date (YYYY-MM-DD):", new Date().toISOString().split('T')[0]);
            const time = prompt("Enter session time (HH:MM):", "09:00");
            const desc = prompt("Session description:", "Morning Class");
            if(date && time) {
                fetch('api/create_session.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({date, time, description: desc})
                }).then(r => r.json()).then(data => {
                    if(data.success) {
                        alert("Session created! It will stay active until you end it.");
                        window.location.href = 'take_attendance.php';
                    } else {
                        alert("Error creating session");
                    }
                }).catch(err => { alert("Error: " + err.message); });
            }
        }
        function closeSession(sessionId) {
            if(confirm('End this session and calculate group performance?')) {
                fetch('api/close_session_and_calculate.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ session_id: sessionId })
                }).then(r => r.json()).then(data => {
                    if(data.success) {
                        let msg = 'Session closed successfully!\n\n';
                        if(data.bonus_groups && data.bonus_groups.length > 0) { msg += 'Bonus (+5) awarded to: ' + data.bonus_groups.join(', ') + '\n'; }
                        if(data.minus_groups && data.minus_groups.length > 0) { msg += 'Minus (-5) awarded to: ' + data.minus_groups.join(', ') + '\n'; }
                        if(data.late_minus_groups && data.late_minus_groups.length > 0) { msg += 'Late Penalty (-3) awarded to: ' + data.late_minus_groups.join(', ') + '\n'; }
                        alert(msg);
                        window.location.href = 'index.php?page=attendance_dashboard';
                    } else { alert('Error: ' + (data.error || 'Unknown error')); }
                }).catch(err => { alert('Error: ' + err.message); });
            }
        }
        function batchMark(status) {
            if(!currentSessionId) { alert("Please select or create a session first!"); return; }
            const groupSelect = document.getElementById('batch_group_select');
            const classSelect = document.getElementById('batch_class_select');
            const groupId = groupSelect ? groupSelect.value : 'all';
            const classId = classSelect ? classSelect.value : 'all';
            let message = 'Mark all students';
            if (groupId !== 'all') { const groupName = groupSelect.options[groupSelect.selectedIndex].text; message += ' in group "' + groupName + '"'; }
            if (classId !== 'all') { const className = classSelect.options[classSelect.selectedIndex].text; message += ' in class "' + className + '"'; }
            message += ' as ' + status.toUpperCase() + '?';
            if(!confirm(message)) return;
            fetch('api/batch_mark.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    type: 'group', id: 0, session_id: currentSessionId,
                    status: status, group_id: groupId, class_id: classId
                })
            }).then(r => r.json()).then(data => {
                if(data.success) { alert('Batch complete! ' + data.marked_count + ' students marked.'); window.location.reload(); }
                else { alert('Error: ' + (data.error || 'Unknown error')); }
            });
        }
        const searchInput = document.getElementById('searchInput');
        const suggestionsDiv = document.getElementById('suggestions');
        if(searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value;
                if(query.length < 2) { suggestionsDiv.style.display = 'none'; return; }
                fetch(`api/search_students_with_status.php?q=${encodeURIComponent(query)}&session_id=${currentSessionId}`)
                    .then(response => response.json())
                    .then(data => {
                        currentSuggestions = data;
                        if(data.length > 0) {
                            suggestionsDiv.style.display = 'block';
                            suggestionsDiv.innerHTML = data.map((s, i) => `
                                <div class="suggestion-item" data-id="${s.id}" data-index="${i}">
                                    <div>
                                        <div class="suggestion-name">${s.first_name} ${s.last_name}</div>
                                        <div class="suggestion-info">${s.group_name} - ${s.class_name}</div>
                                    </div>
                                    ${s.status ? `<span class="suggestion-status ${s.status}">${s.status}</span>` : `<span style="font-size:13px;color:#94a0b3;">Not marked</span>`}
                                </div>
                            `).join('');
                            selectedSuggestionIndex = -1;
                            document.querySelectorAll('.suggestion-item').forEach(item => {
                                item.addEventListener('click', () => { const id = item.dataset.id; markAttendance(id); });
                            });
                        } else { suggestionsDiv.style.display = 'none'; }
                    });
            });
            searchInput.addEventListener('keydown', function(e) {
                const items = document.querySelectorAll('.suggestion-item');
                if(e.key === 'ArrowDown') { e.preventDefault(); selectedSuggestionIndex = Math.min(selectedSuggestionIndex + 1, items.length - 1); updateSelectedSuggestion(items); }
                else if(e.key === 'ArrowUp') { e.preventDefault(); selectedSuggestionIndex = Math.max(selectedSuggestionIndex - 1, -1); updateSelectedSuggestion(items); }
                else if(e.key === 'Enter') { e.preventDefault(); if(selectedSuggestionIndex >= 0 && currentSuggestions[selectedSuggestionIndex]) { markAttendance(currentSuggestions[selectedSuggestionIndex].id); } }
            });
        }
        function updateSelectedSuggestion(items) {
            items.forEach((item, i) => {
                if(i === selectedSuggestionIndex) { item.classList.add('selected'); item.scrollIntoView({block: 'nearest'}); }
                else { item.classList.remove('selected'); }
            });
        }
        function markAttendance(studentId) {
            if(!currentSessionId) { alert("Please select or create a session first!"); return; }
            let status = currentStatus;
            if(lateMode) status = 'late';
            fetch('api/mark_attendance.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ student_id: studentId, session_id: currentSessionId, status: status })
            }).then(response => response.json()).then(data => {
                if(data.success) {
                    const student = currentSuggestions.find(s => s.id == studentId);
                    const recent = document.getElementById('recentMarked');
                    if (data.already_marked) { recent.innerHTML = `<span class="already">${student.first_name} ${student.last_name} already marked as ${data.existing_status.toUpperCase()}</span>`; }
                    else { recent.innerHTML = `<span class="success">${student.first_name} ${student.last_name} marked as ${status.toUpperCase()} at ${new Date().toLocaleTimeString()}</span>`; }
                    searchInput.value = '';
                    suggestionsDiv.style.display = 'none';
                    searchInput.dispatchEvent(new Event('input'));
                }
            });
        }
        function setStatus(status) {
            currentStatus = status;
            document.querySelectorAll('.status-btn').forEach(el => el.classList.remove('active'));
            document.querySelector(`.status-btn.${status}`).classList.add('active');
        }
        function toggleLateMode() {
            lateMode = !lateMode;
            const toggle = document.getElementById('lateToggle');
            if(lateMode) { toggle.innerHTML = 'Late Mode: ON'; toggle.classList.add('active'); }
            else { toggle.innerHTML = 'Late Mode: OFF'; toggle.classList.remove('active'); }
        }
        document.getElementById('session_select').addEventListener('change', function() {
            currentSessionId = this.value;
            const attendanceArea = document.getElementById('attendanceArea');
            const noSessionMsg = document.getElementById('noSessionMsg');
            if(currentSessionId) {
                attendanceArea.style.display = 'block';
                noSessionMsg.style.display = 'none';
                fetch('api/set_active_session.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({session_id: currentSessionId})
                }).then(() => { window.location.reload(); });
            } else {
                attendanceArea.style.display = 'none';
                noSessionMsg.style.display = 'block';
                fetch('api/set_active_session.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({session_id: null})
                });
            }
        });
        loadSessions();
    </script>
</body>
</html>
