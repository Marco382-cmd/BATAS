<?php
session_start();
require 'connect.php';


// Fetch all posts from DB (only ones not marked removed)
$programsFromDB = [];
$sql = "SELECT id, title, category, status, deadline, action, requirements, subcategory 
        FROM admin 
        WHERE action != 'removed' 
        ORDER BY id DESC";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $programsFromDB[] = $row;
    }
}

// Fetch applicants data from all application tables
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

// Sort all applicants by application date (most recent first)
usort($applicantsFromDB, function($a, $b) {
    return strtotime($b['application_date']) - strtotime($a['application_date']);
});

// Fetch queue data organized by category
$queueByCategory = [];
$queueSql = "SELECT * FROM queue_details ORDER BY category ASC, queue_number ASC";
$queueResult = $conn->query($queueSql);
if ($queueResult) {
    while ($row = $queueResult->fetch_assoc()) {
        $category = $row['category'];
        if (!isset($queueByCategory[$category])) {
            $queueByCategory[$category] = [];
        }
        $queueByCategory[$category][] = $row;
    }
}

// Fetch queue statistics by category
$queueStatsByCategory = [];
$statsResult = $conn->query("SELECT 
    category,
    COUNT(*) as total_in_queue,
    SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) as waiting,
    SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
FROM application_queue 
GROUP BY category
ORDER BY category");

if ($statsResult) {
    while ($row = $statsResult->fetch_assoc()) {
        $queueStatsByCategory[$row['category']] = [
            'total_in_queue' => $row['total_in_queue'],
            'waiting' => $row['waiting'],
            'scheduled' => $row['scheduled'],
            'completed' => $row['completed'],
            'cancelled' => $row['cancelled']
        ];
    }
}

// Calculate overall statistics
$overallStats = [
    'total_in_queue' => 0,
    'waiting' => 0,
    'scheduled' => 0,
    'completed' => 0,
    'cancelled' => 0
];
foreach ($queueStatsByCategory as $stats) {
    $overallStats['total_in_queue'] += $stats['total_in_queue'];
    $overallStats['waiting'] += $stats['waiting'];
    $overallStats['scheduled'] += $stats['scheduled'];
    $overallStats['completed'] += $stats['completed'];
    $overallStats['cancelled'] += $stats['cancelled'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Financial Assistance Portal - Admin</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.31/jspdf.plugin.autotable.min.js"></script>
<style>
/* BATAS Admin Portal - Siling Labuyo Theme */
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
  --error: #ef4444;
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
  display: flex;
  min-height: 100vh;
  overflow-x: hidden;
  position: relative;
}

/* Animated background decorations */
body::before {
  content: '🌶️';
  position: fixed;
  font-size: 180px;
  opacity: 0.03;
  top: 10%;
  right: 5%;
  animation: float 10s ease-in-out infinite;
  z-index: 0;
  pointer-events: none;
}

body::after {
  content: '🌶️';
  position: fixed;
  font-size: 120px;
  opacity: 0.03;
  bottom: 15%;
  left: 8%;
  animation: float 12s ease-in-out infinite reverse;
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
  width: 260px;
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border-right: 1px solid rgba(196, 30, 58, 0.15);
  padding: 30px 20px;
  display: flex;
  flex-direction: column;
  position: fixed;
  top: 0;
  left: 0;
  height: 100vh;
  z-index: 100;
  overflow-y: auto;
  box-shadow: 5px 0 30px rgba(0, 0, 0, 0.1);
}

.brand {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 40px;
  padding-bottom: 20px;
  border-bottom: 2px solid rgba(196, 30, 58, 0.1);
}

.brand h2 {
  font-size: 1.5rem;
  font-weight: 900;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 50%, #FF6B6B 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  margin: 0;
  letter-spacing: 2px;
}

.logo {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  box-shadow: 0 8px 20px rgba(196, 30, 58, 0.35);
  position: relative;
}

.logo::after {
  content: '🌶️';
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  font-size: 20px;
}

.menu-btn {
  border: none;
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  color: var(--text-light);
  padding: 14px 18px;
  text-align: left;
  border-radius: 14px;
  font-size: 15px;
  cursor: pointer;
  transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
  font-weight: 600;
  margin-bottom: 10px;
  border: 2px solid transparent;
}

.menu-btn:hover {
  background: linear-gradient(135deg, #FFE8EA 0%, #FFD5D8 100%);
  color: var(--brand);
  transform: translateX(5px);
  border-color: rgba(196, 30, 58, 0.2);
}

.menu-btn.active {
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  color: white;
  box-shadow: 
    0 8px 20px rgba(196, 30, 58, 0.35),
    0 0 0 3px rgba(196, 30, 58, 0.1);
  transform: translateX(5px) scale(1.02);
}
.submenu-btn {
  font-size: 14px;
  padding: 10px 14px;
  margin-bottom: 6px;
  background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
}

.submenu-btn:hover {
  transform: translateX(3px);
}

.submenu-btn.active {
  transform: translateX(3px) scale(1.01);
}

#dropdownArrow {
  font-size: 10px;
  margin-left: 5px;
  transition: transform 0.3s ease;
}

#dropdownArrow.rotated {
  transform: rotate(180deg);
}

#applicantsDropdown {
  animation: slideDown 0.3s ease;
}

@keyframes slideDown {
  from {
    opacity: 0;
    max-height: 0;
    transform: translateY(-10px);
  }
  to {
    opacity: 1;
    max-height: 200px;
    transform: translateY(0);
  }
}

/* Main Content Area */
.main {
  flex: 1;
  padding: 30px;
  margin-left: 260px;
  min-height: 100vh;
  overflow-x: auto;
  position: relative;
  z-index: 1;
}

/* Cards */
.card {
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(196, 30, 58, 0.1);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  margin-bottom: 25px;
  display: flex;
  flex-direction: column;
  transition: all 0.3s ease;
}

.card:hover {
  box-shadow: var(--shadow-hover);
  transform: translateY(-2px);
}

.card-header {
  padding: 20px 20px 16px;
  border-bottom: 2px solid rgba(196, 30, 58, 0.1);
}

.card-header h2 {
  font-size: 18px;
  font-weight: 700;
  margin: 0;
  color: var(--text);
}

.card-body {
  padding: 20px;
  flex: 1;
  display: flex;
  flex-direction: column;
}

.fixed-height {
  height: auto;
}

/* Stats Grid */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 20px;
  margin-bottom: 30px;
}

.stat-card {
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(196, 30, 58, 0.1);
  border-radius: 14px;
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
}

.stat-label {
  font-size: 13px;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: 1px;
  font-weight: 700;
}

