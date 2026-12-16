<?php
// ============================================
// LEAVE SHEET - Download/Print
// ============================================

require_once 'config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'matron' && $_SESSION['role'] != 'patron' && $_SESSION['role'] != 'admin')) {
    header('Location: login.php');
    exit();
}

// Determine which role is viewing
$role = $_SESSION['role'];
$gender_filter = ($role == 'matron') ? 'female' : (($role == 'patron') ? 'male' : 'all');

// Get approved leave requests based on role
$query = "
    SELECT l.*, s.full_name, s.reg_number, s.phone,
           r.room_number, r.floor
    FROM leave_requests l
    JOIN students s ON l.student_id = s.id
    LEFT JOIN rooms r ON s.room_id = r.id
    WHERE l.status = 'approved' 
    AND l.leave_type = 'holiday'
";

if($role == 'matron') {
    $query .= " AND s.gender = 'female'";
} elseif($role == 'patron') {
    $query .= " AND s.gender = 'male'";
}

$query .= " ORDER BY l.approved_date DESC";

$approved_leaves = $pdo->prepare($query);
$approved_leaves->execute();
$leaves = $approved_leaves->fetchAll();

$total = count($leaves);
$role_label = ($role == 'matron') ? 'Matron (Girls)' : (($role == 'patron') ? 'Patron (Boys)' : 'All');

// If download=pdf is set, generate PDF (using simple HTML for now)
$download_pdf = isset($_GET['download']) && $_GET['download'] == 'pdf';

if($download_pdf) {
    // Force download as HTML/PDF
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="leave_sheet_' . date('Y-m-d') . '.pdf"');
    // For now, just output HTML that browsers can print to PDF
}

// Check if print mode
$is_print = isset($_GET['print']) || $download_pdf;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Holiday Leave Sheet - <?php echo $role_label; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background: <?php echo $is_print ? 'white' : '#f4f6f9'; ?>;
            padding: <?php echo $is_print ? '10px' : '20px'; ?>;
        }
        .sheet-container { max-width: 1100px; margin: 0 auto; }
        .header { 
            text-align: center; 
            margin-bottom: 25px; 
            padding-bottom: 15px; 
            border-bottom: 3px solid #6c5ce7;
        }
        .header h1 { font-size: 28px; color: #2D0A6B; }
        .header p { color: #6c7293; font-size: 14px; }
        .header .badge { 
            display: inline-block; 
            padding: 5px 15px; 
            border-radius: 20px; 
            background: #fdcb6e; 
            color: #333; 
            font-size: 12px;
            font-weight: 600;
        }
        
        table { 
            width: 100%; 
            border-collapse: collapse; 
            font-size: 14px;
            background: white;
        }
        th { 
            background: #6c5ce7; 
            color: white; 
            padding: 12px; 
            text-align: left; 
        }
        td { 
            padding: 10px; 
            border-bottom: 1px solid #e9ecef; 
        }
        tr:hover { background: #f8f9fa; }
        .empty-field { 
            color: #e94560; 
            font-weight: 700; 
            font-size: 16px; 
        }
        .footer { 
            margin-top: 30px; 
            padding-top: 15px; 
            border-top: 2px solid #e9ecef; 
            text-align: center; 
            font-size: 12px; 
            color: #6c7293; 
        }
        
        .action-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 15px;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        .btn-print { background: #6c5ce7; color: white; }
        .btn-print:hover { background: #5a4bd1; }
        .btn-pdf { background: #e94560; color: white; }
        .btn-pdf:hover { background: #c82333; }
        .btn-back { background: #6c757d; color: white; }
        .btn-back:hover { background: #5a6268; }
        
        .instructions-box {
            margin-top: 20px;
            padding: 14px 20px;
            background: #f8f9fa;
            border-radius: 12px;
            border-left: 4px solid #6c5ce7;
        }
        .instructions-box p { font-size: 14px; line-height: 1.8; color: #333; }
        
        @media print {
            .action-bar { display: none !important; }
            body { padding: 10px; background: white; }
            th { background: #6c5ce7 !important; color: white !important; }
            .header .badge { background: #fdcb6e !important; color: #333 !important; }
        }
    </style>
</head>
<body>
<div class="sheet-container">
    <?php if(!$is_print): ?>
    <div class="action-bar">
        <div>
            <button class="btn btn-print" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
            <button class="btn btn-pdf" onclick="window.location.href='leave_sheet.php?download=pdf'"><i class="fa-solid fa-file-pdf"></i> Download PDF</button>
        </div>
        <a href="<?php echo ($role == 'matron') ? 'matron/leave_approvals.php' : (($role == 'patron') ? 'patron/leave_approvals.php' : 'admin/dashboard.php'); ?>" class="btn btn-back"><i class="fa-solid fa-arrow-left"></i> Back</a>
    </div>
    <?php endif; ?>

    <div class="header">
        <h1>🏠 Hostel Holiday Leave Sheet</h1>
        <p>Approved Holiday Leave Requests - <?php echo $role_label; ?></p>
        <p><?php echo date('F d, Y'); ?> | Total: <?php echo $total; ?> student(s)</p>
        <span class="badge"><?php echo $total; ?> Approved Holiday Leaves</span>
    </div>

    <div class="instructions-box">
        <p>Fill in <strong>Date Leaving</strong> and <strong>Departure Time</strong> before leaving.</p>
        <p>Upon return, fill in <strong>Date Returning</strong> and <strong>Return Time</strong>.</p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:40px;">#</th>
                <th>Student Name</th>
                <th>Reg Number</th>
                <th>Room</th>
                <th>Destination</th>
                <th style="background:#e94560;color:white;">Date Leaving</th>
                <th style="background:#e94560;color:white;">Departure Time</th>
                <th style="background:#e94560;color:white;">Date Returning</th>
                <th style="background:#e94560;color:white;">Return Time</th>
            </tr>
        </thead>
        <tbody>
            <?php if($total > 0): ?>
                <?php $counter = 1; foreach($leaves as $leave): ?>
                <tr>
                    <td style="text-align:center;"><?php echo $counter++; ?></td>
                    <td><strong><?php echo htmlspecialchars($leave['full_name']); ?></strong></td>
                    <td><?php echo $leave['reg_number']; ?></td>
                    <td><?php echo $leave['room_number'] ?? 'N/A'; ?></td>
                    <td><?php echo htmlspecialchars($leave['destination']); ?></td>
                    <td class="empty-field">______</td>
                    <td class="empty-field">______</td>
                    <td class="empty-field">______</td>
                    <td class="empty-field">______</td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="9" style="text-align:center;padding:40px;">No approved holiday leave requests at this time.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        <p>This sheet must be presented at the gate upon departure and return.</p>
        <p>Hostel Management System | <?php echo date('Y'); ?></p>
    </div>
</div>

<?php if(!$is_print): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"></script>
<?php endif; ?>
</body>
</html>
