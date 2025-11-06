<?php
// Database connection file
$servername = "localhost";
$username   = "root"; // change if needed
$password   = "";     // change if needed
$dbname     = "capstone"; // your DB name

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
