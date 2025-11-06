<?php
session_start();
require 'connect.php';
require_once 'email_config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Only POST requests allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

switch ($action) {
    case 'get_queue':
        getQueue();
        break;
    case 'get_queue_stats':
        getQueueStats();
        break;
    case 'update_queue_item':
        updateQueueItem($input);
        break;
    case 'schedule_batch':
        scheduleBatch($input);
        break;
    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        break;
}

function getQueue() {
    global $conn;
    
    try {
        $sql = "SELECT * FROM queue_details ORDER BY category ASC, queue_number ASC";
        $result = $conn->query($sql);
        
        $queue = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $queue[] = $row;
            }
        }
        
        echo json_encode([
            'status' => 'success',
            'data' => $queue
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Error fetching queue: ' . $e->getMessage()
        ]);
    }
}

function getQueueStats() {
    global $conn;
    
    try {
        $sql = "SELECT 
            category,
            COUNT(*) as total_in_queue,
            SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) as waiting,
            SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
        FROM application_queue 
        GROUP BY category";
        
        $result = $conn->query($sql);
        
        $stats = [
            'education' => ['total_in_queue' => 0, 'waiting' => 0, 'scheduled' => 0, 'completed' => 0, 'cancelled' => 0],
            'medical' => ['total_in_queue' => 0, 'waiting' => 0, 'scheduled' => 0, 'completed' => 0, 'cancelled' => 0],
            'burial' => ['total_in_queue' => 0, 'waiting' => 0, 'scheduled' => 0, 'completed' => 0, 'cancelled' => 0]
        ];
        
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $category = strtolower($row['category']);
                if (isset($stats[$category])) {
                    $stats[$category] = [
                        'total_in_queue' => (int)$row['total_in_queue'],
                        'waiting' => (int)$row['waiting'],
                        'scheduled' => (int)$row['scheduled'],
                        'completed' => (int)$row['completed'],
                        'cancelled' => (int)$row['cancelled']
                    ];
                }
            }
        }
        
        echo json_encode([
            'status' => 'success',
            'data' => $stats
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Error fetching queue stats: ' . $e->getMessage()
        ]);
    }
}

function updateQueueItem($input) {
    global $conn;
    
    $id = $input['id'] ?? 0;
    $status = $input['status'] ?? '';
    
    if (!$id || !$status) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Missing required fields'
        ]);
        return;
    }
    
    // Validate status
    $validStatuses = ['queued', 'scheduled', 'completed', 'cancelled'];
    if (!in_array($status, $validStatuses)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid status'
        ]);
        return;
    }
    
    try {
        $stmt = $conn->prepare("UPDATE application_queue SET status = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("si", $status, $id);
        
        if ($stmt->execute()) {
            // Send notification based on status change
            if ($status === 'completed') {
                sendCompletionNotification($id);
            } elseif ($status === 'cancelled') {
                sendCancellationNotification($id);
            }
            
            echo json_encode([
                'status' => 'success',
                'message' => 'Queue item updated successfully'
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update queue item'
            ]);
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Error updating queue item: ' . $e->getMessage()
        ]);
    }
}

function scheduleBatch($input) {
    global $conn;
    
    $queueIds = $input['queue_ids'] ?? [];
    $scheduledDate = $input['scheduled_date'] ?? '';
    $scheduledTime = $input['scheduled_time'] ?? '';
    $notes = $input['notes'] ?? '';
    
    if (empty($queueIds) || !$scheduledDate || !$scheduledTime) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Missing required fields'
        ]);
        return;
    }
    
    try {
        $conn->begin_transaction();
        
        $placeholders = str_repeat('?,', count($queueIds) - 1) . '?';
        $sql = "UPDATE application_queue 
                SET status = 'scheduled', 
                    scheduled_date = ?, 
                    scheduled_time = ?, 
                    notes = ?, 
                    updated_at = NOW() 
                WHERE id IN ($placeholders)";
        
        $stmt = $conn->prepare($sql);
        
        $params = [$scheduledDate, $scheduledTime, $notes];
        $params = array_merge($params, $queueIds);
        
        $types = str_repeat('s', 3) . str_repeat('i', count($queueIds));
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            $scheduledCount = $stmt->affected_rows;
            
            // Send scheduling notifications
            sendSchedulingNotifications($queueIds, $scheduledDate, $scheduledTime);
            
            $conn->commit();
            
            echo json_encode([
                'status' => 'success',
                'message' => 'Appointments scheduled successfully',
                'scheduled_count' => $scheduledCount
            ]);
        } else {
            $conn->rollback();
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to schedule appointments'
            ]);
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => 'Error scheduling appointments: ' . $e->getMessage()
        ]);
    }
}

