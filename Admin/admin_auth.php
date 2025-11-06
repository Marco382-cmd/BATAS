<?php
session_start();

// Check if user is logged in and is admin
if (!isset($_SESSION["user_id"]) || !isset($_SESSION["is_admin"]) || $_SESSION["is_admin"] !== true) {
    // Not logged in as admin, redirect to login
    header("Location: ../login/index.php");
    exit();
}

// Optional: Refresh session timeout (30 minutes of inactivity)
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    session_unset();
    session_destroy();
    header("Location: ../login/index.php");
    exit();
}
$_SESSION['last_activity'] = time();
?>