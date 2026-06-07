<?php
// admin/appointments.php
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

$page_title = 'Manage Appointments';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $response = ['success' => false, 'message' => '', 'data' => null];
    
    // Get appointment details
    if (isset($_POST['action']) && $_POST['action'] == 'get') {
        $appointment_id = intval($_POST['appointment_id']);
        
        $query = "
            SELECT a.*, 
                   p.patient_id, pu.name as patient_name, pu.email as patient_email, pu.phone as patient_phone,
                   d.doctor_id, du.name as doctor_name, du.email as doctor_email,
                   dept.department_id, dept.name as department_name,
                   q.queue_id, q.queue_number, q.status as queue_status
            FROM appointments a
            JOIN patients p ON a.patient_id = p.patient_id
            JOIN users pu ON p.user_id = pu.user_id
            JOIN doctors doc ON a.doctor_id = doc.doctor_id
            JOIN users du ON doc.user_id = du.user_id
            JOIN departments dept ON doc.department_id = dept.department_id
            LEFT JOIN queues q ON a.appointment_id = q.appointment_id
            WHERE a.appointment_id = $appointment_id
        ";
        
        $result = $conn->query($query);
        
        if ($result && $result->num_rows > 0) {
            $response['success'] = true;
            $response['data'] = $result->fetch_assoc();
        } else {
            $response['message'] = 'Appointment not found';
        }
        
        echo json_encode($response);
        exit;
    }
    
    // Update appointment
    if (isset($_POST['action']) && $_POST['action'] == 'update') {
        $appointment_id = intval($_POST['appointment_id']);
        $doctor_id = intval($_POST['doctor_id']);
        $appointment_time = $_POST['appointment_time'];
        $status = $conn->real_escape_string($_POST['status']);
        $symptoms = $conn->real_escape_string($_POST['symptoms']);
        
        $update = "UPDATE appointments SET 
                   doctor_id = $doctor_id,
                   appointment_time = '$appointment_time',
                   status = '$status',
                   symptoms = '$symptoms'
                   WHERE appointment_id = $appointment_id";
        
        if ($conn->query($update)) {
            $response['success'] = true;
            $response['message'] = 'Appointment updated successfully';
        } else {
            $response['message'] = 'Error updating appointment: ' . $conn->error;
        }
        
        echo json_encode($response);
        exit;
    }
    
    // Delete appointment
    if (isset($_POST['action']) && $_POST['action'] == 'delete') {
        $appointment_id = intval($_POST['appointment_id']);
        
        $conn->begin_transaction();
        try {
            // Delete from queues first (foreign key)
            $conn->query("DELETE FROM queues WHERE appointment_id = $appointment_id");
            
            // Delete appointment
            $conn->query("DELETE FROM appointments WHERE appointment_id = $appointment_id");
            
            $conn->commit();
            $response['success'] = true;
            $response['message'] = 'Appointment deleted successfully';
        } catch (Exception $e) {
            $conn->rollback();
            $response['message'] = 'Error deleting appointment: ' . $e->getMessage();
        }
        
        echo json_encode($response);
        exit;
    }
    
    // Update queue status
    if (isset($_POST['action']) && $_POST['action'] == 'update_queue') {
        $queue_id = intval($_POST['queue_id']);
        $status = $conn->real_escape_string($_POST['status']);
        
        $update = "UPDATE queues SET status = '$status' WHERE queue_id = $queue_id";
        
        if ($conn->query($update)) {
            // If status is completed, also update appointment status
            if ($status == 'Completed') {
                $queue = $conn->query("SELECT appointment_id FROM queues WHERE queue_id = $queue_id")->fetch_assoc();
                $conn->query("UPDATE appointments SET status = 'Completed' WHERE appointment_id = {$queue['appointment_id']}");
            }
            
            $response['success'] = true;
            $response['message'] = 'Queue status updated';
        } else {
            $response['message'] = 'Error updating queue: ' . $conn->error;
        }
        
        echo json_encode($response);
        exit;
    }
}

