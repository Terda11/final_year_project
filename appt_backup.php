<?php
// appointment.php - Book an appointment with automatic doctor assignment and email notifications
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Include PHPMailer files
require 'phpmailer/PHPMailer.php';
require 'phpmailer/SMTP.php';
require 'phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send email notification
 */
function sendEmailNotification($to, $subject, $body) {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'systemlive100@gmail.com';
        $mail->Password   = 'bswcdfbbfvzcukbh'; // Your app password
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;

        // Sender
        $mail->setFrom('systemlive100@gmail.com', 'Hôpital de la Renaissance');
        
        // Receiver
        $mail->addAddress($to);
        
        // Email content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);

        $mail->send();
        return ['success' => true, 'message' => 'Email sent successfully'];
    } catch (Exception $e) {
        return ['success' => false, 'message' => $mail->ErrorInfo];
    }
}

// =============================
// GET DEPARTMENTS FOR SELECTION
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
// HANDLE APPOINTMENT BOOKING
// =============================
$message = '';
$error = '';
$booking_success = false;
$booked_appointment = null;
$email_status = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_appointment'])) {
    $patient_name = trim($_POST['patient_name'] ?? '');
    $patient_email = trim($_POST['patient_email'] ?? '');
    $department_id = intval($_POST['department_id'] ?? 0);
    $appointment_date = $_POST['appointment_date'] ?? '';
    $symptoms = trim($_POST['symptoms'] ?? '');
    
    // Validation
    $errors = [];
    if (empty($patient_name)) $errors[] = "Name is required";
    if (empty($patient_email)) $errors[] = "Email is required";
    if (empty($patient_phone)) $errors[] = "Phone is required";
    if (!filter_var($patient_email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
    if ($department_id == 0) $errors[] = "Please select a department";
    if (empty($appointment_date)) $errors[] = "Please select a date";
    
    if (empty($errors)) {
        // Check if user already exists
        $user_query = "SELECT user_id, name FROM users WHERE email = ? OR phone = ?";
        $user_stmt = $conn->prepare($user_query);
        $user_stmt->bind_param("ss", $patient_email, $patient_email);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        if ($user_result->num_rows > 0) {
            $user = $user_result->fetch_assoc();
            $user_id = $user['user_id'];
            
            // Check if patient record exists
            $patient_query = "SELECT patient_id FROM patients WHERE user_id = ?";
            $patient_stmt = $conn->prepare($patient_query);
            $patient_stmt->bind_param("i", $user_id);
            $patient_stmt->execute();
            $patient_result = $patient_stmt->get_result();
            
            if ($patient_result->num_rows > 0) {
                $patient = $patient_result->fetch_assoc();
                $patient_id = $patient['patient_id'];
            } else {
                $error = "Patient record not found for this user";
            }
        } else {
            // Create new user and patient
            $conn->begin_transaction();
            try {
                $insert_user = "INSERT INTO users (name, phone, email, password, role, created_at) 
                               VALUES (?, ?, ?, ?, 'patient', NOW())";
                $user_stmt = $conn->prepare($insert_user);
                $default_password = "welcome123"; // In production, use hashed password
                $user_stmt->bind_param("ssss", $patient_name, $patient_phone, $patient_email, $default_password);
                $user_stmt->execute();
                
                $user_id = $conn->insert_id;
                
                $insert_patient = "INSERT INTO patients (user_id) VALUES (?)";
                $patient_stmt = $conn->prepare($insert_patient);
                $patient_stmt->bind_param("i", $user_id);
                $patient_stmt->execute();
                
                $patient_id = $conn->insert_id;
                
                $conn->commit();
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error creating patient record: " . $e->getMessage();
            }
        }
        
        if (!isset($error) || empty($error)) {
            // Get all doctors in the selected department with their availability
            $doctors_query = "
                SELECT d.*, u.name as doctor_name, u.email as doctor_email, dept.name as department_name,
                       (SELECT COUNT(*) FROM appointments a 
                        WHERE a.doctor_id = d.doctor_id 
                        AND DATE(a.appointment_time) = ? 
                        AND a.status != 'Cancelled') as booked_count
                FROM doctors d
                JOIN users u ON d.user_id = u.user_id
                JOIN departments dept ON d.department_id = dept.department_id
                WHERE d.department_id = ?
                ORDER BY booked_count ASC";
            
            $doctors_stmt = $conn->prepare($doctors_query);
            $doctors_stmt->bind_param("si", $appointment_date, $department_id);
            $doctors_stmt->execute();
            $available_doctors = $doctors_stmt->get_result();
            
            if ($available_doctors->num_rows > 0) {
                $selected_doctor = null;
                $earliest_slot = null;
                $assigned_queue = null;
                
                // Check each doctor for available slots
                while ($doctor = $available_doctors->fetch_assoc()) {
                    // Calculate total possible slots for this doctor
                    $start_time = strtotime($doctor['start_time']);
                    $end_time = strtotime($doctor['end_time']);
                    $consultation_duration = $doctor['consultation_duration'] * 60;
                    
                    $total_slots = floor(($end_time - $start_time) / $consultation_duration);
                    
                    // If doctor has available slots
                    if ($doctor['booked_count'] < $total_slots) {
                        // Calculate next available time
                        $next_slot_time = $start_time + ($doctor['booked_count'] * $consultation_duration);
                        $slot_datetime = date('Y-m-d H:i:s', strtotime($appointment_date . ' ' . date('H:i:s', $next_slot_time)));
                        
                        // Select this doctor if we haven't selected one yet, or if this slot is earlier
                        if ($selected_doctor === null || strtotime($slot_datetime) < strtotime($earliest_slot)) {
                            $selected_doctor = $doctor;
                            $earliest_slot = $slot_datetime;
                            $assigned_queue = $doctor['booked_count'] + 1;
                        }
                    }
                }
                
                if ($selected_doctor) {
                    // Create appointment
                    $insert_appointment = "INSERT INTO appointments (patient_id, doctor_id, department_id, appointment_time, symptoms, status, created_at) 
                                         VALUES (?, ?, ?, ?, ?, 'Confirmed', NOW())";
                    $appointment_stmt = $conn->prepare($insert_appointment);
                    $appointment_stmt->bind_param("iiiss", $patient_id, $selected_doctor['doctor_id'], $department_id, $earliest_slot, $symptoms);
                    
                    if ($appointment_stmt->execute()) {
                        $appointment_id = $conn->insert_id;
                        
                        // Create queue entry
                        $insert_queue = "INSERT INTO queues (appointment_id, queue_number, status, created_at) 
                                       VALUES (?, ?, 'Waiting', NOW())";
                        $queue_stmt = $conn->prepare($insert_queue);
                        $queue_stmt->bind_param("ii", $appointment_id, $assigned_queue);
                        $queue_stmt->execute();
                        
                        // Calculate total patients ahead across all doctors in department
                        $ahead_query = "
                            SELECT COUNT(*) as total_ahead
                            FROM queues q
                            JOIN appointments a ON q.appointment_id = a.appointment_id
                            JOIN doctors d ON a.doctor_id = d.doctor_id
                            WHERE d.department_id = ? 
                            AND DATE(a.appointment_time) = ?
                            AND q.status = 'Waiting'
                            AND a.appointment_time < ?";
                        $ahead_stmt = $conn->prepare($ahead_query);
                        $ahead_stmt->bind_param("iss", $department_id, $appointment_date, $earliest_slot);
                        $ahead_stmt->execute();
                        $ahead_result = $ahead_stmt->get_result();
                        $total_ahead = $ahead_result->fetch_assoc()['total_ahead'];
                        
                        $booking_success = true;
                        $booked_appointment = [
                            'patient_name' => $patient_name,
                            'patient_email' => $patient_email,
                            'patient_phone' => $patient_phone,
                            'doctor_name' => $selected_doctor['doctor_name'],
                            'doctor_email' => $selected_doctor['doctor_email'],
                            'department_name' => $selected_doctor['department_name'],
                            'appointment_time' => $earliest_slot,
                            'queue_number' => $assigned_queue,
                            'appointment_id' => $appointment_id,
                            'symptoms' => $symptoms,
                            'estimated_wait' => ($assigned_queue - 1) * $selected_doctor['consultation_duration'] . ' minutes',
                            'total_ahead' => $total_ahead,
                            'doctor_selection_reason' => $selected_doctor['booked_count'] == 0 ? 'First available doctor' : 'Earliest available slot'
                        ];
                        
                        // ========== SEND EMAIL NOTIFICATIONS ==========
                        
                        // 1. Send email to patient
                        $patient_subject = "Appointment Confirmation - Hôpital de la Renaissance";
                        $patient_body = "
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <style>
                                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                                .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; }
                                .content { padding: 20px; background: #f9f9f9; }
                                .details { background: white; padding: 15px; border-radius: 5px; margin: 20px 0; }
                                .detail-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee; }
                                .queue-number { font-size: 24px; font-weight: bold; color: #2CA6A4; }
                                .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
                                .badge { background: #2CA6A4; color: white; padding: 5px 10px; border-radius: 3px; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <div class='header'>
                                    <h2>🏥 Hôpital de la Renaissance</h2>
                                    <p>Appointment Confirmation</p>
                                </div>
                                <div class='content'>
                                    <p>Dear <strong>{$patient_name}</strong>,</p>
                                    <p>Your appointment has been confirmed with the following details:</p>
                                    
                                    <div class='details'>
                                        <div class='detail-row'>
                                            <span>Appointment ID:</span>
                                            <span><strong>{$appointment_id}</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Department:</span>
                                            <span><strong>{$selected_doctor['department_name']}</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Doctor:</span>
                                            <span><strong>Dr. {$selected_doctor['doctor_name']}</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Date:</span>
                                            <span><strong>" . date('l, F j, Y', strtotime($earliest_slot)) . "</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Time:</span>
                                            <span><strong>" . date('h:i A', strtotime($earliest_slot)) . "</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Queue Number:</span>
                                            <span class='queue-number'>#" . str_pad($assigned_queue, 3, '0', STR_PAD_LEFT) . "</span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Estimated Wait:</span>
                                            <span>" . (($assigned_queue - 1) * $selected_doctor['consultation_duration']) . " minutes</span>
                                        </div>
                                    </div>
                                    
                                    <p><strong>Symptoms:</strong> {$symptoms}</p>
                                    
                                    <p>Please arrive 15 minutes before your scheduled time and bring your identification.</p>
                                    
                                    <p>To track your queue status, visit our website and enter:</p>
                                    <ul>
                                        <li>Phone: {$patient_phone}</li>
                                        <li>Appointment ID: {$appointment_id}</li>
                                    </ul>
                                    
                                    <p>Thank you for choosing Hôpital de la Renaissance.</p>
                                </div>
                                <div class='footer'>
                                    <p>This is an automated message. Please do not reply to this email.</p>
                                    <p>© 2026 Hôpital de la Renaissance. All rights reserved.</p>
                                </div>
                            </div>
                        </body>
                        </html>";
                        
                        $patient_email_result = sendEmailNotification($patient_email, $patient_subject, $patient_body);
                        
                        // 2. Send email to doctor
                        $doctor_subject = "New Appointment Assigned - " . date('Y-m-d', strtotime($earliest_slot));
                        $doctor_body = "
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <style>
                                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                                .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; }
                                .content { padding: 20px; background: #f9f9f9; }
                                .details { background: white; padding: 15px; border-radius: 5px; margin: 20px 0; }
                                .detail-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee; }
                                .badge { background: #2CA6A4; color: white; padding: 3px 8px; border-radius: 3px; font-size: 12px; }
                                .urgent { background: #f39c12; color: white; padding: 3px 8px; border-radius: 3px; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <div class='header'>
                                    <h2>🏥 Hôpital de la Renaissance</h2>
                                    <p>New Appointment Assignment</p>
                                </div>
                                <div class='content'>
                                    <p>Dear <strong>Dr. {$selected_doctor['doctor_name']}</strong>,</p>
                                    <p>A new appointment has been assigned to you:</p>
                                    
                                    <div class='details'>
                                        <div class='detail-row'>
                                            <span>Appointment ID:</span>
                                            <span><strong>{$appointment_id}</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Patient Name:</span>
                                            <span><strong>{$patient_name}</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Patient Contact:</span>
                                            <span>{$patient_phone} / {$patient_email}</span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Department:</span>
                                            <span><strong>{$selected_doctor['department_name']}</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Date:</span>
                                            <span><strong>" . date('l, F j, Y', strtotime($earliest_slot)) . "</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Time:</span>
                                            <span><strong>" . date('h:i A', strtotime($earliest_slot)) . "</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Queue Number:</span>
                                            <span><strong>#" . str_pad($assigned_queue, 3, '0', STR_PAD_LEFT) . "</strong></span>
                                        </div>
                                        <div class='detail-row'>
                                            <span>Your Schedule:</span>
                                            <span>{$selected_doctor['booked_count']} appointments booked, {$assigned_queue}th in queue</span>
                                        </div>
                                    </div>
                                    
                                    <div style='background: #fff3cd; border-left: 4px solid #ffc107; padding: 10px; margin: 20px 0;'>
                                        <h4 style='margin: 0; color: #856404;'>Patient Symptoms:</h4>
                                        <p style='margin: 10px 0 0; color: #856404;'>{$symptoms}</p>
                                    </div>
                                    
                                    <p>Please prepare for this consultation. The patient has been notified of the appointment time.</p>
                                    
                                    <p>Total appointments for today: <span class='badge'>{$selected_doctor['booked_count']}</span></p>
                                </div>
                                <div class='footer'>
                                    <p>This is an automated notification from the hospital management system.</p>
                                    <p>© 2026 Hôpital de la Renaissance</p>
                                </div>
                            </div>
                        </body>
                        </html>";
                        
                        $doctor_email_result = sendEmailNotification($selected_doctor['doctor_email'], $doctor_subject, $doctor_body);
                        
                        // Track email status
                        $email_status = [
                            'patient' => $patient_email_result,
                            'doctor' => $doctor_email_result
                        ];
                        
                        $message = "Appointment booked successfully!";
                        if (!$patient_email_result['success'] || !$doctor_email_result['success']) {
                            $message .= " (Note: Some email notifications failed to send)";
                        }
                        
                    } else {
                        $error = "Error creating appointment: " . $conn->error;
                    }
                } else {
                    $error = "No doctors available in this department on the selected date. Please choose another date.";
                }
            } else {
                $error = "No doctors found in this department";
            }
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// =============================
// HANDLE APPOINTMENT TRACKING
// =============================
$track_result = null;
$track_error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['track_appointment'])) {
    $track_email = trim($_POST['track_email'] ?? '');
    $track_phone = trim($_POST['track_email'] ?? '');
    $track_appointment_id = trim($_POST['track_appointment_id'] ?? '');
    
    $query = "SELECT a.*, 
                     u.name as patient_name,
                     u.email,
                     u.phone,
                     doc_user.name as doctor_name,
                     doc_user.email as doctor_email,
                     d.name as department_name,
                     q.queue_number,
                     q.status as queue_status,
                     (SELECT COUNT(*) FROM queues q2
                      JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                      WHERE a2.doctor_id = a.doctor_id
                      AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                      AND q2.status = 'Waiting'
                      AND q2.queue_number < q.queue_number) as patients_ahead
              FROM appointments a
              JOIN patients p ON a.patient_id = p.patient_id
              JOIN users u ON p.user_id = u.user_id
              JOIN doctors doc ON a.doctor_id = doc.doctor_id
              JOIN users doc_user ON doc.user_id = doc_user.user_id
              JOIN departments d ON doc.department_id = d.department_id
              LEFT JOIN queues q ON a.appointment_id = q.appointment_id
              WHERE a.appointment_id = ? AND (u.email = ? OR u.phone = ?)";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $track_appointment_id, $track_email, $track_phone);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($appointment = $result->fetch_assoc()) {
        $track_result = $appointment;
    } else {
        $track_error = "No appointment found with these details";
    }
}

// Get department stats for display
$dept_stats = [];
$stats_query = "
    SELECT d.department_id, d.name,
           COUNT(DISTINCT doc.doctor_id) as total_doctors,
           (SELECT COUNT(*) FROM appointments a 
            JOIN doctors doc2 ON a.doctor_id = doc2.doctor_id 
            WHERE doc2.department_id = d.department_id 
            AND DATE(a.appointment_time) = CURDATE()) as today_appointments
    FROM departments d
    LEFT JOIN doctors doc ON d.department_id = doc.department_id
    GROUP BY d.department_id";
$stats_result = $conn->query($stats_query);
while ($row = $stats_result->fetch_assoc()) {
    $dept_stats[$row['department_id']] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Previous styles remain the same */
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
            --gradient-1: linear-gradient(135deg, #2CA6A4 0%, #1e293b 100%);
            --gradient-2: linear-gradient(135deg, #8b5cf6 0%, #2CA6A4 100%);
            --shadow-sm: 0 4px 6px rgba(0, 0, 0, 0.3);
            --shadow-md: 0 10px 15px rgba(0, 0, 0, 0.4);
            --shadow-lg: 0 20px 25px rgba(0, 0, 0, 0.5);
            --glow: 0 0 20px rgba(44, 166, 164, 0.3);
        }

        .container {
            max-width: 1280px;
            margin: 0 auto;
            padding: 2rem;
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

        /* Page Header */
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

        /* Grid Layout */
        .appointment-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        /* Cards */
        .card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            margin-bottom: 2rem;
            text-align: center;
        }

        .card-header h2 {
            color: var(--text-primary);
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }

        .card-header p {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        /* Form Styles */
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

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 1rem;
            background: #334155;
            border: 1px solid var(--card-border);
            border-radius: 12px;
            color: var(--text-primary);
            font-size: 1rem;
            transition: all 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(44, 166, 164, 0.2);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        /* Buttons */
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
            width: 100%;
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

        /* Alerts */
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

        .alert-info {
            background: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.2);
            color: #3b82f6;
        }

        /* Booking Result */
        .booking-result {
            background: #334155;
            border-radius: 16px;
            padding: 2rem;
            margin-top: 2rem;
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

        .result-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .result-header i {
            font-size: 3rem;
            color: var(--success);
            margin-bottom: 1rem;
        }

        .result-header h3 {
            color: var(--text-primary);
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }

        .result-details {
            display: grid;
            gap: 1rem;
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

        .appointment-time {
            color: var(--success);
            font-weight: 600;
        }

        .doctor-badge {
            background: var(--primary);
            color: white;
            padding: 0.25rem 1rem;
            border-radius: 30px;
            font-size: 0.85rem;
        }

        /* Department Cards */
        .dept-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .dept-stat-card {
            background: #334155;
            padding: 1rem;
            border-radius: 12px;
            text-align: center;
        }

        .dept-stat-card .number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }

        .dept-stat-card .label {
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        /* Info Box */
        .info-box {
            background: #334155;
            border-left: 4px solid var(--primary);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }

        .info-box i {
            color: var(--primary);
            margin-right: 0.5rem;
        }

        /* Email Status */
        .email-status {
            margin-top: 1rem;
            padding: 1rem;
            background: #1e293b;
            border-radius: 8px;
            border: 1px solid var(--card-border);
            font-size: 0.9rem;
        }

        .email-status i {
            margin-right: 0.5rem;
        }

        .email-success {
            color: #10b981;
        }

        .email-warning {
            color: #f59e0b;
        }

        /* Footer */
        .footer {
            background: var(--card-bg);
            border-top: 1px solid var(--card-border);
            padding: 2rem;
            margin-top: 4rem;
            text-align: center;
            color: var(--text-secondary);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .appointment-grid {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .page-header h1 {
                font-size: 2rem;
            }
            
            .dept-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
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
                <a href="index.php" class="nav-link"><i class="fas fa-home"></i> Home</a>
                <a href="#book" class="nav-link"><i class="fas fa-calendar-plus"></i> Book</a>
                <a href="#track" class="nav-link"><i class="fas fa-search"></i> Track</a>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="page-header">
            <h1>Smart Appointment Booking</h1>
            <p>Select a department and date - our system will automatically assign the best available doctor</p>
        </div>

        <!-- Success Message -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $message; ?>
            </div>
            
            <!-- Email Status -->
            <?php if ($email_status): ?>
                <div class="email-status">
                    <p><i class="fas fa-envelope"></i> <strong>Email Notifications:</strong></p>
                    <p style="margin-left: 1.5rem; margin-top: 0.5rem;">
                        <?php if ($email_status['patient']['success']): ?>
                            <span class="email-success"><i class="fas fa-check-circle"></i> ✓ Confirmation sent to patient (<?php echo $patient_email; ?>)</span><br>
                        <?php else: ?>
                            <span class="email-warning"><i class="fas fa-exclamation-triangle"></i> ⚠ Failed to send to patient: <?php echo $email_status['patient']['message']; ?></span><br>
                        <?php endif; ?>
                        
                        <?php if ($email_status['doctor']['success']): ?>
                            <span class="email-success"><i class="fas fa-check-circle"></i> ✓ Notification sent to Dr. <?php echo $selected_doctor['doctor_name']; ?></span>
                        <?php else: ?>
                            <span class="email-warning"><i class="fas fa-exclamation-triangle"></i> ⚠ Failed to send to doctor: <?php echo $email_status['doctor']['message']; ?></span>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Error Message -->
        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <div class="appointment-grid">
            <!-- LEFT COLUMN: Book Appointment -->
            <div class="card" id="book">
                <div class="card-header">
                    <h2><i class="fas fa-calendar-plus" style="color: var(--primary);"></i> Book Appointment</h2>
                    <p>Fill in your details - we'll handle the rest</p>
                </div>

                <!-- Department Stats -->
                <div class="dept-stats">
                    <div class="dept-stat-card">
                        <div class="number"><?php echo $departments->num_rows; ?></div>
                        <div class="label">Departments</div>
                    </div>
                    <div class="dept-stat-card">
                        <div class="number">
                            <?php 
                            $total_doctors = 0;
                            $departments->data_seek(0);
                            while($dept = $departments->fetch_assoc()) {
                                $total_doctors += $dept['doctor_count'];
                            }
                            $departments->data_seek(0);
                            echo $total_doctors;
                            ?>
                        </div>
                        <div class="label">Total Doctors</div>
                    </div>
                </div>

                <?php if ($booking_success && $booked_appointment): ?>
                    <div class="booking-result">
                        <div class="result-header">
                            <i class="fas fa-check-circle"></i>
                            <h3>Appointment Confirmed!</h3>
                            <p>We've assigned the best available doctor</p>
                        </div>
                        
                        <div class="result-details">
                            <div class="detail-row">
                                <span class="detail-label">Patient Name</span>
                                <span class="detail-value"><?php echo htmlspecialchars($booked_appointment['patient_name']); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Appointment ID</span>
                                <span class="detail-value" style="color: var(--primary); font-weight: 700;">#<?php echo $booked_appointment['appointment_id']; ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Department</span>
                                <span class="detail-value"><?php echo htmlspecialchars($booked_appointment['department_name']); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Assigned Doctor</span>
                                <span class="detail-value">
                                    Dr. <?php echo htmlspecialchars($booked_appointment['doctor_name']); ?>
                                    <span class="doctor-badge" style="margin-left: 0.5rem;">Best Available</span>
                                </span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Appointment Time</span>
                                <span class="detail-value appointment-time"><?php echo date('M d, Y h:i A', strtotime($booked_appointment['appointment_time'])); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Queue Number</span>
                                <span class="detail-value queue-number">#<?php echo str_pad($booked_appointment['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Your Position</span>
                                <span class="detail-value"><?php echo $booked_appointment['queue_number'] - 1; ?> patients ahead</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Estimated Wait</span>
                                <span class="detail-value"><?php echo $booked_appointment['estimated_wait']; ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Assignment Logic</span>
                                <span class="detail-value"><i class="fas fa-robot"></i> <?php echo $booked_appointment['doctor_selection_reason']; ?></span>
                            </div>
                        </div>
                        
                        <div style="margin-top: 2rem; text-align: center;">
                            <p style="color: var(--text-secondary); margin-bottom: 1rem;">
                                <i class="fas fa-envelope"></i> 
                                Confirmation email sent to: <?php echo $booked_appointment['patient_email']; ?>
                            </p>
                            <a href="appointment.php" class="btn btn-outline" style="width: auto; padding: 0.75rem 2rem;">
                                <i class="fas fa-plus"></i> Book Another
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="POST" action="" id="bookingForm">
                        <input type="hidden" name="book_appointment" value="1">
                        
                        <div class="info-box">
                            <i class="fas fa-info-circle"></i>
                            <strong>Smart Assignment:</strong> After booking, we'll automatically find the doctor with the earliest available slot and send email confirmations to both you and the assigned doctor.
                        </div>
                        
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> Full Name</label>
                            <input type="text" name="patient_name" placeholder="Enter your full name" required>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-envelope"></i> Email</label>
                                <input type="email" name="patient_email" placeholder="your@email.com" required>
                                <small style="color: var(--text-muted);">Confirmation will be sent here</small>
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-phone"></i> Phone</label>
                                <input type="tel" name="patient_phone" placeholder="+235 XX XX XX XX" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-building"></i> Select Department</label>
                                <select name="department_id" id="departmentSelect" required>
                                    <option value="">Choose a department</option>
                                    <?php 
                                    $departments->data_seek(0);
                                    while($dept = $departments->fetch_assoc()): 
                                    ?>
                                        <option value="<?php echo $dept['department_id']; ?>">
                                            <?php echo htmlspecialchars($dept['name']); ?> 
                                            (<?php echo $dept['doctor_count']; ?> doctors, 
                                             <?php echo $dept['today_appointments']; ?> today)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-calendar-alt"></i> Preferred Date</label>
                                <input type="date" name="appointment_date" id="appointmentDate" 
                                       min="<?php echo date('Y-m-d'); ?>" 
                                       max="<?php echo date('Y-m-d', strtotime('+3 months')); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label><i class="fas fa-notes-medical"></i> Symptoms / Reason (Optional)</label>
                            <textarea name="symptoms" rows="3" placeholder="Briefly describe your symptoms or reason for visit"></textarea>
                        </div>
                        
                        <div id="availabilityInfo" style="background: #334155; padding: 1rem; border-radius: 12px; margin-bottom: 1.5rem; display: none;">
                            <p style="color: var(--text-secondary);">
                                <i class="fas fa-clock" style="color: var(--primary);"></i>
                                <span id="availabilityMessage"></span>
                            </p>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-calendar-check"></i> Find Best Available Doctor
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- RIGHT COLUMN: Track Appointment -->
            <div class="card" id="track">
                <div class="card-header">
                    <h2><i class="fas fa-search" style="color: var(--primary);"></i> Track Your Appointment</h2>
                    <p>Check your appointment status using email/phone and ID</p>
                </div>

                <?php if ($track_result): ?>
                    <div class="booking-result" style="margin-top: 0;">
                        <h3 style="color: var(--text-primary); margin-bottom: 1.5rem;">Appointment Details</h3>
                        
                        <div class="detail-row">
                            <span class="detail-label">Appointment ID</span>
                            <span class="detail-value" style="color: var(--primary);">#<?php echo $track_result['appointment_id']; ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Patient Name</span>
                            <span class="detail-value"><?php echo htmlspecialchars($track_result['patient_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Doctor</span>
                            <span class="detail-value">Dr. <?php echo htmlspecialchars($track_result['doctor_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Department</span>
                            <span class="detail-value"><?php echo htmlspecialchars($track_result['department_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Date & Time</span>
                            <span class="detail-value"><?php echo date('M d, Y h:i A', strtotime($track_result['appointment_time'])); ?></span>
                        </div>
                        <?php if ($track_result['queue_number']): ?>
                        <div class="detail-row">
                            <span class="detail-label">Queue Number</span>
                            <span class="detail-value queue-number">#<?php echo str_pad($track_result['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($track_result['patients_ahead'])): ?>
                        <div class="detail-row">
                            <span class="detail-label">Patients Ahead</span>
                            <span class="detail-value"><?php echo $track_result['patients_ahead']; ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="detail-row">
                            <span class="detail-label">Status</span>
                            <span class="status-badge" style="background: <?php 
                                $status = $track_result['queue_status'] ?? $track_result['status'];
                                if ($status == 'Confirmed' || $status == 'Completed') echo 'rgba(16, 185, 129, 0.2)';
                                elseif ($status == 'Pending' || $status == 'Waiting') echo 'rgba(245, 158, 11, 0.2)';
                                elseif ($status == 'Cancelled') echo 'rgba(239, 68, 68, 0.2)';
                                else echo 'rgba(59, 130, 246, 0.2)';
                            ?>; color: <?php 
                                if ($status == 'Confirmed' || $status == 'Completed') echo '#10b981';
                                elseif ($status == 'Pending' || $status == 'Waiting') echo '#f59e0b';
                                elseif ($status == 'Cancelled') echo '#ef4444';
                                else echo '#3b82f6';
                            ?>; padding: 0.25rem 1rem; border-radius: 30px;">
                                <?php echo $track_result['queue_status'] ?? $track_result['status']; ?>
                            </span>
                        </div>
                        
                        <?php if ($track_result['symptoms']): ?>
                        <div style="margin-top: 1rem; padding: 1rem; background: #1e293b; border-radius: 8px;">
                            <p><strong>Symptoms:</strong> <?php echo htmlspecialchars($track_result['symptoms']); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <div style="margin-top: 1.5rem;">
                            <a href="appointment.php" class="btn btn-outline" style="width: 100%;">
                                <i class="fas fa-redo"></i> Track Another
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="POST" action="">
                        <input type="hidden" name="track_appointment" value="1">
                        
                        <?php if ($track_error): ?>
                            <div class="alert alert-error">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo $track_error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label><i class="fas fa-envelope"></i> Email or phone</label>
                            <input type="text" name="track_email" placeholder="Enter your email or phone" required>
                        </div>
                        
                        
                        <div class="form-group">
                            <label><i class="fas fa-ticket-alt"></i> Appointment ID</label>
                            <input type="text" name="track_appointment_id" placeholder="Enter appointment ID" required>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Track Appointment
                        </button>
                    </form>
                <?php endif; ?>

                <div style="margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--card-border);">
                    <h3 style="color: var(--text-primary); margin-bottom: 1rem;">How Smart Assignment Works</h3>
                    <div style="display: grid; gap: 1rem;">
                        <div style="display: flex; align-items: center; gap: 1rem;">
                            <div style="width: 30px; height: 30px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 600;">1</div>
                            <p style="color: var(--text-secondary);">Select department and preferred date</p>
                        </div>
                        <div style="display: flex; align-items: center; gap: 1rem;">
                            <div style="width: 30px; height: 30px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 600;">2</div>
                            <p style="color: var(--text-secondary);">System checks all doctors in that department</p>
                        </div>
                        <div style="display: flex; align-items: center; gap: 1rem;">
                            <div style="width: 30px; height: 30px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 600;">3</div>
                            <p style="color: var(--text-secondary);">Finds doctor with earliest available slot</p>
                        </div>
                        <div style="display: flex; align-items: center; gap: 1rem;">
                            <div style="width: 30px; height: 30px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 600;">4</div>
                            <p style="color: var(--text-secondary);">Assigns queue number and sends email confirmations to both patient and doctor</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="footer">
        <p>© 2026 Hôpital de la Renaissance · Smart Queue System</p>
        <p style="font-size: 0.8rem; margin-top: 0.5rem;">Email notifications are sent automatically upon booking</p>
    </footer>

    <script>
        // Department selection - show availability info
        document.getElementById('departmentSelect')?.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const availabilityInfo = document.getElementById('availabilityInfo');
            const availabilityMessage = document.getElementById('availabilityMessage');
            
            if (this.value) {
                const deptName = selectedOption.text.split('(')[0].trim();
                availabilityMessage.innerHTML = `Selected: ${deptName}. System will check all doctors in this department and assign the one with the earliest available slot. Confirmation emails will be sent to both you and the assigned doctor.`;
                availabilityInfo.style.display = 'block';
            } else {
                availabilityInfo.style.display = 'none';
            }
        });

        // Set min date to today
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('appointmentDate')?.setAttribute('min', today);

        // Form submission loading state
        document.getElementById('bookingForm')?.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-pulse"></i> Finding Best Doctor & Sending Notifications...';
            submitBtn.disabled = true;
        });

        // Smooth scrolling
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