<?php
/**
 * process_session_points.php
 *
 * Reconciles attendance -> points for every session that has expired
 * (sessions.is_active = 0) but hasn't been processed yet
 * (sessions.points_processed = 0).
 *
 * Rules applied PER STUDENT, per session, in session_date/time order:
 *   - No attendance_records row at all  -> "Unexcused Absence" : -1 pt, streak resets
 *   - status = 'excused'                -> no deduction,        streak resets
 *   - status = 'present'                -> no deduction,        streak resets
 *   - status = 'late'                   -> streak += 1
 *        - if streak reaches 3 in a row -> "Late Streak Penalty" : -2 pts, streak resets to 0
 *        - otherwise                    -> no deduction yet, streak just increments
 *
 * Every deduction is written as a normal point_transactions row (student_id
 * AND group_id set) and immediately reflected in student_points_summary
 * AND group_points_summary, so group totals stay the sum of their members.
 *
 * Run this via cron every minute (or call it directly from close_session.php
 * for instant processing on manual close):
 *
 *   * * * * * /usr/bin/php /opt/lampp/htdocs/ccm_attendance/cron/process_session_points.php
 *
 * Safe to run repeatedly / concurrently is NOT guaranteed - use a single
 * cron entry, not overlapping ones, since MySQL row locking here is minimal.
 */

require_once __DIR__ . '/../../../config/attendance_boot.php';

// A "system" user id to attribute automatic transactions to.
// point_transactions.awarded_by is NOT NULL in the existing schema,
// so make sure a user row with this id exists (e.g. a "System" account).
define('SYSTEM_USER_ID', 1);

$conn = getConnection();

function get_category_id(mysqli $conn, string $name): ?int
{
    $stmt = $conn->prepare("SELECT id FROM point_categories WHERE name = ? LIMIT 1");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int)$row['id'] : null;
}

$absenceCategoryId = get_category_id($conn, 'Unexcused Absence');
$lateStreakCategoryId = get_category_id($conn, 'Late Streak Penalty (3 in a row)');

if (!$absenceCategoryId || !$lateStreakCategoryId) {
    fwrite(STDERR, "Required point categories are missing. Run the migration SQL first.\n");
    exit(1);
}

// Only process sessions that are closed/expired and not yet reconciled.
$sessions = $conn->query("
    SELECT id FROM sessions
    WHERE is_active = 0 AND points_processed = 0
    ORDER BY session_date ASC, session_time ASC
");

if ($sessions->num_rows === 0) {
    echo "No sessions pending reconciliation.\n";
    exit(0);
}

while ($session = $sessions->fetch_assoc()) {
    $sessionId = (int)$session['id'];
    process_session($conn, $sessionId, $absenceCategoryId, $lateStreakCategoryId);
}

echo "Done.\n";

function process_session(mysqli $conn, int $sessionId, int $absenceCategoryId, int $lateStreakCategoryId): void
{
    $conn->begin_transaction();

    try {
        // Session applies to ALL students.
        $students = $conn->query("SELECT id, group_id FROM students");

        // Track net point change per group so we only issue one summary
        // update per group at the end of this session's processing.
        $groupDeltas = [];

        while ($student = $students->fetch_assoc()) {
            $studentId = (int)$student['id'];
            $groupId = (int)$student['group_id'];

            $record = $conn->query("
                SELECT status FROM attendance_records
                WHERE student_id = $studentId AND session_id = $sessionId
                LIMIT 1
            ")->fetch_assoc();

            $status = $record['status'] ?? null; // null = never marked = absent, no excuse

            // Fetch (or initialize) this student's current late streak.
            $streakRow = $conn->query("
                SELECT consecutive_lates FROM student_late_streaks
                WHERE student_id = $studentId
            ")->fetch_assoc();
            $streak = $streakRow ? (int)$streakRow['consecutive_lates'] : 0;

            $delta = 0;

            if ($status === null) {
                // Unexcused absence
                $delta = -1;
                award_points($conn, $studentId, $groupId, $absenceCategoryId, $delta,
                    'Auto: Absent without excuse', $sessionId);
                $streak = 0;

            } elseif ($status === 'late') {
                $streak += 1;
                if ($streak >= 3) {
                    $delta = -2;
                    award_points($conn, $studentId, $groupId, $lateStreakCategoryId, $delta,
                        'Auto: 3 consecutive late arrivals', $sessionId);
                    $streak = 0; // reset after penalty
                }
                // streak of 1 or 2: no deduction yet, just record the count

            } else {
                // 'present' or 'excused' (or any other non-late status) resets the streak
                $streak = 0;
            }

            upsert_streak($conn, $studentId, $streak, $sessionId);

            if ($delta !== 0) {
                $groupDeltas[$groupId] = ($groupDeltas[$groupId] ?? 0) + $delta;
            }
        }

        // Apply the combined group deltas once per group for this session.
        foreach ($groupDeltas as $groupId => $delta) {
            $conn->query("
                UPDATE group_points_summary SET
                    total_points = total_points + ($delta),
                    week_points  = week_points  + ($delta),
                    month_points = month_points + ($delta),
                    term_points  = term_points  + ($delta)
                WHERE group_id = $groupId
            ");
        }

        $conn->query("UPDATE sessions SET points_processed = 1 WHERE id = $sessionId");

        $conn->commit();
        echo "Session $sessionId reconciled.\n";

    } catch (Throwable $e) {
        $conn->rollback();
        fwrite(STDERR, "Failed to process session $sessionId: " . $e->getMessage() . "\n");
    }
}

function award_points(mysqli $conn, int $studentId, int $groupId, int $categoryId, int $points, string $reason, int $sessionId): void
{
    $stmt = $conn->prepare("
        INSERT INTO point_transactions
            (student_id, group_id, category_id, points, reason, awarded_by, session_id, is_auto)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1)
    ");
    $systemUser = SYSTEM_USER_ID;
    $stmt->bind_param("iiisisi", $studentId, $groupId, $categoryId, $points, $reason, $systemUser, $sessionId);
    $stmt->execute();

    $conn->query("
        UPDATE student_points_summary SET
            total_points = total_points + ($points),
            week_points  = week_points  + ($points),
            month_points = month_points + ($points)
        WHERE student_id = $studentId
    ");
}

function upsert_streak(mysqli $conn, int $studentId, int $streak, int $sessionId): void
{
    $stmt = $conn->prepare("
        INSERT INTO student_late_streaks (student_id, consecutive_lates, last_session_id)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            consecutive_lates = VALUES(consecutive_lates),
            last_session_id = VALUES(last_session_id)
    ");
    $stmt->bind_param("iii", $studentId, $streak, $sessionId);
    $stmt->execute();
}