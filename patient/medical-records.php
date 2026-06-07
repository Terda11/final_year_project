<?php
// patient/medical-records.php
session_start();

include "../config/database.php";

// Check if user is logged in and is a patient
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../index.php");
    exit();
}

$patient_id = $_SESSION['patient_id'];
$user_id = $_SESSION['user_id'];

// Get patient details
$query = "SELECT u.name, u.phone, u.email, p.age, p.gender, p.address 
          FROM users u 
          JOIN patients p ON u.user_id = p.user_id 
          WHERE u.user_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$patient = $stmt->get_result()->fetch_assoc();

// Get all appointments (medical records)
$query = "SELECT a.appointment_id, a.appointment_time, a.status,
                 d.name as department_name, u.name as doctor_name,
                 doc.specialization,
                 DATE_FORMAT(a.appointment_time, '%M %d, %Y') as visit_date,
                 DATE_FORMAT(a.appointment_time, '%h:%i %p') as visit_time
          FROM appointments a
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN users u ON doc.user_id = u.user_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE a.patient_id = ?
          ORDER BY a.appointment_time DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$all_appointments = $stmt->get_result();

// Get specific appointment details if selected
$selected_appointment = null;
$diagnoses = [];
$prescriptions = [];
$lab_tests = [];
$medical_notes = [];

if (isset($_GET['appointment_id'])) {
    $appointment_id = intval($_GET['appointment_id']);
    
    // Verify appointment belongs to this patient
    $check_query = "SELECT appointment_id FROM appointments WHERE appointment_id = ? AND patient_id = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("ii", $appointment_id, $patient_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $selected_appointment = $appointment_id;
        
        // Get appointment details
        $appt_query = "SELECT a.*, d.name as department_name, u.name as doctor_name,
                              doc.specialization,
                              DATE_FORMAT(a.appointment_time, '%M %d, %Y') as visit_date,
                              DATE_FORMAT(a.appointment_time, '%h:%i %p') as visit_time
                       FROM appointments a
                       JOIN doctors doc ON a.doctor_id = doc.doctor_id
                       JOIN users u ON doc.user_id = u.user_id
                       JOIN departments d ON doc.department_id = d.department_id
                       WHERE a.appointment_id = ?";
        $appt_stmt = $conn->prepare($appt_query);
        $appt_stmt->bind_param("i", $appointment_id);
        $appt_stmt->execute();
        $appointment_details = $appt_stmt->get_result()->fetch_assoc();
        
        // Get diagnoses for this appointment
        $diag_query = "SELECT * FROM diagnoses WHERE appointment_id = ? ORDER BY created_at DESC";
        $diag_stmt = $conn->prepare($diag_query);
        $diag_stmt->bind_param("i", $appointment_id);
        $diag_stmt->execute();
        $diagnoses = $diag_stmt->get_result();
        
        // Get prescriptions for this appointment
        $presc_query = "SELECT p.*, m.name as medicine_name, m.dosage_form 
                        FROM prescriptions p
                        JOIN medicines m ON p.medicine_id = m.medicine_id
                        WHERE p.appointment_id = ? 
                        ORDER BY p.created_at DESC";
        $presc_stmt = $conn->prepare($presc_query);
        $presc_stmt->bind_param("i", $appointment_id);
        $presc_stmt->execute();
        $prescriptions = $presc_stmt->get_result();
        
        // Get lab tests for this appointment
        $lab_query = "SELECT lt.*, ltc.category_name 
                      FROM lab_tests lt
                      JOIN lab_test_categories ltc ON lt.test_category_id = ltc.category_id
                      WHERE lt.appointment_id = ? 
                      ORDER BY lt.requested_date DESC";
        $lab_stmt = $conn->prepare($lab_query);
        $lab_stmt->bind_param("i", $appointment_id);
        $lab_stmt->execute();
        $lab_tests = $lab_stmt->get_result();
        
        // Get medical notes for this appointment
        $notes_query = "SELECT * FROM medical_notes WHERE appointment_id = ? ORDER BY created_at DESC";
        $notes_stmt = $conn->prepare($notes_query);
        $notes_stmt->bind_param("i", $appointment_id);
        $notes_stmt->execute();
        $medical_notes = $notes_stmt->get_result();
    }
}