// Get filter parameters
$status = isset($_GET['status']) ? $conn->real_escape_string($_GET['status']) : '';
$doctor_id = isset($_GET['doctor_id']) ? intval($_GET['doctor_id']) : 0;
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// Build query with filters
$query = "
    SELECT a.*, 
           pu.name as patient_name, pu.phone as patient_phone,
           du.name as doctor_name, dept.name as department_name,
           q.queue_id, q.queue_number, q.status as queue_status
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users pu ON p.user_id = pu.user_id
    JOIN doctors doc ON a.doctor_id = doc.doctor_id
    JOIN users du ON doc.user_id = du.user_id
    JOIN departments dept ON doc.department_id = dept.department_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE 1=1
";

if (!empty($status)) {
    $query .= " AND a.status = '$status'";
}

if ($doctor_id > 0) {
    $query .= " AND a.doctor_id = $doctor_id";
}

if (!empty($date_from)) {
    $query .= " AND DATE(a.appointment_time) >= '$date_from'";
}

if (!empty($date_to)) {
    $query .= " AND DATE(a.appointment_time) <= '$date_to'";
}

if (!empty($search)) {
    $query .= " AND (pu.name LIKE '%$search%' OR pu.phone LIKE '%$search%' OR du.name LIKE '%$search%' OR a.appointment_id = '$search')";
}

$query .= " ORDER BY a.appointment_time DESC";

$appointments = $conn->query($query);

