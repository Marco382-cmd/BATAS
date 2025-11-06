<?php
session_start();
require 'connect.php';

// ✅ Check if logged in
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'];

// ✅ Fetch email of logged in user
$email = "";
$resUser = $conn->prepare("SELECT email FROM login WHERE username = ?");
$resUser->bind_param("s", $username);
$resUser->execute();
$resUser->bind_result($email);
$resUser->fetch();
$resUser->close();

// ✅ Fetch available programs
$programsFromDB = [];
$sql = "SELECT id, title, category, subcategory, amount, deadline, status, provider, is_new, description, eligibility, requirements
        FROM admin
        WHERE action = 'available'
        ORDER BY id DESC";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $programsFromDB[] = $row;
    }
}

// ✅ Fetch user's applications from all tables (exclude hidden ones)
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


$myQueue = [];
$queueSql = "SELECT * FROM queue_details WHERE username = ? ORDER BY queue_number ASC";
$stmtQueue = $conn->prepare($queueSql);
if ($stmtQueue) {
    $stmtQueue->bind_param("s", $username);
    $stmtQueue->execute();
    $resultQueue = $stmtQueue->get_result();
    while ($row = $resultQueue->fetch_assoc()) {
        $myQueue[] = $row;
    }
    $stmtQueue->close();
}

// ✅ NEW: Fetch user's notifications
$myNotifications = [];
$notifSql = "SELECT * FROM notifications WHERE username = ? ORDER BY sent_at DESC LIMIT 10";
$stmtNotif = $conn->prepare($notifSql);
if ($stmtNotif) {
    $stmtNotif->bind_param("s", $username);
    $stmtNotif->execute();
    $resultNotif = $stmtNotif->get_result();
    while ($row = $resultNotif->fetch_assoc()) {
        $myNotifications[] = $row;
    }
    $stmtNotif->close();
}

// Count unread notifications
$unreadCount = 0;
foreach ($myNotifications as $notif) {
    if (!$notif['is_read']) {
        $unreadCount++;
    }
}

// Helper function to safely format amount
function formatAmount($amount) {
    return ($amount && is_numeric($amount)) ? number_format((float)$amount) : '0';
}

