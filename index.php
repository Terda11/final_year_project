<?php
/*
 Smart Hospital Queue Management
 index.php - Modern Landing Page with Real Database Data
*/

// Start session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// =============================
// HANDLE APPOINTMENT TRACKING
// =============================
$track_error = '';
$track_success = '';
$appointment_details = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['track_appointment'])) {
    $email_or_phone = trim($_POST['track_email'] ?? '');
    $appointment_id = trim($_POST['track_appointment_id'] ?? '');
    
    // First get the user by email/phone
    $user_query = "SELECT user_id FROM users WHERE email = ? OR phone = ?";
    $user_stmt = $conn->prepare($user_query);
    $user_stmt->bind_param("ss", $email_or_phone, $email_or_phone);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    
    if ($user_row = $user_result->fetch_assoc()) {
        $user_id = $user_row['user_id'];
        
        // Then get patient_id from patients table
        $patient_query = "SELECT patient_id FROM patients WHERE user_id = ?";
        $patient_stmt = $conn->prepare($patient_query);
        $patient_stmt->bind_param("i", $user_id);
        $patient_stmt->execute();
        $patient_result = $patient_stmt->get_result();
        
        if ($patient_row = $patient_result->fetch_assoc()) {
            $patient_id = $patient_row['patient_id'];
            
            // Now get the appointment details
            $query = "SELECT a.*, 
                             u.name as patient_name,
                             doc_user.name as doctor_name,
                             d.name as department_name,
                             q.queue_number,
                             q.status as queue_status
                      FROM appointments a
                      JOIN patients p ON a.patient_id = p.patient_id
                      JOIN users u ON p.user_id = u.user_id
                      JOIN doctors doc ON a.doctor_id = doc.doctor_id
                      JOIN users doc_user ON doc.user_id = doc_user.user_id
                      JOIN departments d ON doc.department_id = d.department_id
                      LEFT JOIN queues q ON a.appointment_id = q.appointment_id
                      WHERE a.patient_id = ? AND a.appointment_id = ?";
            
            $app_stmt = $conn->prepare($query);
            $app_stmt->bind_param("ii", $patient_id, $appointment_id);
            $app_stmt->execute();
            $result = $app_stmt->get_result();
            
            if ($appointment = $result->fetch_assoc()) {
                $appointment_details = $appointment;
                $track_success = "Appointment found!";
            } else {
                $track_error = "No appointment found with this ID";
            }
        } else {
            $track_error = "No patient record found";
        }
    } else {
        $track_error = "No user found with this email/phone";
    }
}

// =============================
// HANDLE STAFF LOGIN
// =============================
$login_error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['staff_login'])) {
    $email_or_phone = trim($_POST['email_or_phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'doctor';

    if (empty($email_or_phone) || empty($password)) {
        $login_error = "Please fill in all fields";
    } else {
        $query = "SELECT u.*, d.doctor_id
                  FROM users u
                  LEFT JOIN doctors d ON u.user_id = d.user_id
                  WHERE (u.email = ? OR u.phone = ?) AND u.role = ?
                  LIMIT 1";

        $stmt = $conn->prepare($query);
        $stmt->bind_param("sss", $email_or_phone, $email_or_phone, $role);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            // Direct comparison - no hashing
            if ($password === $user['password']) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['doctor_id'] = $user['doctor_id'] ?? null;

                if ($user['role'] == 'doctor') {
                    header("Location: doctor/dashboard.php");
                    exit();
                } elseif ($user['role'] == 'admin') {
                    header("Location: admin/dashboard.php");
                    exit();
                }
            } else {
                $login_error = "Invalid password";
            }
        } else {
            $login_error = "User not found with this email/phone and role";
        }
    }
}

// =============================
// GET DEPARTMENTS WITH REAL DATA
// =============================
$departments_query = "
    SELECT d.*, 
           COUNT(DISTINCT doc.doctor_id) as doctor_count,
           (SELECT COUNT(*) FROM appointments a 
            JOIN doctors doc2 ON a.doctor_id = doc2.doctor_id 
            WHERE doc2.department_id = d.department_id 
            AND DATE(a.appointment_time) = CURDATE()) as today_appointments
    FROM departments d
    LEFT JOIN doctors doc ON d.department_id = doc.department_id
    GROUP BY d.department_id
    ORDER BY d.name";
$departments = $conn->query($departments_query);

