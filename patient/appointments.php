<?php
// patient/appointments.php
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in and is a patient
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../index.php");
    exit();
}

$patient_id = $_SESSION['patient_id'];
$user_id = $_SESSION['user_id'];

// Handle different actions
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$message = '';
$error = '';

// ============================================
// HANDLE BOOK APPOINTMENT
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_appointment'])) {
    $doctor_id = intval($_POST['doctor_id']);
    $appointment_date = $_POST['appointment_date'];
    $appointment_time = $_POST['appointment_time'];
    $symptoms = trim($_POST['symptoms']);
    
    // Combine date and time
    $appointment_datetime = $appointment_date . ' ' . $appointment_time . ':00';
    
    // Check if slot is available
    $check_query = "SELECT COUNT(*) as total FROM appointments 
                    WHERE doctor_id = ? AND appointment_time = ? AND status != 'Cancelled'";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("is", $doctor_id, $appointment_datetime);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $check_row = $check_result->fetch_assoc();
    
    if ($check_row['total'] > 0) {
        $error = "This time slot is already booked. Please choose another time.";
    } else {
        // Insert appointment
        $insert_query = "INSERT INTO appointments (patient_id, doctor_id, appointment_time, symptoms, status) 
                        VALUES (?, ?, ?, ?, 'Pending')";
        $insert_stmt = $conn->prepare($insert_query);
        $insert_stmt->bind_param("iiss", $patient_id, $doctor_id, $appointment_datetime, $symptoms);
        
        if ($insert_stmt->execute()) {
            $appointment_id = $conn->insert_id;
            
            // Create queue entry
            // Get max queue number for this doctor on this date
            $queue_query = "SELECT COALESCE(MAX(queue_number), 0) + 1 as next_number FROM queues q
                           JOIN appointments a ON q.appointment_id = a.appointment_id
                           WHERE a.doctor_id = ? AND DATE(a.appointment_time) = ?";
            $queue_stmt = $conn->prepare($queue_query);
            $queue_stmt->bind_param("is", $doctor_id, $appointment_date);
            $queue_stmt->execute();
            $queue_result = $queue_stmt->get_result();
            $queue_row = $queue_result->fetch_assoc();
            $queue_number = $queue_row['next_number'];
            
            $queue_insert = "INSERT INTO queues (appointment_id, queue_number, status) VALUES (?, ?, 'Waiting')";
            $queue_stmt = $conn->prepare($queue_insert);
            $queue_stmt->bind_param("ii", $appointment_id, $queue_number);
            $queue_stmt->execute();
            
            $message = "Appointment booked successfully! Your queue number is " . str_pad($queue_number, 3, '0', STR_PAD_LEFT);
            $action = 'list';
        } else {
            $error = "Error booking appointment: " . $conn->error;
        }
    }
}

// ============================================
// HANDLE CANCEL APPOINTMENT
// ============================================
if (isset($_GET['cancel'])) {
    $appointment_id = intval($_GET['cancel']);
    
    // Update appointment status
    $cancel_query = "UPDATE appointments SET status = 'Cancelled' WHERE appointment_id = ? AND patient_id = ?";
    $cancel_stmt = $conn->prepare($cancel_query);
    $cancel_stmt->bind_param("ii", $appointment_id, $patient_id);
    
    if ($cancel_stmt->execute()) {
        // Update queue status
        $queue_update = "UPDATE queues SET status = 'Skipped' WHERE appointment_id = ?";
        $queue_stmt = $conn->prepare($queue_update);
        $queue_stmt->bind_param("i", $appointment_id);
        $queue_stmt->execute();
        
        $message = "Appointment cancelled successfully.";
    } else {
        $error = "Error cancelling appointment.";
    }
}

