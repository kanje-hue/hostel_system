<?php
// ============================================
// CSV Download Endpoint — Admin only
// No redirect on failure (this is not a page)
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

$gender        = $_GET['gender']        ?? 'all';
$semester      = (int)($_GET['semester'] ?? 1);
$academic_year = $_GET['academic_year'] ?? (date('Y') . '-' . (date('Y') + 1));

$filename = 'payment_template_' . $gender . '_sem' . $semester . '_' . $academic_year . '.csv';

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

// Header row 1 — semester context
fputcsv($output, ['Payment Update Template']);
fputcsv($output, ['Semester', $semester, 'Academic Year', $academic_year, 'Gender', $gender]);

// Header row 2 — column names
fputcsv($output, ['Reg Number', 'Full Name', 'Gender', 'Amount (leave blank if paid)']);

// Fetch students matching filter
$sql = "SELECT reg_number, full_name, gender FROM students WHERE 1=1";
$params = [];
if ($gender === 'boys')  { $sql .= " AND gender = 'male'"; }
if ($gender === 'girls') { $sql .= " AND gender = 'female'"; }
$sql .= " ORDER BY gender, full_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
while ($s = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($output, [$s['reg_number'], $s['full_name'], $s['gender'], '']);
}

fclose($output);
exit();
