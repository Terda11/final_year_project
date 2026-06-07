<?php
// doctor/reports.php
// Start output buffering to prevent header issues
ob_start();
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// =============================================
// GET DOCTOR ID - MATCHING YOUR DASHBOARD LOGIC
// =============================================

// First try to get from session (like dashboard does)
$doctor_id = null;
$user_id = $_SESSION['user_id'] ?? null;
$doctor_name = $_SESSION['name'] ?? 'Doctor';

// If we have user_id in session, get doctor_id from doctors table
if ($user_id) {
    $query = "SELECT doctor_id FROM doctors WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $doctor_id = $row['doctor_id'];
            $_SESSION['doctor_id'] = $doctor_id;
        }
    }
}

// If still no doctor_id, try to get from session directly
if (!$doctor_id && isset($_SESSION['doctor_id'])) {
    $doctor_id = $_SESSION['doctor_id'];
}

// If we have doctor_id but no name, get doctor name
if ($doctor_id && (!$doctor_name || $doctor_name == 'Doctor')) {
    $query = "SELECT u.name FROM users u JOIN doctors d ON u.user_id = d.user_id WHERE d.doctor_id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $doctor_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $doctor_name = $row['name'];
            $_SESSION['name'] = $doctor_name;
        }
    }
}

// Get unread count for notifications
$unread_count = 0;
if ($user_id) {
    $notif_query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
    $notif_stmt = $conn->prepare($notif_query);
    if ($notif_stmt) {
        $notif_stmt->bind_param("i", $user_id);
        $notif_stmt->execute();
        $unread_count = $notif_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    }
}

// Hospital settings
$hospital_name = "Hôpital de la Renaissance";
$hospital_address = "Kigali, Rwanda";
$hospital_phone = "+250 791432028";
$hospital_email = "info@hospital.rw";

// Get date range from request
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$export_format = isset($_GET['export']) ? $_GET['export'] : '';
$export_attendance = isset($_GET['export_attendance']) ? $_GET['export_attendance'] : '';

// =============================================
// HANDLE EXPORT BEFORE ANY OUTPUT
// =============================================

