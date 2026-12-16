<?php
require_once '../config/auth_check.php';
protectPage('admin');
require_once '../config/database.php';
require_once __DIR__ . '/payment_trigger.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) { echo json_encode(['success'=>false,'error'=>'Invalid JSON input']); exit; }

$student_id     = (int)($data['student_id'] ?? 0);
$pending_amount = (float)($data['pending_amount'] ?? 0);
$paid_amount    = (float)($data['paid_amount'] ?? 0);
if (!$student_id) { echo json_encode(['success'=>false,'error'=>'Please select a student.']); exit; }

$_active = $pdo->query("SELECT academic_year, current_semester FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$semester      = (int)($_active['current_semester'] ?? 1);
$academic_year = $_active['academic_year'] ?? '2026/2027';

try {
    $check = $pdo->prepare("SELECT id, original_amount, paid_amount FROM payments WHERE student_id=? AND semester=? AND academic_year=? LIMIT 1");
    $check->execute([$student_id, $semester, $academic_year]);
    $existing = $check->fetch();

    $oldBill = $existing ? (float)$existing['original_amount'] : 0.0;
    $oldPaid = $existing ? (float)$existing['paid_amount'] : 0.0;

    $new_bill    = $pending_amount > 0 ? $pending_amount : $oldBill;
    $new_paid    = $oldPaid + $paid_amount;
    $new_balance = $new_bill - $new_paid;
    $new_status  = $new_balance <= 0 ? 'paid' : 'pending';

    if ($existing) {
        $pdo->prepare("UPDATE payments SET original_amount=?, paid_amount=?, amount=?, status=?, payment_date=NOW() WHERE id=?")
            ->execute([$new_bill, $new_paid, $new_balance, $new_status, $existing['id']]);
    } else {
        $pdo->prepare("INSERT INTO payments (student_id, original_amount, paid_amount, amount, semester, academic_year, status, payment_date) VALUES (?,?,?,?,?,?,?,NOW())")
            ->execute([$student_id, $new_bill, $new_paid, $new_balance, $semester, $academic_year, $new_status]);
    }

    $changed = !$existing || abs($new_bill - $oldBill) > 0.001 || abs($new_paid - $oldPaid) > 0.001;
    if ($changed) queuePaymentNotification($pdo, $student_id, max($new_paid - $oldPaid, 0), $new_bill, $new_paid, $new_balance);

    ignore_user_abort(true);
    ob_start();
    echo json_encode(['success'=>true,'balance'=>$new_balance,'status'=>$new_status]);
    header('Content-Length: ' . ob_get_length());
    header('Connection: close');
    ob_end_flush(); @flush();
    if ($changed) kickNotificationWorker();
} catch (Throwable $e) {
    error_log('manual_payment_api error: ' . $e->getMessage());
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
}