// Handle PDF download
if (isset($_GET['download']) && isset($_GET['appointment_id'])) {
    $download_id = intval($_GET['appointment_id']);
    
    // Verify appointment belongs to this patient
    $check_query = "SELECT appointment_id FROM appointments WHERE appointment_id = ? AND patient_id = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("ii", $download_id, $patient_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        // Redirect to PDF generator (you'll need to create this file)
        header("Location: generate-record-pdf.php?appointment_id=" . $download_id);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medical Records · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-teal: #2CA6A4;
            --dark-teal: #1F7F7D;
            --light-teal: #E6F4F4;
            --sidebar-bg: #F0F9FA;
            --page-bg: #F5F7FA;
            --card-white: #FFFFFF;
            --dark-text: #0F172A;
            --gray-text: #64748B;
            --border-light: #E2E8F0;
            --warning-yellow: #FEF3C7;
            --warning-text: #92400E;
            --success-green: #D1FAE5;
            --success-text: #065F46;
            --info-blue: #DBEAFE;
            --info-text: #1E40AF;
            --shadow-sm: 0 4px 12px rgba(0, 0, 0, 0.03);
            --shadow-md: 0 8px 24px rgba(0, 0, 0, 0.05);
            --transition: all 0.2s ease;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--page-bg);
            color: var(--dark-text);
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles (same as dashboard) */
        .sidebar {
            width: 280px;
            background: var(--sidebar-bg);
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            border-right: 1px solid var(--border-light);
            padding: 28px 20px;
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            box-shadow: 2px 0 12px rgba(0,0,0,0.02);
            z-index: 100;
        }

        .sidebar-header {
            margin-bottom: 30px;
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logo-icon {
            width: 42px;
            height: 42px;
            background: var(--primary-teal);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
            box-shadow: 0 6px 12px rgba(44,166,164,0.2);
        }

        .logo-text h2 {
            font-size: 1rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--dark-text);
        }

        .logo-text span {
            font-size: 0.75rem;
            color: var(--gray-text);
        }

        .sidebar-nav {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            border-radius: 14px;
            color: var(--gray-text);
            font-weight: 500;
            transition: var(--transition);
            cursor: pointer;
            text-decoration: none;
        }

        .nav-item i {
            width: 22px;
            font-size: 1.2rem;
            color: var(--primary-teal);
            transition: var(--transition);
        }

        .nav-item:hover {
            background: rgba(255,255,255,0.7);
            color: var(--primary-teal);
        }

        .nav-item.active {
            background: var(--card-white);
            color: var(--primary-teal);
            font-weight: 600;
            box-shadow: var(--shadow-sm);
            border: 1px solid rgba(44,166,164,0.1);
        }

        .nav-item.active i {
            color: var(--primary-teal);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
            transition: var(--transition);
        }

        /* Page Header */
        .page-header {
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-header h1 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark-text);
        }

        .page-header h1 i {
            color: var(--primary-teal);
            margin-right: 12px;
        }

        .header-actions {
            display: flex;
            gap: 12px;
        }

        .btn-primary {
            padding: 12px 24px;
            background: var(--primary-teal);
            border: none;
            border-radius: 40px;
            font-weight: 600;
            color: white;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 8px 16px rgba(44,166,164,0.15);
            text-decoration: none;
            font-size: 0.95rem;
        }

        .btn-primary:hover {
            background: var(--dark-teal);
            transform: scale(1.02);
        }

        .btn-secondary {
            padding: 12px 24px;
            background: white;
            border: 1px solid var(--border-light);
            border-radius: 40px;
            font-weight: 600;
            color: var(--dark-text);
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 0.95rem;
        }

        .btn-secondary:hover {
            border-color: var(--primary-teal);
            background: var(--light-teal);
            color: var(--primary-teal);
        }

        /* Records Layout */
        .records-container {
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 25px;
        }

        /* Timeline Sidebar */
        .timeline-sidebar {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            height: fit-content;
        }

        .timeline-header {
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .timeline-header h3 {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .record-count {
            background: var(--light-teal);
            color: var(--primary-teal);
            padding: 4px 12px;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .timeline-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 600px;
            overflow-y: auto;
            padding-right: 5px;
        }

        .timeline-list::-webkit-scrollbar {
            width: 4px;
        }

        .timeline-list::-webkit-scrollbar-track {
            background: var(--border-light);
            border-radius: 10px;
        }

        .timeline-list::-webkit-scrollbar-thumb {
            background: var(--primary-teal);
            border-radius: 10px;
        }

        .timeline-item {
            padding: 15px;
            border: 1px solid var(--border-light);
            border-radius: 16px;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            color: inherit;
            display: block;
        }

        .timeline-item:hover {
            border-color: var(--primary-teal);
            background: var(--light-teal);
            transform: translateX(4px);
        }

        .timeline-item.active {
            border-color: var(--primary-teal);
            background: var(--light-teal);
            border-left: 4px solid var(--primary-teal);
        }

        .timeline-date {
            font-size: 0.8rem;
            color: var(--gray-text);
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .timeline-date i {
            color: var(--primary-teal);
            font-size: 0.7rem;
        }

        .timeline-title {
            font-weight: 600;
            margin-bottom: 4px;
        }

        .timeline-doctor {
            font-size: 0.85rem;
            color: var(--gray-text);
            margin-bottom: 8px;
        }

        .timeline-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 40px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-completed {
            background: var(--success-green);
            color: var(--success-text);
        }

        .status-scheduled {
            background: var(--info-blue);
            color: var(--info-text);
        }

        .status-cancelled {
            background: #FEE2E2;
            color: #991B1B;
        }

        /* Record Details */
        .record-details {
            background: var(--card-white);
            border-radius: 24px;
            padding: 30px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
        }

        .no-selection {
            text-align: center;
            padding: 60px 20px;
            color: var(--gray-text);
        }

        .no-selection i {
            font-size: 4rem;
            color: var(--light-teal);
            margin-bottom: 20px;
        }

        .no-selection h3 {
            font-size: 1.4rem;
            margin-bottom: 10px;
            color: var(--dark-text);
        }

        .record-header {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .record-header-left h2 {
            font-size: 1.5rem;
            margin-bottom: 10px;
        }

        .record-meta {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--gray-text);
            font-size: 0.95rem;
        }

        .meta-item i {
            color: var(--primary-teal);
            width: 18px;
        }

        .record-actions {
            display: flex;
            gap: 12px;
        }

        .btn-download {
            padding: 10px 20px;
            background: var(--light-teal);
            border: 1px solid var(--primary-teal);
            border-radius: 40px;
            color: var(--primary-teal);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .btn-download:hover {
            background: var(--primary-teal);
            color: white;
        }

        .btn-print {
            padding: 10px 20px;
            background: white;
            border: 1px solid var(--border-light);
            border-radius: 40px;
            color: var(--dark-text);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .btn-print:hover {
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        /* Record Sections */
        .record-section {
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: var(--primary-teal);
        }

        .diagnosis-card {
            background: var(--light-teal);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 15px;
        }

        .diagnosis-title {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 10px;
            color: var(--dark-teal);
        }

        .diagnosis-description {
            color: var(--dark-text);
            line-height: 1.6;
            margin-bottom: 10px;
        }

        .diagnosis-date {
            font-size: 0.85rem;
            color: var(--gray-text);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Prescription Table */
        .prescriptions-table {
            width: 100%;
            border-collapse: collapse;
        }

        .prescriptions-table th {
            text-align: left;
            padding: 12px;
            background: var(--light-teal);
            color: var(--dark-teal);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .prescriptions-table td {
            padding: 12px;
            border-bottom: 1px solid var(--border-light);
        }

        .prescriptions-table tr:last-child td {
            border-bottom: none;
        }

        .medicine-name {
            font-weight: 600;
        }

        .dosage {
            color: var(--gray-text);
            font-size: 0.85rem;
        }

        .instructions {
            color: var(--dark-text);
            font-style: italic;
        }

        /* Lab Tests */
        .lab-test-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            border: 1px solid var(--border-light);
            border-radius: 12px;
            margin-bottom: 10px;
        }

        .lab-test-info h4 {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .lab-test-category {
            font-size: 0.85rem;
            color: var(--primary-teal);
            margin-bottom: 5px;
        }

        .lab-test-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 40px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-pending {
            background: var(--warning-yellow);
            color: var(--warning-text);
        }

        .status-completed {
            background: var(--success-green);
            color: var(--success-text);
        }

        .lab-test-result {
            text-align: right;
        }

        .result-value {
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--dark-teal);
        }

        .result-range {
            font-size: 0.8rem;
            color: var(--gray-text);
        }

        .view-result {
            padding: 8px 16px;
            background: var(--light-teal);
            border: none;
            border-radius: 40px;
            color: var(--primary-teal);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            margin-top: 5px;
        }

        .view-result:hover {
            background: var(--primary-teal);
            color: white;
        }

        /* Medical Notes */
        .note-item {
            background: #F8FAFC;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid var(--primary-teal);
        }

        .note-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .note-author {
            font-weight: 600;
            color: var(--dark-teal);
        }

        .note-date {
            font-size: 0.85rem;
            color: var(--gray-text);
        }

        .note-content {
            color: var(--dark-text);
            line-height: 1.6;
        }

        /* Empty States */
        .empty-state {
            text-align: center;
            padding: 40px;
            background: #F8FAFC;
            border-radius: 16px;
            color: var(--gray-text);
        }

        .empty-state i {
            font-size: 3rem;
            color: var(--light-teal);
            margin-bottom: 15px;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .records-container {
                grid-template-columns: 320px 1fr;
            }
        }

        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
                padding: 20px 10px;
            }
            
            .logo-text, .nav-item span {
                display: none;
            }
            
            .main-content {
                margin-left: 80px;
            }
            
            .records-container {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 20px 15px;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .record-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .prescriptions-table {
                display: block;
                overflow-x: auto;
            }
        }

        /* Print Styles */
        @media print {
            .sidebar, .timeline-sidebar, .header-actions, .record-actions, .btn-print, .btn-download {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .record-details {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>
<body>
    <!-- Include Sidebar -->
    <?php include 'sidebar.php'; ?>
    
    <!-- Main Content -->
    <main class="main-content">
        <!-- Include Header -->
        <?php include 'header.php'; ?>
        
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-notes-medical"></i>
                Medical Records
            </h1>
            <div class="header-actions">
                <a href="#" class="btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print Summary
                </a>
                <a href="medical-records.php?download=all" class="btn-primary">
                    <i class="fas fa-download"></i> Download All
                </a>
            </div>
        </div>
        
        <!-- Records Container -->
        <div class="records-container">
            <!-- Timeline Sidebar -->
            <div class="timeline-sidebar">
                <div class="timeline-header">
                    <h3>Visit History</h3>
                    <span class="record-count"><?php echo $all_appointments->num_rows; ?> records</span>
                </div>
                
                <div class="timeline-list">
                    <?php if ($all_appointments->num_rows > 0): ?>
                        <?php while($record = $all_appointments->fetch_assoc()): ?>
                            <a href="?appointment_id=<?php echo $record['appointment_id']; ?>" 
                               class="timeline-item <?php echo (isset($_GET['appointment_id']) && $_GET['appointment_id'] == $record['appointment_id']) ? 'active' : ''; ?>">
                                <div class="timeline-date">
                                    <i class="far fa-calendar-alt"></i>
                                    <?php echo $record['visit_date']; ?>
                                </div>
                                <div class="timeline-title">
                                    <?php echo htmlspecialchars($record['department_name']); ?>
                                </div>
                                <div class="timeline-doctor">
                                    <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($record['doctor_name']); ?>
                                </div>
                                <span class="timeline-status status-<?php echo strtolower($record['status']); ?>">
                                    <?php echo $record['status']; ?>
                                </span>
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 30px;">
                            <i class="fas fa-folder-open" style="font-size: 2.5rem; color: var(--light-teal); margin-bottom: 15px;"></i>
                            <p>No medical records found.</p>
                            <a href="appointments.php?action=new" class="btn-primary" style="display: inline-block; margin-top: 15px;">Book Appointment</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Record Details -->
            <div class="record-details">
                <?php if ($selected_appointment && isset($appointment_details)): ?>
                    <!-- Record Header -->
                    <div class="record-header">
                        <div class="record-header-left">
                            <h2><?php echo htmlspecialchars($appointment_details['department_name']); ?></h2>
                            <div class="record-meta">
                                <span class="meta-item">
                                    <i class="fas fa-calendar"></i> <?php echo $appointment_details['visit_date']; ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-clock"></i> <?php echo $appointment_details['visit_time']; ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($appointment_details['doctor_name']); ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($appointment_details['specialization']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="record-actions">
                            <a href="?download=<?php echo $appointment_details['appointment_id']; ?>" class="btn-download">
                                <i class="fas fa-download"></i> Download
                            </a>
                            <button class="btn-print" onclick="window.print()">
                                <i class="fas fa-print"></i> Print
                            </button>
                        </div>
                    </div>
                    
                    <!-- Diagnoses Section -->
                    <div class="record-section">
                        <h3 class="section-title">
                            <i class="fas fa-stethoscope"></i>
                            Diagnoses
                        </h3>
                        
                        <?php if ($diagnoses->num_rows > 0): ?>
                            <?php while($diagnosis = $diagnoses->fetch_assoc()): ?>
                                <div class="diagnosis-card">
                                    <div class="diagnosis-title">
                                        <?php echo htmlspecialchars($diagnosis['diagnosis_title']); ?>
                                    </div>
                                    <div class="diagnosis-description">
                                        <?php echo nl2br(htmlspecialchars($diagnosis['description'])); ?>
                                    </div>
                                    <div class="diagnosis-date">
                                        <i class="far fa-clock"></i>
                                        Diagnosed on <?php echo date('F j, Y', strtotime($diagnosis['created_at'])); ?>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-notes-medical"></i>
                                <p>No diagnoses recorded for this visit.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Prescriptions Section -->
                    <div class="record-section">
                        <h3 class="section-title">
                            <i class="fas fa-prescription"></i>
                            Prescriptions
                        </h3>
                        
                        <?php if ($prescriptions->num_rows > 0): ?>
                            <table class="prescriptions-table">
                                <thead>
                                    <tr>
                                        <th>Medicine</th>
                                        <th>Dosage</th>
                                        <th>Frequency</th>
                                        <th>Duration</th>
                                        <th>Instructions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($prescription = $prescriptions->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <span class="medicine-name"><?php echo htmlspecialchars($prescription['medicine_name']); ?></span>
                                                <div class="dosage"><?php echo htmlspecialchars($prescription['dosage_form']); ?></div>
                                            </td>
                                            <td><?php echo htmlspecialchars($prescription['dosage']); ?></td>
                                            <td><?php echo htmlspecialchars($prescription['frequency']); ?></td>
                                            <td><?php echo htmlspecialchars($prescription['duration']); ?> days</td>
                                            <td class="instructions"><?php echo htmlspecialchars($prescription['instructions']); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas="fa-pills"></i>
                                <p>No prescriptions from this visit.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Lab Tests Section -->
                    <div class="record-section">
                        <h3 class="section-title">
                            <i class="fas fa-flask"></i>
                            Lab Tests
                        </h3>
                        
                        <?php if ($lab_tests->num_rows > 0): ?>
                            <?php while($test = $lab_tests->fetch_assoc()): ?>
                                <div class="lab-test-item">
                                    <div class="lab-test-info">
                                        <h4><?php echo htmlspecialchars($test['test_name']); ?></h4>
                                        <div class="lab-test-category">
                                            <i class="fas fa-tag"></i> <?php echo htmlspecialchars($test['category_name']); ?>
                                        </div>
                                        <span class="lab-test-status status-<?php echo strtolower($test['status']); ?>">
                                            <?php echo $test['status']; ?>
                                        </span>
                                    </div>
                                    <?php if ($test['status'] == 'Completed' && $test['result_value']): ?>
                                        <div class="lab-test-result">
                                            <div class="result-value"><?php echo htmlspecialchars($test['result_value']); ?></div>
                                            <div class="result-range">Normal: <?php echo htmlspecialchars($test['normal_range']); ?></div>
                                            <button class="view-result" onclick="viewResult(<?php echo $test['test_id']; ?>)">
                                                View Details
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <div class="lab-test-result">
                                            <span style="color: var(--gray-text);">Pending Results</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-flask"></i>
                                <p>No lab tests from this visit.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Medical Notes Section -->
                    <div class="record-section">
                        <h3 class="section-title">
                            <i class="fas fa-edit"></i>
                            Doctor's Notes
                        </h3>
                        
                        <?php if ($medical_notes->num_rows > 0): ?>
                            <?php while($note = $medical_notes->fetch_assoc()): ?>
                                <div class="note-item">
                                    <div class="note-header">
                                        <span class="note-author">
                                            <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($appointment_details['doctor_name']); ?>
                                        </span>
                                        <span class="note-date">
                                            <i class="far fa-clock"></i>
                                            <?php echo date('F j, Y \a\t g:i A', strtotime($note['created_at'])); ?>
                                        </span>
                                    </div>
                                    <div class="note-content">
                                        <?php echo nl2br(htmlspecialchars($note['notes'])); ?>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-edit"></i>
                                <p>No additional notes for this visit.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                <?php else: ?>
                    <!-- No Selection State -->
                    <div class="no-selection">
                        <i class="fas fa-notes-medical"></i>
                        <h3>Select a Visit</h3>
                        <p>Choose a visit from your timeline to view detailed medical records.</p>
                        <?php if ($all_appointments->num_rows == 0): ?>
                            <a href="appointments.php?action=new" class="btn-primary" style="display: inline-block; margin-top: 20px;">
                                <i class="fas fa-calendar-plus"></i> Book Your First Appointment
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        // View lab test result
        function viewResult(testId) {
            // You can implement a modal to show detailed lab results
            window.location.href = 'view-lab-result.php?test_id=' + testId;
        }
        
        // Print record
        function printRecord() {
            window.print();
        }
        
        // Search/filter timeline items (if needed)
        document.addEventListener('DOMContentLoaded', function() {
            // Add any JavaScript functionality here
        });
    </script>
</body>
</html>