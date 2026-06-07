<?php
// doctor/queue.php
require_once 'header.php';
require_once 'sidebar.php';

// Get today's date
$today = date('Y-m-d');

// =============================
// HANDLE QUEUE ACTIONS
// =============================
$action_message = '';
$action_error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // UPDATE QUEUE STATUS (AJAX calls will use this)
    if (isset($_POST['ajax_action'])) {
        header('Content-Type: application/json');
        $response = ['success' => false, 'message' => ''];
        
        switch ($_POST['ajax_action']) {
            case 'update_status':
                $appointment_id = $_POST['appointment_id'];
                $new_status = $_POST['status'];
                
                $update_query = "UPDATE queues SET status = ? WHERE appointment_id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("si", $new_status, $appointment_id);
                
                if ($update_stmt->execute()) {
                    $response['success'] = true;
                    $response['message'] = "Status updated to $new_status";
                }
                break;
                
            case 'get_queue_data':
                // Return real-time queue data
                $queue_data = getQueueData($conn, $doctor_id);
                $response['success'] = true;
                $response['data'] = $queue_data;
                break;
        }
        
        echo json_encode($response);
        exit();
    }
}

// =============================
// GET QUEUE DATA FUNCTION
// =============================
function getQueueData($conn, $doctor_id) {
    $today = date('Y-m-d');
    
    $query = "
        SELECT 
            a.appointment_id,
            a.appointment_time,
            a.symptoms,
            u.name as patient_name,
            p.age,
            p.gender,
            p.patient_id,
            q.queue_id,
            q.queue_number,
            q.status as queue_status,
            q.created_at,
            q.updated_at,
            TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as waiting_minutes,
            CASE 
                WHEN q.status = 'In Progress' THEN 
                    TIMESTAMPDIFF(MINUTE, q.updated_at, NOW())
                ELSE 0
            END as consultation_minutes,
            CASE 
                WHEN q.status = 'In Progress' THEN 0
                WHEN q.status = 'On Hold' THEN 1
                WHEN q.status = 'Waiting' AND q.queue_number = (
                    SELECT MIN(queue_number) FROM queues q2 
                    JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                    WHERE a2.doctor_id = a.doctor_id 
                    AND DATE(a2.appointment_time) = ?
                    AND q2.status = 'Waiting'
                ) THEN 2
                WHEN q.status = 'Waiting' THEN 3
                WHEN q.status = 'Completed' THEN 4
                ELSE 5
            END as display_order
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN users u ON p.user_id = u.user_id
        LEFT JOIN queues q ON a.appointment_id = q.appointment_id
        WHERE a.doctor_id = ? AND DATE(a.appointment_time) = ?
        ORDER BY display_order ASC, q.queue_number ASC, a.appointment_time ASC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sis", $today, $doctor_id, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = [
        'current' => null,
        'on_hold' => [],
        'waiting' => [],
        'completed' => [],
        'stats' => []
    ];
    
    while ($row = $result->fetch_assoc()) {
        switch ($row['queue_status']) {
            case 'In Progress':
                $data['current'] = $row;
                break;
            case 'On Hold':
                $data['on_hold'][] = $row;
                break;
            case 'Waiting':
                $data['waiting'][] = $row;
                break;
            case 'Completed':
                $data['completed'][] = $row;
                break;
        }
    }
    
    // Get stats
    $stats_query = "
    SELECT 
        COUNT(CASE WHEN q.status = 'Waiting' THEN 1 END) AS waiting_count,
        COUNT(CASE WHEN q.status = 'In Progress' THEN 1 END) AS in_progress_count,
        COUNT(CASE WHEN q.status = 'On Hold' THEN 1 END) AS on_hold_count,
        COUNT(CASE WHEN q.status = 'Completed' THEN 1 END) AS completed_count,
        AVG(
            CASE 
                WHEN q.status = 'Completed' 
                THEN TIMESTAMPDIFF(MINUTE, q.created_at, q.updated_at) 
            END
        ) AS avg_wait_time
    FROM queues q
    JOIN appointments a ON q.appointment_id = a.appointment_id
    WHERE a.doctor_id = ? 
    AND DATE(a.appointment_time) = ?
