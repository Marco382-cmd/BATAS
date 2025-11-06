<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

$applicationId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$applicationType = isset($_GET['type']) ? $_GET['type'] : '';

if (!$applicationId || !$applicationType) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters'
    ]);
    exit;
}

try {
    // First try to get from completed_applications table
    $sql = "SELECT 
                application_id,
                application_type,
                username,
                fullname,
                email,
                program_title,
                category,
                subcategory,
                attachments,
                submitted_at,
                approved_at,
                scheduled_date,
                scheduled_time,
                completed_at,
                notes
            FROM completed_applications
            WHERE application_id = ? AND application_type = ?
            LIMIT 1";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $applicationId, $applicationType);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $application = $result->fetch_assoc();
        echo json_encode([
            'status' => 'success',
            'application' => $application
        ]);
    } else {
        // Fallback: Get from original application tables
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
                throw new Exception('Invalid application type');
        }
        
        $sql = "SELECT 
                    a.id as application_id,
                    a.username,
                    a.fullname,
                    a.email,
                    a.program_id,
                    a.attachments,
                    a.submitted_at,
                    ad.title as program_title,
                    ad.category,
                    ad.subcategory
                FROM {$table} a
                LEFT JOIN admin ad ON a.program_id = ad.id
                WHERE a.id = ?
                LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $applicationId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $application = $result->fetch_assoc();
            echo json_encode([
                'status' => 'success',
                'application' => $application
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Application not found'
            ]);
        }
    }
    
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Error fetching application details: ' . $e->getMessage()
    ]);
}
?>