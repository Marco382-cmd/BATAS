<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

// Get JSON input
$data = json_decode(file_get_contents('php://input'), true);

// Validate input
if (!isset($data['application_type'], $data['id'], $data['status'])) {
    echo json_encode(['status' => 'error', 'message' => 'Missing parameters']);
    exit;
}

$applicationType = $data['application_type'];
$applicantId = (int)$data['id'];
$newStatus = $data['status'];

// Validate application type
$validTypes = ['educational', 'medical', 'burial'];
if (!in_array($applicationType, $validTypes)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid application type']);
    exit;
}

// Determine table name
$table = $applicationType . '_applications';

// Validate status
$validStatuses = ['pending', 'approved', 'rejected'];
if (!in_array($newStatus, $validStatuses)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid status']);
    exit;
}

// Fetch applicant details before update (needed for notifications)
$applicantQuery = $conn->prepare("SELECT username, email, program_id FROM $table WHERE id = ?");
$applicantQuery->bind_param("i", $applicantId);
$applicantQuery->execute();
$applicantResult = $applicantQuery->get_result();
$applicant = $applicantResult->fetch_assoc();
$applicantQuery->close();

if (!$applicant) {
    echo json_encode(['status' => 'error', 'message' => 'Applicant not found']);
    exit;
}

// Fetch program details
$programQuery = $conn->prepare("SELECT title, category, subcategory FROM admin WHERE id = ?");
$programQuery->bind_param("i", $applicant['program_id']);
$programQuery->execute();
$programResult = $programQuery->get_result();
$program = $programResult->fetch_assoc();
$programQuery->close();

$programTitle = $program['title'] ?? 'the program';
$category = $program['category'] ?? 'General';
$subcategory = $program['subcategory'] ?? '';

// Update status
$stmt = $conn->prepare("UPDATE $table SET status = ? WHERE id = ?");
$stmt->bind_param("si", $newStatus, $applicantId);