// Helper function to safely display text
function safeDisplay($text, $default = '') {
    return $text ? htmlspecialchars($text) : $default;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Financial Assistance Portal - Client</title>
<style>
/* BATAS Client Portal - Siling Labuyo Theme */
/* Modern & Vibrant Design matching the login page */

:root {
  --bg-primary: #1a1a2e;
  --bg-secondary: #16213e;
  --bg-accent: #0f3460;
  --panel: #ffffff;
  --panel-2: #f8f9fa;
  --text: #1A1A1A;
  --text-light: #555555;
  --muted: #888888;
  --brand: #C41E3A;
  --brand-light: #E84855;
  --accent: #FF6B6B;
  --success: #4CAF50;
  --success-light: #8BC34A;
  --warning: #fbbf24;
  --danger: #ff6b6b;
  --radius: 16px;
  --shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
  --shadow-hover: 0 15px 40px rgba(196, 30, 58, 0.25);
}

* {
  box-sizing: border-box;
  margin: 0;
  padding: 0;
}

body {
  font-family: 'Inter', 'Segoe UI', -apple-system, BlinkMacSystemFont, sans-serif;
  background: linear-gradient(135deg, #1a1a2e 0%, #16213e 25%, #0f3460 50%, #533483 75%, #943d5c 100%);
  color: var(--text);
  min-height: 100vh;
  overflow: hidden;
  position: relative;
}

/* Animated background decorations */
body::before {
  content: '🌶️';
  position: fixed;
  font-size: 150px;
  opacity: 0.03;
  top: 5%;
  left: 5%;
  animation: float 8s ease-in-out infinite;
  z-index: 0;
  pointer-events: none;
}

body::after {
  content: '🌶️';
  position: fixed;
  font-size: 100px;
  opacity: 0.03;
  bottom: 10%;
  right: 8%;
  animation: float 10s ease-in-out infinite reverse;
  z-index: 0;
  pointer-events: none;
}

@keyframes float {
  0%, 100% {
    transform: translateY(0) rotate(-15deg);
  }
  50% {
    transform: translateY(-30px) rotate(-20deg);
  }
}

/* Sidebar Styling */
.sidebar {
  position: fixed;
  top: 0;
  left: 0;
  width: 260px;
  height: 100vh;
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border-right: 1px solid rgba(196, 30, 58, 0.1);
  padding: 30px 20px;
  display: flex;
  flex-direction: column;
  z-index: 100;
  overflow-y: auto;
  box-shadow: 5px 0 30px rgba(0, 0, 0, 0.1);
}

.sidebar h2 {
  font-size: 2rem;
  font-weight: 900;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 50%, #FF6B6B 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  margin-bottom: 30px;
  letter-spacing: 2px;
  position: relative;
  padding-bottom: 15px;
}

.sidebar h2::after {
  content: '';
  position: absolute;
  bottom: 0;
  left: 0;
  width: 60px;
  height: 4px;
  background: linear-gradient(90deg, #C41E3A 0%, #E84855 100%);
  border-radius: 2px;
}

.nav {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.nav button {
  padding: 14px 18px;
  border: none;
  border-radius: 14px;
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  cursor: pointer;
  text-align: left;
  font-size: 14px;
  font-weight: 600;
  color: var(--text-light);
  transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
  position: relative;
  border: 2px solid transparent;
}

.nav button:hover:not(.active) {
  background: linear-gradient(135deg, #FFE8EA 0%, #FFD5D8 100%);
  color: var(--brand);
  transform: translateX(5px);
  border-color: rgba(196, 30, 58, 0.2);
}

.nav button.active {
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  color: white;
  box-shadow: 
    0 8px 20px rgba(196, 30, 58, 0.35),
    0 0 0 3px rgba(196, 30, 58, 0.1);
  transform: translateX(5px) scale(1.02);
}

.notification-badge {
  position: absolute;
  top: -6px;
  right: -6px;
  background: linear-gradient(135deg, var(--danger), #ff8787);
  color: white;
  border-radius: 50%;
  width: 24px;
  height: 24px;
  font-size: 11px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  box-shadow: 0 4px 10px rgba(255, 107, 107, 0.4);
  animation: pulse 2s ease-in-out infinite;
}

@keyframes pulse {
  0%, 100% {
    transform: scale(1);
  }
  50% {
    transform: scale(1.1);
  }
}

/* Main Content Area */
.main {
  margin-left: 260px;
  height: 100vh;
  overflow-y: auto;
  padding: 30px;
  position: relative;
  z-index: 1;
}

/* Header Styling */
.app-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 25px;
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  padding: 20px 25px;
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  border: 1px solid rgba(196, 30, 58, 0.1);
}

.brand {
  display: flex;
  align-items: center;
  gap: 12px;
  font-weight: 700;
  font-size: 16px;
  color: var(--text);
}

/* Button Styling */
.btn {
  border: 2px solid #E5E5E5;
  background: linear-gradient(135deg, #FFFFFF 0%, #F9F9F9 100%);
  color: var(--text);
  padding: 10px 20px;
  border-radius: 14px;
  cursor: pointer;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
  font-size: 14px;
  font-weight: 600;
}

.btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
  border-color: var(--brand);
}

.btn.primary {
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 50%, #FF6B6B 100%);
  background-size: 200% 100%;
  border: none;
  color: white;
  box-shadow: 0 10px 30px rgba(196, 30, 58, 0.4);
  position: relative;
  overflow: hidden;
}

.btn.primary::before {
  content: '';
  position: absolute;
  top: 0;
  left: -100%;
  width: 100%;
  height: 100%;
  background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
  transition: left 0.5s;
}

.btn.primary:hover::before {
  left: 100%;
}

.btn.primary:hover {
  transform: translateY(-3px) scale(1.02);
  box-shadow: 0 15px 40px rgba(196, 30, 58, 0.5);
  background-position: 100% 0;
}

.btn:disabled,
.btn.disabled {
  background: #e5e7eb;
  border-color: #d1d5db;
  color: #9ca3af;
  cursor: not-allowed;
  box-shadow: none;
  transform: none;
}

/* Card Styling */
.card {
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(196, 30, 58, 0.1);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  position: relative;
  transition: all 0.3s ease;
}

.card:hover {
  box-shadow: var(--shadow-hover);
  transform: translateY(-2px);
}

.card .card-body {
  padding: 20px;
}

/* Form Elements */
label {
  font-size: 13px;
  color: var(--text-light);
  font-weight: 600;
  display: block;
  margin-bottom: 6px;
}

input[type="text"],
input[type="email"],
input[type="password"],
select {
  width: 100%;
  padding: 12px 16px;
  border-radius: 12px;
  border: 2px solid #E5E5E5;
  background: linear-gradient(135deg, #FFFFFF 0%, #F9F9F9 100%);
  color: var(--text);
  font-size: 14px;
  font-weight: 500;
  transition: all 0.3s ease;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
}

input:hover,
select:hover {
  border-color: #C8C8C8;
}

input:focus,
select:focus {
  outline: none;
  border-color: var(--brand);
  background: #FFFFFF;
  box-shadow: 
    0 0 0 4px rgba(196, 30, 58, 0.08),
    0 4px 12px rgba(196, 30, 58, 0.15);
  transform: translateY(-2px);
}

/* Filters Row */
.filters-row {
  display: flex;
  flex-wrap: wrap;
  gap: 15px;
  align-items: flex-end;
  width: 100%;
}

.filters-row > div {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-width: 160px;
}

/* Badge Styling */
.badge {
  font-size: 12px;
  padding: 6px 12px;
  border-radius: 999px;
  border: 2px solid;
  background: var(--panel-2);
  color: var(--muted);
  font-weight: 600;
  display: inline-block;
}

#resultCount {
  position: absolute;
  top: -12px;
  left: 20px;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  color: white;
  border: none;
  font-weight: 700;
  box-shadow: 0 6px 20px rgba(196, 30, 58, 0.4);
  padding: 8px 16px;
  border-radius: 20px;
  font-size: 13px;
}


/* ========================================
   ENHANCED PROGRAM CARD STYLES
   Replace the existing .program styles in your CSS
   ======================================== */

/* Programs List - Full Width Cards */
.programs {
  display: flex;
  flex-direction: column;
  gap: 25px;
  margin-top: 20px;
}

.program {
  width: 100%;
  position: relative;
  overflow: hidden;
  transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.program:hover {
  transform: translateY(-5px) scale(1.01);
  box-shadow: 0 20px 50px rgba(196, 30, 58, 0.3);
}

/* NEW Tag Enhancement */
.program .tag {
  position: absolute;
  top: 20px;
  right: 20px;
  font-size: 13px;
  padding: 8px 18px;
  border-radius: 999px;
  background: linear-gradient(135deg, #C41E3A, #E84855);
  color: white;
  font-weight: 800;
  box-shadow: 0 6px 16px rgba(196, 30, 58, 0.4);
  z-index: 1;
  text-transform: uppercase;
  letter-spacing: 1px;
  animation: tagPulse 2s ease-in-out infinite;
}

@keyframes tagPulse {
  0%, 100% {
    transform: scale(1);
    box-shadow: 0 6px 16px rgba(196, 30, 58, 0.4);
  }
  50% {
    transform: scale(1.05);
    box-shadow: 0 8px 20px rgba(196, 30, 58, 0.6);
  }
}

/* Card Body Layout */
.program .card-body {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 30px;
}

/* Program Title - BIGGER */
.program h3 {
  margin: 15px 0 10px 0;
  font-size: 28px; /* INCREASED from 18px */
  font-weight: 900; /* BOLDER */
  color: var(--text);
  line-height: 1.3;
  letter-spacing: -0.5px;
  background: linear-gradient(135deg, #1A1A1A 0%, #555555 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

/* Subcategory Text - BIGGER & MORE PROMINENT */
.subcategory-text {
  font-weight: 700;
  font-size: 18px; /* INCREASED */
  color: var(--brand);
  margin: 8px 0 12px 0;
  padding: 8px 0;
  border-left: 4px solid var(--brand);
  padding-left: 12px;
  background: linear-gradient(90deg, rgba(196, 30, 58, 0.1) 0%, transparent 100%);
}

/* Meta Information */
.meta {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin: 12px 0;
}

/* Pills - ENHANCED */
.pill {
  padding: 10px 18px; /* BIGGER padding */
  border-radius: 999px;
  border: 2px dashed #cbd5e1;
  font-size: 14px; /* INCREASED from 12px */
  font-weight: 700; /* BOLDER */
  letter-spacing: 0.5px;
  transition: all 0.3s ease;
}

.pill:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.pill.provider {
  background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
  color: white;
  border: none;
  box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
}

.pill.category {
  background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
  color: white;
  border: none;
  box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
}

.pill.subcategory {
  background: linear-gradient(135deg, var(--brand), var(--brand-light));
  color: white;
  border: none;
  box-shadow: 0 4px 10px rgba(196, 30, 58, 0.3);
  font-size: 15px; /* Slightly bigger for subcategory */
}

/* Badges - BIGGER & MORE VISIBLE */
.badge {
  font-size: 15px; /* INCREASED from 12px */
  padding: 10px 18px; /* BIGGER padding */
  border-radius: 999px;
  border: 2px solid;
  font-weight: 700; /* BOLDER */
  display: inline-flex;
  align-items: center;
  gap: 6px;
  transition: all 0.3s ease;
}

.badge:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

/* Amount Badge - MOST PROMINENT */
.badge.amount {
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  color: white;
  border: none;
  font-size: 18px; /* BIGGEST badge */
  font-weight: 900;
  box-shadow: 0 6px 16px rgba(16, 185, 129, 0.4);
  letter-spacing: 0.5px;
}

.badge.amount::before {
  content: '💰';
  font-size: 16px;
}

/* Deadline Badge */
.badge.deadline {
  background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
  color: white;
  border: none;
  box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
}

.badge.deadline::before {
  content: '📅';
  font-size: 14px;
}

/* Status Badges */
.badge.status {
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 1px;
}

.status-open {
  color: white;
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  border: none;
  box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);
}

.status-open::before {
  content: '✅';
  font-size: 14px;
}

.status-closed {
  color: white;
  background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
  border: none;
  box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
}

.status-closed::before {
  content: '🚫';
  font-size: 14px;
}

/* Eligibility Badge */
.badge.eligibility {
  background: rgba(139, 92, 246, 0.15);
  color: #7c3aed;
  border-color: rgba(139, 92, 246, 0.4);
}

.badge.eligibility::before {
  content: 'ℹ️';
  font-size: 14px;
}


/* CTA Buttons */
.cta {
  display: flex;
  gap: 12px;
  margin-top: 20px;
  padding-top: 20px;
  border-top: 2px solid rgba(196, 30, 58, 0.1);
}

.cta button {
  flex: 0 0 auto; /* Changed from flex: 1 to prevent stretching */
  min-width: 100px; /* Minimum button width */
  max-width: 140px; /* Maximum button width */
  font-size: 14px; /* Normal size */
  padding: 10px 20px; /* Normal padding */
  font-weight: 600; /* Normal weight */
  transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.cta button:not(.primary) {
  background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
  border: 2px solid #d1d5db;
  position: relative;
  overflow: hidden;
}

.cta button:not(.primary):hover {
  background: linear-gradient(135deg, #e5e7eb 0%, #d1d5db 100%);
  transform: translateY(-3px);
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
}

.cta button.primary {
  font-size: 14px; /* Same as other buttons */
  font-weight: 600; /* Same as other buttons */
}

/* Additional Enhancement: Gradient Background for Cards */
.program .card-body::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 6px;
  background: linear-gradient(90deg, #C41E3A 0%, #E84855 50%, #FF6B6B 100%);
  border-radius: var(--radius) var(--radius) 0 0;
}

/* Icon Enhancement for Better Visual Hierarchy */
.program .card-body {
  position: relative;
  padding-top: 35px;
}



/* Application Cards */
.applications-list,
.queue-list,
.notification-list {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.application-card,
.queue-card {
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(196, 30, 58, 0.1);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 20px;
  transition: all 0.3s ease;
}

.application-card:hover,
.queue-card:hover {
  box-shadow: var(--shadow-hover);
  transform: translateX(5px);
}

.application-title,
.queue-number {
  font-size: 20px;
  font-weight: 700;
  margin: 0 0 12px 0;
  color: var(--text);
}

.queue-number {
  font-size: 28px;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.application-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 15px;
}

.status-badge {
  font-size: 11px;
  padding: 6px 14px;
  border-radius: 999px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.status-pending,
.status-queued {
  background: rgba(251, 191, 36, 0.15);
  color: #92400e;
  border: 2px solid rgba(251, 191, 36, 0.4);
}

.status-approved,
.status-completed {
  background: rgba(76, 175, 80, 0.15);
  color: #2C7A3F;
  border: 2px solid rgba(76, 175, 80, 0.4);
}

.status-rejected,
.status-cancelled {
  background: rgba(255, 107, 107, 0.15);
  color: #5b1111;
  border: 2px solid rgba(255, 107, 107, 0.4);
}

.status-scheduled {
  background: rgba(196, 30, 58, 0.15);
  color: #8B1C2C;
  border: 2px solid rgba(196, 30, 58, 0.4);
}

.application-details {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 15px;
  font-size: 14px;
}

.detail-item {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.detail-label {
  font-size: 12px;
  color: var(--muted);
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.detail-value {
  color: var(--text);
  font-weight: 600;
}

/* Statistics Grid */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 20px;
  margin-bottom: 30px;
}

.stat-card {
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(196, 30, 58, 0.1);
  border-radius: var(--radius);
  padding: 25px;
  text-align: center;
  box-shadow: var(--shadow);
  transition: all 0.3s ease;
}

.stat-card:hover {
  box-shadow: var(--shadow-hover);
  transform: translateY(-5px);
}

.stat-number {
  font-size: 2.5rem;
  font-weight: 900;
  margin-bottom: 10px;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.stat-label {
  font-size: 13px;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: 1px;
  font-weight: 700;
}

.notification-item {
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(196, 30, 58, 0.1);
  border-radius: var(--radius);
  padding: 16px;
  position: relative;
  transition: all 0.3s ease;
}

.notification-item:hover {
  box-shadow: var(--shadow);
  transform: translateX(5px);
}

.notification-item.unread {
  border-left: 5px solid var(--brand);
  background: linear-gradient(135deg, var(--brand) 0%, var(--brand-light) 100%);
  box-shadow: 0 8px 20px rgba(196, 30, 58, 0.4);
}

.notification-item.unread .notification-meta,
.notification-item.unread .notification-message {
  color: white !important;
}

.notification-item.unread::before {
  content: '';
  position: absolute;
  top: 16px;
  right: 16px;
  width: 10px;
  height: 10px;
  background: white;
  border-radius: 50%;
  box-shadow: 0 0 10px rgba(255, 255, 255, 0.8);
  animation: pulse 2s ease-in-out infinite;
}

.notification-meta {
  font-size: 12px;
  color: var(--muted);
  margin-bottom: 8px;
  font-weight: 600;
}

.notification-message {
  font-size: 14px;
  line-height: 1.5;
  color: var(--text);
  font-weight: 500;
}

/* Empty State */
.no-applications {
  text-align: center;
  padding: 60px 20px;
  color: var(--muted);
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border-radius: var(--radius);
  border: 2px dashed rgba(196, 30, 58, 0.2);
}

.no-applications-icon {
  font-size: 64px;
  margin-bottom: 20px;
  filter: grayscale(50%);
  opacity: 0.5;
}

.no-applications h3 {
  font-size: 24px;
  font-weight: 700;
  margin-bottom: 12px;
  color: var(--text);
}

.no-applications p {
  font-size: 15px;
  line-height: 1.6;
  max-width: 500px;
  margin: 0 auto;
}

/* Modal Styling */
.modal {
  display: none;
  position: fixed;
  z-index: 1000;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
  overflow: auto;
  background: rgba(0, 0, 0, 0.7);
  backdrop-filter: blur(5px);
}

.modal-content {
  background: white;
  margin: 5% auto;
  padding: 30px;
  border-radius: var(--radius);
  max-width: 650px;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20px;
  padding-bottom: 15px;
  border-bottom: 2px solid rgba(196, 30, 58, 0.1);
}

.modal-header h3 {
  font-size: 22px;
  font-weight: 700;
  color: var(--text);
}

.close {
  cursor: pointer;
  font-size: 28px;
  font-weight: bold;
  color: var(--danger);
  transition: all 0.3s ease;
  line-height: 1;
}

.close:hover {
  color: #c41e3a;
  transform: scale(1.2) rotate(90deg);
}

.upload-area {
  margin-top: 20px;
  padding: 20px;
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  border: 2px dashed rgba(196, 30, 58, 0.3);
  border-radius: var(--radius);
}

.upload-field {
  margin-bottom: 15px;
}

.upload-field label {
  font-size: 13px;
  font-weight: 600;
  display: block;
  margin-bottom: 8px;
  color: var(--text);
}

.upload-field input[type="file"] {
  display: block;
  padding: 10px;
  border: 2px solid #E5E5E5;
  border-radius: 12px;
  background: white;
  width: 100%;
  font-size: 14px;
  cursor: pointer;
  transition: all 0.3s ease;
}

.upload-field input[type="file"]:hover {
  border-color: var(--brand);
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  margin-top: 25px;
  padding-top: 20px;
  border-top: 2px solid rgba(196, 30, 58, 0.1);
}

/* Scrollbar Styling */
::-webkit-scrollbar {
  width: 10px;
  height: 10px;
}

::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.1);
  border-radius: 10px;
}

::-webkit-scrollbar-thumb {
  background: linear-gradient(135deg, #C41E3A, #E84855);
  border-radius: 10px;
}

::-webkit-scrollbar-thumb:hover {
  background: linear-gradient(135deg, #8B1C2C, #C41E3A);
}
/* Profile section in sidebar */
.sidebar-profile {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 25px;
}

.profile-picture {
  width: 50px;
  height: 50px;
  border-radius: 50%;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-weight: 700;
  font-size: 20px;
  box-shadow: 0 4px 12px rgba(196, 30, 58, 0.3);
}

.profile-picture img {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  object-fit: cover;
}

.profile-info h3 {
  font-size: 1.2rem;
  font-weight: 700;
  color: var(--text);
  margin: 0;
  line-height: 1.2;
}

.profile-info p {
  font-size: 12px;
  color: var(--muted);
  margin: 0;
}

/* Hamburger menu button */
.menu-toggle {
  display: none;
  position: fixed;
  top: 20px;
  left: 20px;
  z-index: 102;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  border: none;
  border-radius: 12px;
  width: 50px;
  height: 50px;
  cursor: pointer;
  box-shadow: 0 8px 20px rgba(196, 30, 58, 0.4);
  transition: all 0.3s ease;
}

.menu-toggle:hover {
  transform: scale(1.05);
  box-shadow: 0 10px 30px rgba(196, 30, 58, 0.5);
}

.menu-toggle span {
  display: block;
  width: 25px;
  height: 3px;
  background: white;
  border-radius: 3px;
  margin: 5px auto;
  transition: all 0.3s ease;
}

.menu-toggle.active span:nth-child(1) {
  transform: rotate(45deg) translate(7px, 7px);
}

.menu-toggle.active span:nth-child(2) {
  opacity: 0;
}

.menu-toggle.active span:nth-child(3) {
  transform: rotate(-45deg) translate(7px, -7px);
}

/* Sidebar overlay for mobile */
.sidebar-overlay {
  display: none;
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0, 0, 0, 0.5);
  z-index: 99;
  backdrop-filter: blur(5px);
}

.sidebar-overlay.active {
  display: block;
}

/* Delete notification button styles */
.btn-delete-notification:hover {
    color: #c41e3a !important;
    transform: scale(1.2);
}

.notification-item {
    position: relative;
    transition: all 0.3s ease;
}

.notification-item.deleting {
    opacity: 0;
    transform: translateX(20px);
}

/* Delete all read button hover effect */
#deleteAllReadBtn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(255, 107, 107, 0.4) !important;
}
/* Notifications Section Heading */
#notificationsSection h2,
#myAppSection h2,
#queueSection h2 {
  color: white;
  text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
  margin-bottom: 20px;
}
/* Delete button styles */
.btn-delete {
    background: linear-gradient(135deg, #ff6b6b 0%, #ff8787 100%);
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(255, 107, 107, 0.3);
}

.btn-delete:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(255, 107, 107, 0.5);
}

.btn-delete:disabled {
    background: #e5e7eb;
    color: #9ca3af;
    cursor: not-allowed;
    box-shadow: none;
    transform: none;
}

.application-card.deleting,
.queue-card.deleting {
    opacity: 0;
    transform: translateX(-20px);
    transition: all 0.3s ease;
}

.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 15px;
    padding-top: 15px;
    border-top: 2px solid rgba(196, 30, 58, 0.1);
}

/* Toast Notification Styles */
.auto-refresh-toast {
    position: fixed;
    bottom: -100px;
    left: 50%;
    transform: translateX(-50%);
    background: white;
    padding: 16px 24px;
    border-radius: 12px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
    display: flex;
    align-items: center;
    gap: 12px;
    z-index: 10000;
    transition: bottom 0.3s ease;
    border: 2px solid rgba(196, 30, 58, 0.2);
    min-width: 300px;
    max-width: 500px;
}

.auto-refresh-toast.show {
    bottom: 30px;
}

.auto-refresh-toast.success {
    background: linear-gradient(135deg, #4CAF50 0%, #8BC34A 100%);
    color: white;
    border-color: #4CAF50;
}

.auto-refresh-toast.notification {
    background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
    color: white;
    border-color: #C41E3A;
}

.auto-refresh-toast.queue {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    color: white;
    border-color: #fbbf24;
}

.auto-refresh-toast.program {
    background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
    color: white;
    border-color: #0ea5e9;
}

.toast-icon {
    font-size: 24px;
    line-height: 1;
}

.toast-message {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.4;
}

@media (max-width: 768px) {
  body {
    overflow: auto;
  }

  .menu-toggle {
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
  }

  .sidebar {
    position: fixed;
    width: 280px;
    height: 100vh;
    top: 0;
    left: -280px;
    border-right: 1px solid rgba(196, 30, 58, 0.2);
    padding: 20px;
    flex-direction: column;
    z-index: 101;
    transition: left 0.3s ease;
  }

  .sidebar.active {
    left: 0;
  }

  .sidebar h2 {
    display: none;
  }

  .nav {
    flex-direction: column;
    gap: 10px;
  }

  .nav button {
    font-size: 14px;
    padding: 12px 16px;
    text-align: left;
  }

  .main {
    margin-left: 0;
    margin-top: 0;
    height: 100vh;
    padding: 90px 20px 20px 20px;
  }

  .filters-row {
    flex-direction: column;
  }

  .filters-row > div {
    min-width: 100%;
  }

  .application-details {
    grid-template-columns: 1fr;
  }

  .stats-grid {
    grid-template-columns: 1fr 1fr;
  }

 .program h3 {
    font-size: 22px; /* Slightly smaller on mobile but still prominent */
  }
  
  .subcategory-text {
    font-size: 16px;
  }
  
  .badge {
    font-size: 13px;
    padding: 8px 14px;
  }
  
  .badge.amount {
    font-size: 16px;
  }
  
  .pill {
    font-size: 13px;
    padding: 8px 14px;
  }
  
  .cta {
    flex-direction: column;
  }
  
  .cta button {
    width: 100%;
  }
}

/* Custom Selection Color */
::selection {
  background: rgba(196, 30, 58, 0.2);
  color: #C41E3A;
}

/* Smooth transitions */
* {
  -webkit-tap-highlight-color: transparent;
}
</style>
</head>
<body>

<!-- Hamburger Menu Button -->
<button class="menu-toggle" id="menuToggle">
    <span></span>
    <span></span>
    <span></span>
</button>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-profile">
        <div class="profile-picture">
            <!-- Option 1: Use initials if no image -->
            <?php echo strtoupper(substr($username, 0, 1)); ?>
            
            <!-- Option 2: If you want to use an actual image, replace above with:
            <img src="path/to/profile-image.jpg" alt="Profile">
            -->
        </div>
        <div class="profile-info">
            <h3><?php echo htmlspecialchars($username); ?></h3>
            <p>Client Account</p>
        </div>
    </div>
    
    <nav class="nav">
        <button id="tabAvailable" class="active" onclick="showTab('available')">Available Assistance</button>
        <button id="tabMyApp" onclick="showTab('myapp')">My Applications (<?php echo count($myApplications); ?>)</button>
        <button id="tabQueue" onclick="showTab('queue')">My Queue (<?php echo count($myQueue); ?>)</button>
        <button id="tabNotifications" onclick="showTab('notifications')">
            Notifications
            <?php if ($unreadCount > 0): ?>
                <span class="notification-badge"><?php echo $unreadCount; ?></span>
            <?php endif; ?>
        </button>
    </nav>
    
    <div style="margin-top:auto;">
        <form action="logout.php" method="post">
            <button type="submit" class="btn" style="width:100%">Logout</button>
        </form>
    </div>
</aside>

<!-- Main Content -->
<div class="main">
<header class="app-header">
    <div class="brand">Financial Assistance Portal</div>
</header>

<!-- Available Assistance -->
<section id="availableSection">
    <main>
    <!-- Filters -->
    <div class="card" style="margin-bottom:16px">
    <div class="card-body">
    <span class="badge" id="resultCount">0 programs</span>
    <div class="filters-row">
        <div>
            <label>Search</label>
            <input id="search" type="text" oninput="renderPrograms()" placeholder="e.g., tuition, medical">
        </div>
        <div>
            <label>Category</label>
            <select id="category" onchange="renderPrograms()">
                <option value="">All</option>
                <option>Education</option>
                <option>Medical</option>
                <option>Burial</option>
            </select>
        </div>
        <div>
            <label>Status</label>
            <select id="status" onchange="renderPrograms()">
                <option value="">All</option>
                <option value="open">Open</option>
                <option value="closed">Closed</option>
            </select>
        </div>
        <div>
            <label>Sort</label>
            <select id="sort" onchange="renderPrograms()">
                <option value="recent">Most recent</option>
                <option value="deadline">Deadline</option>
                <option value="amount">Amount</option>
            </select>
        </div>
    </div>
    </div>
    </div>

    <!-- Results -->
    <div class="programs" id="programs"></div>
    </main>
</section>


<!-- My Applications -->
<section id="myAppSection" style="display:none">
    <h2 style="color: white; text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);">My Applications</h2>
    <?php if (empty($myApplications)): ?>
        <div class="no-applications">
            <div class="no-applications-icon">📋</div>
            <h3>No Applications Yet</h3>
            <p>You haven't submitted any applications. Browse available assistance programs and apply for the ones that match your needs.</p>
        </div>
    <?php else: ?>
        <div class="applications-list" id="applicationsList">
            <?php foreach ($myApplications as $app): ?>
                <div class="application-card" data-application-id="<?php echo $app['id']; ?>" data-application-type="<?php echo $app['application_type']; ?>">
                    <div class="application-header">
                        <h3 class="application-title"><?php echo safeDisplay($app['title']); ?></h3>
                    </div>
                    
                    <div class="application-meta">
                        <span class="status-badge status-<?php echo $app['status']; ?>">
                            <?php echo ucfirst($app['status']); ?>
                        </span>
                        <span class="badge"><?php echo safeDisplay($app['category']); ?></span>
                        <?php if (!empty($app['subcategory'])): ?>
                            <span class="badge"><?php echo safeDisplay($app['subcategory']); ?></span>
                        <?php endif; ?>
                        <span class="badge">₱<?php echo formatAmount($app['amount']); ?></span>
                    </div>
                    
                    <div class="application-details">
                        <div class="detail-item">
                            <span class="detail-label">Provider</span>
                            <span class="detail-value"><?php echo safeDisplay($app['provider'], 'N/A'); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Submitted</span>
                            <span class="detail-value"><?php echo $app['submitted_at'] ? date('M j, Y g:i A', strtotime($app['submitted_at'])) : 'N/A'; ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Application ID</span>
                            <span class="detail-value">#<?php echo $app['application_type']; ?>-<?php echo $app['id']; ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Program ID</span>
                            <span class="detail-value">#<?php echo $app['program_id']; ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($app['attachments'])): ?>
                        <?php
                        $attachments = json_decode($app['attachments'], true);
                        $attachmentCount = is_array($attachments) ? count($attachments) : 0;
                        ?>
                        <div class="attachments-count">
                            📎 <?php echo $attachmentCount; ?> attachment<?php echo $attachmentCount !== 1 ? 's' : ''; ?> submitted
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($app['status'] === 'pending'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(251,191,36,.1);border-radius:8px;font-size:13px;color:#92400e">
                            ⏳ Your application is being reviewed. You will be notified once a decision is made.
                        </div>
                    <?php elseif ($app['status'] === 'approved'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(50,210,150,.1);border-radius:8px;font-size:13px;color:#072">
                            ✅ Congratulations! Your application has been approved. Check the Queue tab for your position.
                        </div>
                    <?php elseif ($app['status'] === 'rejected'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(255,107,107,.1);border-radius:8px;font-size:13px;color:#5b1111">
                            ❌ Your application was not approved. You may contact the provider for more information.
                        </div>
                    <?php endif; ?>
                    
                    <!-- ✅ DELETE BUTTON FOR ALL APPLICATIONS -->
                    <div class="action-buttons">
                        <button class="btn-delete" onclick="deleteApplication(<?php echo $app['id']; ?>, '<?php echo $app['application_type']; ?>')">
                            🗑️ Delete
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>


<!-- ✅ NEW: My Queue Section -->
<section id="queueSection" style="display:none">
    <h2 style="color: white; text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);">My Queue Status</h2>
    
    <?php if (empty($myQueue)): ?>
        <div class="no-applications">
            <div class="no-applications-icon">🕐</div>
            <h3>Not in Queue Yet</h3>
            <p>You don't have any approved applications in the queue. Once your applications are approved, you'll be added to the queue and can track your position here.</p>
        </div>
    <?php else: ?>
        <!-- Queue Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number" style="color:var(--brand)"><?php echo count($myQueue); ?></div>
                <div class="stat-label">Total Queue Items</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color:var(--warning)">
                    <?php echo count(array_filter($myQueue, function($q) { return $q['status'] === 'queued'; })); ?>
                </div>
                <div class="stat-label">Waiting</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color:var(--brand)">
                    <?php echo count(array_filter($myQueue, function($q) { return $q['status'] === 'scheduled'; })); ?>
                </div>
                <div class="stat-label">Scheduled</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color:var(--success)">
                    <?php echo count(array_filter($myQueue, function($q) { return $q['status'] === 'completed'; })); ?>
                </div>
                <div class="stat-label">Completed</div>
            </div>
        </div>

        <!-- Queue List -->
        <div class="queue-list" id="queueList">
            <?php foreach ($myQueue as $queueItem): ?>
                <div class="queue-card" data-queue-id="<?php echo $queueItem['id']; ?>">
                    <div class="queue-number">Queue #<?php echo $queueItem['queue_number']; ?></div>
                    <span class="status-badge status-<?php echo $queueItem['status']; ?>">
                        <?php echo ucfirst($queueItem['status']); ?>
                    </span>
                    
                    <div class="application-details" style="margin-top:12px;">
                        <div class="detail-item">
                            <span class="detail-label">Program</span>
                            <span class="detail-value"><?php echo safeDisplay($queueItem['program_title']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Category</span>
                            <span class="detail-value"><?php echo safeDisplay($queueItem['category']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Added to Queue</span>
                            <span class="detail-value">
                                <?php echo $queueItem['created_at'] ? date('M j, Y g:i A', strtotime($queueItem['created_at'])) : 'N/A'; ?>
                            </span>
                        </div>
                        <?php if ($queueItem['scheduled_date']): ?>
                        <div class="detail-item">
                            <span class="detail-label">Scheduled Date</span>
                            <span class="detail-value">
                                <?php echo date('M j, Y', strtotime($queueItem['scheduled_date'])); ?>
                                <?php if ($queueItem['scheduled_time']): ?>
                                    at <?php echo date('g:i A', strtotime($queueItem['scheduled_time'])); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($queueItem['notes']): ?>
                        <div style="margin-top:12px;padding:8px;background:var(--panel-2);border-radius:8px;font-size:13px;">
                            <strong>Notes:</strong> <?php echo safeDisplay($queueItem['notes']); ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($queueItem['status'] === 'queued'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(251,191,36,.1);border-radius:8px;font-size:13px;color:#92400e">
                            ⏳ You are currently in the queue. You will be notified when your appointment is scheduled.
                        </div>
                    <?php elseif ($queueItem['status'] === 'scheduled'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(43,98,255,.1);border-radius:8px;font-size:13px;color:#1741d0">
                            📅 Your appointment has been scheduled! Please be present at the scheduled date and time.
                        </div>
                    <?php elseif ($queueItem['status'] === 'completed'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(50,210,150,.1);border-radius:8px;font-size:13px;color:#072">
                            ✅ Assistance has been provided. Thank you for using our service.
                        </div>
                    <?php elseif ($queueItem['status'] === 'cancelled'): ?>
                        <div style="margin-top:12px;padding:8px;background:rgba(255,107,107,.1);border-radius:8px;font-size:13px;color:#5b1111">
                            ❌ This appointment was cancelled. Please contact the provider for more information.
                        </div>
                    <?php endif; ?>
                    
                    <!-- ✅ DELETE BUTTON FOR ALL QUEUE ITEMS -->
                    <div class="action-buttons">
                        <button class="btn-delete" onclick="deleteQueue(<?php echo $queueItem['id']; ?>)">
                            🗑️ Delete
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<!-- ✅ NEW: Notifications Section -->
<section id="notificationsSection" style="display:none">
    <h2 style="color: white; text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);">Notifications</h2>
    
    <?php if (empty($myNotifications)): ?>
        <div class="no-applications">
            <div class="no-applications-icon">🔔</div>
            <h3>No Notifications</h3>
            <p>You don't have any notifications yet. You'll receive notifications about your application status, queue updates, and scheduled appointments.</p>
        </div>
    <?php else: ?>
        <div style="margin-bottom:16px; display:flex; gap:10px; flex-wrap:wrap;">
            <button class="btn" onclick="deleteAllRead()" id="deleteAllReadBtn"
                    style="background: linear-gradient(135deg, #ff6b6b 0%, #ff8787 100%); color: white; border: none;">
                Delete All Read
            </button>
        </div>
        
        <div class="notification-list" id="notificationList">
            <?php foreach ($myNotifications as $notification): ?>
                <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?>" 
                     data-notification-id="<?php echo $notification['id']; ?>">
                    <div style="display:flex; justify-content:space-between; align-items:start; margin-bottom:8px;">
                        <div class="notification-meta">
                            <?php echo date('M j, Y g:i A', strtotime($notification['sent_at'])); ?>
                            • <?php echo ucfirst($notification['notification_type']); ?>
                            <?php if (!$notification['is_read']): ?>
                                • <strong>New</strong>
                            <?php endif; ?>
                        </div>
                        <button class="btn-delete-notification" 
                                onclick="deleteNotification(<?php echo $notification['id']; ?>)"
                                title="Delete notification"
                                style="background: transparent; border: none; color: #ff6b6b; cursor: pointer; font-size: 18px; padding: 4px 8px; transition: all 0.3s ease;">
                            ×
                        </button>
                    </div>
                    <div class="notification-message">
                        <?php echo safeDisplay($notification['message']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

</div> <!-- end main -->

<!-- Requirements Modal -->
<div id="requirementsModal" class="modal">
<div class="modal-content">
<div class="modal-header">
<h3 id="modalTitle">Program Requirements</h3>
<span class="close" onclick="closeModal()">&times;</span>
</div>
<div id="modalBody"></div>
<form id="applyForm" method="post" action="submit_application.php" enctype="multipart/form-data">
    <input type="hidden" name="program_id" id="programId">
    <input type="hidden" name="category" id="programCategory">
    <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>"><!-- ✅ Added email -->
    <input type="hidden" name="subcategory" id="programSubcategory"><!-- ✅ For medical -->
    <div id="uploadFields" class="upload-area"></div>
    <div class="modal-footer">
        <button type="submit" class="btn primary">Submit Application</button>
    </div>
</form>
</div>
</div>

<template id="programCardTpl">
<article class="card program" style="position:relative">
<span class="tag">New</span>
<div class="card-body">
<div class="meta">
<span class="pill provider"></span>
<span class="pill category"></span>
</div>
<h3 class="title" style="margin:8px 0"></h3>
<p class="subcategory-text" style="font-weight:600;color:var(--brand);"></p>
<div class="meta" style="margin-top:8px">
<span class="badge amount"></span>
<span class="badge deadline"></span>
<span class="badge status"></span>
<span class="badge eligibility"></span>
</div>
<div class="cta">
<button class="btn">Details</button>
<button class="btn primary applyBtn">Apply</button>
</div>
</div>
</article>
</template>

<script>
const programs = <?php echo json_encode($programsFromDB); ?>;
const myQueue = <?php echo json_encode($myQueue); ?>;
const myNotifications = <?php echo json_encode($myNotifications); ?>;

const el = {
    programs:document.getElementById('programs'),
    resultCount:document.getElementById('resultCount'),
    modal:document.getElementById('requirementsModal'),
    modalTitle:document.getElementById('modalTitle'),
    modalBody:document.getElementById('modalBody'),
    programId:document.getElementById('programId'),
    programCategory:document.getElementById('programCategory'),
    programSubcategory:document.getElementById('programSubcategory'),
    uploadFields:document.getElementById('uploadFields')
};

// ✅ Helper function to safely format amount in JavaScript
function formatAmount(amount) {
    return amount && !isNaN(amount) ? new Intl.NumberFormat().format(amount) : '0';
}

// ✅ Filtering + Sorting logic
function renderPrograms(){
    let list = [...programs];
    const search = document.getElementById('search').value.toLowerCase();
    const category = document.getElementById('category').value;
    const status = document.getElementById('status').value;
    const sort = document.getElementById('sort').value;

    // 🔍 Search filter
    if(search){
        list = list.filter(p =>
            (p.title && p.title.toLowerCase().includes(search)) ||
            (p.provider && p.provider.toLowerCase().includes(search)) ||
            (p.category && p.category.toLowerCase().includes(search)) ||
            (p.subcategory && p.subcategory.toLowerCase().includes(search)) ||
            (p.eligibility && p.eligibility.toLowerCase().includes(search))
        );
    }

    // 🎯 Category filter
    if(category){
        list = list.filter(p => p.category === category);
    }

    // 📌 Status filter
    if(status){
        list = list.filter(p => p.status === status);
    }

    // 🔄 Sorting
    if(sort === "recent"){
        list.sort((a,b) => b.id - a.id);
    } else if(sort === "deadline"){
        list.sort((a,b) => new Date(a.deadline) - new Date(b.deadline));
    } else if(sort === "amount"){
        list.sort((a,b) => (b.amount || 0) - (a.amount || 0));
    }

    // Render results
    el.programs.innerHTML = '';
    el.resultCount.textContent = `${list.length} program${list.length!==1?'s':''}`;

    list.forEach(p => {
        const tpl=document.getElementById('programCardTpl').content.cloneNode(true);
        tpl.querySelector('.title').textContent=p.title || 'Untitled Program';
        tpl.querySelector('.provider').textContent=p.provider || 'Unknown Provider';
        tpl.querySelector('.category').textContent=p.category || 'General';

        const subcatEl = tpl.querySelector('.subcategory-text');
        if(p.category === 'Medical' && p.subcategory){
            subcatEl.textContent = p.subcategory;
        }

        tpl.querySelector('.amount').textContent=`₱${formatAmount(p.amount)}`;
        tpl.querySelector('.deadline').textContent=`Deadline: ${p.deadline || 'TBA'}`;
        tpl.querySelector('.status').textContent=`Status: ${p.status || 'unknown'}`;
        tpl.querySelector('.eligibility').textContent=p.eligibility || 'See requirements';
        tpl.querySelector('.tag').textContent = p.is_new == 1 ? 'New':'Updated';
        tpl.querySelector('.status').classList.add(p.status==='open'?'status-open':'status-closed');

        const applyBtn = tpl.querySelector('.applyBtn');
        if(p.status === 'closed'){
            applyBtn.disabled = true;
        } else {
            applyBtn.addEventListener('click', () => {
                openModal(p.id, p.title, p.requirements, p.category, p.subcategory);
            });
        }

        el.programs.appendChild(tpl);
    });
}

function openModal(id, title, requirements, category, subcategory){
    el.modalTitle.textContent = (title || 'Program') + " - Requirements";
    el.programId.value = id;
    el.programCategory.value = category || '';
    el.programSubcategory.value = subcategory || "";
    el.uploadFields.innerHTML = "";

    if(requirements){
        const reqList = requirements.split("\n").filter(r=>r.trim()!=="");
        let html = "<ol>";
        reqList.forEach((r, i) => {
            let clean = r.replace(/^\d+[\).\s-]?\s*/, "");
            html += "<li>"+clean+"</li>";

            el.uploadFields.innerHTML += `
            <div class="upload-field">
                <label>📎 ${clean}</label>
                <input type="file" name="attachments[]" required>
            </div>
            `;
        });
        html += "</ol>";
        el.modalBody.innerHTML = html;
    } else {
        el.modalBody.innerHTML = "<p>No requirements provided.</p>";
    }
    el.modal.style.display = "block";
}

function closeModal(){ el.modal.style.display = "none"; }
window.onclick = function(event) { if (event.target == el.modal) closeModal(); }

// ✅ NEW: Tab switching function
function showTab(tab){
    // Hide all sections
    document.getElementById('availableSection').style.display = 'none';
    document.getElementById('myAppSection').style.display = 'none';
    document.getElementById('queueSection').style.display = 'none';
    document.getElementById('notificationsSection').style.display = 'none';
    
    // Show selected section
    if(tab === 'available'){
        document.getElementById('availableSection').style.display = 'block';
    } else if(tab === 'myapp'){
        document.getElementById('myAppSection').style.display = 'block';
    } else if(tab === 'queue'){
        document.getElementById('queueSection').style.display = 'block';
  } else if(tab === 'notifications'){
    document.getElementById('notificationsSection').style.display = 'block';
    // Render notifications first
    renderNotifications(myNotifications);
    // Then mark as read
    markNotificationsAsRead();
}
    
    // Update active tab
    document.querySelectorAll('.nav button').forEach(btn => btn.classList.remove('active'));
    if(tab === 'available') document.getElementById('tabAvailable').classList.add('active');
    else if(tab === 'myapp') document.getElementById('tabMyApp').classList.add('active');
    else if(tab === 'queue') document.getElementById('tabQueue').classList.add('active');
    else if(tab === 'notifications') document.getElementById('tabNotifications').classList.add('active');
}
// ✅ RENDER NOTIFICATIONS DYNAMICALLY
function renderNotifications(notifications) {
    const notificationList = document.getElementById('notificationList');
    const notificationsSection = document.getElementById('notificationsSection');
    
    if (!notificationList) return;
    
    // Check if we're viewing the notifications section
    const isViewingNotifications = notificationsSection && notificationsSection.style.display !== 'none';
    
    // If empty notifications
    if (notifications.length === 0) {
        // Only update if we're viewing the section
        if (isViewingNotifications) {
            notificationList.innerHTML = `
                <div class="no-applications">
                    <div class="no-applications-icon">🔔</div>
                    <h3>No Notifications</h3>
                    <p>You don't have any notifications yet. You'll receive notifications about your application status, queue updates, and scheduled appointments.</p>
                </div>
            `;
        }
        return;
    }
    
    notificationList.innerHTML = '';
    
    notifications.forEach(notification => {
        const notifItem = document.createElement('div');
        notifItem.className = `notification-item ${!notification.is_read ? 'unread' : ''}`;
        notifItem.setAttribute('data-notification-id', notification.id);
        
        const sentDate = notification.sent_at ? new Date(notification.sent_at).toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        }) : 'N/A';
        
        const notificationType = notification.notification_type ? 
            notification.notification_type.charAt(0).toUpperCase() + notification.notification_type.slice(1) : 
            'General';
        
        notifItem.innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:start; margin-bottom:8px;">
                <div class="notification-meta">
                    ${sentDate}
                    • ${notificationType}
                   ${!notification.is_read ? '• <strong style="color: white;">New</strong>' : ''}
                </div>
                <button class="btn-delete-notification" 
                        onclick="deleteNotification(${notification.id})"
                        title="Delete notification"
                        style="background: transparent; border: none; color: #ff6b6b; cursor: pointer; font-size: 18px; padding: 4px 8px; transition: all 0.3s ease;">
                    ×
                </button>
            </div>
            <div class="notification-message">
                ${notification.message || 'No message'}
            </div>
        `;
        
        notificationList.appendChild(notifItem);
    });
}

// ✅ UPDATE: Mark notifications as read
async function markNotificationsAsRead() {
    try {
        const unreadNotifications = myNotifications.filter(n => !n.is_read);
        if (unreadNotifications.length === 0) return;
        
        const notificationIds = unreadNotifications.map(n => n.id);
        
        const response = await fetch('mark_notifications_read.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                notification_ids: notificationIds
            })
        });
        
        const result = await response.json();
        if (result.status === 'success') {
            // Update local data
            myNotifications.forEach(n => {
                if (notificationIds.includes(n.id)) {
                    n.is_read = true;
                }
            });
            
            // Remove unread styling
            document.querySelectorAll('.notification-item.unread').forEach(item => {
                item.classList.remove('unread');
            });
            
            // Update notification badge
            const badge = document.querySelector('.notification-badge');
            if (badge) {
                badge.remove();
            }
            
            // Disable mark all button
            const markAllBtn = document.getElementById('markAllBtn');
            if (markAllBtn) {
                markAllBtn.disabled = true;
                markAllBtn.textContent = 'Mark All as Read';
            }
            
            // ✅ NEW: Enable delete all read button
            const deleteAllReadBtn = document.getElementById('deleteAllReadBtn');
            if (deleteAllReadBtn) {
                deleteAllReadBtn.disabled = false;
            }
        }
    } catch (error) {
        console.error('Error marking notifications as read:', error);
    }
}

// ✅ NEW: Mark all notifications as read
async function markAllAsRead() {
    try {
        const response = await fetch('mark_notifications_read.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                mark_all: true
            })
        });
        
        const result = await response.json();
        if (result.status === 'success') {
            // Update UI
            document.querySelectorAll('.notification-item.unread').forEach(item => {
                item.classList.remove('unread');
            });
            
            // Remove notification badge
            const badge = document.querySelector('.notification-badge');
            if (badge) {
                badge.remove();
            }
            
            // Update button
            const markAllBtn = document.getElementById('markAllBtn');
            if (markAllBtn) {
                markAllBtn.disabled = true;
                markAllBtn.textContent = 'Mark All as Read';
            }
            
            // Update local data
            myNotifications.forEach(n => {
                n.is_read = true;
            });
        }
    } catch (error) {
        console.error('Error marking all notifications as read:', error);
    }
}
// ✅ NEW: Delete single notification
async function deleteNotification(notificationId) {
    if (!confirm('Are you sure you want to delete this notification?')) {
        return;
    }
    
    try {
        const notificationItem = document.querySelector(`[data-notification-id="${notificationId}"]`);
        
        // Add deleting animation
        if (notificationItem) {
            notificationItem.classList.add('deleting');
        }
        
        const response = await fetch('delete_notification.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                notification_id: notificationId
            })
        });
        
        const result = await response.json();
        
        if (result.status === 'success') {
            // Wait for animation to complete
            setTimeout(() => {
                if (notificationItem) {
                    notificationItem.remove();
                }
                
                // Update local data
                const index = myNotifications.findIndex(n => n.id === notificationId);
                if (index > -1) {
                    myNotifications.splice(index, 1);
                }
                
                // Check if notifications list is empty
                if (myNotifications.length === 0) {
                    location.reload(); // Reload to show empty state
                }
            }, 300);
        } else {
            alert('Failed to delete notification');
            if (notificationItem) {
                notificationItem.classList.remove('deleting');
            }
        }
    } catch (error) {
        console.error('Error deleting notification:', error);
        alert('An error occurred while deleting the notification');
    }
}

// ✅ NEW: Delete all read notifications
async function deleteAllRead() {
    const readNotifications = myNotifications.filter(n => n.is_read);
    
    if (readNotifications.length === 0) {
        alert('No read notifications to delete');
        return;
    }
    
    if (!confirm(`Are you sure you want to delete all ${readNotifications.length} read notification(s)?`)) {
        return;
    }
    
    try {
        const response = await fetch('delete_notification.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                delete_all_read: true
            })
        });
        
        const result = await response.json();
        
        if (result.status === 'success') {
            // Remove all read notification items from DOM
            document.querySelectorAll('.notification-item:not(.unread)').forEach(item => {
                item.classList.add('deleting');
                setTimeout(() => item.remove(), 300);
            });
            
            // Update local data - keep only unread notifications
            myNotifications = myNotifications.filter(n => !n.is_read);
            
            // Reload page if no notifications left
            setTimeout(() => {
                if (myNotifications.length === 0) {
                    location.reload();
                }
            }, 400);
            
            alert(`${readNotifications.length} read notification(s) deleted successfully`);
        } else {
            alert('Failed to delete notifications');
        }
    } catch (error) {
        console.error('Error deleting notifications:', error);
        alert('An error occurred while deleting notifications');
    }
}
// Add this near the end of your client.php script

setInterval(async function() {
    try {
        // Refresh queue data
        const queueResponse = await fetch('get_user_queue.php');
        const queueResult = await queueResponse.json();
        
        if (queueResult.status === 'success') {
            // Update queue count in tab
            const queueTab = document.getElementById('tabQueue');
            if (queueTab) {
                queueTab.textContent = `My Queue (${queueResult.queue.length})`;
            }
        }
        
        // Refresh notifications
        const notifResponse = await fetch('get_user_notifications.php');
        const notifResult = await notifResponse.json();
        
        if (notifResult.status === 'success') {
            const unreadCount = notifResult.notifications.filter(n => !n.is_read).length;
            
            // Update notification badge
            const notifTab = document.getElementById('tabNotifications');
            const existingBadge = notifTab.querySelector('.notification-badge');
            
            if (unreadCount > 0) {
                if (existingBadge) {
                    existingBadge.textContent = unreadCount;
                } else {
                    const badge = document.createElement('span');
                    badge.className = 'notification-badge';
                    badge.textContent = unreadCount;
                    notifTab.appendChild(badge);
                }
            } else if (existingBadge) {
                existingBadge.remove();
            }
        }
    } catch (error) {
        console.error('Error refreshing data:', error);
    }
}, 3000); 
// ========================================
// AUTO-REFRESH: MY APPLICATIONS
// ========================================
let myApplicationsData = <?php echo json_encode($myApplications); ?>;
let lastApplicationCount = myApplicationsData.length;

setInterval(async function() {
    try {
        const response = await fetch('get_user_applications.php');
        const result = await response.json();
        
        if (result.status === 'success') {
            const newApplicationCount = result.applications.length;
            
            // Check if application count changed
            if (newApplicationCount !== lastApplicationCount) {
                // Check for new applications
                if (newApplicationCount > lastApplicationCount) {
                    const newApps = newApplicationCount - lastApplicationCount;
                    showToast(
                        `${newApps} new application update${newApps > 1 ? 's' : ''}!`,
                        'success'
                    );
                    playNotificationSound();
                }
                
                // Update applications data
                myApplicationsData = result.applications;
                
                // Update tab count
                const tabMyApp = document.getElementById('tabMyApp');
                if (tabMyApp) {
                    tabMyApp.textContent = `My Applications (${newApplicationCount})`;
                }
                
                // Re-render applications if viewing that section
                const myAppSection = document.getElementById('myAppSection');
                if (myAppSection && myAppSection.style.display !== 'none') {
                    renderMyApplications(result.applications);
                }
                
                lastApplicationCount = newApplicationCount;
            } else {
                // Check for status changes
                const statusChanged = result.applications.some((newApp, index) => {
                    const oldApp = myApplicationsData[index];
                    return oldApp && newApp.status !== oldApp.status;
                });
                
                if (statusChanged) {
                    showToast('Application status updated!', 'notification');
                    playNotificationSound();
                    
                    // Update data and re-render
                    myApplicationsData = result.applications;
                    
                    const myAppSection = document.getElementById('myAppSection');
                    if (myAppSection && myAppSection.style.display !== 'none') {
                        renderMyApplications(result.applications);
                    }
                }
            }
        }
    } catch (error) {
        console.error('Error checking for application updates:', error);
    }
}, 5000); // Check every 5 seconds

// ========================================
// AUTO-REFRESH: PROGRAMS
// ========================================
setInterval(async function() {
    try {
        const response = await fetch('get_programs.php');
        const result = await response.json();
        
        if (result.status === 'success') {
            if (result.programs.length !== programs.length) {
                // New programs detected
                programs.length = 0;
                programs.push(...result.programs);
                renderPrograms();
            }
        }
    } catch (error) {
        console.error('Error checking for new programs:', error);
    }
}, 3000); // Check every 3 seconds
// Mobile menu toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');

menuToggle.addEventListener('click', function() {
    sidebar.classList.toggle('active');
    menuToggle.classList.toggle('active');
    sidebarOverlay.classList.toggle('active');
});

sidebarOverlay.addEventListener('click', function() {
    sidebar.classList.remove('active');
    menuToggle.classList.remove('active');
    sidebarOverlay.classList.remove('active');
});

// Close sidebar when clicking nav items on mobile
document.querySelectorAll('.nav button').forEach(button => {
    button.addEventListener('click', function() {
        if (window.innerWidth <= 768) {
            sidebar.classList.remove('active');
            menuToggle.classList.remove('active');
            sidebarOverlay.classList.remove('active');
        }
    });
});



// Store last known counts to detect changes
let lastProgramCount = programs.length;
let lastQueueCount = myQueue.length;
let lastNotificationCount = myNotifications.length;
let lastUnreadCount = myNotifications.filter(n => !n.is_read).length;

// ✅ TOAST NOTIFICATION FUNCTION
function showToast(message, type = 'info') {
    // Remove existing toast if any
    const existingToast = document.querySelector('.auto-refresh-toast');
    if (existingToast) {
        existingToast.remove();
    }
    
    // Create toast element
    const toast = document.createElement('div');
    toast.className = `auto-refresh-toast ${type}`;
    toast.innerHTML = `
        <div class="toast-icon">${getToastIcon(type)}</div>
        <div class="toast-message">${message}</div>
    `;
    
    // Add to body
    document.body.appendChild(toast);
    
    // Trigger animation
    setTimeout(() => toast.classList.add('show'), 100);
    
    // Auto-remove after 5 seconds
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
    }, 5000);
}

function getToastIcon(type) {
    const icons = {
        'info': 'ℹ️',
        'success': '✅',
        'warning': '⚠️',
        'notification': '🔔',
        'queue': '📋',
        'program': '📄'
    };
    return icons[type] || icons.info;
}

// ✅ PLAY NOTIFICATION SOUND
function playNotificationSound() {
    // Create audio context for beep sound
    try {
        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
        const oscillator = audioContext.createOscillator();
        const gainNode = audioContext.createGain();
        
        oscillator.connect(gainNode);
        gainNode.connect(audioContext.destination);
        
        oscillator.frequency.value = 800;
        oscillator.type = 'sine';
        gainNode.gain.value = 0.1;
        
        oscillator.start(audioContext.currentTime);
        oscillator.stop(audioContext.currentTime + 0.2);
    } catch (e) {
        console.log('Audio not available');
    }
}

// ✅ REQUEST BROWSER NOTIFICATION PERMISSION
function requestNotificationPermission() {
    if ('Notification' in window && Notification.permission === 'default') {
        Notification.requestPermission();
    }
}

// ✅ SHOW BROWSER NOTIFICATION
function showBrowserNotification(title, body) {
    if ('Notification' in window && Notification.permission === 'granted') {
        new Notification(title, {
            body: body,
            icon: '/path/to/icon.png', // Update with your icon path
            badge: '/path/to/badge.png'
        });
    }
}

// ========================================
// AUTO-REFRESH: PROGRAMS
// ========================================
setInterval(async function() {
    try {
        const response = await fetch('get_programs.php');
        const result = await response.json();
        
        if (result.status === 'success') {
            const newProgramCount = result.programs.length;
            
            if (newProgramCount > lastProgramCount) {
                const newPrograms = newProgramCount - lastProgramCount;
                
                // Update programs array
                programs.length = 0;
                programs.push(...result.programs);
                renderPrograms();
                
                // Show notification
                showToast(
                    `${newPrograms} new program${newPrograms > 1 ? 's' : ''} available!`,
                    'program'
                );
                playNotificationSound();
                showBrowserNotification(
                    'New Programs Available',
                    `${newPrograms} new assistance program${newPrograms > 1 ? 's have' : ' has'} been posted!`
                );
                
                lastProgramCount = newProgramCount;
            }
        }
    } catch (error) {
        console.error('Error checking for new programs:', error);
    }
}, 3000); // Check every 3seconds

// ========================================
// ENHANCED AUTO-REFRESH: PROGRAMS WITH STATUS CHANGE DETECTION
// ========================================
let lastProgramData = JSON.parse(JSON.stringify(programs)); // Deep copy

setInterval(async function() {
    try {
        const response = await fetch('get_programs.php');
        const result = await response.json();
        
        if (result.status === 'success') {
            const newProgramCount = result.programs.length;
            const oldProgramCount = lastProgramData.length;
            
            // Check for NEW programs
            if (newProgramCount > oldProgramCount) {
                const newPrograms = newProgramCount - oldProgramCount;
                showToast(
                    `${newPrograms} new program${newPrograms > 1 ? 's' : ''} available!`,
                    'program'
                );
                playNotificationSound();
                
                programs.length = 0;
                programs.push(...result.programs);
                renderPrograms();
                lastProgramData = JSON.parse(JSON.stringify(programs));
            } 
            // Check for STATUS CHANGES (open ↔ closed)
            else if (newProgramCount === oldProgramCount) {
                const changedPrograms = [];
                
                result.programs.forEach((newProg) => {
                    const oldProg = lastProgramData.find(p => p.id === newProg.id);
                    
                    if (oldProg && oldProg.status !== newProg.status) {
                        changedPrograms.push({
                            title: newProg.title,
                            oldStatus: oldProg.status,
                            newStatus: newProg.status
                        });
                    }
                });
                
                if (changedPrograms.length > 0) {
                    // Update programs array
                    programs.length = 0;
                    programs.push(...result.programs);
                    renderPrograms();
                    lastProgramData = JSON.parse(JSON.stringify(programs));
                    
                    // Show notification for status changes
                    changedPrograms.forEach(prog => {
                        const statusEmoji = prog.newStatus === 'open' ? '🟢' : '🔴';
                        showToast(
                            `${statusEmoji} "${prog.title}" is now ${prog.newStatus.toUpperCase()}!`,
                            prog.newStatus === 'open' ? 'success' : 'warning'
                        );
                    });
                    
                    playNotificationSound();
                }
            }
            // Check for DELETED programs
            else if (newProgramCount < oldProgramCount) {
                programs.length = 0;
                programs.push(...result.programs);
                renderPrograms();
                lastProgramData = JSON.parse(JSON.stringify(programs));
                
                showToast('Some programs have been removed.', 'warning');
            }
        }
    } catch (error) {
        console.error('Error checking for program updates:', error);
    }
}, 5000); // Check every 5 seconds (down from 30 seconds)

// Add visual indicator for recently updated programs
function renderPrograms(){
    let list = [...programs];
    const search = document.getElementById('search').value.toLowerCase();
    const category = document.getElementById('category').value;
    const status = document.getElementById('status').value;
    const sort = document.getElementById('sort').value;

    // Filter logic (existing code)
    if(search){
        list = list.filter(p =>
            (p.title && p.title.toLowerCase().includes(search)) ||
            (p.provider && p.provider.toLowerCase().includes(search)) ||
            (p.category && p.category.toLowerCase().includes(search)) ||
            (p.subcategory && p.subcategory.toLowerCase().includes(search)) ||
            (p.eligibility && p.eligibility.toLowerCase().includes(search))
        );
    }

    if(category){
        list = list.filter(p => p.category === category);
    }

    if(status){
        list = list.filter(p => p.status === status);
    }

    // Sort logic (existing code)
    if(sort === "recent"){
        list.sort((a,b) => b.id - a.id);
    } else if(sort === "deadline"){
        list.sort((a,b) => new Date(a.deadline) - new Date(b.deadline));
    } else if(sort === "amount"){
        list.sort((a,b) => (b.amount || 0) - (a.amount || 0));
    }

    // Render results
    el.programs.innerHTML = '';
    el.resultCount.textContent = `${list.length} program${list.length!==1?'s':''}`;

    list.forEach(p => {
        const tpl=document.getElementById('programCardTpl').content.cloneNode(true);
        tpl.querySelector('.title').textContent=p.title || 'Untitled Program';
        tpl.querySelector('.provider').textContent=p.provider || 'Unknown Provider';
        tpl.querySelector('.category').textContent=p.category || 'General';

        const subcatEl = tpl.querySelector('.subcategory-text');
        if(p.category === 'Medical' && p.subcategory){
            subcatEl.textContent = p.subcategory;
        }

        tpl.querySelector('.amount').textContent=`₱${formatAmount(p.amount)}`;
        tpl.querySelector('.deadline').textContent=`Deadline: ${p.deadline || 'TBA'}`;
        tpl.querySelector('.status').textContent=`Status: ${p.status || 'unknown'}`;
        tpl.querySelector('.eligibility').textContent=p.eligibility || 'See requirements';
        tpl.querySelector('.tag').textContent = p.is_new == 1 ? 'New':'Updated';
        tpl.querySelector('.status').classList.add(p.status==='open'?'status-open':'status-closed');

        const applyBtn = tpl.querySelector('.applyBtn');
        if(p.status === 'closed'){
            applyBtn.disabled = true;
            applyBtn.textContent = 'Closed';
        } else {
            applyBtn.addEventListener('click', () => {
                openModal(p.id, p.title, p.requirements, p.category, p.subcategory);
            });
        }

        el.programs.appendChild(tpl);
    });
}

// Notification sound function
function playNotificationSound() {
    try {
        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
        const oscillator = audioContext.createOscillator();
        const gainNode = audioContext.createGain();
        
        oscillator.connect(gainNode);
        gainNode.connect(audioContext.destination);
        
        oscillator.frequency.value = 800;
        oscillator.type = 'sine';
        gainNode.gain.value = 0.1;
        
        oscillator.start(audioContext.currentTime);
        oscillator.stop(audioContext.currentTime + 0.2);
    } catch (e) {
        console.log('Audio not available');
    }
}
// ========================================
// AUTO-REFRESH: QUEUE & NOTIFICATIONS
// ========================================
setInterval(async function() {
    try {
        // ===== REFRESH QUEUE =====
        const queueResponse = await fetch('get_user_queue.php');
        const queueResult = await queueResponse.json();
        
        if (queueResult.status === 'success') {
            const newQueueCount = queueResult.queue.length;
            
            // Update queue count in tab
            const queueTab = document.getElementById('tabQueue');
            if (queueTab) {
                queueTab.textContent = `My Queue (${newQueueCount})`;
            }
            
            // Check for queue updates
            if (newQueueCount > lastQueueCount) {
                showToast('You have been added to the queue!', 'queue');
                playNotificationSound();
                showBrowserNotification(
                    'Queue Update',
                    'Your application has been added to the queue!'
                );
            }
            
            // Check for scheduled appointments
            const scheduledItems = queueResult.queue.filter(q => 
                q.status === 'scheduled' && 
                !myQueue.find(mq => mq.id === q.id && mq.status === 'scheduled')
            );
            
            if (scheduledItems.length > 0) {
                scheduledItems.forEach(item => {
                    showToast(
                        `Appointment scheduled for ${item.program_title}!`,
                        'notification'
                    );
                    playNotificationSound();
                    showBrowserNotification(
                        'Appointment Scheduled',
                        `Your appointment for ${item.program_title} has been scheduled!`
                    );
                });
            }
            
            // ✅ UPDATE: Re-render queue if viewing that section
            const queueSection = document.getElementById('queueSection');
            if (queueSection && queueSection.style.display !== 'none') {
                renderMyQueue(queueResult.queue);
            }
            
            // Update local queue data
            myQueue.length = 0;
            myQueue.push(...queueResult.queue);
            lastQueueCount = newQueueCount;
        }
        
    // ===== REFRESH NOTIFICATIONS =====
const notifResponse = await fetch('get_user_notifications.php');
const notifResult = await notifResponse.json();

if (notifResult.status === 'success') {
    const newNotificationCount = notifResult.notifications.length;
    const newUnreadCount = notifResult.notifications.filter(n => !n.is_read).length;
    
    // Update notification badge
    const notifTab = document.getElementById('tabNotifications');
    const existingBadge = notifTab.querySelector('.notification-badge');
    
    if (newUnreadCount > 0) {
        if (existingBadge) {
            existingBadge.textContent = newUnreadCount;
        } else {
            const badge = document.createElement('span');
            badge.className = 'notification-badge';
            badge.textContent = newUnreadCount;
            notifTab.appendChild(badge);
        }
    } else if (existingBadge) {
        existingBadge.remove();
    }
    
    // Check for NEW notifications
    if (newUnreadCount > lastUnreadCount) {
        const newNotifs = newUnreadCount - lastUnreadCount;
        showToast(
            `You have ${newNotifs} new notification${newNotifs > 1 ? 's' : ''}!`,
            'notification'
        );
        playNotificationSound();
        showBrowserNotification(
            'New Notification',
            `You have ${newNotifs} new notification${newNotifs > 1 ? 's' : ''}!`
        );
    }
    
    // ✅ NEW: Re-render notifications if viewing that section
    const notificationsSection = document.getElementById('notificationsSection');
    if (notificationsSection && notificationsSection.style.display !== 'none') {
        renderNotifications(notifResult.notifications);
    }
    
    // Update local notification data
    myNotifications.length = 0;
    myNotifications.push(...notifResult.notifications);
    lastNotificationCount = newNotificationCount;
    lastUnreadCount = newUnreadCount;
}
        
    } catch (error) {
        console.error('Error refreshing data:', error);
    }
}, 3000); // Check every 3 seconds
document.addEventListener('DOMContentLoaded', function() {
    requestNotificationPermission();
    console.log('🔄 Auto-refresh enabled: Checking for updates every 30 seconds');
});

renderPrograms();

// Initialize My Applications rendering
if (myApplicationsData.length > 0) {
    renderMyApplications(myApplicationsData);
}

// ✅ HIDE APPLICATION FUNCTION (removes from portal but keeps in database)
async function deleteApplication(applicationId, applicationType) {
    if (!confirm('Are you sure you want to remove this application from your portal?\n\nNote: This will only hide it from your view. The application data will still be available to administrators.')) {
        return;
    }
    
    try {
        const applicationCard = document.querySelector(`[data-application-id="${applicationId}"][data-application-type="${applicationType}"]`);
        
        // Add deleting animation
        if (applicationCard) {
            applicationCard.classList.add('deleting');
        }
        
        const response = await fetch('delete_application.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                application_id: applicationId,
                application_type: applicationType
            })
        });
        
        const result = await response.json();
        
        if (result.status === 'success') {
            showToast('Application removed from your portal', 'success');
            
            // Wait for animation to complete
            setTimeout(() => {
                if (applicationCard) {
                    applicationCard.remove();
                }
                
                // Update tab count
                const remainingApplications = document.querySelectorAll('.application-card').length;
                const tabMyApp = document.getElementById('tabMyApp');
                if (tabMyApp) {
                    tabMyApp.textContent = `My Applications (${remainingApplications})`;
                }
                
                // Show empty state if no applications left
                if (remainingApplications === 0) {
                    location.reload();
                }
            }, 300);
        } else {
            alert(result.message || 'Failed to remove application');
            if (applicationCard) {
                applicationCard.classList.remove('deleting');
            }
        }
    } catch (error) {
        console.error('Error removing application:', error);
        alert('An error occurred while removing the application');
    }
}

// ✅ HIDE QUEUE FUNCTION (removes from portal but keeps in database)
async function deleteQueue(queueId) {
    if (!confirm('Are you sure you want to remove this item from your queue view?\n\nNote: This will only hide it from your portal. The queue data will still be available to administrators.')) {
        return;
    }
    
    try {
        const queueCard = document.querySelector(`[data-queue-id="${queueId}"]`);
        
        // Add deleting animation
        if (queueCard) {
            queueCard.classList.add('deleting');
        }
        
        const response = await fetch('delete_queue.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                queue_id: queueId
            })
        });
        
        const result = await response.json();
        
        if (result.status === 'success') {
            showToast('Queue item removed from your portal', 'success');
            
            // Wait for animation to complete
            setTimeout(() => {
                if (queueCard) {
                    queueCard.remove();
                }
                
                // Update tab count
                const remainingQueue = document.querySelectorAll('.queue-card').length;
                const tabQueue = document.getElementById('tabQueue');
                if (tabQueue) {
                    tabQueue.textContent = `My Queue (${remainingQueue})`;
                }
                
                // Show empty state if no queue items left
                if (remainingQueue === 0) {
                    location.reload();
                }
            }, 300);
        } else {
            alert(result.message || 'Failed to remove queue item');
            if (queueCard) {
                queueCard.classList.remove('deleting');
            }
        }
    } catch (error) {
        console.error('Error removing queue item:', error);
        alert('An error occurred while removing the queue item');
    }
}

// ✅ RENDER MY APPLICATIONS DYNAMICALLY
function renderMyApplications(applications) {
    const applicationsList = document.getElementById('applicationsList');
    if (!applicationsList) return;
    
    applicationsList.innerHTML = '';
    
    applications.forEach(app => {
        const appCard = document.createElement('div');
        appCard.className = 'application-card';
        appCard.setAttribute('data-application-id', app.id);
        appCard.setAttribute('data-application-type', app.application_type);
        
        let subcategoryBadge = '';
        if (app.subcategory) {
            subcategoryBadge = `<span class="badge">${app.subcategory}</span>`;
        }
        
        let attachmentInfo = '';
        if (app.attachments) {
            try {
                const attachments = JSON.parse(app.attachments);
                const attachmentCount = Array.isArray(attachments) ? attachments.length : 0;
                if (attachmentCount > 0) {
                    attachmentInfo = `
                        <div class="attachments-count">
                            📎 ${attachmentCount} attachment${attachmentCount !== 1 ? 's' : ''} submitted
                        </div>
                    `;
                }
            } catch (e) {
                console.error('Error parsing attachments:', e);
            }
        }
        
        let statusMessage = '';
        if (app.status === 'pending') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(251,191,36,.1);border-radius:8px;font-size:13px;color:#92400e">
                    ⏳ Your application is being reviewed. You will be notified once a decision is made.
                </div>
            `;
        } else if (app.status === 'approved') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(50,210,150,.1);border-radius:8px;font-size:13px;color:#072">
                    ✅ Congratulations! Your application has been approved. Check the Queue tab for your position.
                </div>
            `;
        } else if (app.status === 'rejected') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(255,107,107,.1);border-radius:8px;font-size:13px;color:#5b1111">
                    ❌ Your application was not approved. You may contact the provider for more information.
                </div>
            `;
        }
        
        const submittedDate = app.submitted_at ? new Date(app.submitted_at).toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        }) : 'N/A';
        
        appCard.innerHTML = `
            <div class="application-header">
                <h3 class="application-title">${app.title || 'N/A'}</h3>
            </div>
            
            <div class="application-meta">
                <span class="status-badge status-${app.status}">
                    ${app.status.charAt(0).toUpperCase() + app.status.slice(1)}
                </span>
                <span class="badge">${app.category || 'N/A'}</span>
                ${subcategoryBadge}
                <span class="badge">₱${formatAmount(app.amount)}</span>
            </div>
            
            <div class="application-details">
                <div class="detail-item">
                    <span class="detail-label">Provider</span>
                    <span class="detail-value">${app.provider || 'N/A'}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Submitted</span>
                    <span class="detail-value">${submittedDate}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Application ID</span>
                    <span class="detail-value">#${app.application_type}-${app.id}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Program ID</span>
                    <span class="detail-value">#${app.program_id}</span>
                </div>
            </div>
            
            ${attachmentInfo}
            ${statusMessage}
            
            <div class="action-buttons">
                <button class="btn-delete" onclick="deleteApplication(${app.id}, '${app.application_type}')">
                    🗑️ Delete
                </button>
            </div>
        `;
        
        applicationsList.appendChild(appCard);
    });
}

// ✅ RENDER MY QUEUE DYNAMICALLY
function renderMyQueue(queue) {
    const queueList = document.getElementById('queueList');
    if (!queueList) return;
    
    queueList.innerHTML = '';
    
    queue.forEach(queueItem => {
        const queueCard = document.createElement('div');
        queueCard.className = 'queue-card';
        queueCard.setAttribute('data-queue-id', queueItem.id);
        
        let scheduledInfo = '';
        if (queueItem.scheduled_date) {
            const schedDate = new Date(queueItem.scheduled_date).toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric'
            });
            let schedTime = '';
            if (queueItem.scheduled_time) {
                schedTime = ' at ' + new Date('2000-01-01 ' + queueItem.scheduled_time).toLocaleTimeString('en-US', {
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true
                });
            }
            scheduledInfo = `
                <div class="detail-item">
                    <span class="detail-label">Scheduled Date</span>
                    <span class="detail-value">${schedDate}${schedTime}</span>
                </div>
            `;
        }
        
        let notesInfo = '';
        if (queueItem.notes) {
            notesInfo = `
                <div style="margin-top:12px;padding:8px;background:var(--panel-2);border-radius:8px;font-size:13px;">
                    <strong>Notes:</strong> ${queueItem.notes}
                </div>
            `;
        }
        
        let statusMessage = '';
        if (queueItem.status === 'queued') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(251,191,36,.1);border-radius:8px;font-size:13px;color:#92400e">
                    ⏳ You are currently in the queue. You will be notified when your appointment is scheduled.
                </div>
            `;
        } else if (queueItem.status === 'scheduled') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(43,98,255,.1);border-radius:8px;font-size:13px;color:#1741d0">
                    📅 Your appointment has been scheduled! Please be present at the scheduled date and time.
                </div>
            `;
        } else if (queueItem.status === 'completed') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(50,210,150,.1);border-radius:8px;font-size:13px;color:#072">
                    ✅ Assistance has been provided. Thank you for using our service.
                </div>
            `;
        } else if (queueItem.status === 'cancelled') {
            statusMessage = `
                <div style="margin-top:12px;padding:8px;background:rgba(255,107,107,.1);border-radius:8px;font-size:13px;color:#5b1111">
                    ❌ This appointment was cancelled. Please contact the provider for more information.
                </div>
            `;
        }
        
        const createdDate = queueItem.created_at ? new Date(queueItem.created_at).toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        }) : 'N/A';
        
        queueCard.innerHTML = `
            <div class="queue-number">Queue #${queueItem.queue_number}</div>
            <span class="status-badge status-${queueItem.status}">
                ${queueItem.status.charAt(0).toUpperCase() + queueItem.status.slice(1)}
            </span>
            
            <div class="application-details" style="margin-top:12px;">
                <div class="detail-item">
                    <span class="detail-label">Program</span>
                    <span class="detail-value">${queueItem.program_title || 'N/A'}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Category</span>
                    <span class="detail-value">${queueItem.category || 'N/A'}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Added to Queue</span>
                    <span class="detail-value">${createdDate}</span>
                </div>
                ${scheduledInfo}
            </div>
            
            ${notesInfo}
            ${statusMessage}
            
            <div class="action-buttons">
                <button class="btn-delete" onclick="deleteQueue(${queueItem.id})">
                    🗑️ Delete
                </button>
            </div>
        `;
        
        queueList.appendChild(queueCard);
    });
}
</script>
</body>
</html>