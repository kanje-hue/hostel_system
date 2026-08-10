<?php
require_once '../config/database.php';
$payments = $pdo->query("SELECT p.*, s.full_name, s.reg_number FROM payments p JOIN students s ON p.student_id = s.id WHERE p.status = 'pending' ORDER BY p.id DESC")->fetchAll();
echo '<table class="data-table"><thead><tr><th>Student</th><th>Reg Number</th><th>Amount</th><th>Semester</th></tr></thead><tbody>';
foreach($payments as $p) echo '<tr><td>'.htmlspecialchars($p['full_name']).'</td><td>'.$p['reg_number'].'</td><td>TSh '.number_format($p['amount'],0).'</td><td>'.$p['semester'].'</td></tr>';
echo '</tbody></table>';
?>