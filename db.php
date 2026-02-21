<?php
// InfinityFree MySQL configuration
// Replace with your real InfinityFree values
$DB_HOST = 'sql206.infinityfree.com';
$DB_USER = 'if0_41185249';
$DB_PASS = '0yPQpdxU5ycoZ';
$DB_NAME = 'if0_41185249_dentalclinic';

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_errno) {
    http_response_code(500);
    die('Database connection failed: ' . $mysqli->connect_error);
}
$mysqli->set_charset('utf8mb4');
?>