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

if (isset($data['mark_all']) && $data['mark_all'] === true) {
    // Mark all notifications as read
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE username = ? AND is_read = 0");
    $stmt->bind_param("s", $username);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'All notifications marked as read']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to mark notifications as read']);
    }
    
    $stmt->close();
} elseif (isset($data['notification_ids']) && is_array($data['notification_ids'])) {
    // Mark specific notifications as read
    $ids = $data['notification_ids'];
    
    if (empty($ids)) {
        echo json_encode(['status' => 'success', 'message' => 'No notifications to update']);
        exit;
    }
    
    // Create placeholders for the IN clause
    $placeholders = str_repeat('?,', count($ids) - 1) . '?';
    
    $sql = "UPDATE notifications SET is_read = 1 WHERE id IN ($placeholders) AND username = ?";
    $stmt = $conn->prepare($sql);
    
    // Bind parameters dynamically
    $types = str_repeat('i', count($ids)) . 's'; // 'i' for integers (IDs), 's' for string (username)
    $params = array_merge($ids, [$username]);
    
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Notifications marked as read']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to mark notifications as read']);
    }
    
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
}

$conn->close();
?>