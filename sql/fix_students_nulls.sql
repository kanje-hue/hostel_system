-- Fix NULL constraints on students table
-- Run this in phpMyAdmin if the registration fails with "national_id doesn't have a default value"

ALTER TABLE students MODIFY COLUMN national_id VARCHAR(100) NULL;
ALTER TABLE students MODIFY COLUMN reg_number VARCHAR(100) NULL;
ALTER TABLE students MODIFY COLUMN date_of_birth DATE NULL;
ALTER TABLE students MODIFY COLUMN alternate_phone VARCHAR(50) NULL;
ALTER TABLE students MODIFY COLUMN home_address TEXT NULL;
ALTER TABLE students MODIFY COLUMN disability_details TEXT NULL;
ALTER TABLE students MODIFY COLUMN health_details TEXT NULL;
ALTER TABLE students MODIFY COLUMN guardian_relation VARCHAR(100) NULL;
ALTER TABLE students MODIFY COLUMN emergency_contact_name VARCHAR(255) NULL;
ALTER TABLE students MODIFY COLUMN emergency_contact_phone VARCHAR(50) NULL;
ALTER TABLE students MODIFY COLUMN emergency_contact_relation VARCHAR(100) NULL;
