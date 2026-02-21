<?php
/**
 * Password Hash Generator for Test Accounts
 * 
 * Access this file via browser on your InfinityFree server:
 * https://yourdomain.com/generate-hash.php
 * 
 * This will generate the password hash for 'Test123!' that you can use in test-accounts.sql
 */

header('Content-Type: text/plain; charset=utf-8');

$password = 'Test123!';
$hash = password_hash($password, PASSWORD_DEFAULT);

echo "========================================\n";
echo "Password Hash Generator\n";
echo "========================================\n\n";
echo "Password: $password\n";
echo "Hash: $hash\n\n";
echo "========================================\n";
echo "Copy the hash above and replace the hash in test-accounts.sql\n";
echo "Or use this SQL directly:\n\n";

echo "-- Test accounts with generated hash\n";
echo "INSERT INTO users (email, password_hash, full_name, phone, date_of_birth, role) VALUES\n";
echo "('admin@test.com', '$hash', 'Admin Test User', '09171234567', '1980-01-15', 'admin'),\n";
echo "('dentist@test.com', '$hash', 'Dr. Maria Santos', '09171234568', '1985-05-20', 'dentist'),\n";
echo "('staff@test.com', '$hash', 'Staff Test User', '09171234569', '1990-08-10', 'staff'),\n";
echo "('patient1@test.com', '$hash', 'Juan Dela Cruz', '09171234570', '1995-03-25', 'patient'),\n";
echo "('patient2@test.com', '$hash', 'Maria Garcia', '09171234571', '1992-11-12', 'patient'),\n";
echo "('patient3@test.com', '$hash', 'Carlos Rodriguez', '09171234572', '1988-07-30', 'patient')\n";
echo "ON DUPLICATE KEY UPDATE email=email;\n\n";

echo "========================================\n";
echo "Test Account Credentials:\n";
echo "========================================\n";
echo "Admin:    admin@test.com      / Test123!\n";
echo "Dentist:  dentist@test.com    / Test123!\n";
echo "Staff:    staff@test.com      / Test123!\n";
echo "Patient1: patient1@test.com   / Test123!\n";
echo "Patient2: patient2@test.com   / Test123!\n";
echo "Patient3: patient3@test.com   / Test123!\n";
echo "========================================\n";

// Verify
if (password_verify($password, $hash)) {
    echo "\n✓ Hash verification: SUCCESS - Ready to use!\n";
} else {
    echo "\n✗ Hash verification: FAILED - Please regenerate\n";
}
