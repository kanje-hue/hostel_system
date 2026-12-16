<?php
// Auto-protected — session fix
require_once '../config/auth_check.php';
protectPage('student');

$stmt = $pdo->prepare("SELECT s.* FROM students s WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get all payment records
$payments = $pdo->prepare("
    SELECT * FROM payments 
    WHERE student_id = ? 
    ORDER BY academic_year DESC, semester DESC
");
$payments->execute([$student['id']]);
$payments = $payments->fetchAll();

// Get latest payment
$latest = $pdo->prepare("
    SELECT * FROM payments 
    WHERE student_id = ? 
    ORDER BY academic_year DESC, semester DESC LIMIT 1
");
$latest->execute([$student['id']]);
$latest = $latest->fetch();

$stats = [
    'total' => count($payments),
    'paid' => 0,
    'pending' => 0
];
foreach($payments as $p) {
    if($p['status'] == 'paid') $stats['paid']++;
    else $stats['pending']++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payments - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 25px; }
        .stat-box { background: var(--bg-white); border-radius: 16px; padding: 20px; text-align: center; }
        .stat-number { font-size: 32px; font-weight: 800; }
        .payment-card { background: var(--bg-white); border-radius: 16px; padding: 20px; margin-bottom: 15px; border-left: 4px solid #fdcb6e; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .payment-card.paid { border-left-color: #00b894; }
        .payment-card.pending { border-left-color: #fdcb6e; }
        .badge-paid { background: #00b894; color: white; padding: 4px 12px; border-radius: 20px; font-size: 12px; }
        .badge-pending { background: #fdcb6e; color: #333; padding: 4px 12px; border-radius: 20px; font-size: 12px; }
        .payment-year { background: var(--bg-page); padding: 2px 10px; border-radius: 20px; font-size: 12px; color: var(--text-muted); }
        @media (max-width: 768px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
    </style>
    <link rel="stylesheet" href="/hostel_system/assets/css/app_sidebar.css">
</head>
<body>
<div class="dashboard-shell">
    <?php $current_page = 'payments.php'; ?>
    <?php include __DIR__ . '/../includes/app_sidebar.php'; ?>
<div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left"><h1>Payment Status</h1><p>View your payment history</p></div>
                <div class="page-header-actions"><a href="dashboard.php" class="btn-outline">Back</a></div>
            </div>

            <div class="stats-grid">
                <div class="stat-box"><div class="stat-number" style="color:var(--purple-main);"><?php echo $stats['total']; ?></div><div class="stat-label">Total Payments</div></div>
                <div class="stat-box"><div class="stat-number" style="color:#00b894;"><?php echo $stats['paid']; ?></div><div class="stat-label">Paid</div></div>
                <div class="stat-box"><div class="stat-number" style="color:#fdcb6e;"><?php echo $stats['pending']; ?></div><div class="stat-label">Pending</div></div>
            </div>

            <?php if($latest): ?>
            <div class="payment-card <?php echo $latest['status']; ?>">
                <div>
                    <div style="font-size: 12px; color: var(--text-muted);">Latest Payment</div>
                    <div style="font-size: 24px; font-weight: 700;"><?php echo ucfirst($latest['status']); ?></div>
                    <?php if($latest['amount']): ?>
                        <div style="font-size: 16px;">TSh <?php echo number_format($latest['amount'], 0); ?></div>
                    <?php endif; ?>
                    <div style="font-size: 13px; color: var(--text-muted);">
                        Semester <?php echo $latest['semester']; ?> | <?php echo $latest['academic_year']; ?>
                    </div>
                </div>
                <div>
                    <?php if($latest['status'] == 'paid'): ?>
                        <i class="fa-solid fa-check-circle fa-3x" style="color: #00b894;"></i>
                    <?php else: ?>
                        <i class="fa-solid fa-clock fa-3x" style="color: #fdcb6e;"></i>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="payment-card pending"><div><div style="font-size:12px;color:var(--text-muted);">Current Status</div><div style="font-size:24px;font-weight:700;">No Records</div></div></div>
            <?php endif; ?>

            <div style="background:var(--bg-white);border-radius:20px;padding:20px;margin-top:20px;">
                <h3>Payment History</h3>
                <?php if(count($payments) > 0): ?>
                    <div style="overflow-x:auto;">
                        <table class="data-table">
                            <thead><tr><th>Date</th><th>Amount</th><th>Semester</th><th>Academic Year</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach($payments as $p): ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($p['payment_date'])); ?></td>
                                    <td>TSh <?php echo number_format($p['amount'], 0); ?></td>
                                    <td>Semester <?php echo $p['semester']; ?></td>
                                    <td><?php echo $p['academic_year']; ?></td>
                                    <td><span class="badge-<?php echo $p['status']; ?>"><?php echo ucfirst($p['status']); ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:20px;">No payment history found.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<script src="/hostel_system/assets/js/theme.js"></script>
<script src="/hostel_system/assets/js/no-bfcache.js"></script>
    <script src="/hostel_system/assets/js/accordion-sidebar.js"></script>
</body>
</html>
