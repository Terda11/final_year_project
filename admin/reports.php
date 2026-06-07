<?php
// doctor/reports.php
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

// Load Composer's autoloader for Dompdf
require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Get hospital settings
$hospital_name = "Hôpital de la Renaissance";
$hospital_address = "Kigali, Rwanda";
$hospital_phone = "+250 791432028";
$hospital_email = "info@hospital.rw";

$page_title = 'My Reports & Analytics';

// Get date range from request
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$report_type = isset($_GET['type']) ? $_GET['type'] : 'overview';
$export_format = isset($_GET['export']) ? $_GET['export'] : '';

// =============================================
// HANDLE PDF EXPORT USING DOMPDF
// =============================================
if ($export_format == 'pdf') {
    ob_start();
    
    // Get summary statistics for PDF
    $result = $conn->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as attended,
            SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status != 'Cancelled' AND appointment_time < NOW() AND status != 'Completed' THEN 1 ELSE 0 END) as missed,
            SUM(CASE WHEN status = 'Confirmed' AND appointment_time > NOW() THEN 1 ELSE 0 END) as upcoming
        FROM appointments
        WHERE doctor_id = $doctor_id
        AND DATE(appointment_time) BETWEEN '$date_from' AND '$date_to'
    ");
    $summary = $result->fetch_assoc();
    
    // Get appointments for PDF
    $appointments_query = "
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
            m.notes as medical_notes,
            q.queue_number
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN users u ON p.user_id = u.user_id
        LEFT JOIN medical_notes m ON a.appointment_id = m.appointment_id AND m.doctor_id = a.doctor_id
        LEFT JOIN queues q ON a.appointment_id = q.appointment_id
        WHERE a.doctor_id = $doctor_id
        AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
        ORDER BY a.appointment_time DESC
        LIMIT 100
    ";
    $appointments = $conn->query($appointments_query);
    
    // Get department distribution
    $dept_query = "
        SELECT dpt.name, COUNT(*) as count
        FROM appointments a
        JOIN departments dpt ON a.department_id = dpt.department_id
        WHERE a.doctor_id = $doctor_id
        AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
        GROUP BY dpt.department_id
        ORDER BY count DESC
        LIMIT 5
    ";
    $departments_data = $conn->query($dept_query);
    
    $attendance_rate = $summary['total'] > 0 ? round(($summary['attended'] / $summary['total']) * 100) : 0;
    $no_show = ($summary['cancelled'] + $summary['missed']);
    $no_show_rate = $summary['total'] > 0 ? round(($no_show / $summary['total']) * 100) : 0;
    ?>
    
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title><?php echo $hospital_name; ?> - Doctor Performance Report</title>
        <style>
            @page {
                margin: 1.5cm;
            }
            body {
                font-family: 'DejaVu Sans', Arial, sans-serif;
                margin: 0;
                padding: 0;
                color: #333;
                font-size: 12px;
                line-height: 1.4;
            }
            .header {
                text-align: center;
                margin-bottom: 30px;
                padding-bottom: 15px;
                border-bottom: 3px solid #2CA6A4;
            }
            .header h1 {
                color: #2CA6A4;
                margin: 0 0 5px 0;
                font-size: 24px;
            }
            .header h3 {
                color: #555;
                margin: 0 0 10px 0;
                font-size: 16px;
                font-weight: normal;
            }
            .header p {
                color: #666;
                margin: 0;
                font-size: 11px;
            }
            .doctor-info {
                text-align: center;
                margin-bottom: 25px;
                padding: 10px;
                background: #f5f5f5;
                border-radius: 5px;
                font-size: 11px;
            }
            .doctor-info p {
                margin: 3px 0;
                color: #555;
            }
            .summary-grid {
                display: table;
                width: 100%;
                margin-bottom: 25px;
                border-collapse: collapse;
            }
            .summary-card {
                display: table-cell;
                width: 25%;
                border: 1px solid #ddd;
                padding: 15px;
                text-align: center;
                background: #f9f9f9;
            }
            .summary-value {
                font-size: 28px;
                font-weight: bold;
                color: #2CA6A4;
            }
            .summary-label {
                font-size: 11px;
                color: #666;
                margin-top: 5px;
            }
            .attendance-stats {
                display: table;
                width: 100%;
                margin-bottom: 25px;
                border-collapse: collapse;
            }
            .attendance-card {
                display: table-cell;
                width: 25%;
                border: 1px solid #ddd;
                padding: 15px;
                text-align: center;
                background: #f9f9f9;
            }
            .attendance-number {
                font-size: 26px;
                font-weight: bold;
            }
            .attendance-label {
                font-size: 11px;
                margin-top: 5px;
            }
            .text-green { color: #28a745; }
            .text-red { color: #dc3545; }
            .text-gray { color: #6c757d; }
            .text-yellow { color: #ffc107; }
            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 15px;
                font-size: 10px;
            }
            th {
                background: #2CA6A4;
                color: white;
                padding: 10px 8px;
                text-align: left;
                font-weight: bold;
            }
            td {
                padding: 8px;
                border-bottom: 1px solid #ddd;
            }
            tr:hover {
                background: #f5f5f5;
            }
            .footer {
                text-align: center;
                margin-top: 30px;
                padding-top: 15px;
                border-top: 1px solid #ddd;
                font-size: 10px;
                color: #666;
            }
            .watermark {
                text-align: center;
                font-size: 9px;
                color: #999;
                margin-top: 10px;
            }
        </style>
    </head>
    <body>
        <div class="header">
            <h1><?php echo $hospital_name; ?></h1>
            <h3>Doctor Performance & Analytics Report</h3>
            <p><?php echo $hospital_address; ?> | Tel: <?php echo $hospital_phone; ?> | Email: <?php echo $hospital_email; ?></p>
        </div>
        
        <div class="doctor-info">
            <p><strong>Doctor Name:</strong> Dr. <?php echo htmlspecialchars($doctor['doctor_name']); ?></p>
            <p><strong>Department:</strong> <?php echo htmlspecialchars($doctor['department_name']); ?></p>
            <p><strong>Specialization:</strong> <?php echo htmlspecialchars($doctor['specialization'] ?? 'General Practice'); ?></p>
            <p><strong>Report Period:</strong> <?php echo date('F d, Y', strtotime($date_from)); ?> - <?php echo date('F d, Y', strtotime($date_to)); ?></p>
            <p><strong>Generated:</strong> <?php echo date('F j, Y g:i A'); ?></p>
        </div>
        
        <div class="summary-grid">
            <div class="summary-card">
                <div class="summary-value"><?php echo number_format($summary['total']); ?></div>
                <div class="summary-label">Total Appointments</div>
            </div>
            <div class="summary-card">
                <div class="summary-value"><?php echo $attendance_rate; ?>%</div>
                <div class="summary-label">Attendance Rate</div>
            </div>
            <div class="summary-card">
                <div class="summary-value"><?php echo $summary['attended']; ?></div>
                <div class="summary-label">Patients Attended</div>
            </div>
            <div class="summary-card">
                <div class="summary-value"><?php echo $no_show_rate; ?>%</div>
                <div class="summary-label">No-Show Rate</div>
            </div>
        </div>
        
        <div class="attendance-stats">
            <div class="attendance-card">
                <div class="attendance-number text-green"><?php echo $summary['attended']; ?></div>
                <div class="attendance-label">✅ Attended (Came)</div>
                <div style="font-size: 9px; color: #666;">Patients who came</div>
            </div>
            <div class="attendance-card">
                <div class="attendance-number text-gray"><?php echo $summary['cancelled']; ?></div>
                <div class="attendance-label">🚫 Cancelled</div>
                <div style="font-size: 9px; color: #666;">Patients who cancelled</div>
            </div>
            <div class="attendance-card">
                <div class="attendance-number text-red"><?php echo $summary['missed']; ?></div>
                <div class="attendance-label">❌ Missed (No Show)</div>
                <div style="font-size: 9px; color: #666;">Did not show up</div>
            </div>
            <div class="attendance-card">
                <div class="attendance-number text-yellow"><?php echo $summary['upcoming']; ?></div>
                <div class="attendance-label">📅 Upcoming</div>
                <div style="font-size: 9px; color: #666;">Scheduled for future</div>
            </div>
        </div>
        
        <h3 style="margin: 20px 0 10px 0; color: #2CA6A4;">Department Distribution of Appointments</h3>
        <table>
            <thead>
                <tr>
                    <th>Department</th>
                    <th>Number of Appointments</th>
                    <th>Percentage</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $total_appts = $summary['total'] > 0 ? $summary['total'] : 1;
                while($dept = $departments_data->fetch_assoc()): 
                    $percentage = round(($dept['count'] / $total_appts) * 100, 1);
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($dept['name']); ?></td>
                    <td><?php echo $dept['count']; ?></td>
                    <td><?php echo $percentage; ?>%</td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        
        <h3 style="margin: 20px 0 10px 0; color: #2CA6A4;">Detailed Appointments Log</h3>
        
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Patient Name</th>
                    <th>Phone</th>
                    <th>Date & Time</th>
                    <th>Symptoms</th>
                    <th>Status</th>
                    <th>Attendance</th>
                    <th>Queue #</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $appointments->data_seek(0);
                while($apt = $appointments->fetch_assoc()): 
                ?>
                <tr>
                    <td>#<?php echo $apt['appointment_id']; ?></td>
                    <td><?php echo htmlspecialchars($apt['patient_name']); ?></td>
                    <td><?php echo $apt['patient_phone']; ?></td>
                    <td><?php echo date('M d, Y h:i A', strtotime($apt['appointment_time'])); ?></td>
                    <td><?php echo htmlspecialchars(substr($apt['symptoms'] ?? '', 0, 40)); ?></td>
                    <td><?php echo $apt['status']; ?></td>
                    <td style="font-weight: bold;"><?php echo $apt['attendance_status']; ?></td>
                    <td><?php echo $apt['queue_number'] ? '#' . str_pad($apt['queue_number'], 3, '0', STR_PAD_LEFT) : 'N/A'; ?></td>
                </tr>
                <?php endwhile; ?>
                <?php if($appointments->num_rows == 0): ?>
                <tr>
                    <td colspan="8" style="text-align: center;">No appointments found in this date range</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="footer">
            <p><strong><?php echo $hospital_name; ?></strong> - Smart Healthcare System</p>
            <p>This report is computer-generated and provides official analytics for the specified period.</p>
            <p>For inquiries, please contact the administration department.</p>
            <div class="watermark">
                <p>© <?php echo date('Y'); ?> <?php echo $hospital_name; ?> - All Rights Reserved</p>
                <p>Report ID: DOC-<?php echo $doctor_id; ?>-<?php echo date('YmdHis'); ?>-<?php echo rand(1000, 9999); ?></p>
            </div>
        </div>
    </body>
    </html>
    <?php
    $html_content = ob_get_clean();
    
    // Configure Dompdf options
    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    $options->set('isPhpEnabled', true);
    
    // Initialize Dompdf
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html_content);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    // Output PDF for download
    $dompdf->stream("doctor_report_{$doctor_id}_{$date_from}_to_{$date_to}.pdf", array("Attachment" => true));
    exit;
}

// =============================================
// HANDLE EXCEL EXPORT
// =============================================
if ($export_format == 'excel') {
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
            m.notes as medical_notes,
            q.queue_number
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN users u ON p.user_id = u.user_id
        LEFT JOIN medical_notes m ON a.appointment_id = m.appointment_id AND m.doctor_id = a.doctor_id
        LEFT JOIN queues q ON a.appointment_id = q.appointment_id
        WHERE a.doctor_id = $doctor_id
        AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
        ORDER BY a.appointment_time DESC
    ";
    
    $export_result = $conn->query($export_query);
    
    // Get summary for Excel
    $summary_result = $conn->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as attended,
            SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status != 'Cancelled' AND appointment_time < NOW() AND status != 'Completed' THEN 1 ELSE 0 END) as missed,
            SUM(CASE WHEN status = 'Confirmed' AND appointment_time > NOW() THEN 1 ELSE 0 END) as upcoming
        FROM appointments
        WHERE doctor_id = $doctor_id
        AND DATE(appointment_time) BETWEEN '$date_from' AND '$date_to'
    ");
    $excel_summary = $summary_result->fetch_assoc();
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="doctor_performance_' . $date_from . '_to_' . $date_to . '.xls"');
    
    echo '<html>';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<title>Dr. ' . htmlspecialchars($doctor['doctor_name']) . ' - Performance Report</title>';
    echo '<style>';
    echo 'body { font-family: Arial, sans-serif; margin: 20px; }';
    echo 'h2 { color: #2CA6A4; }';
    echo 'th { background-color: #2CA6A4; color: white; padding: 10px; font-weight: bold; }';
    echo 'td { padding: 8px; border-bottom: 1px solid #ddd; }';
    echo 'table { border-collapse: collapse; width: 100%; margin-top: 10px; }';
    echo '.header { text-align: center; margin-bottom: 30px; }';
    echo '.footer { text-align: center; margin-top: 30px; font-size: 11px; color: #666; }';
    echo '.summary-table { width: 50%; margin: 20px 0; }';
    echo '.summary-table td { padding: 5px; }';
    echo '</style>';
    echo '</head>';
    echo '<body>';
    
    // Header
    echo '<div class="header">';
    echo '<h2>' . $hospital_name . '</h2>';
    echo '<h3>Doctor Performance Report</h3>';
    echo '<p><strong>Doctor:</strong> Dr. ' . htmlspecialchars($doctor['doctor_name']) . '</p>';
    echo '<p><strong>Department:</strong> ' . htmlspecialchars($doctor['department_name']) . '</p>';
    echo '<p><strong>Report Period:</strong> ' . date('F d, Y', strtotime($date_from)) . ' - ' . date('F d, Y', strtotime($date_to)) . '</p>';
    echo '<p><strong>Generated:</strong> ' . date('Y-m-d H:i:s') . '</p>';
    echo '<hr>';
    echo '</div>';
    
    // Summary
    echo '<h4>Summary Statistics</h4>';
    echo '<table class="summary-table" border="1">';
    echo '<tr><th colspan="2">Performance Metrics</th></tr>';
    echo '<tr><td><strong>Total Appointments:</strong></td><td>' . ($excel_summary['total'] ?? 0) . '</td></tr>';
    echo '<tr><td><strong>Attended (Came):</strong></td><td style="color: green;">' . ($excel_summary['attended'] ?? 0) . '</td></tr>';
    echo '<tr><td><strong>Cancelled:</strong></td><td style="color: orange;">' . ($excel_summary['cancelled'] ?? 0) . '</td></tr>';
    echo '<tr><td><strong>Missed (No Show):</strong></td><td style="color: red;">' . ($excel_summary['missed'] ?? 0) . '</td></tr>';
    echo '<tr><td><strong>Upcoming:</strong></td><td style="color: blue;">' . ($excel_summary['upcoming'] ?? 0) . '</td></tr>';
    $attendance_rate = ($excel_summary['total'] ?? 0) > 0 ? round(($excel_summary['attended'] / $excel_summary['total']) * 100, 1) : 0;
    echo '<tr><td><strong>Attendance Rate:</strong></td><td><strong>' . $attendance_rate . '%</strong></td></tr>';
    echo '</table>';
    
    // Appointments table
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
    echo '<th>Medical Notes</th>';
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
        echo '<td>' . htmlspecialchars(substr($row['medical_notes'] ?? '', 0, 80)) . '</td>';
        echo '</tr>';
    }
    
    echo '</table>';
    
    // Footer
    echo '<div class="footer">';
    echo '<hr>';
    echo '<p>' . $hospital_name . ' - Smart Healthcare System</p>';
    echo '<p>This report is computer-generated. Generated on ' . date('Y-m-d H:i:s') . '</p>';
    echo '<p>© ' . date('Y') . ' ' . $hospital_name . ' - All Rights Reserved</p>';
    echo '</div>';
    
    echo '</body></html>';
    exit;
}

