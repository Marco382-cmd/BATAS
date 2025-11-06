<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $action = $input['action'] ?? '';
    
    if ($action === 'delete_single') {
        $application_type = $input['application_type'];
        $applicant_id = $input['id'];
        
        $table_map = [
            'educational' => 'educational_applications',
            'medical' => 'medical_applications',
            'burial' => 'burial_applications'
        ];
        
        if (!isset($table_map[$application_type])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid application type']);
            exit;
        }
        
        $table = $table_map[$application_type];
        
        // First get the attachments to delete files
        $stmt = $conn->prepare("SELECT attachments FROM $table WHERE id = ?");
        $stmt->bind_param("i", $applicant_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        // Delete files if they exist
        if ($row && !empty($row['attachments']) && $row['attachments'] !== 'null') {
            $attachments = json_decode($row['attachments'], true);
            if (is_array($attachments)) {
                foreach ($attachments as $file_path) {
                    if (file_exists($file_path)) {
                        unlink($file_path);
                    }
                }
            }
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM $table WHERE id = ?");
        $stmt->bind_param("i", $applicant_id);
        
        if ($stmt->execute()) {
            // Also delete from queue if exists
            $conn->query("DELETE FROM application_queue WHERE application_id = $applicant_id AND category = '" . ucfirst($application_type) . "'");
            
            echo json_encode(['status' => 'success', 'message' => 'Applicant deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete applicant']);
        }
        
    } elseif ($action === 'delete_all') {
        $category = $input['category'];
        
        $table_map = [
            'Education' => 'educational_applications',
            'Medical' => 'medical_applications',
            'Burial' => 'burial_applications'
        ];
        
        $type_map = [
            'Education' => 'educational',
            'Medical' => 'medical',
            'Burial' => 'burial'
        ];
        
        if (!isset($table_map[$category])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid category']);
            exit;
        }
        
        $table = $table_map[$category];
        
        // Get all attachments first
        $result = $conn->query("SELECT attachments FROM $table");
        while ($row = $result->fetch_assoc()) {
            if (!empty($row['attachments']) && $row['attachments'] !== 'null') {
                $attachments = json_decode($row['attachments'], true);
                if (is_array($attachments)) {
                    foreach ($attachments as $file_path) {
                        if (file_exists($file_path)) {
                            unlink($file_path);
                        }
                    }
                }
            }
        }
        
        // Delete all from database
        $delete_result = $conn->query("DELETE FROM $table");
        
        if ($delete_result) {
            $deleted_count = $conn->affected_rows;
            
            // Also delete from queue
            $conn->query("DELETE FROM application_queue WHERE category = '$category'");
            
            echo json_encode([
                'status' => 'success', 
                'message' => "All $category applicants deleted successfully",
                'deleted_count' => $deleted_count
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete applicants']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?>