// ============================================
// HANDLE RESCHEDULE - GET APPOINTMENT DATA
// ============================================
$reschedule_data = null;
if (isset($_GET['reschedule'])) {
    $appointment_id = intval($_GET['reschedule']);
    $resched_query = "SELECT a.*, d.doctor_id, d.department_id, u.name as doctor_name,
                             dept.name as department_name
                      FROM appointments a
                      JOIN doctors d ON a.doctor_id = d.doctor_id
                      JOIN users u ON d.user_id = u.user_id
                      JOIN departments dept ON d.department_id = dept.department_id
                      WHERE a.appointment_id = ? AND a.patient_id = ?";
    $resched_stmt = $conn->prepare($resched_query);
    $resched_stmt->bind_param("ii", $appointment_id, $patient_id);
    $resched_stmt->execute();
    $reschedule_data = $resched_stmt->get_result()->fetch_assoc();
    
    if ($reschedule_data) {
        $action = 'reschedule';
    }
}

// ============================================
// HANDLE RESCHEDULE SUBMIT
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reschedule_appointment'])) {
    $appointment_id = intval($_POST['appointment_id']);
    $doctor_id = intval($_POST['doctor_id']);
    $appointment_date = $_POST['appointment_date'];
    $appointment_time = $_POST['appointment_time'];
    $symptoms = trim($_POST['symptoms']);
    
    $appointment_datetime = $appointment_date . ' ' . $appointment_time . ':00';
    
    // Check availability
    $check_query = "SELECT COUNT(*) as total FROM appointments 
                    WHERE doctor_id = ? AND appointment_time = ? 
                    AND appointment_id != ? AND status != 'Cancelled'";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("isi", $doctor_id, $appointment_datetime, $appointment_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $check_row = $check_result->fetch_assoc();
    
    if ($check_row['total'] > 0) {
        $error = "This time slot is already booked. Please choose another time.";
    } else {
        // Update appointment
        $update_query = "UPDATE appointments 
                        SET doctor_id = ?, appointment_time = ?, symptoms = ?, status = 'Pending'
                        WHERE appointment_id = ? AND patient_id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("issii", $doctor_id, $appointment_datetime, $symptoms, $appointment_id, $patient_id);
        
        if ($update_stmt->execute()) {
            // Update queue
            $queue_update = "UPDATE queues SET status = 'Waiting' WHERE appointment_id = ?";
            $queue_stmt = $conn->prepare($queue_update);
            $queue_stmt->bind_param("i", $appointment_id);
            $queue_stmt->execute();
            
            $message = "Appointment rescheduled successfully!";
            $action = 'list';
        } else {
            $error = "Error rescheduling appointment.";
        }
    }
}

// ============================================
// GET ALL APPOINTMENTS
// ============================================
$appointments = [];

// Upcoming appointments
$upcoming_query = "SELECT a.*, d.name as department_name, u.name as doctor_name,
                          DATE_FORMAT(a.appointment_time, '%M %d, %Y') as app_date,
                          DATE_FORMAT(a.appointment_time, '%h:%i %p') as app_time,
                          TIMESTAMPDIFF(DAY, NOW(), a.appointment_time) as days_until
                   FROM appointments a
                   JOIN doctors doc ON a.doctor_id = doc.doctor_id
                   JOIN users u ON doc.user_id = u.user_id
                   JOIN departments d ON doc.department_id = d.department_id
                   WHERE a.patient_id = ? AND a.status IN ('Pending', 'Confirmed') 
                         AND a.appointment_time > NOW()
                   ORDER BY a.appointment_time ASC";
$upcoming_stmt = $conn->prepare($upcoming_query);
$upcoming_stmt->bind_param("i", $patient_id);
$upcoming_stmt->execute();
$upcoming_appointments = $upcoming_stmt->get_result();

// Past appointments
$past_query = "SELECT a.*, d.name as department_name, u.name as doctor_name,
                      DATE_FORMAT(a.appointment_time, '%M %d, %Y') as app_date,
                      DATE_FORMAT(a.appointment_time, '%h:%i %p') as app_time,
                      q.queue_number
               FROM appointments a
               JOIN doctors doc ON a.doctor_id = doc.doctor_id
               JOIN users u ON doc.user_id = u.user_id
               JOIN departments d ON doc.department_id = d.department_id
               LEFT JOIN queues q ON a.appointment_id = q.appointment_id
               WHERE a.patient_id = ? AND (a.appointment_time <= NOW() OR a.status = 'Completed')
               ORDER BY a.appointment_time DESC
               LIMIT 10";
