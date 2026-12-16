<?php
$groups = $conn->query("SELECT id, name FROM groups");
$leaders = $conn->query("
    SELECT gl.*, s.first_name, s.last_name, g.name as group_name
    FROM group_leaders gl
    JOIN students s ON gl.student_id = s.id
    JOIN groups g ON gl.group_id = g.id
");
?>
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Current Leaders</h3>
            <div class="stat-number"><?php echo $leaders->num_rows; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-crown"></i></div>
    </div>
</div>

<div class="activities-grid" style="grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));">
    <?php while($group = $groups->fetch_assoc()): 
        $current = $conn->query("
            SELECT s.first_name, s.last_name, gl.leader_type
            FROM group_leaders gl
            JOIN students s ON gl.student_id = s.id
            WHERE gl.group_id = {$group['id']}
        ");
        $leader1 = null; $leader2 = null;
        while($l = $current->fetch_assoc()) {
            if($l['leader_type'] == 'leader1') $leader1 = $l['first_name'] . ' ' . $l['last_name'];
            if($l['leader_type'] == 'leader2') $leader2 = $l['first_name'] . ' ' . $l['last_name'];
        }
    ?>
    <div class="activity-card">
        <div class="activity-title">
            <span><i class="fas fa-users"></i> <?php echo htmlspecialchars($group['name']); ?></span>
        </div>
        <div style="margin-bottom: 15px;">
            <div><strong>Leader 1:</strong> <?php echo $leader1 ?? 'Not set'; ?></div>
            <div><strong>Leader 2:</strong> <?php echo $leader2 ?? 'Not set'; ?></div>
        </div>
        <div style="display: flex; gap: 10px;">
            <button class="action-btn btn-primary" onclick="setLeader(<?php echo $group['id']; ?>, 'leader1')">Set Leader 1</button>
            <button class="action-btn btn-primary" onclick="setLeader(<?php echo $group['id']; ?>, 'leader2')">Set Leader 2</button>
        </div>
    </div>
    <?php endwhile; ?>
</div>

<script>
function setLeader(groupId, type) {
    // Get list of students in group
    fetch(`api/get_group_students.php?group_id=${groupId}`)
        .then(r => r.json())
        .then(students => {
            let options = students.map(s => `${s.id}:${s.first_name} ${s.last_name}`).join(',');
            let studentId = prompt(`Enter student ID for ${type}:\nAvailable students:\n${options.replace(/,/g, '\n')}`);
            if(studentId) {
                fetch('api/set_leader.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: `group_id=${groupId}&student_id=${studentId}&leader_type=${type}`
                }).then(() => location.reload());
            }
        });
}
</script>
