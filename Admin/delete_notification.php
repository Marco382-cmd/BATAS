<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
    exit;
}

$username = $_SESSION['username'];
$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['notification_id'])) {
    $notificationId = $data['notification_id'];
    
    // Delete single notification
    $stmt = $conn->prepare("DELETE FROM notifications WHERE id = ? AND username = ?");
    $stmt->bind_param("is", $notificationId, $username);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Notification deleted']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to delete notification']);
    }
    
    $stmt->close();
} elseif (isset($data['delete_all_read'])) {
    // Delete all read notifications
    $stmt = $conn->prepare("DELETE FROM notifications WHERE username = ? AND is_read = 1");
    $stmt->bind_param("s", $username);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'All read notifications deleted']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to delete notifications']);
    }
    
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
}

$conn->close();
?>