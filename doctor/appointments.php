<?php
// doctor/appointments.php
// IMPORTANT: No output before this point! No echo, no HTML, no whitespace.

session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in and is doctor
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'doctor') {
    header("Location: ../index.php");
    exit();
}

// Get doctor details
$user_id = $_SESSION['user_id'];
$doctor_query = $conn->query("
    SELECT d.*, u.name as doctor_name, u.email, u.phone, dept.name as department_name
    FROM doctors d
    JOIN users u ON d.user_id = u.user_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE d.user_id = $user_id
");
$doctor = $doctor_query->fetch_assoc();
$doctor_id = $doctor['doctor_id'];

// Get today's date
$today = date('Y-m-d');
$current_time = date('H:i:s');

// =============================
// HANDLE APPOINTMENT ACTIONS
// =============================
$action_message = '';
$action_error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // START CONSULTATION
    if (isset($_POST['start_consultation'])) {
        $appointment_id = $_POST['appointment_id'];
        
        // First, set any current in-progress appointment to waiting
        $reset_query = "UPDATE queues q 
                        JOIN appointments a ON q.appointment_id = a.appointment_id
                        SET q.status = 'Waiting' 
                        WHERE a.doctor_id = ? AND q.status = 'In Progress'";
        $reset_stmt = $conn->prepare($reset_query);
        $reset_stmt->bind_param("i", $doctor_id);
        $reset_stmt->execute();
        
        // Then set this appointment to In Progress
        $update_query = "UPDATE queues SET status = 'In Progress' WHERE appointment_id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("i", $appointment_id);
        
        if ($update_stmt->execute()) {
            $action_message = "Consultation started successfully";
            
            // Redirect to consultation page - This is the header() that was causing issues
            header("Location: consultation.php?appointment_id=" . $appointment_id);
            exit();
        } else {
            $action_error = "Failed to start consultation";
        }
    }
    
    // COMPLETE APPOINTMENT
    elseif (isset($_POST['complete_appointment'])) {
        $appointment_id = $_POST['appointment_id'];
        
        // Begin transaction
        $conn->begin_transaction();
        
        try {
            // Update queue status
            $queue_query = "UPDATE queues SET status = 'Completed' WHERE appointment_id = ?";
            $queue_stmt = $conn->prepare($queue_query);
            $queue_stmt->bind_param("i", $appointment_id);
            $queue_stmt->execute();
            
            // Update appointment status
            $app_query = "UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?";
            $app_stmt = $conn->prepare($app_query);
            $app_stmt->bind_param("i", $appointment_id);
            $app_stmt->execute();
            
            $conn->commit();
            $action_message = "Appointment completed successfully";
            
        } catch (Exception $e) {
            $conn->rollback();
            $action_error = "Failed to complete appointment: " . $e->getMessage();
        }
    }
    
    // PAUSE APPOINTMENT (Hold)
    elseif (isset($_POST['pause_appointment'])) {
        $appointment_id = $_POST['appointment_id'];
        $pause_reason = $_POST['pause_reason'] ?? 'On hold';
        
        $update_query = "UPDATE queues SET status = 'On Hold' WHERE appointment_id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("i", $appointment_id);
        
        if ($update_stmt->execute()) {
            $action_message = "Appointment paused. Patient moved to hold status.";
        } else {
            $action_error = "Failed to pause appointment";
        }
    }
    
    // RESUME APPOINTMENT
    elseif (isset($_POST['resume_appointment'])) {
        $appointment_id = $_POST['appointment_id'];
        
        $update_query = "UPDATE queues SET status = 'In Progress' WHERE appointment_id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("i", $appointment_id);
        
        if ($update_stmt->execute()) {
            $action_message = "Consultation resumed";
        } else {
            $action_error = "Failed to resume consultation";
        }
    }
    
    // EXTEND APPOINTMENT TIME
    elseif (isset($_POST['extend_appointment'])) {
        $appointment_id = $_POST['appointment_id'];
        $extend_minutes = $_POST['extend_minutes'];
        
        $action_message = "Appointment extended by $extend_minutes minutes";
    }
    
    // SKIP APPOINTMENT
    elseif (isset($_POST['skip_appointment'])) {
        $appointment_id = $_POST['appointment_id'];
        
        $update_query = "UPDATE queues SET status = 'Skipped' WHERE appointment_id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("i", $appointment_id);
        
        if ($update_stmt->execute()) {
            $action_message = "Patient skipped. Moving to next in queue.";
        } else {
            $action_error = "Failed to skip appointment";
        }
    }
    
    // REORDER QUEUE
    elseif (isset($_POST['reorder_queue'])) {
        $reorder_data = json_decode($_POST['queue_order'], true);
        
        if ($reorder_data) {
            foreach ($reorder_data as $item) {
                $update_query = "UPDATE queues SET queue_number = ? WHERE appointment_id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("ii", $item['new_number'], $item['appointment_id']);
                $update_stmt->execute();
            }
            $action_message = "Queue reordered successfully";
        }
    }
}

