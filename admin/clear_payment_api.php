<?php
require_once '../config/auth_check.php';
protectPage('admin'); // Only admin/matron/patron can do this
require_once '../config/database.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$payment_id = (int)($data['payment_id'] ?? 0);
$amount_paid = (float)($data['amount_paid'] ?? 0);

if (!$payment_id || $amount_paid <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid amount or ID']);
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Get the current payment record
    $stmt = $pdo->prepare("SELECT student_id, amount, semester, academic_year FROM payments WHERE id = ?");
    $stmt->execute([$payment_id]);
    $payment = $stmt->fetch();

    if (!$payment) throw new Exception("Payment record not found.");

    $current_amount = (float)$payment['amount'];
    $new_amount = $current_amount - $amount_paid;

    if ($new_amount < 0) $new_amount = 0;

    // 2. Update the payment record
    $status = ($new_amount <= 0) ? 'paid' : 'pending';
    $stmt = $pdo->prepare("UPDATE payments SET amount = ?, status = ? WHERE id = ?");
    $stmt->execute([$new_amount, $status, $payment_id]);

    // 3. Log the transaction so there's a record of it
    $stmt = $pdo->prepare("
        INSERT INTO payments (student_id, amount, semester, academic_year, status, payment_date)
        VALUES (?, ?, ?, ?, 'paid', NOW())
    ");
    // We log it as a paid record with the negative amount to represent the payment received
    $stmt->execute([$payment['student_id'], $amount_paid, $payment['semester'], $payment['academic_year']]);

    $pdo->commit();

    echo json_encode([
        'success' => true, 
        'new_balance' => $new_amount, 
        'status' => $status
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