// Handle Excel Export
if ($export_format == 'excel' && $doctor_id) {
    ob_clean();
    
    $export_query = "
        SELECT 
            a.appointment_id,
            u.name as patient_name,
            u.phone as patient_phone,
            u.email as patient_email,
            a.appointment_time,
            a.symptoms,
            a.status,
            CASE 
                WHEN a.status = 'Completed' THEN 'Attended'
                WHEN a.status = 'Cancelled' THEN 'Did Not Attend'
                WHEN a.status = 'Confirmed' AND a.appointment_time < NOW() THEN 'Missed'
                WHEN a.status = 'Confirmed' AND a.appointment_time > NOW() THEN 'Upcoming'
                ELSE 'Pending'
            END as attendance_status,
            q.queue_number,
            TIMESTAMPDIFF(MINUTE, a.appointment_time, COALESCE(q.updated_at, NOW())) as wait_time
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN users u ON p.user_id = u.user_id
        LEFT JOIN queues q ON a.appointment_id = q.appointment_id
        WHERE a.doctor_id = ? AND DATE(a.appointment_time) BETWEEN ? AND ?
    ";
    
    if ($export_attendance == 'attended') {
        $export_query .= " AND a.status = 'Completed'";
    } elseif ($export_attendance == 'not_attended') {
        $export_query .= " AND a.status = 'Cancelled'";
    } elseif ($export_attendance == 'missed') {
        $export_query .= " AND a.status = 'Confirmed' AND a.appointment_time < NOW()";
    } elseif ($export_attendance == 'upcoming') {
        $export_query .= " AND a.status = 'Confirmed' AND a.appointment_time > NOW()";
    }
    
    $export_query .= " ORDER BY a.appointment_time DESC";
    
    $export_stmt = $conn->prepare($export_query);
    if ($export_stmt) {
        $export_stmt->bind_param("iss", $doctor_id, $date_from, $date_to);
        $export_stmt->execute();
        $export_result = $export_stmt->get_result();
        
        $summary_query = "
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as attended,
                SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status = 'Confirmed' AND appointment_time < NOW() THEN 1 ELSE 0 END) as missed,
                SUM(CASE WHEN status = 'Confirmed' AND appointment_time > NOW() THEN 1 ELSE 0 END) as upcoming
            FROM appointments
            WHERE doctor_id = ? AND DATE(appointment_time) BETWEEN ? AND ?
        ";
        $summary_stmt = $conn->prepare($summary_query);
        $summary_stmt->bind_param("iss", $doctor_id, $date_from, $date_to);
        $summary_stmt->execute();
        $summary = $summary_stmt->get_result()->fetch_assoc();
        
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="doctor_report_' . $doctor_name . '_' . $date_from . '_to_' . $date_to . '.xls"');
        
        echo '<html>';
        echo '<head>';
        echo '<meta charset="UTF-8">';
        echo '<title>Doctor Report - Dr. ' . htmlspecialchars($doctor_name) . '</title>';
        echo '<style>';
        echo 'body { font-family: Arial, sans-serif; }';
        echo 'h2 { color: #2CA6A4; }';
        echo 'th { background-color: #2CA6A4; color: white; padding: 10px; }';
        echo 'td { padding: 8px; border-bottom: 1px solid #ddd; }';
        echo 'table { border-collapse: collapse; width: 100%; }';
        echo '.header { text-align: center; margin-bottom: 30px; }';
        echo '.footer { text-align: center; margin-top: 30px; font-size: 12px; color: #666; }';
        echo '.summary-table { width: 50%; margin: 20px 0; }';
        echo '</style>';
        echo '</head>';
        echo '<body>';
        
        echo '<div class="header">';
        echo '<h2>' . $hospital_name . '</h2>';
        echo '<h3>Dr. ' . htmlspecialchars($doctor_name) . ' - Performance Report</h3>';
        echo '<p>Report Period: ' . date('F d, Y', strtotime($date_from)) . ' - ' . date('F d, Y', strtotime($date_to)) . '</p>';
        echo '<p>Generated: ' . date('Y-m-d H:i:s') . '</p>';
        echo '<hr>';
        echo '</div>';
        
        echo '<h4>Summary Statistics</h4>';
        echo '<table class="summary-table" border="1">';
        echo '<tr><td><strong>Total Appointments:</strong></td><td>' . ($summary['total'] ?? 0) . 'NonNulled';
        echo '<tr><td><strong>Attended (Came):</strong></td><td style="color: green;">' . ($summary['attended'] ?? 0) . 'NonNulled';
        echo '<tr><td><strong>Cancelled:</strong>NonNulled<td style="color: orange;">' . ($summary['cancelled'] ?? 0) . 'NonNulled';
        echo '<tr><td><strong>Missed (No Show):</strong>NonNulled<td style="color: red;">' . ($summary['missed'] ?? 0) . 'NonNulled';
        echo '<tr><td><strong>Upcoming:</strong>NonNulled<td style="color: blue;">' . ($summary['upcoming'] ?? 0) . 'NonNulled';
        $attendance_rate = ($summary['total'] ?? 0) > 0 ? round(($summary['attended'] / $summary['total']) * 100, 1) : 0;
        echo '<tr><td><strong>Attendance Rate:</strong>NonNulled<strong>' . $attendance_rate . '%</strong>NonNulled';
        echo '</table>';
        
        echo '<h4>Detailed Appointments Log</h4>';
        echo '<table border="1">';
        echo '<tr>';
        echo '<th>Appointment ID</th>';
        echo '<th>Patient Name</th>';
        echo '<th>Phone</th>';
        echo '<th>Email</th>';
        echo '<th>Date & Time</th>';
        echo '<th>Symptoms</th>';
        echo '<th>Status</th>';
        echo '<th>Attendance</th>';
        echo '<th>Queue #</th>';
        echo '<th>Wait Time</th>';
        echo '</tr>';
        
        while ($row = $export_result->fetch_assoc()) {
            echo '<tr>';
            echo '<td>' . $row['appointment_id'] . '</td>';
            echo '<td>' . htmlspecialchars($row['patient_name']) . '</td>';
            echo '<td>' . $row['patient_phone'] . '</td>';
            echo '<td>' . $row['patient_email'] . '</td>';
            echo '<td>' . date('Y-m-d H:i', strtotime($row['appointment_time'])) . '</td>';
            echo '<td>' . htmlspecialchars(substr($row['symptoms'] ?? '', 0, 50)) . '</td>';
            echo '<td>' . $row['status'] . '</td>';
            echo '<td>' . $row['attendance_status'] . '</td>';
            echo '<td>' . ($row['queue_number'] ? str_pad($row['queue_number'], 3, '0', STR_PAD_LEFT) : 'N/A') . '</td>';
            echo '<td>' . ($row['wait_time'] ?? 'N/A') . ' min</td>';
            echo '</tr>';
        }
        
        echo '</table>';
        
        echo '<div class="footer">';
        echo '<hr>';
        echo '<p>' . $hospital_name . ' - Smart Healthcare System</p>';
        echo '<p>This report is computer-generated. Generated on ' . date('Y-m-d H:i:s') . '</p>';
        echo '<p>© ' . date('Y') . ' ' . $hospital_name . ' - All Rights Reserved</p>';
        echo '</div>';
        
        echo '</body></html>';
        exit;
    }
}

