<?php
// admin/doctors.php
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$page_title = 'Manage Doctors';

// Get departments for dropdown
$departments = $conn->query("SELECT * FROM departments ORDER BY name");

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $response = ['success' => false, 'message' => '', 'data' => null];
    
    // Add Doctor
    if (isset($_POST['action']) && $_POST['action'] == 'add') {
        $name = $conn->real_escape_string($_POST['name']);
        $email = $conn->real_escape_string($_POST['email']);
        $phone = $conn->real_escape_string($_POST['phone']);
        $department_id = intval($_POST['department_id']);
        $specialization = $conn->real_escape_string($_POST['specialization']);
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $consultation_duration = intval($_POST['consultation_duration']);
        $max_daily_patients = intval($_POST['max_daily_patients']);
        $password = $_POST['password'] ?? 'doctor123';
        
        // Check if email already exists
        $check = $conn->query("SELECT user_id FROM users WHERE email = '$email' OR phone = '$phone'");
        if ($check->num_rows > 0) {
            $response['message'] = 'Email or phone already exists';
        } else {
            $conn->begin_transaction();
            try {
                // Insert into users table
                $conn->query("INSERT INTO users (name, phone, email, password, role) 
                             VALUES ('$name', '$phone', '$email', '$password', 'doctor')");
                $user_id = $conn->insert_id;
                
                // Insert into doctors table
                $conn->query("INSERT INTO doctors (user_id, department_id, specialization, start_time, end_time, consultation_duration, max_daily_patients) 
                             VALUES ($user_id, $department_id, '$specialization', '$start_time', '$end_time', $consultation_duration, $max_daily_patients)");
                
                $conn->commit();
                $response['success'] = true;
                $response['message'] = 'Doctor added successfully';
                
                // Get the new doctor data for display
                $new_doctor = $conn->query("
                    SELECT d.*, u.name, u.email, u.phone, dept.name as department_name
                    FROM doctors d
                    JOIN users u ON d.user_id = u.user_id
                    JOIN departments dept ON d.department_id = dept.department_id
                    WHERE d.doctor_id = {$conn->insert_id}
                ")->fetch_assoc();
                $response['data'] = $new_doctor;
                
            } catch (Exception $e) {
                $conn->rollback();
                $response['message'] = 'Error: ' . $e->getMessage();
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Update Doctor
    if (isset($_POST['action']) && $_POST['action'] == 'update') {
        $doctor_id = intval($_POST['doctor_id']);
        $name = $conn->real_escape_string($_POST['name']);
        $email = $conn->real_escape_string($_POST['email']);
        $phone = $conn->real_escape_string($_POST['phone']);
        $department_id = intval($_POST['department_id']);
        $specialization = $conn->real_escape_string($_POST['specialization']);
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $consultation_duration = intval($_POST['consultation_duration']);
        $max_daily_patients = intval($_POST['max_daily_patients']);
        
        // Get user_id from doctor
        $doctor = $conn->query("SELECT user_id FROM doctors WHERE doctor_id = $doctor_id")->fetch_assoc();
        $user_id = $doctor['user_id'];
        
        // Check if email/phone exists for other users
        $check = $conn->query("SELECT user_id FROM users WHERE (email = '$email' OR phone = '$phone') AND user_id != $user_id");
        if ($check->num_rows > 0) {
            $response['message'] = 'Email or phone already exists for another user';
        } else {
            $conn->begin_transaction();
            try {
                // Update users table
                $conn->query("UPDATE users SET name = '$name', phone = '$phone', email = '$email' WHERE user_id = $user_id");
                
                // Update doctors table
                $conn->query("UPDATE doctors SET 
                             department_id = $department_id,
                             specialization = '$specialization',
                             start_time = '$start_time',
                             end_time = '$end_time',
                             consultation_duration = $consultation_duration,
                             max_daily_patients = $max_daily_patients
                             WHERE doctor_id = $doctor_id");
                
                $conn->commit();
                $response['success'] = true;
                $response['message'] = 'Doctor updated successfully';
                
                // Get updated doctor data
                $updated_doctor = $conn->query("
                    SELECT d.*, u.name, u.email, u.phone, dept.name as department_name
                    FROM doctors d
                    JOIN users u ON d.user_id = u.user_id
                    JOIN departments dept ON d.department_id = dept.department_id
                    WHERE d.doctor_id = $doctor_id
                ")->fetch_assoc();
                $response['data'] = $updated_doctor;
                
            } catch (Exception $e) {
                $conn->rollback();
                $response['message'] = 'Error: ' . $e->getMessage();
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Delete Doctor
    if (isset($_POST['action']) && $_POST['action'] == 'delete') {
        $doctor_id = intval($_POST['doctor_id']);
        
        // Check if doctor has appointments
        $check = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE doctor_id = $doctor_id");
        $appointments = $check->fetch_assoc()['total'];
        
        if ($appointments > 0) {
            $response['message'] = 'Cannot delete doctor with existing appointments';
        } else {
            $doctor = $conn->query("SELECT user_id FROM doctors WHERE doctor_id = $doctor_id")->fetch_assoc();
            $user_id = $doctor['user_id'];
            
            $conn->begin_transaction();
            try {
                $conn->query("DELETE FROM doctors WHERE doctor_id = $doctor_id");
                $conn->query("DELETE FROM users WHERE user_id = $user_id");
                $conn->commit();
                $response['success'] = true;
                $response['message'] = 'Doctor deleted successfully';
            } catch (Exception $e) {
                $conn->rollback();
                $response['message'] = 'Error: ' . $e->getMessage();
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Get Doctor Details
    if (isset($_POST['action']) && $_POST['action'] == 'get') {
        $doctor_id = intval($_POST['doctor_id']);
        $doctor = $conn->query("
            SELECT d.*, u.name, u.email, u.phone
            FROM doctors d
            JOIN users u ON d.user_id = u.user_id
            WHERE d.doctor_id = $doctor_id
        ")->fetch_assoc();
        
        if ($doctor) {
            $response['success'] = true;
            $response['data'] = $doctor;
        } else {
            $response['message'] = 'Doctor not found';
        }
        echo json_encode($response);
        exit;
    }
    
    // Toggle Status (if you have a status field)
    if (isset($_POST['action']) && $_POST['action'] == 'toggle_status') {
        $doctor_id = intval($_POST['doctor_id']);
        // Implement if you have status field
        $response['success'] = true;
        $response['message'] = 'Status toggled';
        echo json_encode($response);
        exit;
    }
}

// Get all doctors with their details
$doctors = $conn->query("
    SELECT d.*, u.name, u.email, u.phone, dept.name as department_name,
           (SELECT COUNT(*) FROM appointments WHERE doctor_id = d.doctor_id AND DATE(appointment_time) = CURDATE()) as today_appointments,
           (SELECT COUNT(*) FROM appointments WHERE doctor_id = d.doctor_id AND status = 'Pending') as pending_appointments
    FROM doctors d
    JOIN users u ON d.user_id = u.user_id
    JOIN departments dept ON d.department_id = dept.department_id
    ORDER BY d.doctor_id DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #0f172a;
            color: #e2e8f0;
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles (same as index.php) */
        .sidebar {
            width: 280px;
            background: #1a1f2e;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            border-right: 1px solid #2d3748;
            padding: 28px 20px;
            display: flex;
            flex-direction: column;
            transition: all 0.2s ease;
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
            background: #2CA6A4;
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
            color: #fff;
        }

        .logo-text span {
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .sidebar-nav {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            border-radius: 12px;
            color: #94a3b8;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
        }

        .nav-item i {
            width: 22px;
            font-size: 1.2rem;
            color: #2CA6A4;
        }

        .nav-item:hover {
            background: #2d3748;
            color: #fff;
        }

        .nav-item.active {
            background: #2CA6A4;
            color: white;
        }

        .nav-item.active i {
            color: white;
        }

        .sidebar-footer {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid #2d3748;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
            padding: 10px;
            background: #2d3748;
            border-radius: 12px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: #2CA6A4;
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
            color: #fff;
            font-size: 0.9rem;
            margin-bottom: 2px;
        }

        .user-role {
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            background: #991b1b;
            border-radius: 12px;
            color: white;
            text-decoration: none;
            transition: all 0.2s;
            font-weight: 500;
        }

        .logout-btn:hover {
            background: #b91c1c;
            transform: translateY(-2px);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
            transition: all 0.2s;
        }

        /* Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: #1a1f2e;
            padding: 20px 25px;
            border-radius: 16px;
            border: 1px solid #2d3748;
        }

        .header-left h1 {
            font-size: 24px;
            font-weight: 700;
            color: #fff;
            margin-bottom: 5px;
        }

        .header-left p {
            color: #94a3b8;
            font-size: 0.9rem;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .search-box {
            display: flex;
            align-items: center;
            background: #2d3748;
            border-radius: 40px;
            padding: 10px 20px;
            gap: 12px;
            border: 1px solid #374151;
            width: 300px;
        }

        .search-box i {
            color: #94a3b8;
        }

        .search-box input {
            border: none;
            outline: none;
            background: transparent;
            width: 100%;
            color: #fff;
        }

        .search-box input::placeholder {
            color: #6b7280;
        }

        .btn-primary {
            background: #2CA6A4;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-primary:hover {
            background: #238b89;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #2d3748;
            color: #94a3b8;
            border: 1px solid #374151;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-secondary:hover {
            background: #374151;
            color: #fff;
        }

        .btn-danger {
            background: #991b1b;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-danger:hover {
            background: #b91c1c;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 16px;
            padding: 20px;
        }

        .stat-card h3 {
            color: #94a3b8;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: #fff;
        }

        /* Doctors Table */
        .table-container {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 15px 10px;
            color: #94a3b8;
            font-weight: 500;
            font-size: 0.9rem;
            border-bottom: 1px solid #2d3748;
        }

        td {
            padding: 15px 10px;
            color: #e2e8f0;
            border-bottom: 1px solid #2d3748;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover td {
            background: #2d3748;
        }

        .doctor-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .doctor-avatar {
            width: 40px;
            height: 40px;
            background: #2CA6A4;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }

        .doctor-details h4 {
            color: #fff;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .doctor-details p {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .badge {
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .badge-success {
            background: #065f46;
            color: #34d399;
        }

        .badge-warning {
            background: #854d0e;
            color: #fbbf24;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-icon {
            background: #2d3748;
            border: none;
            color: #94a3b8;
            width: 35px;
            height: 35px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-icon:hover {
            background: #2CA6A4;
            color: white;
        }

        .btn-icon.delete:hover {
            background: #991b1b;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 24px;
            padding: 30px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .modal-header h2 {
            color: #fff;
            font-size: 1.5rem;
        }

        .close-modal {
            background: none;
            border: none;
            color: #94a3b8;
            font-size: 1.8rem;
            cursor: pointer;
            transition: color 0.2s;
        }

        .close-modal:hover {
            color: #fff;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #94a3b8;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            background: #2d3748;
            border: 1px solid #374151;
            border-radius: 10px;
            color: #fff;
            font-family: inherit;
            transition: all 0.2s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2CA6A4;
            box-shadow: 0 0 0 3px rgba(44,166,164,0.2);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #2d3748;
        }

        /* Alert/Toast */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #1a1f2e;
            border-left: 4px solid #2CA6A4;
            border-radius: 8px;
            padding: 15px 20px;
            color: #fff;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            z-index: 2000;
            transform: translateX(400px);
            transition: transform 0.3s ease;
        }

        .toast.show {
            transform: translateX(0);
        }

        .toast.success {
            border-left-color: #10b981;
        }

        .toast.error {
            border-left-color: #ef4444;
        }

        /* Loading Spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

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
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .page-header {
                flex-direction: column;
                gap: 15px;
            }
            
            .header-right {
                width: 100%;
                flex-direction: column;
            }
            
            .search-box {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    
    <!-- Include Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="header-left">
                <h1><i class="fas fa-user-md" style="color: #2CA6A4; margin-right: 10px;"></i>Manage Doctors</h1>
                <p>Add, edit, and manage doctor information</p>
            </div>
            <div class="header-right">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search doctors..." onkeyup="filterDoctors()">
                </div>
                <button class="btn-primary" onclick="openAddModal()">
                    <i class="fas fa-plus"></i> Add New Doctor
                </button>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <?php
            $total_doctors = $conn->query("SELECT COUNT(*) as total FROM doctors")->fetch_assoc()['total'];
            $active_today = $conn->query("SELECT COUNT(DISTINCT doctor_id) as total FROM appointments WHERE DATE(appointment_time) = CURDATE()")->fetch_assoc()['total'];
            $total_appointments = $conn->query("SELECT COUNT(*) as total FROM appointments")->fetch_assoc()['total'];
            $avg_per_doctor = $total_doctors > 0 ? round($total_appointments / $total_doctors, 1) : 0;
            ?>
            
            <div class="stat-card">
                <h3>Total Doctors</h3>
                <div class="stat-number"><?php echo $total_doctors; ?></div>
            </div>
            
            <div class="stat-card">
                <h3>Active Today</h3>
                <div class="stat-number"><?php echo $active_today; ?></div>
            </div>
            
            <div class="stat-card">
                <h3>Total Appointments</h3>
                <div class="stat-number"><?php echo $total_appointments; ?></div>
            </div>
            
            <div class="stat-card">
                <h3>Avg Appointments/Doctor</h3>
                <div class="stat-number"><?php echo $avg_per_doctor; ?></div>
            </div>
        </div>

        <!-- Doctors Table -->
        <div class="table-container">
            <table id="doctorsTable">
                <thead>
                    <tr>
                        <th>Doctor</th>
                        <th>Contact</th>
                        <th>Department</th>
                        <th>Specialization</th>
                        <th>Working Hours</th>
                        <th>Duration</th>
                        <th>Today</th>
                        <th>Pending</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($doctor = $doctors->fetch_assoc()): ?>
                    <tr id="doctor-<?php echo $doctor['doctor_id']; ?>">
                        <td>
                            <div class="doctor-info">
                                <div class="doctor-avatar">
                                    <?php echo strtoupper(substr($doctor['name'], 0, 1)); ?>
                                </div>
                                <div class="doctor-details">
                                    <h4>Dr. <?php echo htmlspecialchars($doctor['name']); ?></h4>
                                    <p>ID: DOC-<?php echo str_pad($doctor['doctor_id'], 4, '0', STR_PAD_LEFT); ?></p>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><i class="fas fa-envelope" style="color: #94a3b8; width: 20px;"></i> <?php echo htmlspecialchars($doctor['email']); ?></div>
                            <div><i class="fas fa-phone" style="color: #94a3b8; width: 20px;"></i> <?php echo htmlspecialchars($doctor['phone']); ?></div>
                        </td>
                        <td><?php echo htmlspecialchars($doctor['department_name']); ?></td>
                        <td><?php echo htmlspecialchars($doctor['specialization']); ?></td>
                        <td>
                            <span class="badge badge-success"><?php echo date('h:i A', strtotime($doctor['start_time'])); ?></span>
                            <span style="color: #94a3b8;"> - </span>
                            <span class="badge badge-warning"><?php echo date('h:i A', strtotime($doctor['end_time'])); ?></span>
                        </td>
                        <td><?php echo $doctor['consultation_duration']; ?> min</td>
                        <td>
                            <span class="badge <?php echo $doctor['today_appointments'] > 0 ? 'badge-success' : 'badge-warning'; ?>">
                                <?php echo $doctor['today_appointments']; ?> / <?php echo $doctor['max_daily_patients']; ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge badge-warning"><?php echo $doctor['pending_appointments']; ?></span>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <button class="btn-icon" onclick="viewDoctor(<?php echo $doctor['doctor_id']; ?>)" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button class="btn-icon" onclick="editDoctor(<?php echo $doctor['doctor_id']; ?>)" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn-icon delete" onclick="deleteDoctor(<?php echo $doctor['doctor_id']; ?>)" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>

    <!-- Add/Edit Doctor Modal -->
    <div id="doctorModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Add New Doctor</h2>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            
            <form id="doctorForm" onsubmit="saveDoctor(event)">
                <input type="hidden" id="doctor_id" name="doctor_id">
                <input type="hidden" id="action" name="action" value="add">
                
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Full Name</label>
                    <input type="text" id="name" name="name" required placeholder="Dr. John Doe">
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email</label>
                        <input type="email" id="email" name="email" required placeholder="doctor@hospital.com">
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-phone"></i> Phone</label>
                        <input type="tel" id="phone" name="phone" required placeholder="+250 788 123 456">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-building"></i> Department</label>
                        <select id="department_id" name="department_id" required>
                            <option value="">Select Department</option>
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
                    
                    <div class="form-group">
                        <label><i class="fas fa-stethoscope"></i> Specialization</label>
                        <input type="text" id="specialization" name="specialization" required placeholder="e.g., Cardiologist">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-clock"></i> Start Time</label>
                        <input type="time" id="start_time" name="start_time" required>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-clock"></i> End Time</label>
                        <input type="time" id="end_time" name="end_time" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-hourglass-half"></i> Consultation Duration (minutes)</label>
                        <input type="number" id="consultation_duration" name="consultation_duration" min="5" max="60" value="15" required>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-users"></i> Max Patients/Day</label>
                        <input type="number" id="max_daily_patients" name="max_daily_patients" min="1" max="100" value="30" required>
                    </div>
                </div>
                
                <div class="form-group" id="passwordField">
                    <label><i class="fas fa-lock"></i> Password</label>
                    <input type="text" id="password" name="password" value="doctor123" placeholder="Default: doctor123">
                    <small style="color: #94a3b8;">Default password: doctor123</small>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn-primary" id="saveBtn">
                        <i class="fas fa-save"></i> Save Doctor
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Doctor Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Doctor Details</h2>
                <button class="close-modal" onclick="closeViewModal()">&times;</button>
            </div>
            
            <div id="viewContent" style="padding: 20px 0;">
                <!-- Content will be loaded via AJAX -->
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn-secondary" onclick="closeViewModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button type="button" class="btn-primary" onclick="editFromView()">
                    <i class="fas fa-edit"></i> Edit
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast">
        <span id="toastMessage"></span>
    </div>

    <script>
        // Current doctor ID for editing
        let currentDoctorId = null;

        // Filter doctors by search input
        function filterDoctors() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toUpperCase();
            const table = document.getElementById('doctorsTable');
            const rows = table.getElementsByTagName('tr');
            
            for (let i = 1; i < rows.length; i++) {
                const cells = rows[i].getElementsByTagName('td');
                let found = false;
                
                for (let j = 0; j < cells.length - 1; j++) { // Exclude actions column
                    const cell = cells[j];
                    if (cell) {
                        const textValue = cell.textContent || cell.innerText;
                        if (textValue.toUpperCase().indexOf(filter) > -1) {
                            found = true;
                            break;
                        }
                    }
                }
                
                rows[i].style.display = found ? '' : 'none';
            }
        }

        // Open Add Modal
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Add New Doctor';
            document.getElementById('action').value = 'add';
            document.getElementById('doctorForm').reset();
            document.getElementById('doctor_id').value = '';
            document.getElementById('passwordField').style.display = 'block';
            document.getElementById('doctorModal').classList.add('active');
        }

        // Edit Doctor
        function editDoctor(id) {
            currentDoctorId = id;
            
            // Show loading
            showToast('Loading doctor details...', 'info');
            
            // Fetch doctor details
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get&doctor_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const doctor = data.data;
                    
                    document.getElementById('modalTitle').textContent = 'Edit Doctor';
                    document.getElementById('action').value = 'update';
                    document.getElementById('doctor_id').value = doctor.doctor_id;
                    document.getElementById('name').value = doctor.name;
                    document.getElementById('email').value = doctor.email;
                    document.getElementById('phone').value = doctor.phone;
                    document.getElementById('department_id').value = doctor.department_id;
                    document.getElementById('specialization').value = doctor.specialization;
                    document.getElementById('start_time').value = doctor.start_time;
                    document.getElementById('end_time').value = doctor.end_time;
                    document.getElementById('consultation_duration').value = doctor.consultation_duration;
                    document.getElementById('max_daily_patients').value = doctor.max_daily_patients;
                    
                    // Hide password field for edit
                    document.getElementById('passwordField').style.display = 'none';
                    
                    document.getElementById('doctorModal').classList.add('active');
                } else {
                    showToast(data.message || 'Error loading doctor details', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // View Doctor
        function viewDoctor(id) {
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get&doctor_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const d = data.data;
                    const viewContent = document.getElementById('viewContent');
                    
                    viewContent.innerHTML = `
                        <div style="text-align: center; margin-bottom: 20px;">
                            <div style="width: 80px; height: 80px; background: #2CA6A4; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto; font-size: 2rem; color: white; font-weight: 600;">
                                ${d.name.charAt(0)}
                            </div>
                            <h3 style="color: #fff; margin-top: 10px;">Dr. ${d.name}</h3>
                            <p style="color: #94a3b8;">ID: DOC-${String(d.doctor_id).padStart(4, '0')}</p>
                        </div>
                        
                        <div style="display: grid; gap: 15px;">
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Email:</span>
                                <span style="color: #fff;">${d.email}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Phone:</span>
                                <span style="color: #fff;">${d.phone}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Department:</span>
                                <span style="color: #fff;">${d.department_name || 'N/A'}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Specialization:</span>
                                <span style="color: #fff;">${d.specialization}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Working Hours:</span>
                                <span style="color: #fff;">${d.start_time} - ${d.end_time}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Consultation Duration:</span>
                                <span style="color: #fff;">${d.consultation_duration} minutes</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px; background: #2d3748; border-radius: 8px;">
                                <span style="color: #94a3b8;">Max Patients/Day:</span>
                                <span style="color: #fff;">${d.max_daily_patients}</span>
                            </div>
                        </div>
                    `;
                    
                    document.getElementById('viewModal').classList.add('active');
                    currentDoctorId = id;
                } else {
                    showToast(data.message || 'Error loading doctor details', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Edit from view modal
        function editFromView() {
            closeViewModal();
            if (currentDoctorId) {
                editDoctor(currentDoctorId);
            }
        }

        // Save Doctor (Add/Update)
        function saveDoctor(event) {
            event.preventDefault();
            
            const formData = new FormData(document.getElementById('doctorForm'));
            const action = document.getElementById('action').value;
            
            // Disable save button and show loading
            const saveBtn = document.getElementById('saveBtn');
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<span class="spinner"></span> Saving...';
            saveBtn.disabled = true;
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeModal();
                    
                    // Reload the page to show updated data
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast(data.message || 'Error saving doctor', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            })
            .finally(() => {
                saveBtn.innerHTML = originalText;
                saveBtn.disabled = false;
            });
        }

        // Delete Doctor
        function deleteDoctor(id) {
            if (confirm('Are you sure you want to delete this doctor? This action cannot be undone.')) {
                // Show loading on delete button
                const row = document.getElementById(`doctor-${id}`);
                const actionCell = row.querySelector('.action-buttons');
                const originalHTML = actionCell.innerHTML;
                actionCell.innerHTML = '<span class="spinner"></span>';
                
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=delete&doctor_id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast(data.message, 'success');
                        
                        // Remove row with animation
                        row.style.transition = 'all 0.3s';
                        row.style.opacity = '0';
                        row.style.transform = 'translateX(20px)';
                        
                        setTimeout(() => {
                            row.remove();
                        }, 300);
                    } else {
                        showToast(data.message || 'Error deleting doctor', 'error');
                        actionCell.innerHTML = originalHTML;
                    }
                })
                .catch(error => {
                    showToast('Error: ' + error, 'error');
                    actionCell.innerHTML = originalHTML;
                });
            }
        }

        // Close Modals
        function closeModal() {
            document.getElementById('doctorModal').classList.remove('active');
            document.getElementById('doctorForm').reset();
        }

        function closeViewModal() {
            document.getElementById('viewModal').classList.remove('active');
        }

        // Show Toast Notification
        function showToast(message, type = 'info') {
            const toast = document.getElementById('toast');
            const toastMessage = document.getElementById('toastMessage');
            
            toast.className = 'toast ' + type;
            toastMessage.textContent = message;
            toast.classList.add('show');
            
            setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('doctorModal');
            const viewModal = document.getElementById('viewModal');
            
            if (event.target === modal) {
                closeModal();
            }
            if (event.target === viewModal) {
                closeViewModal();
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeViewModal();
            }
        });
    </script>
</body>
</html>