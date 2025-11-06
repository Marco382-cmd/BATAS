<?php
session_start();
require 'connect.php';

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

$username   = $_SESSION['username'];
$program_id = $_POST['program_id'] ?? null;
$category   = $_POST['category'] ?? null;
$email      = $_POST['email'] ?? null;
$subcategory = $_POST['subcategory'] ?? null;

if (!$program_id || !$category || !$email) {
    die("Invalid submission.");
}

// 🔹 Decide which table to insert into
$table = "";
switch (strtolower($category)) {
    case "education":
        $table = "educational_applications";
        break;
    case "medical":
        $table = "medical_applications";
        break;
    case "burial":
        $table = "burial_applications";
        break;
    default:
        die("Unknown category.");
}

// 🔹 File upload handling
$uploadDir = "uploads/";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$attachments = [];
if (!empty($_FILES['attachments']['name'][0])) {
    foreach ($_FILES['attachments']['tmp_name'] as $i => $tmpName) {
        if ($_FILES['attachments']['error'][$i] === UPLOAD_ERR_OK) {
            $filename = time() . "_" . basename($_FILES['attachments']['name'][$i]);
            $targetFile = $uploadDir . $filename;
            if (move_uploaded_file($tmpName, $targetFile)) {
                $attachments[] = $targetFile;
            }
        }
    }
}

$attachments_json = json_encode($attachments);

// 🔹 Insert application into correct table
if ($table === "medical_applications") {
    $stmt = $conn->prepare("INSERT INTO $table (username, email, program_id, subcategory, attachments, status) VALUES (?, ?, ?, ?, ?, 'pending')");
    $stmt->bind_param("ssiss", $username, $email, $program_id, $subcategory, $attachments_json);
} else {
    $stmt = $conn->prepare("INSERT INTO $table (username, email, program_id, attachments, status) VALUES (?, ?, ?, ?, 'pending')");
    $stmt->bind_param("ssis", $username, $email, $program_id, $attachments_json);
}

if ($stmt->execute()) {
    echo "<script>alert('Application submitted successfully!');window.location='index.php';</script>";
} else {
    echo "Error: " . $conn->error;
}
$stmt->close();
$conn->close();
?>
