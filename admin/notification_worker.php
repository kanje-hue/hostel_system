<?php
// Only localhost (or CLI/cron) may run this
if (php_sapi_name() !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403); exit('Forbidden');
}
ignore_user_abort(true);
set_time_limit(0);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/sms_service.php';
require_once __DIR__ . '/../includes/email_service.php';

// Un-stick rows left in "processing" for more than 5 minutes
$pdo->exec("UPDATE notification_queue SET status='queued' WHERE status='processing' AND updated_at < (NOW() - INTERVAL 5 MINUTE)");

$ids = $pdo->query("SELECT id FROM notification_queue WHERE status='queued' AND attempts < 3 ORDER BY id LIMIT 200")
           ->fetchAll(PDO::FETCH_COLUMN);

$claim = $pdo->prepare("UPDATE notification_queue SET status='processing', attempts=attempts+1 WHERE id=? AND status='queued'");
$get   = $pdo->prepare("SELECT * FROM notification_queue WHERE id=?");
$stu   = $pdo->prepare("SELECT s.full_name, s.phone AS student_phone, u.email, u.phone AS user_phone
                        FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.id = ?");
$fin   = $pdo->prepare("UPDATE notification_queue SET status=?, sms_sent=?, email_sent=? WHERE id=?");
$log   = $pdo->prepare("INSERT INTO payment_notifications (student_id, phone, email, status, amount, sms_sent, email_sent) VALUES (?,?,?,?,?,?,?)");

$f = function($n) { return number_format((float)$n, 0); };

foreach ($ids as $id) {
    $claim->execute([$id]);
    if ($claim->rowCount() === 0) continue;   // another worker took it

    $get->execute([$id]);
    $r = $get->fetch();
    $stu->execute([$r['student_id']]);
    $s = $stu->fetch();

    $name  = $s['full_name'] ?? 'Student';
    $phone = ($s['user_phone'] ?? '') ?: ($s['student_phone'] ?? '');
    $email = $s['email'] ?? '';
    $first = explode(' ', trim($name))[0];

    $paid_now = (float)$r['paid_now'];
    $bill = (float)$r['bill']; $paid = (float)$r['paid_total']; $bal = (float)$r['balance'];

    if ($paid_now > 0) {
        $sms = "DBKIITEC Hostel: Dear $first, we received TSh {$f($paid_now)}. Bill: {$f($bill)}, Paid so far: {$f($paid)}, Balance: {$f($bal)}.";
    } else {
        $sms = "DBKIITEC Hostel: Dear $first, your payment record was updated. Bill: {$f($bill)}, Paid: {$f($paid)}, Balance: {$f($bal)}.";
    }
    if ($bal <= 0) $sms .= " Fully paid. Thank you.";

    $sms_ok  = (int)$r['sms_sent'];
    $mail_ok = (int)$r['email_sent'];
    $retry = false;

    try {
        if (!$sms_ok && !empty($phone)) {
            $sms_ok = SMSService::sendRaw($phone, $sms) ? 1 : 0;
            if (!$sms_ok) $retry = true;
        }
    } catch (Throwable $e) { error_log('worker sms: ' . $e->getMessage()); $retry = true; }

    try {
        if (!$mail_ok && !empty($email)) {
            $mail_ok = EmailService::sendPaymentDetailEmail($email, $name, $paid_now, $bill, $paid, $bal) ? 1 : 0;
            if (!$mail_ok) $retry = true;
        }
    } catch (Throwable $e) { error_log('worker mail: ' . $e->getMessage()); $retry = true; }

    $final = $retry ? (((int)$r['attempts'] >= 3) ? 'failed' : 'queued') : 'done';
    $fin->execute([$final, $sms_ok, $mail_ok, $id]);

    if ($final !== 'queued') {
        $log->execute([$r['student_id'], $phone, $email, $bal <= 0 ? 'paid' : 'pending', $bal, $sms_ok, $mail_ok]);
    }
}
echo "ok";
