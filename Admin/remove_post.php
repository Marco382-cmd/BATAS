<?php
require 'connect.php';

$data = json_decode(file_get_contents("php://input"), true);
$id = (int)$data['id'];

// Mark as removed
$sql = "UPDATE admin SET action='removed', status='closed' WHERE id=$id";
if ($conn->query($sql) === TRUE) {
    echo json_encode(["status" => "success"]);
} else {
    echo json_encode(["status" => "error", "message" => $conn->error]);
}