.stat-waiting {
  background: linear-gradient(135deg, var(--warning), #f59e0b);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.stat-scheduled {
  background: linear-gradient(135deg, var(--brand), var(--brand-light));
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.stat-completed {
  background: linear-gradient(135deg, var(--success), var(--success-light));
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.stat-total {
  background: linear-gradient(135deg, #C41E3A, #E84855);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

/* Category Sections */
.category-section {
  margin-bottom: 35px;
  border: 2px solid rgba(196, 30, 58, 0.1);
  border-radius: var(--radius);
  overflow: hidden;
  background: rgba(255, 255, 255, 0.98);
  backdrop-filter: blur(20px);
  box-shadow: var(--shadow);
}

.category-header {
  background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%);
  color: white;
  padding: 20px 25px;
  font-size: 18px;
  font-weight: 700;
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.category-stats {
  display: flex;
  gap: 16px;
  font-size: 13px;
  font-weight: 600;
}

.category-stats span {
  background: rgba(255, 255, 255, 0.25);
  padding: 6px 12px;
  border-radius: 8px;
  backdrop-filter: blur(10px);
}

.category-content {
  background: var(--panel);
  padding: 20px;
}

/* Category color variations */
.category-section.education .category-header {
  background: linear-gradient(135deg, #0ea5e9, #0284c7);
}

.category-section.medical .category-header {
  background: linear-gradient(135deg, #8b5cf6, #7c3aed);
}

.category-section.burial .category-header {
  background: linear-gradient(135deg, #f97316, #ea580c);
}

/* Form Elements */
label {
  font-size: 13px;
  color: var(--text-light);
  font-weight: 600;
  display: block;
  margin-bottom: 6px;
}

input,
select,
textarea {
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
select:hover,
textarea:hover {
  border-color: #C8C8C8;
}

input:focus,
select:focus,
textarea:focus {
  outline: none;
  border-color: var(--brand);
  background: #FFFFFF;
  box-shadow: 
    0 0 0 4px rgba(196, 30, 58, 0.08),
    0 4px 12px rgba(196, 30, 58, 0.15);
  transform: translateY(-2px);
}

textarea {
  resize: vertical;
  min-height: 120px;
  font-family: inherit;
}

.two-col {
  display: grid;
  gap: 16px;
  grid-template-columns: 1fr 1fr;
}

.inline {
  display: flex;
  gap: 12px;
  align-items: center;
  flex-wrap: wrap;
}

/* Buttons */
.btn {
  border: 2px solid #E5E5E5;
  background: linear-gradient(135deg, #FFFFFF 0%, #F9F9F9 100%);
  color: var(--text);
  padding: 10px 20px;
  border-radius: 12px;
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

.btn.success {
  background: linear-gradient(135deg, var(--success) 0%, #059669 100%);
  border: none;
  color: white;
  box-shadow: 0 10px 30px rgba(76, 175, 80, 0.4);
}

.btn.success:hover {
  transform: translateY(-3px) scale(1.02);
  box-shadow: 0 15px 40px rgba(76, 175, 80, 0.5);
}

.btn.ghost {
  background: transparent;
  color: var(--brand);
  border-color: var(--brand);
}

.btn.ghost:hover {
  background: rgba(196, 30, 58, 0.1);
}

.btn.small {
  padding: 8px 14px; /* INCREASED padding */
  font-size: 14px; /* INCREASED from 12px */
}

/* Tables */
.table {
  width: 100%;
  border-collapse: collapse;
  font-size: 16px; /* INCREASED from 14px */
}

.table th,
.table td {
  padding: 16px 14px; /* INCREASED padding */
  border-bottom: 2px solid rgba(196, 30, 58, 0.08);
  text-align: left;
  vertical-align: top;
}

.table th {
  font-weight: 700;
  color: var(--text);
  background: linear-gradient(135deg, rgba(196, 30, 58, 0.05), rgba(232, 72, 85, 0.05));
  text-transform: uppercase;
  font-size: 14px; /* INCREASED from 12px */
  letter-spacing: 0.5px;
}

.table tbody tr {
  transition: all 0.2s ease;
}

.table tbody tr:hover {
  background: rgba(196, 30, 58, 0.03);
  transform: translateX(2px);
}

/* Queue Controls */
.queue-controls {
  display: flex;
  gap: 12px;
  align-items: center;
  margin-bottom: 20px;
  flex-wrap: wrap;
  padding: 18px;
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  border-radius: 12px;
  border: 2px solid rgba(196, 30, 58, 0.1);
}

.queue-item {
  transition: all 0.2s ease;
}

.queue-item.selected {
  background: rgba(196, 30, 58, 0.05);
}

.queue-item input[type="checkbox"] {
  width: auto;
  margin-right: 8px;
  cursor: pointer;
  transform: scale(1.2);
}

/* Filter Section */
.filter-section {
  margin-bottom: 25px;
  padding: 20px;
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  border-radius: var(--radius);
  border: 2px solid rgba(196, 30, 58, 0.1);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.filter-controls {
  display: flex;
  gap: 16px;
  align-items: center;
  flex-wrap: wrap;
}

.filter-controls label {
  font-weight: 700;
  margin-right: 8px;
  text-transform: uppercase;
  font-size: 14px; /* INCREASED from 12px */
  letter-spacing: 0.5px;
}

.filter-controls select {
  min-width: 160px;
  max-width: 220px;
}

.applicant-count {
  margin-left: auto;
  font-size: 16px; /* INCREASED from 14px */
  color: var(--muted);
  font-weight: 700;
  padding: 10px 18px; /* INCREASED padding */
  background: white;
  border-radius: 999px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
}

/* Status Badges */
.status-badge {
  padding: 8px 14px; /* INCREASED padding */
  border-radius: 8px;
  font-size: 13px; /* INCREASED from 11px */
  font-weight: 700;
  text-transform: uppercase;
  border: 2px solid;
  cursor: pointer;
  letter-spacing: 0.5px;
  transition: all 0.2s ease;
}

.status-badge:hover {
  transform: scale(1.05);
}

.status-pending,
.status-queued {
  background: rgba(251, 191, 36, 0.15);
  color: #92400e;
  border-color: rgba(251, 191, 36, 0.4);
}

.status-approved,
.status-completed {
  background: rgba(76, 175, 80, 0.15);
  color: #2C7A3F;
  border-color: rgba(76, 175, 80, 0.4);
}

.status-rejected,
.status-cancelled {
  background: rgba(255, 107, 107, 0.15);
  color: #5b1111;
  border-color: rgba(255, 107, 107, 0.4);
}

.status-under-review {
  background: rgba(43, 98, 255, 0.15);
  color: #1e40af;
  border-color: rgba(43, 98, 255, 0.4);
}

.status-scheduled {
  background: rgba(14, 165, 233, 0.15);
  color: #0c4a6e;
  border-color: rgba(14, 165, 233, 0.4);
}

/* Category Badges */
.category-badge {
  padding: 6px 12px; /* INCREASED padding */
  border-radius: 6px;
  font-size: 13px; /* INCREASED from 11px */
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.category-education {
  background: linear-gradient(135deg, rgba(14, 165, 233, 0.15), rgba(2, 132, 199, 0.15));
  color: #0277bd;
  border: 2px solid rgba(14, 165, 233, 0.3);
}

.category-medical {
  background: linear-gradient(135deg, rgba(139, 92, 246, 0.15), rgba(124, 58, 237, 0.15));
  color: #7b1fa2;
  border: 2px solid rgba(139, 92, 246, 0.3);
}

.category-burial {
  background: linear-gradient(135deg, rgba(249, 115, 22, 0.15), rgba(234, 88, 12, 0.15));
  color: #f57c00;
  border: 2px solid rgba(249, 115, 22, 0.3);
}

/* Modal Styles */
.modal {
  display: none;
  position: fixed;
  z-index: 1000;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
  background-color: rgba(0, 0, 0, 0.7);
  backdrop-filter: blur(5px);
}

.modal-content {
  background: white;
  margin: 5% auto;
  padding: 30px;
  border-radius: var(--radius);
  width: 80%;
  max-width: 650px;
  max-height: 80vh;
  overflow-y: auto;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
  animation: slideIn 0.3s ease;
}
/* Document Carousel Styles */
.document-carousel {
  position: relative;
  width: 100%;
  max-width: 100%;
  margin: 20px 0;
  background: #f8f9fa;
  border-radius: 12px;
  overflow: hidden;
}

.carousel-container {
  position: relative;
  width: 100%;
  height: 500px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #000;
  border-radius: 12px;
}

.carousel-slide {
  display: none;
  width: 100%;
  height: 100%;
  position: relative;
}

.carousel-slide.active {
  display: flex;
  align-items: center;
  justify-content: center;
  animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

.carousel-slide img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

.carousel-slide iframe {
  width: 100%;
  height: 100%;
  border: none;
}

.carousel-nav {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  background: rgba(255, 255, 255, 0.9);
  border: none;
  width: 50px;
  height: 50px;
  border-radius: 50%;
  cursor: pointer;
  font-size: 24px;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 10;
  transition: all 0.3s ease;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
}

.carousel-nav:hover {
  background: var(--brand);
  color: white;
  transform: translateY(-50%) scale(1.1);
}

.carousel-nav.prev {
  left: 15px;
}

.carousel-nav.next {
  right: 15px;
}

.carousel-indicators {
  display: flex;
  justify-content: center;
  gap: 8px;
  padding: 15px;
  background: rgba(255, 255, 255, 0.95);
  border-radius: 0 0 12px 12px;
}

.carousel-indicator {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #ddd;
  border: none;
  cursor: pointer;
  transition: all 0.3s ease;
  padding: 0;
}

.carousel-indicator.active {
  background: var(--brand);
  width: 30px;
  border-radius: 5px;
}

.carousel-indicator:hover {
  background: var(--brand-light);
}

.carousel-counter {
  position: absolute;
  top: 15px;
  right: 15px;
  background: rgba(0, 0, 0, 0.7);
  color: white;
  padding: 8px 16px;
  border-radius: 20px;
  font-size: 14px;
  font-weight: 600;
  z-index: 10;
}

.carousel-filename {
  position: absolute;
  bottom: 60px;
  left: 50%;
  transform: translateX(-50%);
  background: rgba(0, 0, 0, 0.8);
  color: white;
  padding: 10px 20px;
  border-radius: 8px;
  font-size: 13px;
  max-width: 80%;
  text-align: center;
  word-break: break-word;
  z-index: 10;
}

.carousel-download {
  position: absolute;
  top: 15px;
  left: 15px;
  background: rgba(255, 255, 255, 0.9);
  color: var(--brand);
  padding: 8px 16px;
  border-radius: 8px;
  text-decoration: none;
  font-weight: 600;
  font-size: 13px;
  transition: all 0.3s ease;
  z-index: 10;
  display: flex;
  align-items: center;
  gap: 6px;
}

.carousel-download:hover {
  background: var(--brand);
  color: white;
  transform: scale(1.05);
}

.no-documents-message {
  text-align: center;
  padding: 60px 20px;
  color: var(--muted);
  font-style: italic;
}

@keyframes slideIn {
  from {
    opacity: 0;
    transform: translateY(-30px) scale(0.95);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.modal-content h3 {
  font-size: 22px;
  font-weight: 700;
  margin-bottom: 20px;
  color: var(--text);
  padding-bottom: 15px;
  border-bottom: 2px solid rgba(196, 30, 58, 0.1);
}

.close {
  color: var(--muted);
  float: right;
  font-size: 32px;
  font-weight: bold;
  cursor: pointer;
  transition: all 0.3s ease;
  line-height: 1;
}

.close:hover {
  color: var(--brand);
  transform: scale(1.2) rotate(90deg);
}

.attachment-list {
  list-style: none;
  padding: 0;
  margin: 15px 0;
}

.attachment-list li {
  padding: 10px 0;
  border-bottom: 2px solid rgba(196, 30, 58, 0.08);
}

.attachment-list a {
  color: var(--brand);
  text-decoration: none;
  font-weight: 600;
  transition: all 0.2s ease;
}

.attachment-list a:hover {
  text-decoration: underline;
  color: var(--brand-light);
}

/* Loading State */
.loading {
  opacity: 0.6;
  pointer-events: none;
  position: relative;
}

.loading::after {
  content: '⏳';
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  font-size: 20px;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  from { transform: translate(-50%, -50%) rotate(0deg); }
  to { transform: translate(-50%, -50%) rotate(360deg); }
}

/* Toast Notification */
.toast {
  position: fixed;
  left: 50%;
  transform: translateX(-50%);
  bottom: 24px;
  background: white;
  color: var(--text);
  padding: 16px 24px;
  border: 2px solid rgba(196, 30, 58, 0.2);
  border-radius: 12px;
  opacity: 0;
  pointer-events: none;
  transition: all 0.3s ease;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
  z-index: 1001;
  font-weight: 600;
}

.toast.show {
  opacity: 1;
  bottom: 32px;
}

.toast.success {
  background: linear-gradient(135deg, var(--success), var(--success-light));
  color: white;
  border-color: var(--success);
}

.toast.error {
  background: linear-gradient(135deg, var(--error), #dc2626);
  color: white;
  border-color: var(--error);
}

/* Grid Layout */
.post-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 25px;
  align-items: start;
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

/* Custom Selection Color */
::selection {
  background: rgba(196, 30, 58, 0.2);
  color: #C41E3A;
}

/* Responsive Design */
@media (max-width: 1200px) and (min-width: 769px) {
  .sidebar {
    width: 220px;
  }
  
  .main {
    margin-left: 220px;
  }
}

@media (max-width: 1000px) {
  .post-grid {
    grid-template-columns: 1fr;
  }
  
  .two-col {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 768px) {
  body {
    flex-direction: column;
  }

  .sidebar {
    width: 100%;
    height: auto;
    position: relative;
    border-right: none;
    border-bottom: 2px solid rgba(196, 30, 58, 0.2);
    padding: 20px 15px;
  }
  
  .brand {
    margin-bottom: 15px;
    padding-bottom: 15px;
  }

  .menu-btn {
    padding: 12px 16px;
    font-size: 14px;
  }
  
  .main {
    margin-left: 0;
    padding: 20px;
  }
  
  .filter-controls {
    flex-direction: column;
    align-items: stretch;
  }

  .filter-controls select {
    max-width: 100%;
  }
  
  .applicant-count {
    margin-left: 0;
    margin-top: 12px;
    text-align: center;
  }
  
  .modal-content {
    width: 95%;
    margin: 2% auto;
    padding: 20px;
  }
  
  .stats-grid {
    grid-template-columns: 1fr 1fr;
  }
  
  .queue-controls {
    flex-direction: column;
    align-items: stretch;
  }

  .category-stats {
    flex-direction: column;
    gap: 8px;
  }

  .table {
    font-size: 12px;
  }

  .table th,
  .table td {
    padding: 10px 8px;
  }
}

@media (max-width: 480px) {
  .brand h2 {
    font-size: 1.2rem;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .stat-number {
    font-size: 2rem;
  }

  .btn {
    padding: 8px 14px;
    font-size: 13px;
  }
}

/* Smooth transitions */
* {
  -webkit-tap-highlight-color: transparent;
}
</style>
<link rel="stylesheet" href="admin.css">
</heafd>
<body>
<div class="sidebar">
  <div class="brand"><div class="logo"></div><h2 style="font-size:18px;margin:0">Administrator</h2></div>
  
  <button class="menu-btn active" type="button" onclick="showSection('postSection', this)">📄 Post Assistance</button>
  <button class="menu-btn" type="button" onclick="toggleApplicantsDropdown(this); return false;">👥 Applicants <span id="dropdownArrow">▼</span></button>
  <div id="applicantsDropdown" style="display: none; margin-left: 20px;">
    <button class="menu-btn submenu-btn" type="button" onclick="showSection('educationalApplicantsSection', this)">🎓 Educational</button>
    <button class="menu-btn submenu-btn" type="button" onclick="showSection('medicalApplicantsSection', this)">🏥 Medical</button>
    <button class="menu-btn submenu-btn" type="button" onclick="showSection('burialApplicantsSection', this)">⚰️ Burial</button>
  </div>
  <button class="menu-btn" type="button" onclick="toggleQueueDropdown(this); return false;">📋 Queue Management <span id="queueDropdownArrow">▼</span></button>
  <div id="queueDropdown" style="display: none; margin-left: 20px;">
    <button class="menu-btn submenu-btn" type="button" onclick="showSection('educationalQueueSection', this)">🎓 Educational Queue</button>
    <button class="menu-btn submenu-btn" type="button" onclick="showSection('medicalQueueSection', this)">🏥 Medical Queue</button>
    <button class="menu-btn submenu-btn" type="button" onclick="showSection('burialQueueSection', this)">⚰️ Burial Queue</button>
  </div>
  <button class="menu-btn" type="button" onclick="toggleCompletedDropdown(this); return false;">✅ Completed Applicants <span id="completedDropdownArrow">▼</span></button>
<div id="completedDropdown" style="display: none; margin-left: 20px;">
  <button class="menu-btn submenu-btn" type="button" onclick="showSection('completedEducationalSection', this)">🎓 Educational Completed</button>
  <button class="menu-btn submenu-btn" type="button" onclick="showSection('completedMedicalSection', this)">🏥 Medical Completed</button>
  <button class="menu-btn submenu-btn" type="button" onclick="showSection('completedBurialSection', this)">⚰️ Burial Completed</button>
</div>
  
  <!-- Logout button at bottom of sidebar -->
  <a href="../login/logout.php" class="menu-btn" style="margin-top: auto; display: flex; align-items: center; gap: 8px; text-decoration: none; color: inherit; background: linear-gradient(135deg, #fee 0%, #fdd 100%); border-color: #C41E3A;">
    🚪 Logout
  </a>
</div>

  <div class="main">
    <div id="postSection">
      <div class="post-grid">
        <!-- Post Form -->
        <div class="card fixed-height">
          <div class="card-header"><h2 style="margin:0;font-size:16px">Post New Assistance</h2></div>
          <div class="card-body">
            <form id="postForm">
              <div class="two-col">
                <div>
                  <label>Title</label>
                  <input id="title" type="text" required />
                </div>
                <div>
                  <label>Category</label>
                  <select id="categoryAdmin" required onchange="toggleSubCategory(); setRequirements();">
                    <option value="">Select</option>
                    <option>Education</option>
                    <option>Medical</option>
                    <option>Burial</option>
                  </select>
                </div>
              </div>

              <!-- Medical Subcategory -->
              <div id="subcategoryWrapper" style="display:none;margin-top:12px">
                <label>Medical Assistance Type</label>
                <select id="subcategory" onchange="setRequirements()">
                  <option value="">Select Type</option>
                  <option>Medication</option>
                  <option>Laboratory</option>
                  <option>Dialysis</option>
                  <option>Chemotherapy</option>
                </select>
              </div>

              <div class="two-col" style="margin-top:12px">
                <div>
                  <label>Grant Amount (₱)</label>
                  <input id="amount" type="text" />
                </div>
                <div>
                  <label>Deadline</label>
                  <input id="deadline" type="date" />
                </div>
              </div>
              <label>Eligibility</label>
              <input id="eligibility" type="text" />
              <label>Description</label>
              <textarea id="desc"></textarea>

              <!-- Auto Requirements -->
              <label>Requirements</label>
              <textarea id="requirements" placeholder="Select a category"></textarea>

              <div class="two-col" style="margin-top:12px">
                <div>
                  <label>Provider</label>
                  <input id="source" type="text" />
                </div>
                <div>
                  <label>Status</label>
                  <select id="statusAdmin">
                    <option value="open">Open</option>
                    <option value="closed">Closed</option>
                  </select>
                </div>
              </div>
              <div class="inline" style="justify-content:space-between;margin-top:12px">
                <div class="inline">
                  <input id="highlight" type="checkbox" />
                  <label for="highlight">Mark as New</label>
                </div>
                <div class="inline">
                  <button class="btn ghost" type="reset">Clear</button>
                  <button class="btn primary" type="submit">Publish</button>
                </div>
              </div>
            </form>
          </div>
        </div>
        

        <!-- Posts Table -->
        <div class="card">
          <div class="card-header"><h2 style="margin:0;font-size:16px">Your Posts</h2></div>
          <div class="card-body">
            <table class="table" id="adminTable">
              <thead>
                <tr>
                  <th>Title</th>
                  <th>Category</th>
                  <th>Subcategory</th>
                  <th>Status</th>
                  <th>Deadline</th>
                  <th>Action State</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

   <!-- Educational Applicants Section -->
<div id="educationalApplicantsSection" style="display:none">
  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">🎓 Educational Applicants</h2>
    </div>
    <div class="card-body">
      <div class="filter-section">
      <div class="filter-controls">
  <div>
    <label for="educationalStatusFilter">Status:</label>
    <select id="educationalStatusFilter" onchange="filterApplicantsByCategory('Education')">
      <option value="all">All Status</option>
      <option value="pending">Pending</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
    </select>
  </div>
  
  <div class="applicant-count">
    <span id="educationalApplicantCount">0 applicants</span>
  </div>
  <button class="btn ghost" onclick="deleteAllApplicants('Education')" style="color: #ef4444; border-color: #ef4444; margin-left: auto;">
    🗑️ Delete All Educational
  </button>
</div>
      </div>

      <table class="table" id="educationalApplicantsTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Applied For</th>
            <th>Requirements</th>
            <th>Application Date</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Medical Applicants Section -->
<div id="medicalApplicantsSection" style="display:none">
  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">🏥 Medical Applicants</h2>
    </div>
    <div class="card-body">
      <div class="filter-section">
      <div class="filter-controls">
  <div>
    <label for="medicalSubcategoryFilter">Medical Type:</label>
    <select id="medicalSubcategoryFilter" onchange="filterApplicantsByCategory('Medical')">
      <option value="all">All Types</option>
      <option value="Medication">Medication</option>
      <option value="Laboratory">Laboratory</option>
      <option value="Dialysis">Dialysis</option>
      <option value="Chemotherapy">Chemotherapy</option>
    </select>
  </div>
  <div>
    <label for="medicalStatusFilter">Status:</label>
    <select id="medicalStatusFilter" onchange="filterApplicantsByCategory('Medical')">
      <option value="all">All Status</option>
      <option value="pending">Pending</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
    </select>
  </div>
  
  <div class="applicant-count">
    <span id="medicalApplicantCount">0 applicants</span>
  </div>
  <button class="btn ghost" onclick="deleteAllApplicants('Medical')" style="color: #ef4444; border-color: #ef4444; margin-left: auto;">
    🗑️ Delete All Medical
  </button>
</div>
      </div>

      <table class="table" id="medicalApplicantsTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Applied For</th>
            <th>Medical Type</th>
            <th>Requirements</th>
            <th>Application Date</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Burial Applicants Section -->
<div id="burialApplicantsSection" style="display:none">
  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">⚰️ Burial Applicants</h2>
      
    </div>
    <div class="card-body">
      <div class="filter-section">
     <div class="filter-controls">
  <div>
    <label for="burialStatusFilter">Status:</label>
    <select id="burialStatusFilter" onchange="filterApplicantsByCategory('Burial')">
      <option value="all">All Status</option>
      <option value="pending">Pending</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
    </select>
  </div>
  
  <div class="applicant-count">
    <span id="burialApplicantCount">0 applicants</span>
  </div>
  <button class="btn ghost" onclick="deleteAllApplicants('Burial')" style="color: #ef4444; border-color: #ef4444; margin-left: auto;">
    🗑️ Delete All Burial
  </button>
</div>
      </div>

      <table class="table" id="burialApplicantsTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Applied For</th>
            <th>Requirements</th>
            <th>Application Date</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

    <!-- Educational Queue Section -->
<div id="educationalQueueSection" style="display:none">
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-number stat-total"><?php echo $queueStatsByCategory['Education']['total_in_queue'] ?? 0; ?></div>
      <div class="stat-label">Total in Queue</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-waiting"><?php echo $queueStatsByCategory['Education']['waiting'] ?? 0; ?></div>
      <div class="stat-label">Waiting</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-scheduled"><?php echo $queueStatsByCategory['Education']['scheduled'] ?? 0; ?></div>
      <div class="stat-label">Scheduled</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-completed"><?php echo $queueStatsByCategory['Education']['completed'] ?? 0; ?></div>
      <div class="stat-label">Completed</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">🎓 Educational Queue</h2>
    </div>
    <div class="card-body">
      <div class="queue-controls">
        <div class="inline">
          <button class="btn" onclick="selectAllInCategory('Education')">Select All</button>
          <button class="btn" onclick="selectNoneInCategory('Education')">Select None</button>
          <button class="btn" onclick="selectFirst20InCategory('Education')">Select First 20</button>
        </div>
        
        <div class="inline">
         
          <select id="queueStatusFilterEducation" onchange="filterQueueByCategory('Education')">
            <option value="all">All Status</option>
            <option value="queued">Queued</option>
            <option value="scheduled">Scheduled</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
           
        </div>
        
        <div class="inline">
          <button class="btn primary" onclick="scheduleSelectedInCategory('Education')">Schedule Selected</button>
          <button class="btn ghost" onclick="refreshQueue()">🔄 Refresh</button>
          <button class="btn ghost" onclick="clearAllQueue()" style="color: #ef4444; border-color: #ef4444;">🗑️ Clear All Queue</button>
        </div>
      </div>

      <table class="table" id="queueTableEducation">
        <thead>
          <tr>
            <th width="40px">
              <input type="checkbox" class="selectAllCheckbox" data-category="Education" onchange="toggleSelectAllInCategory('Education', this)">
            </th>
            <th>Queue #</th>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            <th>Status</th>
            <th>Scheduled Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Medical Queue Section -->
<div id="medicalQueueSection" style="display:none">
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-number stat-total"><?php echo $queueStatsByCategory['Medical']['total_in_queue'] ?? 0; ?></div>
      <div class="stat-label">Total in Queue</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-waiting"><?php echo $queueStatsByCategory['Medical']['waiting'] ?? 0; ?></div>
      <div class="stat-label">Waiting</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-scheduled"><?php echo $queueStatsByCategory['Medical']['scheduled'] ?? 0; ?></div>
      <div class="stat-label">Scheduled</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-completed"><?php echo $queueStatsByCategory['Medical']['completed'] ?? 0; ?></div>
      <div class="stat-label">Completed</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">🏥 Medical Queue</h2>
    </div>
    <div class="card-body">
      <div class="queue-controls">
        <div class="inline">
          <button class="btn" onclick="selectAllInCategory('Medical')">Select All</button>
          <button class="btn" onclick="selectNoneInCategory('Medical')">Select None</button>
          <button class="btn" onclick="selectFirst20InCategory('Medical')">Select First 20</button>
        </div>
        
        <div class="inline">
          <label for="queueStatusFilterMedical">Filter:</label>
          <select id="queueStatusFilterMedical" onchange="filterQueueByCategory('Medical')">
            <option value="all">All Status</option>
            <option value="queued">Queued</option>
            <option value="scheduled">Scheduled</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
        
       <div class="inline">
          <button class="btn primary" onclick="scheduleSelectedInCategory('Medical')">Schedule Selected</button>
          <button class="btn ghost" onclick="refreshQueue()">🔄 Refresh</button>
          <button class="btn ghost" onclick="clearAllQueue()" style="color: #ef4444; border-color: #ef4444;">🗑️ Clear All Queue</button>
        </div>
      </div>

      <table class="table" id="queueTableMedical">
        <thead>
          <tr>
            <th width="40px">
              <input type="checkbox" class="selectAllCheckbox" data-category="Medical" onchange="toggleSelectAllInCategory('Medical', this)">
            </th>
            <th>Queue #</th>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            <th>Subcategory</th>
            <th>Status</th>
            <th>Scheduled Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Burial Queue Section -->
<div id="burialQueueSection" style="display:none">
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-number stat-total"><?php echo $queueStatsByCategory['Burial']['total_in_queue'] ?? 0; ?></div>
      <div class="stat-label">Total in Queue</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-waiting"><?php echo $queueStatsByCategory['Burial']['waiting'] ?? 0; ?></div>
      <div class="stat-label">Waiting</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-scheduled"><?php echo $queueStatsByCategory['Burial']['scheduled'] ?? 0; ?></div>
      <div class="stat-label">Scheduled</div>
    </div>
    <div class="stat-card">
      <div class="stat-number stat-completed"><?php echo $queueStatsByCategory['Burial']['completed'] ?? 0; ?></div>
      <div class="stat-label">Completed</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">⚰️ Burial Queue</h2>
    </div>
    <div class="card-body">
      <div class="queue-controls">
        <div class="inline">
          <button class="btn" onclick="selectAllInCategory('Burial')">Select All</button>
          <button class="btn" onclick="selectNoneInCategory('Burial')">Select None</button>
          <button class="btn" onclick="selectFirst20InCategory('Burial')">Select First 20</button>
        </div>
        
        <div class="inline">
          <label for="queueStatusFilterBurial">Filter:</label>
          <select id="queueStatusFilterBurial" onchange="filterQueueByCategory('Burial')">
            <option value="all">All Status</option>
            <option value="queued">Queued</option>
            <option value="scheduled">Scheduled</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
        
        <div class="inline">
          <button class="btn primary" onclick="scheduleSelectedInCategory('Burial')">Schedule Selected</button>
          <button class="btn ghost" onclick="refreshQueue()">🔄 Refresh</button>
          <button class="btn ghost" onclick="clearAllQueue()" style="color: #ef4444; border-color: #ef4444;">🗑️ Clear All Queue</button>
        </div>
      </div>

      <table class="table" id="queueTableBurial">
        <thead>
          <tr>
            <th width="40px">
              <input type="checkbox" class="selectAllCheckbox" data-category="Burial" onchange="toggleSelectAllInCategory('Burial', this)">
            </th>
            <th>Queue #</th>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            <th>Status</th>
            <th>Scheduled Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
  </div>

  <!-- Modal for viewing applicant details -->
  <div id="applicantModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
      <div id="modalContent"></div>
    </div>
  </div>

  <!-- Modal for scheduling appointments -->
  <div id="scheduleModal" class="modal">
    <div class="modal-content">
      <span class="close" onclick="closeScheduleModal()">&times;</span>
      <h3>Schedule Appointments</h3>
      <form id="scheduleForm">
        <div id="selectedApplicants"></div>
        
        <div class="two-col" style="margin-top:16px;">
          <div>
            <label>Scheduled Date</label>
            <input type="date" id="scheduledDate" required>
          </div>
          <div>
            <label>Scheduled Time</label>
            <input type="time" id="scheduledTime" required>
          </div>
        </div>
        
        <div style="margin-top:16px;">
          <label>Notes (Optional)</label>
          <textarea id="scheduleNotes" placeholder="Additional instructions or notes for the applicants"></textarea>
        </div>
        
        <div class="inline" style="justify-content:flex-end;margin-top:16px;gap:12px;">
          <button type="button" class="btn ghost" onclick="closeScheduleModal()">Cancel</button>
          <button type="submit" class="btn primary">Schedule Appointments</button>
        </div>
      </form>
    </div>
  </div>

  <div class="toast" id="toast"></div>
  <!-- ✅ Completed Educational Applicants Section -->
<div id="completedEducationalSection" style="display:none">
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-number stat-completed" id="completedEducationCount">0</div>
      <div class="stat-label">Completed Educational</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">✅ Completed Educational Applicants</h2>
    </div>
    <div class="card-body">
      <div class="filter-section">
        <div class="filter-controls">
          <div>
            <label for="completedEducationSearch">Search:</label>
            <input type="text" id="completedEducationSearch" placeholder="Search by name or program..." onchange="filterCompletedByCategory('Education')">
          </div>
          <div class="applicant-count">
            <span id="completedEducationFilterCount">0 records</span>
          </div>
           <!-- For Educational Completed Section -->
<div class="inline" style="margin-left: auto; gap: 8px;">
  <button class="btn primary" onclick="downloadCompletedPDF('Education')">
    📄 Download PDF
  </button>
  <button class="btn ghost" onclick="printCompletedList('Education')">
    🖨️ Print
  </button>
</div>

<!-- Repeat for Medical and Burial sections -->
        </div>
      </div>

      <table class="table" id="completedEducationTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            <th>Completed Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- ✅ Completed Medical Applicants Section -->
<div id="completedMedicalSection" style="display:none">
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-number stat-completed" id="completedMedicalCount">0</div>
      <div class="stat-label">Completed Medical</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">✅ Completed Medical Applicants</h2>
    </div>
    <div class="card-body">
      <div class="filter-section">
        <div class="filter-controls">
          <div>
            <label for="completedMedicalSearch">Search:</label>
            <input type="text" id="completedMedicalSearch" placeholder="Search by name or program..." onchange="filterCompletedByCategory('Medical')">
          </div>
          <div>
            <label for="completedMedicalSubcategoryFilter">Medical Type:</label>
            <select id="completedMedicalSubcategoryFilter" onchange="filterCompletedByCategory('Medical')">
              <option value="all">All Types</option>
              <option value="Medication">Medication</option>
              <option value="Laboratory">Laboratory</option>
              <option value="Dialysis">Dialysis</option>
              <option value="Chemotherapy">Chemotherapy</option>
            </select>
          </div>
          <div class="applicant-count">
            <span id="completedMedicalFilterCount">0 records</span>
          </div>
          <!-- For Medical Completed Section -->
<div class="inline" style="margin-left: auto; gap: 8px;">
  <button class="btn primary" onclick="downloadCompletedPDF('Medical')">
    📄 Download PDF
  </button>
  <button class="btn ghost" onclick="printCompletedList('Medical')">
    🖨️ Print
  </button>
</div>

<!-- Repeat for Medical and Burial sections -->
        </div>
      </div>

      <table class="table" id="completedMedicalTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            <th>Subcategory</th>
            <th>Completed Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- ✅ Completed Burial Applicants Section -->
<div id="completedBurialSection" style="display:none">
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-number stat-completed" id="completedBurialCount">0</div>
      <div class="stat-label">Completed Burial</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 style="margin:0;font-size:18px">✅ Completed Burial Applicants</h2>
    </div>
    <div class="card-body">
      <div class="filter-section">
        <div class="filter-controls">
          <div>
            <label for="completedBurialSearch">Search:</label>
            <input type="text" id="completedBurialSearch" placeholder="Search by name or program..." onchange="filterCompletedByCategory('Burial')">
          </div>
          <div class="applicant-count">
            <span id="completedBurialFilterCount">0 records</span>
          </div>
           <!-- For Burial Completed Section -->
<div class="inline" style="margin-left: auto; gap: 8px;">
  <button class="btn primary" onclick="downloadCompletedPDF('Burial')">
    📄 Download PDF
  </button>
  <button class="btn ghost" onclick="printCompletedList('Burial')">
    🖨️ Print
  </button>
</div>

<!-- Repeat for Medical and Burial sections -->
        </div>
      </div>

      <table class="table" id="completedBurialTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            <th>Completed Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<script>
// Initialize data from PHP
let programs = <?php echo json_encode($programsFromDB); ?>;
let applicants = <?php echo json_encode($applicantsFromDB); ?>;
let queueByCategory = <?php echo json_encode($queueByCategory); ?>;
let queueStatsByCategory = <?php echo json_encode($queueStatsByCategory); ?>;
let selectedQueueItems = {};
let completedApplicants = [];
let filteredCompletedEducation = [];
let filteredCompletedMedical = [];
let filteredCompletedBurial = [];

// Initialize selectedQueueItems for each category
['Education', 'Medical', 'Burial'].forEach(category => {
  selectedQueueItems[category] = [];
});

// Filtered applicants by category
let filteredEducationalApplicants = [];
let filteredMedicalApplicants = [];
let filteredBurialApplicants = [];

// Single consolidated element references
const el = {
  adminTableBody: document.querySelector('#adminTable tbody'),
  educationalApplicantsTableBody: document.querySelector('#educationalApplicantsTable tbody'),
  medicalApplicantsTableBody: document.querySelector('#medicalApplicantsTable tbody'),
  burialApplicantsTableBody: document.querySelector('#burialApplicantsTable tbody'),
  toast: document.getElementById('toast'),
  educationalApplicantCount: document.getElementById('educationalApplicantCount'),
  medicalApplicantCount: document.getElementById('medicalApplicantCount'),
  burialApplicantCount: document.getElementById('burialApplicantCount'),
  modal: document.getElementById('applicantModal'),
  modalContent: document.getElementById('modalContent'),
  scheduleModal: document.getElementById('scheduleModal'),
  statTotal: document.getElementById('statTotal'),
  statWaiting: document.getElementById('statWaiting'),
  statScheduled: document.getElementById('statScheduled'),
  statCompleted: document.getElementById('statCompleted')
};

// Requirements text constants
const educationRequirements = `1. Registration form (UPDATED SCHOOL YEAR AND SEMESTER WITH CERTIFIED TRUE COPY),
2. School ID with 3 signatures (Photocopy back to back),
3. Certificate of non-issuance of ID with 3 signatures (IF NO SCHOOL ID),
4. Government valid ID of student with 3 signatures (Photocopy back to back),
5. Valid ID of client with 3 signatures (if parent who will pass the requirements),
6. Barangay Indigency for educational purposes (noted name by the client - original),
7. Certificate of relationship (proof that relative),
8. Authorization letter from the student with signature (original),
9. Certificate of source of income with monthly salary from the barangay (original)`;

const burialRequirements = `1. Death certificate (Original or certified true copy),
2. Funeral contract (Original or certified true copy),
3. Promissory note from funeral (Original or certified true copy),
4. Valid ID of client with 3 signatures (Photocopy back to back),
5. Barangay Indigency (name by the client - Original),
6. Certificate of relationship from the barangay (Original),
7. Certificate of source of income with monthly salary from barangay (Original)`;

const medicationRequirements = `1. MEDICAL CERTIFICATE (UPDATED - ORIGINAL OR CERTIFIED TRUE COPY),
2. RESETA WITH SIGNATURE AND LICENSE NO. OF DOCTOR (UPDATED - PHOTOCOPY),
3. VALID ID NG PASYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
4. VALID ID NG KLIYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
5. BRGY. INDIGENCY (NAKAPANGALAN SA KLIYENTE - ORIGINAL),
6. CERTIFICATE OF RELATIONSHIP GALING SA BARANGAY (KATUNAYAN NA MAGKAMAG-ANAK - ORIGINAL),
7. AUTHORIZATION LETTER GALING SA PASYENTE NA MAY PIRMA (ORIGINAL),
8. CERTIFICATE OF SOURCE OF INCOME WITH MONTHLY SALARY GALING BARANGAY (ORIGINAL)`;

const laboratoryRequirements = `1. MEDICAL CERTIFICATE (UPDATED - ORIGINAL OR CERTIFIED TRUE COPY),
2. REQUEST FROM DOCTOR (WITH SIGNATURE OF DOCTOR - PHOTOCOPY),
3. PRICE QUOTATION (PHOTOCOPY),
4. VALID ID NG PASYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
5. VALID ID NG KLIYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
6. BRGY. INDIGENCY FOR MEDICAL PURPOSES (NAKAPANGALAN SA KLIYENTE - ORIGINAL),
7. CERTIFICATE OF RELATIONSHIP GALING SA BARANGAY (KATUNAYAN NA MAGKAMAG-ANAK - ORIGINAL),
8. AUTHORIZATION LETTER GALING SA PASYENTE NA MAY PIRMA (ORIGINAL),
9. CERTIFICATE OF SOURCE OF INCOME WITH MONTHLY SALARY GALING BARANGAY (ORIGINAL)`;

const dialysisRequirements = `1. MEDICAL CERTIFICATE (UPDATED - ORIGINAL OR CERTIFIED TRUE COPY),
2. PRICE QUOTATION (UPDATED - PHOTOCOPY),
3. VALID ID NG PASYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
4. VALID ID NG KLIYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
5. BRGY. INDIGENCY (NAKAPANGALAN SA KLIYENTE - ORIGINAL),
6. CERTIFICATE OF RELATIONSHIP GALING SA BARANGAY (KATUNAYAN NA MAGKAMAG-ANAK - ORIGINAL),
7. AUTHORIZATION LETTER NA MAY PIRMA GALING SA KLIYENTE (ORIGINAL),
8. CERTIFICATE OF SOURCE OF INCOME WITH MONTHLY SALARY GALING BARANGAY (ORIGINAL)`;

const chemotherapyRequirements = `1. MEDICAL CERTIFICATE (UPDATED - ORIGINAL OR CERTIFIED TRUE COPY),
2. TREATMENT PROTOCOL (UPDATED - PHOTOCOPY),
3. VALID ID NG PASYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
4. VALID ID NG KLIYENTE NA MAY 3 PIRMA (PHOTOCOPY BACK TO BACK),
5. BRGY. INDIGENCY (NAKAPANGALAN SA CLIENT - ORIGINAL),
6. CERTIFICATE OF RELATIONSHIP GALING SA BARANGAY (KATUNAYAN NA MAGKAMAG-ANAK - ORIGINAL),
7. AUTHORIZATION LETTER GALING PASYENTE NA MAY PIRMA (ORIGINAL),
8. CERTIFICATE OF SOURCE OF INCOME WITH MONTHLY SALARY GALING BARANGAY (ORIGINAL)`;

// ===== NAVIGATION FUNCTIONS =====
function showSection(id, btn) {
  // Hide all main sections
  document.querySelectorAll('.main > div').forEach(sec => sec.style.display = 'none');
  
  // Show the selected section
  const targetSection = document.getElementById(id);
  if (targetSection) {
    targetSection.style.display = 'block';
  }
  
  // Remove active class from all menu buttons
  document.querySelectorAll('.menu-btn').forEach(b => b.classList.remove('active'));
  
  // Add active class to clicked button
  if (btn) {
    btn.classList.add('active');
  }
  
  // Keep dropdown open if an applicant section is selected
  const applicantSections = ['educationalApplicantsSection', 'medicalApplicantsSection', 'burialApplicantsSection'];
  if (applicantSections.includes(id)) {
    const dropdown = document.getElementById('applicantsDropdown');
    const arrow = document.getElementById('dropdownArrow');
    const parentBtn = document.querySelector('.menu-btn[onclick*="toggleApplicantsDropdown"]');
    
    if (dropdown) dropdown.style.display = 'block';
    if (arrow) arrow.classList.add('rotated');
    if (parentBtn) parentBtn.classList.add('active');
  }
  
  // Keep dropdown open if a queue section is selected
  const queueSections = ['educationalQueueSection', 'medicalQueueSection', 'burialQueueSection'];
  if (queueSections.includes(id)) {
    const dropdown = document.getElementById('queueDropdown');
    const arrow = document.getElementById('queueDropdownArrow');
    const parentBtn = document.querySelector('.menu-btn[onclick*="toggleQueueDropdown"]');
    
    if (dropdown) dropdown.style.display = 'block';
    if (arrow) arrow.classList.add('rotated');
    if (parentBtn) parentBtn.classList.add('active');
  }
  // Keep dropdown open if a completed section is selected
const completedSections = ['completedEducationalSection', 'completedMedicalSection', 'completedBurialSection'];
if (completedSections.includes(id)) {
  const dropdown = document.getElementById('completedDropdown');
  const arrow = document.getElementById('completedDropdownArrow');
  const parentBtn = document.querySelector('.menu-btn[onclick*="toggleCompletedDropdown"]');
  
  if (dropdown) dropdown.style.display = 'block';
  if (arrow) arrow.classList.add('rotated');
  if (parentBtn) parentBtn.classList.add('active');
}
}

function toggleApplicantsDropdown(btn) {
  const dropdown = document.getElementById('applicantsDropdown');
  const arrow = document.getElementById('dropdownArrow');
  
  if (!dropdown || !arrow) return;
  
  if (dropdown.style.display === 'none' || dropdown.style.display === '') {
    dropdown.style.display = 'block';
    arrow.classList.add('rotated');
    btn.classList.add('active');
  } else {
    dropdown.style.display = 'none';
    arrow.classList.remove('rotated');
    btn.classList.remove('active');
  }
  
  return false; // Prevent default action
}

function toggleSubCategory() {
  const category = document.getElementById('categoryAdmin').value;
  const subcategoryWrapper = document.getElementById('subcategoryWrapper');
  
  if (!subcategoryWrapper) return;
  
  if (category === 'Medical') {
    subcategoryWrapper.style.display = 'block';
  } else {
    subcategoryWrapper.style.display = 'none';
    document.getElementById('subcategory').value = '';
  }
}

// ===== APPLICANTS FUNCTIONS =====
function filterApplicantsByCategory(category) {
  let statusFilter, subcategoryFilter;
  
  if (category === 'Education') {
    statusFilter = document.getElementById('educationalStatusFilter').value;
    filteredEducationalApplicants = applicants.filter(applicant => {
      const categoryMatch = applicant.category === 'Education';
      const statusMatch = statusFilter === 'all' || applicant.status === statusFilter;
      return categoryMatch && statusMatch;
    });
    renderApplicantsTable('Education');
  } else if (category === 'Medical') {
    statusFilter = document.getElementById('medicalStatusFilter').value;
    subcategoryFilter = document.getElementById('medicalSubcategoryFilter').value;
    filteredMedicalApplicants = applicants.filter(applicant => {
      const categoryMatch = applicant.category === 'Medical';
      const subcategoryMatch = subcategoryFilter === 'all' || applicant.subcategory === subcategoryFilter;
      const statusMatch = statusFilter === 'all' || applicant.status === statusFilter;
      return categoryMatch && subcategoryMatch && statusMatch;
    });
    renderApplicantsTable('Medical');
  } else if (category === 'Burial') {
    statusFilter = document.getElementById('burialStatusFilter').value;
    filteredBurialApplicants = applicants.filter(applicant => {
      const categoryMatch = applicant.category === 'Burial';
      const statusMatch = statusFilter === 'all' || applicant.status === statusFilter;
      return categoryMatch && statusMatch;
    });
    renderApplicantsTable('Burial');
  }
}

function renderApplicantsTable(category) {
  let tableBody, filteredData, countElement;
  
  if (category === 'Education') {
    tableBody = el.educationalApplicantsTableBody;
    filteredData = filteredEducationalApplicants;
    countElement = el.educationalApplicantCount;
  } else if (category === 'Medical') {
    tableBody = el.medicalApplicantsTableBody;
    filteredData = filteredMedicalApplicants;
    countElement = el.medicalApplicantCount;
  } else if (category === 'Burial') {
    tableBody = el.burialApplicantsTableBody;
    filteredData = filteredBurialApplicants;
    countElement = el.burialApplicantCount;
  }
  
  if (!tableBody) return;
  
  tableBody.innerHTML = '';
  
  if (filteredData.length === 0) {
    const colspan = category === 'Medical' ? 9 : 8; // Updated colspan
    const tr = document.createElement('tr');
    tr.innerHTML = `<td colspan="${colspan}" style="text-align:center;padding:40px;color:var(--muted);">No applicants found matching the selected filters.</td>`;
    tableBody.appendChild(tr);
  } else {
    filteredData.forEach((applicant, index) => {
      const tr = document.createElement('tr');
      
      let subcategoryCell = '';
      if (category === 'Medical') {
        subcategoryCell = `<td>${applicant.subcategory || '-'}</td>`;
      }
      
      tr.innerHTML = `
        <td style="font-weight:500;">${applicant.name || 'N/A'}</td>
        <td style="font-size:12px;">${applicant.email || 'N/A'}</td>
        <td>${applicant.program_title || 'Program not found'}</td>
        ${subcategoryCell}
        <td style="font-size:12px;">
          ${applicant.requirements_submitted ? 
            `<span style="color: green;">✓ Submitted</span>` : 
            `<span style="color: orange;">⏳ Pending</span>`
          }
        </td>
        <td style="font-size:12px;">${formatDate(applicant.application_date)}</td>
        <td>
          <select class="status-badge status-${applicant.status}" 
                  onchange="changeApplicantStatus('${applicant.application_type}', ${applicant.id}, this.value, '${category}')" 
                  style="border:none;background:transparent;padding:4px 8px;font-size:12px;border-radius:6px;cursor:pointer;">
            <option value="pending" ${applicant.status === 'pending' ? 'selected' : ''}>Pending</option>
            <option value="approved" ${applicant.status === 'approved' ? 'selected' : ''}>Approved</option>
            <option value="rejected" ${applicant.status === 'rejected' ? 'selected' : ''}>Rejected</option>
          </select>
        </td>
        <td>
          <div style="display:flex;gap:6px;">
            <button class="btn small" onclick="viewApplicant('${category}', ${index})" style="font-size:11px;padding:4px 6px;">View</button>
            <button class="btn small" onclick="deleteApplicant('${applicant.application_type}', ${applicant.id}, '${category}')" style="font-size:11px;padding:4px 6px;background:linear-gradient(135deg, #ef4444, #dc2626);color:white;border:none;">Delete</button>
          </div>
        </td>
      `;
      tableBody.appendChild(tr);
    });
  }
  
  if (countElement) {
    countElement.textContent = `${filteredData.length} applicant${filteredData.length !== 1 ? 's' : ''}`;
  }
}

async function changeApplicantStatus(applicationType, applicantId, newStatus, category) {
  const selectElement = event.target;
  
  try {
    if (selectElement) {
      selectElement.classList.add('loading');
      selectElement.disabled = true;
    }

    const res = await fetch('update_applicant_status.php', {
      method: 'POST',
      headers: {
        "Content-Type": "application/json",
        "Accept": "application/json"
      },
      body: JSON.stringify({ 
        application_type: applicationType,
        id: applicantId, 
        status: newStatus 
      })
    });
    
    if (!res.ok) {
      throw new Error(`HTTP error! status: ${res.status}`);
    }
    
    const result = await res.json();
    
    if (result.status === "success") {
      const applicantIndex = applicants.findIndex(a => a.id == applicantId && a.application_type === applicationType);
      if (applicantIndex !== -1) {
        applicants[applicantIndex].status = newStatus;
        filterApplicantsByCategory(category);
      }
      
      if (selectElement) {
        selectElement.className = `status-badge status-${newStatus}`;
      }
      
       if (newStatus === 'approved') {
      setTimeout(async () => {
        await refreshQueue();
        // Don't show toast here since refreshQueue already shows one
      }, 1000);
}
      
      showToast("Status updated successfully!", 'success');
      await refreshApplicants();
    } else {
      showToast("Error: " + (result.message || "Unknown error occurred"), 'error');
      if (selectElement) {
        const originalApplicant = applicants.find(a => a.id == applicantId && a.application_type === applicationType);
        if (originalApplicant) {
          selectElement.value = originalApplicant.status;
        }
      }
    }
  } catch (error) {
    console.error('Error updating status:', error);
    showToast("Error updating status. Please try again.", 'error');
    
    if (selectElement) {
      const originalApplicant = applicants.find(a => a.id == applicantId && a.application_type === applicationType);
      if (originalApplicant) {
        selectElement.value = originalApplicant.status;
      }
    }
  } finally {
    if (selectElement) {
      selectElement.classList.remove('loading');
      selectElement.disabled = false;
    }
  }
}
// Function to refresh applicants from database
async function refreshApplicants() {
  try {
    const response = await fetch('get_applicants.php');
    const result = await response.json();
    
    if (result.status === 'success') {
      applicants = result.applicants;
      
      // Re-filter and render all applicant tables
      filterApplicantsByCategory('Education');
      filterApplicantsByCategory('Medical');
      filterApplicantsByCategory('Burial');
    }
  } catch (error) {
    console.error('Error refreshing applicants:', error);
  }
}

function viewApplicant(category, index) {
  let applicant;
  
  if (category === 'Education') {
    applicant = filteredEducationalApplicants[index];
  } else if (category === 'Medical') {
    applicant = filteredMedicalApplicants[index];
  } else if (category === 'Burial') {
    applicant = filteredBurialApplicants[index];
  }
  
  if (applicant) {
    let documentsCarousel = '';
    if (applicant.attachments && applicant.attachments !== 'null') {
      try {
        const attachments = JSON.parse(applicant.attachments);
        if (Array.isArray(attachments) && attachments.length > 0) {
          documentsCarousel = `
            <h4 style="margin-top: 20px; margin-bottom: 10px;">Submitted Documents</h4>
            <div class="document-carousel">
              <div class="carousel-container">
                ${attachments.map((attachment, i) => {
                  const filename = attachment.split('/').pop();
                  const extension = filename.split('.').pop().toLowerCase();
                  const isPDF = extension === 'pdf';
                  const isImage = ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(extension);
                  
                  return `
                    <div class="carousel-slide ${i === 0 ? 'active' : ''}" data-index="${i}">
                      <a href="${attachment}" target="_blank" class="carousel-download">
                       View
                      </a>
                      <div class="carousel-counter">${i + 1} / ${attachments.length}</div>
                      <div class="carousel-filename">${filename}</div>
                      ${isPDF ? 
                        `<iframe src="${attachment}" type="application/pdf"></iframe>` :
                        isImage ?
                        `<img src="${attachment}" alt="${filename}">` :
                        `<div style="color: white; text-align: center;">
                          <p style="font-size: 48px; margin-bottom: 20px;">📄</p>
                          <p>Preview not available</p>
                          <p style="font-size: 14px; margin-top: 10px;">Click "Download" to view this file</p>
                        </div>`
                      }
                    </div>
                  `;
                }).join('')}
                
                ${attachments.length > 1 ? `
                  <button class="carousel-nav prev" onclick="changeCarouselSlide(-1)">‹</button>
                  <button class="carousel-nav next" onclick="changeCarouselSlide(1)">›</button>
                ` : ''}
              </div>
              
              ${attachments.length > 1 ? `
                <div class="carousel-indicators">
                  ${attachments.map((_, i) => 
                    `<button class="carousel-indicator ${i === 0 ? 'active' : ''}" onclick="goToSlide(${i})"></button>`
                  ).join('')}
                </div>
              ` : ''}
            </div>
          `;
        } else {
          documentsCarousel = '<div class="no-documents-message">No documents submitted</div>';
        }
      } catch (e) {
        console.error('Error parsing attachments:', e);
        documentsCarousel = '<div class="no-documents-message">Error loading documents</div>';
      }
    } else {
      documentsCarousel = '<div class="no-documents-message">No documents submitted</div>';
    }
    
    el.modalContent.innerHTML = `
      <h3>Applicant Details</h3>
      <div style="display:grid;gap:12px;">
        <p><strong>Name:</strong> ${applicant.name || 'N/A'}</p>
        <p><strong>Email:</strong> ${applicant.email || 'N/A'}</p>
        <p><strong>Program:</strong> ${applicant.program_title || 'Program not found'}</p>
        <p><strong>Category:</strong> ${applicant.category || 'N/A'}</p>
        <p><strong>Subcategory:</strong> ${applicant.subcategory || 'N/A'}</p>
        <p><strong>Status:</strong> <span class="status-badge status-${applicant.status}">${applicant.status}</span></p>
        <p><strong>Application Date:</strong> ${formatDate(applicant.application_date)}</p>
        <p><strong>Requirements Status:</strong> ${applicant.requirements_submitted ? 'Submitted' : 'Not submitted'}</p>
        ${documentsCarousel}
      </div>
    `;
    el.modal.style.display = 'block';
  }
}

// ===== DELETE APPLICANT FUNCTIONS =====
async function deleteApplicant(applicationType, applicantId, category) {
  const confirmDelete = confirm('⚠️ Are you sure you want to delete this applicant?\n\nThis will permanently remove:\n• Application details\n• Submitted documents\n• Queue entry (if exists)\n\nThis action cannot be undone!');
  
  if (!confirmDelete) return;
  
  try {
    const res = await fetch('delete_applicant.php', {
      method: 'POST',
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: 'delete_single',
        application_type: applicationType,
        id: applicantId
      })
    });
    
    const result = await res.json();
    
    if (result.status === 'success') {
      // Remove from applicants array
      applicants = applicants.filter(a => !(a.id === applicantId && a.application_type === applicationType));
      
      // Re-filter and render the category table
      filterApplicantsByCategory(category);
      
      // Refresh queue in case they were in queue
      await refreshQueue();
      
      showToast('Applicant deleted successfully!', 'success');
    } else {
      showToast('Error: ' + result.message, 'error');
    }
  } catch (error) {
    console.error('Error deleting applicant:', error);
    showToast('Error deleting applicant. Please try again.', 'error');
  }
}

async function deleteAllApplicants(category) {
  const categoryLower = category.toLowerCase();
  const confirmDelete = confirm(
    `⚠️ WARNING: DELETE ALL ${category.toUpperCase()} APPLICANTS?\n\n` +
    `This will permanently remove:\n` +
    `• ALL ${categoryLower} applications\n` +
    `• ALL submitted documents\n` +
    `• ALL ${categoryLower} queue entries\n\n` +
    `This action CANNOT be undone!\n\n` +
    `Type "DELETE" in the next prompt to confirm.`
  );
  
  if (!confirmDelete) return;
  
  const confirmText = prompt('Type DELETE to confirm:');
  if (confirmText !== 'DELETE') {
    showToast('Deletion cancelled.', 'error');
    return;
  }
  
  try {
    const res = await fetch('delete_applicant.php', {
      method: 'POST',
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: 'delete_all',
        category: category
      })
    });
    
    const result = await res.json();
    
    if (result.status === 'success') {
      // Remove all applicants of this category from array
      applicants = applicants.filter(a => a.category !== category);
      
      // Re-filter and render the category table
      filterApplicantsByCategory(category);
      
      // Refresh queue
      await refreshQueue();
      
      showToast(`✅ ${result.deleted_count} ${categoryLower} applicant(s) deleted successfully!`, 'success');
    } else {
      showToast('Error: ' + result.message, 'error');
    }
  } catch (error) {
    console.error('Error deleting all applicants:', error);
    showToast('Error deleting applicants. Please try again.', 'error');
  }
}
// ===== ADMIN POST FUNCTIONS =====
function renderAdminTable() {
  if (!el.adminTableBody) return;
  
  el.adminTableBody.innerHTML = '';
  programs.forEach((p, index) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td>${p.title}</td>
      <td>${p.category}</td>
      <td>${p.subcategory || ''}</td>
      <td>
        <select onchange="changeStatus(${index}, this.value)" value="${p.status}">
          <option value="open" ${p.status === 'open' ? 'selected' : ''}>Open</option>
          <option value="closed" ${p.status === 'closed' ? 'selected' : ''}>Closed</option>
        </select>
      </td>
      <td>${p.deadline || ''}</td>
      <td>${p.action}</td>
      <td>
        <button class="btn small" onclick="removePost(${index})">Remove</button>
      </td>
    `;
    el.adminTableBody.appendChild(tr);
  });
}

async function changeStatus(index, newStatus) {
  const postId = programs[index].id;
  
  try {
    const res = await fetch('update_status.php', {
      method: 'POST',
      headers: {
        "Content-Type": "application/json",
        "Accept": "application/json"
      },
      body: JSON.stringify({ 
        id: postId, 
        status: newStatus 
      })
    });
    
    if (!res.ok) {
      throw new Error(`HTTP error! status: ${res.status}`);
    }
    
    const responseText = await res.text();
    let result;
    try {
      result = JSON.parse(responseText);
    } catch (e) {
      console.error('JSON parse error:', e);
      throw new Error('Invalid JSON response: ' + responseText);
    }
    
    if (result.status === "success") {
      programs[index].status = newStatus;
      renderAdminTable();
      showToast("Status updated successfully", 'success');
    } else {
      showToast("Error: " + (result.message || 'Unknown error'), 'error');
    }
  } catch (error) {
    console.error('Error updating status:', error);
    showToast("Error updating status: " + error.message, 'error');
  }
}

async function removePost(index) {
  const postId = programs[index].id;
  try {
    const res = await fetch('remove_post.php', {
      method: 'POST',
      headers: {"Content-Type": "application/json"},
      body: JSON.stringify({ id: postId })
    });
    const result = await res.json();
    if (result.status === "success") {
      programs.splice(index, 1);
      renderAdminTable();
      showToast("Post removed and closed", 'success');
    } else {
      showToast("Error removing post: " + result.message, 'error');
    }
  } catch (error) {
    showToast("Error removing post", 'error');
    console.error('Error:', error);
  }
}

function setRequirements() {
  const category = document.getElementById('categoryAdmin').value;
  const subcategory = document.getElementById('subcategory').value;
  const requirementsField = document.getElementById('requirements');
  
  if (!requirementsField) return;

  if (category === "Education") {
    requirementsField.value = educationRequirements;
  } else if (category === "Burial") {
    requirementsField.value = burialRequirements;
  } else if (category === "Medical" && subcategory === "Medication") {
    requirementsField.value = medicationRequirements;
  } else if (category === "Medical" && subcategory === "Laboratory") {
    requirementsField.value = laboratoryRequirements;
  } else if (category === "Medical" && subcategory === "Dialysis") {
    requirementsField.value = dialysisRequirements;
  } else if (category === "Medical" && subcategory === "Chemotherapy") {
    requirementsField.value = chemotherapyRequirements;
  } else {
    requirementsField.value = "";
  }
}

// ===== QUEUE MANAGEMENT FUNCTIONS =====
function filterQueueByCategory(category) {
  const statusFilter = document.getElementById(`queueStatusFilter${category}`);
  if (!statusFilter) return;
  
  const statusValue = statusFilter.value;
  const originalQueue = queueByCategory[category] || [];
  
  let filteredQueue;
  if (statusValue === 'all') {
    filteredQueue = [...originalQueue];
  } else {
    filteredQueue = originalQueue.filter(item => item.status === statusValue);
  }
  
  renderQueueTableForCategory(category, filteredQueue);
}
function toggleQueueDropdown(btn) {
  const dropdown = document.getElementById('queueDropdown');
  const arrow = document.getElementById('queueDropdownArrow');
  
  if (!dropdown || !arrow) return;
  
  if (dropdown.style.display === 'none' || dropdown.style.display === '') {
    dropdown.style.display = 'block';
    arrow.classList.add('rotated');
    btn.classList.add('active');
  } else {
    dropdown.style.display = 'none';
    arrow.classList.remove('rotated');
    btn.classList.remove('active');
  }
  
  return false;
}

function renderQueueTableForCategory(category, queueItems) {
  const tableBody = document.querySelector(`#queueTable${category} tbody`);
  if (!tableBody) return;
  
  tableBody.innerHTML = '';
  
  if (!queueItems || queueItems.length === 0) {
    const tr = document.createElement('tr');
    const colSpan = category === 'Medical' ? 9 : 8;
    tr.innerHTML = `<td colspan="${colSpan}" style="text-align:center;padding:40px;color:var(--muted);">No queue items found.</td>`;
    tableBody.appendChild(tr);
    return;
  }
  
  queueItems.forEach((item, index) => {
    const tr = document.createElement('tr');
    tr.className = 'queue-item';
    
    let subcategoryCell = '';
    if (category === 'Medical') {
      subcategoryCell = `<td>${item.subcategory || '-'}</td>`;
    }
    
    tr.innerHTML = `
      <td>
        <input type="checkbox" value="${item.id}" onchange="toggleQueueSelectionInCategory('${category}', ${item.id}, this.checked)">
      </td>
      <td style="font-weight:600;">#${item.queue_number}</td>
      <td>${item.username}</td>
      <td style="font-size:12px;">${item.email}</td>
      <td>${item.program_title}</td>
      ${subcategoryCell}
      <td>
        <span class="status-badge status-${item.status}">
          ${item.status}
        </span>
      </td>
      <td style="font-size:12px;">
        ${item.scheduled_date ? formatDate(item.scheduled_date) : '-'}
        ${item.scheduled_time ? `<br><small>${formatTime(item.scheduled_time)}</small>` : ''}
      </td>
      <td>
        <select onchange="updateQueueStatus(${item.id}, this.value)" class="btn small">
          <option value="queued" ${item.status === 'queued' ? 'selected' : ''}>Queued</option>
          <option value="scheduled" ${item.status === 'scheduled' ? 'selected' : ''}>Scheduled</option>
          <option value="completed" ${item.status === 'completed' ? 'selected' : ''}>Completed</option>
          <option value="cancelled" ${item.status === 'cancelled' ? 'selected' : ''}>Cancelled</option>
        </select>
      </td>
    `;
    tableBody.appendChild(tr);
  });
}

function toggleQueueSelectionInCategory(category, itemId, isSelected) {
  if (!selectedQueueItems[category]) {
    selectedQueueItems[category] = [];
  }
  
  if (isSelected) {
    if (!selectedQueueItems[category].includes(itemId)) {
      selectedQueueItems[category].push(itemId);
    }
  } else {
    selectedQueueItems[category] = selectedQueueItems[category].filter(id => id !== itemId);
  }
  
  const categoryQueue = queueByCategory[category] || [];
  const totalCheckboxes = categoryQueue.length;
  const checkedCheckboxes = selectedQueueItems[category].length;
  const selectAllCheckbox = document.querySelector(`.selectAllCheckbox[data-category="${category}"]`);
  
  if (selectAllCheckbox) {
    if (checkedCheckboxes === 0) {
      selectAllCheckbox.indeterminate = false;
      selectAllCheckbox.checked = false;
    } else if (checkedCheckboxes === totalCheckboxes) {
      selectAllCheckbox.indeterminate = false;
      selectAllCheckbox.checked = true;
    } else {
      selectAllCheckbox.indeterminate = true;
      selectAllCheckbox.checked = false;
    }
  }
}

function toggleSelectAllInCategory(category, checkbox) {
  const itemCheckboxes = document.querySelectorAll(`#queueTable${category} input[type="checkbox"]:not(.selectAllCheckbox)`);
  
  selectedQueueItems[category] = [];
  
  if (checkbox.checked) {
    itemCheckboxes.forEach(cb => {
      cb.checked = true;
      selectedQueueItems[category].push(parseInt(cb.value));
    });
  } else {
    itemCheckboxes.forEach(cb => {
      cb.checked = false;
    });
  }
}

function selectAllInCategory(category) {
  const itemCheckboxes = document.querySelectorAll(`#queueTable${category} input[type="checkbox"]:not(.selectAllCheckbox)`);
  const selectAllCheckbox = document.querySelector(`.selectAllCheckbox[data-category="${category}"]`);
  
  selectedQueueItems[category] = [];
  itemCheckboxes.forEach(cb => {
    cb.checked = true;
    selectedQueueItems[category].push(parseInt(cb.value));
  });
  
  if (selectAllCheckbox) {
    selectAllCheckbox.checked = true;
    selectAllCheckbox.indeterminate = false;
  }
}

function selectNoneInCategory(category) {
  const itemCheckboxes = document.querySelectorAll(`#queueTable${category} input[type="checkbox"]:not(.selectAllCheckbox)`);
  const selectAllCheckbox = document.querySelector(`.selectAllCheckbox[data-category="${category}"]`);
  
  selectedQueueItems[category] = [];
  itemCheckboxes.forEach(cb => {
    cb.checked = false;
  });
  
  if (selectAllCheckbox) {
    selectAllCheckbox.checked = false;
    selectAllCheckbox.indeterminate = false;
  }
}

function selectFirst20InCategory(category) {
  selectNoneInCategory(category);
  const itemCheckboxes = document.querySelectorAll(`#queueTable${category} input[type="checkbox"]:not(.selectAllCheckbox)`);
  const first20 = Array.from(itemCheckboxes).slice(0, 20);
  const selectAllCheckbox = document.querySelector(`.selectAllCheckbox[data-category="${category}"]`);
  
  first20.forEach(cb => {
    cb.checked = true;
    selectedQueueItems[category].push(parseInt(cb.value));
  });
  
  if (selectAllCheckbox) {
    if (selectedQueueItems[category].length === itemCheckboxes.length) {
      selectAllCheckbox.checked = true;
    } else if (selectedQueueItems[category].length > 0) {
      selectAllCheckbox.indeterminate = true;
    }
  }
}

function scheduleSelectedInCategory(category) {
  if (!selectedQueueItems[category] || selectedQueueItems[category].length === 0) {
    showToast(`Please select at least one ${category.toLowerCase()} applicant to schedule.`, 'error');
    return;
  }
  
  const categoryQueue = queueByCategory[category] || [];
  const selectedItems = categoryQueue.filter(item => selectedQueueItems[category].includes(item.id));
  
  document.getElementById('selectedApplicants').innerHTML = `
    <p><strong>Selected ${category} Applicants (${selectedItems.length}):</strong></p>
    <ul style="max-height:150px;overflow-y:auto;margin:8px 0;">
      ${selectedItems.map(item => `<li>#${item.queue_number} - ${item.username} (${item.program_title})</li>`).join('')}
    </ul>
  `;
  
  document.getElementById('scheduleForm').setAttribute('data-category', category);
  
  const tomorrow = new Date();
  tomorrow.setDate(tomorrow.getDate() + 1);
  document.getElementById('scheduledDate').value = tomorrow.toISOString().split('T')[0];
  document.getElementById('scheduledTime').value = '09:00';
  
  el.scheduleModal.style.display = 'block';
}

function closeScheduleModal() {
  el.scheduleModal.style.display = 'none';
  document.getElementById('scheduleForm').reset();
  document.getElementById('scheduleForm').removeAttribute('data-category');
}

async function updateQueueStatus(queueId, newStatus) {
  try {
    const res = await fetch('queue_operations.php', {
      method: 'POST',
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: 'update_queue_item',
        id: queueId,
        status: newStatus
      })
    });
    
    const result = await res.json();
    if (result.status === 'success') {
      for (const category in queueByCategory) {
        const itemIndex = queueByCategory[category].findIndex(item => item.id === queueId);
        if (itemIndex !== -1) {
          queueByCategory[category][itemIndex].status = newStatus;
          filterQueueByCategory(category);
          break;
        }
      }
      await refreshQueueStats();
      showToast('Status updated successfully!', 'success');
      
      // Auto-refresh queue to reflect changes
      setTimeout(async () => {
        await refreshQueue();
      }, 500);
    } else {
      showToast('Error: ' + result.message, 'error');
    }
  } catch (error) {
    showToast('Error updating status.', 'error');
    console.error('Error:', error);
  }
}
// Clear all queue function (with confirmation)
async function clearAllQueue() {
  const confirmed = confirm(
    '⚠️ WARNING: This will DELETE ALL queue items across ALL categories (Education, Medical, Burial) and reset queue numbers to start from #1.\n\n' +
    'This action cannot be undone!\n\n' +
    'Are you sure you want to continue?'
  );
  
  if (!confirmed) {
    return;
  }
  
  try {
    const clearRes = await fetch('clear_queue.php', {
      method: 'POST',
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: 'clear_all_queue' })
    });
    
    const clearResult = await clearRes.json();
    
    if (clearResult.status === 'success') {
      queueByCategory = {
        'Education': [],
        'Medical': [],
        'Burial': []
      };
      
      selectedQueueItems = {
        'Education': [],
        'Medical': [],
        'Burial': []
      };
      
      ['Education', 'Medical', 'Burial'].forEach(category => {
        renderQueueTableForCategory(category, []);
        
        const selectAllCheckbox = document.querySelector(`.selectAllCheckbox[data-category="${category}"]`);
        if (selectAllCheckbox) {
          selectAllCheckbox.checked = false;
          selectAllCheckbox.indeterminate = false;
        }
      });
      
      await refreshQueueStats();
      
      showToast(
        `✅ Queue cleared! ${clearResult.deleted_count} items removed. Queue numbers reset to #1.`,
        'success'
      );
              // Auto-refresh to confirm queue is cleared
        setTimeout(async () => {
          await refreshQueue();
        }, 500);
    } else {
      showToast('Error: ' + clearResult.message, 'error');
    }
  } catch (error) {
    showToast('Error clearing queue.', 'error');
    console.error('Error:', error);
  }
}
async function refreshQueue() {
  try {
    const res = await fetch('queue_operations.php', {
      method: 'POST',
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: 'get_queue' })
    });
    
    const result = await res.json();
    if (result.status === 'success') {
      queueByCategory = {};
      result.data.forEach(item => {
        const category = item.category;
        if (!queueByCategory[category]) {
          queueByCategory[category] = [];
        }
        queueByCategory[category].push(item);
      });
      
      ['Education', 'Medical', 'Burial'].forEach(category => {
        if (queueByCategory[category]) {
          filterQueueByCategory(category);
        }
      });
      
      await refreshQueueStats();
      // Only show toast when manually refreshed
      if (event && event.type === 'click') {
        showToast('Queue refreshed!', 'success');
      }
    }
  } catch (error) {
    console.error('Error refreshing queue:', error);
  }
}

async function refreshQueueStats() {
  try {
    const res = await fetch('queue_operations.php', {
      method: 'POST',
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: 'get_queue_stats' })
    });
    
    const result = await res.json();
    if (result.status === 'success') {
      queueStatsByCategory = result.data;
      
      let overallStats = {
        total_in_queue: 0,
        waiting: 0,
        scheduled: 0,
        completed: 0,
        cancelled: 0
      };
      
      Object.values(queueStatsByCategory).forEach(stats => {
        overallStats.total_in_queue += stats.total_in_queue;
        overallStats.waiting += stats.waiting;
        overallStats.scheduled += stats.scheduled;
        overallStats.completed += stats.completed;
        overallStats.cancelled += stats.cancelled;
      });
      
      if (el.statTotal) el.statTotal.textContent = overallStats.total_in_queue || 0;
      if (el.statWaiting) el.statWaiting.textContent = overallStats.waiting || 0;
      if (el.statScheduled) el.statScheduled.textContent = overallStats.scheduled || 0;
      if (el.statCompleted) el.statCompleted.textContent = overallStats.completed || 0;
    }
  } catch (error) {
    console.error('Error refreshing stats:', error);
  }
}

// ===== UTILITY FUNCTIONS =====
function showToast(msg, type = 'default') {
  if (!el.toast) return;
  
  el.toast.textContent = msg;
  el.toast.className = 'toast show';
  if (type !== 'default') {
    el.toast.classList.add(type);
  }
  clearTimeout(showToast._t);
  showToast._t = setTimeout(() => {
    el.toast.classList.remove('show', 'success', 'error');
  }, 3000);
}

function formatDate(dateString) {
  if (!dateString) return '-';
  const date = new Date(dateString);
  return date.toLocaleDateString('en-US', { 
    year: 'numeric', 
    month: 'short', 
    day: 'numeric' 
  });
}

function formatTime(timeString) {
  if (!timeString) return '-';
  const time = new Date(`2000-01-01 ${timeString}`);
  return time.toLocaleTimeString('en-US', { 
    hour: 'numeric', 
    minute: '2-digit',
    hour12: true
  });
}

// ===== EVENT LISTENERS =====
// Post form submission
const postForm = document.getElementById('postForm');
if (postForm) {
  postForm.addEventListener('submit', async (e) => {
    e.preventDefault();

    const postData = {
      title: document.getElementById('title').value.trim(),
      category: document.getElementById('categoryAdmin').value,
      subcategory: document.getElementById('subcategory').value || null,
      amount: Number(document.getElementById('amount').value.replace(/[^\d]/g,'')) || null,
      deadline: document.getElementById('deadline').value || null,
      status: document.getElementById('statusAdmin').value,
      provider: document.getElementById('source').value || 'Unspecified',
      isNew: document.getElementById('highlight').checked,
      desc: document.getElementById('desc').value || '',
      eligibility: document.getElementById('eligibility').value || '',
      requirements: document.getElementById('requirements').value || '',
      action: "available"
    };

    try {
      const res = await fetch('insert_post.php', {
        method: 'POST',
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify(postData)
      });
      const result = await res.json();
      if (result.status === "success") {
        postData.id = result.id;
        programs.unshift(postData);
        renderAdminTable();
        e.target.reset();
        document.getElementById('subcategoryWrapper').style.display = "none";
        document.getElementById('requirements').value = "";
        showToast("Post added to database", 'success');
      } else {
        showToast("Error: " + result.message, 'error');
      }
    } catch (error) {
      showToast("Error adding post", 'error');
      console.error('Error:', error);
    }
  });
}

// Schedule form submission
const scheduleForm = document.getElementById('scheduleForm');
if (scheduleForm) {
  scheduleForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    
    const category = e.target.getAttribute('data-category');
    if (!category || !selectedQueueItems[category] || selectedQueueItems[category].length === 0) {
      showToast('No items selected for scheduling.', 'error');
      return;
    }
    
    const scheduledDate = document.getElementById('scheduledDate').value;
    const scheduledTime = document.getElementById('scheduledTime').value;
    const notes = document.getElementById('scheduleNotes').value;
    
    try {
      const res = await fetch('queue_operations.php', {
        method: 'POST',
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: 'schedule_batch',
          queue_ids: selectedQueueItems[category],
          scheduled_date: scheduledDate,
          scheduled_time: scheduledTime,
          notes: notes
        })
      });
      
      const result = await res.json();
      if (result.status === 'success') {
        selectedQueueItems[category].forEach(queueId => {
          const itemIndex = queueByCategory[category].findIndex(item => item.id === queueId);
          if (itemIndex !== -1) {
            queueByCategory[category][itemIndex].status = 'scheduled';
            queueByCategory[category][itemIndex].scheduled_date = scheduledDate;
            queueByCategory[category][itemIndex].scheduled_time = scheduledTime;
            queueByCategory[category][itemIndex].notes = notes;
          }
        });
        
        selectedQueueItems[category] = [];
        selectNoneInCategory(category);
        filterQueueByCategory(category);
        await refreshQueueStats();
        closeScheduleModal();
        
        showToast(`${result.scheduled_count} ${category.toLowerCase()} appointments scheduled successfully!`, 'success');
        // Auto-refresh queue to reflect scheduled appointments
            setTimeout(async () => {
              await refreshQueue();
            }, 500);
      } else {
        showToast('Error: ' + result.message, 'error');
      }
    } catch (error) {
      showToast('Error scheduling appointments.', 'error');
      console.error('Error:', error);
    }
  });
}

// Modal close handlers
if (el.modal) {
  const closeBtn = el.modal.querySelector('.close');
  if (closeBtn) {
    closeBtn.onclick = function() {
      el.modal.style.display = 'none';
    }
  }
}

window.onclick = function(event) {
  if (event.target == el.modal) {
    el.modal.style.display = 'none';
  }
  if (event.target == el.scheduleModal) {
    el.scheduleModal.style.display = 'none';
  }
}
// ===== COMPLETED APPLICANTS DROPDOWN =====
function toggleCompletedDropdown(btn) {
  const dropdown = document.getElementById('completedDropdown');
  const arrow = document.getElementById('completedDropdownArrow');
  
  if (!dropdown || !arrow) return;
  
  if (dropdown.style.display === 'none' || dropdown.style.display === '') {
    dropdown.style.display = 'block';
    arrow.classList.add('rotated');
    btn.classList.add('active');
  } else {
    dropdown.style.display = 'none';
    arrow.classList.remove('rotated');
    btn.classList.remove('active');
  }
  
  return false;
}

// ===== FETCH COMPLETED APPLICANTS =====
async function fetchCompletedApplicants() {
  try {
    const response = await fetch('get_completed_applicants.php');
    const result = await response.json();
    
    if (result.status === 'success') {
      completedApplicants = result.completed;
      
      // Filter by category
      filterCompletedByCategory('Education');
      filterCompletedByCategory('Medical');
      filterCompletedByCategory('Burial');
      
      // Update stats
      updateCompletedStats();
    }
  } catch (error) {
    console.error('Error fetching completed applicants:', error);
  }
}

// ===== FILTER COMPLETED BY CATEGORY =====
function filterCompletedByCategory(category) {
  let searchFilter = '';
  let subcategoryFilter = 'all';
  
  if (category === 'Education') {
    searchFilter = document.getElementById('completedEducationSearch')?.value.toLowerCase() || '';
    filteredCompletedEducation = completedApplicants.filter(app => {
      const categoryMatch = app.category === 'Education';
      const searchMatch = !searchFilter || 
        app.username.toLowerCase().includes(searchFilter) ||
        app.program_title.toLowerCase().includes(searchFilter);
      return categoryMatch && searchMatch;
    });
    renderCompletedTable('Education');
  } else if (category === 'Medical') {
    searchFilter = document.getElementById('completedMedicalSearch')?.value.toLowerCase() || '';
    subcategoryFilter = document.getElementById('completedMedicalSubcategoryFilter')?.value || 'all';
    filteredCompletedMedical = completedApplicants.filter(app => {
      const categoryMatch = app.category === 'Medical';
      const subcategoryMatch = subcategoryFilter === 'all' || app.subcategory === subcategoryFilter;
      const searchMatch = !searchFilter || 
        app.username.toLowerCase().includes(searchFilter) ||
        app.program_title.toLowerCase().includes(searchFilter);
      return categoryMatch && subcategoryMatch && searchMatch;
    });
    renderCompletedTable('Medical');
  } else if (category === 'Burial') {
    searchFilter = document.getElementById('completedBurialSearch')?.value.toLowerCase() || '';
    filteredCompletedBurial = completedApplicants.filter(app => {
      const categoryMatch = app.category === 'Burial';
      const searchMatch = !searchFilter || 
        app.username.toLowerCase().includes(searchFilter) ||
        app.program_title.toLowerCase().includes(searchFilter);
      return categoryMatch && searchMatch;
    });
    renderCompletedTable('Burial');
  }
}

// ===== RENDER COMPLETED TABLE =====
function renderCompletedTable(category) {
  let tableBody, filteredData, countElement;
  
  if (category === 'Education') {
    tableBody = document.querySelector('#completedEducationTable tbody');
    filteredData = filteredCompletedEducation;
    countElement = document.getElementById('completedEducationFilterCount');
  } else if (category === 'Medical') {
    tableBody = document.querySelector('#completedMedicalTable tbody');
    filteredData = filteredCompletedMedical;
    countElement = document.getElementById('completedMedicalFilterCount');
  } else if (category === 'Burial') {
    tableBody = document.querySelector('#completedBurialTable tbody');
    filteredData = filteredCompletedBurial;
    countElement = document.getElementById('completedBurialFilterCount');
  }
  
  if (!tableBody) return;
  
  tableBody.innerHTML = '';
  
  if (filteredData.length === 0) {
    const colspan = category === 'Medical' ? 6 : 5;
    const tr = document.createElement('tr');
    tr.innerHTML = `<td colspan="${colspan}" style="text-align:center;padding:40px;color:var(--muted);">No completed applications found.</td>`;
    tableBody.appendChild(tr);
  } else {
    filteredData.forEach((app) => {
      const tr = document.createElement('tr');
      
      let subcategoryCell = '';
      if (category === 'Medical') {
        subcategoryCell = `<td>${app.subcategory || '-'}</td>`;
      }
      
      const completedDate = app.completed_at ? new Date(app.completed_at).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true
      }) : 'N/A';
      
      tr.innerHTML = `
        <td style="font-weight:500;">${app.username || 'N/A'}</td>
        <td style="font-size:12px;">${app.email || 'N/A'}</td>
        <td>${app.program_title || 'N/A'}</td>
        ${subcategoryCell}
        <td style="font-size:12px;">${completedDate}</td>
        <td>
          <button class="btn small" onclick="viewCompletedApplicant('${category}', ${app.application_id}, '${app.application_type}')" style="font-size:11px;padding:4px 6px;">View Details</button>
        </td>
      `;
      tableBody.appendChild(tr);
    });
  }
  
  if (countElement) {
    countElement.textContent = `${filteredData.length} record${filteredData.length !== 1 ? 's' : ''}`;
  }
}

// ===== UPDATE COMPLETED STATS =====
function updateCompletedStats() {
  const educationCount = completedApplicants.filter(a => a.category === 'Education').length;
  const medicalCount = completedApplicants.filter(a => a.category === 'Medical').length;
  const burialCount = completedApplicants.filter(a => a.category === 'Burial').length;
  
  const educationStat = document.getElementById('completedEducationCount');
  const medicalStat = document.getElementById('completedMedicalCount');
  const burialStat = document.getElementById('completedBurialCount');
  
  if (educationStat) educationStat.textContent = educationCount;
  if (medicalStat) medicalStat.textContent = medicalCount;
  if (burialStat) burialStat.textContent = burialCount;
}

// ===== VIEW COMPLETED APPLICANT DETAILS =====
async function viewCompletedApplicant(category, applicationId, applicationType) {
  try {
    const response = await fetch(`get_application_details.php?id=${applicationId}&type=${applicationType}`);
    const result = await response.json();
    
    if (result.status === 'success') {
      const app = result.application;
      
      let documentsCarousel = '';
      if (app.attachments && app.attachments !== 'null') {
        try {
          const attachments = JSON.parse(app.attachments);
          if (Array.isArray(attachments) && attachments.length > 0) {
            documentsCarousel = `
              <h4 style="margin-top: 20px; margin-bottom: 10px;">Submitted Documents</h4>
              <div class="document-carousel">
                <div class="carousel-container">
                  ${attachments.map((attachment, i) => {
                    const filename = attachment.split('/').pop();
                    const extension = filename.split('.').pop().toLowerCase();
                    const isPDF = extension === 'pdf';
                    const isImage = ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(extension);
                    
                    return `
                      <div class="carousel-slide ${i === 0 ? 'active' : ''}" data-index="${i}">
                        <a href="${attachment}" target="_blank" class="carousel-download">View</a>
                        <div class="carousel-counter">${i + 1} / ${attachments.length}</div>
                        <div class="carousel-filename">${filename}</div>
                        ${isPDF ? 
                          `<iframe src="${attachment}" type="application/pdf"></iframe>` :
                          isImage ?
                          `<img src="${attachment}" alt="${filename}">` :
                          `<div style="color: white; text-align: center;">
                            <p style="font-size: 48px; margin-bottom: 20px;">📄</p>
                            <p>Preview not available</p>
                          </div>`
                        }
                      </div>
                    `;
                  }).join('')}
                  
                  ${attachments.length > 1 ? `
                    <button class="carousel-nav prev" onclick="changeCarouselSlide(-1)">‹</button>
                    <button class="carousel-nav next" onclick="changeCarouselSlide(1)">›</button>
                  ` : ''}
                </div>
                
                ${attachments.length > 1 ? `
                  <div class="carousel-indicators">
                    ${attachments.map((_, i) => 
                      `<button class="carousel-indicator ${i === 0 ? 'active' : ''}" onclick="goToSlide(${i})"></button>`
                    ).join('')}
                  </div>
                ` : ''}
              </div>
            `;
          }
        } catch (e) {
          console.error('Error parsing attachments:', e);
        }
      }
      
      el.modalContent.innerHTML = `
        <h3>✅ Completed Application Details</h3>
        <div style="display:grid;gap:12px;">
          <p><strong>Name:</strong> ${app.username || 'N/A'}</p>
          <p><strong>Email:</strong> ${app.email || 'N/A'}</p>
          <p><strong>Program:</strong> ${app.program_title || 'N/A'}</p>
          <p><strong>Category:</strong> ${app.category || 'N/A'}</p>
          ${app.subcategory ? `<p><strong>Subcategory:</strong> ${app.subcategory}</p>` : ''}
          <p><strong>Status:</strong> <span class="status-badge status-completed">Completed</span></p>
          <p><strong>Submitted:</strong> ${formatDate(app.submitted_at)}</p>
          <p><strong>Completed:</strong> ${formatDate(app.completed_at)}</p>
          ${documentsCarousel}
        </div>
      `;
      el.modal.style.display = 'block';
    }
  } catch (error) {
    console.error('Error viewing completed applicant:', error);
    showToast('Error loading applicant details', 'error');
  }
}

// ===== INITIALIZATION =====
// Render initial tables
renderAdminTable();
// Fetch and render completed applicants
fetchCompletedApplicants();

// Initialize all applicant categories
filterApplicantsByCategory('Education');
filterApplicantsByCategory('Medical');
filterApplicantsByCategory('Burial');

// Initialize queue tables for each category
['Education', 'Medical', 'Burial'].forEach(category => {
  if (queueByCategory[category] && queueByCategory[category].length > 0) {
    renderQueueTableForCategory(category, queueByCategory[category]);
  }
});
// Carousel navigation variables
let currentSlideIndex = 0;

function changeCarouselSlide(direction) {
  const slides = document.querySelectorAll('.carousel-slide');
  const indicators = document.querySelectorAll('.carousel-indicator');
  
  if (slides.length === 0) return;
  
  slides[currentSlideIndex].classList.remove('active');
  indicators[currentSlideIndex].classList.remove('active');
  
  currentSlideIndex += direction;
  
  if (currentSlideIndex >= slides.length) {
    currentSlideIndex = 0;
  } else if (currentSlideIndex < 0) {
    currentSlideIndex = slides.length - 1;
  }
  
  slides[currentSlideIndex].classList.add('active');
  indicators[currentSlideIndex].classList.add('active');
}

function goToSlide(index) {
  const slides = document.querySelectorAll('.carousel-slide');
  const indicators = document.querySelectorAll('.carousel-indicator');
  
  if (slides.length === 0) return;
  
  slides[currentSlideIndex].classList.remove('active');
  indicators[currentSlideIndex].classList.remove('active');
  
  currentSlideIndex = index;
  
  slides[currentSlideIndex].classList.add('active');
  indicators[currentSlideIndex].classList.add('active');
}

// Reset carousel index when modal is closed
const originalModalClose = el.modal.querySelector('.close').onclick;
el.modal.querySelector('.close').onclick = function() {
  currentSlideIndex = 0;
  el.modal.style.display = 'none';
}

// Also reset on window click
const originalWindowClick = window.onclick;
window.onclick = function(event) {
  if (event.target == el.modal) {
    currentSlideIndex = 0;
    el.modal.style.display = 'none';
  }
  if (event.target == el.scheduleModal) {
    el.scheduleModal.style.display = 'none';
  }
}
let lastApplicantCount = applicants.length;
let lastProgramCount = programs.length;
let lastQueueCount = Object.values(queueByCategory).reduce((sum, arr) => sum + arr.length, 0);
let lastCompletedCount = 0; // Initialize completed count

// Auto-refresh applicants every 5 seconds
setInterval(async function() {
  try {
    const response = await fetch('get_applicants.php');
    const result = await response.json();
    
    if (result.status === 'success') {
      const newApplicantCount = result.applicants.length;
      const oldApplicantCount = lastApplicantCount;
      
      // Always update applicants array
      applicants = result.applicants;
      
      // Re-filter and render all applicant tables
      filterApplicantsByCategory('Education');
      filterApplicantsByCategory('Medical');
      filterApplicantsByCategory('Burial');
      
      if (newApplicantCount > oldApplicantCount) {
        const newApplicants = newApplicantCount - oldApplicantCount;
        
        // Show notification
        showToast(
          `${newApplicants} new application${newApplicants > 1 ? 's' : ''} received!`,
          'success'
        );
        
        // Play notification sound
        playNotificationSound();
        
        lastApplicantCount = newApplicantCount;
      }
    }
  } catch (error) {
    console.error('Error checking for new applicants:', error);
  }
}, 5000); // Check every 5 seconds

// Auto-refresh programs every 10 seconds
setInterval(async function() {
  try {
    const response = await fetch('get_programs.php');
    const result = await response.json();
    
    if (result.status === 'success') {
      if (result.programs.length !== lastProgramCount) {
        programs = result.programs;
        renderAdminTable();
        lastProgramCount = programs.length;
      }
    }
  } catch (error) {
    console.error('Error checking for program updates:', error);
  }
}, 5000); // Check every 5 seconds
// Auto-refresh completed applicants every 8 seconds

lastCompletedCount = completedApplicants.length; 

// Auto-refresh completed applicants every 8 seconds
lastCompletedCount = completedApplicants.length; // ✅ No 'let' keyword

setInterval(async function() {
  try {
    const response = await fetch('get_completed_applicants.php');
    const result = await response.json();
    
    if (result.status === 'success') {
      const newCompletedCount = result.completed.length;
      const oldCompletedCount = lastCompletedCount;
      
      // Always update completed applicants array
      completedApplicants = result.completed;
      
      // Re-filter and render all completed tables
      filterCompletedByCategory('Education');
      filterCompletedByCategory('Medical');
      filterCompletedByCategory('Burial');
      
      // Update stats
      updateCompletedStats();
      
      if (newCompletedCount > oldCompletedCount) {
        const newCompleted = newCompletedCount - oldCompletedCount;
        
        // Show notification
        showToast(
          `🎉 ${newCompleted} application${newCompleted > 1 ? 's' : ''} marked as completed!`,
          'success'
        );
        
        // Play notification sound
        playNotificationSound();
        
        lastCompletedCount = newCompletedCount;
      }
    }
  } catch (error) {
    console.error('Error checking for completed applicants:', error);
  }
}, 8000); // Check every 8 seconds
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

// ===== INITIALIZATION =====
// Render initial tables
renderAdminTable();

// Initialize all applicant categories
filterApplicantsByCategory('Education');
filterApplicantsByCategory('Medical');
filterApplicantsByCategory('Burial');

// Initialize queue tables for each category
['Education', 'Medical', 'Burial'].forEach(category => {
  if (queueByCategory[category] && queueByCategory[category].length > 0) {
    renderQueueTableForCategory(category, queueByCategory[category]);
  }
});

console.log('🔄 Admin auto-refresh enabled: Applicants (5s) | Programs (5s) | Completed (8s)');

// ===== DOWNLOAD COMPLETED LIST AS PDF =====
function downloadCompletedPDF(category) {
  let filteredData;
  
  if (category === 'Education') {
    filteredData = filteredCompletedEducation;
  } else if (category === 'Medical') {
    filteredData = filteredCompletedMedical;
  } else if (category === 'Burial') {
    filteredData = filteredCompletedBurial;
  }
  
  if (!filteredData || filteredData.length === 0) {
    showToast('No completed applicants to download', 'error');
    return;
  }
  
  // Initialize jsPDF
  const { jsPDF } = window.jspdf;
  const doc = new jsPDF('landscape'); // Landscape orientation for wider tables
  
  // Add title
  doc.setFontSize(18);
  doc.setTextColor(196, 30, 58); // Brand color
  doc.text(`Completed ${category} Applicants`, 14, 20);
  
  // Add metadata
  doc.setFontSize(10);
  doc.setTextColor(100);
  doc.text(`Total Records: ${filteredData.length}`, 14, 28);
  doc.text(`Generated: ${new Date().toLocaleString()}`, 14, 33);
  
  // Prepare table data
  const tableData = filteredData.map((app, index) => {
    const completedDate = app.completed_at ? new Date(app.completed_at).toLocaleString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true
    }) : 'N/A';
    
    if (category === 'Medical') {
      return [
        index + 1,
        app.username || 'N/A',
        app.email || 'N/A',
        app.program_title || 'N/A',
        app.subcategory || '-',
        completedDate
      ];
    } else {
      return [
        index + 1,
        app.username || 'N/A',
        app.email || 'N/A',
        app.program_title || 'N/A',
        completedDate
      ];
    }
  });
  
  // Define columns
  const columns = category === 'Medical' 
    ? ['No.', 'Name', 'Email', 'Program', 'Type', 'Completed Date']
    : ['No.', 'Name', 'Email', 'Program', 'Completed Date'];
  
  // Add table
  doc.autoTable({
    head: [columns],
    body: tableData,
    startY: 40,
    theme: 'striped',
    headStyles: {
      fillColor: [196, 30, 58], // Brand color
      textColor: 255,
      fontStyle: 'bold'
    },
    styles: {
      fontSize: 9,
      cellPadding: 3
    },
    columnStyles: {
      0: { cellWidth: 15 }, // No.
      1: { cellWidth: 40 }, // Name
      2: { cellWidth: 50 }, // Email
      3: { cellWidth: 'auto' }, // Program
      4: { cellWidth: 45 } // Date or Type
    }
  });
  
  // Save PDF
  const timestamp = new Date().toISOString().split('T')[0];
  doc.save(`Completed_${category}_Applicants_${timestamp}.pdf`);
  
  showToast(`✅ PDF downloaded: ${filteredData.length} records`, 'success');
}

// ===== DOWNLOAD COMPLETED LIST AS EXCEL (CSV) =====
function downloadCompletedExcel(category) {
  let filteredData;
  
  if (category === 'Education') {
    filteredData = filteredCompletedEducation;
  } else if (category === 'Medical') {
    filteredData = filteredCompletedMedical;
  } else if (category === 'Burial') {
    filteredData = filteredCompletedBurial;
  }
  
  if (!filteredData || filteredData.length === 0) {
    showToast('No completed applicants to download', 'error');
    return;
  }
  
  // Create CSV content with BOM for proper Excel encoding
  let csvContent = "\uFEFF"; // UTF-8 BOM
  
  // Add title and metadata
  csvContent += `Completed ${category} Applicants\n`;
  csvContent += `Total Records: ${filteredData.length}\n`;
  csvContent += `Generated: ${new Date().toLocaleString()}\n`;
  csvContent += `\n`; // Empty line
  
  // Add header
  if (category === 'Medical') {
    csvContent += "No.,Name,Email,Program,Medical Type,Completed Date\n";
  } else {
    csvContent += "No.,Name,Email,Program,Completed Date\n";
  }
  
  // Add data rows
  filteredData.forEach((app, index) => {
    const completedDate = app.completed_at ? new Date(app.completed_at).toLocaleString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true
    }) : 'N/A';
    
    const name = (app.username || 'N/A').replace(/"/g, '""'); // Escape quotes
    const email = (app.email || 'N/A').replace(/"/g, '""');
    const program = (app.program_title || 'N/A').replace(/"/g, '""');
    
    if (category === 'Medical') {
      const subcategory = (app.subcategory || '-').replace(/"/g, '""');
      csvContent += `${index + 1},"${name}","${email}","${program}","${subcategory}","${completedDate}"\n`;
    } else {
      csvContent += `${index + 1},"${name}","${email}","${program}","${completedDate}"\n`;
    }
  });
  
  // Create blob and download
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
  const link = document.createElement("a");
  const url = URL.createObjectURL(blob);
  
  link.setAttribute("href", url);
  const timestamp = new Date().toISOString().split('T')[0];
  link.setAttribute("download", `Completed_${category}_Applicants_${timestamp}.csv`);
  
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
  
  showToast(`✅ Excel file downloaded: ${filteredData.length} records`, 'success');
}

// ===== PRINT COMPLETED LIST =====
function printCompletedList(category) {
  let filteredData;
  
  if (category === 'Education') {
    filteredData = filteredCompletedEducation;
  } else if (category === 'Medical') {
    filteredData = filteredCompletedMedical;
  } else if (category === 'Burial') {
    filteredData = filteredCompletedBurial;
  }
  
  if (!filteredData || filteredData.length === 0) {
    showToast('No completed applicants to print', 'error');
    return;
  }
  
  // Create print window
  const printWindow = window.open('', '_blank');
  
  let tableRows = '';
  filteredData.forEach((app, index) => {
    const completedDate = app.completed_at ? new Date(app.completed_at).toLocaleString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true
    }) : 'N/A';
    
    let subcategoryCell = '';
    if (category === 'Medical') {
      subcategoryCell = `<td>${app.subcategory || '-'}</td>`;
    }
    
    tableRows += `
      <tr>
        <td>${index + 1}</td>
        <td>${app.username || 'N/A'}</td>
        <td>${app.email || 'N/A'}</td>
        <td>${app.program_title || 'N/A'}</td>
        ${subcategoryCell}
        <td>${completedDate}</td>
      </tr>
    `;
  });
  
  const subcategoryHeader = category === 'Medical' ? '<th>Medical Type</th>' : '';
  
  printWindow.document.write(`
    <!DOCTYPE html>
    <html>
    <head>
      <title>Completed ${category} Applicants</title>
      <style>
        @page {
          size: landscape;
          margin: 1cm;
        }
        body {
          font-family: Arial, sans-serif;
          padding: 20px;
        }
        .header {
          text-align: center;
          margin-bottom: 30px;
          border-bottom: 3px solid #C41E3A;
          padding-bottom: 15px;
        }
        h1 {
          color: #C41E3A;
          margin: 0 0 10px 0;
          font-size: 24px;
        }
        .metadata {
          color: #666;
          font-size: 12px;
        }
        table {
          width: 100%;
          border-collapse: collapse;
          margin-top: 20px;
        }
        th, td {
          border: 1px solid #ddd;
          padding: 10px 8px;
          text-align: left;
          font-size: 11px;
        }
        th {
          background-color: #C41E3A;
          color: white;
          font-weight: bold;
        }
        tr:nth-child(even) {
          background-color: #f9f9f9;
        }
        .footer {
          margin-top: 30px;
          text-align: center;
          font-size: 10px;
          color: #888;
        }
        @media print {
          button {
            display: none;
          }
          body {
            padding: 0;
          }
        }
        .print-btn {
          margin: 20px auto;
          display: block;
          padding: 12px 24px;
          background: #C41E3A;
          color: white;
          border: none;
          border-radius: 8px;
          cursor: pointer;
          font-size: 16px;
          font-weight: bold;
        }
        .print-btn:hover {
          background: #A01830;
        }
      </style>
    </head>
    <body>
      <div class="header">
        <h1>✅ Completed ${category} Applicants</h1>
        <div class="metadata">
          <strong>Total Records:</strong> ${filteredData.length} | 
          <strong>Generated:</strong> ${new Date().toLocaleString()}
        </div>
      </div>
      
      <button class="print-btn" onclick="window.print()">🖨️ Print This Page</button>
      
      <table>
        <thead>
          <tr>
            <th style="width: 50px;">No.</th>
            <th>Name</th>
            <th>Email</th>
            <th>Program</th>
            ${subcategoryHeader}
            <th>Completed Date</th>
          </tr>
        </thead>
        <tbody>
          ${tableRows}
        </tbody>
      </table>
      
      <div class="footer">
        <p>Financial Assistance Portal - BATAS Admin | Generated automatically</p>
      </div>
    </body>
    </html>
  `);
  
  printWindow.document.close();
}

</script>
</body>
</html>