$past_stmt = $conn->prepare($past_query);
$past_stmt->bind_param("i", $patient_id);
$past_stmt->execute();
$past_appointments = $past_stmt->get_result();

// ============================================
// GET DOCTORS FOR DROPDOWN
// ============================================
$doctors_query = "SELECT d.doctor_id, u.name as doctor_name, dept.name as department_name,
                         dept.department_id, d.start_time, d.end_time
                  FROM doctors d
                  JOIN users u ON d.user_id = u.user_id
                  JOIN departments dept ON d.department_id = dept.department_id
                  WHERE d.is_available = 1 OR d.is_available IS NULL
                  ORDER BY dept.name, u.name";
$doctors = $conn->query($doctors_query);

// ============================================
// GET DEPARTMENTS FOR FILTER
// ============================================
$departments = $conn->query("SELECT * FROM departments ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointments · Hôpital de la Renaissance</title>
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
            --danger-red: #FEE2E2;
            --danger-text: #991B1B;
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

        /* Sidebar Styles (copied from dashboard) */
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

        .sidebar-footer {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid var(--border-light);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
            padding: 10px;
            background: rgba(255,255,255,0.5);
            border-radius: 12px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary-teal);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
        }

        .user-details {
            flex: 1;
        }

        .user-name {
            font-weight: 600;
            color: var(--dark-text);
            font-size: 0.9rem;
            margin-bottom: 2px;
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--gray-text);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            background: #FEE2E2;
            border-radius: 12px;
            color: #DC2626;
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }

        .logout-btn:hover {
            background: #FECACA;
            transform: translateY(-2px);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
            transition: var(--transition);
        }

        /* Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .page-header h1 {
            font-size: 28px;
            font-weight: 700;
            color: var(--dark-text);
        }

        .page-header p {
            color: var(--gray-text);
            margin-top: 5px;
        }

        .btn-primary {
            background: var(--primary-teal);
            color: white;
            border: none;
            border-radius: 40px;
            padding: 12px 28px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 8px 16px rgba(44,166,164,0.15);
            text-decoration: none;
        }

        .btn-primary:hover {
            background: var(--dark-teal);
            transform: scale(1.02);
        }

        .btn-secondary {
            background: transparent;
            color: var(--gray-text);
            border: 1px solid var(--border-light);
            border-radius: 40px;
            padding: 10px 24px;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-secondary:hover {
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        .btn-danger {
            background: var(--danger-red);
            color: var(--danger-text);
            border: none;
            border-radius: 40px;
            padding: 8px 16px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-danger:hover {
            background: #FECACA;
        }

        /* Alerts */
        .alert {
            padding: 16px 24px;
            border-radius: 16px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
        }

        .alert-success {
            background: var(--success-green);
            color: var(--success-text);
            border: 1px solid #6EE7B7;
        }

        .alert-error {
            background: var(--danger-red);
            color: var(--danger-text);
            border: 1px solid #FCA5A5;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Appointments Grid */
        .appointments-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 30px;
        }

        .section-card {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-header h2 {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .section-header h2 i {
            color: var(--primary-teal);
            margin-right: 10px;
        }

        .badge {
            padding: 4px 12px;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-pending {
            background: var(--warning-yellow);
            color: var(--warning-text);
        }

        .badge-confirmed {
            background: var(--success-green);
            color: var(--success-text);
        }

        .badge-completed {
            background: #E0E7FF;
            color: #3730A3;
        }

        .badge-cancelled {
            background: #FEE2E2;
            color: #991B1B;
        }

        .appointment-card {
            border: 1px solid var(--border-light);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 15px;
            transition: var(--transition);
            background: white;
        }

        .appointment-card:hover {
            box-shadow: var(--shadow-md);
            border-color: var(--primary-teal);
        }

        .appointment-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }

        .appointment-date {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .date-icon {
            width: 45px;
            height: 45px;
            background: var(--light-teal);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-teal);
            font-size: 1.3rem;
        }

        .date-info h3 {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .date-info p {
            color: var(--gray-text);
            font-size: 0.9rem;
        }

        .appointment-body {
            padding-left: 55px;
            margin-bottom: 15px;
        }

        .doctor-info {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }

        .doctor-info i {
            color: var(--primary-teal);
            width: 20px;
        }

        .doctor-info span {
            font-weight: 500;
        }

        .symptoms {
            background: #F8FAFC;
            padding: 12px;
            border-radius: 12px;
            font-size: 0.95rem;
            color: var(--gray-text);
            margin-top: 10px;
        }

        .queue-number {
            background: var(--light-teal);
            padding: 5px 15px;
            border-radius: 30px;
            display: inline-block;
            font-weight: 600;
            color: var(--primary-teal);
            margin-top: 10px;
        }

        .appointment-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 15px;
            border-top: 1px solid var(--border-light);
        }

        /* Booking Form */
        .booking-form {
            background: var(--card-white);
            border-radius: 24px;
            padding: 30px;
            box-shadow: var(--shadow-md);
            max-width: 800px;
            margin: 0 auto;
        }

        .form-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 25px;
            color: var(--dark-text);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--gray-text);
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px 18px;
            border: 1px solid var(--border-light);
            border-radius: 16px;
            font-size: 1rem;
            transition: var(--transition);
            background: #F9FAFC;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(44,166,164,0.15);
            background: white;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .time-slots {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-top: 10px;
        }

        .time-slot {
            padding: 12px;
            border: 1px solid var(--border-light);
            border-radius: 12px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            background: white;
        }

        .time-slot:hover {
            border-color: var(--primary-teal);
            background: var(--light-teal);
        }

        .time-slot.selected {
            background: var(--primary-teal);
            color: white;
            border-color: var(--primary-teal);
        }

        .form-actions {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--gray-text);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--light-teal);
            margin-bottom: 20px;
        }

        .empty-state h3 {
            font-size: 1.3rem;
            margin-bottom: 10px;
            color: var(--dark-text);
        }

        .empty-state p {
            margin-bottom: 25px;
        }

        /* Filter Bar */
        .filter-bar {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .filter-select {
            padding: 10px 20px;
            border: 1px solid var(--border-light);
            border-radius: 40px;
            background: white;
            color: var(--dark-text);
            font-size: 0.95rem;
            cursor: pointer;
            min-width: 200px;
        }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
                padding: 20px 10px;
            }
            
            .logo-text, .nav-item span, .user-details, .logout-btn span {
                display: none;
            }
            
            .main-content {
                margin-left: 80px;
            }
            
            .appointments-grid {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .time-slots {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 20px 15px;
            }
            
            .page-header {
                flex-direction: column;
                gap: 15px;
                align-items: start;
            }
            
            .appointment-header {
                flex-direction: column;
                gap: 10px;
            }
            
            .appointment-body {
                padding-left: 0;
            }
        }

        .hidden {
            display: none !important;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo-area">
                <div class="logo-icon">
                    <i class="fas fa-hospital"></i>
                </div>
                <div class="logo-text">
                    <h2>Hôpital de la Renaissance</h2>
                    <span>Patient Portal</span>
                </div>
            </div>
        </div>
        
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-home"></i>
                <span>Dashboard</span>
            </a>
            <a href="appointments.php" class="nav-item active">
                <i class="fas fa-calendar-check"></i>
                <span>Appointments</span>
            </a>
            <a href="queue-status.php" class="nav-item">
                <i class="fas fa-clock"></i>
                <span>Queue Status</span>
            </a>
            <a href="medical-records.php" class="nav-item">
                <i class="fas fa-file-medical"></i>
                <span>Medical Records</span>
            </a>
            <a href="profile.php" class="nav-item">
                <i class="fas fa-user-circle"></i>
                <span>My Profile</span>
            </a>
        </nav>
        
        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar">
                    <?php 
                    $initial = substr($_SESSION['name'], 0, 1);
                    echo strtoupper($initial);
                    ?>
                </div>
                <div class="user-details">
                    <p class="user-name"><?php echo htmlspecialchars($_SESSION['name']); ?></p>
                    <p class="user-role">Patient</p>
                </div>
            </div>
            
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1>My Appointments</h1>
                <p>Manage and book your appointments</p>
            </div>
            <?php if ($action == 'list'): ?>
                <a href="?action=book" class="btn-primary">
                    <i class="fas fa-plus-circle"></i> Book New Appointment
                </a>
            <?php else: ?>
                <a href="appointments.php" class="btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Appointments
                </a>
            <?php endif; ?>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- BOOK APPOINTMENT FORM -->
        <?php if ($action == 'book'): ?>
            <div class="booking-form">
                <h2 class="form-title">Book New Appointment</h2>
                
                <form method="POST" action="" id="bookingForm">
                    <input type="hidden" name="book_appointment" value="1">
                    
                    <div class="form-group">
                        <label>Select Department</label>
                        <select id="departmentSelect" required>
                            <option value="">Choose a department</option>
                            <?php while($dept = $departments->fetch_assoc()): ?>
                                <option value="<?php echo $dept['department_id']; ?>">
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endwhile; ?>
                            <?php $departments->data_seek(0); // Reset pointer ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Select Doctor</label>
                        <select name="doctor_id" id="doctorSelect" required>
                            <option value="">First select a department</option>
                            <?php while($doctor = $doctors->fetch_assoc()): ?>
                                <option value="<?php echo $doctor['doctor_id']; ?>" 
                                        data-department="<?php echo $doctor['department_id']; ?>">
                                    Dr. <?php echo htmlspecialchars($doctor['doctor_name']); ?> 
                                    (<?php echo htmlspecialchars($doctor['department_name']); ?>)
                                </option>
                            <?php endwhile; ?>
                            <?php $doctors->data_seek(0); // Reset pointer ?>
                        </select>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Appointment Date</label>
                            <input type="date" name="appointment_date" id="appointmentDate" 
                                   min="<?php echo date('Y-m-d'); ?>" 
                                   max="<?php echo date('Y-m-d', strtotime('+3 months')); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Appointment Time</label>
                            <select name="appointment_time" id="appointmentTime" required>
                                <option value="">Select time</option>
                                <option value="09:00">09:00 AM</option>
                                <option value="09:30">09:30 AM</option>
                                <option value="10:00">10:00 AM</option>
                                <option value="10:30">10:30 AM</option>
                                <option value="11:00">11:00 AM</option>
                                <option value="11:30">11:30 AM</option>
                                <option value="14:00">02:00 PM</option>
                                <option value="14:30">02:30 PM</option>
                                <option value="15:00">03:00 PM</option>
                                <option value="15:30">03:30 PM</option>
                                <option value="16:00">04:00 PM</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Symptoms / Reason for Visit</label>
                        <textarea name="symptoms" rows="4" placeholder="Please describe your symptoms or reason for visit" required></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-calendar-check"></i> Book Appointment
                        </button>
                        <a href="appointments.php" class="btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>

            <script>
                // Filter doctors by department
                document.getElementById('departmentSelect').addEventListener('change', function() {
                    const deptId = this.value;
                    const doctorSelect = document.getElementById('doctorSelect');
                    const options = doctorSelect.querySelectorAll('option');
                    
                    options.forEach(opt => {
                        if (opt.value === '') return;
                        if (opt.dataset.department == deptId) {
                            opt.style.display = 'block';
                        } else {
                            opt.style.display = 'none';
                        }
                    });
                    
                    doctorSelect.value = '';
                });
            </script>

        <!-- RESCHEDULE APPOINTMENT FORM -->
        <?php elseif ($action == 'reschedule' && $reschedule_data): ?>
            <div class="booking-form">
                <h2 class="form-title">Reschedule Appointment</h2>
                
                <form method="POST" action="">
                    <input type="hidden" name="reschedule_appointment" value="1">
                    <input type="hidden" name="appointment_id" value="<?php echo $reschedule_data['appointment_id']; ?>">
                    
                    <div class="form-group">
                        <label>Doctor</label>
                        <select name="doctor_id" required>
                            <?php 
                            $doctors->data_seek(0);
                            while($doctor = $doctors->fetch_assoc()): 
                            ?>
                                <option value="<?php echo $doctor['doctor_id']; ?>" 
                                    <?php echo ($doctor['doctor_id'] == $reschedule_data['doctor_id']) ? 'selected' : ''; ?>>
                                    Dr. <?php echo htmlspecialchars($doctor['doctor_name']); ?> 
                                    (<?php echo htmlspecialchars($doctor['department_name']); ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>New Date</label>
                            <input type="date" name="appointment_date" 
                                   value="<?php echo date('Y-m-d', strtotime($reschedule_data['appointment_time'])); ?>"
                                   min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>New Time</label>
                            <select name="appointment_time" required>
                                <option value="09:00" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '09:00') ? 'selected' : ''; ?>>09:00 AM</option>
                                <option value="09:30" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '09:30') ? 'selected' : ''; ?>>09:30 AM</option>
                                <option value="10:00" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '10:00') ? 'selected' : ''; ?>>10:00 AM</option>
                                <option value="10:30" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '10:30') ? 'selected' : ''; ?>>10:30 AM</option>
                                <option value="11:00" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '11:00') ? 'selected' : ''; ?>>11:00 AM</option>
                                <option value="11:30" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '11:30') ? 'selected' : ''; ?>>11:30 AM</option>
                                <option value="14:00" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '14:00') ? 'selected' : ''; ?>>02:00 PM</option>
                                <option value="14:30" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '14:30') ? 'selected' : ''; ?>>02:30 PM</option>
                                <option value="15:00" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '15:00') ? 'selected' : ''; ?>>03:00 PM</option>
                                <option value="15:30" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '15:30') ? 'selected' : ''; ?>>03:30 PM</option>
                                <option value="16:00" <?php echo (date('H:i', strtotime($reschedule_data['appointment_time'])) == '16:00') ? 'selected' : ''; ?>>04:00 PM</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Symptoms / Reason</label>
                        <textarea name="symptoms" rows="4" required><?php echo htmlspecialchars($reschedule_data['symptoms']); ?></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-calendar-check"></i> Update Appointment
                        </button>
                        <a href="appointments.php" class="btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>

        <!-- APPOINTMENTS LIST VIEW -->
        <?php else: ?>
            
            <!-- Filter Bar -->
            <div class="filter-bar">
                <select class="filter-select" id="statusFilter">
                    <option value="all">All Appointments</option>
                    <option value="upcoming">Upcoming</option>
                    <option value="pending">Pending</option>
                    <option value="confirmed">Confirmed</option>
                    <option value="past">Past</option>
                </select>
                
                <select class="filter-select" id="departmentFilter">
                    <option value="all">All Departments</option>
                    <?php 
                    $departments->data_seek(0);
                    while($dept = $departments->fetch_assoc()): 
                    ?>
                        <option value="<?php echo $dept['department_id']; ?>">
                            <?php echo htmlspecialchars($dept['name']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <!-- Appointments Grid -->
            <div class="appointments-grid">
                <!-- Upcoming Appointments -->
                <div class="section-card">
                    <div class="section-header">
                        <h2><i class="fas fa-calendar-alt"></i> Upcoming Appointments</h2>
                        <span class="badge badge-confirmed"><?php echo $upcoming_appointments->num_rows; ?></span>
                    </div>
                    
                    <div id="upcomingAppointments">
                        <?php if ($upcoming_appointments->num_rows > 0): ?>
                            <?php while($app = $upcoming_appointments->fetch_assoc()): ?>
                                <div class="appointment-card" data-status="<?php echo strtolower($app['status']); ?>" 
                                     data-department="<?php echo $app['department_name']; ?>">
                                    <div class="appointment-header">
                                        <div class="appointment-date">
                                            <div class="date-icon">
                                                <i class="fas fa-calendar-day"></i>
                                            </div>
                                            <div class="date-info">
                                                <h3><?php echo $app['app_date']; ?></h3>
                                                <p><?php echo $app['app_time']; ?></p>
                                            </div>
                                        </div>
                                        <span class="badge badge-<?php echo strtolower($app['status']); ?>">
                                            <?php echo $app['status']; ?>
                                        </span>
                                    </div>
                                    
                                    <div class="appointment-body">
                                        <div class="doctor-info">
                                            <i class="fas fa-user-md"></i>
                                            <span>Dr. <?php echo htmlspecialchars($app['doctor_name']); ?></span>
                                        </div>
                                        <div class="doctor-info">
                                            <i class="fas fa-stethoscope"></i>
                                            <span><?php echo htmlspecialchars($app['department_name']); ?></span>
                                        </div>
                                        
                                        <?php if (!empty($app['symptoms'])): ?>
                                            <div class="symptoms">
                                                <i class="fas fa-notes-medical" style="margin-right: 8px;"></i>
                                                <?php echo htmlspecialchars(substr($app['symptoms'], 0, 100)) . '...'; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($app['days_until'] <= 2): ?>
                                            <div style="margin-top: 10px; color: #92400E; background: #FEF3C7; padding: 5px 12px; border-radius: 20px; display: inline-block; font-size: 0.85rem;">
                                                <i class="fas fa-exclamation-triangle"></i> Coming soon
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="appointment-footer">
                                        <a href="?reschedule=<?php echo $app['appointment_id']; ?>" 
                                           class="btn-secondary" style="padding: 8px 16px;">
                                            <i class="fas fa-calendar-alt"></i> Reschedule
                                        </a>
                                        <a href="?cancel=<?php echo $app['appointment_id']; ?>" 
                                           class="btn-danger"
                                           onclick="return confirm('Are you sure you want to cancel this appointment?');">
                                            <i class="fas fa-times"></i> Cancel
                                        </a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-calendar-times"></i>
                                <h3>No Upcoming Appointments</h3>
                                <p>You don't have any upcoming appointments scheduled.</p>
                                <a href="?action=book" class="btn-primary" style="display: inline-block;">
                                    <i class="fas fa-plus-circle"></i> Book Now
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Past Appointments -->
                <div class="section-card">
                    <div class="section-header">
                        <h2><i class="fas fa-history"></i> Past Appointments</h2>
                        <span class="badge badge-completed"><?php echo $past_appointments->num_rows; ?></span>
                    </div>
                    
                    <div id="pastAppointments">
                        <?php if ($past_appointments->num_rows > 0): ?>
                            <?php while($app = $past_appointments->fetch_assoc()): ?>
                                <div class="appointment-card" data-status="<?php echo strtolower($app['status']); ?>"
                                     data-department="<?php echo $app['department_name']; ?>">
                                    <div class="appointment-header">
                                        <div class="appointment-date">
                                            <div class="date-icon" style="background: #E0E7FF; color: #3730A3;">
                                                <i class="fas fa-check-circle"></i>
                                            </div>
                                            <div class="date-info">
                                                <h3><?php echo $app['app_date']; ?></h3>
                                                <p><?php echo $app['app_time']; ?></p>
                                            </div>
                                        </div>
                                        <span class="badge badge-completed">
                                            <?php echo $app['status']; ?>
                                        </span>
                                    </div>
                                    
                                    <div class="appointment-body">
                                        <div class="doctor-info">
                                            <i class="fas fa-user-md"></i>
                                            <span>Dr. <?php echo htmlspecialchars($app['doctor_name']); ?></span>
                                        </div>
                                        <div class="doctor-info">
                                            <i class="fas fa-stethoscope"></i>
                                            <span><?php echo htmlspecialchars($app['department_name']); ?></span>
                                        </div>
                                        
                                        <?php if (!empty($app['queue_number'])): ?>
                                            <div class="queue-number">
                                                <i class="fas fa-ticket-alt"></i> Queue #: <?php echo $app['queue_number']; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="appointment-footer">
                                        <a href="medical-records.php?appointment=<?php echo $app['appointment_id']; ?>" 
                                           class="btn-secondary" style="padding: 8px 16px;">
                                            <i class="fas fa-file-medical"></i> View Details
                                        </a>
                                        <a href="?action=book&doctor=<?php echo $app['doctor_id']; ?>" 
                                           class="btn-primary" style="padding: 8px 16px; background: var(--light-teal); color: var(--primary-teal);">
                                            <i class="fas fa-redo-alt"></i> Book Again
                                        </a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-calendar-check"></i>
                                <h3>No Past Appointments</h3>
                                <p>Your appointment history will appear here.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Quick Stats -->
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 25px;">
                <div style="background: white; border-radius: 20px; padding: 20px; border: 1px solid var(--border-light);">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <div style="width: 50px; height: 50px; background: var(--light-teal); border-radius: 16px; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-clock" style="color: var(--primary-teal); font-size: 1.5rem;"></i>
                        </div>
                        <div>
                            <p style="color: var(--gray-text); font-size: 0.9rem;">Total Appointments</p>
                            <h3 style="font-size: 1.8rem;"><?php echo $upcoming_appointments->num_rows + $past_appointments->num_rows; ?></h3>
                        </div>
                    </div>
                </div>
                
                <div style="background: white; border-radius: 20px; padding: 20px; border: 1px solid var(--border-light);">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <div style="width: 50px; height: 50px; background: #D1FAE5; border-radius: 16px; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-check-circle" style="color: #065F46; font-size: 1.5rem;"></i>
                        </div>
                        <div>
                            <p style="color: var(--gray-text); font-size: 0.9rem;">Completed</p>
                            <h3 style="font-size: 1.8rem;"><?php echo $past_appointments->num_rows; ?></h3>
                        </div>
                    </div>
                </div>
                
                <div style="background: white; border-radius: 20px; padding: 20px; border: 1px solid var(--border-light);">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <div style="width: 50px; height: 50px; background: #FEF3C7; border-radius: 16px; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-hourglass-half" style="color: #92400E; font-size: 1.5rem;"></i>
                        </div>
                        <div>
                            <p style="color: var(--gray-text); font-size: 0.9rem;">Upcoming</p>
                            <h3 style="font-size: 1.8rem;"><?php echo $upcoming_appointments->num_rows; ?></h3>
                        </div>
                    </div>
                </div>
            </div>

        <?php endif; ?>
    </main>

    <script>
        // Filter functionality
        document.getElementById('statusFilter')?.addEventListener('change', function() {
            const status = this.value;
            filterAppointments(status, document.getElementById('departmentFilter').value);
        });

        document.getElementById('departmentFilter')?.addEventListener('change', function() {
            const dept = this.value;
            filterAppointments(document.getElementById('statusFilter').value, dept);
        });

        function filterAppointments(status, department) {
            const upcomingCards = document.querySelectorAll('#upcomingAppointments .appointment-card');
            const pastCards = document.querySelectorAll('#pastAppointments .appointment-card');
            
            // Combine all cards
            const allCards = [...upcomingCards, ...pastCards];
            
            allCards.forEach(card => {
                let show = true;
                
                // Filter by status
                if (status !== 'all') {
                    const cardStatus = card.dataset.status;
                    if (status === 'upcoming' && card.closest('#pastAppointments')) show = false;
                    if (status === 'past' && card.closest('#upcomingAppointments')) show = false;
                    if (status === 'pending' && cardStatus !== 'pending') show = false;
                    if (status === 'confirmed' && cardStatus !== 'confirmed') show = false;
                }
                
                // Filter by department
                if (department !== 'all') {
                    const cardDept = card.dataset.department;
                    if (!cardDept.includes(department)) show = false;
                }
                
                card.style.display = show ? 'block' : 'none';
            });
        }

        // Time slot selection
        const timeSlots = document.querySelectorAll('.time-slot');
        timeSlots.forEach(slot => {
            slot.addEventListener('click', function() {
                timeSlots.forEach(s => s.classList.remove('selected'));
                this.classList.add('selected');
                document.getElementById('appointmentTime').value = this.dataset.time;
            });
        });

        // Prevent double booking
        document.getElementById('bookingForm')?.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-pulse"></i> Booking...';
            submitBtn.disabled = true;
        });
    </script>
</body>
</html>