// =============================
// GET DOCTORS WITH REAL DATA
// =============================
$doctors_query = "
    SELECT u.name, 
           d.specialization, 
           dept.name as department_name,
           d.start_time, 
           d.end_time, 
           d.doctor_id,
           (SELECT COUNT(*) FROM appointments a 
            WHERE a.doctor_id = d.doctor_id 
            AND DATE(a.appointment_time) = CURDATE()) as today_appointments
    FROM doctors d
    JOIN users u ON d.user_id = u.user_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE u.role = 'doctor'
    ORDER BY dept.name, u.name";
$doctors = $conn->query($doctors_query);

// =============================
// GET TODAY'S REAL STATS
// =============================
$stats = [];

// Total patients today
$result = $conn->query("SELECT COUNT(DISTINCT patient_id) as total FROM appointments WHERE DATE(appointment_time) = CURDATE()");
$stats['today_patients'] = $result->fetch_assoc()['total'] ?: 0;

// Active doctors today
$result = $conn->query("SELECT COUNT(DISTINCT doctor_id) as total FROM appointments WHERE DATE(appointment_time) = CURDATE()");
$stats['active_doctors'] = $result->fetch_assoc()['total'] ?: 0;

// Total departments
$result = $conn->query("SELECT COUNT(*) as total FROM departments");
$stats['total_departments'] = $result->fetch_assoc()['total'];

// Total doctors
$result = $conn->query("SELECT COUNT(*) as total FROM doctors");
$stats['total_doctors'] = $result->fetch_assoc()['total'];

// Get live queue data for display
$live_queues_query = "
    SELECT 
        d.name AS department_name,
        COUNT(CASE WHEN q.status = 'Waiting' THEN 1 END) AS waiting_count,
        (
            SELECT q2.queue_number
            FROM queues q2
            JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
            JOIN doctors doc2 ON a2.doctor_id = doc2.doctor_id
            WHERE doc2.department_id = d.department_id
              AND q2.status = 'In Progress'
              AND DATE(a2.appointment_time) = CURDATE()
            ORDER BY q2.updated_at DESC
            LIMIT 1
        ) AS current_serving
    FROM departments d
    LEFT JOIN doctors doc ON d.department_id = doc.department_id
    LEFT JOIN appointments a ON doc.doctor_id = a.doctor_id AND DATE(a.appointment_time) = CURDATE()
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    GROUP BY d.department_id
    HAVING waiting_count > 0 OR current_serving IS NOT NULL
    ORDER BY waiting_count DESC
    LIMIT 3";
