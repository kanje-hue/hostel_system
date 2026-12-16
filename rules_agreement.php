<?php
// ============================================
// HOSTEL RULES AND REGULATIONS AGREEMENT
// DON BOSCO KILIMANJARO INTERNATIONAL
// ============================================

require_once 'config/database.php';

session_start();

// TEMPORARY: Skip authentication for testing
// if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
//     header('Location: login.php');
//     exit();
// }

// For testing, use a default student ID (modify as needed)
$user_id = $_SESSION['user_id'] ?? 1;

$error = '';
$success = '';

// Get student info
$stmt = $pdo->prepare("
    SELECT s.*, u.is_verified, u.email 
    FROM students s 
    JOIN users u ON s.user_id = u.id 
    WHERE s.user_id = ?
");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

// If no student found, create a temporary one for testing
if(!$student) {
    // Try to get first student
    $stmt = $pdo->prepare("
        SELECT s.*, u.is_verified, u.email 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        LIMIT 1
    ");
    $stmt->execute();
    $student = $stmt->fetch();
    
    if(!$student) {
        // Create a temporary session student
        $_SESSION['user_id'] = 1;
        $_SESSION['role'] = 'student';
        $_SESSION['full_name'] = 'Test Student';
        
        // Get the first student from database
        $stmt = $pdo->query("
            SELECT s.*, u.is_verified, u.email 
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            LIMIT 1
        ");
        $student = $stmt->fetch();
    }
}

// Check if already agreed - skip this check for testing
// if($student['agreed_to_rules'] == 1) {
//     $_SESSION['message'] = 'You have already agreed to the hostel rules.';
//     $_SESSION['message_type'] = 'success';
//     header('Location: student/dashboard.php');
//     exit();
// }

// Handle agreement
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $agree = isset($_POST['agree']) ? 1 : 0;
    $signature = trim($_POST['signature'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    
    if($agree != 1) {
        $error = 'You must agree to the rules and regulations.';
    } elseif(empty($signature) || $signature !== $full_name) {
        $error = 'Your signature must match your full name exactly.';
    } else {
        // Update agreement
        $stmt = $pdo->prepare("UPDATE students SET agreed_to_rules = 1, agreement_date = NOW() WHERE user_id = ?");
        $stmt->execute([$student['user_id']]);
        $success = 'You have successfully agreed to the hostel rules.';
        // For testing, redirect to dashboard
        // header('Location: student/dashboard.php');
        // exit();
    }
}

// Set a default name if not available
$student_name = $student['full_name'] ?? 'Test Student';
$student_reg = $student['reg_number'] ?? 'TEST001';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hostel Rules & Regulations - Don Bosco KIIITEC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/hostel_system/assets/css/growsync.css">
    <style>
        * { font-size: 16px; }
        .page-content { padding: 20px 30px !important; max-width: 100% !important; width: 100% !important; }
        .container { max-width: 100%; margin: 0; padding: 0; width: 100%; }
        
        .page-header {
            text-align: center;
            margin-bottom: 25px;
            padding: 25px 30px;
            background: var(--bg-white);
            border-radius: 16px;
            box-shadow: var(--shadow-card);
        }
        .page-header h1 { 
            font-size: 28px !important; 
            font-weight: 800; 
            color: #1a1a2e !important;
            line-height: 1.3;
        }
        .page-header .subtitle { 
            font-size: 18px !important; 
            color: #555 !important; 
        }
        .page-header .institution {
            font-size: 20px !important;
            font-weight: 700;
            color: #6c5ce7 !important;
            margin-bottom: 5px;
        }
        
        .rules-container {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-card);
        }
        .rules-container h2 {
            font-size: 22px !important;
            font-weight: 700;
            color: #1a1a2e !important;
            padding-bottom: 10px;
            border-bottom: 3px solid var(--purple-main);
            margin-bottom: 20px;
        }
        .rules-container h3 {
            font-size: 20px !important;
            font-weight: 700;
            color: #6c5ce7 !important;
            margin: 25px 0 15px 0;
            padding: 10px 0;
            border-bottom: 2px solid #e9ecef;
        }
        .rules-container h4 {
            font-size: 18px !important;
            font-weight: 600;
            color: #1a1a2e !important;
            margin: 15px 0 10px 0;
        }
        .rules-container p {
            font-size: 16px !important;
            color: #333 !important;
            line-height: 1.8;
            margin-bottom: 8px;
        }
        .rules-container ul {
            margin: 10px 0 15px 25px;
        }
        .rules-container ul li {
            font-size: 16px !important;
            color: #333 !important;
            line-height: 1.8;
            margin-bottom: 5px;
        }
        .rules-container .highlight-box {
            background: var(--purple-pale);
            border-left: 4px solid var(--purple-main);
            padding: 15px 20px;
            border-radius: 8px;
            margin: 15px 0;
        }
        .rules-container .highlight-box p {
            margin: 0;
            font-weight: 500;
        }
        .rules-container .fee-box {
            background: rgba(253,203,110,0.15);
            border: 2px solid #fdcb6e;
            border-radius: 12px;
            padding: 15px 20px;
            margin: 15px 0;
            text-align: center;
        }
        .rules-container .fee-box .amount {
            font-size: 28px !important;
            font-weight: 800;
            color: #6c5ce7;
        }
        
        .declaration-box {
            background: var(--bg-page);
            border-radius: 16px;
            padding: 20px;
            margin: 20px 0;
        }
        .declaration-item {
            display: flex;
            gap: 12px;
            margin-bottom: 10px;
            padding: 10px 14px;
            background: var(--bg-white);
            border-radius: 8px;
        }
        .declaration-item i {
            color: var(--purple-main);
            font-size: 18px;
            margin-top: 2px;
        }
        .declaration-item .text {
            font-size: 16px !important;
            color: #333 !important;
        }
        
        .signature-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 15px;
        }
        .signature-input {
            font-family: 'Courier New', monospace;
            font-size: 18px;
            letter-spacing: 1px;
            text-transform: uppercase;
        }
        .signature-match {
            font-size: 14px;
            margin-top: 4px;
            font-weight: 600;
        }
        .signature-match.match { color: #00b894; }
        .signature-match.no-match { color: #e94560; }
        
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 16px !important;
            color: #1a1a2e !important;
        }
        .form-group input[type="text"] {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid var(--border-color);
            border-radius: 12px;
            background: var(--bg-page);
            color: #1a1a2e !important;
            font-size: 16px !important;
            transition: all 0.3s;
        }
        .form-group input[type="text"]:focus {
            border-color: var(--purple-main);
            outline: none;
            box-shadow: 0 0 0 4px rgba(123,63,228,0.1);
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            background: var(--bg-page);
            border-radius: 10px;
            border: 2px solid var(--border-color);
        }
        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        .checkbox-group label {
            cursor: pointer;
            font-weight: 500;
            font-size: 16px !important;
            color: #1a1a2e !important;
        }
        
        .btn-agree {
            width: 100%;
            padding: 18px;
            background: var(--grad-dark);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 18px !important;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-agree:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(123,63,228,0.3);
        }
        .btn-agree:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }
        
        .back-link {
            text-align: center;
            margin-top: 18px;
        }
        .back-link a {
            color: var(--purple-main);
            text-decoration: none;
            font-weight: 600;
            font-size: 16px !important;
        }
        .back-link a:hover { text-decoration: underline; }
        
        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        .step {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 600;
        }
        .step .num {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
        }
        .step.done .num { background: #00b894; color: white; }
        .step.active .num { background: var(--purple-main); color: white; }
        .step.pending .num { background: var(--bg-page); color: var(--text-muted); }
        
        .error-message {
            background: rgba(233,69,96,0.1);
            color: #e94560;
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #e94560;
            font-size: 16px !important;
        }
        .success-message {
            background: rgba(0,184,148,0.1);
            color: #00b894;
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #00b894;
            font-size: 16px !important;
        }
        
        .print-btn {
            background: #6c757d;
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            border: none;
            cursor: pointer;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .print-btn:hover { background: #5a6268; }
        
        .test-banner {
            background: rgba(253,203,110,0.2);
            border: 2px solid #fdcb6e;
            border-radius: 12px;
            padding: 12px 20px;
            margin-bottom: 20px;
            text-align: center;
            font-size: 16px !important;
            color: #856404;
        }
        .test-banner strong { color: #6c5ce7; }
        
        @media print {
            .sidebar, .topbar, .page-header-actions, .theme-toggle, .btn-agree, .back-link, .print-btn, .step-indicator, .checkbox-group, .signature-row, .form-group, .test-banner {
                display: none !important;
            }
            .page-content { padding: 0 !important; }
            .rules-container { box-shadow: none; border: 1px solid #ddd; }
        }
        @media (max-width: 768px) {
            .signature-row { grid-template-columns: 1fr; }
            .page-content { padding: 15px !important; }
            .step-indicator { flex-direction: column; align-items: center; }
            .step { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar"><?php /* sidebar */ ?></aside>
    <div class="main-content">
        <header class="topbar"><?php /* topbar */ ?></header>
        <main class="page-content">
            <div class="container">
                <!-- TEST MODE BANNER -->
                <div class="test-banner">
                    <i class="fa-solid fa-flask"></i> 
                    <strong>TEST MODE:</strong> Authentication is temporarily disabled for testing. 
                    You are viewing as: <strong><?php echo htmlspecialchars($student_name); ?></strong> (<?php echo $student_reg; ?>)
                </div>

                <div class="page-header">
                    <div class="institution"><h1> DON BOSCO KILIMANJARO 
                        INTERNATIONAL FOR TELECOMMUNICATIONS, ELECTRONICS AND COMPUTERS</h1>
                    </div>
                    <h1>HOSTEL RULES AND REGULATIONS</h1>
                    <p class="subtitle">Please read all rules carefully before agreeing</p>
                    <div style="margin-top:10px;">
                        <button class="print-btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Rules</button>
                    </div>
                </div>

                <div class="step-indicator">
                    <div class="step done"><span class="num">✓</span> Profile</div>
                    <div class="step done"><span class="num">✓</span> Verify</div>
                    <div class="step active"><span class="num">3</span> Rules</div>
                    <div class="step pending"><span class="num">4</span> Book</div>
                </div>

                <?php if($error): ?>
                    <div class="error-message"><i class="fa-solid fa-exclamation-circle"></i> <?php echo $error; ?></div>
                <?php endif; ?>

                <?php if($success): ?>
                    <div class="success-message"><i class="fa-solid fa-check-circle"></i> <?php echo $success; ?></div>
                <?php endif; ?>

                <div class="rules-container">
                    <h2> Introduction</h2>
                    <p>Don Bosco Kilimanjaro International for Telecommunications, Electronics and Computers offers hostel facility to students studying in the college to enable them to carry out their academic tasks efficiently.</p>
                    <p>The rules are framed so that students can stay in the hostel comfortably in a conducive environment for a healthy living. The rules are also meant to protect the hostel property and respect for every inmate in the hostel is maintained.</p>
                    <p>The aim of the hostel is to make it a home away from home. The serene ambience with the main focus on studies and to bring out latent qualities of the students by promoting sports, cultural activities and interpersonal development.</p>

                    <div class="highlight-box">
                        <p><strong>i)</strong> To provide congenial atmosphere and to maintain discipline the allotment of the hostel accommodation is provisional subject to the satisfactory academic performance and discipline of the student.</p>
                        <p><strong>ii)</strong> The first appraisal of the student about the academic performance & discipline will be made from time to time after his admission to the Hostel. If the student is not up to the expectation, he will be given a warning. If the student does not improve in spite of the first and second warning, he will be expelled from the hostel.</p>
                        <p><strong>iii)</strong> The student whether leaving the hostel on his own or expelled from the Hostel in the midst of the session will not be entitled for any refund / claim for the hostel money.</p>
                        <p><strong>iv)</strong> The allotment of the hostel accommodation is valid only for one semester, ending on the last day of your regular examinations.</p>
                        <p><strong>v)</strong> A fresh application is to be made for the new semester. The allotment of the hostel accommodation in one semester does not guarantee accommodation in the successive academic semester.</p>
                    </div>

                    <h3> Admission Procedure</h3>
                    <ul>
                        <li>A student must first get admission to the college.</li>
                        <li>Application form with the college rubber stamp duly filled and one passport size photograph is to be submitted to the warden.</li>
                        <li>The hostel admission form has to be endorsed by the Warden.</li>
                        <li>Room inventory should be filled during check in and check out by the students in the hostel.</li>
                        <li>Students have to re-apply for hostel accommodation every Semester.</li>
                        <li>The duration of the admission is from the starting date of class to ending date of exams. After examination every student must vacate the hostel.</li>
                        <li>Medical report from a Government Hospital is required.</li>
                    </ul>

                    <div class="fee-box">
                        <p style="font-weight:600; font-size:18px !important;"> Hostel Fee</p>
                        <p>Tsh. <span class="amount">400,000</span> per academic year</p>
                        <p style="font-size:14px !important; color:#555;">Payable at the beginning of every semester (Tsh. 200,000 + 200,000)</p>
                        <hr style="margin:10px 0; border-color: #e9ecef;">
                        <p style="font-size:14px !important; color:#555;">
                            <strong>Bank Details:</strong><br>
                            Account Name: Don - Bosco KIIITEC Hostel<br>
                            Account Number: 015C636607702<br>
                            Bank: CRDB, Branch: Arusha
                        </p>
                    </div>

                    <h3> General Discipline, Conduct and Behavior</h3>
                    
                    <h4>1. Admission</h4>
                    <ul>
                        <li>A student must first gets admitted to the college program.</li>
                        <li>Students who join the hostel will not be permitted to vacate until they complete the academic year.</li>
                        <li>Any student who is removed from the college will automatically cease to be member of the hostel.</li>
                    </ul>

                    <h4>2. General personal requirements</h4>
                    <p>Hostelers must have sufficient sets of clothes, mattress, bedsheets, pillow and pillow cases, mosquito net, bucket, mug and toilet articles.</p>

                    <h4>3. Facilities</h4>
                    <p><strong>(a) Rooms</strong></p>
                    <ul>
                        <li>The hostel will be accommodated in a shared room and provided with bed, cupboard, study table and chair.</li>
                        <li>Rooms once allotted to the student for an academic year, will not be changed.</li>
                        <li>Students should not paste any posters/pictures, etc., on the walls and doors, windows and shelves.</li>
                        <li>Room's keys are to be submitted to the warden on leaving the hostel for either short or long leave.</li>
                    </ul>
                    <p><strong>(b) Television</strong></p>
                    <ul>
                        <li>The Television is for news and other group entertainment such as movies and sports.</li>
                    </ul>

                    <h4>4. Electrical system</h4>
                    <ul>
                        <li>All lights in the room should be switched off when not in use.</li>
                        <li>Students should not tamper with any of the electrical and other permanent fittings in the room and any loss or damage shall be recovered from the occupants. Unauthorized used of electrical appliances will lead to expulsion of the student from the hostel.</li>
                    </ul>

                    <h4>5. Permission and Visitors</h4>
                    <p><strong>(a) Permission</strong></p>
                    <ul>
                        <li>The main gate will remain closed from 8.00 pm.</li>
                        <li>Hosteller should not be in the room during class hours.</li>
                        <li>In case of illness, inform the warden is required to remain in the hostel.</li>
                        <li>During class hours the hostel will remain closed.</li>
                        <li>Hostelers are generally discourage to stay out of the hostel during weekend and short holidays. However, in extraordinary circumstances, if they wish to stay out of the hostel, their parents or guardians must call the warden from the phone number registered with the college/hostel at the time of admission. Request from non-registered phone numbers will not be entertained. If one does so without permission he is considered as self-expulsion from the hostel.</li>
                        <li>For any permission a form has to be filled and authorized by the warden. No verbal or phone call permission will be entertained. (Form is available with the warden).</li>
                        <li>On Sundays and Holidays, hostellers may go out from 7.00 – 6.00 pm.</li>
                    </ul>
                    <p><strong>(b) Guests and visitors</strong></p>
                    <ul>
                        <li>Day scholars are not permitted in the hostel and its premises.</li>
                        <li>Any hostelier found with non-hosteller in the hostel rooms and its premises, action will be taken against him.</li>
                        <li>Hosteler may meet the visitor on Saturdays only from 9.00 am – 6.00 pm.</li>
                    </ul>

                    <h4>6. Silence</h4>
                    <ul>
                        <li>Silence is to be maintained at all times in the hostel buildings to allow inmates for personal serious study.</li>
                        <li>Loud music is not permitted in the rooms, if you need to relax with music, kindly use earphones.</li>
                    </ul>

                    <h4>7. Programs</h4>
                    <ul>
                        <li>A variety of program will be organized for the hostellers. They are required to take part in all activities (development, value education, sports etc.)</li>
                        <li>Students are encouraged to participate in religious activities organized by the hostel management.</li>
                    </ul>

                    <h4>8. Cleanliness</h4>
                    <ul>
                        <li>Keep the rooms, corridors and the environment always clean and tidy.</li>
                        <li>Use the dustbins to dispose of any waste papers, soft drink bottles etc. Do not throw away anything out side from the windows.</li>
                        <li>When required hostellers will be asked for general work.</li>
                        <li>Washing of clothes will be done outside the building in the specified areas.</li>
                    </ul>

                    <h4>9. Personal belongings</h4>
                    <ul>
                        <li>Every hostelier is responsible for his/her personal belongings and the hostel management will not be held responsible for any theft. Hostelers are advised to keep their money and valuables securely locked.</li>
                    </ul>

                    <h4>10. Hostel Properties</h4>
                    <ul>
                        <li>Students are expected to take care of the hostel properties and help in keeping the premises neat and clean. Disfiguring of walls, doors or breaking the furniture is a breach of discipline and will not be tolerated.</li>
                    </ul>

                    <h4>11. Substance abuse</h4>
                    <ul>
                        <li>Smoking, alcoholic drinks and drugs are forbidden within and outside the campus.</li>
                    </ul>

                    <h4>12. Security</h4>
                    <ul>
                        <li>The college premises is guarded by fierce dogs at night.</li>
                        <li>The dogs will be out from 10.00 pm – 5.30 am. Therefore, hostellers, should remained within the hostel building.</li>
                    </ul>

                    <h4>13. Closing of the hostel</h4>
                    <ul>
                        <li>The Hostel will be closed when the college is closed either for short term or end of the term.</li>
                        <li>Every hosteller has to fill the hostel clearance form before leaving the hostel for holiday and submit it to the warden.</li>
                    </ul>

                    <h3> Special Request to Parents/Guardians</h3>
                    <ul>
                        <li>Parents are specially requested to contact the college authorities periodically to get first-hand information about the attendance, academic progress, conduct, etc., of their wards.</li>
                        <li>Parents are reminded that they are not absolved of their responsibility in the education of their children once their daughters/sons are admitted to the college. They should follow the students' progress in studies and her/his general conduct in and outside the college. Their co-operation is solicited specially to ensure regular attendance of classes.</li>
                    </ul>
                </div>

                <!-- Declaration Form -->
                <div class="rules-container">
                    <h2><i class="fa-solid fa-file-signature"></i> Declaration and Agreement</h2>
                    
                    <div class="declaration-box">
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div class="text">I have carefully read and understood all the rules and regulations of Don Bosco Kilimanjaro International Hostel.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div class="text">I agree to abide by all rules and regulations and subsequent changes/directions as laid down by the management.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div class="text">I understand that action can be taken against me if I do not abide by the rules and regulations of the hostel.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div class="text">I understand that if I leave the hostel either on my own or am expelled in the midst of the semester, I will not be entitled to claim any refund.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div class="text">I certify that all information provided in my application is true to the best of my knowledge and belief.</div>
                        </div>
                        <div class="declaration-item">
                            <i class="fa-solid fa-check-circle"></i>
                            <div class="text">I understand that in case of any natural calamities, the management will not be responsible for any losses and damages.</div>
                        </div>
                    </div>

                    <form method="POST">
                        <div class="form-group">
                            <div class="checkbox-group">
                                <input type="checkbox" name="agree" value="1" id="agreeCheckbox" required>
                                <label for="agreeCheckbox">I hereby confirm that I have read, understood, and agree to abide by all the rules and regulations mentioned above.</label>
                            </div>
                        </div>

                        <div class="signature-row">
                            <div class="form-group">
                                <label>Full Name (as signature) <span class="required">*</span></label>
                                <input type="text" name="full_name" id="fullName" class="signature-input" 
                                       value="<?php echo htmlspecialchars($student_name); ?>" 
                                       placeholder="Type your full name" required>
                            </div>
                            <div class="form-group">
                                <label>Confirm Signature <span class="required">*</span></label>
                                <input type="text" name="signature" id="signature" class="signature-input" 
                                       placeholder="Re-type your full name to confirm" required>
                                <div id="signatureMatch" class="signature-match"></div>
                            </div>
                        </div>

                        <button type="submit" class="btn-agree" id="submitBtn" disabled>
                            <i class="fa-solid fa-check-double"></i> I Agree and Continue
                        </button>
                    </form>
                </div>

                <div class="back-link">
                    <a href="student/dashboard.php"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
// Signature match
const fullName = document.getElementById('fullName');
const signature = document.getElementById('signature');
const signatureMatch = document.getElementById('signatureMatch');
const submitBtn = document.getElementById('submitBtn');
const agreeCheckbox = document.getElementById('agreeCheckbox');

function checkMatch() {
    const agreeChecked = agreeCheckbox ? agreeCheckbox.checked : false;
    const nameVal = fullName ? fullName.value.trim() : '';
    const sigVal = signature ? signature.value.trim() : '';
    
    if (sigVal.length > 0 && nameVal.length > 0 && agreeChecked) {
        if (sigVal === nameVal) {
            signatureMatch.textContent = '✓ Signatures match!';
            signatureMatch.className = 'signature-match match';
            submitBtn.disabled = false;
        } else {
            signatureMatch.textContent = '✗ Signatures do not match';
            signatureMatch.className = 'signature-match no-match';
            submitBtn.disabled = true;
        }
    } else {
        if (!agreeChecked) {
            signatureMatch.textContent = 'Please agree to the declaration first';
        } else {
            signatureMatch.textContent = '';
        }
        submitBtn.disabled = true;
    }
}

fullName.addEventListener('keyup', checkMatch);
signature.addEventListener('keyup', checkMatch);
agreeCheckbox.addEventListener('change', checkMatch);

setTimeout(checkMatch, 100);
</script>

<script src="/hostel_system/assets/js/theme.js"></script>
</body>
</html>