if ($stmt->execute()) {
    $stmt->close();
    
        // Handle status-specific actions
    if ($newStatus === 'approved') {
        // Get next queue number for this category
        $queueNumberQuery = $conn->prepare("SELECT COALESCE(MAX(queue_number), 0) + 1 as next_number FROM application_queue WHERE category = ?");
        $queueNumberQuery->bind_param("s", $category);
        $queueNumberQuery->execute();
        $queueNumberResult = $queueNumberQuery->get_result();
        $queueNumberRow = $queueNumberResult->fetch_assoc();
        $nextQueueNumber = $queueNumberRow['next_number'];
        $queueNumberQuery->close();
        
        // Add to queue
        $insertQueue = $conn->prepare("INSERT INTO application_queue (username, email, program_id, program_title, category, subcategory, queue_number, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'queued', NOW())");
        $insertQueue->bind_param("ssisssi", 
            $applicant['username'], 
            $applicant['email'], 
            $applicant['program_id'], 
            $programTitle, 
            $category, 
            $subcategory, 
            $nextQueueNumber
        );
        $insertQueue->execute();
        $insertQueue->close();
        
        // Create approval notification
        $notifMessage = "Congratulations! Your application for " . $programTitle . " has been approved. You have been added to the queue (Queue #" . $nextQueueNumber . ").";
        
        $insertNotif = $conn->prepare("INSERT INTO notifications (username, notification_type, message, is_read, sent_at) VALUES (?, 'approval', ?, 0, NOW())");
        $insertNotif->bind_param("ss", $applicant['username'], $notifMessage);
        $insertNotif->execute();
        $insertNotif->close();
        
        // ✅ SEND EMAIL NOTIFICATION
        require_once 'email_config.php';
        
        $emailSubject = "✅ Application Approved - " . $programTitle;
        $emailContent = "
            <p>Dear <strong>{$applicant['username']}</strong>,</p>
            <p>Great news! Your application for <strong>{$programTitle}</strong> has been <span style='color: #4CAF50; font-weight: 600;'>APPROVED</span>.</p>
            <div style='background: linear-gradient(135deg, rgba(76, 175, 80, 0.1), rgba(139, 195, 74, 0.1)); padding: 20px; border-radius: 12px; border-left: 4px solid #4CAF50; margin: 20px 0;'>
                <p style='margin: 0 0 10px 0; font-size: 18px; font-weight: 600; color: #2C7A3F;'>Queue Information</p>
                <p style='margin: 0;'><strong>Queue Number:</strong> #{$nextQueueNumber}</p>
                <p style='margin: 5px 0 0 0;'><strong>Category:</strong> {$category}</p>
            </div>
            <p>You have been added to the processing queue. You will receive another notification when your appointment is scheduled.</p>
            <p>Please log in to your portal to view more details about your application.</p>
            <p style='margin-top: 30px;'>Thank you for using our services!</p>
        ";
        
        $portalUrl = "http://localhost/Capstone/Admin/index.php";
$emailResult = sendEmail($applicant['email'], $applicant['username'], $emailSubject, getEmailTemplate($emailSubject, $emailContent, $portalUrl, 'View My Queue'));

// Log email result
if (!$emailResult['success']) {
    error_log("Failed to send approval email to {$applicant['email']}: " . $emailResult['message']);
} else {
    error_log("Approval email sent successfully to {$applicant['email']}");
}
        echo json_encode([
            'status' => 'success', 
            'message' => 'Status updated to approved and added to queue',
            'queue_number' => $nextQueueNumber
        ]);
        
    } elseif ($newStatus === 'rejected') {
        // Create rejection notification
        $notifMessage = "Your application for " . $programTitle . " has been rejected. Please contact the office for more information or to reapply.";
        
        $insertNotif = $conn->prepare("INSERT INTO notifications (username, notification_type, message, is_read, sent_at) VALUES (?, 'rejection', ?, 0, NOW())");
        $insertNotif->bind_param("ss", $applicant['username'], $notifMessage);
        $insertNotif->execute();
        $insertNotif->close();
        
        // ✅ SEND EMAIL NOTIFICATION
        require_once 'email_config.php';
        
        $emailSubject = "❌ Application Update - " . $programTitle;
        $emailContent = "
            <p>Dear <strong>{$applicant['username']}</strong>,</p>
            <p>We regret to inform you that your application for <strong>{$programTitle}</strong> has been <span style='color: #ef4444; font-weight: 600;'>NOT APPROVED</span> at this time.</p>
            <div style='background: linear-gradient(135deg, rgba(255, 107, 107, 0.1), rgba(255, 135, 135, 0.1)); padding: 20px; border-radius: 12px; border-left: 4px solid #ef4444; margin: 20px 0;'>
                <p style='margin: 0; font-size: 14px;'>This decision may be due to incomplete requirements, eligibility criteria not met, or other program-specific reasons.</p>
            </div>
            <p><strong>What you can do:</strong></p>
            <ul style='color: #555555; line-height: 1.8;'>
                <li>Contact our office for detailed feedback</li>
                <li>Review the requirements and reapply if eligible</li>
                <li>Explore other available assistance programs</li>
            </ul>
            <p>We encourage you to reach out to our office for more information about your application.</p>
            <p style='margin-top: 30px;'>Thank you for your understanding.</p>
        ";
        
        $portalUrl = "http://localhost/Capstone/Admin/index.php";
$emailResult = sendEmail($applicant['email'], $applicant['username'], $emailSubject, getEmailTemplate($emailSubject, $emailContent, $portalUrl, 'View Other Programs'));

// Log email result
if (!$emailResult['success']) {
    error_log("Failed to send rejection email to {$applicant['email']}: " . $emailResult['message']);
} else {
    error_log("Rejection email sent successfully to {$applicant['email']}");
}
    } else {
        echo json_encode([
            'status' => 'success', 
            'message' => 'Status updated successfully'
        ]);
    }
    
} else {
    $stmt->close();
    echo json_encode(['status' => 'error', 'message' => 'Failed to update status: ' . $conn->error]);
}

$conn->close();
?>