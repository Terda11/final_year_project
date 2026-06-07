<?php
// patient/dashboard.php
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

// Get current queue status
$query = "SELECT q.*, a.appointment_time, d.name as department_name, 
                 u.name as doctor_name,
                 TIMESTAMPDIFF(MINUTE, NOW(), a.appointment_time) as minutes_until
          FROM queues q
          JOIN appointments a ON q.appointment_id = a.appointment_id
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN users u ON doc.user_id = u.user_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE a.patient_id = ? AND q.status = 'Waiting'
          ORDER BY q.created_at DESC LIMIT 1";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$current_queue = $stmt->get_result()->fetch_assoc();

// Calculate patients ahead
$patients_ahead = 0;
$estimated_wait = 0;
if ($current_queue) {
    $queue_query = "SELECT COUNT(*) as ahead FROM queues q
                   JOIN appointments a ON q.appointment_id = a.appointment_id
                   WHERE a.doctor_id = (
                       SELECT doctor_id FROM appointments 
                       WHERE appointment_id = ?
                   )
                   AND DATE(a.appointment_time) = CURDATE()
                   AND q.status = 'Waiting'
                   AND q.queue_number < ?";
    $queue_stmt = $conn->prepare($queue_query);
    $queue_stmt->bind_param("ii", $current_queue['appointment_id'], $current_queue['queue_number']);
    $queue_stmt->execute();
    $patients_ahead = $queue_stmt->get_result()->fetch_assoc()['ahead'];
    $estimated_wait = $patients_ahead * 10; // Assume 10 minutes per patient
}

// Get now serving info safely
$query = "SELECT q.queue_number, d.name as department_name
          FROM queues q
          JOIN appointments a ON q.appointment_id = a.appointment_id
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE q.status = 'In Progress'
          ORDER BY q.updated_at DESC
          LIMIT 1";

$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    $now_serving = $result->fetch_assoc();
} else {
    // fallback if no data or query fails
    $now_serving = [
        'queue_number' => 'N/A',
        'department_name' => 'N/A'
    ];
}

// Get stats
// Total visits
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM appointments WHERE patient_id = ?");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$total_visits = $stmt->get_result()->fetch_assoc()['total'];

// Upcoming appointments count
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM appointments 
                       WHERE patient_id = ? AND status = 'Confirmed' AND appointment_time > NOW()");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$upcoming_count = $stmt->get_result()->fetch_assoc()['total'];

// Active prescriptions count (you'll need a prescriptions table)
$prescriptions = 5; // Placeholder

// Satisfaction rate
$satisfaction = 98; // Placeholder

// Get upcoming appointments list
$query = "SELECT a.*, d.name as department_name, u.name as doctor_name,
                 DATE_FORMAT(a.appointment_time, '%M %d, %Y') as app_date,
                 DATE_FORMAT(a.appointment_time, '%h:%i %p') as app_time
          FROM appointments a
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN users u ON doc.user_id = u.user_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE a.patient_id = ? AND a.status = 'Confirmed' AND a.appointment_time > NOW()
          ORDER BY a.appointment_time ASC
          LIMIT 2";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$upcoming_appointments = $stmt->get_result();

