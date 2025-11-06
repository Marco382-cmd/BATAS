<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

// Fetch available programs
$programs = [];
$sql = "SELECT id, title, category, subcategory, amount, deadline, status, provider, is_new, description, eligibility, requirements
        FROM admin
        WHERE action = 'available'
        ORDER BY id DESC";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $programs[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'programs' => $programs
    ]);
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch programs'
    ]);
}

$conn->close();
?>