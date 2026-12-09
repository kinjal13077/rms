<?php
// Database connection file using MySQLi.
// On a live server, create includes/config.php (copy config.sample.php) with real credentials.
// config.php is git-ignored so passwords never reach GitHub.
$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "restaurant_db";

if (file_exists(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
}

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Database Connection Failed. Please check includes/config.php.");
}

$conn->set_charset("utf8mb4");
