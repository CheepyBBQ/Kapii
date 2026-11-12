<?php
$host     = "localhost";
$user     = "root";
$password = "";
$db_name  = "kapenatin_db";

$mysqli = new mysqli($host, $user, $password, $db_name);

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

// Always start session here so session_id() works on every page
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
