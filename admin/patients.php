<?php
// admin/patients.php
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

$page_title = 'Manage Patients';

// Handle AJAX request for patient details
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'get_patient') {
    $patient_id = intval($_POST['patient_id']);
    
    $patient = $conn->query("
        SELECT p.*, u.name, u.email, u.phone, u.created_at as user_created,
               (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id) as total_appointments,
               (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id AND status = 'Completed') as completed_appointments,
               (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id AND DATE(appointment_time) = CURDATE()) as today_appointments,
               (SELECT appointment_time FROM appointments WHERE patient_id = p.patient_id ORDER BY appointment_time DESC LIMIT 1) as last_visit
        FROM patients p
        JOIN users u ON p.user_id = u.user_id
        WHERE p.patient_id = $patient_id
    ")->fetch_assoc();
    
    if ($patient) {
        // Get appointment history
        $appointments = $conn->query("
            SELECT a.*, d.name as doctor_name, dept.name as department_name,
                   q.queue_number, q.status as queue_status
            FROM appointments a
            JOIN doctors doc ON a.doctor_id = doc.doctor_id
            JOIN users d ON doc.user_id = d.user_id
            JOIN departments dept ON doc.department_id = dept.department_id
            LEFT JOIN queues q ON a.appointment_id = q.appointment_id
            WHERE a.patient_id = $patient_id
            ORDER BY a.appointment_time DESC
            LIMIT 5
        ");
        
        $response = [
            'success' => true,
            'patient' => $patient,
            'appointments' => []
        ];
        
        while ($app = $appointments->fetch_assoc()) {
            $response['appointments'][] = $app;
        }
        
        echo json_encode($response);
    } else {
        echo json_encode(['success' => false, 'message' => 'Patient not found']);
    }
    exit;
}

// Get filter parameters
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$gender = isset($_GET['gender']) ? $conn->real_escape_string($_GET['gender']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Build query with filters - FIXED: Added today_appointments subquery
$query = "
    SELECT p.*, u.name, u.email, u.phone, u.created_at as registered_date,
           (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id) as total_appointments,
           (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id AND status = 'Completed') as completed_appointments,
           (SELECT MAX(appointment_time) FROM appointments WHERE patient_id = p.patient_id) as last_visit,
           (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id AND DATE(appointment_time) = CURDATE()) as today_appointments
    FROM patients p
    JOIN users u ON p.user_id = u.user_id
    WHERE 1=1
";

if (!empty($search)) {
    $query .= " AND (u.name LIKE '%$search%' OR u.email LIKE '%$search%' OR u.phone LIKE '%$search%' OR p.patient_id = '$search')";
}

if (!empty($gender)) {
    $query .= " AND p.gender = '$gender'";
}

if (!empty($date_from)) {
    $query .= " AND DATE(u.created_at) >= '$date_from'";
}

if (!empty($date_to)) {
    $query .= " AND DATE(u.created_at) <= '$date_to'";
}

$query .= " ORDER BY p.patient_id DESC";

$patients = $conn->query($query);

// Get statistics
$stats = [];

// Total patients
$result = $conn->query("SELECT COUNT(*) as total FROM patients");
$stats['total_patients'] = $result->fetch_assoc()['total'];

// New patients this month
$result = $conn->query("SELECT COUNT(*) as total FROM patients WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
$stats['new_this_month'] = $result->fetch_assoc()['total'];

// Patients with appointments today
$result = $conn->query("SELECT COUNT(DISTINCT patient_id) as total FROM appointments WHERE DATE(appointment_time) = CURDATE()");
$stats['visited_today'] = $result->fetch_assoc()['total'];

// Gender distribution
$result = $conn->query("SELECT gender, COUNT(*) as count FROM patients WHERE gender IS NOT NULL GROUP BY gender");
$gender_stats = [];
while ($row = $result->fetch_assoc()) {
    $gender_stats[$row['gender']] = $row['count'];
}

// FIXED: Reset the patients pointer for the while loop if needed
// This ensures we can loop through the results again
if ($patients && $patients->num_rows > 0) {
    // No need to reset if we're going to use it immediately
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
        /* All your existing styles remain exactly the same */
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

        /* Stats Grid */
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

        .gender-breakdown {
            display: flex;
            gap: 15px;
            margin-top: 10px;
            font-size: 0.85rem;
        }

        .gender-item {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .gender-item i {
            color: #2CA6A4;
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
            grid-template-columns: repeat(4, 1fr);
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

        /* Patients Table */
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

        .patient-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .patient-avatar {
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

        .patient-details h4 {
            color: #fff;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .patient-details p {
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

        .badge-info {
            background: #1e3a8a;
            color: #60a5fa;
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
            max-width: 700px;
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

        /* Patient Profile */
        .patient-profile {
            display: flex;
            gap: 30px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #2d3748;
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            background: #2CA6A4;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: white;
            font-weight: 600;
        }

        .profile-info {
            flex: 1;
        }

        .profile-info h3 {
            color: #fff;
            font-size: 1.8rem;
            margin-bottom: 5px;
        }

        .profile-meta {
            color: #94a3b8;
            margin-bottom: 15px;
        }

        .profile-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 15px;
        }

        .profile-stat {
            background: #2d3748;
            padding: 10px;
            border-radius: 8px;
            text-align: center;
        }

        .profile-stat .value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2CA6A4;
        }

        .profile-stat .label {
            font-size: 0.8rem;
            color: #94a3b8;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 30px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 12px;
            background: #2d3748;
            border-radius: 8px;
        }

        .info-label {
            color: #94a3b8;
        }

        .info-value {
            color: #fff;
            font-weight: 500;
        }

        .appointment-history {
            margin-top: 20px;
        }

        .appointment-history h4 {
            color: #fff;
            margin-bottom: 15px;
        }

        .history-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            background: #2d3748;
            border-radius: 8px;
            margin-bottom: 8px;
        }

        .history-item:last-child {
            margin-bottom: 0;
        }

        .history-date {
            color: #94a3b8;
            font-size: 0.9rem;
        }

        .history-doctor {
            color: #fff;
            font-weight: 500;
        }

        .history-status {
            font-size: 0.8rem;
            padding: 3px 10px;
            border-radius: 20px;
        }

        /* Pagination - Fixed to show only when needed */
        .pagination {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
        }

        .pagination button {
            background: #2d3748;
            border: 1px solid #374151;
            color: #94a3b8;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .pagination button:hover:not(:disabled) {
            background: #2CA6A4;
            color: white;
        }

        .pagination button.active {
            background: #2CA6A4;
            color: white;
        }

        .pagination button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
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

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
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
            
            .patient-profile {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }
            
            .info-grid {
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
                <h1><i class="fas fa-users" style="color: #2CA6A4; margin-right: 10px;"></i>Manage Patients</h1>
                <p>View and manage patient information</p>
            </div>
            <div class="header-right">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search patients..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <button class="btn-primary" onclick="applyFilters()">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="patients.php" class="btn-secondary">
                    <i class="fas fa-redo"></i> Reset
                </a>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Total Patients</h3>
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['total_patients']; ?></div>
                <div class="stat-desc">Registered patients</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>New This Month</h3>
                    <div class="stat-icon">
                        <i class="fas fa-user-plus"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['new_this_month']; ?></div>
                <div class="stat-desc">Joined in <?php echo date('F'); ?></div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Visited Today</h3>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['visited_today']; ?></div>
                <div class="stat-desc">Patients with appointments today</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Gender Distribution</h3>
                    <div class="stat-icon">
                        <i class="fas fa-venus-mars"></i>
                    </div>
                </div>
                <div class="gender-breakdown">
                    <div class="gender-item">
                        <i class="fas fa-mars"></i> Male: <?php echo $gender_stats['Male'] ?? 0; ?>
                    </div>
                    <div class="gender-item">
                        <i class="fas fa-venus"></i> Female: <?php echo $gender_stats['Female'] ?? 0; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <div class="filter-title">
                <i class="fas fa-sliders-h" style="color: #2CA6A4;"></i>
                <span>Filter Patients</span>
            </div>
            
            <form method="GET" action="" id="filterForm">
                <div class="filter-grid">
                    <div class="filter-group">
                        <label>Gender</label>
                        <select name="gender">
                            <option value="">All Genders</option>
                            <option value="Male" <?php echo $gender == 'Male' ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo $gender == 'Female' ? 'selected' : ''; ?>>Female</option>
                            <option value="Other" <?php echo $gender == 'Other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>Registered From</label>
                        <input type="date" name="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label>Registered To</label>
                        <input type="date" name="date_to" value="<?php echo $date_to; ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn-primary" style="padding: 10px 20px;">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="patients.php" class="btn-secondary" style="padding: 10px 20px;">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Patients Table -->
        <div class="table-container">
            <table id="patientsTable">
                <thead>
                    <tr>
                        <th>Patient</th>
                        <th>Contact</th>
                        <th>Gender/Age</th>
                        <th>Registered</th>
                        <th>Appointments</th>
                        <th>Last Visit</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($patients && $patients->num_rows > 0): ?>
                        <?php while($patient = $patients->fetch_assoc()): ?>
                        <tr id="patient-<?php echo $patient['patient_id']; ?>">
                            <td>
                                <div class="patient-info">
                                    <div class="patient-avatar">
                                        <?php echo strtoupper(substr($patient['name'], 0, 1)); ?>
                                    </div>
                                    <div class="patient-details">
                                        <h4><?php echo htmlspecialchars($patient['name']); ?></h4>
                                        <p>ID: PAT-<?php echo str_pad($patient['patient_id'], 4, '0', STR_PAD_LEFT); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div><i class="fas fa-envelope" style="color: #94a3b8; width: 20px;"></i> <?php echo htmlspecialchars($patient['email']); ?></div>
                                <div><i class="fas fa-phone" style="color: #94a3b8; width: 20px;"></i> <?php echo htmlspecialchars($patient['phone']); ?></div>
                            </td>
                            <td>
                                <?php if ($patient['gender']): ?>
                                    <span class="badge <?php echo $patient['gender'] == 'Male' ? 'badge-info' : 'badge-success'; ?>">
                                        <?php echo $patient['gender']; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Not specified</span>
                                <?php endif; ?>
                                <?php if ($patient['age']): ?>
                                    <div style="margin-top: 5px; color: #94a3b8;"><?php echo $patient['age']; ?> years</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?php echo date('M d, Y', strtotime($patient['registered_date'])); ?></div>
                                <small style="color: #94a3b8;"><?php echo timeAgo($patient['registered_date']); ?></small>
                            </td>
                            <td>
                                <span class="badge badge-success"><?php echo $patient['total_appointments']; ?> total</span>
                                <span class="badge badge-info" style="margin-left: 5px;"><?php echo $patient['completed_appointments']; ?> completed</span>
                            </td>
                            <td>
                                <?php if ($patient['last_visit']): ?>
                                    <div><?php echo date('M d, Y', strtotime($patient['last_visit'])); ?></div>
                                    <small style="color: #94a3b8;"><?php echo timeAgo($patient['last_visit']); ?></small>
                                <?php else: ?>
                                    <span class="badge badge-warning">No visits</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <button class="btn-icon" onclick="viewPatient(<?php echo $patient['patient_id']; ?>)" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if (isset($patient['today_appointments']) && $patient['today_appointments'] > 0): ?>
                                        <span class="badge badge-warning" style="margin-left: 5px;">Today</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7">
                                <div class="no-data">
                                    <i class="fas fa-users"></i>
                                    <h3>No patients found</h3>
                                    <p>Try adjusting your filters or search criteria</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <!-- Simple Pagination (if needed) - FIXED: Only show if more than 10 patients -->
            <?php if ($patients && $patients->num_rows > 10): ?>
            <div class="pagination">
                <button disabled><i class="fas fa-chevron-left"></i></button>
                <button class="active">1</button>
                <button>2</button>
                <button>3</button>
                <button>4</button>
                <button>5</button>
                <button><i class="fas fa-chevron-right"></i></button>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- View Patient Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Patient Details</h2>
                <button class="close-modal" onclick="closeViewModal()">&times;</button>
            </div>
            
            <div id="viewContent">
                <!-- Content will be loaded via AJAX -->
                <div style="text-align: center; padding: 40px;">
                    <div class="spinner"></div>
                    <p style="color: #94a3b8; margin-top: 15px;">Loading patient information...</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast">
        <span id="toastMessage"></span>
    </div>

    <script>
        let currentPatientId = null;

        // Filter functionality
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

        // View Patient Details
        function viewPatient(id) {
            currentPatientId = id;
            const modal = document.getElementById('viewModal');
            const viewContent = document.getElementById('viewContent');
            
            modal.classList.add('active');
            
            // Show loading
            viewContent.innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <div class="spinner"></div>
                    <p style="color: #94a3b8; margin-top: 15px;">Loading patient information...</p>
                </div>
            `;
            
            // Fetch patient details
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_patient&patient_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const p = data.patient;
                    const appointments = data.appointments;
                    
                    let appointmentsHtml = '';
                    if (appointments.length > 0) {
                        appointmentsHtml = appointments.map(app => `
                            <div class="history-item">
                                <div>
                                    <div class="history-date">${formatDate(app.appointment_time)}</div>
                                    <div class="history-doctor">Dr. ${app.doctor_name}</div>
                                    <div style="color: #94a3b8; font-size: 0.8rem;">${app.department_name}</div>
                                </div>
                                <div>
                                    <span class="badge ${getStatusClass(app.status)}">${app.status}</span>
                                    ${app.queue_number ? `<span style="color: #2CA6A4; margin-left: 10px;">#${app.queue_number}</span>` : ''}
                                </div>
                            </div>
                        `).join('');
                    } else {
                        appointmentsHtml = '<p style="color: #94a3b8; text-align: center;">No appointment history</p>';
                    }
                    
                    viewContent.innerHTML = `
                        <div class="patient-profile">
                            <div class="profile-avatar">
                                ${p.name.charAt(0)}
                            </div>
                            <div class="profile-info">
                                <h3>${p.name}</h3>
                                <div class="profile-meta">
                                    Patient ID: PAT-${String(p.patient_id).padStart(4, '0')}<br>
                                    Member since ${formatDate(p.user_created)}
                                </div>
                                <div class="profile-stats">
                                    <div class="profile-stat">
                                        <div class="value">${p.total_appointments}</div>
                                        <div class="label">Total Visits</div>
                                    </div>
                                    <div class="profile-stat">
                                        <div class="value">${p.completed_appointments}</div>
                                        <div class="label">Completed</div>
                                    </div>
                                    <div class="profile-stat">
                                        <div class="value">${p.today_appointments}</div>
                                        <div class="label">Today</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Email:</span>
                                <span class="info-value">${p.email}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Phone:</span>
                                <span class="info-value">${p.phone}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Gender:</span>
                                <span class="info-value">${p.gender || 'Not specified'}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Age:</span>
                                <span class="info-value">${p.age ? p.age + ' years' : 'Not specified'}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Address:</span>
                                <span class="info-value">${p.address || 'Not provided'}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Last Visit:</span>
                                <span class="info-value">${p.last_visit ? formatDate(p.last_visit) : 'No visits'}</span>
                            </div>
                        </div>
                        
                        <div class="appointment-history">
                            <h4><i class="fas fa-history" style="color: #2CA6A4; margin-right: 10px;"></i>Recent Appointments</h4>
                            ${appointmentsHtml}
                        </div>
                    `;
                } else {
                    viewContent.innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #ef4444;"></i>
                            <p style="color: #ef4444; margin-top: 15px;">${data.message || 'Error loading patient details'}</p>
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

        // Helper function to format date
        function formatDate(dateString) {
            const options = { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' };
            return new Date(dateString).toLocaleDateString('en-US', options);
        }

        // Helper function to get status class
        function getStatusClass(status) {
            switch(status) {
                case 'Completed': return 'badge-success';
                case 'Pending': return 'badge-warning';
                case 'Confirmed': return 'badge-info';
                case 'Cancelled': return 'badge-warning';
                default: return 'badge-warning';
            }
        }

        // Close View Modal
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

        // Search on enter key
        document.getElementById('searchInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                applyFilters();
            }
        });

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('viewModal');
            if (event.target === modal) {
                closeViewModal();
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeViewModal();
            }
        });
    </script>
</body>
</html>

<?php
// Helper function for time ago
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $time);
    }
}
?>