<?php
require_once '../config/database.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../login.php');
    exit();
}

// Get student details
$stmt = $pdo->prepare("SELECT s.*, u.username FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

$error = '';
$success = '';

// Check if already agreed
$already_agreed = $student['agreed_to_rules'] == 1;

// Get hostel rules
$rules = $pdo->query("SELECT * FROM hostel_rules WHERE is_active = 1 ORDER BY rule_order")->fetchAll();

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $agree = isset($_POST['agree']) ? 1 : 0;
    $signature = trim($_POST['signature']);
    $full_name = trim($_POST['full_name']);
    
    if($agree != 1) {
        $error = 'You must agree to the rules and regulations to proceed.';
    } elseif(empty($signature) || $signature !== $full_name) {
        $error = 'Your signature must match your full name exactly.';
    } else {
        // Update agreement status
        $stmt = $pdo->prepare("UPDATE students SET agreed_to_rules = 1, agreement_date = NOW() WHERE id = ?");
        $stmt->execute([$student['id']]);
        $_SESSION['message'] = 'You have successfully agreed to the hostel rules. You can now proceed with your application.';
        header('Location: reapply.php');
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Hostel Rules and Regulations - HostelMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        .rules-container {
            background: var(--bg-white);
            border-radius: 24px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-card);
        }
        .rule-item {
            padding: 15px;
            margin-bottom: 15px;
            background: var(--bg-page);
            border-radius: 16px;
            border-left: 4px solid var(--purple-main);
        }
        .rule-title {
            font-weight: 700;
            font-size: 16px;
            margin-bottom: 8px;
        }
        .agreement-section {
            background: var(--bg-page);
            border-radius: 16px;
            padding: 20px;
            margin-top: 20px;
        }
        .declaration-item {
            display: flex;
            gap: 12px;
            margin-bottom: 15px;
            padding: 10px;
            background: var(--bg-white);
            border-radius: 12px;
        }
        .declaration-item i {
            color: var(--purple-main);
            font-size: 18px;
        }
        .signature-input {
            font-family: 'Courier New', monospace;
            font-size: 18px;
            letter-spacing: 1px;
        }
        .print-btn {
            background: #6c757d;
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            border: none;
            cursor: pointer;
            margin-bottom: 20px;
        }
        @media print {
            .sidebar, .topbar, .theme-toggle, .page-header-actions, .btn-primary, .print-btn, .action-buttons {
                display: none !important;
            }
            .main-content { margin-left: 0; }
            .rules-container { box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Hostel Rules and Regulations</h1>
                    <p>Please read all rules carefully before proceeding with your application</p>
                </div>
                <div class="page-header-actions">
                    <button class="print-btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Rules</button>
                    <a href="dashboard.php" class="btn-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
                </div>
            </div>

            <?php if($already_agreed): ?>
                <div class="alert alert-success">
                    <i class="fa-solid fa-check-circle"></i> You have already agreed to the hostel rules. 
                    <a href="reapply.php">Proceed to application →</a>
                </div>
            <?php endif; ?>

            <div class="rules-container">
                <h2><i class="fa-solid fa-gavel"></i> Hostel Rules and Regulations</h2>
                <p style="margin-bottom: 25px; color: var(--text-muted);">All residents must strictly adhere to the following rules:</p>

                <?php foreach($rules as $rule): ?>
                <div class="rule-item">
                    <div class="rule-title"><?php echo $rule['rule_order']; ?>. <?php echo htmlspecialchars($rule['rule_title']); ?></div>
                    <div class="rule-content"><?php echo nl2br(htmlspecialchars($rule['rule_content'])); ?></div>
                </div>
                <?php endforeach; ?>

                <div class="agreement-section">
                    <h3><i class="fa-solid fa-file-signature"></i> Declaration and Agreement</h3>
                    
                    <div class="declaration-item">
                        <i class="fa-solid fa-check-circle"></i>
                        <div>I have carefully read and understood all the rules and regulations of the hostel. I will follow rules and regulations and subsequent changes/directions if any as laid down by the management.</div>
                    </div>
                    
                    <div class="declaration-item">
                        <i class="fa-solid fa-check-circle"></i>
                        <div>I understand that a suitable action can be taken against me if I do not abide by the rules and regulations of the hostel. If I leave the hostel either on my own or I am expelled from the hostel in the midst of the semester, I will not be entitled to claim any refund.</div>
                    </div>
                    
                    <div class="declaration-item">
                        <i class="fa-solid fa-check-circle"></i>
                        <div>I certify that the information provided in my application is true to the best of my knowledge and belief. I further declare that anything happen to me or any kind of mishaps occur outside/inside of the hostel due to my negligence/fault, the hostel authority will not be responsible for that.</div>
                    </div>
                    
                    <div class="declaration-item">
                        <i class="fa-solid fa-check-circle"></i>
                        <div>I understand that in case of any natural calamities, the management will not be responsible for any losses and damages.</div>
                    </div>

                    <?php if(!$already_agreed): ?>
                    <form method="POST" style="margin-top: 25px;">
                        <div class="form-group" style="margin-bottom: 20px;">
                            <label><i class="fa-solid fa-check-square"></i> I agree to the above rules and regulations</label>
                            <div class="checkbox-group" style="margin-top: 10px;">
                                <input type="checkbox" name="agree" value="1" id="agreeCheckbox" required style="width: 20px; height: 20px; margin-right: 10px;">
                                <label for="agreeCheckbox" style="font-weight: normal;">I hereby confirm that I have read, understood, and agree to abide by all the rules and regulations mentioned above.</label>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 20px;">
                            <label>Full Name (as signature) *</label>
                            <input type="text" name="full_name" id="fullName" class="form-control signature-input" 
                                   style="width: 100%; padding: 12px; border-radius: 12px;" 
                                   placeholder="Type your full name as signature" required>
                            <small class="text-muted">Your typed name serves as your electronic signature.</small>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 20px;">
                            <label>Confirm Signature *</label>
                            <input type="text" name="signature" id="signature" class="form-control signature-input" 
                                   style="width: 100%; padding: 12px; border-radius: 12px;" 
                                   placeholder="Re-type your full name to confirm" required>
                            <div id="signatureMatch" style="font-size: 12px; margin-top: 5px;"></div>
                        </div>
                        
                        <div class="action-buttons" style="display: flex; gap: 15px; justify-content: flex-end;">
                            <button type="button" class="btn-outline" onclick="history.back()">Cancel</button>
                            <button type="submit" class="btn-primary" id="submitBtn" disabled>
                                <i class="fa-solid fa-check-double"></i> I Agree and Continue
                            </button>
                        </div>
                    </form>
                    <?php else: ?>
                        <div class="alert alert-success" style="margin-top: 20px;">
                            <i class="fa-solid fa-check-circle"></i> You have already agreed to the rules on <?php echo date('F j, Y', strtotime($student['agreement_date'])); ?>.
                            <a href="reapply.php">Proceed to application →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
const fullName = document.getElementById('fullName');
const signature = document.getElementById('signature');
const signatureMatch = document.getElementById('signatureMatch');
const submitBtn = document.getElementById('submitBtn');

function checkMatch() {
    if(signature.value.length > 0 && fullName.value.length > 0) {
        if(signature.value === fullName.value) {
            signatureMatch.innerHTML = '✓ Signatures match!';
            signatureMatch.style.color = '#00b894';
            submitBtn.disabled = false;
        } else {
            signatureMatch.innerHTML = '✗ Signatures do not match';
            signatureMatch.style.color = '#e94560';
            submitBtn.disabled = true;
        }
    } else {
        signatureMatch.innerHTML = '';
        submitBtn.disabled = true;
    }
}

fullName.addEventListener('keyup', checkMatch);
signature.addEventListener('keyup', checkMatch);
</script>
</body>
</html>