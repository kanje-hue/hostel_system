<?php
// Old helper (kept for compatibility)
function triggerPaymentNotification($pdo, $student_id, $status, $amount) {
    try {
        require_once __DIR__ . '/../includes/payment_notifier.php';
        PaymentNotifier::notify($pdo, $student_id, $status, $amount);
    } catch (Throwable $e) {
        error_log("Notification failed for student $student_id: " . $e->getMessage());
    }
}

// Add a message to the queue (fast: one INSERT)
function queuePaymentNotification($pdo, $student_id, $paid_now, $bill, $paid_total, $balance) {
    try {
        $pdo->prepare("INSERT INTO notification_queue (student_id, paid_now, bill, paid_total, balance) VALUES (?,?,?,?,?)")
            ->execute([$student_id, $paid_now, $bill, $paid_total, $balance]);
        return true;
    } catch (Throwable $e) {
        error_log('queuePaymentNotification: ' . $e->getMessage());
        return false;
    }
}

// Wake the worker without waiting for it (0.3s max)
function kickNotificationWorker() {
    try {
        $ch = curl_init('http://localhost/hostel_system/admin/notification_worker.php');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOSIGNAL       => 1,
            CURLOPT_TIMEOUT_MS     => 300,
            CURLOPT_CONNECTTIMEOUT_MS => 300,
        ]);
        @curl_exec($ch);
        curl_close($ch);
    } catch (Throwable $e) {
        error_log('kickNotificationWorker: ' . $e->getMessage());
    }
}
?>
