-- ============================================================
-- Test Accounts for Diccion Cabral Dental Clinic
-- ============================================================
-- Password for ALL test accounts: Test123!
-- 
-- HOW TO USE:
-- 1. Upload generate-hash.php to your InfinityFree server
-- 2. Access it via browser: https://yourdomain.com/generate-hash.php
-- 3. Copy the generated SQL INSERT statements and run them in phpMyAdmin
--    OR replace the hash below with the generated hash
--
-- ALTERNATIVE: If you have PHP CLI access, run:
--    php generate-password-hash.php
--
-- ============================================================

-- IMPORTANT: Replace the hash below with one generated from generate-hash.php
-- The hash format should be: $2y$10$... (bcrypt)

-- Admin Test Account
INSERT INTO users (email, password_hash, full_name, phone, date_of_birth, role) VALUES
('admin@test.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy', 'Admin Test User', '09171234567', '1980-01-15', 'admin')
ON DUPLICATE KEY UPDATE email=email;

-- Dentist Test Account
INSERT INTO users (email, password_hash, full_name, phone, date_of_birth, role) VALUES
('dentist@test.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy', 'Dr. Maria Santos', '09171234568', '1985-05-20', 'dentist')
ON DUPLICATE KEY UPDATE email=email;

-- Staff Test Account
INSERT INTO users (email, password_hash, full_name, phone, date_of_birth, role) VALUES
('staff@test.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy', 'Staff Test User', '09171234569', '1990-08-10', 'staff')
ON DUPLICATE KEY UPDATE email=email;

-- Patient Test Accounts
INSERT INTO users (email, password_hash, full_name, phone, date_of_birth, role) VALUES
('patient1@test.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy', 'Juan Dela Cruz', '09171234570', '1995-03-25', 'patient'),
('patient2@test.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy', 'Maria Garcia', '09171234571', '1992-11-12', 'patient'),
('patient3@test.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy', 'Carlos Rodriguez', '09171234572', '1988-07-30', 'patient')
ON DUPLICATE KEY UPDATE email=email;

-- Summary of test accounts:
-- ==========================
-- Admin:    admin@test.com      / Test123!
-- Dentist:  dentist@test.com    / Test123!
-- Staff:    staff@test.com      / Test123!
-- Patient1: patient1@test.com   / Test123!
-- Patient2: patient2@test.com   / Test123!
-- Patient3: patient3@test.com   / Test123!
-- ==========================
