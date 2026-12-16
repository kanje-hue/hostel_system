<?php
require_once '../config/auth_check.php';
protectPage('admin');
require_once '../config/database.php';
require_once 'payment_trigger.php';

if (isset($_POST['upload_payments']) && isset($_FILES['payment_file'])) {
    $file = $_FILES['payment_file'];

    $_active = $pdo->query("SELECT academic_year, current_semester FROM semester_settings WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch();
    $semester      = (int)($_active['current_semester'] ?? 1);
    $academic_year = $_active['academic_year'] ?? '2026/2027';

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($file['error'] !== UPLOAD_ERR_OK || $ext !== 'csv') {
        $_SESSION['message'] = 'Please upload a valid CSV file.';
        $_SESSION['message_type'] = 'danger';
        header('Location: manage_payments.php');
        exit();
    }

    $content = file_get_contents($file['tmp_name']);
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8, ISO-8859-1');

    $firstLine = strtok($content, "\r\n");
    $delim = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

    $findByName = $pdo->prepare("SELECT id FROM students WHERE LOWER(TRIM(full_name)) = LOWER(?) LIMIT 1");
    $findByReg  = $pdo->prepare("SELECT id FROM students WHERE TRIM(reg_number) = ? LIMIT 1");
    $findLike   = $pdo->prepare("SELECT id FROM students WHERE full_name LIKE ? LIMIT 2");
    $checkPay   = $pdo->prepare("SELECT id, original_amount, paid_amount FROM payments WHERE student_id = ? AND semester = ? AND academic_year = ? LIMIT 1");
    $updPay     = $pdo->prepare("UPDATE payments SET original_amount = ?, paid_amount = ?, amount = ?, status = ?, payment_date = NOW() WHERE id = ?");
    $insPay     = $pdo->prepare("INSERT INTO payments (student_id, original_amount, paid_amount, amount, semester, academic_year, status, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");

    $updated = 0;
    $skipped = [];
    $seen = 0;

    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $content);
    rewind($stream);

    $pdo->beginTransaction();
    try {
        while (($data = fgetcsv($stream, 0, $delim)) !== false) {
            if (count($data) < 2) continue;

            $col0 = trim($data[0] ?? '');
            $col1 = trim($data[1] ?? '');
            $col3 = trim($data[3] ?? '');

            $joined = implode(' ', $data);
            if (stripos($joined, 'Payment Update Template') !== false) continue;
            if (stripos($col0, 'Reg Number') !== false || stripos($col1, 'Full Name') !== false) continue;
            if (stripos($col0, 'Semester') !== false) continue;
            if ($col0 === '' && $col1 === '') continue;

            $seen++;
            $amount = ($col3 === '') ? 0.0 : (float)str_replace(',', '', $col3);

            $student = false;
            if ($col1 !== '') {
                $findByReg->execute([$col1]);
                $student = $findByReg->fetch();
            }
            if (!$student && $col0 !== '') {
                $findByName->execute([$col0]);
                $student = $findByName->fetch();
            }
            if (!$student && $col0 !== '') {
                $findLike->execute(['%' . $col0 . '%']);
                $matches = $findLike->fetchAll();
                if (count($matches) === 1) $student = $matches[0];
            }

            if (!$student) {
                $skipped[] = $col0 ?: $col1;
                continue;
            }

            $checkPay->execute([$student['id'], $semester, $academic_year]);
            $existing = $checkPay->fetch();

            if ($existing) {
                $new_bill    = $amount > 0 ? $amount : (float)$existing['original_amount'];
                $new_paid    = (float)$existing['paid_amount'];
                $new_balance = $new_bill - $new_paid;
                $new_status  = $new_balance <= 0 ? 'paid' : 'pending';
                $updPay->execute([$new_bill, $new_paid, $new_balance, $new_status, $existing['id']]);
            } else {
                $new_bill    = $amount;
                $new_paid    = 0;
                $new_balance = $new_bill;
                $new_status  = $new_balance <= 0 ? 'paid' : 'pending';
                $insPay->execute([$student['id'], $new_bill, $new_paid, $new_balance, $semester, $academic_year, $new_status]);
            }

            // Notify with the BILL amount
            triggerPaymentNotification($pdo, $student['id'], $new_status, $new_bill);
            $updated++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('CSV payment upload error: ' . $e->getMessage());
        $_SESSION['message'] = 'Upload failed: ' . $e->getMessage();
        $_SESSION['message_type'] = 'danger';
        fclose($stream);
        header('Location: manage_payments.php');
        exit();
    }
    fclose($stream);

    $msg = "$updated student(s) updated for Semester $semester, $academic_year. ($seen rows read)";
    if ($skipped) {
        $msg .= ' Not found: ' . htmlspecialchars(implode(', ', array_slice($skipped, 0, 5)));
    }
    $_SESSION['message'] = $msg;
    $_SESSION['message_type'] = $updated > 0 ? 'success' : 'danger';
    header('Location: manage_payments.php');
    exit();
}
?>
