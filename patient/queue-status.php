<?php
// queue-status.php
session_start();

include "../config/database.php";

// Check database connection
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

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
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $patient = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $patient = null;
}

// Get current queue status for this patient
$query = "SELECT q.*, a.appointment_time, a.appointment_id, a.doctor_id,
                 d.name as department_name, u.name as doctor_name
          FROM queues q
          JOIN appointments a ON q.appointment_id = a.appointment_id
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN users u ON doc.user_id = u.user_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE a.patient_id = ? AND q.status IN ('Waiting', 'In Progress')
          ORDER BY q.created_at DESC LIMIT 1";

$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $current_queue = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $current_queue = null;
}

// Function to calculate patients ahead based on appointment time for shared doctors
function getPatientsAhead($conn, $doctor_id, $current_queue_number, $current_appointment_time) {
    // Get all waiting patients for this doctor today, ordered by appointment time then queue number
    $query = "SELECT q.queue_number, a.appointment_time 
              FROM queues q
              JOIN appointments a ON q.appointment_id = a.appointment_id
              WHERE a.doctor_id = ? 
              AND DATE(a.appointment_time) = CURDATE()
              AND q.status = 'Waiting'
              ORDER BY a.appointment_time ASC, q.queue_number ASC";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return ['ahead' => 0, 'position' => 1];
    }
    
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $patients_ahead = 0;
    $position = 1;
    
    while ($row = $result->fetch_assoc()) {
        if ($row['queue_number'] == $current_queue_number) {
            break;
        }
        // Check if this appointment is scheduled before current patient's appointment
        if (strtotime($row['appointment_time']) <= strtotime($current_appointment_time)) {
            $patients_ahead++;
        }
        $position++;
    }
    
    $stmt->close();
    return ['ahead' => $patients_ahead, 'position' => $position];
}

// Calculate patients ahead and position
$patients_ahead = 0;
$position_in_queue = 0;
$estimated_wait = 0;
$total_waiting = 0;
$avg_consultation_time = 10; // Average 10 minutes per patient

if ($current_queue && isset($current_queue['doctor_id'])) {
    $queue_info = getPatientsAhead(
        $conn, 
        $current_queue['doctor_id'], 
        $current_queue['queue_number'],
        $current_queue['appointment_time']
    );
    $patients_ahead = $queue_info['ahead'];
    $position_in_queue = $queue_info['position'];
    $estimated_wait = $patients_ahead * $avg_consultation_time;
    
    // Get total waiting patients for this doctor
    $total_query = "SELECT COUNT(*) as total FROM queues q
                   JOIN appointments a ON q.appointment_id = a.appointment_id
                   WHERE a.doctor_id = ? 
                   AND DATE(a.appointment_time) = CURDATE()
                   AND q.status = 'Waiting'";
    $stmt = $conn->prepare($total_query);
    if ($stmt) {
        $stmt->bind_param("i", $current_queue['doctor_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) {
            $total_waiting = $result->fetch_assoc()['total'];
        }
        $stmt->close();
    }
}

// Get now serving info for all departments
$now_serving_list = [];
$query = "SELECT q.queue_number, d.name as department_name, u.name as doctor_name,
                 a.doctor_id, a.appointment_time
          FROM queues q
          JOIN appointments a ON q.appointment_id = a.appointment_id
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN departments d ON doc.department_id = d.department_id
          JOIN users u ON doc.user_id = u.user_id
          WHERE q.status = 'In Progress'
          ORDER BY q.updated_at DESC";

$result = $conn->query($query);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $now_serving_list[] = $row;
    }
}

// Get complete queue for current doctor (if in queue)
$doctor_queue = null;
if ($current_queue && isset($current_queue['doctor_id'])) {
    $query = "SELECT q.queue_number, a.appointment_time, 
                     u.name as patient_name, q.status,
                     TIMESTAMPDIFF(MINUTE, a.appointment_time, NOW()) as wait_time
              FROM queues q
              JOIN appointments a ON q.appointment_id = a.appointment_id
              JOIN patients p ON a.patient_id = p.patient_id
              JOIN users u ON p.user_id = u.user_id
              WHERE a.doctor_id = ? 
              AND DATE(a.appointment_time) = CURDATE()
              AND q.status IN ('Waiting', 'In Progress')
              ORDER BY a.appointment_time ASC, q.queue_number ASC";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $current_queue['doctor_id']);
        $stmt->execute();
        $doctor_queue = $stmt->get_result();
    }
}

