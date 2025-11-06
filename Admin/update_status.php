<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors in output
ini_set('log_errors', 1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('No input data received');
    }
    
    $id = intval($input['id'] ?? 0);
    $status = $input['status'] ?? '';
    
    if (!$id) {
        throw new Exception('ID is required');
    }
    
    if (!in_array($status, ['open', 'closed'])) {
        throw new Exception('Invalid status. Must be "open" or "closed"');
    }
    
    $stmt = $conn->prepare("UPDATE admin SET status = ? WHERE id = ?");
    if (!$stmt) {
        throw new Exception('Failed to prepare statement: ' . $conn->error);
    }
    
    $stmt->bind_param('si', $status, $id);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo json_encode([
                'status' => 'success', 
                'message' => 'Status updated successfully'
            ]);
        } else {
            throw new Exception('No rows were updated. ID might not exist.');
        }
    } else {
        throw new Exception('Failed to execute update: ' . $stmt->error);
    }
    
    $stmt->close();
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error', 
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>