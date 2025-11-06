<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
    exit;
}

$username = $_SESSION['username'];

// Fetch user's queue
$queue = [];
$sql = "SELECT * FROM queue_details WHERE username = ? ORDER BY queue_number ASC";
$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $queue[] = $row;
    }
    
    $stmt->close();
    
    echo json_encode([
        'status' => 'success',
        'queue' => $queue
    ]);
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch queue'
    ]);
}

$conn->close();
?>