<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

$applicantsFromDB = [];

// Fetch Educational Applications
$educationalSql = "SELECT 
                    e.id,
                    e.username as name,
                    e.email,
                    e.program_id,
                    a.title as program_title,
                    a.category,
                    a.subcategory,
                    e.status,
                    e.attachments,
                    e.submitted_at as application_date
                  FROM educational_applications e 
                  LEFT JOIN admin a ON e.program_id = a.id
                  ORDER BY e.submitted_at DESC";
$educationalResult = $conn->query($educationalSql);
if ($educationalResult) {
    while ($row = $educationalResult->fetch_assoc()) {
        $row['application_type'] = 'educational';
        $row['requirements_submitted'] = !empty($row['attachments']) && $row['attachments'] !== 'null';
        $applicantsFromDB[] = $row;
    }
}

// Fetch Medical Applications
$medicalSql = "SELECT 
                m.id,
                m.username as name,
                m.email,
                m.program_id,
                a.title as program_title,
                a.category,
                a.subcategory,
                m.status,
                m.attachments,
                m.submitted_at as application_date
              FROM medical_applications m 
              LEFT JOIN admin a ON m.program_id = a.id
              ORDER BY m.submitted_at DESC";
$medicalResult = $conn->query($medicalSql);
if ($medicalResult) {
    while ($row = $medicalResult->fetch_assoc()) {
        $row['application_type'] = 'medical';
        $row['requirements_submitted'] = !empty($row['attachments']) && $row['attachments'] !== 'null';
        $applicantsFromDB[] = $row;
    }
}

// Fetch Burial Applications
$burialSql = "SELECT 
                b.id,
                b.username as name,
                b.email,
                b.program_id,
                a.title as program_title,
                a.category,
                a.subcategory,
                b.status,
                b.attachments,
                b.submitted_at as application_date
              FROM burial_applications b 
              LEFT JOIN admin a ON b.program_id = a.id
              ORDER BY b.submitted_at DESC";
$burialResult = $conn->query($burialSql);
if ($burialResult) {
    while ($row = $burialResult->fetch_assoc()) {
        $row['application_type'] = 'burial';
        $row['requirements_submitted'] = !empty($row['attachments']) && $row['attachments'] !== 'null';
        $applicantsFromDB[] = $row;
    }
}

// Sort all applicants by application date
usort($applicantsFromDB, function($a, $b) {
    return strtotime($b['application_date']) - strtotime($a['application_date']);
});

echo json_encode([
    'status' => 'success',
    'applicants' => $applicantsFromDB
]);

$conn->close();
?>