// Get recent visits
$query = "SELECT a.*, d.name as department_name, u.name as doctor_name,
                 DATE_FORMAT(a.appointment_time, '%M %d, %Y') as visit_date
          FROM appointments a
          JOIN doctors doc ON a.doctor_id = doc.doctor_id
          JOIN users u ON doc.user_id = u.user_id
          JOIN departments d ON doc.department_id = d.department_id
          WHERE a.patient_id = ? AND a.status = 'Completed'
          ORDER BY a.appointment_time DESC
          LIMIT 3";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$recent_visits = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../css/dashboard.css">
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

        /* Queue Section */
        .queue-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 30px;
        }

        .queue-info-card {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            transition: var(--transition);
        }

        .queue-info-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 32px rgba(0,0,0,0.06);
        }

        .queue-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }

        .queue-header h3 {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark-text);
        }

        .status-badge {
            background: var(--warning-yellow);
            color: var(--warning-text);
            padding: 6px 14px;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .queue-number-large {
            font-size: 42px;
            font-weight: 800;
            color: var(--primary-teal);
            margin: 10px 0 5px;
            line-height: 1;
        }

        .queue-detail {
            color: var(--dark-text);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .queue-detail i {
            color: var(--primary-teal);
            width: 22px;
            margin-right: 8px;
        }

        .queue-meta {
            display: flex;
            gap: 20px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px dashed var(--border-light);
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--gray-text);
            font-size: 0.9rem;
        }

        .meta-item i {
            color: var(--primary-teal);
        }

        .no-queue {
            text-align: center;
            padding: 30px;
            color: var(--gray-text);
        }

        .no-queue i {
            font-size: 3rem;
            color: var(--light-teal);
            margin-bottom: 15px;
        }

        .now-serving-card {
            background: linear-gradient(145deg, #2CA6A4, #1F7F7D);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            display: flex;
            flex-direction: column;
            justify-content: center;
            transition: var(--transition);
        }

        .now-serving-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 32px rgba(31,127,125,0.25);
        }

        .now-serving-label {
            color: rgba(255,255,255,0.9);
            font-size: 1rem;
            font-weight: 500;
            letter-spacing: 1px;
            margin-bottom: 10px;
        }

        .now-serving-number {
            font-size: 80px;
            font-weight: 800;
            color: white;
            line-height: 1;
            margin-bottom: 10px;
            text-shadow: 2px 4px 12px rgba(0,0,0,0.1);
        }

        .now-serving-dept {
            color: rgba(255,255,255,0.95);
            font-size: 1.1rem;
            font-weight: 500;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 22px;
            margin-bottom: 35px;
        }

        .stat-card {
            background: var(--card-white);
            border-radius: 20px;
            padding: 22px;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-md);
        }

        .stat-icon {
            position: absolute;
            top: 16px;
            right: 16px;
            font-size: 1.5rem;
            color: var(--light-teal);
            opacity: 0.7;
        }

        .stat-title {
            color: var(--gray-text);
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 5px;
        }

        .stat-desc {
            color: var(--gray-text);
            font-size: 0.8rem;
        }

        /* Appointments Grid */
        .appointments-visits-grid {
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

        .section-header h3 {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .view-link {
            color: var(--primary-teal);
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
        }

        .view-link:hover {
            color: var(--dark-teal);
        }

        .appointment-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 16px 0;
            border-bottom: 1px solid var(--border-light);
        }

        .appointment-item:last-child {
            border-bottom: none;
        }

        .appointment-icon {
            width: 48px;
            height: 48px;
            background: var(--light-teal);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-teal);
            font-size: 1.3rem;
        }

        .appointment-details {
            flex: 1;
        }

        .appointment-time {
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 4px;
            font-size: 1rem;
        }

        .appointment-desc {
            color: var(--gray-text);
            font-size: 0.9rem;
            margin-bottom: 2px;
        }

        .appointment-doctor {
            font-size: 0.85rem;
            color: var(--primary-teal);
            font-weight: 500;
        }

        .appointment-badge {
            padding: 4px 14px;
            border-radius: 40px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-confirmed {
            background: var(--success-green);
            color: var(--success-text);
        }

        .badge-pending {
            background: var(--warning-yellow);
            color: var(--warning-text);
        }

        .btn-book {
            width: 100%;
            margin-top: 20px;
            padding: 14px;
            background: var(--light-teal);
            border: 1px solid var(--primary-teal);
            color: var(--primary-teal);
            font-weight: 600;
            border-radius: 16px;
            cursor: pointer;
            transition: var(--transition);
            font-size: 0.95rem;
        }

        .btn-book:hover {
            background: var(--primary-teal);
            color: white;
        }

        .visit-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid var(--border-light);
        }

        .visit-item:last-child {
            border-bottom: none;
        }

        .visit-info h4 {
            font-weight: 600;
            margin-bottom: 4px;
        }

        .visit-info p {
            color: var(--gray-text);
            font-size: 0.85rem;
            margin-bottom: 2px;
        }

        .visit-date {
            font-size: 0.8rem;
            color: var(--gray-text);
        }

        .btn-view {
            padding: 8px 20px;
            border: 1px solid var(--border-light);
            border-radius: 40px;
            background: transparent;
            color: var(--gray-text);
            font-size: 0.8rem;
            cursor: pointer;
            transition: var(--transition);
        }

        .btn-view:hover {
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        /* Quick Actions */
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 35px;
        }

        .quick-action-card {
            background: var(--card-white);
            border-radius: 20px;
            padding: 25px 15px;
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
            margin-bottom: 12px;
        }

        .quick-action-card span {
            display: block;
            font-weight: 600;
            color: var(--dark-text);
            font-size: 0.95rem;
        }

        /* Hospital Info */
        .hospital-info-section {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }

        .hospital-info-left h4 {
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--dark-text);
        }

        .hospital-info-left p {
            color: var(--gray-text);
            font-size: 0.9rem;
        }

        .hospital-info-right {
            display: flex;
            gap: 15px;
        }

        .btn-outline {
            padding: 12px 24px;
            border: 1px solid var(--border-light);
            background: transparent;
            border-radius: 40px;
            font-weight: 600;
            color: var(--dark-text);
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-outline i {
            color: var(--primary-teal);
        }

        .btn-outline:hover {
            border-color: var(--primary-teal);
            background: var(--light-teal);
            color: var(--primary-teal);
        }

        .btn-solid {
            padding: 12px 28px;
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
        }

        .btn-solid:hover {
            background: var(--dark-teal);
            transform: scale(1.02);
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .quick-actions-grid {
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
            }
            
            .queue-section {
                grid-template-columns: 1fr;
            }
            
            .appointments-visits-grid {
                grid-template-columns: 1fr;
            }
            
            .hospital-info-section {
                flex-direction: column;
                gap: 20px;
                text-align: center;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 20px 15px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .quick-actions-grid {
                grid-template-columns: 1fr;
            }
            
            .hospital-info-right {
                flex-direction: column;
                width: 100%;
            }
            
            .btn-outline, .btn-solid {
                width: 100%;
                justify-content: center;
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
        
        <!-- Queue Status Section -->
        <div class="queue-section">
            <!-- Left Card - Your Queue Info -->
            <div class="queue-info-card">
                <?php if ($current_queue): ?>
                    <div class="queue-header">
                        <h3>Your Queue Status</h3>
                        <span class="status-badge">
                            <i class="fas fa-hourglass-half"></i> In Queue
                        </span>
                    </div>
                    <div class="queue-number-large"><?php echo $current_queue['queue_number']; ?></div>
                    <div class="queue-detail">
                        <i class="fas fa-stethoscope"></i> <?php echo htmlspecialchars($current_queue['department_name']); ?>
                    </div>
                    <div class="queue-detail">
                        <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($current_queue['doctor_name']); ?>
                    </div>
                    <div class="queue-meta">
                        <span class="meta-item">
                            <i class="fas fa-users"></i> <?php echo $patients_ahead; ?> patients ahead
                        </span>
                        <span class="meta-item">
                            <i class="far fa-clock"></i> ~<?php echo $estimated_wait; ?> min wait
                        </span>
                    </div>
                <?php else: ?>
                    <div class="no-queue">
                        <i class="fas fa-check-circle"></i>
                        <h3>No Active Queue</h3>
                        <p>You don't have any active queue position.</p>
                        <a href="appointments.php" class="btn-book" style="width: auto; display: inline-block; margin-top: 15px;">Book Appointment</a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Right Card - Now Serving Banner -->
            <div class="now-serving-card">
                <div class="now-serving-label">NOW SERVING</div>
                <div class="now-serving-number"><?php echo $now_serving['queue_number'] ?? '—'; ?></div>
                <div class="now-serving-dept"><?php echo $now_serving['department_name'] ?? 'No active queue'; ?></div>
            </div>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-calendar-check stat-icon"></i>
                <div class="stat-title">Total Visits</div>
                <div class="stat-number"><?php echo $total_visits; ?></div>
                <div class="stat-desc">All time</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-clock stat-icon"></i>
                <div class="stat-title">Appointments</div>
                <div class="stat-number"><?php echo $upcoming_count; ?></div>
                <div class="stat-desc">Upcoming</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-prescription stat-icon"></i>
                <div class="stat-title">Prescriptions</div>
                <div class="stat-number"><?php echo $prescriptions; ?></div>
                <div class="stat-desc">Active</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-star stat-icon"></i>
                <div class="stat-title">Satisfaction</div>
                <div class="stat-number"><?php echo $satisfaction; ?>%</div>
                <div class="stat-desc">Based on feedback</div>
            </div>
        </div>
        
        <!-- Appointments & Recent Visits -->
        <div class="appointments-visits-grid">
            <!-- Left: Upcoming Appointments -->
            <div class="section-card">
                <div class="section-header">
                    <h3>Upcoming Appointments</h3>
                    <a href="appointments.php" class="view-link">View All</a>
                </div>
                
                <?php if ($upcoming_appointments->num_rows > 0): ?>
                    <?php while($appointment = $upcoming_appointments->fetch_assoc()): ?>
                        <div class="appointment-item">
                            <div class="appointment-icon">
                                <i class="fas fa-calendar-day"></i>
                            </div>
                            <div class="appointment-details">
                                <div class="appointment-time"><?php echo $appointment['app_date']; ?>, <?php echo $appointment['app_time']; ?></div>
                                <div class="appointment-desc"><?php echo htmlspecialchars($appointment['department_name']); ?></div>
                                <div class="appointment-doctor">Dr. <?php echo htmlspecialchars($appointment['doctor_name']); ?></div>
                            </div>
                            <span class="appointment-badge badge-confirmed">Confirmed</span>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 30px; color: var(--gray-text);">
                        <i class="fas fa-calendar-times" style="font-size: 2rem; margin-bottom: 10px;"></i>
                        <p>No upcoming appointments</p>
                    </div>
                <?php endif; ?>
                
                <button class="btn-book" onclick="window.location.href='appointments.php?action=new'">
                    <i class="fas fa-plus-circle"></i> Book New Appointment
                </button>
            </div>
            
            <!-- Right: Recent Visits -->
            <div class="section-card">
                <div class="section-header">
                    <h3>Recent Visits</h3>
                    <a href="medical-records.php" class="view-link">View All</a>
                </div>
                
                <?php if ($recent_visits->num_rows > 0): ?>
                    <?php while($visit = $recent_visits->fetch_assoc()): ?>
                        <div class="visit-item">
                            <div class="visit-info">
                                <h4><?php echo htmlspecialchars($visit['department_name']); ?></h4>
                                <p>Dr. <?php echo htmlspecialchars($visit['doctor_name']); ?></p>
                                <span class="visit-date"><?php echo $visit['visit_date']; ?></span>
                            </div>
                            <button class="btn-view" onclick="window.location.href='medical-records.php?appointment=<?php echo $visit['appointment_id']; ?>'">View</button>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 30px; color: var(--gray-text);">
                        <i class="fas fa-history" style="font-size: 2rem; margin-bottom: 10px;"></i>
                        <p>No visit history</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="quick-actions-grid">
            <a href="appointments.php?action=new" class="quick-action-card">
                <i class="fas fa-calendar-plus"></i>
                <span>Book Appointment</span>
            </a>
            <a href="queue-status.php" class="quick-action-card">
                <i class="fas fa-clock"></i>
                <span>Check Queue</span>
            </a>
            <a href="medical-records.php" class="quick-action-card">
                <i class="fas fa-file-medical"></i>
                <span>View Records</span>
            </a>
            <a href="profile.php" class="quick-action-card">
                <i class="fas fa-user-edit"></i>
                <span>Update Profile</span>
            </a>
        </div>
        
        <!-- Hospital Info & Buttons -->
        <div class="hospital-info-section">
            <div class="hospital-info-left">
                <h4>Hôpital de la Renaissance du Tchad</h4>
                <p><i class="fas fa-map-marker-alt" style="color: var(--primary-teal); margin-right: 5px;"></i> N'Djamena, Chad</p>
            </div>
            <div class="hospital-info-right">
                <button class="btn-outline" onclick="enableNotifications()">
                    <i class="fas fa-bell"></i> Enable Notifications
                </button>
                <button class="btn-solid" onclick="window.open('https://maps.google.com/?q=Hôpital+de+la+Renaissance+N+Djamena+Chad', '_blank')">
                    <i class="fas fa-location-dot"></i> Get Directions
                </button>
            </div>
        </div>
    </main>

    <script>
        // Enable notifications
        function enableNotifications() {
            if (Notification.permission === 'granted') {
                alert('Notifications already enabled');
            } else if (Notification.permission !== 'denied') {
                Notification.requestPermission().then(permission => {
                    if (permission === 'granted') {
                        new Notification('Hôpital de la Renaissance', {
                            body: 'You will now receive queue updates!',
                            icon: '../assets/icon.png'
                        });
                    }
                });
            }
        }

        // Auto-refresh queue data every 30 seconds
        setInterval(function() {
            // You can implement AJAX to refresh queue data
            console.log('Refreshing queue data...');
        }, 30000);
    </script>
</body>
</html>