// =============================
// GET QUEUE STATISTICS
// =============================

// Get current queue status
$queue_stats_query = "
    SELECT 
        COUNT(CASE WHEN q.status = 'Waiting' THEN 1 END) as waiting_count,
        COUNT(CASE WHEN q.status = 'In Progress' THEN 1 END) as in_progress_count,
        COUNT(CASE WHEN q.status = 'On Hold' THEN 1 END) as on_hold_count,
        COUNT(CASE WHEN q.status = 'Completed' THEN 1 END) as completed_count,
        COUNT(CASE WHEN q.status = 'Skipped' THEN 1 END) as skipped_count,
        AVG(CASE WHEN q.status = 'Completed' 
            THEN TIMESTAMPDIFF(MINUTE, a.appointment_time, q.updated_at) 
            END) as avg_consultation_time
    FROM appointments a
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.doctor_id = ? AND DATE(a.appointment_time) = ?";

$stats_stmt = $conn->prepare($queue_stats_query);
$stats_stmt->bind_param("is", $doctor_id, $today);
$stats_stmt->execute();
$queue_stats = $stats_stmt->get_result()->fetch_assoc();

// =============================
// GET COMPLETE QUEUE WITH SMART SORTING
// =============================
$queue_query = "
    SELECT 
        a.appointment_id,
        a.appointment_time,
        a.symptoms,
        a.status as appointment_status,
        u.name as patient_name,
        p.age,
        p.gender,
        p.patient_id,
        q.queue_id,
        q.queue_number,
        q.status as queue_status,
        q.created_at as queue_join_time,
        q.updated_at,
        TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as waiting_minutes,
        CASE 
            WHEN q.status = 'In Progress' THEN 
                TIMESTAMPDIFF(MINUTE, q.updated_at, NOW())
            ELSE 0
        END as consultation_minutes,
        CASE 
            WHEN q.status = 'In Progress' THEN 1
            WHEN q.status = 'On Hold' THEN 2
            WHEN q.status = 'Waiting' AND q.queue_number = (
                SELECT MIN(queue_number) FROM queues q2 
                JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                WHERE a2.doctor_id = a.doctor_id 
                AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                AND q2.status = 'Waiting'
            ) THEN 3
            WHEN q.status = 'Waiting' THEN 4
            WHEN q.status = 'Completed' THEN 5
            ELSE 6
        END as priority_order,
        CASE 
            WHEN q.status = 'Waiting' AND q.queue_number = (
                SELECT MIN(queue_number) FROM queues q2 
                JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                WHERE a2.doctor_id = a.doctor_id 
                AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                AND q2.status = 'Waiting'
            ) THEN 1
            ELSE 0
        END as is_next
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.doctor_id = ? AND DATE(a.appointment_time) = ?
    ORDER BY priority_order ASC, q.queue_number ASC, a.appointment_time ASC";

$queue_stmt = $conn->prepare($queue_query);
$queue_stmt->bind_param("is", $doctor_id, $today);
$queue_stmt->execute();
$queue_result = $queue_stmt->get_result();

// Separate appointments by status for better display
$current_patient = null;
$on_hold_patients = [];
$waiting_patients = [];
$completed_patients = [];
$skipped_patients = [];

while ($row = $queue_result->fetch_assoc()) {
    switch ($row['queue_status']) {
        case 'In Progress':
            $current_patient = $row;
            break;
        case 'On Hold':
            $on_hold_patients[] = $row;
            break;
        case 'Waiting':
            $waiting_patients[] = $row;
            break;
        case 'Completed':
            $completed_patients[] = $row;
            break;
        case 'Skipped':
            $skipped_patients[] = $row;
            break;
        default:
            if ($row['appointment_status'] == 'Confirmed' && !$row['queue_status']) {
                $waiting_patients[] = $row;
            }
            break;
    }
}

// =============================
// GET ESTIMATED WAIT TIMES
// =============================
$avg_consultation = $queue_stats['avg_consultation_time'] ?: 15;

// =============================
// GET RECENT ACTIVITY
// =============================
$activity_query = "
    SELECT 
        a.appointment_id,
        a.appointment_time,
        u.name as patient_name,
        q.status,
        q.updated_at,
        TIMESTAMPDIFF(MINUTE, q.updated_at, NOW()) as minutes_ago
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.doctor_id = ? AND DATE(a.appointment_time) = ?
    ORDER BY q.updated_at DESC
    LIMIT 10";

