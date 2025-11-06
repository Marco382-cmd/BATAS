<?php
session_start();
require 'connect.php';

// Check if logged in
if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
    exit;
}

$username = $_SESSION['username'];

// Get JSON request
$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['queue_id'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Queue ID is required']);
    exit;
}

$queue_id = (int)$data['queue_id'];

// ✅ FIXED: Update hidden_by_user instead of deleting
// First, verify that this queue item belongs to the logged-in user
$checkSql = "SELECT username FROM application_queue WHERE id = ?";
$stmtCheck = $conn->prepare($checkSql);
if (!$stmtCheck) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database error']);
    exit;
}

$stmtCheck->bind_param("i", $queue_id);
$stmtCheck->execute();
$resultCheck = $stmtCheck->get_result();
$queueItem = $resultCheck->fetch_assoc();
$stmtCheck->close();

// Verify ownership
if (!$queueItem || $queueItem['username'] !== $username) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// ✅ Update hidden_by_user flag (soft delete)
$updateSql = "UPDATE application_queue SET hidden_by_user = 1 WHERE id = ?";
$stmtUpdate = $conn->prepare($updateSql);
if (!$stmtUpdate) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database error']);
    exit;
}

$stmtUpdate->bind_param("i", $queue_id);
$stmtUpdate->execute();
$stmtUpdate->close();

echo json_encode(['status' => 'success', 'message' => 'Queue item hidden from your view']);
?>