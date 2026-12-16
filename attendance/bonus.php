<?php
require_once __DIR__ . '/../config/attendance_boot.php';

$categories = $conn->query("SELECT id, name, type, default_points, max_points FROM point_categories WHERE is_active = 1 ORDER BY type, name");
$groups = $conn->query("SELECT id, name FROM groups");
?>
<div class="activity-card">
    <div class="activity-title">
        <span><i class="fas fa-gift"></i> Award Points</span>
    </div>
    <form id="pointsAwardForm" style="max-width: 600px;">
        <div style="margin-bottom: 15px;">
            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Award To:</label>
            <select name="recipient_type" id="recipient_type_award" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px;">
                <option value="">Select Type</option>
                <option value="student">Individual Student</option>
                <option value="group">Whole Group</option>
            </select>
        </div>
        <div style="margin-bottom: 15px;" id="studentSelectDiv" style="display:none;">
            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Select Student:</label>
            <select name="student_id" id="studentSelect" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px;">
                <option value="">Select Student</option>
            </select>
        </div>
        <div style="margin-bottom: 15px;" id="groupSelectDiv" style="display:none;">
            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Select Group:</label>
            <select name="group_id" id="groupSelect" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px;">
                <option value="">Select Group</option>
                <?php while($g = $groups->fetch_assoc()): ?>
                    <option value="<?php echo $g['id']; ?>"><?php echo htmlspecialchars($g['name']); ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div style="margin-bottom: 15px;">
            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Category:</label>
            <select name="category_id" id="categorySelect" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px;">
                <option value="">Select Category</option>
                <?php while($c = $categories->fetch_assoc()): ?>
                    <option value="<?php echo $c['id']; ?>" data-type="<?php echo $c['type']; ?>" data-default="<?php echo $c['default_points']; ?>" data-max="<?php echo $c['max_points']; ?>">
                        <?php echo $c['name']; ?> (<?php echo $c['type'] == 'bonus' ? '+' : ''; ?><?php echo $c['default_points']; ?> pts, max <?php echo $c['max_points']; ?>)
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div style="margin-bottom: 15px;">
            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Points (max 8):</label>
            <input type="number" name="points" id="pointsInput" placeholder="Leave empty for default (max 8)" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px;">
        </div>
        <div style="margin-bottom: 15px;">
            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Reason:</label>
            <textarea name="reason" rows="3" placeholder="Reason for awarding points" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px;"></textarea>
        </div>
        <button type="submit" class="action-btn btn-success" style="width: 100%; padding: 12px;">
            <i class="fas fa-gift"></i> Award Points
        </button>
    </form>
</div>

<script>
document.getElementById('recipient_type_award').addEventListener('change', function() {
    const type = this.value;
    document.getElementById('studentSelectDiv').style.display = type === 'student' ? 'block' : 'none';
    document.getElementById('groupSelectDiv').style.display = type === 'group' ? 'block' : 'none';
    if (type === 'student') {
        fetch('api/get_all_students.php')
            .then(r => r.json())
            .then(students => {
                const select = document.getElementById('studentSelect');
                select.innerHTML = '<option value="">Select Student</option>';
                students.forEach(s => {
                    select.innerHTML += `<option value="${s.id}">${s.first_name} ${s.last_name} (${s.group_name})</option>`;
                });
            });
    }
});

document.getElementById('categorySelect').addEventListener('change', function() {
    const option = this.options[this.selectedIndex];
    const defaultPoints = option.dataset.default;
    const maxPoints = option.dataset.max;
    document.getElementById('pointsInput').placeholder = `Default: ${defaultPoints} pts (max ${maxPoints})`;
});

document.getElementById('pointsAwardForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    const data = {
        recipient_type: formData.get('recipient_type'),
        student_id: formData.get('student_id'),
        group_id: formData.get('group_id'),
        category_id: formData.get('category_id'),
        points: formData.get('points') || null,
        reason: formData.get('reason')
    };
    fetch('api/add_points.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    }).then(r => r.json()).then(res => {
        if (res.success) {
            alert(`Points awarded successfully! ${res.points > 0 ? '+' : ''}${res.points} points`);
            location.reload();
        } else {
            alert('Error: ' + (res.error || 'Unknown error'));
        }
    });
});
</script>