// =============================================
// HANDLE AJAX REQUESTS FOR CHARTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'get_chart_data') {
    $chart_type = $_POST['chart_type'];
    $from = $_POST['date_from'];
    $to = $_POST['date_to'];
    
    $response = ['success' => true, 'data' => []];
    
    switch ($chart_type) {
        case 'appointments_trend':
            $query = "
                SELECT DATE(appointment_time) as date, 
                       COUNT(*) as total,
                       SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed,
                       SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
                       SUM(CASE WHEN status != 'Cancelled' AND appointment_time < NOW() AND status != 'Completed' THEN 1 ELSE 0 END) as missed
                FROM appointments
                WHERE doctor_id = $doctor_id
                AND DATE(appointment_time) BETWEEN '$from' AND '$to'
                GROUP BY DATE(appointment_time)
                ORDER BY date
            ";
            $result = $conn->query($query);
            while ($row = $result->fetch_assoc()) {
                $response['data'][] = $row;
            }
            break;
            
        case 'attendance_stats':
            $query = "
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as attended,
                    SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
                    SUM(CASE WHEN status != 'Cancelled' AND appointment_time < NOW() AND status != 'Completed' THEN 1 ELSE 0 END) as missed,
                    SUM(CASE WHEN status = 'Confirmed' AND appointment_time > NOW() THEN 1 ELSE 0 END) as upcoming
                FROM appointments
                WHERE doctor_id = $doctor_id
                AND DATE(appointment_time) BETWEEN '$from' AND '$to'
            ";
            $result = $conn->query($query);
            $response['data'] = $result->fetch_assoc();
            break;
            
        case 'department_distribution':
            $query = "
                SELECT dpt.name as department, COUNT(*) as count
                FROM appointments a
                JOIN departments dpt ON a.department_id = dpt.department_id
                WHERE a.doctor_id = $doctor_id
                AND DATE(a.appointment_time) BETWEEN '$from' AND '$to'
                GROUP BY dpt.department_id
                ORDER BY count DESC
                LIMIT 6
            ";
            $result = $conn->query($query);
            while ($row = $result->fetch_assoc()) {
                $response['data'][] = $row;
            }
            break;
    }
    
    echo json_encode($response);
    exit;
}

