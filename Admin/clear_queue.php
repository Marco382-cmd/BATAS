<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

if ($action !== 'clear_all_queue') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    exit;
}

try {
    // Start transaction
    $conn->begin_transaction();
    
    // Delete all queue items
    $deleteQuery = "DELETE FROM application_queue";
    if (!$conn->query($deleteQuery)) {
        throw new Exception("Error deleting queue items: " . $conn->error);
    }
    
    $deletedCount = $conn->affected_rows;
    
    // Reset auto-increment to 1
    $resetQuery = "ALTER TABLE application_queue AUTO_INCREMENT = 1";
    if (!$conn->query($resetQuery)) {
        throw new Exception("Error resetting auto-increment: " . $conn->error);
    }
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode([
        'status' => 'success',
        'message' => 'All queue items cleared and queue numbers reset',
        'deleted_count' => $deletedCount
    ]);
    
} catch (Exception $e) {
    // Rollback on error
    $conn->rollback();
    
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>