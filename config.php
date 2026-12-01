<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
    $host     = getenv('DB_HOST') ?: "localhost";
    $port     = (int)(getenv('DB_PORT') ?: 3306);
    $user     = getenv('DB_USERNAME') ?: "root";
    $password = getenv('DB_PASSWORD') ?: "";
    $db_name  = getenv('DB_NAME') ?: "kapenatin_db";

    $mysqli = new mysqli($host, $user, $password, $db_name, $port);

    if ($mysqli->connect_error) {
        die("Connection failed: " . $mysqli->connect_error);
    }

    $mysqli->set_charset("utf8mb4");
}
?>