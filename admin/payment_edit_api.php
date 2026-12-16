<?php
require_once '../config/auth_check.php';
protectPage('admin');
require_once '../config/database.php';
require_once __DIR__ . '/payment_trigger.php';
header('Content-Type: application/json');

$d = json_decode(file_get_contents('php://input'), true) ?: [];
$student_id = (int)($d['student_id'] ?? 0);
$status     = $d['status'] ?? 'pending';
$amount     = (float)($d['amount'] ?? 0);
$log_amount = (float)($d['log_amount'] ?? 0);

if (!$student_id) { echo json_encode(['success'=>false,'error'=>'Select a student.']); exit; }

$a = $pdo->query("SELECT academic_year, current_semester FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
$sem = (int)($a['current_semester'] ?? 1);
$yr  = $a['academic_year'] ?? '2026/2027';

try {
    $q = $pdo->prepare("SELECT id, original_amount, paid_amount FROM payments WHERE student_id=? AND semester=? AND academic_year=? LIMIT 1");
    $q->execute([$student_id, $sem, $yr]);
    $row  = $q->fetch();
    $bill = $row ? (float)$row['original_amount'] : 0.0;
    $paid = $row ? (float)$row['paid_amount'] : 0.0;
    $oldBill = $bill; $oldPaid = $paid;

    if ($log_amount > 0) {
        $paid += $log_amount;
    } elseif ($status === 'paid') {
        $paid += ($amount > 0) ? $amount : max($bill - $paid, 0);
        if ($bill < $paid) $bill = $paid;
    } else {
        if ($amount > 0) $bill = $amount;
    }

    $bal = $bill - $paid;
    $st  = $bal <= 0 ? 'paid' : 'pending';

    if ($row) {
        $pdo->prepare("UPDATE payments SET original_amount=?, paid_amount=?, amount=?, status=?, payment_date=NOW() WHERE id=?")
            ->execute([$bill, $paid, $bal, $st, $row['id']]);
    } else {
        $pdo->prepare("INSERT INTO payments (student_id, original_amount, paid_amount, amount, semester, academic_year, status, payment_date) VALUES (?,?,?,?,?,?,?,NOW())")
            ->execute([$student_id, $bill, $paid, $bal, $sem, $yr, $st]);
    }

    $changed = !$row || abs($bill - $oldBill) > 0.001 || abs($paid - $oldPaid) > 0.001;
    if ($changed) queuePaymentNotification($pdo, $student_id, max($paid - $oldPaid, 0), $bill, $paid, $bal);

    // Answer the browser first, then wake the worker
    ignore_user_abort(true);
    ob_start();
    echo json_encode(['success'=>true,'bill'=>$bill,'paid'=>$paid,'balance'=>$bal,'status'=>$st]);
    header('Content-Length: ' . ob_get_length());
    header('Connection: close');
    ob_end_flush(); @flush();
    if ($changed) kickNotificationWorker();
} catch (Throwable $e) {
    error_log('payment_edit_api: ' . $e->getMessage());
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
}
