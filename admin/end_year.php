<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('admin');

$message = '';
$error = '';
$step = $_GET['step'] ?? 'preview';
$confirm_text = '';

// ============================================
// Get current state
// ============================================
$settings = $pdo->query("SELECT * FROM semester_settings ORDER BY id DESC LIMIT 1")->fetch();
$current_semester = $settings['current_semester'] ?? 1;
$current_year = $settings['academic_year'] ?? date('Y') . '-' . (date('Y') + 1);

// Statistics for preview
$total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$students_with_rooms = $pdo->query("SELECT COUNT(*) FROM students WHERE room_id IS NOT NULL")->fetchColumn();
$total_rooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE is_store = 0")->fetchColumn();
$occupied_beds = $pdo->query("SELECT COUNT(*) FROM beds WHERE status = 'occupied'")->fetchColumn();
$pending_leave = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
$pending_payments = $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();

// Students who have exceeded max semesters (e.g., 3 years = 6 semesters)
$max_semesters = 6;
$graduating_students = $pdo->prepare("
    SELECT id, full_name, reg_number, current_semester
    FROM students
    WHERE (current_semester >= ?) 
       OR (DATEDIFF(CURDATE(), created_at) > 365 * 3)
    ORDER BY current_semester DESC
");
$graduating_students->execute([$max_semesters]);
$graduating_students = $graduating_students->fetchAll();
$graduating_count = count($graduating_students);

// ============================================
// HANDLE RESET
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_reset'])) {
    $confirm_text = trim($_POST['confirm_text'] ?? '');
    $new_semester = (int)($_POST['new_semester'] ?? 1);
    $new_year = trim($_POST['new_year'] ?? '');
    $delete_graduating = isset($_POST['delete_graduating']) ? 1 : 0;

    if ($confirm_text !== 'END YEAR') {
        $error = 'You must type "END YEAR" exactly to confirm.';
    } elseif (empty($new_year)) {
        $error = 'Please enter the new academic year.';
    } else {
        try {
            $pdo->beginTransaction();

            // ============================================
            // 1. If we need to DELETE graduating students
            // ============================================
            $deleted_count = 0;
            if ($delete_graduating && $graduating_count > 0) {
                foreach ($graduating_students as $gs) {
                    // Delete user (cascades to students, tokens, otps, etc.)
                    // Get user_id first
                    $u_stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
                    $u_stmt->execute([$gs['id']]);
                    $uid = $u_stmt->fetchColumn();

                    if ($uid) {
                        // Delete user account (cascade deletes student row via FK)
                        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
                        $deleted_count++;
                    }
                }
            }

            // ============================================
            // 2. Release all beds (free them)
            // ============================================
            $pdo->exec("UPDATE beds SET status = 'available', student_id = NULL");

            // ============================================
            // 3. Reset room occupancy counters
            // ============================================
            $pdo->exec("UPDATE rooms SET occupied = 0 WHERE is_store = 0");

            // ============================================
            // 4. Clear room assignments from all students
            // ============================================
            $pdo->exec("UPDATE students SET room_id = NULL");

            // ============================================
            // 5. Reset students' application status (so they re-apply or re-book)
            // ============================================
            $pdo->exec("
                UPDATE students SET 
                    application_status = 'not_applied',
                    application_reason = NULL,
                    application_review_notes = NULL,
                    application_date = NULL
            ");

            // ============================================
            // 6. Cancel any pending leaves (they can re-apply)
            // ============================================
            $pdo->exec("
                UPDATE leave_requests 
                SET status = 'rejected', notes = CONCAT(IFNULL(notes,''), ' [Auto-rejected: End of Semester]')
                WHERE status = 'pending'
            ");

            // ============================================
            // 7. Clean up old verification tokens / OTPs
            // ============================================
            $pdo->exec("DELETE FROM verification_tokens WHERE is_used = 1");
            $pdo->exec("DELETE FROM otp_codes WHERE is_used = 1");
            $pdo->exec("DELETE FROM password_resets WHERE is_used = 1");

            // ============================================
            // 8. Update semester settings
            // ============================================
            // Mark existing settings as inactive
            $pdo->exec("UPDATE semester_settings SET is_active = 0");

            // Insert new settings
            $pdo->prepare("
                INSERT INTO semester_settings (current_semester, academic_year, is_active, updated_by, created_at)
                VALUES (?, ?, 1, ?, NOW())
            ")->execute([$new_semester, $new_year, $_SESSION['user_id']]);

            $pdo->commit();

            $message = "✅ Year ended successfully!";
            $message .= " New semester: {$new_semester}, Academic year: {$new_year}.";
            if ($deleted_count > 0) {
                $message .= " Deleted {$deleted_count} graduating student(s).";
            }

            // Refresh settings
            $settings = $pdo->query("SELECT * FROM semester_settings ORDER BY id DESC LIMIT 1")->fetch();
            $current_semester = $settings['current_semester'];
            $current_year = $settings['academic_year'];
            $step = 'done';

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Reset failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>End Year / Reset - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        body { background: var(--bg-page); padding: 30px; }
        .container { max-width: 900px; margin: 0 auto; }

        .page-header {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-card);
        }
        .page-header h1 { font-size: 28px; font-weight: 800; color: var(--text-primary); }
        .page-header p { color: var(--text-muted); font-size: 15px; margin-top: 5px; }

        .card {
            background: var(--bg-white);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-card);
        }

        .current-state {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 16px;
            padding: 22px 26px;
            margin-bottom: 25px;
        }
        .current-state h2 {
            font-size: 18px;
            margin-bottom: 12px;
            opacity: 0.95;
        }
        .current-state .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
        }
        .current-state .info-item {
            background: rgba(255,255,255,0.15);
            padding: 12px 16px;
            border-radius: 12px;
        }
        .current-state .info-label {
            font-size: 12px;
            opacity: 0.85;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .current-state .info-value {
            font-size: 20px;
            font-weight: 800;
            margin-top: 4px;
        }

        .warning-box {
            background: rgba(233,69,96,0.1);
            border-left: 5px solid #e94560;
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 25px;
        }
        .warning-box h3 {
            color: #e94560;
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .warning-box ul {
            margin-left: 20px;
            color: #c62828;
            font-size: 14px;
            line-height: 1.8;
        }

        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 14px;
            color: var(--text-primary);
            margin-bottom: 8px;
        }
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            background: var(--bg-page);
            color: var(--text-primary);
            font-size: 15px;
            font-family: inherit;
        }
        .form-group input:focus, .form-group select:focus {
            border-color: var(--purple-main);
            outline: none;
            box-shadow: 0 0 0 4px rgba(123,63,228,0.1);
        }

        .checkbox-row {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 16px 18px;
            background: var(--bg-page);
            border-radius: 12px;
            border: 2px solid var(--border-color);
            margin-bottom: 20px;
        }
        .checkbox-row input[type="checkbox"] {
            width: 20px;
            height: 20px;
            margin-top: 2px;
            cursor: pointer;
            accent-color: #e94560;
        }
        .checkbox-row label {
            font-size: 14px;
            color: var(--text-primary);
            cursor: pointer;
            margin: 0;
            line-height: 1.5;
        }
        .checkbox-row label strong { color: #e94560; }

        .btn {
            padding: 14px 28px;
            border-radius: 12px;
            border: none;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-danger {
            background: linear-gradient(135deg, #e94560, #c82333);
            color: white;
        }
        .btn-danger:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(233,69,96,0.35);
        }
        .btn-danger:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-outline {
            background: transparent;
            border: 2px solid var(--border-color);
            color: var(--text-primary);
            text-decoration: none;
        }
        .btn-outline:hover { border-color: var(--purple-main); color: var(--purple-main); }

        .alert {
            padding: 16px 22px;
            border-radius: 12px;
            margin-bottom: 22px;
            font-size: 15px;
        }
        .alert-success {
            background: rgba(0,184,148,0.1);
            border-left: 4px solid #00b894;
            color: #00a381;
        }
        .alert-error {
            background: rgba(233,69,96,0.1);
            border-left: 4px solid #e94560;
            color: #c62828;
        }

        .student-list {
            max-height: 250px;
            overflow-y: auto;
            background: var(--bg-page);
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 13px;
            margin-top: 10px;
        }
        .student-list .student-row {
            padding: 8px 0;
            border-bottom: 1px dashed var(--border-color);
            display: flex;
            justify-content: space-between;
        }
        .student-list .student-row:last-child { border-bottom: none; }

        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-bottom: 30px;
        }
        .step-dot {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 14px;
        }
        .step-dot.done { background: #00b894; color: white; }
        .step-dot.active { background: var(--purple-main); color: white; }
        .step-dot.pending { background: var(--bg-page); color: var(--text-muted); }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="container">

    <div class="page-header">
        <h1><i class="fa-solid fa-calendar-check" style="color: #e94560;"></i> End Year / Semester Reset</h1>
        <p>Reset the hostel for a new academic period. All room assignments will be cleared.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success">
            <i class="fa-solid fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <i class="fa-solid fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- Current State -->
    <div class="card">
        <div class="current-state">
            <h2><i class="fa-solid fa-circle-info"></i> Current Academic Period</h2>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Current Semester</div>
                    <div class="info-value">Semester <?php echo $current_semester; ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Academic Year</div>
                    <div class="info-value"><?php echo htmlspecialchars($current_year); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Total Students</div>
                    <div class="info-value"><?php echo $total_students; ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Students With Rooms</div>
                    <div class="info-value"><?php echo $students_with_rooms; ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Occupied Beds</div>
                    <div class="info-value"><?php echo $occupied_beds; ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Total Rooms</div>
                    <div class="info-value"><?php echo $total_rooms; ?></div>
                </div>
            </div>
        </div>

        <div class="warning-box">
            <h3><i class="fa-solid fa-triangle-exclamation"></i> What happens when you END the year:</h3>
            <ul>
                <li>✅ All students are <strong>removed from their rooms</strong></li>
                <li>✅ All <strong>beds become available</strong> again</li>
                <li>✅ Room occupancy counters are <strong>reset to 0</strong></li>
                <li>✅ Students can <strong>re-book rooms</strong> for the new semester</li>
                <li>✅ Pending leave requests are <strong>auto-rejected</strong></li>
                <li>✅ Student accounts are <strong>preserved</strong> (they log in and re-book)</li>
                <li>❌ Rooms, students, and payments <strong>are NOT deleted</strong></li>
                <?php if ($graduating_count > 0): ?>
                <li>⚠️ <strong><?php echo $graduating_count; ?> student(s)</strong> will graduate — you can choose to delete them below</li>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <?php if ($step === 'done'): ?>
        <!-- Success State -->
        <div class="card" style="text-align: center; padding: 50px;">
            <i class="fa-solid fa-circle-check" style="font-size: 70px; color: #00b894; margin-bottom: 20px;"></i>
            <h2 style="font-size: 24px; color: var(--text-primary); margin-bottom: 12px;">Reset Complete!</h2>
            <p style="color: var(--text-muted); margin-bottom: 25px;">
                The hostel is now ready for <strong>Semester <?php echo $current_semester; ?></strong> 
                (<?php echo htmlspecialchars($current_year); ?>).<br>
                Students can now log in and book their rooms.
            </p>
            <a href="dashboard.php" class="btn btn-outline">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    <?php else: ?>
        <!-- Confirmation Form -->
        <div class="card">
            <h2 style="font-size: 20px; font-weight: 700; margin-bottom: 20px; color: var(--text-primary);">
                <i class="fa-solid fa-gear"></i> Configure the New Period
            </h2>

            <form method="POST" id="resetForm" onsubmit="return validateForm(event);">

                <!-- New Semester -->
                <div class="form-group">
                    <label><i class="fa-solid fa-calendar"></i> New Semester *</label>
                    <select name="new_semester" required>
                        <option value="<?php echo ($current_semester == 1) ? 2 : 1; ?>" selected>
                            Semester <?php echo ($current_semester == 1) ? 2 : 1; ?>
                        </option>
                        <option value="1">Semester 1</option>
                        <option value="2">Semester 2</option>
                    </select>
                </div>

                <!-- New Academic Year -->
                <div class="form-group">
                    <label><i class="fa-solid fa-calendar-year"></i> New Academic Year *</label>
                    <input type="text" name="new_year" 
                           value="<?php 
                               if ($current_semester == 1) {
                                   // Going to Semester 2 — same academic year
                                   echo htmlspecialchars($current_year);
                               } else {
                                   // Going to Semester 1 of NEW year
                                   $parts = explode('-', $current_year);
                                   $start = (int)($parts[0] ?? date('Y'));
                                   echo ($start + 1) . '-' . ($start + 2);
                               }
                           ?>"
                           placeholder="e.g., 2026-2027" required>
                    <small style="color: var(--text-muted); font-size: 12px; margin-top: 6px; display: block;">
                        <i class="fa-solid fa-info-circle"></i> Format: YYYY-YYYY (e.g., 2025-2026)
                    </small>
                </div>

                <!-- Delete Graduating Students -->
                <?php if ($graduating_count > 0): ?>
                <div class="checkbox-row">
                    <input type="checkbox" name="delete_graduating" id="deleteGrad" value="1">
                    <label for="deleteGrad">
                        <strong>Delete graduating students</strong><br>
                        <small><?php echo $graduating_count; ?> student(s) have completed 3+ years or 6+ semesters.</small>
                    </label>
                </div>

                <?php if ($graduating_count > 0): ?>
                <div style="margin-bottom: 20px;">
                    <details style="cursor: pointer;">
                        <summary style="font-weight: 600; color: var(--purple-main); padding: 8px 0;">
                            <i class="fa-solid fa-chevron-right"></i> Show graduating students
                        </summary>
                        <div class="student-list">
                            <?php foreach ($graduating_students as $gs): ?>
                                <div class="student-row">
                                    <span><strong><?php echo htmlspecialchars($gs['full_name']); ?></strong> — <?php echo htmlspecialchars($gs['reg_number']); ?></span>
                                    <span style="color: #e94560;">Semester <?php echo $gs['current_semester']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </details>
                </div>
                <?php endif; ?>
                <?php endif; ?>

                <!-- Confirmation -->
                <div class="form-group" style="margin-top: 30px;">
                    <label style="color: #e94560;">
                        <i class="fa-solid fa-shield-halved"></i>
                        Type <strong style="color: #e94560;">END YEAR</strong> to confirm *
                    </label>
                    <input type="text" name="confirm_text" id="confirmText" 
                           placeholder="Type END YEAR" required
                           style="font-family: 'Courier New', monospace; font-weight: 700; letter-spacing: 2px; text-transform: uppercase;">
                </div>

                <div style="display: flex; gap: 15px; flex-wrap: wrap; margin-top: 25px;">
                    <button type="submit" name="confirm_reset" class="btn btn-danger" id="resetBtn" disabled>
                        <i class="fa-solid fa-power-off"></i> End Year & Reset
                    </button>
                    <a href="dashboard.php" class="btn btn-outline">
                        <i class="fa-solid fa-times"></i> Cancel
                    </a>
                </div>

            </form>
        </div>
    <?php endif; ?>

</div>

<script>
const confirmText = document.getElementById('confirmText');
const resetBtn = document.getElementById('resetBtn');

if (confirmText && resetBtn) {
    confirmText.addEventListener('input', function() {
        resetBtn.disabled = this.value.trim() !== 'END YEAR';
    });
}

function validateForm(e) {
    if (!confirm('⚠️ THIS WILL RESET THE HOSTEL FOR A NEW SEMESTER.\n\nAre you absolutely sure?')) {
        e.preventDefault();
        return false;
    }
    return true;
}
</script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
</body>
</html>
