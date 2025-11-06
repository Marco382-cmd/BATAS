<?php
session_start();
require 'connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
    exit;
}

$username = $_SESSION['username'];
$myApplications = [];

// Educational applications - exclude hidden
$sqlEdu = "SELECT ea.id, ea.program_id, ea.status, ea.submitted_at, ea.attachments,
                  a.title, a.category, a.subcategory, a.amount, a.provider
           FROM educational_applications ea
           JOIN admin a ON ea.program_id = a.id
           WHERE ea.username = ? AND (ea.hidden_by_user IS NULL OR ea.hidden_by_user = 0)
           ORDER BY ea.submitted_at DESC";
$stmtEdu = $conn->prepare($sqlEdu);
if ($stmtEdu) {
    $stmtEdu->bind_param("s", $username);
    $stmtEdu->execute();
    $resultEdu = $stmtEdu->get_result();
    while ($row = $resultEdu->fetch_assoc()) {
        $row['application_type'] = 'educational';
        $myApplications[] = $row;
    }
    $stmtEdu->close();
}

// Medical applications - exclude hidden
$sqlMed = "SELECT ma.id, ma.program_id, ma.status, ma.submitted_at, ma.attachments,
                  a.title, a.category, a.subcategory, a.amount, a.provider
           FROM medical_applications ma
           JOIN admin a ON ma.program_id = a.id
           WHERE ma.username = ? AND (ma.hidden_by_user IS NULL OR ma.hidden_by_user = 0)
           ORDER BY ma.submitted_at DESC";
$stmtMed = $conn->prepare($sqlMed);
if ($stmtMed) {
    $stmtMed->bind_param("s", $username);
    $stmtMed->execute();
    $resultMed = $stmtMed->get_result();
    while ($row = $resultMed->fetch_assoc()) {
        $row['application_type'] = 'medical';
        $myApplications[] = $row;
    }
    $stmtMed->close();
}

// Burial applications - exclude hidden
$sqlBur = "SELECT ba.id, ba.program_id, ba.status, ba.submitted_at, ba.attachments,
                  a.title, a.category, a.subcategory, a.amount, a.provider
           FROM burial_applications ba
           JOIN admin a ON ba.program_id = a.id
           WHERE ba.username = ? AND (ba.hidden_by_user IS NULL OR ba.hidden_by_user = 0)
           ORDER BY ba.submitted_at DESC";
$stmtBur = $conn->prepare($sqlBur);
if ($stmtBur) {
    $stmtBur->bind_param("s", $username);
    $stmtBur->execute();
    $resultBur = $stmtBur->get_result();
    while ($row = $resultBur->fetch_assoc()) {
        $row['application_type'] = 'burial';
        $myApplications[] = $row;
    }
    $stmtBur->close();
}

// Sort all applications by submission date (most recent first)
usort($myApplications, function($a, $b) {
    return strtotime($b['submitted_at']) - strtotime($a['submitted_at']);
});

echo json_encode([
    'status' => 'success',
    'applications' => $myApplications
]);
?>