// Now include header.php and sidebar.php (after export logic)
require_once 'header.php';
require_once 'sidebar.php';

// Check if doctor_id is found
if (!$doctor_id) {
    echo '<div class="main-content">';
    echo '<div class="top-header">';
    echo '<div class="header-left">';
    echo '<button class="menu-toggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>';
    echo '<span class="page-title">Reports</span>';
    echo '</div>';
    echo '<div class="header-right">';
    echo '<div class="doctor-profile">';
    echo '<div class="doctor-avatar">' . strtoupper(substr($doctor_name, 0, 1)) . '</div>';
    echo '<div class="doctor-info">';
    echo '<div class="doctor-name">Dr. ' . htmlspecialchars($doctor_name) . '</div>';
    echo '<div class="doctor-role">Doctor</div>';
    echo '</div></div></div></div>';
    echo '<div class="content" style="text-align: center; padding: 50px;">';
    echo '<div style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); border-radius: 12px; padding: 20px; color: #ef4444;">';
    echo '<i class="fas fa-exclamation-circle" style="font-size: 48px; margin-bottom: 15px;"></i>';
    echo '<h2>Error: Doctor profile not found</h2>';
    echo '<p>Please contact the administrator to set up your doctor profile.</p>';
    echo '<a href="dashboard.php" class="btn-primary" style="display: inline-block; margin-top: 20px; text-decoration: none;">Return to Dashboard</a>';
    echo '</div></div></div>';
    $conn->close();
    exit();
}

$page_title = 'My Reports & Analytics';

// Get doctor's statistics
$stats = ['total_appointments' => 0, 'attended' => 0, 'cancelled' => 0, 'missed' => 0, 'upcoming' => 0];

$query = "
    SELECT 
        COUNT(DISTINCT a.appointment_id) as total_appointments,
        SUM(CASE WHEN a.status = 'Completed' THEN 1 ELSE 0 END) as attended,
        SUM(CASE WHEN a.status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
        SUM(CASE WHEN a.status = 'Confirmed' AND a.appointment_time < NOW() THEN 1 ELSE 0 END) as missed,
        SUM(CASE WHEN a.status = 'Confirmed' AND a.appointment_time > NOW() THEN 1 ELSE 0 END) as upcoming
    FROM appointments a
    WHERE a.doctor_id = ? AND DATE(a.appointment_time) BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("iss", $doctor_id, $date_from, $date_to);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
}

$attendance_rate = $stats['total_appointments'] > 0 ? round(($stats['attended'] / $stats['total_appointments']) * 100, 1) : 0;