// Get doctors for filter dropdown
$doctors = $conn->query("
    SELECT d.doctor_id, u.name 
    FROM doctors d
    JOIN users u ON d.user_id = u.user_id
    ORDER BY u.name
");

// Get statistics
$stats = [];

// Total appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments");
$stats['total'] = $result->fetch_assoc()['total'];

// Today's appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE DATE(appointment_time) = CURDATE()");
$stats['today'] = $result->fetch_assoc()['total'];

// Pending appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE status = 'Pending'");
$stats['pending'] = $result->fetch_assoc()['total'];

// Completed today
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE status = 'Completed' AND DATE(appointment_time) = CURDATE()");
$stats['completed_today'] = $result->fetch_assoc()['total'];

// Upcoming appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE appointment_time > NOW() AND status != 'Cancelled'");
$stats['upcoming'] = $result->fetch_assoc()['total'];

// Status counts for chart
$status_counts = [];
$result = $conn->query("SELECT status, COUNT(*) as count FROM appointments GROUP BY status");
while ($row = $result->fetch_assoc()) {
    $status_counts[$row['status']] = $row['count'];
}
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

        .btn-warning {
            background: #854d0e;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-warning:hover {
            background: #a16207;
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

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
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

        /* Filter Section */
        .filter-section {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
        }

        .filter-title {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #fff;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 15px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .filter-group label {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .filter-group input,
        .filter-group select {
            padding: 10px;
            background: #2d3748;
            border: 1px solid #374151;
            border-radius: 8px;
            color: #fff;
            font-family: inherit;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #2CA6A4;
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        /* Appointments Table */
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

        .appointment-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .appointment-icon {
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

        .appointment-details h4 {
            color: #fff;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .appointment-details p {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .badge {
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
        }

        .badge-pending {
            background: #854d0e;
            color: #fbbf24;
        }

        .badge-confirmed {
            background: #065f46;
            color: #34d399;
        }

        .badge-completed {
            background: #1e3a8a;
            color: #60a5fa;
        }

        .badge-cancelled {
            background: #7f1d1d;
            color: #f87171;
        }

        .badge-waiting {
            background: #92400e;
            color: #fbbf24;
        }

        .badge-progress {
            background: #1e3a8a;
            color: #60a5fa;
        }

        .queue-number {
            background: #2CA6A4;
            color: white;
            padding: 3px 10px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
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

        .form-group input:disabled {
            opacity: 0.6;
            cursor: not-allowed;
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

        /* Detail View */
        .detail-view {
            display: grid;
            gap: 15px;
        }

        .detail-section {
            background: #2d3748;
            border-radius: 12px;
            padding: 20px;
        }

        .detail-section h3 {
            color: #2CA6A4;
            font-size: 1.1rem;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .detail-label {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .detail-value {
            color: #fff;
            font-weight: 500;
        }

        .queue-controls {
            display: flex;
            gap: 10px;
            margin-top: 15px;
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
            padding: 40px;
            color: #94a3b8;
        }

        .no-data i {
            font-size: 3rem;
            margin-bottom: 15px;
        }

        /* Status Timeline */
        .status-timeline {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 20px 0;
        }

        .status-step {
            flex: 1;
            text-align: center;
            position: relative;
        }

        .status-step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 15px;
            right: -50%;
            width: 100%;
            height: 2px;
            background: #2d3748;
            z-index: 0;
        }

        .status-dot {
            width: 30px;
            height: 30px;
            background: #2d3748;
            border: 2px solid #2CA6A4;
            border-radius: 50%;
            margin: 0 auto 10px;
            position: relative;
            z-index: 1;
        }

        .status-step.active .status-dot {
            background: #2CA6A4;
        }

        .status-step.completed .status-dot {
            background: #10b981;
            border-color: #10b981;
        }

        .status-label {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .status-step.active .status-label {
            color: #2CA6A4;
            font-weight: 600;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
            
            .filter-grid {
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
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-grid {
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
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .detail-grid {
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
                <h1><i class="fas fa-calendar-check" style="color: #2CA6A4; margin-right: 10px;"></i>Manage Appointments</h1>
                <p>View, edit, and manage all appointments</p>
            </div>
            <div class="header-right">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search appointments..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <button class="btn-primary" onclick="applyFilters()">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="appointments.php" class="btn-secondary">
                    <i class="fas fa-redo"></i> Reset
                </a>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Total</h3>
                    <div class="stat-icon">
                        <i class="fas fa-calendar"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['total']; ?></div>
                <div class="stat-desc">All appointments</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Today</h3>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['today']; ?></div>
                <div class="stat-desc"><?php echo $stats['completed_today']; ?> completed</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Pending</h3>
                    <div class="stat-icon">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['pending']; ?></div>
                <div class="stat-desc">Awaiting confirmation</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Upcoming</h3>
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['upcoming']; ?></div>
                <div class="stat-desc">Future appointments</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Status</h3>
                    <div class="stat-icon">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                </div>
                <div style="display: flex; gap: 5px; flex-wrap: wrap; margin-top: 10px;">
                    <?php foreach($status_counts as $status => $count): ?>
                        <span class="badge badge-<?php echo strtolower($status); ?>"><?php echo $status; ?>: <?php echo $count; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <div class="filter-title">
                <i class="fas fa-sliders-h" style="color: #2CA6A4;"></i>
                <span>Filter Appointments</span>
            </div>
            
            <form method="GET" action="" id="filterForm">
                <div class="filter-grid">
                    <div class="filter-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="">All Status</option>
                            <option value="Pending" <?php echo $status == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="Confirmed" <?php echo $status == 'Confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="Completed" <?php echo $status == 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Cancelled" <?php echo $status == 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>Doctor</label>
                        <select name="doctor_id">
                            <option value="">All Doctors</option>
                            <?php while($doc = $doctors->fetch_assoc()): ?>
                                <option value="<?php echo $doc['doctor_id']; ?>" <?php echo $doctor_id == $doc['doctor_id'] ? 'selected' : ''; ?>>
                                    Dr. <?php echo htmlspecialchars($doc['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>Date From</label>
                        <input type="date" name="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label>Date To</label>
                        <input type="date" name="date_to" value="<?php echo $date_to; ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn-primary" style="padding: 10px 20px;">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="appointments.php" class="btn-secondary" style="padding: 10px 20px;">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Appointments Table -->
        <div class="table-container">
            <table id="appointmentsTable">
                <thead>
                    <tr>
                        <th>Appointment ID</th>
                        <th>Patient</th>
                        <th>Doctor</th>
                        <th>Department</th>
                        <th>Date & Time</th>
                        <th>Queue</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($appointments && $appointments->num_rows > 0): ?>
                        <?php while($app = $appointments->fetch_assoc()): ?>
                        <tr id="appointment-<?php echo $app['appointment_id']; ?>">
                            <td>
                                <div class="appointment-details">
                                    <h4>#APT-<?php echo str_pad($app['appointment_id'], 4, '0', STR_PAD_LEFT); ?></h4>
                                    <p style="color: #94a3b8;">Created: <?php echo date('M d, Y', strtotime($app['created_at'])); ?></p>
                                </div>
                            </td>
                            <td>
                                <div class="appointment-info">
                                    <div class="appointment-icon">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div class="appointment-details">
                                        <h4><?php echo htmlspecialchars($app['patient_name']); ?></h4>
                                        <p><i class="fas fa-phone" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($app['patient_phone']); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="appointment-details">
                                    <h4>Dr. <?php echo htmlspecialchars($app['doctor_name']); ?></h4>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($app['department_name']); ?></td>
                            <td>
                                <div class="appointment-details">
                                    <h4><?php echo date('M d, Y', strtotime($app['appointment_time'])); ?></h4>
                                    <p style="color: #2CA6A4;"><?php echo date('h:i A', strtotime($app['appointment_time'])); ?></p>
                                </div>
                            </td>
                            <td>
                                <?php if ($app['queue_number']): ?>
                                    <span class="queue-number">#<?php echo str_pad($app['queue_number'], 2, '0', STR_PAD_LEFT); ?></span>
                                    <span class="badge badge-<?php echo strtolower(str_replace(' ', '-', $app['queue_status'] ?? 'waiting')); ?>" style="margin-left: 5px;">
                                        <?php echo $app['queue_status'] ?? 'Waiting'; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-warning">No queue</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo strtolower($app['status']); ?>">
                                    <?php echo $app['status']; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <button class="btn-icon" onclick="viewAppointment(<?php echo $app['appointment_id']; ?>)" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button class="btn-icon" onclick="editAppointment(<?php echo $app['appointment_id']; ?>)" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn-icon delete" onclick="deleteAppointment(<?php echo $app['appointment_id']; ?>)" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8">
                                <div class="no-data">
                                    <i class="fas fa-calendar-times"></i>
                                    <h3>No appointments found</h3>
                                    <p>Try adjusting your filters or create a new appointment</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <!-- View Appointment Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Appointment Details</h2>
                <button class="close-modal" onclick="closeViewModal()">&times;</button>
            </div>
            
            <div id="viewContent">
                <!-- Content will be loaded via AJAX -->
                <div style="text-align: center; padding: 40px;">
                    <div class="spinner"></div>
                    <p style="color: #94a3b8; margin-top: 15px;">Loading appointment details...</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Appointment Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Edit Appointment</h2>
                <button class="close-modal" onclick="closeEditModal()">&times;</button>
            </div>
            
            <form id="editForm" onsubmit="updateAppointment(event)">
                <input type="hidden" id="edit_appointment_id" name="appointment_id">
                <input type="hidden" name="action" value="update">
                
                <div class="form-group">
                    <label>Patient</label>
                    <input type="text" id="edit_patient_name" disabled>
                </div>
                
                <div class="form-group">
                    <label>Doctor</label>
                    <select id="edit_doctor_id" name="doctor_id" required>
                        <option value="">Select Doctor</option>
                        <?php 
                        $doctors->data_seek(0);
                        while($doc = $doctors->fetch_assoc()): 
                        ?>
                            <option value="<?php echo $doc['doctor_id']; ?>">Dr. <?php echo htmlspecialchars($doc['name']); ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Appointment Date & Time</label>
                    <input type="datetime-local" id="edit_appointment_time" name="appointment_time" required>
                </div>
                
                <div class="form-group">
                    <label>Status</label>
                    <select id="edit_status" name="status" required>
                        <option value="Pending">Pending</option>
                        <option value="Confirmed">Confirmed</option>
                        <option value="Completed">Completed</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Symptoms / Notes</label>
                    <textarea id="edit_symptoms" name="symptoms" rows="3"></textarea>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeEditModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn-primary" id="updateBtn">
                        <i class="fas fa-save"></i> Update Appointment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast">
        <span id="toastMessage"></span>
    </div>

    <script>
        let currentAppointmentId = null;

        // Apply filters
        function applyFilters() {
            const search = document.getElementById('searchInput').value;
            const url = new URL(window.location.href);
            
            if (search) {
                url.searchParams.set('search', search);
            } else {
                url.searchParams.delete('search');
            }
            
            window.location.href = url.toString();
        }

        // View Appointment Details
        function viewAppointment(id) {
            currentAppointmentId = id;
            const modal = document.getElementById('viewModal');
            const viewContent = document.getElementById('viewContent');
            
            modal.classList.add('active');
            
            // Show loading
            viewContent.innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <div class="spinner"></div>
                    <p style="color: #94a3b8; margin-top: 15px;">Loading appointment details...</p>
                </div>
            `;
            
            // Fetch appointment details
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get&appointment_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const a = data.data;
                    
                    // Determine status class for timeline
                    const statusSteps = ['Pending', 'Confirmed', 'Completed'];
                    const currentStatusIndex = statusSteps.indexOf(a.status);
                    
                    let timelineHtml = '<div class="status-timeline">';
                    statusSteps.forEach((step, index) => {
                        let stepClass = '';
                        if (index < currentStatusIndex) stepClass = 'completed';
                        else if (index === currentStatusIndex) stepClass = 'active';
                        
                        timelineHtml += `
                            <div class="status-step ${stepClass}">
                                <div class="status-dot"></div>
                                <div class="status-label">${step}</div>
                            </div>
                        `;
                    });
                    timelineHtml += '</div>';
                    
                    viewContent.innerHTML = `
                        <div class="detail-view">
                            ${timelineHtml}
                            
                            <div class="detail-section">
                                <h3><i class="fas fa-user"></i> Patient Information</h3>
                                <div class="detail-grid">
                                    <div class="detail-item">
                                        <span class="detail-label">Name</span>
                                        <span class="detail-value">${a.patient_name}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Email</span>
                                        <span class="detail-value">${a.patient_email}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Phone</span>
                                        <span class="detail-value">${a.patient_phone}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Patient ID</span>
                                        <span class="detail-value">PAT-${String(a.patient_id).padStart(4, '0')}</span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="detail-section">
                                <h3><i class="fas fa-user-md"></i> Doctor Information</h3>
                                <div class="detail-grid">
                                    <div class="detail-item">
                                        <span class="detail-label">Name</span>
                                        <span class="detail-value">Dr. ${a.doctor_name}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Department</span>
                                        <span class="detail-value">${a.department_name}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Doctor Email</span>
                                        <span class="detail-value">${a.doctor_email}</span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="detail-section">
                                <h3><i class="fas fa-clock"></i> Appointment Details</h3>
                                <div class="detail-grid">
                                    <div class="detail-item">
                                        <span class="detail-label">Appointment ID</span>
                                        <span class="detail-value">APT-${String(a.appointment_id).padStart(4, '0')}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Date & Time</span>
                                        <span class="detail-value">${formatDate(a.appointment_time)}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Status</span>
                                        <span class="badge badge-${a.status.toLowerCase()}">${a.status}</span>
                                    </div>
                                    ${a.queue_number ? `
                                    <div class="detail-item">
                                        <span class="detail-label">Queue Number</span>
                                        <span class="queue-number">#${String(a.queue_number).padStart(2, '0')}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Queue Status</span>
                                        <span class="badge badge-${(a.queue_status || 'waiting').toLowerCase().replace(' ', '-')}">${a.queue_status || 'Waiting'}</span>
                                    </div>
                                    ` : ''}
                                </div>
                                
                                ${a.symptoms ? `
                                <div style="margin-top: 15px;">
                                    <span class="detail-label">Symptoms / Notes</span>
                                    <p style="color: #fff; margin-top: 5px; padding: 10px; background: #1a1f2e; border-radius: 8px;">${a.symptoms}</p>
                                </div>
                                ` : ''}
                            </div>
                            
                            ${a.queue_id ? `
                            <div class="queue-controls">
                                <select id="queueStatus_${a.queue_id}" class="form-control" style="flex: 1;">
                                    <option value="Waiting" ${a.queue_status == 'Waiting' ? 'selected' : ''}>Waiting</option>
                                    <option value="In Progress" ${a.queue_status == 'In Progress' ? 'selected' : ''}>In Progress</option>
                                    <option value="Completed" ${a.queue_status == 'Completed' ? 'selected' : ''}>Completed</option>
                                    <option value="Skipped" ${a.queue_status == 'Skipped' ? 'selected' : ''}>Skipped</option>
                                </select>
                                <button class="btn-success" onclick="updateQueueStatus(${a.queue_id})">
                                    <i class="fas fa-sync"></i> Update
                                </button>
                            </div>
                            ` : ''}
                        </div>
                    `;
                } else {
                    viewContent.innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #ef4444;"></i>
                            <p style="color: #ef4444; margin-top: 15px;">${data.message || 'Error loading appointment details'}</p>
                        </div>
                    `;
                }
            })
            .catch(error => {
                viewContent.innerHTML = `
                    <div style="text-align: center; padding: 40px;">
                        <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #ef4444;"></i>
                        <p style="color: #ef4444; margin-top: 15px;">Error: ${error}</p>
                    </div>
                `;
            });
        }

        // Edit Appointment
        function editAppointment(id) {
            currentAppointmentId = id;
            
            // Show loading on edit button
            showToast('Loading appointment details...', 'info');
            
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get&appointment_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const a = data.data;
                    
                    document.getElementById('edit_appointment_id').value = a.appointment_id;
                    document.getElementById('edit_patient_name').value = a.patient_name;
                    document.getElementById('edit_doctor_id').value = a.doctor_id;
                    
                    // Format datetime-local value
                    const date = new Date(a.appointment_time);
                    const year = date.getFullYear();
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const day = String(date.getDate()).padStart(2, '0');
                    const hours = String(date.getHours()).padStart(2, '0');
                    const minutes = String(date.getMinutes()).padStart(2, '0');
                    document.getElementById('edit_appointment_time').value = `${year}-${month}-${day}T${hours}:${minutes}`;
                    
                    document.getElementById('edit_status').value = a.status;
                    document.getElementById('edit_symptoms').value = a.symptoms || '';
                    
                    document.getElementById('editModal').classList.add('active');
                } else {
                    showToast(data.message || 'Error loading appointment', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Update Appointment
        function updateAppointment(event) {
            event.preventDefault();
            
            const formData = new FormData(document.getElementById('editForm'));
            
            // Disable update button
            const updateBtn = document.getElementById('updateBtn');
            const originalText = updateBtn.innerHTML;
            updateBtn.innerHTML = '<span class="spinner"></span> Updating...';
            updateBtn.disabled = true;
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeEditModal();
                    
                    // Reload the page to show updated data
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast(data.message || 'Error updating appointment', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            })
            .finally(() => {
                updateBtn.innerHTML = originalText;
                updateBtn.disabled = false;
            });
        }

        // Delete Appointment
        function deleteAppointment(id) {
            if (confirm('Are you sure you want to delete this appointment? This action cannot be undone.')) {
                // Show loading on delete button
                const row = document.getElementById(`appointment-${id}`);
                const actionCell = row.querySelector('.action-buttons');
                const originalHTML = actionCell.innerHTML;
                actionCell.innerHTML = '<span class="spinner"></span>';
                
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=delete&appointment_id=' + id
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
                        showToast(data.message || 'Error deleting appointment', 'error');
                        actionCell.innerHTML = originalHTML;
                    }
                })
                .catch(error => {
                    showToast('Error: ' + error, 'error');
                    actionCell.innerHTML = originalHTML;
                });
            }
        }

        // Update Queue Status
        function updateQueueStatus(queueId) {
            const status = document.getElementById(`queueStatus_${queueId}`).value;
            
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=update_queue&queue_id=' + queueId + '&status=' + encodeURIComponent(status)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    // Refresh view
                    if (currentAppointmentId) {
                        viewAppointment(currentAppointmentId);
                    }
                } else {
                    showToast(data.message || 'Error updating queue', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Helper function to format date
        function formatDate(dateString) {
            const options = { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric', 
                hour: '2-digit', 
                minute: '2-digit',
                hour12: true 
            };
            return new Date(dateString).toLocaleDateString('en-US', options);
        }

        // Close Modals
        function closeViewModal() {
            document.getElementById('viewModal').classList.remove('active');
        }

        function closeEditModal() {
            document.getElementById('editModal').classList.remove('active');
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

        // Search on enter key
        document.getElementById('searchInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                applyFilters();
            }
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            const viewModal = document.getElementById('viewModal');
            const editModal = document.getElementById('editModal');
            
            if (event.target === viewModal) {
                closeViewModal();
            }
            if (event.target === editModal) {
                closeEditModal();
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeViewModal();
                closeEditModal();
            }
        });
    </script>
</body>
</html>