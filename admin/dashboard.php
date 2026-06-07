<?php
// admin/index.php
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

$page_title = 'Dashboard';

// Get statistics
$stats = [];

// Total patients
$result = $conn->query("SELECT COUNT(*) as total FROM patients");
$stats['total_patients'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total doctors
$result = $conn->query("SELECT COUNT(*) as total FROM doctors");
$stats['total_doctors'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total appointments today
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE DATE(appointment_time) = CURDATE()");
$stats['today_appointments'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total in queue
$result = $conn->query("SELECT COUNT(*) as total FROM queues WHERE status = 'Waiting'");
$stats['in_queue'] = $result ? $result->fetch_assoc()['total'] : 0;

// Pending appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE status = 'Pending'");
$stats['pending_appointments'] = $result ? $result->fetch_assoc()['total'] : 0;

// Completed today
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE status = 'Completed' AND DATE(appointment_time) = CURDATE()");
$stats['completed_today'] = $result ? $result->fetch_assoc()['total'] : 0;

// Get recent appointments - FIXED: Use proper joins with correct table aliases
$recent = $conn->query("
    SELECT a.*, u.name as patient_name, doc_user.name as doctor_name, dept.name as department
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    JOIN doctors d ON a.doctor_id = d.doctor_id
    JOIN users doc_user ON d.user_id = doc_user.user_id
    JOIN departments dept ON d.department_id = dept.department_id
    ORDER BY a.appointment_time DESC
    LIMIT 10
");

// Get queue status by department - FIXED: Simplified query that actually works
$queue_status = $conn->query("
    SELECT 
        d.name as department,
        COUNT(CASE WHEN q.status = 'Waiting' THEN 1 END) as waiting,
        COUNT(CASE WHEN q.status = 'In Progress' THEN 1 END) as serving
    FROM departments d
    LEFT JOIN doctors doc ON d.department_id = doc.department_id
    LEFT JOIN appointments a ON doc.doctor_id = a.doctor_id AND DATE(a.appointment_time) = CURDATE()
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    GROUP BY d.department_id
");

// Get department count safely
$dept_result = $conn->query("SELECT COUNT(*) as total FROM departments");
$dept_count = ($dept_result && $dept_result->num_rows > 0) ? $dept_result->fetch_assoc()['total'] : 0;

// Get user count safely
$user_result = $conn->query("SELECT COUNT(*) as total FROM users");
$user_count = ($user_result && $user_result->num_rows > 0) ? $user_result->fetch_assoc()['total'] : 0;

// Get today's queue count safely
$queue_count_result = $conn->query("SELECT COUNT(*) as total FROM queues WHERE DATE(created_at) = CURDATE()");
$queue_count = ($queue_count_result && $queue_count_result->num_rows > 0) ? $queue_count_result->fetch_assoc()['total'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard · Hôpital de la Renaissance</title>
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

        /* Sidebar - Dark Theme */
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

        /* Header */
        .admin-header {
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

        .notification-icon {
            position: relative;
            cursor: pointer;
            width: 45px;
            height: 45px;
            background: #2d3748;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #374151;
        }

        .notification-icon i {
            color: #94a3b8;
            font-size: 1.2rem;
        }

        .badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #2CA6A4;
            color: white;
            font-size: 0.7rem;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #1a1f2e;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 25px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
            transition: all 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            border-color: #2CA6A4;
            box-shadow: 0 10px 30px rgba(44,166,164,0.1);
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
            font-size: 2.2rem;
            font-weight: 700;
            color: #fff;
            margin-bottom: 5px;
        }

        .stat-change {
            color: #10b981;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Charts Row */
        .charts-row {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
            margin-bottom: 30px;
        }

        .chart-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .chart-header h3 {
            color: #fff;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .chart-header select {
            background: #2d3748;
            border: 1px solid #374151;
            color: #fff;
            padding: 8px 12px;
            border-radius: 8px;
            outline: none;
        }

        /* Queue List */
        .queue-list {
            margin-top: 15px;
        }

        .queue-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #2d3748;
        }

        .queue-item:last-child {
            border-bottom: none;
        }

        .queue-info h4 {
            color: #fff;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .queue-info p {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .queue-numbers {
            display: flex;
            gap: 20px;
        }

        .queue-numbers span {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #94a3b8;
        }

        .queue-numbers i {
            color: #2CA6A4;
        }

        /* Tables */
        .table-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .table-header h3 {
            color: #fff;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .table-header a {
            color: #2CA6A4;
            text-decoration: none;
            font-size: 0.9rem;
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

        .status-badge {
            padding: 5px 12px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
        }

        .status-pending {
            background: #854d0e;
            color: #fbbf24;
        }

        .status-confirmed {
            background: #065f46;
            color: #34d399;
        }

        .status-completed {
            background: #1e3a8a;
            color: #60a5fa;
        }

        .status-waiting {
            background: #92400e;
            color: #fbbf24;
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
            margin: 0 3px;
        }

        .btn-icon:hover {
            background: #2CA6A4;
            color: white;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-top: 25px;
        }

        .action-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            transition: all 0.2s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }

        .action-card:hover {
            border-color: #2CA6A4;
            transform: translateY(-4px);
        }

        .action-card i {
            font-size: 2rem;
            color: #2CA6A4;
            margin-bottom: 10px;
        }

        .action-card span {
            display: block;
            font-weight: 500;
            color: #fff;
        }

        .action-card small {
            color: #94a3b8;
            font-size: 0.8rem;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .charts-row {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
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
            
            .quick-actions {
                grid-template-columns: 1fr;
            }
            
            .admin-header {
                flex-direction: column;
                gap: 15px;
            }
            
            .header-right {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
    <!-- Include Sidebar -->
    <?php include 'sidebar.php'; ?>
    
    <!-- Main Content -->
    <main class="main-content">
        <!-- Header -->
        <?php include 'header.php'; ?>
        
        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Total Patients</h3>
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['total_patients']; ?></div>
                <div class="stat-change">
                    <i class="fas fa-arrow-up"></i> +12% this month
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Total Doctors</h3>
                    <div class="stat-icon">
                        <i class="fas fa-user-md"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['total_doctors']; ?></div>
                <div class="stat-change">
                    <i class="fas fa-arrow-up"></i> +2 this month
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Today's Appointments</h3>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['today_appointments']; ?></div>
                <div class="stat-change">
                    <i class="fas fa-clock"></i> <?php echo $stats['completed_today']; ?> completed
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>In Queue</h3>
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $stats['in_queue']; ?></div>
                <div class="stat-change">
                    <i class="fas fa-hourglass-half"></i> <?php echo $stats['pending_appointments']; ?> pending
                </div>
            </div>
        </div>
        
        <!-- Charts Row -->
        <div class="charts-row">
            <!-- Recent Appointments -->
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-clock" style="color: #2CA6A4; margin-right: 10px;"></i> Recent Appointments</h3>
                    <a href="appointments.php" style="color: #2CA6A4; text-decoration: none;">View All →</a>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Doctor</th>
                            <th>Department</th>
                            <th>Time</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recent && $recent->num_rows > 0): ?>
                            <?php while($app = $recent->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($app['patient_name']); ?></td>
                                <td>Dr. <?php echo htmlspecialchars($app['doctor_name']); ?></td>
                                <td><?php echo htmlspecialchars($app['department']); ?></td>
                                <td><?php echo date('h:i A', strtotime($app['appointment_time'])); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower($app['status']); ?>">
                                        <?php echo $app['status']; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: #94a3b8;">No recent appointments found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Queue Status -->
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-users" style="color: #2CA6A4; margin-right: 10px;"></i> Queue Status</h3>
                </div>
                
                <div class="queue-list">
                    <?php if ($queue_status && $queue_status->num_rows > 0): ?>
                        <?php while($q = $queue_status->fetch_assoc()): ?>
                            <div class="queue-item">
                                <div class="queue-info">
                                    <h4><?php echo htmlspecialchars($q['department']); ?></h4>
                                    <p><?php echo $q['waiting']; ?> patients waiting</p>
                                </div>
                                <div class="queue-numbers">
                                    <span><i class="fas fa-hourglass-half"></i> <?php echo $q['waiting']; ?></span>
                                    <span><i class="fas fa-stethoscope"></i> <?php echo $q['serving']; ?></span>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p style="color: #94a3b8; text-align: center; padding: 20px;">No active queues</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="patients.php?action=add" class="action-card">
                <i class="fas fa-user-plus"></i>
                <span>Add Patient</span>
                <small>Register new patient</small>
            </a>
            <a href="doctors.php?action=add" class="action-card">
                <i class="fas fa-user-md"></i>
                <span>Add Doctor</span>
                <small>Register new doctor</small>
            </a>
            <a href="appointments.php?action=new" class="action-card">
                <i class="fas fa-calendar-plus"></i>
                <span>New Appointment</span>
                <small>Schedule appointment</small>
            </a>
            <a href="reports.php" class="action-card">
                <i class="fas fa-chart-line"></i>
                <span>Reports</span>
                <small>View analytics</small>
            </a>
        </div>
        
        <!-- System Overview -->
        <div class="table-card" style="margin-top: 25px;">
            <div class="table-header">
                <h3><i class="fas fa-shield-alt" style="color: #2CA6A4; margin-right: 10px;"></i> System Overview</h3>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                <div style="background: #2d3748; padding: 20px; border-radius: 16px;">
                    <p style="color: #94a3b8; margin-bottom: 5px;">Departments</p>
                    <h3 style="color: #fff; font-size: 1.8rem;"><?php echo $dept_count; ?></h3>
                </div>
                <div style="background: #2d3748; padding: 20px; border-radius: 16px;">
                    <p style="color: #94a3b8; margin-bottom: 5px;">Total Users</p>
                    <h3 style="color: #fff; font-size: 1.8rem;"><?php echo $user_count; ?></h3>
                </div>
                <div style="background: #2d3748; padding: 20px; border-radius: 16px;">
                    <p style="color: #94a3b8; margin-bottom: 5px;">Today's Queue</p>
                    <h3 style="color: #fff; font-size: 1.8rem;"><?php echo $queue_count; ?></h3>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Simple function to toggle mobile menu if needed
        function toggleSidebar() {
            // Implement if needed for mobile
        }
    </script>
</body>
</html>