// Get appointments list
$appointments = $conn->prepare("
    SELECT 
        a.appointment_id,
        a.appointment_time,
        a.symptoms,
        a.status,
        u.name as patient_name,
        u.phone as patient_phone,
        u.email as patient_email,
        q.queue_number,
        TIMESTAMPDIFF(MINUTE, a.appointment_time, COALESCE(q.updated_at, NOW())) as wait_time,
        CASE 
            WHEN a.status = 'Completed' THEN 'Attended'
            WHEN a.status = 'Cancelled' THEN 'Did Not Attend'
            WHEN a.status = 'Confirmed' AND a.appointment_time < NOW() THEN 'Missed'
            WHEN a.status = 'Confirmed' AND a.appointment_time > NOW() THEN 'Upcoming'
            ELSE 'Pending'
        END as attendance_status
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.doctor_id = ? AND DATE(a.appointment_time) BETWEEN ? AND ?
    ORDER BY a.appointment_time DESC
    LIMIT 100");
if ($appointments) {
    $appointments->bind_param("iss", $doctor_id, $date_from, $date_to);
    $appointments->execute();
    $appointments_list = $appointments->get_result();
} else {
    $appointments_list = null;
}
?>

<div class="main-content">
    <!-- Top Header (matching dashboard) -->
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">Reports & Analytics</span>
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
                    <div class="doctor-role">Medical Practitioner</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="content">
        <!-- Welcome Message -->
        <div style="margin-bottom: 2rem;">
            <h2 style="color: var(--text-primary); margin-bottom: 0.5rem;">
                Performance Report, Dr. <?php echo htmlspecialchars($doctor_name); ?>! 
                <i class="fas fa-chart-line" style="color: var(--primary);"></i>
            </h2>
            <p style="color: var(--text-secondary);">
                <?php echo date('l, F j, Y'); ?> - Track your practice analytics
            </p>
        </div>

        <!-- Report Header -->
        <div class="report-header">
            <h1><i class="fas fa-chart-line"></i> Clinical Performance Report</h1>
            <p>Period: <?php echo date('M d, Y', strtotime($date_from)); ?> - <?php echo date('M d, Y', strtotime($date_to)); ?></p>
            <div class="hospital-info">
                <span><i class="fas fa-hospital"></i> <?php echo $hospital_name; ?></span>
                <span><i class="fas fa-calendar"></i> Generated: <?php echo date('F j, Y g:i A'); ?></span>
            </div>
        </div>

        <!-- Date Range Filter -->
        <div class="filter-section">
            <div class="filter-title">
                <i class="fas fa-calendar-alt"></i> Select Date Range
            </div>
            <div class="filter-group">
                <div class="filter-item">
                    <label>From Date</label>
                    <input type="date" id="date_from" value="<?php echo $date_from; ?>">
                </div>
                <div class="filter-item">
                    <label>To Date</label>
                    <input type="date" id="date_to" value="<?php echo $date_to; ?>">
                </div>
                <div class="filter-item">
                    <button class="btn-primary" onclick="updateReports()">
                        <i class="fas fa-sync-alt"></i> Update
                    </button>
                </div>
            </div>
        </div>

        <!-- Export Section -->
        <div class="filter-section">
            <div class="filter-title">
                <i class="fas fa-download"></i> Export Report
            </div>
            <form method="GET" action="" id="exportForm">
                <input type="hidden" name="export" id="export_format" value="">
                <input type="hidden" name="date_from" value="<?php echo $date_from; ?>">
                <input type="hidden" name="date_to" value="<?php echo $date_to; ?>">
                <div class="filter-group">
                    <div class="filter-item">
                        <label><i class="fas fa-user-check"></i> Filter by Attendance</label>
                        <select name="export_attendance" id="export_attendance">
                            <option value="">All Appointments</option>
                            <option value="attended">Attended (Came)</option>
                            <option value="not_attended">Did Not Attend (Cancelled)</option>
                            <option value="missed">Missed (No Show)</option>
                            <option value="upcoming">Upcoming Appointments</option>
                        </select>
                    </div>
                    <div class="filter-item">
                        <label><i class="fas fa-download"></i> Download Format</label>
                        <div style="display: flex; gap: 10px;">
                            <button type="button" class="btn-primary" onclick="exportReport('excel')">
                                <i class="fas fa-file-excel"></i> Export Excel
                            </button>
                            <button type="button" class="btn-primary" onclick="window.print()" style="background: #dc2626;">
                                <i class="fas fa-print"></i> Print / PDF
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                <div class="stat-info">
                    <h4>Total Appointments</h4>
                    <div class="stat-number"><?php echo number_format($stats['total_appointments'] ?? 0); ?></div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-percent"></i></div>
                <div class="stat-info">
                    <h4>Attendance Rate</h4>
                    <div class="stat-number"><?php echo $attendance_rate; ?>%</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <h4>Attended</h4>
                    <div class="stat-number"><?php echo $stats['attended'] ?? 0; ?></div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-user-slash"></i></div>
                <div class="stat-info">
                    <h4>No-Show</h4>
                    <div class="stat-number">
                        <?php 
                        $no_show = ($stats['cancelled'] ?? 0) + ($stats['missed'] ?? 0);
                        echo $no_show;
                        ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attendance Breakdown Cards -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left: 4px solid #34d399;">
                <div class="stat-icon"><i class="fas fa-check-circle" style="color: #34d399;"></i></div>
                <div class="stat-info">
                    <h4>✅ Attended (Came)</h4>
                    <div class="stat-number" style="color: #34d399;"><?php echo $stats['attended'] ?? 0; ?></div>
                    <small>Patients who came for appointment</small>
                </div>
            </div>
            
            <div class="stat-card" style="border-left: 4px solid #f87171;">
                <div class="stat-icon"><i class="fas fa-hourglass-end" style="color: #f87171;"></i></div>
                <div class="stat-info">
                    <h4>❌ Missed (No Show)</h4>
                    <div class="stat-number" style="color: #f87171;"><?php echo $stats['missed'] ?? 0; ?></div>
                    <small>Did not show up</small>
                </div>
            </div>
            
            <div class="stat-card" style="border-left: 4px solid #fbbf24;">
                <div class="stat-icon"><i class="fas fa-calendar-day" style="color: #fbbf24;"></i></div>
                <div class="stat-info">
                    <h4>📅 Upcoming</h4>
                    <div class="stat-number" style="color: #fbbf24;"><?php echo $stats['upcoming'] ?? 0; ?></div>
                    <small>Scheduled for future dates</small>
                </div>
            </div>
            
            <div class="stat-card" style="border-left: 4px solid #9ca3af;">
                <div class="stat-icon"><i class="fas fa-ban" style="color: #9ca3af;"></i></div>
                <div class="stat-info">
                    <h4>🚫 Cancelled</h4>
                    <div class="stat-number" style="color: #9ca3af;"><?php echo $stats['cancelled'] ?? 0; ?></div>
                    <small>Patients who cancelled</small>
                </div>
            </div>
        </div>

        <!-- Appointments Table -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list-alt"></i> Appointments & Attendance Status</h3>
                <span class="badge badge-info"><?php echo $appointments_list ? $appointments_list->num_rows : 0; ?> records</span>
            </div>
            
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date & Time</th>
                            <th>Patient Name</th>
                            <th>Contact</th>
                            <th>Symptoms</th>
                            <th>Status</th>
                            <th>Attendance</th>
                            <th>Queue #</th>
                            <th>Wait Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($appointments_list && $appointments_list->num_rows > 0): ?>
                            <?php while($apt = $appointments_list->fetch_assoc()): 
                                $badgeClass = '';
                                $attendanceColor = '';
                                switch($apt['attendance_status']) {
                                    case 'Attended': 
                                        $badgeClass = 'badge-success';
                                        $attendanceColor = 'color: #34d399;';
                                        break;
                                    case 'Did Not Attend': 
                                        $badgeClass = 'badge-danger';
                                        $attendanceColor = 'color: #f87171;';
                                        break;
                                    case 'Missed': 
                                        $badgeClass = 'badge-warning';
                                        $attendanceColor = 'color: #fbbf24;';
                                        break;
                                    default: 
                                        $badgeClass = 'badge-info';
                                        $attendanceColor = 'color: #60a5fa;';
                                }
                            ?>
                                <tr>
                                    <td>#<?php echo $apt['appointment_id']; ?></td>
                                    <td><?php echo date('M d, h:i A', strtotime($apt['appointment_time'])); ?></td>
                                    <td><strong><?php echo htmlspecialchars($apt['patient_name']); ?></strong></td>
                                    <td><small><?php echo $apt['patient_phone']; ?></small></td>
                                    <td><small><?php echo substr(htmlspecialchars($apt['symptoms'] ?? ''), 0, 30); ?></small></td>
                                    <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $apt['status']; ?></span></td>
                                    <td style="<?php echo $attendanceColor; ?>"><?php echo $apt['attendance_status']; ?></td>
                                    <td><?php echo $apt['queue_number'] ? '#' . str_pad($apt['queue_number'], 3, '0', STR_PAD_LEFT) : 'N/A'; ?></td>
                                    <td><?php echo $apt['wait_time'] ?? 'N/A'; ?> min</td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" style="text-align: center;">No appointments found in this date range</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Report Footer -->
        <div class="report-footer">
            <p><strong><?php echo $hospital_name; ?></strong> - Smart Healthcare System</p>
            <p>This report is computer-generated and provides analytics on your practice performance.</p>
            <p><i class="fas fa-chart-line"></i> Report includes attendance tracking, appointment analytics, and consultation metrics</p>
            <p style="margin-top: 10px;">© <?php echo date('Y'); ?> <?php echo $hospital_name; ?> - All Rights Reserved</p>
        </div>
    </div>
</div>

<style>
/* Additional styles for reports page */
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

.report-header {
    background: linear-gradient(135deg, #1a1f2e 0%, #0f172a 100%);
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 25px;
    border: 1px solid #2d3748;
    text-align: center;
}

.report-header h1 {
    font-size: 1.5rem;
    color: #fff;
    margin-bottom: 10px;
}

.hospital-info {
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #2d3748;
    display: flex;
    justify-content: center;
    gap: 20px;
    flex-wrap: wrap;
}

.hospital-info span {
    color: #94a3b8;
    font-size: 0.8rem;
}

.filter-section {
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 25px;
}

.filter-title {
    color: #fff;
    margin-bottom: 15px;
    font-size: 1rem;
    font-weight: 600;
}

.filter-group {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    align-items: flex-end;
}

.filter-item {
    flex: 1;
    min-width: 150px;
}

.filter-item label {
    display: block;
    color: #94a3b8;
    font-size: 0.8rem;
    margin-bottom: 5px;
}

.filter-item input, .filter-item select {
    width: 100%;
    padding: 10px 12px;
    background: #2d3748;
    border: 1px solid #374151;
    border-radius: 8px;
    color: #fff;
    font-family: inherit;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 16px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    transition: all 0.2s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: #2CA6A4;
}

.stat-icon {
    width: 50px;
    height: 50px;
    background: #2d3748;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.stat-icon i {
    color: #2CA6A4;
    font-size: 1.5rem;
}

.stat-info h4 {
    color: #94a3b8;
    font-size: 0.8rem;
    font-weight: 500;
    margin-bottom: 5px;
}

.stat-number {
    font-size: 1.8rem;
    font-weight: 700;
    color: #fff;
}

.card {
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 25px;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 10px;
}

.card-header h3 {
    color: #fff;
    font-size: 1.1rem;
    font-weight: 600;
}

.table-responsive {
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
}

.data-table th {
    text-align: left;
    padding: 12px 10px;
    color: #94a3b8;
    font-weight: 500;
    font-size: 0.85rem;
    border-bottom: 1px solid #2d3748;
}

.data-table td {
    padding: 12px 10px;
    color: #e2e8f0;
    border-bottom: 1px solid #2d3748;
    font-size: 0.9rem;
}

.data-table tr:hover td {
    background: #2d3748;
}

.badge {
    padding: 4px 12px;
    border-radius: 30px;
    font-size: 0.75rem;
    font-weight: 500;
    display: inline-block;
}

.badge-success { background: #065f46; color: #34d399; }
.badge-danger { background: #7f1d1d; color: #f87171; }
.badge-warning { background: #854d0e; color: #fbbf24; }
.badge-info { background: #1e3a8a; color: #60a5fa; }

.report-footer {
    margin-top: 30px;
    padding: 20px;
    background: #1a1f2e;
    border-radius: 16px;
    border: 1px solid #2d3748;
    text-align: center;
    font-size: 0.8rem;
    color: #94a3b8;
}

.btn-primary {
    background: #2CA6A4;
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-decoration: none;
}

.btn-primary:hover {
    background: #238b89;
    transform: translateY(-2px);
}

@media (max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
    .filter-group {
        flex-direction: column;
    }
    .filter-item {
        width: 100%;
    }
}

/* Print styles for PDF */
@media print {
    .top-header, .filter-section, .menu-toggle, .notifications, .profile-dropdown, .btn-primary {
        display: none !important;
    }
    
    .main-content {
        margin-left: 0 !important;
        padding: 0 !important;
       
    }
    
    .stat-card, .card {
        break-inside: avoid;
        page-break-inside: avoid;
    }
    
    .report-header {
        background: white !important;
        color: black !important;
    }
    
    .stat-card {
        background: white !important;
        border: 1px solid #ddd !important;
    }
    
    .stat-number {
        color: black !important;
    }
}
</style>

<script>
// Update current time
function updateCurrentTime() {
    const now = new Date();
    const timeElement = document.getElementById('currentTime');
    if (timeElement) {
        timeElement.innerText = now.toLocaleTimeString();
    }
}
setInterval(updateCurrentTime, 1000);
updateCurrentTime();

function updateReports() {
    const from = document.getElementById('date_from').value;
    const to = document.getElementById('date_to').value;
    window.location.href = 'reports.php?date_from=' + from + '&date_to=' + to;
}

function exportReport(format) {
    const from = document.getElementById('date_from').value;
    const to = document.getElementById('date_to').value;
    const attendance = document.getElementById('export_attendance').value;
    
    let url = 'reports.php?export=' + format + '&date_from=' + from + '&date_to=' + to;
    if (attendance) url += '&export_attendance=' + attendance;
    
    window.location.href = url;
}

function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    if (sidebar) {
        sidebar.classList.toggle('collapsed');
        if (sidebar.classList.contains('collapsed')) {
            mainContent.style.marginLeft = '80px';
        } else {
            mainContent.style.marginLeft = '280px';
        }
    }
}
</script>

<?php
$conn->close();
ob_end_flush();
?>