$live_queues = $conn->query($live_queues_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hôpital de la Renaissance · Smart Healthcare System</title>
    <!-- Fonts & Icons -->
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

        /* Modern Dark Theme */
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
            --gradient-1: linear-gradient(135deg, #2CA6A4 0%, #1e293b 100%);
            --gradient-2: linear-gradient(135deg, #8b5cf6 0%, #2CA6A4 100%);
            --shadow-sm: 0 4px 6px rgba(0, 0, 0, 0.3);
            --shadow-md: 0 10px 15px rgba(0, 0, 0, 0.4);
            --shadow-lg: 0 20px 25px rgba(0, 0, 0, 0.5);
            --glow: 0 0 20px rgba(44, 166, 164, 0.3);
        }

        /* Container */
        .container {
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        /* Header */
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
            max-width: 1280px;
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
            letter-spacing: -0.5px;
        }

        .logo-text span {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .nav-links {
            display: flex;
            gap: 2rem;
            align-items: center;
        }

        .nav-link {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-link:hover {
            color: var(--primary);
        }

        /* Buttons */
        .btn {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            box-shadow: var(--shadow-sm);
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

        /* Hero Section */
        .hero {
            padding: 4rem 0;
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, rgba(44,166,164,0.1) 0%, transparent 70%);
            border-radius: 50%;
            z-index: -1;
        }

        .hero-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
        }

        .hero-content h2 {
            font-size: 3.5rem;
            font-weight: 800;
            line-height: 1.2;
            margin-bottom: 1.5rem;
        }

        .hero-content .gradient-text {
            background: var(--gradient-2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .hero-content p {
            font-size: 1.1rem;
            color: var(--text-secondary);
            margin-bottom: 2rem;
            max-width: 90%;
        }

        .stats-row {
            display: flex;
            gap: 2rem;
            margin-top: 2rem;
        }

        .stat-item {
            text-align: center;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        /* Tracking Card */
        .tracking-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
        }

        .tracking-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .tracking-header h3 {
            font-size: 1.5rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .tracking-header p {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .tracking-form .input-group {
            margin-bottom: 1rem;
        }

        .tracking-form label {
            display: block;
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .tracking-form input {
            width: 100%;
            padding: 1rem;
            background: #334155;
            border: 1px solid var(--card-border);
            border-radius: 12px;
            color: var(--text-primary);
            font-size: 1rem;
            transition: all 0.3s;
        }

        .tracking-form input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(44,166,164,0.2);
        }

        .tracking-form input::placeholder {
            color: var(--text-muted);
        }

        .tracking-result {
            margin-top: 1.5rem;
            padding: 1.5rem;
            background: #334155;
            border-radius: 16px;
            animation: slideUp 0.5s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .appointment-detail {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--card-border);
        }

        .appointment-detail:last-child {
            border-bottom: none;
        }

        .detail-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .detail-value {
            font-weight: 600;
            color: var(--text-primary);
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .status-Confirmed, .status-Completed {
            background: rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .status-Pending, .status-Waiting {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
        }

        .status-Cancelled, .status-Skipped {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        .status-In Progress {
            background: rgba(59, 130, 246, 0.2);
            color: #3b82f6;
        }

        /* Live Queue Section */
        .live-queue {
            margin: 2rem 0 4rem;
        }

        .queue-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .queue-department-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 1.5rem;
            transition: all 0.3s;
        }

        .queue-department-card:hover {
            border-color: var(--primary);
            transform: translateY(-4px);
            box-shadow: var(--glow);
        }

        .queue-department-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .queue-department-header h4 {
            color: var(--text-primary);
            font-size: 1.1rem;
        }

        .waiting-count {
            background: var(--primary);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .now-serving {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 1rem;
            border-top: 1px solid var(--card-border);
        }

        .now-serving .label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .now-serving .number {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
        }

        /* Services Section */
        .section {
            padding: 4rem 0;
        }

        .section-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .section-header h2 {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1rem;
        }

        .section-header p {
            color: var(--text-secondary);
            font-size: 1.1rem;
            max-width: 600px;
            margin: 0 auto;
        }

        .services-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
        }

        .service-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 2rem;
            transition: all 0.3s;
        }

        .service-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary);
            box-shadow: var(--glow);
        }

        .service-icon {
            width: 60px;
            height: 60px;
            background: rgba(44,166,164,0.1);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1.5rem;
        }

        .service-icon i {
            font-size: 2rem;
            color: var(--primary);
        }

        .service-card h3 {
            font-size: 1.3rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .service-card p {
            color: var(--text-secondary);
            font-size: 0.95rem;
            margin-bottom: 1rem;
            line-height: 1.6;
        }

        .service-stats {
            display: flex;
            gap: 1rem;
            font-size: 0.9rem;
            color: var(--text-secondary);
        }

        .service-stats i {
            color: var(--primary);
            margin-right: 0.3rem;
        }

        /* Doctors Section */
        .doctors-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
        }

        .doctor-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 2rem;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }

        .doctor-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary);
        }

        .doctor-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
        }

        .doctor-avatar {
            width: 80px;
            height: 80px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1.5rem;
            font-size: 2rem;
            color: white;
            font-weight: 600;
        }

        .doctor-card h3 {
            font-size: 1.3rem;
            color: var(--text-primary);
            margin-bottom: 0.3rem;
        }

        .doctor-specialty {
            color: var(--primary);
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .doctor-dept {
            color: var(--text-secondary);
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .doctor-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.9rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }

        .doctor-meta i {
            color: var(--primary);
            width: 16px;
        }

        .availability {
            display: inline-block;
            padding: 0.3rem 1rem;
            background: rgba(16, 185, 129, 0.1);
            border-radius: 30px;
            color: #10b981;
            font-size: 0.85rem;
            font-weight: 500;
        }

        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            animation: slideIn 0.3s ease;
        }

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

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        /* Staff Login Button */
        .staff-login-btn {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            width: 56px;
            height: 56px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            z-index: 1000;
            box-shadow: var(--shadow-lg);
        }

        .staff-login-btn:hover {
            transform: scale(1.1);
            border-color: var(--primary);
            box-shadow: var(--glow);
        }

        .staff-login-btn i {
            color: var(--primary);
            font-size: 1.5rem;
        }

        /* ========== IMPROVED STAFF LOGIN OVERLAY DESIGN ========== */
        .staff-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.85);
            backdrop-filter: blur(16px);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 2000;
            animation: fadeIn 0.2s ease;
        }

        .staff-overlay.active {
            display: flex;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .staff-login-card {
            background: linear-gradient(145deg, #1e293b 0%, #0f172a 100%);
            border: 1px solid rgba(44, 166, 164, 0.4);
            border-radius: 40px;
            padding: 2.5rem 2rem;
            width: 90%;
            max-width: 440px;
            position: relative;
            animation: modalGlide 0.4s cubic-bezier(0.2, 0.9, 0.4, 1.1);
            box-shadow: 0 25px 45px rgba(0, 0, 0, 0.6), 0 0 0 1px rgba(44, 166, 164, 0.2);
            backdrop-filter: blur(4px);
        }

        @keyframes modalGlide {
            from {
                opacity: 0;
                transform: scale(0.92) translateY(20px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        .close-overlay {
            position: absolute;
            top: 1.2rem;
            right: 1.5rem;
            background: rgba(255, 255, 255, 0.05);
            border: none;
            color: var(--text-secondary);
            font-size: 1.4rem;
            cursor: pointer;
            width: 34px;
            height: 34px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }

        .close-overlay:hover {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            transform: rotate(90deg);
        }

        .staff-login-card h2 {
            font-size: 1.9rem;
            font-weight: 700;
            background: linear-gradient(135deg, #fff, var(--primary-light));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 0.4rem;
            text-align: center;
            letter-spacing: -0.3px;
        }

        .staff-login-sub {
            text-align: center;
            color: var(--text-muted);
            font-size: 0.85rem;
            margin-bottom: 2rem;
            border-bottom: 1px dashed var(--card-border);
            display: inline-block;
            width: auto;
            margin-left: auto;
            margin-right: auto;
            padding-bottom: 0.5rem;
        }

        .role-selector {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            background: #0f172a;
            padding: 0.5rem;
            border-radius: 60px;
            border: 1px solid var(--card-border);
        }

        .role-btn {
            flex: 1;
            padding: 0.85rem 0.5rem;
            background: transparent;
            border: none;
            border-radius: 50px;
            color: var(--text-secondary);
            cursor: pointer;
            transition: all 0.25s;
            font-weight: 600;
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .role-btn i {
            font-size: 1.1rem;
        }

        .role-btn.active {
            background: var(--primary);
            color: white;
            box-shadow: 0 4px 12px rgba(44, 166, 164, 0.4);
        }

        .role-btn:not(.active):hover {
            background: rgba(44, 166, 164, 0.15);
            color: var(--primary-light);
        }

        .input-group {
            margin-bottom: 1.4rem;
        }

        .input-group label {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--text-primary);
            font-size: 0.85rem;
            font-weight: 500;
            margin-bottom: 0.6rem;
            letter-spacing: 0.3px;
        }

        .input-group label i {
            color: var(--primary);
            font-size: 0.9rem;
        }

        .input-group input {
            width: 100%;
            padding: 1rem 1.2rem;
            background: #0f172a;
            border: 1.5px solid var(--card-border);
            border-radius: 28px;
            color: var(--text-primary);
            font-size: 1rem;
            transition: all 0.25s;
            font-family: 'Inter', sans-serif;
        }

        .input-group input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(44, 166, 164, 0.3);
            background: #1a2538;
        }

        .input-group input::placeholder {
            color: var(--text-muted);
            font-weight: 400;
        }

        .staff-login-card .btn-primary {
            width: 100%;
            padding: 1rem;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 700;
            background: linear-gradient(95deg, var(--primary), #1f7f7d);
            border: none;
            margin-top: 0.8rem;
            letter-spacing: 0.5px;
            box-shadow: 0 6px 14px rgba(0, 0, 0, 0.3);
        }

        .staff-login-card .btn-primary:hover {
            background: linear-gradient(95deg, var(--primary-dark), #166b69);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(44, 166, 164, 0.3);
        }

        .login-footer-note {
            text-align: center;
            margin-top: 1.8rem;
            font-size: 0.75rem;
            color: var(--text-muted);
            border-top: 1px solid var(--card-border);
            padding-top: 1.2rem;
        }

        .login-footer-note i {
            color: var(--primary);
            margin-right: 4px;
        }

        /* Responsive small screens */
        @media (max-width: 480px) {
            .staff-login-card {
                padding: 2rem 1.5rem;
                border-radius: 32px;
            }
            .staff-login-card h2 {
                font-size: 1.6rem;
            }
            .role-btn {
                font-size: 0.9rem;
                padding: 0.65rem 0;
            }
        }
        /* ========== END IMPROVED DESIGN ========== */

        /* Footer */
        .footer {
            background: var(--card-bg);
            border-top: 1px solid var(--card-border);
            padding: 3rem 2rem;
            margin-top: 4rem;
        }

        .footer-content {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 3rem;
        }

        .footer-section h4 {
            color: var(--text-primary);
            margin-bottom: 1.5rem;
        }

        .footer-section p {
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
        }

        .social-links {
            display: flex;
            gap: 1rem;
        }

        .social-links a {
            color: var(--text-secondary);
            font-size: 1.2rem;
            transition: all 0.3s;
        }

        .social-links a:hover {
            color: var(--primary);
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .hero-grid {
                grid-template-columns: 1fr;
                gap: 3rem;
            }
            
            .services-grid,
            .doctors-grid,
            .queue-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }
            
            .services-grid,
            .doctors-grid,
            .queue-grid {
                grid-template-columns: 1fr;
            }
            
            .footer-content {
                grid-template-columns: 1fr;
                gap: 2rem;
            }
            
            .hero-content h2 {
                font-size: 2.5rem;
            }
            
            .stats-row {
                flex-wrap: wrap;
            }
        }

        .hidden {
            display: none !important;
        }
    </style>
</head>
<body>
    <!-- Staff Login Button -->
    <div class="staff-login-btn" onclick="openStaffLogin()">
        <i class="fas fa-user-md"></i>
    </div>

    <!-- Staff Login Overlay - IMPROVED DESIGN (only visual changes, functionality unchanged) -->
    <div class="staff-overlay" id="staffOverlay">
        <div class="staff-login-card">
            <button class="close-overlay" onclick="closeStaffLogin()">&times;</button>
            <h2><i class="fas fa-stethoscope" style="margin-right: 8px;"></i> Staff Access</h2>
            <div style="text-align: center;"><span class="staff-login-sub">Secure portal for medical staff</span></div>
            
            <?php if ($login_error): ?>
                <div class="alert alert-error"><?php echo $login_error; ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <input type="hidden" name="staff_login" value="1">
                <input type="hidden" name="role" id="staffRole" value="doctor">
                
                <div class="role-selector">
                    <button type="button" class="role-btn active" onclick="setStaffRole('doctor')"><i class="fas fa-user-md"></i> Doctor</button>
                    <button type="button" class="role-btn" onclick="setStaffRole('admin')"><i class="fas fa-shield-alt"></i> Admin</button>
                </div>
                
                <div class="input-group">
                    <label><i class="fas fa-envelope"></i> Email or Phone</label>
                    <input type="text" name="email_or_phone" placeholder="doctor@hospital.com / +235..." required>
                </div>
                
                <div class="input-group">
                    <label><i class="fas fa-lock"></i> Password</label>
                    <input type="password" name="password" placeholder="••••••••" required>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-arrow-right-to-bracket"></i> Sign in
                </button>
                <div class="login-footer-note">
                    <i class="fas fa-shield-heart"></i> Encrypted & secure · Hospital network
                </div>
            </form>
        </div>
    </div>

    <!-- Header -->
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
                <a href="#home" class="nav-link"><i class="fas fa-home"></i> Home</a>
                <a href="#services" class="nav-link"><i class="fas fa-stethoscope"></i> Services</a>
                <a href="#doctors" class="nav-link"><i class="fas fa-user-md"></i> Doctors</a>
                <a href="#contact" class="nav-link"><i class="fas fa-phone"></i> Contact</a>
                <a href="appointment.php" class="nav-link"><i class="fas fa-appointment"></i> Apointments</a>
            </div>
        </div>
    </header>

    <main class="container">
        <!-- Hero Section with Appointment Tracking -->
        <section class="hero" id="home">
            <div class="hero-grid">
                <div class="hero-content">
                    <h2>
                        Reducing Wait Times,
                        <span class="gradient-text">Improving Care</span>
                    </h2>
                    <p>A comprehensive queue and patient flow management system for modern healthcare. Real-time updates, seamless check-in, and complete transparency.</p>
                    
                    <div class="stats-row">
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $stats['today_patients']; ?></div>
                            <div class="stat-label">Today's Patients</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $stats['active_doctors']; ?></div>
                            <div class="stat-label">Active Doctors</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $stats['total_departments']; ?></div>
                            <div class="stat-label">Departments</div>
                        </div>
                    </div>
                </div>
                
                <div class="tracking-card">
                    <div class="tracking-header">
                        <h3><i class="fas fa-search" style="color: var(--primary);"></i> Track Your Appointment</h3>
                        <p>Enter your email/phone and appointment ID to check status</p>
                    </div>
                    
                    <?php if ($track_error): ?>
                        <div class="alert alert-error">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $track_error; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($track_success && $appointment_details): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo $track_success; ?>
                        </div>
                        
                        <div class="tracking-result">
                            <div class="appointment-detail">
                                <span class="detail-label">Patient Name</span>
                                <span class="detail-value"><?php echo htmlspecialchars($appointment_details['patient_name']); ?></span>
                            </div>
                            <div class="appointment-detail">
                                <span class="detail-label">Doctor</span>
                                <span class="detail-value">Dr. <?php echo htmlspecialchars($appointment_details['doctor_name']); ?></span>
                            </div>
                            <div class="appointment-detail">
                                <span class="detail-label">Department</span>
                                <span class="detail-value"><?php echo htmlspecialchars($appointment_details['department_name']); ?></span>
                            </div>
                            <div class="appointment-detail">
                                <span class="detail-label">Date & Time</span>
                                <span class="detail-value"><?php echo date('M d, Y h:i A', strtotime($appointment_details['appointment_time'])); ?></span>
                            </div>
                            <?php if ($appointment_details['queue_number']): ?>
                            <div class="appointment-detail">
                                <span class="detail-label">Queue Number</span>
                                <span class="detail-value" style="color: var(--primary); font-weight: 700;">#<?php echo str_pad($appointment_details['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="appointment-detail">
                                <span class="detail-label">Status</span>
                                <span class="status-badge status-<?php echo str_replace(' ', '', $appointment_details['queue_status'] ?? $appointment_details['status']); ?>">
                                    <?php echo $appointment_details['queue_status'] ?? $appointment_details['status']; ?>
                                </span>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="" class="tracking-form">
                        <input type="hidden" name="track_appointment" value="1">
                        
                        <div class="input-group">
                            <label><i class="fas fa-envelope"></i> Email or Phone</label>
                            <input type="text" name="track_email" placeholder="Enter your email or phone" required>
                        </div>
                        
                        <div class="input-group">
                            <label><i class="fas fa-ticket-alt"></i> Appointment ID</label>
                            <input type="text" name="track_appointment_id" placeholder="Enter appointment ID" required>
                        </div>
                        
                        <button type="submit" class="btn btn-primary" style="width: 100%;">
                            <i class="fas fa-search"></i> Track Appointment
                        </button>
                    </form>
                    
                    <p style="text-align: center; margin-top: 1rem; color: var(--text-muted); font-size: 0.85rem;">
                        <i class="fas fa-shield-alt"></i> Secure tracking · No login required
                    </p>
                </div>
            </div>
        </section>

        <!-- Live Queue Display -->
        <?php if ($live_queues && $live_queues->num_rows > 0): ?>
        <div class="live-queue">
            <div class="section-header">
                <h2>Live Queue Status</h2>
                <p>Real-time waiting status by department</p>
            </div>
            
            <div class="queue-grid">
                <?php while($queue = $live_queues->fetch_assoc()): ?>
                <div class="queue-department-card">
                    <div class="queue-department-header">
                        <h4><?php echo htmlspecialchars($queue['department_name']); ?></h4>
                        <span class="waiting-count"><?php echo $queue['waiting_count']; ?> waiting</span>
                    </div>
                    <div class="now-serving">
                        <span class="label">Now Serving</span>
                        <span class="number"><?php echo $queue['current_serving'] ? '#' . str_pad($queue['current_serving'], 3, '0', STR_PAD_LEFT) : '—'; ?></span>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Services Section -->
        <section class="section" id="services">
            <div class="section-header">
                <h2>Our Medical Services</h2>
                <p>Comprehensive healthcare services with modern facilities and expert doctors</p>
            </div>
            
            <div class="services-grid">
                <?php if ($departments && $departments->num_rows > 0): ?>
                    <?php while($dept = $departments->fetch_assoc()): ?>
                        <div class="service-card">
                            <div class="service-icon">
                                <i class="fas fa-stethoscope"></i>
                            </div>
                            <h3><?php echo htmlspecialchars($dept['name']); ?></h3>
                            <p><?php echo htmlspecialchars($dept['description'] ?? 'Comprehensive medical care'); ?></p>
                            <div class="service-stats">
                                <span><i class="fas fa-user-md"></i> <?php echo $dept['doctor_count']; ?> Doctors</span>
                                <span><i class="fas fa-calendar-check"></i> <?php echo $dept['today_appointments']; ?> Today</span>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color: var(--text-secondary); text-align: center; grid-column: 1/-1;">No departments found</p>
                <?php endif; ?>
            </div>
        </section>

        <!-- Doctors Section -->
        <section class="section" id="doctors">
            <div class="section-header">
                <h2>Our Medical Team</h2>
                <p>Experienced and dedicated doctors ready to provide the best care</p>
            </div>
            
            <div class="doctors-grid">
                <?php if ($doctors && $doctors->num_rows > 0): ?>
                    <?php while($doctor = $doctors->fetch_assoc()): ?>
                        <div class="doctor-card">
                            <div class="doctor-avatar">
                                <?php echo strtoupper(substr($doctor['name'], 0, 1)); ?>
                            </div>
                            <h3>Dr. <?php echo htmlspecialchars($doctor['name']); ?></h3>
                            <div class="doctor-specialty"><?php echo htmlspecialchars($doctor['specialization'] ?? 'General Practitioner'); ?></div>
                            <div class="doctor-dept"><?php echo htmlspecialchars($doctor['department_name']); ?></div>
                            <div class="doctor-meta">
                                <span><i class="fas fa-clock"></i> <?php echo date('h:i A', strtotime($doctor['start_time'])); ?> - <?php echo date('h:i A', strtotime($doctor['end_time'])); ?></span>
                            </div>
                            <div class="doctor-meta">
                                <span><i class="fas fa-calendar-check"></i> <?php echo $doctor['today_appointments']; ?> appointments today</span>
                            </div>
                            <span class="availability"><i class="fas fa-check-circle"></i> Available Today</span>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color: var(--text-secondary); text-align: center; grid-column: 1/-1;">No doctors found</p>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer class="footer" id="contact">
        <div class="footer-content">
            <div class="footer-section">
                <h4>Hôpital de la Renaissance</h4>
                <p><i class="fas fa-map-marker-alt" style="color: var(--primary);"></i> N'Djamena, Chad</p>
                <p><i class="fas fa-phone" style="color: var(--primary);"></i> +235 123 456 789</p>
                <p><i class="fas fa-envelope" style="color: var(--primary);"></i> contact@hopitalrenaissance.td</p>
            </div>
            
            <div class="footer-section">
                <h4>Quick Links</h4>
                <p><a href="#home" style="color: var(--text-secondary); text-decoration: none;">Home</a></p>
                <p><a href="#services" style="color: var(--text-secondary); text-decoration: none;">Services</a></p>
                <p><a href="#doctors" style="color: var(--text-secondary); text-decoration: none;">Doctors</a></p>
            </div>
            
            <div class="footer-section">
                <h4>Follow Us</h4>
                <div class="social-links">
                    <a href="#"><i class="fab fa-facebook"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-linkedin"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                </div>
                <p style="margin-top: 2rem;">© 2025 Smart Queue System. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- JavaScript (unchanged functionality) -->
    <script>
        // Staff login overlay
        function openStaffLogin() {
            document.getElementById('staffOverlay').classList.add('active');
        }
        
        function closeStaffLogin() {
            document.getElementById('staffOverlay').classList.remove('active');
        }
        
        function setStaffRole(role) {
            document.getElementById('staffRole').value = role;
            // Update active state on buttons
            const buttons = document.querySelectorAll('.role-btn');
            buttons.forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
        }
        
        // Close overlay when clicking outside
        window.onclick = function(event) {
            const overlay = document.getElementById('staffOverlay');
            if (event.target == overlay) {
                closeStaffLogin();
            }
        }
        
        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>
</html>