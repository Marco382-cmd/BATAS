<?php
session_start();
require 'connect.php';

if (!isset($_SESSION['email'])) {
    header("Location: login.php");
    exit();
}

$email = $_SESSION['email'];

// Fetch user info
$stmt = $conn->prepare("SELECT * FROM login WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>BATAS Dashboard</title>
    <link rel="stylesheet" href="style.css"> <!-- Link to your CSS file -->
    <style>
        .dashboard {
            max-width: 800px;
            padding: 2rem;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(139, 92, 246, 0.1), 0 4px 6px rgba(0, 0, 0, 0.05);
            text-align: center;
        }

        .welcome {
            font-size: 1.8rem;
            font-weight: 600;
            background: linear-gradient(135deg, #8b5cf6, #06b6d4);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .email {
            font-size: 1rem;
            color: #6b7280;
            margin-bottom: 1.5rem;
        }

        .card {
            padding: 1.5rem;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            margin-top: 1.5rem;
        }

        .logout-btn {
            background: #ef4444;
            color: white;
            padding: 0.7rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.3s;
        }

        .logout-btn:hover {
            background: #dc2626;
        }

        @media (max-width: 600px) {
            .dashboard {
                padding: 1.2rem;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <div class="welcome">Welcome to BATAS</div>
        <div class="email">Logged in as: <strong><?php echo htmlspecialchars($user['email']); ?></strong></div>

        <div class="card">
            <p>This is your dashboard. From here, you can apply for assistance, check application status, and manage your account.</p>
        </div>

        <form action="logout.php" method="POST" style="margin-top: 2rem;">
            <button class="logout-btn">Logout</button>
        </form>
    </div>
</body>
</html>