function sendSchedulingNotifications($queueIds, $scheduledDate, $scheduledTime) {
    global $conn;
    
    try {
        // Get queue details for notification
        $placeholders = str_repeat('?,', count($queueIds) - 1) . '?';
        $sql = "SELECT username, email, program_title, queue_number 
                FROM application_queue 
                WHERE id IN ($placeholders)";
        
        $stmt = $conn->prepare($sql);
        $types = str_repeat('i', count($queueIds));
        $stmt->bind_param($types, ...$queueIds);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $notificationStmt = $conn->prepare(
            "INSERT INTO notifications (username, email, message, notification_type) VALUES (?, ?, ?, 'scheduling')"
        );
        
        while ($row = $result->fetch_assoc()) {
            $dateFormatted = date('F j, Y', strtotime($scheduledDate));
            $timeFormatted = date('g:i A', strtotime($scheduledTime));
            
            $message = "Good news! Your appointment for \"{$row['program_title']}\" has been scheduled for {$dateFormatted} at {$timeFormatted}. Please arrive 15 minutes early. Your queue number is #{$row['queue_number']}.";
            
            $notificationStmt->bind_param("sss", $row['username'], $row['email'], $message);
            $notificationStmt->execute();
            
            // ✅ SEND EMAIL NOTIFICATION
            $emailSubject = "📅 Appointment Scheduled - " . $row['program_title'];
            $emailContent = "
                <p>Dear <strong>{$row['username']}</strong>,</p>
                <p>Good news! Your appointment has been scheduled.</p>
                <div style='background: linear-gradient(135deg, rgba(196, 30, 58, 0.1), rgba(232, 72, 85, 0.1)); padding: 25px; border-radius: 12px; border-left: 4px solid #C41E3A; margin: 20px 0;'>
                    <p style='margin: 0 0 15px 0; font-size: 18px; font-weight: 600; color: #C41E3A;'>Appointment Details</p>
                    <p style='margin: 0 0 8px 0;'><strong>Program:</strong> {$row['program_title']}</p>
                    <p style='margin: 0 0 8px 0;'><strong>Queue Number:</strong> #{$row['queue_number']}</p>
                    <p style='margin: 0 0 8px 0;'><strong>Date:</strong> {$dateFormatted}</p>
                    <p style='margin: 0;'><strong>Time:</strong> {$timeFormatted}</p>
                </div>
                <div style='background: #fff9e6; padding: 15px; border-radius: 8px; border: 2px solid #fbbf24; margin: 20px 0;'>
                    <p style='margin: 0; color: #92400e; font-weight: 600;'>⚠️ Important Reminders:</p>
                    <ul style='margin: 10px 0 0 0; color: #92400e;'>
                        <li>Please arrive <strong>15 minutes early</strong></li>
                        <li>Bring all required documents</li>
                        <li>Bring a valid ID</li>
                        <li>Keep your queue number handy</li>
                    </ul>
                </div>
                <p>If you need to reschedule or have any questions, please contact our office as soon as possible.</p>
                <p style='margin-top: 30px;'>We look forward to seeing you!</p>
            ";
            
            $portalUrl = "http://localhost/Capstone/Admin/index.php";
            sendEmail($row['email'], $row['username'], $emailSubject, getEmailTemplate($emailSubject, $emailContent, $portalUrl, 'View My Queue'));
        }
        
        $stmt->close();
        $notificationStmt->close();
        
    } catch (Exception $e) {
        error_log("Error sending scheduling notifications: " . $e->getMessage());
    }
}

