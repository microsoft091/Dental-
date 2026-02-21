<?php
/**
 * Generate password hash for test accounts
 * Run this on your InfinityFree server or local PHP environment
 * Usage: php generate-password-hash.php
 */

$password = 'Test123!';
$hash = password_hash($password, PASSWORD_DEFAULT);

echo "========================================\n";
echo "Password Hash Generator\n";
echo "========================================\n\n";
echo "Password: $password\n";
echo "Hash: $hash\n\n";
echo "Copy the hash above and use it in test-accounts.sql\n";
echo "========================================\n";

// Verify the hash works
if (password_verify($password, $hash)) {
    echo "\n✓ Hash verification: SUCCESS\n";
} else {
    echo "\n✗ Hash verification: FAILED\n";
}