// Get department queue summaries
$dept_summary = null;
$dept_query = "SELECT d.department_id, d.name as department_name,
                      COUNT(CASE WHEN q.status = 'Waiting' THEN 1 END) as waiting_count,
                      COUNT(CASE WHEN q.status = 'In Progress' THEN 1 END) as serving_count,
                      MIN(CASE WHEN q.status = 'Waiting' THEN q.queue_number END) as next_queue
               FROM departments d
               LEFT JOIN doctors doc ON d.department_id = doc.department_id
               LEFT JOIN appointments a ON doc.doctor_id = a.doctor_id AND DATE(a.appointment_time) = CURDATE()
               LEFT JOIN queues q ON a.appointment_id = q.appointment_id
               GROUP BY d.department_id, d.name
               HAVING waiting_count > 0 OR serving_count > 0
               ORDER BY d.name";
$dept_summary = $conn->query($dept_query);

// Get patient's upcoming appointments
$upcoming_appointments = null;
$query = "SELECT a.*, d.name as department_name, u.name as doctor_name,
                 DATE_FORMAT(a.appointment_time, '%M %d, %Y') as app_date,
                 DATE_FORMAT(a.appointment_time, '%h:%i %p') as app_time
          FROM appointments a
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN users u ON doc.user_id = u.user_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE a.patient_id = ? AND a.status = 'Scheduled' AND a.appointment_time > NOW()
          ORDER BY a.appointment_time ASC";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $upcoming_appointments = $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Queue Status · Hôpital de la Renaissance</title>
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

        /* Sidebar Styles */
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .page-header h1 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark-text);
        }

        .live-badge {
            background: var(--success-green);
            color: var(--success-text);
            padding: 8px 16px;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .live-badge i {
            font-size: 0.8rem;
            animation: pulse 1.5s infinite;
        }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }

        /* Queue Grid */
        .queue-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
            margin-bottom: 30px;
        }

        /* Personal Queue Card */
        .personal-queue-card {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
        }

        .queue-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .queue-header h2 {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .status-badge {
            padding: 6px 14px;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-waiting {
            background: var(--warning-yellow);
            color: var(--warning-text);
        }

        .status-inprogress {
            background: var(--info-blue);
            color: var(--info-text);
        }

        .status-completed {
            background: var(--success-green);
            color: var(--success-text);
        }

        .status-timeline {
            display: flex;
            align-items: center;
            gap: 15px;
            margin: 20px 0;
        }

        .timeline-step {
            flex: 1;
            text-align: center;
            position: relative;
        }

        .timeline-step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 15px;
            right: -10px;
            width: 20px;
            height: 2px;
            background: var(--border-light);
        }

        .step-icon {
            width: 30px;
            height: 30px;
            border-radius: 30px;
            background: var(--light-teal);
            color: var(--primary-teal);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 8px;
        }

        .step-icon.active {
            background: var(--primary-teal);
            color: white;
        }

        .step-icon.completed {
            background: var(--success-green);
            color: var(--success-text);
        }

        .step-label {
            font-size: 0.8rem;
            color: var(--gray-text);
        }

        .step-value {
            font-weight: 600;
            margin-top: 4px;
        }

        .queue-details {
            background: var(--light-teal);
            border-radius: 16px;
            padding: 20px;
            margin: 20px 0;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 12px;
        }

        .detail-row:last-child {
            margin-bottom: 0;
        }

        .detail-label {
            color: var(--gray-text);
            font-size: 0.9rem;
        }

        .detail-value {
            font-weight: 600;
            color: var(--dark-text);
        }

        .progress-bar {
            height: 8px;
            background: var(--border-light);
            border-radius: 8px;
            overflow: hidden;
            margin: 15px 0;
        }

        .progress-fill {
            height: 100%;
            background: var(--primary-teal);
            border-radius: 8px;
            transition: width 0.3s ease;
        }

        /* Now Serving Card */
        .now-serving-card {
            background: linear-gradient(145deg, #2CA6A4, #1F7F7D);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            color: white;
        }

        .now-serving-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .now-serving-header h3 {
            font-size: 1.2rem;
            font-weight: 500;
            opacity: 0.9;
        }

        .now-serving-list {
            margin-top: 15px;
        }

        .serving-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .serving-item:last-child {
            border-bottom: none;
        }

        .serving-number {
            font-size: 1.5rem;
            font-weight: 700;
        }

        .serving-dept {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        .serving-doctor {
            font-size: 0.8rem;
            opacity: 0.7;
        }

        /* Department Queue Summary */
        .dept-queue-section {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            margin-bottom: 30px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-header h3 {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .dept-queue-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .dept-queue-card {
            background: var(--light-teal);
            border-radius: 16px;
            padding: 20px;
            border-left: 4px solid var(--primary-teal);
        }

        .dept-name {
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--dark-text);
        }

        .dept-stats {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--primary-teal);
        }

        .stat-label {
            font-size: 0.7rem;
            color: var(--gray-text);
        }

        .next-number {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px dashed var(--border-light);
            font-size: 0.9rem;
        }

        .next-number span {
            font-weight: 700;
            color: var(--primary-teal);
        }

        /* Queue Table */
        .queue-table-section {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            margin-bottom: 30px;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .queue-table {
            width: 100%;
            border-collapse: collapse;
        }

        .queue-table th {
            text-align: left;
            padding: 15px 10px;
            color: var(--gray-text);
            font-weight: 500;
            font-size: 0.9rem;
            border-bottom: 1px solid var(--border-light);
        }

        .queue-table td {
            padding: 12px 10px;
            border-bottom: 1px solid var(--border-light);
        }

        .queue-table tr:last-child td {
            border-bottom: none;
        }

        .queue-table tr.highlight {
            background: var(--light-teal);
        }

        /* Quick Actions */
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .quick-action-card {
            background: var(--card-white);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
            transition: var(--transition);
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }

        .quick-action-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary-teal);
        }

        .quick-action-card i {
            font-size: 2rem;
            color: var(--primary-teal);
            margin-bottom: 10px;
        }

        .quick-action-card span {
            display: block;
            font-weight: 600;
        }

        /* No Queue State */
        .no-queue-state {
            text-align: center;
            padding: 40px 20px;
        }

        .no-queue-icon {
            font-size: 4rem;
            color: var(--light-teal);
            margin-bottom: 20px;
        }

        .upcoming-appointment-card {
            background: var(--light-teal);
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 10px;
            text-align: left;
        }

        .btn-book {
            display: inline-block;
            padding: 12px 30px;
            background: var(--light-teal);
            border: 1px solid var(--primary-teal);
            color: var(--primary-teal);
            font-weight: 600;
            border-radius: 16px;
            cursor: pointer;
            transition: var(--transition);
            font-size: 0.95rem;
            text-decoration: none;
        }

        .btn-book:hover {
            background: var(--primary-teal);
            color: white;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .queue-grid {
                grid-template-columns: 1fr;
            }
            
            .dept-queue-grid {
                grid-template-columns: repeat(2, 1fr);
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
                padding: 20px;
            }
            
            .quick-actions-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }
            
            .dept-queue-grid {
                grid-template-columns: 1fr;
            }
            
            .page-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
        }

        /* Animation */
        .update-highlight {
            animation: highlight 1s ease;
        }

        @keyframes highlight {
            0% { background-color: rgba(44, 166, 164, 0.2); }
            100% { background-color: transparent; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="logo-area">
                <div class="logo-icon">
                    <i class="fas fa-hospital-alt"></i>
                </div>
                <div class="logo-text">
                    <h2>Hôpital de la<br>Renaissance</h2>
                    <span>Patient Portal</span>
                </div>
            </div>
        </div>
        
        <div class="sidebar-nav">
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-chart-line"></i>
                <span>Dashboard</span>
            </a>
            <a href="queue-status.php" class="nav-item active">
                <i class="fas fa-clock"></i>
                <span>Queue Status</span>
            </a>
            <a href="appointments.php" class="nav-item">
                <i class="fas fa-calendar-check"></i>
                <span>Appointments</span>
            </a>
            <a href="medical-records.php" class="nav-item">
                <i class="fas fa-file-medical"></i>
                <span>Medical Records</span>
            </a>
            <a href="profile.php" class="nav-item">
                <i class="fas fa-user-circle"></i>
                <span>My Profile</span>
            </a>
            <a href="pharmacy.php" class="nav-item">
                <i class="fas fa-prescription"></i>
                <span>Pharmacy</span>
            </a>
            <a href="billing.php" class="nav-item">
                <i class="fas fa-credit-card"></i>
                <span>Billing</span>
            </a>
        </div>
        
        <div class="sidebar-footer">
            <a href="../logout.php" class="nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
    
    <!-- Main Content -->
    <main class="main-content">
        <!-- Header -->
        <div class="page-header">
            <div>
                <h1>Queue Status</h1>
                <p style="color: var(--gray-text); margin-top: 5px;">Welcome back, <?php echo htmlspecialchars($patient['name'] ?? 'Patient'); ?></p>
            </div>
            <div class="live-badge" id="liveIndicator">
                <i class="fas fa-circle"></i> LIVE
                <span id="lastUpdate">just now</span>
            </div>
        </div>
        
        <!-- Queue Grid -->
        <div class="queue-grid">
            <!-- Personal Queue Status -->
            <div class="personal-queue-card">
                <div class="queue-header">
                    <h2>Your Queue Position</h2>
                    <?php if ($current_queue): ?>
                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '', $current_queue['status'])); ?>">
                            <?php echo $current_queue['status']; ?>
                        </span>
                    <?php endif; ?>
                </div>
                
                <?php if ($current_queue): ?>
                    <!-- Timeline -->
                    <div class="status-timeline">
                        <div class="timeline-step">
                            <div class="step-icon <?php echo $current_queue['status'] != 'Waiting' ? 'completed' : 'active'; ?>">
                                <i class="fas fa-ticket-alt"></i>
                            </div>
                            <div class="step-label">Queue Assigned</div>
                            <div class="step-value">#<?php echo htmlspecialchars($current_queue['queue_number']); ?></div>
                        </div>
                        <div class="timeline-step">
                            <div class="step-icon <?php echo $current_queue['status'] == 'In Progress' ? 'active' : ($current_queue['status'] == 'Completed' ? 'completed' : ''); ?>">
                                <i class="fas fa-stethoscope"></i>
                            </div>
                            <div class="step-label">Consultation</div>
                            <div class="step-value"><?php echo $position_in_queue == 1 ? 'Next' : 'Waiting'; ?></div>
                        </div>
                        <div class="timeline-step">
                            <div class="step-icon <?php echo $current_queue['status'] == 'Completed' ? 'completed' : ''; ?>">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="step-label">Completed</div>
                            <div class="step-value">—</div>
                        </div>
                    </div>
                    
                    <!-- Queue Details -->
                    <div class="queue-details">
                        <div class="detail-row">
                            <span class="detail-label">Doctor:</span>
                            <span class="detail-value">Dr. <?php echo htmlspecialchars($current_queue['doctor_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Department:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($current_queue['department_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Appointment Time:</span>
                            <span class="detail-value"><?php echo isset($current_queue['appointment_time']) ? date('h:i A', strtotime($current_queue['appointment_time'])) : 'N/A'; ?></span>
                        </div>
                    </div>
                    
                    <!-- Progress -->
                    <div class="progress-bar">
                        <?php 
                        $progress = ($total_waiting > 0) ? (($position_in_queue - 1) / $total_waiting) * 100 : 0;
                        ?>
                        <div class="progress-fill" style="width: <?php echo $progress; ?>%"></div>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label">Your Position:</span>
                        <span class="detail-value"><?php echo $position_in_queue; ?> of <?php echo $total_waiting; ?> waiting</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Patients Ahead:</span>
                        <span class="detail-value"><?php echo $patients_ahead; ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Estimated Wait:</span>
                        <span class="detail-value">~<?php echo $estimated_wait; ?> minutes</span>
                    </div>
                    
                <?php else: ?>
                    <!-- No Active Queue -->
                    <div class="no-queue-state">
                        <i class="fas fa-clock no-queue-icon"></i>
                        <h3 style="margin-bottom: 10px;">No Active Queue</h3>
                        <p style="color: var(--gray-text); margin-bottom: 25px;">You don't have any active queue position at the moment.</p>
                        
                        <?php if ($upcoming_appointments && $upcoming_appointments->num_rows > 0): ?>
                            <p style="margin-bottom: 15px;">You have upcoming appointments:</p>
                            <?php while($app = $upcoming_appointments->fetch_assoc()): ?>
                                <div class="upcoming-appointment-card">
                                    <div style="font-weight: 600;"><?php echo htmlspecialchars($app['department_name']); ?></div>
                                    <div style="font-size: 0.9rem; color: var(--gray-text);">
                                        Dr. <?php echo htmlspecialchars($app['doctor_name']); ?> · <?php echo $app['app_date']; ?> at <?php echo $app['app_time']; ?>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                            <p style="margin-top: 15px; font-size: 0.9rem; color: var(--gray-text);">
                                <i class="fas fa-info-circle"></i> Queue will be assigned on the day of your appointment
                            </p>
                        <?php else: ?>
                            <a href="appointments.php?action=new" class="btn-book">
                                <i class="fas fa-calendar-plus"></i> Book Appointment
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Now Serving Panel -->
            <div class="now-serving-card">
                <div class="now-serving-header">
                    <h3><i class="fas fa-bell"></i> Now Serving</h3>
                    <span><?php echo count($now_serving_list); ?> active</span>
                </div>
                
                <div class="now-serving-list">
                    <?php if (!empty($now_serving_list)): ?>
                        <?php foreach($now_serving_list as $serving): ?>
                            <div class="serving-item">
                                <div>
                                    <div class="serving-number"><?php echo htmlspecialchars($serving['queue_number']); ?></div>
                                    <div class="serving-dept"><?php echo htmlspecialchars($serving['department_name']); ?></div>
                                </div>
                                <div class="serving-doctor">Dr. <?php echo htmlspecialchars($serving['doctor_name']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 30px;">
                            <i class="fas fa-coffee" style="font-size: 3rem; opacity: 0.5; margin-bottom: 15px;"></i>
                            <p>No patients currently being served</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Department Queue Summary -->
        <div class="dept-queue-section">
            <div class="section-header">
                <h3>Department Queue Summary</h3>
                <span class="live-badge" style="background: var(--light-teal); color: var(--primary-teal);">
                    <i class="fas fa-users"></i> Real-time
                </span>
            </div>
            
            <div class="dept-queue-grid">
                <?php if ($dept_summary && $dept_summary->num_rows > 0): ?>
                    <?php while($dept = $dept_summary->fetch_assoc()): ?>
                        <div class="dept-queue-card">
                            <div class="dept-name"><?php echo htmlspecialchars($dept['department_name']); ?></div>
                            <div class="dept-stats">
                                <div class="stat-item">
                                    <div class="stat-number"><?php echo $dept['waiting_count']; ?></div>
                                    <div class="stat-label">Waiting</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-number"><?php echo $dept['serving_count']; ?></div>
                                    <div class="stat-label">Serving</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-number"><?php echo $dept['waiting_count'] + $dept['serving_count']; ?></div>
                                    <div class="stat-label">Total</div>
                                </div>
                            </div>
                            <?php if ($dept['next_queue']): ?>
                                <div class="next-number">
                                    Next: <span>#<?php echo $dept['next_queue']; ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="grid-column: 1/-1; text-align: center; padding: 40px; color: var(--gray-text);">
                        <i class="fas fa-queue" style="font-size: 2rem; margin-bottom: 10px;"></i>
                        <p>No active queues in any department</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Full Queue for Current Doctor -->
        <?php if ($current_queue && $doctor_queue && $doctor_queue->num_rows > 0): ?>
        <div class="queue-table-section">
            <div class="section-header">
                <h3>Queue for Dr. <?php echo htmlspecialchars($current_queue['doctor_name'] ?? ''); ?></h3>
                <span class="live-badge" style="background: var(--light-teal); color: var(--primary-teal);">
                    <i class="fas fa-sort-amount-down"></i> Sorted by Appointment Time
                </span>
            </div>
            
            <div class="table-responsive">
                <table class="queue-table">
                    <thead>
                        <tr>
                            <th>Queue #</th>
                            <th>Patient Name</th>
                            <th>Appointment Time</th>
                            <th>Status</th>
                            <th>Wait Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        while($queue_item = $doctor_queue->fetch_assoc()): 
                            $is_current = ($queue_item['queue_number'] == $current_queue['queue_number']);
                        ?>
                        <tr class="<?php echo $is_current ? 'highlight' : ''; ?>">
                            <td><strong>#<?php echo htmlspecialchars($queue_item['queue_number']); ?></strong></td>
                            <td>
                                <?php echo htmlspecialchars($queue_item['patient_name']); ?>
                                <?php if ($is_current): ?>
                                    <span style="margin-left: 8px; font-size: 0.7rem; color: var(--primary-teal);">(You)</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('h:i A', strtotime($queue_item['appointment_time'])); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo strtolower(str_replace(' ', '', $queue_item['status'])); ?>">
                                    <?php echo $queue_item['status']; ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                if ($queue_item['status'] == 'Waiting') {
                                    echo $queue_item['wait_time'] > 0 ? $queue_item['wait_time'] . ' min ago' : 'On time';
                                } else {
                                    echo 'Now serving';
                                }
                                ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Quick Actions -->
        <div class="quick-actions-grid">
            <a href="appointments.php?action=new" class="quick-action-card">
                <i class="fas fa-calendar-plus"></i>
                <span>Book New Appointment</span>
            </a>
            <a href="dashboard.php" class="quick-action-card">
                <i class="fas fa-chart-line"></i>
                <span>View Dashboard</span>
            </a>
            <a href="medical-records.php" class="quick-action-card">
                <i class="fas fa-file-medical"></i>
                <span>Medical Records</span>
            </a>
        </div>
    </main>

    <script>
        // Enable notifications
        function enableNotifications() {
            if ('Notification' in window) {
                if (Notification.permission === 'granted') {
                    alert('Notifications already enabled');
                } else if (Notification.permission !== 'denied') {
                    Notification.requestPermission().then(permission => {
                        if (permission === 'granted') {
                            new Notification('Hôpital de la Renaissance', {
                                body: 'Queue updates will be sent to you!',
                                icon: '../assets/icon.png'
                            });
                        }
                    });
                }
            }
        }

        // Auto-refresh queue data every 15 seconds
        let lastUpdate = new Date();
        
        function refreshQueueData() {
            fetch('get_queue_updates.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    patient_id: <?php echo $patient_id; ?>,
                    doctor_id: <?php echo ($current_queue && isset($current_queue['doctor_id'])) ? $current_queue['doctor_id'] : 'null'; ?>
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.changed) {
                    // Highlight updated elements
                    document.querySelectorAll('.personal-queue-card, .now-serving-card, .dept-queue-section').forEach(el => {
                        el.classList.add('update-highlight');
                        setTimeout(() => el.classList.remove('update-highlight'), 1000);
                    });
                    
                    // Update last update time
                    lastUpdate = new Date();
                    document.getElementById('lastUpdate').textContent = 'just now';
                    
                    // Show notification if position changed
                    if (data.position_changed && 'Notification' in window && Notification.permission === 'granted') {
                        new Notification('Queue Update', {
                            body: `Your position in queue: ${data.new_position} of ${data.total_waiting}`,
                            icon: '../assets/icon.png'
                        });
                    }
                    
                    // Reload page if significant changes (queue status changed)
                    if (data.reload_needed) {
                        location.reload();
                    }
                }
            })
            .catch(error => {
                console.error('Error refreshing queue:', error);
                document.getElementById('lastUpdate').textContent = 'update failed';
            });
        }

        // Update last update time display
        function updateLastUpdateTime() {
            const now = new Date();
            const diff = Math.floor((now - lastUpdate) / 1000);
            
            if (diff < 60) {
                document.getElementById('lastUpdate').textContent = diff + 's ago';
            } else {
                document.getElementById('lastUpdate').textContent = Math.floor(diff / 60) + 'm ago';
            }
        }

        // Refresh every 15 seconds if user has active queue
        <?php if ($current_queue): ?>
        setInterval(refreshQueueData, 15000);
        setInterval(updateLastUpdateTime, 1000);
        <?php endif; ?>

        // Check if browser supports notifications
        if ('Notification' in window && Notification.permission === 'default') {
            // Ask for permission after 30 seconds
            setTimeout(() => {
                enableNotifications();
            }, 30000);
        }
    </script>
</body>
</html>