function sendCompletionNotification($queueId) {
    global $conn;
    
    try {
        $stmt = $conn->prepare(
            "SELECT username, email, program_title FROM application_queue WHERE id = ?"
        );
        $stmt->bind_param("i", $queueId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $message = "Your assistance for \"{$row['program_title']}\" has been completed. Thank you for using our financial assistance program!";
            
            $notificationStmt = $conn->prepare(
                "INSERT INTO notifications (username, email, message, notification_type) VALUES (?, ?, ?, 'completion')"
            );
            $notificationStmt->bind_param("sss", $row['username'], $row['email'], $message);
            $notificationStmt->execute();
            $notificationStmt->close();
            
            // ✅ SEND EMAIL NOTIFICATION
            $emailSubject = "✅ Assistance Completed - " . $row['program_title'];
            $emailContent = "
                <p>Dear <strong>{$row['username']}</strong>,</p>
                <p>We're pleased to inform you that your financial assistance for <strong>{$row['program_title']}</strong> has been <span style='color: #4CAF50; font-weight: 600;'>COMPLETED</span>.</p>
                <div style='background: linear-gradient(135deg, rgba(76, 175, 80, 0.1), rgba(139, 195, 74, 0.1)); padding: 25px; border-radius: 12px; border-left: 4px solid #4CAF50; margin: 20px 0; text-align: center;'>
                    <p style='margin: 0; font-size: 48px;'>✅</p>
                    <p style='margin: 10px 0 0 0; font-size: 18px; font-weight: 600; color: #2C7A3F;'>Process Complete!</p>
                </div>
                <p>Thank you for using our financial assistance program. We hope this assistance has been helpful to you.</p>
                <p>If you have any feedback or need additional assistance in the future, please don't hesitate to reach out to us.</p>
                <div style='background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0;'>
                    <p style='margin: 0 0 10px 0; font-weight: 600;'>Need More Help?</p>
                    <p style='margin: 0; font-size: 14px; color: #555555;'>Visit our portal to explore other available assistance programs that might benefit you.</p>
                </div>
                <p style='margin-top: 30px;'>Wishing you all the best!</p>
            ";
            
           $portalUrl = "http://localhost/Capstone/Admin/index.php";
$emailResult = sendEmail($row['email'], $row['username'], $emailSubject, getEmailTemplate($emailSubject, $emailContent, $portalUrl, 'Browse Programs'));

if (!$emailResult['success']) {
    error_log("Failed to send completion email to {$row['email']}: " . $emailResult['message']);
} else {
    error_log("Completion email sent successfully to {$row['email']}");
}
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        error_log("Error sending completion notification: " . $e->getMessage());
    }
}
function sendCancellationNotification($queueId) {
    global $conn;
    
    try {
        $stmt = $conn->prepare(
            "SELECT username, email, program_title FROM application_queue WHERE id = ?"
        );
        $stmt->bind_param("i", $queueId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $message = "Your appointment for \"{$row['program_title']}\" has been cancelled. Please contact the office for more information or to reschedule.";
            
            $notificationStmt = $conn->prepare(
                "INSERT INTO notifications (username, email, message, notification_type) VALUES (?, ?, ?, 'cancellation')"
            );
            $notificationStmt->bind_param("sss", $row['username'], $row['email'], $message);
            $notificationStmt->execute();
            $notificationStmt->close();
            
            // ✅ SEND EMAIL NOTIFICATION
            $emailSubject = "⚠️ Appointment Cancelled - " . $row['program_title'];
            $emailContent = "
                <p>Dear <strong>{$row['username']}</strong>,</p>
                <p>We regret to inform you that your scheduled appointment for <strong>{$row['program_title']}</strong> has been <span style='color: #ef4444; font-weight: 600;'>CANCELLED</span>.</p>
                <div style='background: linear-gradient(135deg, rgba(255, 107, 107, 0.1), rgba(255, 135, 135, 0.1)); padding: 20px; border-radius: 12px; border-left: 4px solid #ef4444; margin: 20px 0;'>
                    <p style='margin: 0 0 10px 0; font-size: 16px; font-weight: 600; color: #5b1111;'>What This Means:</p>
                    <p style='margin: 0; font-size: 14px; color: #5b1111;'>Your previously scheduled appointment is no longer active. This may be due to administrative reasons, schedule conflicts, or other circumstances.</p>
                </div>
                <p><strong>Next Steps:</strong></p>
                <ul style='color: #555555; line-height: 1.8;'>
                    <li>Contact our office for detailed information</li>
                    <li>Ask about rescheduling options if available</li>
                    <li>Provide any additional requirements if needed</li>
                </ul>
                <div style='background: #fff9e6; padding: 15px; border-radius: 8px; border: 2px solid #fbbf24; margin: 20px 0;'>
                    <p style='margin: 0; color: #92400e;'><strong>Need Help?</strong> Please reach out to our office as soon as possible to discuss your options.</p>
                </div>
                <p>We apologize for any inconvenience this may have caused.</p>
                <p style='margin-top: 30px;'>Thank you for your understanding.</p>
            ";
            
            $portalUrl = "http://localhost/Capstone/Admin/index.php";
$emailResult = sendEmail($row['email'], $row['username'], $emailSubject, getEmailTemplate($emailSubject, $emailContent, $portalUrl, 'Contact Us'));

if (!$emailResult['success']) {
    error_log("Failed to send cancellation email to {$row['email']}: " . $emailResult['message']);
} else {
    error_log("Cancellation email sent successfully to {$row['email']}");
}
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        error_log("Error sending cancellation notification: " . $e->getMessage());
    }
}
?>