";
    
    $stats_stmt = $conn->prepare($stats_query);
    $stats_stmt->bind_param("is", $doctor_id, $today);
    $stats_stmt->execute();
    $data['stats'] = $stats_stmt->get_result()->fetch_assoc();
    
    return $data;
}

// Get initial queue data
$queue_data = getQueueData($conn, $doctor_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Queue Management - Hôpital de la Renaissance</title>
    <style>
        /* Queue-specific styles */
        .queue-container {
            padding: 1.5rem;
        }

        .queue-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .queue-title {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .queue-title h1 {
            color: var(--text-primary);
            font-size: 1.8rem;
        }

        .live-badge {
            background: #ef4444;
            color: white;
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .live-badge .pulse {
            width: 8px;
            height: 8px;
            background: white;
            border-radius: 50%;
            animation: pulse 1.5s infinite;
        }

        @keyframes pulse {
            0% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(1.2); }
            100% { opacity: 1; transform: scale(1); }
        }

        .queue-controls {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .queue-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .queue-stat-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.3s;
        }

        .queue-stat-card:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        .queue-stat-icon {
            width: 50px;
            height: 50px;
            background: rgba(44, 166, 164, 0.1);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--primary);
        }

        .queue-stat-info h3 {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 400;
            margin-bottom: 0.3rem;
        }

        .queue-stat-info .stat-value {
            color: var(--text-primary);
            font-size: 1.8rem;
            font-weight: 700;
        }

        .queue-stat-info .stat-unit {
            color: var(--text-secondary);
            font-size: 0.9rem;
            margin-left: 0.3rem;
        }

        /* Current Patient Card */
        .current-patient-card {
            background: linear-gradient(135deg, var(--card-bg), #1a2635);
            border: 2px solid var(--primary);
            border-radius: 24px;
            padding: 2rem;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .current-patient-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(44,166,164,0.1) 0%, transparent 70%);
            border-radius: 50%;
        }

        .current-patient-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .current-badge {
            background: var(--primary);
            color: white;
            padding: 0.5rem 1.5rem;
            border-radius: 30px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .timer-display {
            background: #334155;
            padding: 0.5rem 1.5rem;
            border-radius: 30px;
            color: var(--text-primary);
            font-weight: 600;
        }

        .timer-display i {
            color: var(--primary);
            margin-right: 0.5rem;
        }

        .current-patient-info {
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 2rem;
            align-items: center;
        }

        .patient-avatar-large {
            width: 100px;
            height: 100px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            color: white;
            font-weight: 600;
            box-shadow: var(--glow);
        }

        .patient-details h2 {
            color: var(--text-primary);
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
        }

        .patient-meta {
            display: flex;
            gap: 2rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }

        .patient-meta span {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .symptoms-box {
            background: #334155;
            padding: 1rem;
            border-radius: 12px;
            max-width: 400px;
        }

        .symptoms-box p {
            color: var(--text-secondary);
            margin-bottom: 0.3rem;
            font-size: 0.9rem;
        }

        .symptoms-box .symptoms-text {
            color: var(--text-primary);
        }

        .current-actions {
            display: flex;
            flex-direction: column;
            gap: 0.8rem;
            min-width: 200px;
        }

        .progress-section {
            margin-top: 2rem;
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            color: var(--text-secondary);
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .progress-bar {
            width: 100%;
            height: 10px;
            background: #334155;
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: var(--primary);
            transition: width 0.3s ease;
            border-radius: 5px;
        }

        /* Queue Grid Layout */
        .queue-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.5rem;
        }

        /* Waiting Queue */
        .waiting-queue {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            overflow: hidden;
        }

        .queue-section-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--card-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .queue-section-header h3 {
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .queue-section-header h3 i {
            color: var(--warning);
        }

        .queue-count {
            background: var(--warning);
            color: white;
            padding: 0.2rem 0.8rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .queue-list {
            max-height: 500px;
            overflow-y: auto;
        }

        .queue-item {
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 1rem;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--card-border);
            transition: all 0.3s;
            cursor: pointer;
        }

        .queue-item:hover {
            background: #334155;
        }

        .queue-item.next-patient {
            background: rgba(44, 166, 164, 0.1);
            border-left: 4px solid var(--primary);
        }

        .queue-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            min-width: 60px;
        }

        .queue-patient-info h4 {
            color: var(--text-primary);
            margin-bottom: 0.3rem;
        }

        .queue-patient-meta {
            display: flex;
            gap: 1rem;
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        .wait-time-badge {
            background: #334155;
            padding: 0.3rem 0.8rem;
            border-radius: 30px;
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .priority-indicator {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            margin-right: 0.5rem;
        }

        .priority-high { background: #ef4444; }
        .priority-medium { background: #f59e0b; }
        .priority-low { background: #10b981; }

        /* On Hold Section */
        .on-hold-section {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            margin-bottom: 1.5rem;
            overflow: hidden;
        }

        .hold-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--card-border);
        }

        .hold-item:last-child {
            border-bottom: none;
        }

        .hold-patient-info h4 {
            color: var(--text-primary);
            margin-bottom: 0.2rem;
        }

        .hold-reason {
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        .hold-time {
            color: var(--accent);
            font-weight: 600;
        }

        /* Completed Section */
        .completed-section {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            overflow: hidden;
        }

        .completed-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.8rem 1.5rem;
            border-bottom: 1px solid var(--card-border);
        }

        .completed-item:last-child {
            border-bottom: none;
        }

        .completed-time {
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        /* Timeline View */
        .timeline-view {
            margin-top: 2rem;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 1.5rem;
        }

        .timeline-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .timeline-grid {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            overflow-x: auto;
            padding-bottom: 1rem;
        }

        .timeline-hour {
            display: flex;
            flex-direction: column;
            align-items: center;
            min-width: 60px;
        }

        .timeline-hour .hour-label {
            color: var(--text-secondary);
            font-size: 0.8rem;
            margin-bottom: 0.5rem;
        }

        .timeline-hour .hour-marker {
            width: 2px;
            height: 40px;
            background: var(--card-border);
            margin-bottom: 0.5rem;
        }

        .timeline-appointment {
            background: var(--primary);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 30px;
            font-size: 0.8rem;
            white-space: nowrap;
            margin-top: 0.5rem;
        }

        /* Alert Banner */
        .alert-banner {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .queue-grid {
                grid-template-columns: 1fr;
            }
            
            .current-patient-info {
                grid-template-columns: 1fr;
                text-align: center;
            }
            
            .patient-avatar-large {
                margin: 0 auto;
            }
            
            .current-actions {
                max-width: 100%;
            }
        }

        /* Animations */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .queue-item {
            animation: slideIn 0.3s ease;
        }

        /* Tooltips */
        .tooltip {
            position: relative;
        }

        .tooltip:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            background: #334155;
            color: var(--text-primary);
            padding: 0.5rem;
            border-radius: 8px;
            font-size: 0.8rem;
            white-space: nowrap;
            z-index: 100;
        }
    </style>
</head>
<body>

<div class="main-content">
    <!-- Top Header -->
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">Live Queue Management</span>
        </div>
        
        <div class="header-right">
            <!-- Live Status -->
            <div class="live-status" style="display: flex; align-items: center; gap: 1rem;">
                <div class="live-badge">
                    <span class="pulse"></span>
                    LIVE
                </div>
                <div style="color: var(--text-secondary);">
                    <i class="fas fa-calendar"></i> <?php echo date('l, F j, Y'); ?>
                </div>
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

    <!-- Main Queue Content -->
    <div class="queue-container">
        
        <!-- Queue Header -->
        <div class="queue-header">
            <div class="queue-title">
                <h1>Queue Management Dashboard</h1>
                <span class="live-badge">
                    <span class="pulse"></span>
                    <?php echo count($queue_data['waiting']) + count($queue_data['on_hold']) + ($queue_data['current'] ? 1 : 0); ?> in queue
                </span>
            </div>
            
            <div class="queue-controls">
                <button class="btn btn-outline" onclick="refreshQueue()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
                <button class="btn btn-outline" onclick="printQueue()">
                    <i class="fas fa-print"></i> Print
                </button>
                <button class="btn btn-primary" onclick="showSettings()">
                    <i class="fas fa-cog"></i> Settings
                </button>
            </div>
        </div>

        <!-- Queue Statistics -->
        <div class="queue-stats-grid">
            <div class="queue-stat-card">
                <div class="queue-stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="queue-stat-info">
                    <h3>Waiting</h3>
                    <div>
                        <span class="stat-value" id="waitingCount"><?php echo count($queue_data['waiting']); ?></span>
                        <span class="stat-unit">patients</span>
                    </div>
                </div>
            </div>
            
            <div class="queue-stat-card">
                <div class="queue-stat-icon">
                    <i class="fas fa-pause-circle"></i>
                </div>
                <div class="queue-stat-info">
                    <h3>On Hold</h3>
                    <div>
                        <span class="stat-value" id="holdCount"><?php echo count($queue_data['on_hold']); ?></span>
                        <span class="stat-unit">patients</span>
                    </div>
                </div>
            </div>
            
            <div class="queue-stat-card">
                <div class="queue-stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="queue-stat-info">
                    <h3>Completed</h3>
                    <div>
                        <span class="stat-value" id="completedCount"><?php echo count($queue_data['completed']); ?></span>
                        <span class="stat-unit">today</span>
                    </div>
                </div>
            </div>
            
            <div class="queue-stat-card">
                <div class="queue-stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="queue-stat-info">
                    <h3>Avg. Wait Time</h3>
                    <div>
                        <span class="stat-value" id="avgWaitTime"><?php echo round($queue_data['stats']['avg_wait_time'] ?? 15); ?></span>
                        <span class="stat-unit">min</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alert Banner (shown when queue is long) -->
        <?php if (count($queue_data['waiting']) > 10): ?>
        <div class="alert-banner">
            <span><i class="fas fa-exclamation-triangle"></i> High queue volume detected. <?php echo count($queue_data['waiting']); ?> patients waiting.</span>
            <button class="btn btn-outline" style="background: rgba(255,255,255,0.2); color: white; border: none;" onclick="optimizeQueue()">
                <i class="fas fa-magic"></i> Optimize
            </button>
        </div>
        <?php endif; ?>

        <!-- Current Patient Section -->
        <?php if ($queue_data['current']): 
            $current = $queue_data['current'];
        ?>
        <div class="current-patient-card">
            <div class="current-patient-header">
                <span class="current-badge">
                    <i class="fas fa-stethoscope"></i> CURRENT PATIENT
                </span>
                <div class="timer-display">
                    <i class="fas fa-hourglass-half"></i>
                    <span id="consultationTimer"><?php echo $current['consultation_minutes']; ?></span> min
                </div>
            </div>
            
            <div class="current-patient-info">
                <div class="patient-avatar-large">
                    <?php echo strtoupper(substr($current['patient_name'], 0, 1)); ?>
                </div>
                
                <div class="patient-details">
                    <h2><?php echo htmlspecialchars($current['patient_name']); ?></h2>
                    <div class="patient-meta">
                        <span><i class="fas fa-user"></i> <?php echo $current['age']; ?> years, <?php echo $current['gender']; ?></span>
                        <span><i class="fas fa-hashtag"></i> Queue #<?php echo str_pad($current['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                        <span><i class="fas fa-clock"></i> Waiting: <?php echo $current['waiting_minutes']; ?> min</span>
                    </div>
                    
                    <?php if ($current['symptoms']): ?>
                    <div class="symptoms-box">
                        <p><i class="fas fa-notes-medical"></i> Symptoms:</p>
                        <div class="symptoms-text"><?php echo htmlspecialchars($current['symptoms']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="current-actions">
                    <a href="consultation.php?appointment_id=<?php echo $current['appointment_id']; ?>" class="btn btn-primary" style="width: 100%;">
                        <i class="fas fa-notes-medical"></i> Continue Consultation
                    </a>
                    <form method="POST" action="appointments.php" style="width: 100%;">
                        <input type="hidden" name="appointment_id" value="<?php echo $current['appointment_id']; ?>">
                        <button type="submit" name="complete_appointment" class="btn btn-outline" style="width: 100%;" onclick="return confirm('Complete this appointment?')">
                            <i class="fas fa-check-circle"></i> Complete
                        </button>
                    </form>
                    <div style="display: flex; gap: 0.5rem;">
                        <button class="btn btn-outline" style="flex: 1;" onclick="pausePatient(<?php echo $current['appointment_id']; ?>)">
                            <i class="fas fa-pause"></i> Hold
                        </button>
                        <button class="btn btn-outline" style="flex: 1;" onclick="extendTime(<?php echo $current['appointment_id']; ?>)">
                            <i class="fas fa-hourglass-end"></i> Extend
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="progress-section">
                <div class="progress-header">
                    <span>Consultation Progress</span>
                    <span id="progressText"><?php echo $current['consultation_minutes']; ?> min / 15 min avg</span>
                </div>
                <div class="progress-bar">
                    <div class="progress-fill" id="progressBar" style="width: <?php echo min(($current['consultation_minutes'] / 15) * 100, 100); ?>%;"></div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Main Queue Grid -->
        <div class="queue-grid">
            <!-- Left Column - Waiting Queue -->
            <div class="waiting-queue">
                <div class="queue-section-header">
                    <h3>
                        <i class="fas fa-clock" style="color: var(--warning);"></i>
                        Waiting Queue
                    </h3>
                    <span class="queue-count"><?php echo count($queue_data['waiting']); ?></span>
                </div>
                
                <div class="queue-list" id="waitingQueue">
                    <?php if (!empty($queue_data['waiting'])): ?>
                        <?php foreach ($queue_data['waiting'] as $index => $patient): 
                            $isNext = ($index === 0);
                            $priority = $patient['waiting_minutes'] > 30 ? 'high' : ($patient['age'] > 65 ? 'medium' : 'low');
                        ?>
                        <div class="queue-item <?php echo $isNext ? 'next-patient' : ''; ?>" 
                             onclick="viewPatient(<?php echo $patient['appointment_id']; ?>)"
                             data-appointment-id="<?php echo $patient['appointment_id']; ?>">
                            
                            <div class="queue-number">
                                #<?php echo str_pad($patient['queue_number'], 3, '0', STR_PAD_LEFT); ?>
                            </div>
                            
                            <div class="queue-patient-info">
                                <h4>
                                    <span class="priority-indicator priority-<?php echo $priority; ?>"></span>
                                    <?php echo htmlspecialchars($patient['patient_name']); ?>
                                </h4>
                                <div class="queue-patient-meta">
                                    <span><i class="fas fa-user"></i> <?php echo $patient['age']; ?>y, <?php echo $patient['gender']; ?></span>
                                    <span><i class="fas fa-clock"></i> Wait: <?php echo $patient['waiting_minutes']; ?> min</span>
                                </div>
                                <?php if ($patient['symptoms']): ?>
                                <div style="color: var(--text-secondary); font-size: 0.8rem; margin-top: 0.3rem;">
                                    <i class="fas fa-notes-medical"></i> <?php echo substr($patient['symptoms'], 0, 50) . '...'; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="wait-time-badge">
                                <?php 
                                if ($isNext) {
                                    echo 'NEXT';
                                } else {
                                    $estWait = ($index + 1) * 15;
                                    echo $estWait . ' min';
                                }
                                ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 3rem; color: var(--text-secondary);">
                            <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); margin-bottom: 1rem;"></i>
                            <p>No patients in queue</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column - On Hold & Completed -->
            <div>
                <!-- On Hold Section -->
                <div class="on-hold-section">
                    <div class="queue-section-header">
                        <h3>
                            <i class="fas fa-pause-circle" style="color: var(--accent);"></i>
                            On Hold
                        </h3>
                        <span class="queue-count" style="background: var(--accent);"><?php echo count($queue_data['on_hold']); ?></span>
                    </div>
                    
                    <div class="queue-list">
                        <?php if (!empty($queue_data['on_hold'])): ?>
                            <?php foreach ($queue_data['on_hold'] as $patient): ?>
                            <div class="hold-item">
                                <div class="hold-patient-info">
                                    <h4><?php echo htmlspecialchars($patient['patient_name']); ?></h4>
                                    <div class="hold-reason">
                                        <i class="fas fa-hourglass"></i> On hold for <?php echo $patient['consultation_minutes']; ?> min
                                    </div>
                                </div>
                                <div class="hold-time">
                                    <button class="btn btn-primary btn-sm" onclick="resumePatient(<?php echo $patient['appointment_id']; ?>)">
                                        <i class="fas fa-play"></i> Resume
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 2rem; color: var(--text-secondary);">
                                <p>No patients on hold</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Completed Today -->
                <div class="completed-section">
                    <div class="queue-section-header">
                        <h3>
                            <i class="fas fa-check-circle" style="color: var(--success);"></i>
                            Completed Today
                        </h3>
                        <span class="queue-count" style="background: var(--success);"><?php echo count($queue_data['completed']); ?></span>
                    </div>
                    
                    <div class="queue-list">
                        <?php if (!empty($queue_data['completed'])): ?>
                            <?php foreach (array_slice($queue_data['completed'], 0, 5) as $patient): ?>
                            <div class="completed-item">
                                <div>
                                    <h4><?php echo htmlspecialchars($patient['patient_name']); ?></h4>
                                    <div class="completed-time">
                                        <?php echo date('h:i A', strtotime($patient['updated_at'])); ?>
                                    </div>
                                </div>
                                <a href="view_prescription.php?appointment_id=<?php echo $patient['appointment_id']; ?>" class="btn btn-outline btn-sm">
                                    <i class="fas fa-prescription"></i>
                                </a>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 2rem; color: var(--text-secondary);">
                                <p>No completed appointments</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div style="margin-top: 1.5rem; display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.5rem;">
                    <button class="btn btn-outline" onclick="callNext()" <?php echo empty($queue_data['waiting']) ? 'disabled' : ''; ?>>
                        <i class="fas fa-bell"></i> Call Next
                    </button>
                    <button class="btn btn-outline" onclick="broadcastMessage()">
                        <i class="fas fa-bullhorn"></i> Announce
                    </button>
                    <button class="btn btn-outline" onclick="showEmergencyModal()">
                        <i class="fas fa-ambulance"></i> Emergency
                    </button>
                    <button class="btn btn-outline" onclick="exportQueue()">
                        <i class="fas fa-download"></i> Export
                    </button>
                </div>
            </div>
        </div>

        <!-- Timeline View -->
        <div class="timeline-view">
            <div class="timeline-header">
                <h3 style="color: var(--text-primary);">Today's Timeline</h3>
                <span style="color: var(--text-secondary);">Scheduled vs Actual</span>
            </div>
            
            <div class="timeline-grid" id="timeline">
                <?php
                $start_hour = 8;
                $end_hour = 17;
                
                for ($hour = $start_hour; $hour <= $end_hour; $hour++):
                    $hour_display = ($hour > 12) ? ($hour - 12) . 'PM' : $hour . 'AM';
                    if ($hour == 12) $hour_display = '12PM';
                ?>
                <div class="timeline-hour">
                    <div class="hour-label"><?php echo $hour_display; ?></div>
                    <div class="hour-marker"></div>
                    <?php
                    // Query appointments for this hour
                    $app_query = "SELECT COUNT(*) as count FROM appointments 
                                  WHERE doctor_id = ? AND HOUR(appointment_time) = ? 
                                  AND DATE(appointment_time) = ?";
                    $app_stmt = $conn->prepare($app_query);
                    $app_stmt->bind_param("iis", $doctor_id, $hour, $today);
                    $app_stmt->execute();
                    $app_count = $app_stmt->get_result()->fetch_assoc()['count'];
                    
                    if ($app_count > 0):
                    ?>
                    <div class="timeline-appointment" style="background: var(--primary);">
                        <?php echo $app_count; ?> appointments
                    </div>
                    <?php endif; ?>
                </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>
</div>

<!-- Emergency Modal -->
<div id="emergencyModal" class="modal" style="display: none;">
    <div class="modal-content">
        <h3 style="color: var(--error); margin-bottom: 1rem;">
            <i class="fas fa-exclamation-triangle"></i> Emergency Override
        </h3>
        <p style="color: var(--text-secondary); margin-bottom: 1.5rem;">
            This will prioritize an emergency case and move them to the front of the queue.
        </p>
        
        <form id="emergencyForm">
            <div style="margin-bottom: 1rem;">
                <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Patient Name/ID</label>
                <input type="text" id="emergencyPatient" style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
            </div>
            
            <div style="margin-bottom: 1.5rem;">
                <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Emergency Type</label>
                <select id="emergencyType" style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                    <option value="critical">Critical / Life-threatening</option>
                    <option value="severe">Severe Pain</option>
                    <option value="accident">Accident / Trauma</option>
                    <option value="other">Other</option>
                </select>
            </div>
            
            <div style="display: flex; gap: 1rem;">
                <button type="button" class="btn btn-primary" onclick="activateEmergency()" style="background: var(--error);">
                    <i class="fas fa-exclamation-circle"></i> Activate Emergency
                </button>
                <button type="button" class="btn btn-outline" onclick="closeEmergencyModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
// Timer functionality
let timerInterval;
let consultationMinutes = <?php echo $queue_data['current']['consultation_minutes'] ?? 0; ?>;

function startTimer() {
    if (timerInterval) clearInterval(timerInterval);
    timerInterval = setInterval(updateTimer, 60000); // Update every minute
}

function updateTimer() {
    consultationMinutes++;
    document.getElementById('consultationTimer').innerText = consultationMinutes;
    document.getElementById('progressText').innerText = consultationMinutes + ' min / 15 min avg';
    
    let progress = (consultationMinutes / 15) * 100;
    document.getElementById('progressBar').style.width = Math.min(progress, 100) + '%';
}

// Start timer if there's a current patient
<?php if ($queue_data['current']): ?>
startTimer();
<?php endif; ?>

// Auto-refresh queue every 30 seconds
let refreshInterval = setInterval(refreshQueue, 30000);

function refreshQueue() {
    fetch('queue.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'ajax_action=get_queue_data'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            updateQueueDisplay(data.data);
        }
    })
    .catch(error => console.error('Error:', error));
}

function updateQueueDisplay(data) {
    // Update statistics
    document.getElementById('waitingCount').innerText = data.waiting.length;
    document.getElementById('holdCount').innerText = data.on_hold.length;
    document.getElementById('completedCount').innerText = data.completed.length;
    document.getElementById('avgWaitTime').innerText = Math.round(data.stats.avg_wait_time || 15);
    
    // Update waiting queue
    const waitingQueue = document.getElementById('waitingQueue');
    if (waitingQueue) {
        // In production, you'd rebuild the queue items here
        location.reload(); // Simple refresh for now
    }
}

function callNext() {
    <?php if (!empty($queue_data['waiting'])): ?>
    const nextPatient = <?php echo json_encode($queue_data['waiting'][0]['patient_name'] ?? ''); ?>;
    if (confirm(`Call next patient: ${nextPatient}?`)) {
        // In production, this would trigger a notification system
        alert(`Patient ${nextPatient} has been notified`);
    }
    <?php endif; ?>
}

function pausePatient(appointmentId) {
    if (confirm('Pause this consultation?')) {
        updateQueueStatus(appointmentId, 'On Hold', 'pause');
    }
}

function resumePatient(appointmentId) {
    if (confirm('Resume this consultation?')) {
        updateQueueStatus(appointmentId, 'In Progress', 'resume');
    }
}

function updateQueueStatus(appointmentId, status, action) {
    fetch('queue.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `ajax_action=update_status&appointment_id=${appointmentId}&status=${status}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Failed to update status');
        }
    });
}

function extendTime(appointmentId) {
    const minutes = prompt('Add extra minutes:', '5');
    if (minutes && !isNaN(minutes)) {
        consultationMinutes += parseInt(minutes);
        updateTimer();
        alert(`Consultation extended by ${minutes} minutes`);
    }
}

function viewPatient(appointmentId) {
    window.location.href = `patient_details.php?appointment_id=${appointmentId}`;
}

function broadcastMessage() {
    const message = prompt('Enter announcement for waiting area:');
    if (message) {
        // In production, this would send to a display screen
        alert('Announcement sent: ' + message);
    }
}

function printQueue() {
    window.print();
}

function exportQueue() {
    // Create CSV data
    const data = <?php echo json_encode($queue_data); ?>;
    let csv = 'Queue #,Patient Name,Age,Gender,Status,Wait Time\n';
    
    data.waiting.forEach(p => {
        csv += `#${String(p.queue_number).padStart(3,'0')},${p.patient_name},${p.age},${p.gender},${p.queue_status},${p.waiting_minutes} min\n`;
    });
    
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'queue_export.csv';
    a.click();
}

function optimizeQueue() {
    alert('Queue optimization in progress...');
    // In production, this would reorder based on priority rules
}

function showSettings() {
    alert('Queue settings panel would open here');
}

// Emergency functions
function showEmergencyModal() {
    document.getElementById('emergencyModal').style.display = 'flex';
}

function closeEmergencyModal() {
    document.getElementById('emergencyModal').style.display = 'none';
}

function activateEmergency() {
    const patient = document.getElementById('emergencyPatient').value;
    const type = document.getElementById('emergencyType').value;
    
    if (patient) {
        alert(`Emergency activated for ${patient}. Priority override in effect.`);
        closeEmergencyModal();
        location.reload();
    } else {
        alert('Please enter patient information');
    }
}

// Pause on page hide to save resources
document.addEventListener('visibilitychange', function() {
    if (document.hidden) {
        clearInterval(refreshInterval);
        clearInterval(timerInterval);
    } else {
        refreshInterval = setInterval(refreshQueue, 30000);
        <?php if ($queue_data['current']): ?>
        startTimer();
        <?php endif; ?>
    }
});

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Alt+N for next patient
    if (e.altKey && e.key === 'n') {
        e.preventDefault();
        callNext();
    }
    // Alt+R to refresh
    if (e.altKey && e.key === 'r') {
        e.preventDefault();
        refreshQueue();
    }
    // Alt+E for emergency
    if (e.altKey && e.key === 'e') {
        e.preventDefault();
        showEmergencyModal();
    }
});

// Initialize tooltips
document.querySelectorAll('[data-tooltip]').forEach(el => {
    el.classList.add('tooltip');
});
</script>

</body>
</html>

<?php $conn->close(); ?>