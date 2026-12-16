<?php
// ============================================
// AUTHENTICATION FUNCTIONS
// ============================================

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/sms_service.php';
require_once __DIR__ . '/../config/constants.php';

class Auth {
    
    // ============================================
    // USER TYPE DETECTION
    // ============================================
    
    public static function detectUserType($identifier) {
        $identifier = trim($identifier);
        
        if (strpos(strtoupper($identifier), STAFF_ID_PREFIX) === 0) {
            return 'staff';
        }
        
        if (strtolower($identifier) === 'admin' || filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return 'admin';
        }
        
        if (strpos($identifier, '|') !== false || strpos(strtoupper($identifier), STUDENT_ID_PREFIX) === 0) {
            return 'student';
        }
        
        return 'student';
    }
    
    // ============================================
    // STUDENT AUTHENTICATION
    // ============================================
    
    public static function authenticateStudent($pdo, $identifier) {
        $identifier = trim($identifier);
        $name = '';
        $id = '';
        $auth_identifier = '';
        
        if (strpos($identifier, '|') !== false) {
            list($name, $id) = explode('|', $identifier, 2);
            $name = trim($name);
            $id = trim($id);
            $auth_identifier = strtolower($name) . '|' . $id;
        } else {
            $id = trim($identifier);
            $auth_identifier = $id;
        }
        
        // Check in uploaded_students (pending registration)
        $stmt = $pdo->prepare("
            SELECT * FROM uploaded_students 
            WHERE auth_identifier = ? AND is_claimed = 0
        ");
        $stmt->execute([$auth_identifier]);
        $student = $stmt->fetch();
        
        if ($student) {
            return [
                'status' => 'pending_creation',
                'student' => $student,
                'message' => 'Student found. Please create your account.'
            ];
        }
        
        // Try by student_id only
        if (!empty($id)) {
            $stmt = $pdo->prepare("
                SELECT * FROM uploaded_students 
                WHERE student_id = ? AND is_claimed = 0
            ");
            $stmt->execute([$id]);
            $student = $stmt->fetch();
            if ($student) {
                return [
                    'status' => 'pending_creation',
                    'student' => $student,
                    'message' => 'Student found. Please create your account.'
                ];
            }
        }
        
        // Check if already registered
        $stmt = $pdo->prepare("
            SELECT s.*, u.id as user_id, u.is_email_verified, u.is_phone_verified, u.verification_status
            FROM students s
            JOIN users u ON s.user_id = u.id
            WHERE s.auth_id = ? OR s.auth_id = ?
        ");
        $stmt->execute([$auth_identifier, $id]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            return [
                'status' => 'exists',
                'student' => $existing,
                'message' => 'Account already exists. Please login with your password.'
            ];
        }
        
        // Check if already claimed
        $stmt = $pdo->prepare("
            SELECT * FROM uploaded_students 
            WHERE auth_identifier = ? AND is_claimed = 1
        ");
        $stmt->execute([$auth_identifier]);
        $claimed = $stmt->fetch();
        
        if ($claimed) {
            return [
                'status' => 'already_claimed',
                'student' => $claimed,
                'message' => 'This student already created an account. Please login with your password.'
            ];
        }
        
        return [
            'status' => 'not_found',
            'message' => 'Student not found. Please check your Name and ID, or contact administration.'
        ];
    }
    
    // ============================================
    // STAFF AUTHENTICATION
    // ============================================
    
    public static function authenticateStaff($pdo, $staffId) {
        $staffId = trim($staffId);
        
        $stmt = $pdo->prepare("
            SELECT s.*, u.id as user_id, u.username, u.password, u.role
            FROM staff s
            JOIN users u ON s.user_id = u.id
            WHERE s.staff_id = ?
        ");
        $stmt->execute([$staffId]);
        return $stmt->fetch();
    }
    
    // ============================================
    // ADMIN AUTHENTICATION
    // ============================================
    
    public static function authenticateAdmin($pdo, $identifier) {
        $identifier = trim($identifier);
        
        $stmt = $pdo->prepare("
            SELECT * FROM users 
            WHERE (username = ? OR email = ?) AND role = 'admin'
        ");
        $stmt->execute([$identifier, $identifier]);
        return $stmt->fetch();
    }
    
    // ============================================
    // STUDENT LOGIN BY EMAIL OR PHONE
    // ============================================

    /**
     * Find a student (and their user row) by email OR phone.
     * Returns ['status' => 'exists'|'not_found', 'student' => [...], 'user' => [...]]
     */
    public static function authenticateStudentByContact($pdo, $identifier) {
        $identifier = trim($identifier);

        // Phone normalisation: keep digits + leading +
        $phone_candidate = preg_replace('/[^0-9+]/', '', $identifier);

        $sql = "SELECT s.*, u.id AS user_id, u.email AS user_email, u.phone AS user_phone,
                       u.password, u.verification_status, u.is_email_verified, u.is_phone_verified,
                       u.is_verified, u.role
                FROM students s
                JOIN users u ON s.user_id = u.id
                WHERE u.role = 'student'
                  AND (LOWER(u.email) = LOWER(?) OR u.phone = ? OR u.phone = ?)
                LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$identifier, $identifier, $phone_candidate]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['status' => 'not_found', 'message' => 'No student account found with that email or phone.'];
        }

        return [
            'status'  => 'exists',
            'student' => $row,
            'user'    => [
                'id'                  => $row['user_id'],
                'email'               => $row['user_email'],
                'phone'               => $row['user_phone'],
                'password'            => $row['password'],
                'verification_status' => $row['verification_status'],
                'is_email_verified'   => $row['is_email_verified'],
                'is_phone_verified'   => $row['is_phone_verified'],
                'is_verified'         => $row['is_verified'],
                'role'                => $row['role'],
            ],
            'message' => 'Account found.',
        ];
    }

    // ============================================
    // STUDENT REGISTRATION
    // ============================================
    
    public static function registerStudent($pdo, $data) {
        try {
            $pdo->beginTransaction();
            
            // Check in uploaded_students
            $stmt = $pdo->prepare("
                SELECT * FROM uploaded_students 
                WHERE auth_identifier = ? AND is_claimed = 0
            ");
            $stmt->execute([$data['auth_identifier']]);
            $uploaded = $stmt->fetch();
            
            if (!$uploaded) {
                return ['success' => false, 'message' => 'Student data not found or already claimed.'];
            }
            
            // Check if user already exists — be specific about which field
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$data['email']]);
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'This email address is already registered. Use a different email or recover your existing account.'];
            }

            $stmt = $pdo->prepare("SELECT id FROM users WHERE phone = ?");
            $stmt->execute([$data['phone']]);
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'This phone number is already registered. Use a different phone number or recover your existing account.'];
            }
            
            // Create user account with verification_status = PENDING
            $hashed_password = Security::hashPassword($data['password']);
            $stmt = $pdo->prepare("
                INSERT INTO users (username, email, phone, password, role, is_verified, is_email_verified, is_phone_verified, verification_status, created_at)
                VALUES (?, ?, ?, ?, 'student', 0, 0, 0, 'PENDING', NOW())
            ");
            $stmt->execute([
                $uploaded['full_name'],
                $data['email'],
                $data['phone'],
                $hashed_password
            ]);
            $user_id = $pdo->lastInsertId();
            
            // Create student record
            $stmt = $pdo->prepare("
                INSERT INTO students (
                    user_id, full_name, auth_id, student_email, phone,
                    guardian_name, guardian_phone, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $user_id,
                $uploaded['full_name'],
                $uploaded['student_id'],
                $data['email'],
                $data['phone'],
                $data['guardian_name'] ?? '',
                $data['guardian_phone'] ?? ''
            ]);
            
            // Mark uploaded student as claimed
            $stmt = $pdo->prepare("UPDATE uploaded_students SET is_claimed = 1, claimed_at = NOW() WHERE id = ?");
            $stmt->execute([$uploaded['id']]);
            
            $pdo->commit();
            
            return [
                'success' => true,
                'message' => 'Account created successfully!',
                'user_id' => $user_id,
                'full_name' => $uploaded['full_name']
            ];
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()];
        }
    }
    
    // ============================================
    // VERIFICATION TOKENS (EMAIL)
    // ============================================
    
    public static function createVerificationToken($pdo, $user_id, $type = VERIFY_EMAIL) {
        $token = Security::generateSecureToken();
        $expires_at = date('Y-m-d H:i:s', time() + (TOKEN_EXPIRY_MINUTES * 60));
        
        // Delete old tokens for this user+type
        $stmt = $pdo->prepare("DELETE FROM verification_tokens WHERE user_id = ? AND type = ? AND is_used = 0");
        $stmt->execute([$user_id, $type]);
        
        // Create new token
        $stmt = $pdo->prepare("
            INSERT INTO verification_tokens (user_id, token, type, expires_at)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $token, $type, $expires_at]);
        
        return $token;
    }
    
    public static function verifyToken($pdo, $token, $type = VERIFY_EMAIL) {
        $stmt = $pdo->prepare("
            SELECT * FROM verification_tokens 
            WHERE token = ? AND type = ? AND is_used = 0 AND expires_at > NOW()
        ");
        $stmt->execute([$token, $type]);
        return $stmt->fetch();
    }
    
    public static function markTokenAsUsed($pdo, $token) {
        $stmt = $pdo->prepare("UPDATE verification_tokens SET is_used = 1 WHERE token = ?");
        return $stmt->execute([$token]);
    }
    
    // ============================================
    // OTP CODES (PHONE)
    // ============================================
    
    public static function createOTP($pdo, $user_id, $phone) {
        $otp = Security::generateOTP(OTP_LENGTH);
        $expires_at = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);
        
        // Delete old OTPs for this user
        $stmt = $pdo->prepare("DELETE FROM otp_codes WHERE user_id = ? AND is_used = 0");
        $stmt->execute([$user_id]);
        
        // Create new OTP
        $stmt = $pdo->prepare("
            INSERT INTO otp_codes (user_id, phone, otp, expires_at, sent_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$user_id, $phone, $otp, $expires_at]);
        
        return $otp;
    }
    
    public static function verifyOTP($pdo, $phone, $otp) {
        $stmt = $pdo->prepare("
            SELECT * FROM otp_codes 
            WHERE phone = ? AND otp = ? AND is_used = 0 AND expires_at > NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$phone, $otp]);
        return $stmt->fetch();
    }
    
    public static function markOTPAsUsed($pdo, $otp_id) {
        $stmt = $pdo->prepare("UPDATE otp_codes SET is_used = 1 WHERE id = ?");
        return $stmt->execute([$otp_id]);
    }
    
    // ============================================
    // VERIFY EMAIL / PHONE
    // ============================================
    
    public static function verifyEmail($pdo, $token) {
        $verification = self::verifyToken($pdo, $token, VERIFY_EMAIL);
        
        if (!$verification) {
            return ['success' => false, 'message' => 'Invalid or expired verification token.'];
        }
        
        $pdo->beginTransaction();
        
        self::markTokenAsUsed($pdo, $token);
        
        $stmt = $pdo->prepare("UPDATE users SET is_email_verified = 1 WHERE id = ?");
        $stmt->execute([$verification['user_id']]);
        
        self::updateVerificationStatus($pdo, $verification['user_id']);
        
        $pdo->commit();
        
        return [
            'success' => true,
            'message' => 'Email verified successfully.',
            'user_id' => $verification['user_id']
        ];
    }
    
    public static function verifyPhone($pdo, $phone, $otp) {
        $verification = self::verifyOTP($pdo, $phone, $otp);
        
        if (!$verification) {
            return ['success' => false, 'message' => 'Invalid or expired OTP.'];
        }
        
        $pdo->beginTransaction();
        
        self::markOTPAsUsed($pdo, $verification['id']);
        
        $stmt = $pdo->prepare("UPDATE users SET is_phone_verified = 1, phone = ? WHERE id = ?");
        $stmt->execute([$phone, $verification['user_id']]);
        
        self::updateVerificationStatus($pdo, $verification['user_id']);
        
        $pdo->commit();
        
        return [
            'success' => true,
            'message' => 'Phone verified successfully.',
            'user_id' => $verification['user_id']
        ];
    }
    
    /**
     * Update verification_status based on email + phone verification
     */
    private static function updateVerificationStatus($pdo, $user_id) {
        $stmt = $pdo->prepare("
            SELECT is_email_verified, is_phone_verified 
            FROM users WHERE id = ?
        ");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        $status = 'PENDING';
        if ($user['is_email_verified'] && $user['is_phone_verified']) {
            $status = 'ACTIVE';
        } elseif ($user['is_email_verified'] || $user['is_phone_verified']) {
            $status = 'PARTIALLY_VERIFIED';
        }
        
        $stmt = $pdo->prepare("UPDATE users SET verification_status = ? WHERE id = ?");
        $stmt->execute([$status, $user_id]);
        
        return $status;
    }
    
    // ============================================
    // SESSION / LOGIN STATE
    // ============================================
    
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']) && isset($_SESSION['role']);
    }
    
    public static function getDashboardUrl($role) {
        $map = [
            'admin' => 'admin/dashboard.php',
            'matron' => 'matron/dashboard.php',
            'patron' => 'patron/dashboard.php',
            'student' => 'student/dashboard.php'
        ];
        return $map[$role] ?? 'login.php';
    }
}
?>
