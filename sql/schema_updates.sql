-- ============================================
-- AUTHENTICATION SYSTEM SCHEMA UPDATES
-- ============================================

-- 1. Update USERS table
ALTER TABLE users 
ADD COLUMN IF NOT EXISTS failed_login_attempts INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS last_failed_login DATETIME,
ADD COLUMN IF NOT EXISTS account_locked BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS locked_until DATETIME,
ADD COLUMN IF NOT EXISTS reset_token VARCHAR(255),
ADD COLUMN IF NOT EXISTS reset_token_expires DATETIME,
ADD COLUMN IF NOT EXISTS verification_code VARCHAR(20),
ADD COLUMN IF NOT EXISTS verification_code_expires DATETIME,
ADD COLUMN IF NOT EXISTS last_activity DATETIME,
ADD COLUMN IF NOT EXISTS session_id VARCHAR(255);

-- 2. Update STUDENTS table
ALTER TABLE students 
ADD COLUMN IF NOT EXISTS auth_id VARCHAR(100) UNIQUE,
ADD COLUMN IF NOT EXISTS is_verified BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS verification_token VARCHAR(255),
ADD COLUMN IF NOT EXISTS token_expires_at DATETIME,
ADD COLUMN IF NOT EXISTS two_factor_enabled BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS phone_verified BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS email_verified BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS student_email VARCHAR(255),
ADD COLUMN IF NOT EXISTS agreed_to_rules BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS agreement_date DATETIME;

-- 3. Create STAFF table
CREATE TABLE IF NOT EXISTS staff (
    id INT PRIMARY KEY AUTO_INCREMENT,
    staff_id VARCHAR(50) UNIQUE NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    role ENUM('matron', 'patron', 'admin') NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    phone VARCHAR(50),
    user_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 4. Create UPLOADED_STUDENTS table
CREATE TABLE IF NOT EXISTS uploaded_students (
    id INT PRIMARY KEY AUTO_INCREMENT,
    full_name VARCHAR(255) NOT NULL,
    student_id VARCHAR(100) UNIQUE NOT NULL,
    auth_identifier VARCHAR(255) UNIQUE NOT NULL,
    uploaded_by INT NOT NULL,
    uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    is_claimed BOOLEAN DEFAULT FALSE,
    claimed_at DATETIME,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
);

-- 5. Create LOGIN_HISTORY table
CREATE TABLE IF NOT EXISTS login_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    user_type ENUM('student', 'staff', 'admin') NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    login_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    logout_time DATETIME,
    session_duration INT,
    status ENUM('success', 'failed', 'locked', 'timeout') DEFAULT 'success',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 6. Create VERIFICATION_CODES table
CREATE TABLE IF NOT EXISTS verification_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    code VARCHAR(20) NOT NULL,
    type ENUM('email', 'phone', 'reset', '2fa') NOT NULL,
    expires_at DATETIME NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 7. Update LEAVE_REQUESTS table (if exists)
ALTER TABLE leave_requests 
ADD COLUMN IF NOT EXISTS leave_sub_type VARCHAR(50),
ADD COLUMN IF NOT EXISTS approved_by INT,
ADD COLUMN IF NOT EXISTS approved_date DATE,
ADD COLUMN IF NOT EXISTS notes TEXT,
ADD COLUMN IF NOT EXISTS reviewer_role ENUM('matron', 'patron');

-- 8. Update USERS table with is_blocked
ALTER TABLE users 
ADD COLUMN IF NOT EXISTS is_blocked BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS blocked_reason TEXT,
ADD COLUMN IF NOT EXISTS blocked_date DATETIME;

-- 9. Update ROOMS table (if exists)
ALTER TABLE rooms 
ADD COLUMN IF NOT EXISTS is_disabled_friendly BOOLEAN DEFAULT FALSE;

-- 10. Insert default staff accounts (if not exists)
INSERT IGNORE INTO users (username, email, password, role, is_verified) VALUES 
('matron', 'matron@hostel.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'matron', 1),
('patron', 'patron@hostel.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'patron', 1);

-- Insert staff records
INSERT IGNORE INTO staff (staff_id, full_name, role, email, user_id) 
SELECT 'STF-00001', 'Matron', 'matron', 'matron@hostel.com', id FROM users WHERE username = 'matron'
UNION ALL
SELECT 'STF-00002', 'Patron', 'patron', 'patron@hostel.com', id FROM users WHERE username = 'patron';

-- 11. Insert sample uploaded students (for testing)
INSERT IGNORE INTO uploaded_students (full_name, student_id, auth_identifier, uploaded_by) VALUES 
('John Doe', 'S-2024001', 'john doe|S-2024001', 1),
('Jane Smith', 'S-2024002', 'jane smith|S-2024002', 1);
