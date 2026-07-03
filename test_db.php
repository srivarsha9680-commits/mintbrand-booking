<?php
// DB connectivity test for MintBook
// Edit the variables below with the exact values from your hosting control panel
$host = 'sdb-l.hosting.stackcp.net'; // replace if different
$user = 'booking_user-7e06';
$pass = '!@#$%^&*()';
$db   = 'booking_db-3139327440';
$port = 3306; // change if your provider uses a different port

$mysqli = @mysqli_connect($host, $user, $pass, $db, $port);
if (!$mysqli) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Connect error: ' . mysqli_connect_error();
    exit(1);
}

header('Content-Type: text/plain; charset=utf-8');
echo 'Connected OK (server: ' . $host . ')';
$mysqli->close();
?>