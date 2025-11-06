<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Only POST requests allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['status' => 'error', 'message' => 'No input received']);
    exit;
}

// Validate required fields
if (empty($input['title']) || empty($input['category'])) {
    echo json_encode(['status' => 'error', 'message' => 'Title and category are required']);
    exit;
}

try {
    // Use prepared statements to prevent SQL injection
    $stmt = $conn->prepare("
        INSERT INTO admin 
        (title, category, subcategory, amount, deadline, status, provider, is_new, description, eligibility, requirements, action) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $title = $input['title'];
    $category = $input['category'];
    $subcategory = $input['subcategory'] ?? null;
    $amount = isset($input['amount']) && $input['amount'] !== null ? (float)$input['amount'] : null;
    $deadline = !empty($input['deadline']) ? $input['deadline'] : null;
    $status = $input['status'] ?? 'open';
    $provider = $input['provider'] ?? 'Unspecified';
    $isNew = isset($input['isNew']) && $input['isNew'] ? 1 : 0;
    $description = $input['desc'] ?? '';
    $eligibility = $input['eligibility'] ?? '';
    $requirements = $input['requirements'] ?? '';
    $action = $input['action'] ?? 'available';
    
    // Bind parameters: s=string, d=double, i=integer
    $stmt->bind_param(
        'sssdssiissss',
        $title,
        $category,
        $subcategory,
        $amount,
        $deadline,
        $status,
        $provider,
        $isNew,
        $description,
        $eligibility,
        $requirements,
        $action
    );
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Post created successfully',
            'id' => $conn->insert_id
        ]);
    } else {
        throw new Exception('Failed to execute query: ' . $stmt->error);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Error creating post: ' . $e->getMessage()
    ]);
}

$conn->close();
?>