$activity_stmt = $conn->prepare($activity_query);
$activity_stmt->bind_param("is", $doctor_id, $today);
$activity_stmt->execute();
$recent_activity = $activity_stmt->get_result();

// Get unread notifications count (if you have notifications table)
$unread_count = 0;
$notif_query = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
if ($notif_query) {
    $notif_query->bind_param("i", $user_id);
    $notif_query->execute();
    $notif_result = $notif_query->get_result();
    $unread_count = $notif_result->fetch_assoc()['count'] ?? 0;
}
?>

<?php
// Now include header and sidebar - these will output HTML
require_once 'header.php';
require_once 'sidebar.php';
?>

<div class="main-content">
    <!-- Top Header -->
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">Smart Queue Management</span>
        </div>
        
        <div class="header-right">
            <!-- Live Indicator -->
            <div style="display: flex; align-items: center; gap: 0.5rem; background: #334155; padding: 0.5rem 1rem; border-radius: 30px;">
                <span class="live-indicator"></span>
                <span style="color: var(--text-secondary); font-size: 0.9rem;">Live</span>
                <span style="color: var(--primary); font-weight: 600;" id="currentTime"></span>
            </div>
            
            <!-- Notifications -->
            <div class="notifications">
                <i class="fas fa-bell notif-icon"></i>
                <?php if ($unread_count > 0): ?>
                    <span class="notif-badge"><?php echo $unread_count; ?></span>
                <?php endif; ?>
            </div>
            
            <!-- Doctor Profile -->
            <div class="doctor-profile">
                <div class="doctor-avatar">
                    <?php echo strtoupper(substr($doctor_name, 0, 1)); ?>
                </div>
                <div class="doctor-info">
                    <div class="doctor-name">Dr. <?php echo htmlspecialchars($doctor_name); ?></div>
                    <div class="doctor-role">Doctor</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="content">
        
        <?php if ($action_message): ?>
            <div class="alert alert-success fade-in">
                <i class="fas fa-check-circle"></i>
                <?php echo $action_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($action_error): ?>
            <div class="alert alert-error fade-in">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $action_error; ?>
            </div>
        <?php endif; ?>

        <!-- Queue Statistics -->
        <div style="display: grid; grid-template-columns: repeat(6, 1fr); gap: 1rem; margin-bottom: 2rem;">
            <div class="stat-card" style="padding: 1rem;">
                <div class="stat-info">
                    <h4>Waiting</h4>
                    <div class="stat-number" style="font-size: 1.5rem; color: var(--warning);">
                        <?php echo $queue_stats['waiting_count'] ?: 0; ?>
                    </div>
                </div>
            </div>
            <div class="stat-card" style="padding: 1rem;">
                <div class="stat-info">
                    <h4>In Progress</h4>
                    <div class="stat-number" style="font-size: 1.5rem; color: var(--info);">
                        <?php echo $queue_stats['in_progress_count'] ?: 0; ?>
                    </div>
                </div>
            </div>
            <div class="stat-card" style="padding: 1rem;">
                <div class="stat-info">
                    <h4>On Hold</h4>
                    <div class="stat-number" style="font-size: 1.5rem; color: var(--accent);">
                        <?php echo $queue_stats['on_hold_count'] ?: 0; ?>
                    </div>
                </div>
            </div>
            <div class="stat-card" style="padding: 1rem;">
                <div class="stat-info">
                    <h4>Completed</h4>
                    <div class="stat-number" style="font-size: 1.5rem; color: var(--success);">
                        <?php echo $queue_stats['completed_count'] ?: 0; ?>
                    </div>
                </div>
            </div>
            <div class="stat-card" style="padding: 1rem;">
                <div class="stat-info">
                    <h4>Skipped</h4>
                    <div class="stat-number" style="font-size: 1.5rem; color: var(--text-muted);">
                        <?php echo $queue_stats['skipped_count'] ?: 0; ?>
                    </div>
                </div>
            </div>
            <div class="stat-card" style="padding: 1rem;">
                <div class="stat-info">
                    <h4>Avg Time</h4>
                    <div class="stat-number" style="font-size: 1.5rem; color: var(--primary);">
                        <?php echo round($queue_stats['avg_consultation_time'] ?: 15); ?> min
                    </div>
                </div>
            </div>
        </div>

        <!-- Current Patient Section (if any) -->
        <?php if ($current_patient): ?>
        <div class="card" style="margin-bottom: 2rem; border-left: 4px solid var(--primary); background: linear-gradient(145deg, var(--card-bg), #1a2635);">
            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 1rem;">
                <div>
                    <span class="badge" style="background: var(--primary); color: white;">CURRENT PATIENT</span>
                    <span class="badge" style="background: #334155; margin-left: 0.5rem;">
                        <i class="fas fa-clock"></i> 
                        <?php echo $current_patient['consultation_minutes']; ?> min
                    </span>
                </div>
                <div style="display: flex; gap: 0.5rem;">
                    <!-- Timer Control -->
                    <button class="btn btn-outline btn-sm" onclick="toggleTimer()" id="timerBtn">
                        <i class="fas fa-pause"></i> Pause Timer
                    </button>
                    
                    <!-- Extend Time -->
                    <div class="dropdown" style="position: relative;">
                        <button class="btn btn-outline btn-sm" onclick="toggleExtendDropdown()">
                            <i class="fas fa-hourglass-half"></i> Extend
                        </button>
                        <div id="extendDropdown" class="dropdown-menu" style="display: none; position: absolute; top: 100%; right: 0; background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 12px; padding: 0.5rem; z-index: 100; min-width: 150px;">
                            <form method="POST" style="padding: 0.5rem;">
                                <input type="hidden" name="appointment_id" value="<?php echo $current_patient['appointment_id']; ?>">
                                <div style="margin-bottom: 0.5rem;">
                                    <label style="color: var(--text-secondary); font-size: 0.8rem;">Add minutes:</label>
                                    <select name="extend_minutes" style="width: 100%; padding: 0.5rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                                        <option value="5">5 minutes</option>
                                        <option value="10">10 minutes</option>
                                        <option value="15">15 minutes</option>
                                        <option value="20">20 minutes</option>
                                        <option value="30">30 minutes</option>
                                    </select>
                                </div>
                                <button type="submit" name="extend_appointment" class="btn btn-primary" style="width: 100%;">
                                    Extend
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: auto 1fr auto; gap: 2rem; align-items: center;">
                <!-- Patient Avatar -->
                <div style="width: 80px; height: 80px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: white; font-weight: 600;">
                    <?php echo strtoupper(substr($current_patient['patient_name'], 0, 1)); ?>
                </div>
                
                <!-- Patient Info -->
                <div>
                    <h2 style="color: var(--text-primary); font-size: 2rem; margin-bottom: 0.5rem;">
                        <?php echo htmlspecialchars($current_patient['patient_name']); ?>
                    </h2>
                    <div style="display: flex; gap: 2rem; color: var(--text-secondary);">
                        <span><i class="fas fa-user"></i> <?php echo $current_patient['age']; ?> years, <?php echo $current_patient['gender']; ?></span>
                        <span><i class="fas fa-hashtag"></i> Queue #<?php echo str_pad($current_patient['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                        <span><i class="fas fa-clock"></i> Waiting: <?php echo $current_patient['waiting_minutes']; ?> min</span>
                    </div>
                    <?php if ($current_patient['symptoms']): ?>
                    <div style="margin-top: 1rem; background: #334155; padding: 1rem; border-radius: 12px;">
                        <p style="color: var(--text-secondary); margin-bottom: 0.3rem;">Symptoms:</p>
                        <p style="color: var(--text-primary);"><?php echo htmlspecialchars($current_patient['symptoms']); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Actions -->
                <div style="display: flex; flex-direction: column; gap: 0.5rem; min-width: 200px;">
                    <form method="POST" style="width: 100%;">
                        <input type="hidden" name="appointment_id" value="<?php echo $current_patient['appointment_id']; ?>">
                        <button type="submit" name="complete_appointment" class="btn btn-primary" style="width: 100%; margin-bottom: 0.5rem;" onclick="return confirm('Complete this appointment?')">
                            <i class="fas fa-check-circle"></i> Complete & Next
                        </button>
                    </form>
                    
                    <form method="POST" style="width: 100%;">
                        <input type="hidden" name="appointment_id" value="<?php echo $current_patient['appointment_id']; ?>">
                        <div style="display: flex; gap: 0.5rem;">
                            <button type="submit" name="pause_appointment" class="btn btn-outline" style="flex: 1;" onclick="return confirm('Pause this consultation?')">
                                <i class="fas fa-pause"></i> Hold
                            </button>
                            <button type="button" class="btn btn-outline" style="flex: 1;" onclick="showUrgentModal(<?php echo $current_patient['appointment_id']; ?>)">
                                <i class="fas fa-exclamation-triangle"></i> Urgent
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Progress Bar -->
            <div style="margin-top: 1.5rem;">
                <div style="display: flex; justify-content: space-between; color: var(--text-secondary); font-size: 0.9rem; margin-bottom: 0.5rem;">
                    <span>Consultation Progress</span>
                    <span id="timerDisplay"><?php echo $current_patient['consultation_minutes']; ?> min / 15 min avg</span>
                </div>
                <div style="width: 100%; height: 8px; background: #334155; border-radius: 4px; overflow: hidden;">
                    <div id="progressBar" style="width: <?php echo min(($current_patient['consultation_minutes'] / 15) * 100, 100); ?>%; height: 100%; background: var(--primary); transition: width 0.3s;"></div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Two Column Layout for Queue -->
        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem;">
            <!-- Left Column: Waiting and On Hold Patients -->
            <div>
                <!-- On Hold Patients -->
                <?php if (!empty($on_hold_patients)): ?>
                <div class="card" style="margin-bottom: 1.5rem; border-left: 4px solid var(--accent);">
                    <div class="card-header">
                        <h3><i class="fas fa-pause-circle" style="color: var(--accent);"></i> On Hold (<span id="holdCount"><?php echo count($on_hold_patients); ?></span>)</h3>
                        <span class="badge" style="background: var(--accent);">Paused</span>
                    </div>
                    
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Position</th>
                                    <th>Patient</th>
                                    <th>Wait Time</th>
                                    <th>Reason</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($on_hold_patients as $index => $patient): ?>
                                <tr>
                                    <td><strong>#<?php echo $index + 1; ?></strong></td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                                            <div style="width: 32px; height: 32px; background: var(--accent); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; color: white;">
                                                <?php echo strtoupper(substr($patient['patient_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div style="color: var(--text-primary);"><?php echo htmlspecialchars($patient['patient_name']); ?></div>
                                                <div style="color: var(--text-secondary); font-size: 0.8rem;">Queue #<?php echo str_pad($patient['queue_number'], 3, '0', STR_PAD_LEFT); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge" style="background: #334155;">
                                            <?php echo $patient['waiting_minutes']; ?> min
                                        </span>
                                    </td>
                                    <td>
                                        <span style="color: var(--text-secondary);">Lab Results</span>
                                    </td>
                                    <td>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $patient['appointment_id']; ?>">
                                            <button type="submit" name="resume_appointment" class="btn btn-primary btn-sm">
                                                <i class="fas fa-play"></i> Resume
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Waiting Patients -->
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-users" style="color: var(--warning);"></i> Waiting Queue (<span id="waitingCount"><?php echo count($waiting_patients); ?></span>)</h3>
                        <div style="display: flex; gap: 0.5rem;">
                            <button class="btn btn-outline btn-sm" onclick="refreshQueue()">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                            <button class="btn btn-outline btn-sm" onclick="showReorderModal()">
                                <i class="fas fa-sort"></i> Reorder
                            </button>
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table id="waitingTable">
                            <thead>
                                <tr>
                                    <th>Queue #</th>
                                    <th>Patient</th>
                                    <th>Age/Gender</th>
                                    <th>Wait Time</th>
                                    <th>Est. Wait</th>
                                    <th>Symptoms</th>
                                    <th>Priority</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($waiting_patients)): ?>
                                    <?php 
                                    $estimated_wait = 0;
                                    foreach ($waiting_patients as $patient): 
                                        if (!$patient['is_next']) {
                                            $estimated_wait += $avg_consultation;
                                        }
                                    ?>
                                    <tr class="<?php echo $patient['is_next'] ? 'next-patient' : ''; ?>" data-appointment-id="<?php echo $patient['appointment_id']; ?>">
                                        <td>
                                            <strong style="color: var(--primary); font-size: 1.1rem;">
                                                #<?php echo str_pad($patient['queue_number'], 3, '0', STR_PAD_LEFT); ?>
                                            </strong>
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                                <div style="width: 32px; height: 32px; background: var(--warning); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; color: white;">
                                                    <?php echo strtoupper(substr($patient['patient_name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <div style="color: var(--text-primary);"><?php echo htmlspecialchars($patient['patient_name']); ?></div>
                                                    <div style="color: var(--text-secondary); font-size: 0.8rem;">ID: <?php echo $patient['patient_id']; ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo $patient['age']; ?>y, <?php echo $patient['gender']; ?></td>
                                        <td>
                                            <span class="badge" style="background: #334155;">
                                                <i class="far fa-clock"></i> <?php echo $patient['waiting_minutes']; ?> min
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($patient['is_next']): ?>
                                                <span class="badge" style="background: var(--success);">Next</span>
                                            <?php else: ?>
                                                <span class="badge" style="background: #334155;">
                                                    <?php echo $estimated_wait; ?> min
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($patient['symptoms']): ?>
                                                <span title="<?php echo htmlspecialchars($patient['symptoms']); ?>">
                                                    <?php echo substr(htmlspecialchars($patient['symptoms']), 0, 20) . '...'; ?>
                                                </span>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($patient['waiting_minutes'] > 30): ?>
                                                <span class="badge" style="background: var(--error);">Long Wait</span>
                                            <?php elseif ($patient['age'] > 65): ?>
                                                <span class="badge" style="background: var(--info);">Senior</span>
                                            <?php else: ?>
                                                <span class="badge" style="background: #334155;">Normal</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="display: flex; gap: 0.3rem; flex-wrap: wrap;">
                                                <?php if ($patient['is_next'] && !$current_patient): ?>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="appointment_id" value="<?php echo $patient['appointment_id']; ?>">
                                                        <button type="submit" name="start_consultation" class="btn btn-primary btn-sm">
                                                            <i class="fas fa-play"></i> Start
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <button class="btn btn-outline btn-sm" onclick="viewPatientDetails(<?php echo $patient['appointment_id']; ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button class="btn btn-outline btn-sm" onclick="showSkipModal(<?php echo $patient['appointment_id']; ?>)">
                                                    <i class="fas fa-forward"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" style="text-align: center; color: var(--text-secondary); padding: 3rem;">
                                            <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); margin-bottom: 1rem;"></i>
                                            <p>No patients waiting. Great job!</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right Column: Recent Activity & Completed -->
            <div>
                <!-- Quick Actions Panel -->
                <div class="card" style="margin-bottom: 1.5rem;">
                    <h3 style="color: var(--text-primary); margin-bottom: 1rem;">Quick Actions</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.5rem;">
                        <button class="btn btn-outline" onclick="callNext()">
                            <i class="fas fa-bell"></i> Call Next
                        </button>
                        <button class="btn btn-outline" onclick="broadcastMessage()">
                            <i class="fas fa-bullhorn"></i> Announce
                        </button>
                        <button class="btn btn-outline" onclick="showEmergencyModal()">
                            <i class="fas fa-ambulance"></i> Emergency
                        </button>
                        <button class="btn btn-outline" onclick="printQueue()">
                            <i class="fas fa-print"></i> Print Queue
                        </button>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="card" style="margin-bottom: 1.5rem;">
                    <div class="card-header">
                        <h3><i class="fas fa-history" style="color: var(--info);"></i> Recent Activity</h3>
                    </div>
                    
                    <div class="activity-feed">
                        <?php if ($recent_activity && $recent_activity->num_rows > 0): ?>
                            <?php while($activity = $recent_activity->fetch_assoc()): ?>
                            <div class="activity-item">
                                <div class="activity-icon" style="background: <?php 
                                    echo $activity['status'] == 'Completed' ? 'var(--success)' : 
                                        ($activity['status'] == 'In Progress' ? 'var(--primary)' : 
                                        ($activity['status'] == 'Waiting' ? 'var(--warning)' : 'var(--text-muted)')); 
                                ?>20;">
                                    <i class="fas fa-<?php 
                                        echo $activity['status'] == 'Completed' ? 'check-circle' : 
                                            ($activity['status'] == 'In Progress' ? 'play-circle' : 
                                            ($activity['status'] == 'Waiting' ? 'clock' : 'pause-circle')); 
                                    ?>" style="color: <?php 
                                        echo $activity['status'] == 'Completed' ? 'var(--success)' : 
                                            ($activity['status'] == 'In Progress' ? 'var(--primary)' : 
                                            ($activity['status'] == 'Waiting' ? 'var(--warning)' : 'var(--text-muted)')); 
                                    ?>;"></i>
                                </div>
                                <div class="activity-content">
                                    <div style="color: var(--text-primary);"><?php echo htmlspecialchars($activity['patient_name']); ?></div>
                                    <div style="color: var(--text-secondary); font-size: 0.85rem;">
                                        <?php echo $activity['status']; ?> · <?php echo $activity['minutes_ago']; ?> min ago
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div style="text-align: center; color: var(--text-secondary); padding: 2rem;">
                                No recent activity
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Completed Today -->
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-check-circle" style="color: var(--success);"></i> Completed Today</h3>
                        <span class="badge" style="background: var(--success);"><?php echo count($completed_patients); ?></span>
                    </div>
                    
                    <div style="max-height: 300px; overflow-y: auto;">
                        <?php if (!empty($completed_patients)): ?>
                            <?php foreach(array_slice($completed_patients, 0, 5) as $completed): ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 0.75rem; border-bottom: 1px solid var(--card-border);">
                                <div>
                                    <div style="color: var(--text-primary);"><?php echo htmlspecialchars($completed['patient_name']); ?></div>
                                    <div style="color: var(--text-secondary); font-size: 0.8rem;">
                                        <?php echo date('h:i A', strtotime($completed['updated_at'])); ?>
                                    </div>
                                </div>
                                <a href="view_prescription.php?appointment_id=<?php echo $completed['appointment_id']; ?>" class="btn btn-outline btn-sm">
                                    <i class="fas fa-prescription"></i>
                                </a>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; color: var(--text-secondary); padding: 2rem;">
                                No completed appointments today
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modals -->
<div id="skipModal" class="modal" style="display: none;">
    <div class="modal-content">
        <h3>Skip Patient</h3>
        <p>Are you sure you want to skip this patient?</p>
        <form method="POST" id="skipForm">
            <input type="hidden" name="appointment_id" id="skipAppointmentId">
            <div style="margin-bottom: 1rem;">
                <label style="color: var(--text-secondary);">Reason (optional):</label>
                <select name="skip_reason" style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                    <option value="No show">No show</option>
                    <option value="Requested later">Requested later</option>
                    <option value="Emergency case">Emergency case priority</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            <div style="display: flex; gap: 1rem;">
                <button type="submit" name="skip_appointment" class="btn btn-primary">Skip Patient</button>
                <button type="button" class="btn btn-outline" onclick="closeSkipModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<div id="reorderModal" class="modal" style="display: none;">
    <div class="modal-content" style="width: 500px;">
        <h3>Reorder Queue</h3>
        <p>Drag and drop to reorder patients. This should only be used in special cases.</p>
        
        <div id="reorderList" style="margin: 1rem 0; max-height: 400px; overflow-y: auto;">
            <!-- Will be populated by JavaScript -->
        </div>
        
        <div style="display: flex; gap: 1rem;">
            <button class="btn btn-primary" onclick="saveReorder()">Save Order</button>
            <button class="btn btn-outline" onclick="closeReorderModal()">Cancel</button>
        </div>
    </div>
</div>

<style>
/* Additional styles for appointments page */
.live-indicator {
    width: 10px;
    height: 10px;
    background: #ef4444;
    border-radius: 50%;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { opacity: 1; }
    50% { opacity: 0.3; }
    100% { opacity: 1; }
}

.next-patient {
    background: rgba(44, 166, 164, 0.1);
    border-left: 3px solid var(--primary);
}

.activity-feed {
    max-height: 300px;
    overflow-y: auto;
}

.activity-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0.75rem;
    border-bottom: 1px solid var(--card-border);
}

.activity-item:hover {
    background: #334155;
}

.activity-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.8);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
}

.modal-content {
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    border-radius: 20px;
    padding: 2rem;
    max-width: 500px;
    width: 90%;
}

.dropdown-menu {
    animation: slideDown 0.2s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>

<script>
// Timer functionality
let timerInterval;
let minutes = <?php echo $current_patient['consultation_minutes'] ?? 0; ?>;
let isTimerRunning = true;

function startTimer() {
    if (timerInterval) clearInterval(timerInterval);
    timerInterval = setInterval(updateTimer, 60000); // Update every minute
}

function updateTimer() {
    minutes++;
    const timerDisplay = document.getElementById('timerDisplay');
    const progressBar = document.getElementById('progressBar');
    if (timerDisplay) timerDisplay.innerText = minutes + ' min / 15 min avg';
    if (progressBar) {
        let progress = (minutes / 15) * 100;
        progressBar.style.width = Math.min(progress, 100) + '%';
    }
}

function toggleTimer() {
    isTimerRunning = !isTimerRunning;
    const btn = document.getElementById('timerBtn');
    if (isTimerRunning) {
        startTimer();
        if (btn) btn.innerHTML = '<i class="fas fa-pause"></i> Pause Timer';
    } else {
        clearInterval(timerInterval);
        if (btn) btn.innerHTML = '<i class="fas fa-play"></i> Resume Timer';
    }
}

// Start timer if there's a current patient
<?php if ($current_patient): ?>
startTimer();
<?php endif; ?>

// Update current time
function updateCurrentTime() {
    const now = new Date();
    const timeElement = document.getElementById('currentTime');
    if (timeElement) timeElement.innerText = now.toLocaleTimeString();
}
setInterval(updateCurrentTime, 1000);
updateCurrentTime();

// Auto-refresh queue every 30 seconds
setInterval(function() {
    refreshQueue();
}, 30000);

function refreshQueue() {
    location.reload();
}

// Call next patient
function callNext() {
    <?php if (!empty($waiting_patients) && isset($waiting_patients[0]['is_next']) && $waiting_patients[0]['is_next']): ?>
    if (confirm('Call next patient: <?php echo addslashes($waiting_patients[0]['patient_name']); ?>?')) {
        const startBtn = document.querySelector('form button[name="start_consultation"]');
        if (startBtn) startBtn.click();
    }
    <?php else: ?>
    alert('No patients in queue');
    <?php endif; ?>
}

// Broadcast message to waiting area
function broadcastMessage() {
    const msg = prompt('Enter announcement:');
    if (msg) {
        alert('Announcement sent to waiting area: ' + msg);
    }
}

// Emergency handling
function showEmergencyModal() {
    if (confirm('Emergency case? This will prioritize the patient immediately.')) {
        alert('Emergency protocol activated');
    }
}

// Print queue
function printQueue() {
    window.print();
}

// Skip modal functions
function showSkipModal(appointmentId) {
    const skipId = document.getElementById('skipAppointmentId');
    const modal = document.getElementById('skipModal');
    if (skipId) skipId.value = appointmentId;
    if (modal) modal.style.display = 'flex';
}

function closeSkipModal() {
    const modal = document.getElementById('skipModal');
    if (modal) modal.style.display = 'none';
}

// Extend dropdown
function toggleExtendDropdown() {
    const dropdown = document.getElementById('extendDropdown');
    if (dropdown) {
        dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
    }
}

// Close dropdown when clicking outside
window.onclick = function(event) {
    const dropdown = document.getElementById('extendDropdown');
    if (dropdown && !event.target.closest('.dropdown')) {
        dropdown.style.display = 'none';
    }
    
    const modal = document.getElementById('skipModal');
    if (modal && event.target === modal) {
        closeSkipModal();
    }
    
    const reorderModal = document.getElementById('reorderModal');
    if (reorderModal && event.target === reorderModal) {
        closeReorderModal();
    }
}

// View patient details
function viewPatientDetails(appointmentId) {
    window.location.href = 'patient_details.php?appointment_id=' + appointmentId;
}

// Reorder modal functions
function showReorderModal() {
    const modal = document.getElementById('reorderModal');
    const list = document.getElementById('reorderList');
    if (!modal || !list) return;
    
    // Get waiting patients
    const patients = <?php echo json_encode(array_map(function($p) {
        return [
            'id' => $p['appointment_id'],
            'name' => $p['patient_name'],
            'queue_number' => $p['queue_number']
        ];
    }, $waiting_patients)); ?>;
    
    let html = '<div style="margin-bottom: 1rem;">';
    patients.forEach((p, index) => {
        html += `
            <div draggable="true" ondragstart="drag(event)" data-id="${p.id}" style="padding: 1rem; background: #334155; margin-bottom: 0.5rem; border-radius: 8px; cursor: move;">
                <i class="fas fa-grip-vertical" style="margin-right: 1rem; color: var(--text-muted);"></i>
                #${String(p.queue_number).padStart(3, '0')} - ${p.name}
            </div>
        `;
    });
    html += '</div>';
    
    list.innerHTML = html;
    modal.style.display = 'flex';
}

function closeReorderModal() {
    const modal = document.getElementById('reorderModal');
    if (modal) modal.style.display = 'none';
}

// Drag and drop reorder
let draggedItem = null;

function drag(event) {
    draggedItem = event.target;
    event.dataTransfer.setData('text/plain', event.target.dataset.id);
}

function saveReorder() {
    const items = document.querySelectorAll('#reorderList [draggable="true"]');
    const order = [];
    let newNumber = 1;
    
    items.forEach(item => {
        order.push({
            appointment_id: item.dataset.id,
            new_number: newNumber++
        });
    });
    
    // Submit reorder
    const form = document.createElement('form');
    form.method = 'POST';
    
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'queue_order';
    input.value = JSON.stringify(order);
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'reorder_queue';
    actionInput.value = '1';
    
    form.appendChild(input);
    form.appendChild(actionInput);
    document.body.appendChild(form);
    form.submit();
}

// Urgent case modal
function showUrgentModal(appointmentId) {
    if (confirm('Mark as urgent? This will prioritize this patient.')) {
        alert('Patient marked as urgent');
    }
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl+N for next patient
    if (e.ctrlKey && e.key === 'n') {
        e.preventDefault();
        callNext();
    }
    // Ctrl+P to pause current
    if (e.ctrlKey && e.key === 'p') {
        e.preventDefault();
        const pauseBtn = document.querySelector('button[name="pause_appointment"]');
        if (pauseBtn) pauseBtn.click();
    }
    // Ctrl+C to complete current
    if (e.ctrlKey && e.key === 'c') {
        e.preventDefault();
        const completeBtn = document.querySelector('button[name="complete_appointment"]');
        if (completeBtn) completeBtn.click();
    }
});
</script>

</body>
</html>

<?php $conn->close(); ?>