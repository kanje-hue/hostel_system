<?php
// ============================================================
// LEGACY $conn SHIM OVER $pdo
// Lets ccm_attendance pages keep using $conn->query()/prepare()
// while hitting the att_* tables in hostel_system.
//
// Tables known to the shim:
//   students, groups, classes, group_leaders,
//   attendance_records, sessions, point_categories,
//   point_transactions, group_points_summary,
//   student_points_summary, student_users, users, ...
//
// $conn->query("SELECT * FROM students") → SELECT * FROM att_students
// ============================================================

class LegacyResult {
    private $stmt;
    public $num_rows = 0;      // publicly readable as a property

    public function __construct(PDOStatement $stmt) {
        $this->stmt = $stmt;
        // For SELECTs, rowCount() works in MySQL with buffered queries.
        try { $this->num_rows = $stmt->rowCount(); } catch (Exception $e) { $this->num_rows = 0; }
    }
    public function fetch_assoc()          { return $this->stmt->fetch(PDO::FETCH_ASSOC) ?: null; }
    public function fetch_row()            { return $this->stmt->fetch(PDO::FETCH_NUM)   ?: null; }
    public function fetch_array()          { return $this->stmt->fetch(PDO::FETCH_BOTH)  ?: null; }
    public function fetch_object()         { return $this->stmt->fetch(PDO::FETCH_OBJ)   ?: null; }
    public function fetch_all($mode=null)  { return $this->stmt->fetchAll(PDO::FETCH_ASSOC); }
    public function data_seek($offset)     { return true; /* php-mysqli compat — no-op */ }
    public function free()                 { $this->stmt->closeCursor(); }
    public function close()                { $this->stmt->closeCursor(); }
}

class LegacyStatement {
    private $pdo;
    private $sql;
    private $stmt;
    private $bound = [];       // stored bind_param values
    private $types = '';

    public function __construct(PDO $pdo, string $sql) {
        $this->pdo  = $pdo;
        $this->sql  = self::rewrite($sql);
        $this->stmt = $pdo->prepare($this->sql);
    }

    public function bind_param() {
        $args = func_get_args();
        // First arg is the type string; the rest are the values.
        $this->types = array_shift($args);
        $this->bound = [];
        foreach ($args as $v) {
            // Copy the value (do NOT keep references — PHP 8 forbids refs on literals)
            $this->bound[] = is_scalar($v) || is_null($v) ? $v : (string)$v;
        }
        return true;
    }

    public function execute($params = null) {
        if (is_array($params) && !empty($params)) {
            return $this->stmt->execute($params);
        }
        if (!empty($this->bound)) {
            return $this->stmt->execute($this->bound);
        }
        return $this->stmt->execute();
    }

    public function get_result()           { return new LegacyResult($this->stmt); }
    public function fetch_assoc()          { return $this->stmt->fetch(PDO::FETCH_ASSOC) ?: null; }
    public function close()                { $this->stmt->closeCursor(); }

    private static function rewrite(string $sql): string { return LegacyConnection::rewriteSql($sql); }
}

class LegacyConnection {
    public $insert_id = 0;
    public $affected_rows = 0;
    public $error = '';

    private $pdo;

    // Every base table in ccm_attendance (minus 'att_' prefix).
    // We rewrite them to 'att_<name>' when we see them in SQL.
    private static $tables = [
        'students','groups','classes','group_leaders','student_leaders',
        'attendance_records','sessions','batch_attendance_log',
        'point_categories','point_transactions',
        'group_points_summary','student_points_summary',
        'group_performance_summary','group_attendance_performance',
        'student_attendance_summary','student_late_streaks',
        'attendance_performance_summary','weekly_highlights',
        'student_users','users',
    ];

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    public function query(string $sql) {
        $rewritten = self::rewriteSql($sql);
        try {
            $stmt = $this->pdo->query($rewritten);
            // Force buffering so num_rows works on SELECT
            try { $stmt->fetchAll(PDO::FETCH_ASSOC); $stmt->closeCursor(); } catch (Exception $e) {}
            $stmt2 = $this->pdo->query($rewritten);   // re-run for iteration
            $this->affected_rows = $stmt2->rowCount();
            return new LegacyResult($stmt2);
        } catch (Exception $e) {
            $this->error = $e->getMessage();
            error_log("LegacyConnection::query error: {$e->getMessage()}\nSQL: $rewritten");
            // Return an empty result instead of crashing
            $empty = $this->pdo->query("SELECT 1 WHERE 0");
            return new LegacyResult($empty);
        }
    }

    public function prepare(string $sql) {
        return new LegacyStatement($this->pdo, $sql);
    }

    public function real_escape_string(string $s): string {
        return substr($this->pdo->quote($s), 1, -1);
    }
    public function escape(string $s): string { return $this->real_escape_string($s); }

    public function insert_id() { return $this->pdo->lastInsertId(); }

    public function begin_transaction() { return $this->pdo->beginTransaction(); }
    public function commit() { return $this->pdo->commit(); }
    public function rollBack() { return $this->pdo->rollBack(); }

    // ─────────────────────────────────────────────
    // Table name rewriter
    // Handles: FROM students, JOIN groups, INTO sessions, UPDATE groups,
    //          DELETE FROM students, references in subqueries
    // ─────────────────────────────────────────────
    public static function rewriteSql(string $sql): string {
        foreach (self::$tables as $t) {
            // Only prefix if not already prefixed. Use word boundaries.
            // Keywords that precede table names in SQL:
            $keywords = ['FROM','JOIN','INTO','UPDATE','TABLE'];
            foreach ($keywords as $kw) {
                $sql = preg_replace(
                    '/\b' . $kw . '\s+`?' . preg_quote($t, '/') . '`?\b(?!\s*\.)/i',
                    $kw . ' att_' . $t,
                    $sql
                );
            }
            // Also handle "DELETE FROM students" which is covered by FROM above.
        }
        return $sql;
    }
}

// Expose $conn globally
$conn = new LegacyConnection($pdo);
