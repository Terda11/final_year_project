<?php
// track.php - Track appointment status with detailed information
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// =============================
// HANDLE APPOINTMENT TRACKING
// =============================
$track_result = null;
$track_error = '';
$queue_position_info = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['track_appointment'])) {
    $track_identifier = trim($_POST['track_identifier'] ?? '');
    $track_appointment_id = trim($_POST['track_appointment_id'] ?? '');
    
    if (empty($track_identifier) || empty($track_appointment_id)) {
        $track_error = "Please provide both identifier (email/phone) and appointment ID";
    } else {
        // Main appointment query with all details
        $query = "SELECT a.*, 
                         u.name as patient_name,
                         u.email,
                         u.phone,
                         u.user_id,
                         doc_user.name as doctor_name,
                         doc_user.email as doctor_email,
                         doc.specialization,
                         doc.consultation_duration,
                         d.name as department_name,
                         d.description as department_description,
                         q.queue_number,
                         q.status as queue_status,
                         q.created_at as queue_created_at,
                         q.updated_at as queue_updated_at,
                         (SELECT COUNT(*) FROM queues q2
                          JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                          WHERE a2.doctor_id = a.doctor_id
                          AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                          AND q2.status = 'Waiting'
                          AND q2.queue_number < q.queue_number) as patients_ahead,
                         (SELECT COUNT(*) FROM queues q2
                          JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                          WHERE a2.doctor_id = a.doctor_id
                          AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                          AND q2.status = 'Completed'
                          AND q2.queue_number < q.queue_number) as patients_served,
                         (SELECT COUNT(*) FROM queues q2
                          JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                          WHERE a2.doctor_id = a.doctor_id
                          AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                          AND q2.status IN ('Waiting', 'In Progress')) as total_waiting
                  FROM appointments a
                  JOIN patients p ON a.patient_id = p.patient_id
                  JOIN users u ON p.user_id = u.user_id
                  JOIN doctors doc ON a.doctor_id = doc.doctor_id
                  JOIN users doc_user ON doc.user_id = doc_user.user_id
                  JOIN departments d ON doc.department_id = d.department_id
                  LEFT JOIN queues q ON a.appointment_id = q.appointment_id
                  WHERE a.appointment_id = ? AND (u.email = ? OR u.phone = ?)";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iss", $track_appointment_id, $track_identifier, $track_identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($appointment = $result->fetch_assoc()) {
            $track_result = $appointment;
            
            // Get all queue positions for this doctor on the same day
            $queue_query = "SELECT q.queue_number, q.status, a.appointment_id, u.name as patient_name,
                                   a.appointment_time, a.symptoms
                            FROM queues q
                            JOIN appointments a ON q.appointment_id = a.appointment_id
                            JOIN patients p ON a.patient_id = p.patient_id
                            JOIN users u ON p.user_id = u.user_id
                            WHERE a.doctor_id = ? 
                            AND DATE(a.appointment_time) = DATE(?)
                            ORDER BY q.queue_number ASC";
            
            $queue_stmt = $conn->prepare($queue_query);
            $queue_stmt->bind_param("is", $track_result['doctor_id'], $track_result['appointment_time']);
            $queue_stmt->execute();
            $queue_position_info = $queue_stmt->get_result();
            
            // Get medical notes for this appointment
            $notes_query = "SELECT mn.*, u.name as doctor_name 
                           FROM medical_notes mn
                           JOIN doctors d ON mn.doctor_id = d.doctor_id
                           JOIN users u ON d.user_id = u.user_id
                           WHERE mn.appointment_id = ?";
            $notes_stmt = $conn->prepare($notes_query);
            $notes_stmt->bind_param("i", $track_result['appointment_id']);
            $notes_stmt->execute();
            $medical_notes = $notes_stmt->get_result();
            $track_result['medical_notes'] = $medical_notes;
            
            // Get prescriptions for this appointment
            $presc_query = "SELECT p.*, m.name as medicine_name, m.dosage_form
                           FROM prescriptions p
                           JOIN medicines m ON p.medicine_id = m.medicine_id
                           WHERE p.appointment_id = ?";
            $presc_stmt = $conn->prepare($presc_query);
            $presc_stmt->bind_param("i", $track_result['appointment_id']);
            $presc_stmt->execute();
            $prescriptions = $presc_stmt->get_result();
            $track_result['prescriptions'] = $prescriptions;
            
            // Get lab tests for this appointment
            $lab_query = "SELECT lt.*, ltc.category_name
                         FROM lab_tests lt
                         JOIN lab_test_categories ltc ON lt.test_category_id = ltc.category_id
                         WHERE lt.appointment_id = ?";
            $lab_stmt = $conn->prepare($lab_query);
            $lab_stmt->bind_param("i", $track_result['appointment_id']);
            $lab_stmt->execute();
            $lab_tests = $lab_stmt->get_result();
            $track_result['lab_tests'] = $lab_tests;
            
            // Get diagnoses for this appointment
            $diag_query = "SELECT * FROM diagnoses WHERE appointment_id = ?";
            $diag_stmt = $conn->prepare($diag_query);
            $diag_stmt->bind_param("i", $track_result['appointment_id']);
            $diag_stmt->execute();
            $diagnoses = $diag_stmt->get_result();
            $track_result['diagnoses'] = $diagnoses;
            
        } else {
            $track_error = "No appointment found with these details";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Appointment · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            line-height: 1.6;
        }

        :root {
            --primary: #2CA6A4;
            --primary-dark: #1f7f7d;
            --primary-light: #4fc7c5;
            --secondary: #8b5cf6;
            --accent: #f59e0b;
            --dark-bg: #0f172a;
            --card-bg: #1e293b;
            --card-border: #334155;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --text-muted: #64748b;
            --success: #10b981;
            --warning: #f59e0b;
            --error: #ef4444;
            --info: #3b82f6;
            --shadow-sm: 0 4px 6px rgba(0, 0, 0, 0.3);
            --shadow-md: 0 10px 15px rgba(0, 0, 0, 0.4);
            --shadow-lg: 0 20px 25px rgba(0, 0, 0, 0.5);
            --glow: 0 0 20px rgba(44, 166, 164, 0.3);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        .header {
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--card-border);
            padding: 1rem 2rem;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-content {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo-icon {
            width: 48px;
            height: 48px;
            background: var(--primary);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: white;
            box-shadow: var(--glow);
        }

        .logo-text h1 {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        .logo-text span {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .nav-links {
            display: flex;
            gap: 2rem;
        }

        .nav-link {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
        }

        .nav-link:hover {
            color: var(--primary);
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1rem;
        }

        .page-header p {
            color: var(--text-secondary);
            font-size: 1.1rem;
            max-width: 600px;
            margin: 0 auto;
        }

        .tracking-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        .card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
        }

        .card-full {
            grid-column: span 2;
        }

        .card-header {
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--card-border);
            padding-bottom: 1rem;
        }

        .card-header h2 {
            color: var(--text-primary);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-header h2 i {
            color: var(--primary);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .form-group label i {
            color: var(--primary);
            margin-right: 0.5rem;
        }

        .form-group input {
            width: 100%;
            padding: 1rem;
            background: #334155;
            border: 1px solid var(--card-border);
            border-radius: 12px;
            color: var(--text-primary);
            font-size: 1rem;
            transition: all 0.3s;
        }

        .form-group input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(44, 166, 164, 0.2);
        }

        .btn {
            padding: 1rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            justify-content: center;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            box-shadow: var(--shadow-sm);
            width: 100%;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--glow);
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--card-border);
            color: var(--text-primary);
        }

        .btn-outline:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .alert {
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--card-border);
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            color: var(--text-secondary);
            font-weight: 500;
        }

        .detail-value {
            color: var(--text-primary);
            font-weight: 600;
        }

        .queue-number {
            font-size: 2rem;
            color: var(--primary);
            font-weight: 700;
        }

        .status-badge {
            padding: 0.25rem 1rem;
            border-radius: 30px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-confirmed, .status-completed {
            background: rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .status-pending, .status-waiting {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
        }

        .status-cancelled {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        .status-in-progress {
            background: rgba(59, 130, 246, 0.2);
            color: #3b82f6;
        }

        .info-box {
            background: #1e293b;
            border-left: 4px solid var(--primary);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }

        .info-box i {
            color: var(--primary);
            margin-right: 0.5rem;
        }

        .queue-list {
            margin-top: 1rem;
        }

        .queue-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem;
            background: #334155;
            border-radius: 12px;
            margin-bottom: 0.5rem;
        }

        .queue-item.current {
            background: rgba(44, 166, 164, 0.2);
            border: 1px solid var(--primary);
        }

        .queue-number-badge {
            font-size: 1.2rem;
            font-weight: 700;
            background: var(--primary);
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }

        .queue-status {
            font-size: 0.8rem;
            padding: 0.2rem 0.6rem;
            border-radius: 20px;
        }

        .medical-section {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--card-border);
        }

        .medical-item {
            background: #334155;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
        }

        .footer {
            background: var(--card-bg);
            border-top: 1px solid var(--card-border);
            padding: 2rem;
            margin-top: 4rem;
            text-align: center;
            color: var(--text-secondary);
        }

        @media (max-width: 1024px) {
            .tracking-grid {
                grid-template-columns: 1fr;
            }
            .card-full {
                grid-column: span 1;
            }
        }

        @media (max-width: 768px) {
            .page-header h1 {
                font-size: 2rem;
            }
            .detail-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-content">
            <div class="logo">
                <div class="logo-icon">
                    <i class="fas fa-hospital"></i>
                </div>
                <div class="logo-text">
                    <h1>Hôpital de la Renaissance</h1>
                    <span>Smart Healthcare System</span>
                </div>
            </div>
            
            <div class="nav-links">
                <a href="index.php" class="nav-link"><i class="fas fa-home"></i> Home</a>
                <a href="appointment.php" class="nav-link"><i class="fas fa-calendar-plus"></i> Book</a>
                <a href="track.php" class="nav-link"><i class="fas fa-search"></i> Track</a>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="page-header">
            <h1>Track Your Appointment</h1>
            <p>Enter your email/phone and appointment ID to check your detailed queue status and medical information</p>
        </div>

        <?php if ($track_error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $track_error; ?>
            </div>
        <?php endif; ?>

        <?php if ($track_result): ?>
            <!-- TRACKING RESULTS -->
            <div class="tracking-grid">
                <!-- LEFT COLUMN: Appointment Details -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-calendar-check"></i> Appointment Details</h2>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label">Appointment ID</span>
                        <span class="detail-value" style="color: var(--primary); font-weight: 700;">#<?php echo $track_result['appointment_id']; ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Patient Name</span>
                        <span class="detail-value"><?php echo htmlspecialchars($track_result['patient_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Email</span>
                        <span class="detail-value"><?php echo htmlspecialchars($track_result['email']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($track_result['phone']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Department</span>
                        <span class="detail-value"><?php echo htmlspecialchars($track_result['department_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Doctor</span>
                        <span class="detail-value">Dr. <?php echo htmlspecialchars($track_result['doctor_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Specialization</span>
                        <span class="detail-value"><?php echo htmlspecialchars($track_result['specialization'] ?? 'General'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Date & Time</span>
                        <span class="detail-value"><?php echo date('l, F j, Y \a\t h:i A', strtotime($track_result['appointment_time'])); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Consultation Duration</span>
                        <span class="detail-value"><?php echo $track_result['consultation_duration']; ?> minutes</span>
                    </div>
                    <?php if ($track_result['queue_number']): ?>
                    <div class="detail-row">
                        <span class="detail-label">Queue Number</span>
                        <span class="detail-value queue-number">#<?php echo str_pad($track_result['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="detail-row">
                        <span class="detail-label">Appointment Status</span>
                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $track_result['status'])); ?>">
                            <?php echo $track_result['status']; ?>
                        </span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Queue Status</span>
                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $track_result['queue_status'] ?? $track_result['status'])); ?>">
                            <?php echo $track_result['queue_status'] ?? $track_result['status']; ?>
                        </span>
                    </div>
                    
                    <?php if ($track_result['symptoms']): ?>
                    <div class="medical-section">
                        <h3><i class="fas fa-notes-medical"></i> Symptoms</h3>
                        <div class="medical-item">
                            <p><?php echo htmlspecialchars($track_result['symptoms']); ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- RIGHT COLUMN: Queue Information -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-chart-line"></i> Queue Status</h2>
                    </div>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>Current Queue Position:</strong>
                        <div style="font-size: 2rem; font-weight: 700; color: var(--primary); margin-top: 0.5rem;">
                            #<?php echo str_pad($track_result['queue_number'] ?? 0, 3, '0', STR_PAD_LEFT); ?>
                        </div>
                        <?php if (isset($track_result['patients_ahead'])): ?>
                        <p style="margin-top: 0.5rem;">
                            <i class="fas fa-users"></i> <?php echo $track_result['patients_ahead']; ?> patients ahead of you
                        </p>
                        <?php endif; ?>
                        <?php if (isset($track_result['patients_served'])): ?>
                        <p>
                            <i class="fas fa-check-circle"></i> <?php echo $track_result['patients_served']; ?> patients already served
                        </p>
                        <?php endif; ?>
                        <?php if (isset($track_result['total_waiting'])): ?>
                        <p>
                            <i class="fas fa-hourglass-half"></i> <?php echo $track_result['total_waiting']; ?> patients waiting in total
                        </p>
                        <?php endif; ?>
                    </div>

                    <div class="info-box" style="border-left-color: var(--warning);">
                        <i class="fas fa-clock"></i>
                        <strong>Estimated Wait Time:</strong>
                        <?php 
                        $wait_time = ($track_result['patients_ahead'] ?? 0) * ($track_result['consultation_duration'] ?? 15);
                        $hours = floor($wait_time / 60);
                        $minutes = $wait_time % 60;
                        ?>
                        <p style="font-size: 1.2rem; margin-top: 0.5rem;">
                            <?php if ($hours > 0): ?>
                                <?php echo $hours; ?> hour(s) and <?php echo $minutes; ?> minutes
                            <?php else: ?>
                                <?php echo $minutes; ?> minutes
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="queue-list">
                        <h3><i class="fas fa-list-ol"></i> Full Queue for Dr. <?php echo htmlspecialchars($track_result['doctor_name']); ?></h3>
                        <p style="color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 1rem;">
                            <?php echo date('l, F j, Y', strtotime($track_result['appointment_time'])); ?>
                        </p>
                        
                        <?php if ($queue_position_info && $queue_position_info->num_rows > 0): ?>
                            <?php while($queue = $queue_position_info->fetch_assoc()): ?>
                                <div class="queue-item <?php echo ($queue['appointment_id'] == $track_result['appointment_id']) ? 'current' : ''; ?>">
                                    <div style="display: flex; align-items: center; gap: 1rem;">
                                        <div class="queue-number-badge">#<?php echo str_pad($queue['queue_number'], 2, '0', STR_PAD_LEFT); ?></div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($queue['patient_name']); ?></strong>
                                            <br>
                                            <small style="color: var(--text-secondary);"><?php echo date('h:i A', strtotime($queue['appointment_time'])); ?></small>
                                        </div>
                                    </div>
                                    <div>
                                        <span class="queue-status status-<?php echo strtolower(str_replace(' ', '-', $queue['status'])); ?>">
                                            <?php 
                                            $status_icon = '';
                                            if ($queue['status'] == 'Completed') $status_icon = '<i class="fas fa-check"></i> ';
                                            elseif ($queue['status'] == 'Waiting') $status_icon = '<i class="fas fa-clock"></i> ';
                                            elseif ($queue['status'] == 'In Progress') $status_icon = '<i class="fas fa-stethoscope"></i> ';
                                            echo $status_icon . $queue['status'];
                                            ?>
                                        </span>
                                        <?php if ($queue['appointment_id'] == $track_result['appointment_id']): ?>
                                            <span class="status-badge status-confirmed" style="margin-left: 0.5rem;">YOU</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p style="color: var(--text-secondary); text-align: center; padding: 2rem;">No queue information available</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- MEDICAL INFORMATION SECTION (Full Width) -->
                <?php if ($track_result['diagnoses'] && $track_result['diagnoses']->num_rows > 0): ?>
                <div class="card card-full">
                    <div class="card-header">
                        <h2><i class="fas fa-stethoscope"></i> Diagnoses</h2>
                    </div>
                    <?php while($diagnosis = $track_result['diagnoses']->fetch_assoc()): ?>
                        <div class="medical-item">
                            <strong><?php echo htmlspecialchars($diagnosis['diagnosis_title']); ?></strong>
                            <p style="margin-top: 0.5rem; color: var(--text-secondary);"><?php echo htmlspecialchars($diagnosis['description'] ?? 'No description'); ?></p>
                            <small style="color: var(--text-muted);">Recorded: <?php echo date('M d, Y', strtotime($diagnosis['created_at'])); ?></small>
                        </div>
                    <?php endwhile; ?>
                </div>
                <?php endif; ?>

                <?php if ($track_result['prescriptions'] && $track_result['prescriptions']->num_rows > 0): ?>
                <div class="card card-full">
                    <div class="card-header">
                        <h2><i class="fas fa-prescription-bottle"></i> Prescriptions</h2>
                    </div>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="border-bottom: 1px solid var(--card-border);">
                                    <th style="text-align: left; padding: 0.75rem;">Medicine</th>
                                    <th style="text-align: left; padding: 0.75rem;">Dosage</th>
                                    <th style="text-align: left; padding: 0.75rem;">Frequency</th>
                                    <th style="text-align: left; padding: 0.75rem;">Duration</th>
                                    <th style="text-align: left; padding: 0.75rem;">Instructions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($presc = $track_result['prescriptions']->fetch_assoc()): ?>
                                    <tr style="border-bottom: 1px solid var(--card-border);">
                                        <td style="padding: 0.75rem;"><?php echo htmlspecialchars($presc['medicine_name']); ?><br><small><?php echo $presc['dosage_form']; ?></small></td>
                                        <td style="padding: 0.75rem;"><?php echo htmlspecialchars($presc['dosage']); ?></td>
                                        <td style="padding: 0.75rem;"><?php echo htmlspecialchars($presc['frequency']); ?></td>
                                        <td style="padding: 0.75rem;"><?php echo $presc['duration']; ?> days</td>
                                        <td style="padding: 0.75rem;"><?php echo htmlspecialchars($presc['instructions'] ?? '-'); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($track_result['lab_tests'] && $track_result['lab_tests']->num_rows > 0): ?>
                <div class="card card-full">
                    <div class="card-header">
                        <h2><i class="fas fa-flask"></i> Lab Tests</h2>
                    </div>
                    <?php while($lab = $track_result['lab_tests']->fetch_assoc()): ?>
                        <div class="medical-item">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <strong><?php echo htmlspecialchars($lab['test_name']); ?></strong>
                                <span class="status-badge status-<?php echo strtolower($lab['status']); ?>"><?php echo $lab['status']; ?></span>
                            </div>
                            <p style="margin-top: 0.5rem;"><strong>Category:</strong> <?php echo htmlspecialchars($lab['category_name']); ?></p>
                            <?php if ($lab['result_value']): ?>
                                <p><strong>Result:</strong> <?php echo htmlspecialchars($lab['result_value']); ?></p>
                            <?php endif; ?>
                            <?php if ($lab['normal_range']): ?>
                                <p><strong>Normal Range:</strong> <?php echo htmlspecialchars($lab['normal_range']); ?></p>
                            <?php endif; ?>
                            <?php if ($lab['notes']): ?>
                                <p><strong>Notes:</strong> <?php echo htmlspecialchars($lab['notes']); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                </div>
                <?php endif; ?>

                <?php if ($track_result['medical_notes'] && $track_result['medical_notes']->num_rows > 0): ?>
                <div class="card card-full">
                    <div class="card-header">
                        <h2><i class="fas fa-file-alt"></i> Medical Notes</h2>
                    </div>
                    <?php while($note = $track_result['medical_notes']->fetch_assoc()): ?>
                        <div class="medical-item">
                            <p><?php echo htmlspecialchars($note['notes']); ?></p>
                            <small style="color: var(--text-muted); margin-top: 0.5rem; display: block;">
                                <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($note['doctor_name']); ?> · 
                                <?php echo date('M d, Y h:i A', strtotime($note['created_at'])); ?>
                            </small>
                        </div>
                    <?php endwhile; ?>
                </div>
                <?php endif; ?>

                <div class="card card-full">
                    <div class="card-header">
                        <h2><i class="fas fa-info-circle"></i> What to Do Next</h2>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <div class="info-box" style="margin-bottom: 0;">
                            <i class="fas fa-clock"></i>
                            <strong>Arrive Early</strong>
                            <p style="margin-top: 0.5rem; font-size: 0.9rem;">Please arrive 15 minutes before your scheduled time</p>
                        </div>
                        <div class="info-box" style="margin-bottom: 0;">
                            <i class="fas fa-id-card"></i>
                            <strong>Bring ID</strong>
                            <p style="margin-top: 0.5rem; font-size: 0.9rem;">Bring your ID and appointment confirmation</p>
                        </div>
                        <div class="info-box" style="margin-bottom: 0;">
                            <i class="fas fa-qrcode"></i>
                            <strong>Check-in</strong>
                            <p style="margin-top: 0.5rem; font-size: 0.9rem;">Check-in at reception with your queue number</p>
                        </div>
                        <div class="info-box" style="margin-bottom: 0;">
                            <i class="fas fa-tv"></i>
                            <strong>Watch Display</strong>
                            <p style="margin-top: 0.5rem; font-size: 0.9rem;">Watch the digital display for your turn</p>
                        </div>
                    </div>
                    
                    <div style="margin-top: 1.5rem; text-align: center;">
                        <a href="track.php" class="btn btn-outline">
                            <i class="fas fa-search"></i> Track Another Appointment
                        </a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- TRACKING FORM -->
            <div class="card" style="max-width: 800px; margin: 0 auto;">
                <div class="card-header">
                    <h2><i class="fas fa-search" style="color: var(--primary);"></i> Appointment Tracker</h2>
                    <p>Check your appointment status, queue position, and medical information</p>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="track_appointment" value="1">
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>Need help?</strong> Use the email or phone number you provided when booking, along with your appointment ID to check your complete appointment details including diagnoses, prescriptions, and lab results.
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email or Phone Number</label>
                        <input type="text" name="track_identifier" placeholder="Enter your email address or phone number" required>
                        <small style="color: var(--text-muted);">Use the same contact info you provided during booking</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-ticket-alt"></i> Appointment ID</label>
                        <input type="text" name="track_appointment_id" placeholder="Enter your appointment ID (e.g., 123)" required>
                        <small style="color: var(--text-muted);">Found in your confirmation email</small>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Track Appointment
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </main>

    <footer class="footer">
        <p>© 2026 Hôpital de la Renaissance · Smart Queue System</p>
        <p style="font-size: 0.8rem; margin-top: 0.5rem;">Track your queue status and medical information in real-time</p>
    </footer>

    <script>
        // Smooth scroll for navigation
        document.querySelectorAll('.nav-link').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                const href = this.getAttribute('href');
                if (href && href.startsWith('#')) {
                    e.preventDefault();
                    const target = document.querySelector(href);
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                }
            });
        });
    </script>
</body>
</html>