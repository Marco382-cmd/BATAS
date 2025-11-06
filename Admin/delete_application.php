<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

// Check if logged in
if (!isset($_SESSION['username'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
    exit;
}

$username = $_SESSION['username'];

// Get JSON data
$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['application_id']) || !isset($data['application_type'])) {
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields']);
    exit;
}

$applicationId = intval($data['application_id']);
$applicationType = $data['application_type'];

// Determine which table to update
$table = '';
switch ($applicationType) {
    case 'educational':
        $table = 'educational_applications';
        break;
    case 'medical':
        $table = 'medical_applications';
        break;
    case 'burial':
        $table = 'burial_applications';
        break;
    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid application type']);
        exit;
}

// ✅ HIDE the application (set hidden_by_user = 1) instead of deleting
// This keeps the data in the database for admin but hides it from user's portal
$sql = "UPDATE $table SET hidden_by_user = 1 WHERE id = ? AND username = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $applicationId, $username);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Application removed from your portal']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Application not found or you do not have permission']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
}

$stmt->close();
$conn->close();
?>