<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

try {
    // Fetch all completed applications from the new table
    $sql = "SELECT 
                ca.id,
                ca.application_id,
                ca.application_type,
                ca.username,
                ca.fullname,
                ca.email,
                ca.program_id,
                ca.program_title,
                ca.category,
                ca.subcategory,
                ca.attachments,
                ca.submitted_at,
                ca.approved_at,
                ca.scheduled_date,
                ca.scheduled_time,
                ca.completed_at,
                ca.notes
            FROM completed_applications ca
            ORDER BY ca.completed_at DESC";
    
    $result = $conn->query($sql);
    
    $completedApplicants = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $completedApplicants[] = $row;
        }
    }
    
    echo json_encode([
        'status' => 'success',
        'completed' => $completedApplicants
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Error fetching completed applications: ' . $e->getMessage()
    ]);
}
?>