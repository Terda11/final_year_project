<?php
// admin/departments.php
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

$page_title = 'Manage Departments';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $response = ['success' => false, 'message' => '', 'data' => null];
    
    // Add Department
    if (isset($_POST['action']) && $_POST['action'] == 'add') {
        $name = $conn->real_escape_string($_POST['name']);
        $description = $conn->real_escape_string($_POST['description']);
        $average_service_time = intval($_POST['average_service_time']);
        
        // Check if department name already exists
        $check = $conn->query("SELECT department_id FROM departments WHERE name = '$name'");
        if ($check->num_rows > 0) {
            $response['message'] = 'Department name already exists';
        } else {
            $insert = "INSERT INTO departments (name, description, average_service_time) 
                       VALUES ('$name', '$description', $average_service_time)";
            
            if ($conn->query($insert)) {
                $department_id = $conn->insert_id;
                
                // Get the new department data
                $new_dept = $conn->query("
                    SELECT d.*, 
                           COUNT(doc.doctor_id) as doctor_count
                    FROM departments d
                    LEFT JOIN doctors doc ON d.department_id = doc.department_id
                    WHERE d.department_id = $department_id
                    GROUP BY d.department_id
                ")->fetch_assoc();
                
                $response['success'] = true;
                $response['message'] = 'Department added successfully';
                $response['data'] = $new_dept;
            } else {
                $response['message'] = 'Error adding department: ' . $conn->error;
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Update Department
    if (isset($_POST['action']) && $_POST['action'] == 'update') {
        $department_id = intval($_POST['department_id']);
        $name = $conn->real_escape_string($_POST['name']);
        $description = $conn->real_escape_string($_POST['description']);
        $average_service_time = intval($_POST['average_service_time']);
        
        // Check if name exists for other departments
        $check = $conn->query("SELECT department_id FROM departments WHERE name = '$name' AND department_id != $department_id");
        if ($check->num_rows > 0) {
            $response['message'] = 'Department name already exists';
        } else {
            $update = "UPDATE departments SET 
                       name = '$name',
                       description = '$description',
                       average_service_time = $average_service_time
                       WHERE department_id = $department_id";
            
            if ($conn->query($update)) {
                $response['success'] = true;
                $response['message'] = 'Department updated successfully';
            } else {
                $response['message'] = 'Error updating department: ' . $conn->error;
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Delete Department
    if (isset($_POST['action']) && $_POST['action'] == 'delete') {
        $department_id = intval($_POST['department_id']);
        
        // Check if department has doctors
        $check = $conn->query("SELECT COUNT(*) as total FROM doctors WHERE department_id = $department_id");
        $doctor_count = $check->fetch_assoc()['total'];
        
        if ($doctor_count > 0) {
            $response['message'] = 'Cannot delete department with assigned doctors';
        } else {
            $delete = "DELETE FROM departments WHERE department_id = $department_id";
            
            if ($conn->query($delete)) {
                $response['success'] = true;
                $response['message'] = 'Department deleted successfully';
            } else {
                $response['message'] = 'Error deleting department: ' . $conn->error;
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Get Department Details
    if (isset($_POST['action']) && $_POST['action'] == 'get') {
        $department_id = intval($_POST['department_id']);
        
        $dept = $conn->query("
            SELECT d.*, 
                   COUNT(doc.doctor_id) as doctor_count
            FROM departments d
            LEFT JOIN doctors doc ON d.department_id = doc.department_id
            WHERE d.department_id = $department_id
            GROUP BY d.department_id
        ")->fetch_assoc();
        
        if ($dept) {
            $response['success'] = true;
            $response['data'] = $dept;
        } else {
            $response['message'] = 'Department not found';
        }
        echo json_encode($response);
        exit;
    }
    
    // Get Doctors in Department
    if (isset($_POST['action']) && $_POST['action'] == 'get_doctors') {
        $department_id = intval($_POST['department_id']);
        
        $doctors = $conn->query("
            SELECT d.doctor_id, u.name, d.specialization, d.start_time, d.end_time,
                   (SELECT COUNT(*) FROM appointments WHERE doctor_id = d.doctor_id AND DATE(appointment_time) = CURDATE()) as today_appointments
            FROM doctors d
            JOIN users u ON d.user_id = u.user_id
            WHERE d.department_id = $department_id
            ORDER BY u.name
        ");
        
        $doctor_list = [];
        while ($doc = $doctors->fetch_assoc()) {
            $doctor_list[] = $doc;
        }
        
        $response['success'] = true;
        $response['data'] = $doctor_list;
        echo json_encode($response);
        exit;
    }
    
    // Add Doctor to Department
    if (isset($_POST['action']) && $_POST['action'] == 'add_doctor') {
        $department_id = intval($_POST['department_id']);
        $doctor_id = intval($_POST['doctor_id']);
        
        $update = "UPDATE doctors SET department_id = $department_id WHERE doctor_id = $doctor_id";
        
        if ($conn->query($update)) {
            $response['success'] = true;
            $response['message'] = 'Doctor assigned to department successfully';
        } else {
            $response['message'] = 'Error assigning doctor: ' . $conn->error;
        }
        echo json_encode($response);
        exit;
    }
    
    // Remove Doctor from Department
    if (isset($_POST['action']) && $_POST['action'] == 'remove_doctor') {
        $doctor_id = intval($_POST['doctor_id']);
        
        $update = "UPDATE doctors SET department_id = NULL WHERE doctor_id = $doctor_id";
        
        if ($conn->query($update)) {
            $response['success'] = true;
            $response['message'] = 'Doctor removed from department successfully';
        } else {
            $response['message'] = 'Error removing doctor: ' . $conn->error;
        }
        echo json_encode($response);
        exit;
    }
    
    // Get Available Doctors (not assigned to any department)
    if (isset($_POST['action']) && $_POST['action'] == 'get_available_doctors') {
        $doctors = $conn->query("
            SELECT d.doctor_id, u.name, d.specialization
            FROM doctors d
            JOIN users u ON d.user_id = u.user_id
            WHERE d.department_id IS NULL OR d.department_id = 0
            ORDER BY u.name
        ");
        
        $doctor_list = [];
        while ($doc = $doctors->fetch_assoc()) {
            $doctor_list[] = $doc;
        }
        
        $response['success'] = true;
        $response['data'] = $doctor_list;
        echo json_encode($response);
        exit;
    }
}

// Get all departments with statistics
$departments = $conn->query("
    SELECT d.*, 
           COUNT(doc.doctor_id) as doctor_count,
           (SELECT COUNT(*) FROM appointments a 
            JOIN doctors doc2 ON a.doctor_id = doc2.doctor_id 
            WHERE doc2.department_id = d.department_id 
            AND DATE(a.appointment_time) = CURDATE()) as today_appointments,
           (SELECT COUNT(*) FROM queues q
            JOIN appointments a ON q.appointment_id = a.appointment_id
            JOIN doctors doc3 ON a.doctor_id = doc3.doctor_id
            WHERE doc3.department_id = d.department_id 
            AND q.status = 'Waiting') as waiting_patients
    FROM departments d
    LEFT JOIN doctors doc ON d.department_id = doc.department_id
    GROUP BY d.department_id
    ORDER BY d.name
");

// Get all doctors for assignment
$all_doctors = $conn->query("
    SELECT d.doctor_id, u.name, d.specialization, 
           dept.name as current_department,
           d.department_id
    FROM doctors d
    JOIN users u ON d.user_id = u.user_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    ORDER BY u.name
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

        /* Sidebar Styles */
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

        /* Page Header */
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
            text-decoration: none;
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

        .btn-success {
            background: #065f46;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-success:hover {
            background: #047857;
        }

        .btn-danger {
            background: #991b1b;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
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
            transition: all 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            border-color: #2CA6A4;
        }

        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .stat-header h3 {
            color: #94a3b8;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .stat-icon {
            width: 45px;
            height: 45px;
            background: #2d3748;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stat-icon i {
            color: #2CA6A4;
            font-size: 1.3rem;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: #fff;
            margin-bottom: 5px;
        }

        .stat-desc {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        /* Departments Grid */
        .departments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .department-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
            transition: all 0.2s;
            position: relative;
            overflow: hidden;
        }

        .department-card:hover {
            transform: translateY(-4px);
            border-color: #2CA6A4;
            box-shadow: 0 10px 30px rgba(44,166,164,0.1);
        }

        .department-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .department-title h3 {
            color: #fff;
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .department-title p {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .department-actions {
            display: flex;
            gap: 8px;
        }

        .department-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin: 20px 0;
            padding: 15px 0;
            border-top: 1px solid #2d3748;
            border-bottom: 1px solid #2d3748;
        }

        .department-stat {
            text-align: center;
        }

        .department-stat .value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2CA6A4;
        }

        .department-stat .label {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-top: 5px;
        }

        .department-description {
            color: #e2e8f0;
            font-size: 0.9rem;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .service-time {
            display: inline-block;
            background: #2d3748;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            color: #2CA6A4;
            margin-bottom: 15px;
        }

        .service-time i {
            margin-right: 5px;
        }

        .doctors-list {
            margin-top: 15px;
        }

        .doctors-list h4 {
            color: #94a3b8;
            font-size: 0.9rem;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .doctor-tag {
            display: inline-block;
            background: #2d3748;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            margin: 0 5px 5px 0;
            color: #fff;
        }

        .doctor-tag i {
            color: #2CA6A4;
            margin-right: 5px;
            font-size: 0.7rem;
        }

        .empty-doctors {
            color: #94a3b8;
            font-size: 0.85rem;
            font-style: italic;
            padding: 10px;
            background: #2d3748;
            border-radius: 8px;
            text-align: center;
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

        .modal-content.large {
            max-width: 800px;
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

        /* Form Styles */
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

        /* Doctor Assignment */
        .doctor-list {
            max-height: 400px;
            overflow-y: auto;
            margin: 20px 0;
        }

        .doctor-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #2d3748;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.2s;
        }

        .doctor-item:hover {
            background: #374151;
        }

        .doctor-info h4 {
            color: #fff;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .doctor-info p {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .doctor-status {
            font-size: 0.8rem;
            padding: 3px 10px;
            border-radius: 20px;
            background: #1e3a8a;
            color: #60a5fa;
            margin-left: 10px;
        }

        .doctor-status.assigned {
            background: #065f46;
            color: #34d399;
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

        .badge-info {
            background: #1e3a8a;
            color: #60a5fa;
        }

        /* Toast Notification */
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

        /* No Data */
        .no-data {
            text-align: center;
            padding: 60px;
            color: #94a3b8;
            background: #1a1f2e;
            border-radius: 20px;
            border: 1px solid #2d3748;
        }

        .no-data i {
            font-size: 4rem;
            margin-bottom: 20px;
            color: #2CA6A4;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .departments-grid {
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
            
            .search-box {
                width: 200px;
            }
        }

        @media (max-width: 768px) {
            .departments-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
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
            
            .form-row {
                grid-template-columns: 1fr;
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
                <h1><i class="fas fa-building" style="color: #2CA6A4; margin-right: 10px;"></i>Manage Departments</h1>
                <p>Create and manage hospital departments, assign doctors</p>
            </div>
            <div class="header-right">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search departments..." onkeyup="filterDepartments()">
                </div>
                <button class="btn-primary" onclick="openAddModal()">
                    <i class="fas fa-plus"></i> Add Department
                </button>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <?php
            $total_depts = $conn->query("SELECT COUNT(*) as total FROM departments")->fetch_assoc()['total'];
            $total_doctors = $conn->query("SELECT COUNT(*) as total FROM doctors")->fetch_assoc()['total'];
            $avg_service = $conn->query("SELECT AVG(average_service_time) as avg FROM departments")->fetch_assoc()['avg'];
            $busiest_dept = $conn->query("
                SELECT d.name, COUNT(a.appointment_id) as total 
                FROM departments d
                JOIN doctors doc ON d.department_id = doc.department_id
                JOIN appointments a ON doc.doctor_id = a.doctor_id
                WHERE DATE(a.appointment_time) = CURDATE()
                GROUP BY d.department_id
                ORDER BY total DESC
                LIMIT 1
            ")->fetch_assoc();
            ?>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Total Departments</h3>
                    <div class="stat-icon">
                        <i class="fas fa-building"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $total_depts; ?></div>
                <div class="stat-desc">Active departments</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Total Doctors</h3>
                    <div class="stat-icon">
                        <i class="fas fa-user-md"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $total_doctors; ?></div>
                <div class="stat-desc">Across all departments</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Avg Service Time</h3>
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo round($avg_service); ?> min</div>
                <div class="stat-desc">Per consultation</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Busiest Today</h3>
                    <div class="stat-icon">
                        <i class="fas fa-fire"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $busiest_dept['name'] ?? 'N/A'; ?></div>
                <div class="stat-desc"><?php echo $busiest_dept['total'] ?? 0; ?> appointments</div>
            </div>
        </div>

        <!-- Departments Grid -->
        <?php if ($departments && $departments->num_rows > 0): ?>
            <div class="departments-grid" id="departmentsGrid">
                <?php while($dept = $departments->fetch_assoc()): ?>
                <div class="department-card" data-name="<?php echo strtolower($dept['name']); ?>">
                    <div class="department-header">
                        <div class="department-title">
                            <h3><i class="fas fa-building" style="color: #2CA6A4; margin-right: 8px;"></i><?php echo htmlspecialchars($dept['name']); ?></h3>
                            <p>ID: DEPT-<?php echo str_pad($dept['department_id'], 3, '0', STR_PAD_LEFT); ?></p>
                        </div>
                        <div class="department-actions">
                            <button class="btn-icon" onclick="manageDoctors(<?php echo $dept['department_id']; ?>)" title="Manage Doctors">
                                <i class="fas fa-user-md"></i>
                            </button>
                            <button class="btn-icon" onclick="editDepartment(<?php echo $dept['department_id']; ?>)" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn-icon delete" onclick="deleteDepartment(<?php echo $dept['department_id']; ?>)" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="service-time">
                        <i class="fas fa-hourglass-half"></i> Avg: <?php echo $dept['average_service_time']; ?> min
                    </div>
                    
                    <div class="department-description">
                        <?php echo htmlspecialchars($dept['description'] ?? 'No description available'); ?>
                    </div>
                    
                    <div class="department-stats">
                        <div class="department-stat">
                            <div class="value"><?php echo $dept['doctor_count']; ?></div>
                            <div class="label">Doctors</div>
                        </div>
                        <div class="department-stat">
                            <div class="value"><?php echo $dept['today_appointments'] ?? 0; ?></div>
                            <div class="label">Today</div>
                        </div>
                        <div class="department-stat">
                            <div class="value"><?php echo $dept['waiting_patients'] ?? 0; ?></div>
                            <div class="label">Waiting</div>
                        </div>
                    </div>
                    
                    <!-- Quick Doctor List -->
                    <?php
                    $dept_doctors = $conn->query("
                        SELECT u.name 
                        FROM doctors d
                        JOIN users u ON d.user_id = u.user_id
                        WHERE d.department_id = {$dept['department_id']}
                        LIMIT 5
                    ");
                    ?>
                    <div class="doctors-list">
                        <h4><i class="fas fa-user-md"></i> Doctors in this department</h4>
                        <?php if ($dept_doctors->num_rows > 0): ?>
                            <?php while($doc = $dept_doctors->fetch_assoc()): ?>
                                <span class="doctor-tag"><i class="fas fa-user-circle"></i> Dr. <?php echo htmlspecialchars($doc['name']); ?></span>
                            <?php endwhile; ?>
                            <?php if ($dept['doctor_count'] > 5): ?>
                                <span class="doctor-tag">+<?php echo $dept['doctor_count'] - 5; ?> more</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="empty-doctors">
                                <i class="fas fa-info-circle"></i> No doctors assigned
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="no-data">
                <i class="fas fa-building"></i>
                <h3>No Departments Found</h3>
                <p>Click the "Add Department" button to create your first department.</p>
            </div>
        <?php endif; ?>
    </main>

    <!-- Add/Edit Department Modal -->
    <div id="departmentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Add New Department</h2>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            
            <form id="departmentForm" onsubmit="saveDepartment(event)">
                <input type="hidden" id="department_id" name="department_id">
                <input type="hidden" id="action" name="action" value="add">
                
                <div class="form-group">
                    <label><i class="fas fa-building"></i> Department Name</label>
                    <input type="text" id="name" name="name" required placeholder="e.g., Cardiology">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-align-left"></i> Description</label>
                    <textarea id="description" name="description" rows="3" placeholder="Describe the department's services..."></textarea>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-clock"></i> Average Service Time (minutes)</label>
                    <input type="number" id="average_service_time" name="average_service_time" min="5" max="120" value="15" required>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn-primary" id="saveBtn">
                        <i class="fas fa-save"></i> Save Department
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Manage Doctors Modal -->
    <div id="doctorModal" class="modal">
        <div class="modal-content large">
            <div class="modal-header">
                <h2 id="doctorModalTitle">Manage Department Doctors</h2>
                <button class="close-modal" onclick="closeDoctorModal()">&times;</button>
            </div>
            
            <div id="doctorManagementContent">
                <!-- Content loaded via AJAX -->
                <div style="text-align: center; padding: 40px;">
                    <div class="spinner"></div>
                    <p style="color: #94a3b8; margin-top: 15px;">Loading doctor information...</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast">
        <span id="toastMessage"></span>
    </div>

    <script>
        let currentDepartmentId = null;

        // Filter departments by search
        function filterDepartments() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const cards = document.getElementsByClassName('department-card');
            
            for (let i = 0; i < cards.length; i++) {
                const name = cards[i].getAttribute('data-name');
                if (name.includes(filter)) {
                    cards[i].style.display = '';
                } else {
                    cards[i].style.display = 'none';
                }
            }
        }

        // Open Add Modal
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Add New Department';
            document.getElementById('action').value = 'add';
            document.getElementById('departmentForm').reset();
            document.getElementById('department_id').value = '';
            document.getElementById('departmentModal').classList.add('active');
        }

        // Edit Department
        function editDepartment(id) {
            currentDepartmentId = id;
            
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get&department_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const dept = data.data;
                    
                    document.getElementById('modalTitle').textContent = 'Edit Department';
                    document.getElementById('action').value = 'update';
                    document.getElementById('department_id').value = dept.department_id;
                    document.getElementById('name').value = dept.name;
                    document.getElementById('description').value = dept.description || '';
                    document.getElementById('average_service_time').value = dept.average_service_time;
                    
                    document.getElementById('departmentModal').classList.add('active');
                } else {
                    showToast(data.message || 'Error loading department', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Save Department
        function saveDepartment(event) {
            event.preventDefault();
            
            const formData = new FormData(document.getElementById('departmentForm'));
            
            // Disable save button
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
                    showToast(data.message || 'Error saving department', 'error');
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

        // Delete Department
        function deleteDepartment(id) {
            if (confirm('Are you sure you want to delete this department? This action cannot be undone.')) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=delete&department_id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast(data.message, 'success');
                        
                        // Reload the page
                        setTimeout(() => {
                            location.reload();
                        }, 1500);
                    } else {
                        showToast(data.message || 'Error deleting department', 'error');
                    }
                })
                .catch(error => {
                    showToast('Error: ' + error, 'error');
                });
            }
        }

        // Manage Doctors in Department
        function manageDoctors(departmentId) {
            currentDepartmentId = departmentId;
            
            // Get department name first
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get&department_id=' + departmentId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('doctorModalTitle').innerHTML = `Manage Doctors - ${data.data.name}`;
                }
            });
            
            const modal = document.getElementById('doctorModal');
            const content = document.getElementById('doctorManagementContent');
            
            modal.classList.add('active');
            
            // Load doctors in this department
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_doctors&department_id=' + departmentId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const doctors = data.data;
                    
                    let doctorsHtml = '';
                    if (doctors.length > 0) {
                        doctorsHtml = doctors.map(doc => `
                            <div class="doctor-item">
                                <div class="doctor-info">
                                    <h4>Dr. ${doc.name}</h4>
                                    <p>${doc.specialization || 'No specialization'}</p>
                                </div>
                                <div>
                                    <span class="badge badge-info">${doc.today_appointments} today</span>
                                    <button class="btn-icon" onclick="removeDoctor(${doc.doctor_id})" title="Remove from department">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                        `).join('');
                    } else {
                        doctorsHtml = '<p style="color: #94a3b8; text-align: center; padding: 20px;">No doctors assigned to this department</p>';
                    }
                    
                    // Load available doctors for adding
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=get_available_doctors'
                    })
                    .then(response => response.json())
                    .then(availData => {
                        let availableHtml = '';
                        if (availData.success && availData.data.length > 0) {
                            availableHtml = `
                                <h4 style="margin: 20px 0 10px; color: #94a3b8;">Available Doctors</h4>
                                ${availData.data.map(doc => `
                                    <div class="doctor-item">
                                        <div class="doctor-info">
                                            <h4>Dr. ${doc.name}</h4>
                                            <p>${doc.specialization || 'No specialization'}</p>
                                        </div>
                                        <button class="btn-success" onclick="addDoctor(${doc.doctor_id})">
                                            <i class="fas fa-plus"></i> Add
                                        </button>
                                    </div>
                                `).join('')}
                            `;
                        }
                        
                        content.innerHTML = `
                            <h3 style="color: #fff; margin-bottom: 15px;">Current Doctors</h3>
                            <div class="doctor-list">
                                ${doctorsHtml}
                            </div>
                            ${availableHtml}
                        `;
                    });
                }
            })
            .catch(error => {
                content.innerHTML = `<p style="color: #ef4444;">Error: ${error}</p>`;
            });
        }

        // Add Doctor to Department
        function addDoctor(doctorId) {
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=add_doctor&department_id=' + currentDepartmentId + '&doctor_id=' + doctorId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    // Refresh the doctor list
                    manageDoctors(currentDepartmentId);
                } else {
                    showToast(data.message || 'Error adding doctor', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Remove Doctor from Department
        function removeDoctor(doctorId) {
            if (confirm('Remove this doctor from the department?')) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=remove_doctor&doctor_id=' + doctorId
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast(data.message, 'success');
                        // Refresh the doctor list
                        manageDoctors(currentDepartmentId);
                    } else {
                        showToast(data.message || 'Error removing doctor', 'error');
                    }
                })
                .catch(error => {
                    showToast('Error: ' + error, 'error');
                });
            }
        }

        // Close Modals
        function closeModal() {
            document.getElementById('departmentModal').classList.remove('active');
        }

        function closeDoctorModal() {
            document.getElementById('doctorModal').classList.remove('active');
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
            const deptModal = document.getElementById('departmentModal');
            const docModal = document.getElementById('doctorModal');
            
            if (event.target === deptModal) {
                closeModal();
            }
            if (event.target === docModal) {
                closeDoctorModal();
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeDoctorModal();
            }
        });
    </script>
</body>
</html>