// =============================================
// GET DATA FOR DISPLAY
// =============================================

// Get summary statistics
$result = $conn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as attended,
        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
        SUM(CASE WHEN status != 'Cancelled' AND appointment_time < NOW() AND status != 'Completed' THEN 1 ELSE 0 END) as missed,
        SUM(CASE WHEN status = 'Confirmed' AND appointment_time > NOW() THEN 1 ELSE 0 END) as upcoming
    FROM appointments
    WHERE doctor_id = $doctor_id
    AND DATE(appointment_time) BETWEEN '$date_from' AND '$date_to'
");
$summary = $result->fetch_assoc();

// Average wait time
$wait_result = $conn->query("
    SELECT AVG(TIMESTAMPDIFF(MINUTE, q.created_at, q.updated_at)) as avg_wait
    FROM queues q
    JOIN appointments a ON q.appointment_id = a.appointment_id
    WHERE q.status = 'Completed'
    AND a.doctor_id = $doctor_id
    AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
");
$avg_wait = $wait_result->fetch_assoc()['avg_wait'] ?? 0;

// Average consultation duration (from completed appointments)
$consult_result = $conn->query("
    SELECT AVG(TIMESTAMPDIFF(MINUTE, a.appointment_time, q.updated_at)) as avg_consult
    FROM queues q
    JOIN appointments a ON q.appointment_id = a.appointment_id
    WHERE q.status = 'Completed'
    AND a.doctor_id = $doctor_id
    AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
");
$avg_consult = $consult_result->fetch_assoc()['avg_consult'] ?? 0;

// Attendance rate
$attendance_rate = $summary['total'] > 0 ? round(($summary['attended'] / $summary['total']) * 100) : 0;
$no_show = ($summary['cancelled'] + $summary['missed']);
$no_show_rate = $summary['total'] > 0 ? round(($no_show / $summary['total']) * 100) : 0;

// Get appointments with attendance status
$appointments_query = "
    SELECT 
        a.appointment_id,
        u.name as patient_name,
        u.phone as patient_phone,
        u.email as patient_email,
        dpt.name as department,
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
        m.notes as medical_notes
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    JOIN departments dpt ON a.department_id = dpt.department_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    LEFT JOIN medical_notes m ON a.appointment_id = m.appointment_id AND m.doctor_id = a.doctor_id
    WHERE a.doctor_id = $doctor_id
    AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
    ORDER BY a.appointment_time DESC
    LIMIT 200
";
$appointments = $conn->query($appointments_query);

// Get department distribution for chart
$dept_distribution = $conn->query("
    SELECT dpt.name as department, COUNT(*) as count
    FROM appointments a
    JOIN departments dpt ON a.department_id = dpt.department_id
    WHERE a.doctor_id = $doctor_id
    AND DATE(a.appointment_time) BETWEEN '$date_from' AND '$date_to'
    GROUP BY dpt.department_id
    ORDER BY count DESC
    LIMIT 6
");

// Get recent medical notes
$recent_notes = $conn->query("
    SELECT m.*, u.name as patient_name
    FROM medical_notes m
    JOIN appointments a ON m.appointment_id = a.appointment_id
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    WHERE m.doctor_id = $doctor_id
    ORDER BY m.created_at DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> · Dr. <?php echo htmlspecialchars($doctor['doctor_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #0f172a;
            color: #e2e8f0;
            display: flex;
            min-height: 100vh;
        }
        
        /* Print Styles */
        @media print {
            .sidebar, .filter-section, .export-options, .page-header .header-right, 
            .btn-primary, .no-print, .report-tabs {
                display: none !important;
            }
            .main-content { margin-left: 0 !important; padding: 20px !important; }
            .report-header, .report-footer, .summary-card, .attendance-card, .table-card, .chart-card {
                break-inside: avoid;
                page-break-inside: avoid;
                background: white !important;
                border: 1px solid #ddd !important;
                color: black !important;
            }
            .summary-value, .attendance-number { color: black !important; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #ddd; padding: 8px; }
            th { background: #f2f2f2 !important; color: black !important; }
        }
        
        /* Sidebar */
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
        
        .sidebar-header { margin-bottom: 30px; }
        .logo-area { display: flex; align-items: center; gap: 12px; }
        .logo-icon {
            width: 42px; height: 42px; background: #2CA6A4; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 22px; box-shadow: 0 6px 12px rgba(44,166,164,0.2);
        }
        .logo-text h2 { font-size: 1rem; font-weight: 700; line-height: 1.3; color: #fff; }
        .logo-text span { font-size: 0.75rem; color: #94a3b8; }
        .sidebar-nav { flex: 1; display: flex; flex-direction: column; gap: 5px; }
        .nav-item {
            display: flex; align-items: center; gap: 14px; padding: 12px 16px;
            border-radius: 12px; color: #94a3b8; font-weight: 500;
            transition: all 0.2s; text-decoration: none;
        }
        .nav-item i { width: 22px; font-size: 1.2rem; color: #2CA6A4; }
        .nav-item:hover { background: #2d3748; color: #fff; }
        .nav-item.active { background: #2CA6A4; color: white; }
        .nav-item.active i { color: white; }
        .sidebar-footer { margin-top: auto; padding-top: 20px; border-top: 1px solid #2d3748; }
        .user-info {
            display: flex; align-items: center; gap: 12px; margin-bottom: 15px;
            padding: 10px; background: #2d3748; border-radius: 12px;
        }
        .user-avatar {
            width: 40px; height: 40px; background: #2CA6A4; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: 600; font-size: 1.1rem;
        }
        .user-details { flex: 1; }
        .user-name { font-weight: 600; color: #fff; font-size: 0.9rem; margin-bottom: 2px; }
        .user-role { font-size: 0.75rem; color: #94a3b8; }
        .logout-btn {
            display: flex; align-items: center; gap: 10px; padding: 12px 15px;
            background: #991b1b; border-radius: 12px; color: white;
            text-decoration: none; transition: all 0.2s; font-weight: 500;
        }
        .logout-btn:hover { background: #b91c1c; transform: translateY(-2px); }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
            transition: all 0.2s;
        }
        
        /* Report Header */
        .report-header {
            background: linear-gradient(135deg, #1a1f2e 0%, #0f172a 100%);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            border: 1px solid #2d3748;
            text-align: center;
        }
        .report-header h1 { font-size: 2rem; color: #fff; margin-bottom: 10px; }
        .report-header p { color: #94a3b8; }
        .doctor-info {
            margin-top: 20px; padding-top: 20px; border-top: 1px solid #2d3748;
            display: flex; justify-content: center; gap: 30px; flex-wrap: wrap;
        }
        .doctor-info span { color: #94a3b8; font-size: 0.85rem; }
        .doctor-info i { color: #2CA6A4; margin-right: 8px; }
        
        /* Page Header */
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; flex-wrap: wrap; gap: 15px;
        }
        .header-left h1 { font-size: 24px; font-weight: 700; color: #fff; }
        .header-left p { color: #94a3b8; font-size: 0.9rem; }
        .header-right { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
        .date-range {
            display: flex; align-items: center; gap: 10px;
            background: #2d3748; padding: 8px 15px; border-radius: 40px;
            border: 1px solid #374151;
        }
        .date-range input {
            background: transparent; border: none; color: #fff;
            padding: 5px; font-family: inherit;
        }
        .date-range input:focus { outline: none; }
        .date-range span { color: #2CA6A4; }
        
        /* Export Section */
        .export-section {
            background: #1a1f2e; border: 1px solid #2d3748;
            border-radius: 16px; padding: 20px; margin-bottom: 25px;
        }
        .export-title { color: #fff; margin-bottom: 15px; font-size: 1rem; }
        .export-buttons { display: flex; gap: 15px; flex-wrap: wrap; }
        .export-btn {
            background: #2d3748; border: 1px solid #374151; color: #94a3b8;
            padding: 10px 20px; border-radius: 8px; cursor: pointer;
            display: flex; align-items: center; gap: 8px; transition: all 0.2s;
            font-family: inherit;
        }
        .export-btn:hover { background: #2CA6A4; color: white; }
        
        /* Buttons */
        .btn-primary {
            background: #2CA6A4; color: white; border: none;
            padding: 10px 20px; border-radius: 40px; font-weight: 600;
            cursor: pointer; display: inline-flex; align-items: center;
            gap: 8px; transition: all 0.2s;
        }
        .btn-primary:hover { background: #238b89; transform: translateY(-2px); }
        
        /* Cards */
        .summary-grid {
            display: grid; grid-template-columns: repeat(4, 1fr);
            gap: 20px; margin-bottom: 30px;
        }
        .summary-card {
            background: #1a1f2e; border: 1px solid #2d3748;
            border-radius: 16px; padding: 20px; transition: all 0.2s;
        }
        .summary-card:hover { transform: translateY(-4px); border-color: #2CA6A4; }
        .summary-header {
            display: flex; justify-content: space-between;
            align-items: center; margin-bottom: 15px;
        }
        .summary-header h3 { color: #94a3b8; font-size: 0.9rem; font-weight: 500; }
        .summary-icon {
            width: 40px; height: 40px; background: #2d3748;
            border-radius: 10px; display: flex; align-items: center;
            justify-content: center;
        }
        .summary-icon i { color: #2CA6A4; font-size: 1.2rem; }
        .summary-value { font-size: 1.8rem; font-weight: 700; color: #fff; margin-bottom: 5px; }
        .summary-label { color: #94a3b8; font-size: 0.85rem; }
        
        /* Attendance Stats */
        .attendance-stats {
            display: grid; grid-template-columns: repeat(4, 1fr);
            gap: 15px; margin-bottom: 30px;
        }
        .attendance-card {
            background: #1a1f2e; border: 1px solid #2d3748;
            border-radius: 16px; padding: 20px; text-align: center;
        }
        .attendance-card.attended { border-left: 4px solid #10b981; }
        .attendance-card.missed { border-left: 4px solid #ef4444; }
        .attendance-card.upcoming { border-left: 4px solid #f59e0b; }
        .attendance-card.cancelled { border-left: 4px solid #6b7280; }
        .attendance-number { font-size: 2rem; font-weight: 700; margin-bottom: 5px; }
        .attendance-label { color: #94a3b8; font-size: 0.85rem; }
        
        /* Charts */
        .charts-grid {
            display: grid; grid-template-columns: repeat(2, 1fr);
            gap: 25px; margin-bottom: 30px;
        }
        .chart-card {
            background: #1a1f2e; border: 1px solid #2d3748;
            border-radius: 20px; padding: 25px;
        }
        .chart-card.full-width { grid-column: span 2; }
        .chart-header {
            display: flex; justify-content: space-between;
            align-items: center; margin-bottom: 20px;
        }
        .chart-header h3 { color: #fff; font-size: 1.1rem; font-weight: 600; }
        .chart-container { position: relative; height: 300px; width: 100%; }
        
        /* Tables */
        .table-card {
            background: #1a1f2e; border: 1px solid #2d3748;
            border-radius: 20px; padding: 25px; margin-bottom: 25px;
        }
        .table-header {
            display: flex; justify-content: space-between;
            align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;
        }
        .table-header h3 { color: #fff; font-size: 1.1rem; font-weight: 600; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th {
            text-align: left; padding: 12px 10px; color: #94a3b8;
            font-weight: 500; font-size: 0.85rem; border-bottom: 1px solid #2d3748;
        }
        td {
            padding: 12px 10px; color: #e2e8f0;
            border-bottom: 1px solid #2d3748; font-size: 0.9rem;
        }
        tr:hover td { background: #2d3748; }
        .badge {
            padding: 4px 12px; border-radius: 30px;
            font-size: 0.75rem; font-weight: 500; display: inline-block;
        }
        .badge-success { background: #065f46; color: #34d399; }
        .badge-danger { background: #7f1d1d; color: #f87171; }
        .badge-warning { background: #854d0e; color: #fbbf24; }
        .badge-info { background: #1e3a8a; color: #60a5fa; }
        
        /* Notes Section */
        .notes-card {
            background: #1a1f2e; border: 1px solid #2d3748;
            border-radius: 20px; padding: 25px; margin-bottom: 25px;
        }
        .notes-list { list-style: none; }
        .notes-list li {
            padding: 15px 0;
            border-bottom: 1px solid #2d3748;
        }
        .notes-list li:last-child { border-bottom: none; }
        .note-date { color: #2CA6A4; font-size: 0.8rem; margin-bottom: 5px; }
        .note-patient { font-weight: 600; color: #fff; margin-bottom: 5px; }
        .note-content { color: #94a3b8; font-size: 0.85rem; line-height: 1.5; }
        
        /* Footer */
        .report-footer {
            margin-top: 40px; padding: 20px; background: #1a1f2e;
            border-radius: 16px; border: 1px solid #2d3748;
            text-align: center; font-size: 0.85rem; color: #94a3b8;
        }
        
        /* Responsive */
        @media (max-width: 1200px) {
            .summary-grid, .attendance-stats { grid-template-columns: repeat(2, 1fr); }
            .charts-grid { grid-template-columns: 1fr; }
            .chart-card.full-width { grid-column: span 1; }
        }
        @media (max-width: 992px) {
            .sidebar { width: 80px; padding: 20px 10px; }
            .logo-text, .nav-item span, .user-details, .logout-btn span { display: none; }
            .main-content { margin-left: 80px; }
        }
        @media (max-width: 768px) {
            .page-header { flex-direction: column; }
            .header-right { width: 100%; }
            .date-range { width: 100%; }
            .summary-grid, .attendance-stats { grid-template-columns: 1fr; }
            .export-buttons { flex-direction: column; }
            .export-btn { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
    
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="logo-area">
                <div class="logo-icon"><i class="fas fa-heartbeat"></i></div>
                <div class="logo-text">
                    <h2>Hôpital de la<br>Renaissance</h2>
                    <span>Smart Healthcare</span>
                </div>
            </div>
        </div>
        
        <div class="sidebar-nav">
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="appointments.php" class="nav-item">
                <i class="fas fa-calendar-check"></i>
                <span>Appointments</span>
            </a>
            <a href="patients.php" class="nav-item">
                <i class="fas fa-users"></i>
                <span>My Patients</span>
            </a>
            <a href="queue.php" class="nav-item">
                <i class="fas fa-list-ol"></i>
                <span>Queue</span>
            </a>
            <a href="reports.php" class="nav-item active">
                <i class="fas fa-chart-line"></i>
                <span>Reports</span>
            </a>
            <a href="schedule.php" class="nav-item">
                <i class="fas fa-clock"></i>
                <span>My Schedule</span>
            </a>
            <a href="profile.php" class="nav-item">
                <i class="fas fa-user-md"></i>
                <span>Profile</span>
            </a>
        </div>
        
        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($doctor['doctor_name'], 0, 1)); ?>
                </div>
                <div class="user-details">
                    <div class="user-name">Dr. <?php echo htmlspecialchars($doctor['doctor_name']); ?></div>
                    <div class="user-role"><?php echo htmlspecialchars($doctor['department_name']); ?></div>
                </div>
            </div>
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
    
    <main class="main-content">
        <!-- Report Header -->
        <div class="report-header">
            <h1><i class="fas fa-chart-line"></i> My Performance Report</h1>
            <p>Track your appointment analytics, attendance rates, and patient metrics</p>
            <div class="doctor-info">
                <span><i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($doctor['doctor_name']); ?></span>
                <span><i class="fas fa-stethoscope"></i> <?php echo htmlspecialchars($doctor['department_name']); ?></span>
                <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($doctor['phone']); ?></span>
                <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($doctor['email']); ?></span>
                <span><i class="fas fa-calendar"></i> Period: <?php echo date('M d, Y', strtotime($date_from)); ?> - <?php echo date('M d, Y', strtotime($date_to)); ?></span>
            </div>
        </div>
        
        <!-- Controls -->
        <div class="page-header">
            <div class="header-left">
                <h1>Analytics Dashboard</h1>
                <p>Comprehensive insights and performance metrics</p>
            </div>
            <div class="header-right">
                <div class="date-range">
                    <input type="date" id="date_from" value="<?php echo $date_from; ?>">
                    <span>to</span>
                    <input type="date" id="date_to" value="<?php echo $date_to; ?>">
                </div>
                <button class="btn-primary" onclick="updateReports()">
                    <i class="fas fa-sync-alt"></i> Update
                </button>
            </div>
        </div>
        
        <!-- Export Section -->
        <div class="export-section no-print">
            <div class="export-title">
                <i class="fas fa-download"></i> Export My Report
            </div>
            <div class="export-buttons">
                <button class="export-btn" onclick="exportReport('excel')">
                    <i class="fas fa-file-excel"></i> Export to Excel
                </button>
                <button class="export-btn" onclick="exportReport('pdf')">
                    <i class="fas fa-file-pdf"></i> Export to PDF
                </button>
            </div>
        </div>
        
        <!-- Summary Cards -->
        <div class="summary-grid">
            <div class="summary-card">
                <div class="summary-header">
                    <h3>Total Appointments</h3>
                    <div class="summary-icon"><i class="fas fa-calendar-check"></i></div>
                </div>
                <div class="summary-value"><?php echo number_format($summary['total'] ?? 0); ?></div>
                <div class="summary-label">Total bookings in period</div>
            </div>
            <div class="summary-card">
                <div class="summary-header">
                    <h3>Attendance Rate</h3>
                    <div class="summary-icon"><i class="fas fa-percent"></i></div>
                </div>
                <div class="summary-value"><?php echo $attendance_rate; ?>%</div>
                <div class="summary-label">Patients who attended</div>
            </div>
            <div class="summary-card">
                <div class="summary-header">
                    <h3>Avg Wait Time</h3>
                    <div class="summary-icon"><i class="fas fa-hourglass-half"></i></div>
                </div>
                <div class="summary-value"><?php echo round($avg_wait); ?> min</div>
                <div class="summary-label">Patient average wait time</div>
            </div>
            <div class="summary-card">
                <div class="summary-header">
                    <h3>Avg Consultation</h3>
                    <div class="summary-icon"><i class="fas fa-clock"></i></div>
                </div>
                <div class="summary-value"><?php echo round($avg_consult); ?> min</div>
                <div class="summary-label">Average consultation duration</div>
            </div>
        </div>
        
        <!-- Attendance Statistics -->
        <div class="attendance-stats">
            <div class="attendance-card attended">
                <div class="attendance-number" style="color: #34d399;"><?php echo $summary['attended'] ?? 0; ?></div>
                <div class="attendance-label"><i class="fas fa-check-circle"></i> Attended</div>
                <small>Patients who came</small>
            </div>
            <div class="attendance-card cancelled">
                <div class="attendance-number" style="color: #9ca3af;"><?php echo $summary['cancelled'] ?? 0; ?></div>
                <div class="attendance-label"><i class="fas fa-ban"></i> Cancelled</div>
                <small>Patients who cancelled</small>
            </div>
            <div class="attendance-card missed">
                <div class="attendance-number" style="color: #f87171;"><?php echo $summary['missed'] ?? 0; ?></div>
                <div class="attendance-label"><i class="fas fa-hourglass-end"></i> Missed</div>
                <small>Did not show up</small>
            </div>
            <div class="attendance-card upcoming">
                <div class="attendance-number" style="color: #fbbf24;"><?php echo $summary['upcoming'] ?? 0; ?></div>
                <div class="attendance-label"><i class="fas fa-calendar-day"></i> Upcoming</div>
                <small>Scheduled for future</small>
            </div>
        </div>
        
        <!-- Charts -->
        <div class="charts-grid">
            <div class="chart-card full-width">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-line"></i> Appointments Trend</h3>
                </div>
                <div class="chart-container">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-pie"></i> Attendance Overview</h3>
                </div>
                <div class="chart-container">
                    <canvas id="attendanceChart"></canvas>
                </div>
            </div>
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-bar"></i> Department Distribution</h3>
                </div>
                <div class="chart-container">
                    <canvas id="deptChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Appointments Table -->
        <div class="table-card">
            <div class="table-header">
                <h3><i class="fas fa-list-alt"></i> My Appointments & Attendance Status</h3>
                <span class="badge badge-info"><?php echo $appointments->num_rows; ?> records</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Patient</th>
                            <th>Contact</th>
                            <th>Department</th>
                            <th>Date & Time</th>
                            <th>Symptoms</th>
                            <th>Status</th>
                            <th>Attendance</th>
                            <th>Queue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $appointments->data_seek(0);
                        while($apt = $appointments->fetch_assoc()): 
                            $badgeClass = '';
                            switch($apt['attendance_status']) {
                                case 'Attended': $badgeClass = 'badge-success'; break;
                                case 'Did Not Attend': $badgeClass = 'badge-danger'; break;
                                case 'Missed': $badgeClass = 'badge-warning'; break;
                                default: $badgeClass = 'badge-info';
                            }
                        ?>
                            <tr>
                                <td>#<?php echo $apt['appointment_id']; ?></td>
                                <td><?php echo htmlspecialchars($apt['patient_name']); ?></td>
                                <td><small><?php echo $apt['patient_phone']; ?></small></td>
                                <td><?php echo htmlspecialchars($apt['department']); ?></td>
                                <td><?php echo date('M d, h:i A', strtotime($apt['appointment_time'])); ?></td>
                                <td><small><?php echo htmlspecialchars(substr($apt['symptoms'] ?? '', 0, 30)); ?></small></td>
                                <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $apt['status']; ?></span></td>
                                <td><?php echo $apt['attendance_status']; ?></td>
                                <td><?php echo $apt['queue_number'] ? '#' . str_pad($apt['queue_number'], 3, '0', STR_PAD_LEFT) : 'N/A'; ?></td>
                            </tr>
                        <?php endwhile; ?>
                        <?php if($appointments->num_rows == 0): ?>
                            <tr>
                                <td colspan="9" style="text-align: center;">No appointments found in this date range</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Recent Medical Notes -->
        <div class="notes-card">
            <div class="table-header">
                <h3><i class="fas fa-notes-medical"></i> Recent Medical Notes</h3>
                <span class="badge badge-info"><?php echo $recent_notes->num_rows; ?> recent notes</span>
            </div>
            <ul class="notes-list">
                <?php if($recent_notes->num_rows > 0): ?>
                    <?php while($note = $recent_notes->fetch_assoc()): ?>
                        <li>
                            <div class="note-date">
                                <i class="fas fa-clock"></i> <?php echo date('M d, Y g:i A', strtotime($note['created_at'])); ?>
                            </div>
                            <div class="note-patient">
                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($note['patient_name']); ?>
                            </div>
                            <div class="note-content">
                                <?php echo nl2br(htmlspecialchars(substr($note['notes'], 0, 150))); ?>
                                <?php if(strlen($note['notes']) > 150): ?>...<?php endif; ?>
                            </div>
                        </li>
                    <?php endwhile; ?>
                <?php else: ?>
                    <li style="text-align: center; color: #94a3b8;">No medical notes found in this period</li>
                <?php endif; ?>
            </ul>
        </div>
        
        <!-- Report Footer -->
        <div class="report-footer">
            <p><strong>Hôpital de la Renaissance</strong> - Smart Healthcare System</p>
            <p>This report is computer-generated. For inquiries, please contact administration.</p>
            <p><i class="fas fa-chart-line"></i> Report includes attendance tracking, appointment analytics, and performance metrics</p>
            <p>© <?php echo date('Y'); ?> Hôpital de la Renaissance - All Rights Reserved</p>
        </div>
    </main>
    
    <script>
        let trendChart, attendanceChart, deptChart;
        
        document.addEventListener('DOMContentLoaded', function() {
            loadAllCharts();
        });
        
        function loadAllCharts() {
            loadTrendChart();
            loadAttendanceChart();
            loadDeptChart();
        }
        
        function loadTrendChart() {
            const from = document.getElementById('date_from').value;
            const to = document.getElementById('date_to').value;
            
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=get_chart_data&chart_type=appointments_trend&date_from=' + from + '&date_to=' + to
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const ctx = document.getElementById('trendChart').getContext('2d');
                    if (trendChart) trendChart.destroy();
                    
                    const dates = data.data.map(d => d.date);
                    const completed = data.data.map(d => d.completed);
                    const cancelled = data.data.map(d => d.cancelled);
                    const missed = data.data.map(d => d.missed);
                    
                    trendChart = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: dates,
                            datasets: [{
                                label: 'Attended',
                                data: completed,
                                borderColor: '#34d399',
                                backgroundColor: 'rgba(52, 211, 153, 0.1)',
                                tension: 0.4,
                                fill: true
                            }, {
                                label: 'Missed',
                                data: missed,
                                borderColor: '#fbbf24',
                                backgroundColor: 'transparent',
                                tension: 0.4
                            }, {
                                label: 'Cancelled',
                                data: cancelled,
                                borderColor: '#f87171',
                                backgroundColor: 'transparent',
                                tension: 0.4
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { labels: { color: '#94a3b8' } } },
                            scales: {
                                y: { grid: { color: '#2d3748' }, ticks: { color: '#94a3b8' } },
                                x: { grid: { display: false }, ticks: { color: '#94a3b8' } }
                            }
                        }
                    });
                }
            });
        }
        
        function loadAttendanceChart() {
            const from = document.getElementById('date_from').value;
            const to = document.getElementById('date_to').value;
            
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=get_chart_data&chart_type=attendance_stats&date_from=' + from + '&date_to=' + to
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    const ctx = document.getElementById('attendanceChart').getContext('2d');
                    if (attendanceChart) attendanceChart.destroy();
                    
                    attendanceChart = new Chart(ctx, {
                        type: 'doughnut',
                        data: {
                            labels: ['Attended', 'Cancelled', 'Missed', 'Upcoming'],
                            datasets: [{
                                data: [
                                    data.data.attended || 0,
                                    data.data.cancelled || 0,
                                    data.data.missed || 0,
                                    data.data.upcoming || 0
                                ],
                                backgroundColor: ['#34d399', '#9ca3af', '#f87171', '#fbbf24'],
                                borderWidth: 0
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { position: 'bottom', labels: { color: '#94a3b8' } } }
                        }
                    });
                }
            });
        }
        
        function loadDeptChart() {
            const from = document.getElementById('date_from').value;
            const to = document.getElementById('date_to').value;
            
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=get_chart_data&chart_type=department_distribution&date_from=' + from + '&date_to=' + to
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    const ctx = document.getElementById('deptChart').getContext('2d');
                    if (deptChart) deptChart.destroy();
                    
                    const departments = data.data.map(d => d.department);
                    const counts = data.data.map(d => d.count);
                    
                    deptChart = new Chart(ctx, {
                        type: 'bar',
                        data: {
                            labels: departments,
                            datasets: [{
                                label: 'Appointments',
                                data: counts,
                                backgroundColor: '#2CA6A4',
                                borderRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { labels: { color: '#94a3b8' } } },
                            scales: {
                                y: { grid: { color: '#2d3748' }, ticks: { color: '#94a3b8' } },
                                x: { grid: { display: false }, ticks: { color: '#94a3b8' } }
                            }
                        }
                    });
                } else {
                    // Fallback data if no real data
                    const ctx = document.getElementById('deptChart').getContext('2d');
                    if (deptChart) deptChart.destroy();
                    
                    deptChart = new Chart(ctx, {
                        type: 'bar',
                        data: {
                            labels: ['No Data Available'],
                            datasets: [{
                                label: 'Appointments',
                                data: [0],
                                backgroundColor: '#2CA6A4',
                                borderRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { labels: { color: '#94a3b8' } } },
                            scales: {
                                y: { grid: { color: '#2d3748' }, ticks: { color: '#94a3b8' } },
                                x: { grid: { display: false }, ticks: { color: '#94a3b8' } }
                            }
                        }
                    });
                }
            });
        }
        
        function updateReports() {
            const from = document.getElementById('date_from').value;
            const to = document.getElementById('date_to').value;
            window.location.href = 'reports.php?date_from=' + from + '&date_to=' + to;
        }
        
        function exportReport(format) {
            const from = document.getElementById('date_from').value;
            const to = document.getElementById('date_to').value;
            window.open('reports.php?export=' + format + '&date_from=' + from + '&date_to=' + to, '_blank');
        }
    </script>
</body>
</html>