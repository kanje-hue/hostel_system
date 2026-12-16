<?php
// ============================================
// Payments CSV Download — Admin only
// No redirect on failure
// ============================================

require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HOSTELMS_ADMIN_SESS');
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

$filter   = $_GET['filter']   ?? 'all';
$semester = $_GET['semester'] ?? '';

$filename = 'payments_export_' . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Full Name', 'Reg Number', 'Status', 'Amount', 'Semester', 'Academic Year']);

$sql = "
    SELECT s.full_name, s.reg_number,
           p.status, p.amount, p.semester, p.academic_year
    FROM students s
    LEFT JOIN payments p ON s.id = p.student_id
        AND p.id = (SELECT MAX(id) FROM payments WHERE student_id = s.id)
    WHERE 1=1
";
$params = [];
if ($filter === 'paid')    { $sql .= " AND p.status = 'paid'";    }
if ($filter === 'pending') { $sql .= " AND p.status = 'pending'"; }
if (!empty($semester))     { $sql .= " AND p.semester = ?";       $params[] = (int)$semester; }
$sql .= " ORDER BY s.full_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($output, [
        $r['full_name'], $r['reg_number'], $r['status'],
        $r['amount'], $r['semester'], $r['academic_year']
    ]);
}

fclose($output);
exit();
