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
 * Send email notification to patient or doctor
 */
function sendEmailNotification($to, $subject, $body, $to_name = '') {
    $mail = new PHPMailer(true);
    
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'systemlive100@gmail.com';
        $mail->Password   = 'bswcdfbbfvzcukbh';
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;

        $mail->setFrom('systemlive100@gmail.com', 'Hôpital de la Renaissance');
        $mail->addAddress($to, $to_name);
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

/**
 * Calculate total available slots for a doctor on a specific date
 */
function calculateAvailableSlots($doctor, $date) {
    global $conn;
    
    // Check if doctor works on this day
    $working_days = explode(',', $doctor['working_days']);
    $day_of_week = date('N', strtotime($date));
    
    if (!in_array($day_of_week, $working_days)) {
        return 0;
    }
    
    // Check if doctor has leave on this date
    $leave_check = "SELECT * FROM doctor_leaves WHERE doctor_id = ? AND leave_date = ?";
    $leave_stmt = $conn->prepare($leave_check);
    $leave_stmt->bind_param("is", $doctor['doctor_id'], $date);
    $leave_stmt->execute();
    if ($leave_stmt->get_result()->num_rows > 0) {
        return 0;
    }
    
    // Get booked count
    $booked_query = "SELECT COUNT(*) as booked FROM appointments 
                     WHERE doctor_id = ? AND DATE(appointment_time) = ? AND status != 'Cancelled'";
    $booked_stmt = $conn->prepare($booked_query);
    $booked_stmt->bind_param("is", $doctor['doctor_id'], $date);
    $booked_stmt->execute();
    $booked_count = $booked_stmt->get_result()->fetch_assoc()['booked'];
    
    // Parse times
    $start_time = $doctor['start_time'];
    $end_time = $doctor['end_time'];
    $consultation_duration = $doctor['consultation_duration'];
    
    // Handle times that cross midnight
    $start_timestamp = strtotime($start_time);
    $end_timestamp = strtotime($end_time);
    
    // If end time is less than start time, it means it crosses to next day
    if ($end_timestamp <= $start_timestamp) {
        $end_timestamp = strtotime('+1 day', $end_timestamp);
    }
    
    $total_seconds = $end_timestamp - $start_timestamp;
    $total_slots = floor($total_seconds / ($consultation_duration * 60));
    
    // Apply lunch break if exists
    if ($doctor['lunch_break_start'] && $doctor['lunch_break_end'] && 
        $doctor['lunch_break_start'] != '00:00:00' && $doctor['lunch_break_end'] != '00:00:00') {
        
        $lunch_start = strtotime($doctor['lunch_break_start']);
        $lunch_end = strtotime($doctor['lunch_break_end']);
        
        // Handle lunch break that crosses midnight
        if ($lunch_end <= $lunch_start) {
            $lunch_end = strtotime('+1 day', $lunch_end);
        }
        
        // Calculate slots lost due to lunch
        $lunch_seconds = $lunch_end - $lunch_start;
        $lunch_slots = floor($lunch_seconds / ($consultation_duration * 60));
        $total_slots = max(0, $total_slots - $lunch_slots);
    }
    
    // Apply max daily patients limit
    if ($doctor['max_daily_patients'] && $doctor['max_daily_patients'] > 0) {
        $total_slots = min($total_slots, $doctor['max_daily_patients']);
    }
    
    $available_slots = max(0, $total_slots - $booked_count);
    
    return $available_slots;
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
    HAVING doctor_count > 0
    ORDER BY d.name";
$departments = $conn->query($departments_query);

// =============================
// GET AVAILABLE DATES FOR A DEPARTMENT (AJAX)
// =============================
if (isset($_GET['action']) && $_GET['action'] == 'get_available_dates' && isset($_GET['department_id'])) {
    header('Content-Type: application/json');
    $department_id = intval($_GET['department_id']);
    
    // Get all doctors in the department
    $doctors_query = "SELECT * FROM doctors WHERE department_id = ?";
    $stmt = $conn->prepare($doctors_query);
    $stmt->bind_param("i", $department_id);
    $stmt->execute();
    $doctors = $stmt->get_result();
    
    if ($doctors->num_rows == 0) {
        echo json_encode([
            'available_dates' => [],
            'date_details' => [],
            'has_available_dates' => false,
            'message' => 'No doctors registered in this department'
        ]);
        exit;
    }
    
    $doctor_list = [];
    while ($doctor = $doctors->fetch_assoc()) {
        $doctor_list[] = $doctor;
    }
    
    $available_dates = [];
    $date_details = [];
    
    // Generate next 90 days
    $start_date = new DateTime();
    $end_date = new DateTime('+3 months');
    $interval = new DateInterval('P1D');
    $date_range = new DatePeriod($start_date, $interval, $end_date);
    
    foreach ($date_range as $date) {
        $date_str = $date->format('Y-m-d');
        $available_doctors_count = 0;
        $total_slots_available = 0;
        $doctor_names = [];
        
        foreach ($doctor_list as $doctor) {
            $available_slots = calculateAvailableSlots($doctor, $date_str);
            if ($available_slots > 0) {
                $available_doctors_count++;
                $total_slots_available += $available_slots;
                $doctor_names[] = $doctor['doctor_id'];
            }
        }
        
        if ($available_doctors_count > 0) {
            $available_dates[] = $date_str;
            $date_details[$date_str] = [
                'available_doctors' => $available_doctors_count,
                'total_slots' => $total_slots_available,
                'date_formatted' => $date->format('l, F j, Y')
            ];
        }
    }
    
    echo json_encode([
        'available_dates' => $available_dates,
        'date_details' => $date_details,
        'has_available_dates' => !empty($available_dates),
        'total_doctors' => count($doctor_list)
    ]);
    exit;
}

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
    $patient_phone = trim($_POST['patient_phone'] ?? '');
    $patient_gender = $_POST['patient_gender'] ?? '';
    $patient_age = intval($_POST['patient_age'] ?? 0);
    $patient_address = trim($_POST['patient_address'] ?? '');
    $department_id = intval($_POST['department_id'] ?? 0);
    $appointment_date = $_POST['appointment_date'] ?? '';
    $symptoms = trim($_POST['symptoms'] ?? '');
    
    // Validation
    $errors = [];
    if (empty($patient_name)) $errors[] = "Name is required";
    if (empty($patient_email)) $errors[] = "Email is required";
    if (empty($patient_phone)) $errors[] = "Phone is required";
    if (empty($patient_gender)) $errors[] = "Please select gender";
    if ($patient_age < 1 || $patient_age > 150) $errors[] = "Please enter a valid age (1-150)";
    if (!filter_var($patient_email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
    if ($department_id == 0) $errors[] = "Please select a department";
    if (empty($appointment_date)) $errors[] = "Please select a date";
    
    if (empty($errors)) {
        // Get all doctors in the department with their availability
        $doctors_query = "
            SELECT d.*, u.name as doctor_name, u.email as doctor_email, dept.name as department_name
            FROM doctors d
            JOIN users u ON d.user_id = u.user_id
            JOIN departments dept ON d.department_id = dept.department_id
            WHERE d.department_id = ?";
        
        $doctors_stmt = $conn->prepare($doctors_query);
        $doctors_stmt->bind_param("i", $department_id);
        $doctors_stmt->execute();
        $available_doctors = $doctors_stmt->get_result();
        
        if ($available_doctors->num_rows > 0) {
            $selected_doctor = null;
            $earliest_slot = null;
            $assigned_queue = null;
            
            // Check each doctor for available slots
            while ($doctor = $available_doctors->fetch_assoc()) {
                $available_slots = calculateAvailableSlots($doctor, $appointment_date);
                
                if ($available_slots > 0) {
                    // Get current booked count for this doctor on this date
                    $booked_query = "SELECT COUNT(*) as booked FROM appointments 
                                     WHERE doctor_id = ? AND DATE(appointment_time) = ? AND status != 'Cancelled'";
                    $booked_stmt = $conn->prepare($booked_query);
                    $booked_stmt->bind_param("is", $doctor['doctor_id'], $appointment_date);
                    $booked_stmt->execute();
                    $booked_count = $booked_stmt->get_result()->fetch_assoc()['booked'];
                    
                    // Calculate next available time
                    $start_time = $doctor['start_time'];
                    $consultation_duration = $doctor['consultation_duration'] * 60;
                    
                    $start_timestamp = strtotime($start_time);
                    $next_slot_time = $start_timestamp + ($booked_count * $consultation_duration);
                    
                    // Handle lunch break
                    if ($doctor['lunch_break_start'] && $doctor['lunch_break_end'] &&
                        $doctor['lunch_break_start'] != '00:00:00' && $doctor['lunch_break_end'] != '00:00:00') {
                        
                        $lunch_start = strtotime($doctor['lunch_break_start']);
                        $lunch_end = strtotime($doctor['lunch_break_end']);
                        
                        if ($lunch_end <= $lunch_start) {
                            $lunch_end = strtotime('+1 day', $lunch_end);
                        }
                        
                        if ($next_slot_time >= $lunch_start && $next_slot_time < $lunch_end) {
                            $next_slot_time = $lunch_end + (($next_slot_time - $lunch_start) % $consultation_duration);
                        }
                    }
                    
                    $slot_datetime = date('Y-m-d H:i:s', strtotime($appointment_date . ' ' . date('H:i:s', $next_slot_time)));
                    
                    if ($selected_doctor === null || strtotime($slot_datetime) < strtotime($earliest_slot)) {
                        $selected_doctor = $doctor;
                        $earliest_slot = $slot_datetime;
                        $assigned_queue = $booked_count + 1;
                    }
                }
            }
            
            if ($selected_doctor) {
                // Check if user already exists
                $user_query = "SELECT user_id, name FROM users WHERE email = ? OR phone = ?";
                $user_stmt = $conn->prepare($user_query);
                $user_stmt->bind_param("ss", $patient_email, $patient_phone);
                $user_stmt->execute();
                $user_result = $user_stmt->get_result();
                
                if ($user_result->num_rows > 0) {
                    $user = $user_result->fetch_assoc();
                    $user_id = $user['user_id'];
                    
                    // Update patient details if needed
                    $patient_query = "SELECT patient_id FROM patients WHERE user_id = ?";
                    $patient_stmt = $conn->prepare($patient_query);
                    $patient_stmt->bind_param("i", $user_id);
                    $patient_stmt->execute();
                    $patient_result = $patient_stmt->get_result();
                    
                    if ($patient_result->num_rows > 0) {
                        $patient = $patient_result->fetch_assoc();
                        $patient_id = $patient['patient_id'];
                        
                        // Update patient age, gender, address
                        $update_patient = "UPDATE patients SET age = ?, gender = ?, address = ? WHERE patient_id = ?";
                        $update_stmt = $conn->prepare($update_patient);
                        $update_stmt->bind_param("issi", $patient_age, $patient_gender, $patient_address, $patient_id);
                        $update_stmt->execute();
                    } else {
                        $insert_patient = "INSERT INTO patients (user_id, age, gender, address) VALUES (?, ?, ?, ?)";
                        $patient_stmt = $conn->prepare($insert_patient);
                        $patient_stmt->bind_param("iiss", $user_id, $patient_age, $patient_gender, $patient_address);
                        $patient_stmt->execute();
                        $patient_id = $conn->insert_id;
                    }
                } else {
                    $conn->begin_transaction();
                    try {
                        $insert_user = "INSERT INTO users (name, phone, email, password, role, created_at) 
                                       VALUES (?, ?, ?, ?, 'patient', NOW())";
                        $user_stmt = $conn->prepare($insert_user);
                        $default_password = password_hash("welcome123", PASSWORD_DEFAULT);
                        $user_stmt->bind_param("ssss", $patient_name, $patient_phone, $patient_email, $default_password);
                        $user_stmt->execute();
                        
                        $user_id = $conn->insert_id;
                        
                        $insert_patient = "INSERT INTO patients (user_id, age, gender, address) VALUES (?, ?, ?, ?)";
                        $patient_stmt = $conn->prepare($insert_patient);
                        $patient_stmt->bind_param("iiss", $user_id, $patient_age, $patient_gender, $patient_address);
                        $patient_stmt->execute();
                        
                        $patient_id = $conn->insert_id;
                        $conn->commit();
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Error creating patient record: " . $e->getMessage();
                    }
                }
                
                if (!isset($error) || empty($error)) {
                    // Create appointment
                    $insert_appointment = "INSERT INTO appointments (patient_id, doctor_id, department_id, appointment_time, symptoms, status, created_at) 
                                         VALUES (?, ?, ?, ?, ?, 'Confirmed', NOW())";
                    $appointment_stmt = $conn->prepare($insert_appointment);
                    $appointment_stmt->bind_param("iiiss", $patient_id, $selected_doctor['doctor_id'], $department_id, $earliest_slot, $symptoms);
                    
                    if ($appointment_stmt->execute()) {
                        $appointment_id = $conn->insert_id;
                        
                        $insert_queue = "INSERT INTO queues (appointment_id, queue_number, status, created_at) 
                                       VALUES (?, ?, 'Waiting', NOW())";
                        $queue_stmt = $conn->prepare($insert_queue);
                        $queue_stmt->bind_param("ii", $appointment_id, $assigned_queue);
                        $queue_stmt->execute();
                        
                        $booking_success = true;
                        $booked_appointment = [
                            'patient_name' => $patient_name,
                            'patient_email' => $patient_email,
                            'patient_phone' => $patient_phone,
                            'patient_gender' => $patient_gender,
                            'patient_age' => $patient_age,
                            'patient_address' => $patient_address,
                            'doctor_name' => $selected_doctor['doctor_name'],
                            'doctor_email' => $selected_doctor['doctor_email'],
                            'department_name' => $selected_doctor['department_name'],
                            'appointment_time' => $earliest_slot,
                            'queue_number' => $assigned_queue,
                            'appointment_id' => $appointment_id,
                            'symptoms' => $symptoms,
                            'estimated_wait' => ($assigned_queue - 1) * $selected_doctor['consultation_duration'] . ' minutes'
                        ];
                        
                        // ========== SEND EMAIL TO PATIENT ==========
                        $patient_subject = "Appointment Confirmation - Hôpital de la Renaissance";
                        $patient_body = "
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <style>
                                body { font-family: Arial, sans-serif; }
                                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                                .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; }
                                .details { background: #f9f9f9; padding: 15px; margin: 20px 0; border-radius: 8px; }
                                .queue-number { font-size: 24px; font-weight: bold; color: #2CA6A4; }
                                .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                                .info { background: #e8f4f8; padding: 10px; border-radius: 5px; margin: 10px 0; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <div class='header'>
                                    <h2>Appointment Confirmation</h2>
                                </div>
                                <p>Dear <strong>{$patient_name}</strong>,</p>
                                <div class='details'>
                                    <p><strong>Appointment ID:</strong> #{$appointment_id}</p>
                                    <p><strong>Department:</strong> {$selected_doctor['department_name']}</p>
                                    <p><strong>Doctor:</strong> Dr. {$selected_doctor['doctor_name']}</p>
                                    <p><strong>Date:</strong> " . date('l, F j, Y', strtotime($earliest_slot)) . "</p>
                                    <p><strong>Time:</strong> " . date('h:i A', strtotime($earliest_slot)) . "</p>
                                    <p><strong>Queue Number:</strong> <span class='queue-number'>#" . str_pad($assigned_queue, 3, '0', STR_PAD_LEFT) . "</span></p>
                                    <p><strong>Estimated Wait Time:</strong> " . ($assigned_queue - 1) * $selected_doctor['consultation_duration'] . " minutes</p>
                                </div>
                                <div class='info'>
                                    <p><i class='fas fa-info-circle'></i> Please arrive 15 minutes before your scheduled time.</p>
                                    <p>Bring your ID and any relevant medical records.</p>
                                </div>
                                <p>Thank you for choosing Hôpital de la Renaissance.</p>
                                <div class='footer'>
                                    <p>Hôpital de la Renaissance - Smart Healthcare System</p>
                                    <p>For assistance, call: +250 791432028</p>
                                </div>
                            </div>
                        </body>
                        </html>";
                        
                        sendEmailNotification($patient_email, $patient_subject, $patient_body, $patient_name);
                        
                        // ========== SEND EMAIL TO DOCTOR ==========
                        $doctor_subject = "New Appointment Assigned - Dr. " . $selected_doctor['doctor_name'];
                        $doctor_body = "
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <style>
                                body { font-family: Arial, sans-serif; }
                                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                                .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; }
                                .details { background: #f9f9f9; padding: 15px; margin: 20px 0; border-radius: 8px; }
                                .patient-info { background: #e8f4f8; padding: 10px; margin: 10px 0; border-radius: 5px; }
                                .queue-number { font-size: 24px; font-weight: bold; color: #2CA6A4; }
                                .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <div class='header'>
                                    <h2>New Appointment Assigned</h2>
                                </div>
                                <p>Dear Dr. <strong>{$selected_doctor['doctor_name']}</strong>,</p>
                                <div class='details'>
                                    <p><strong>Appointment ID:</strong> #{$appointment_id}</p>
                                    <p><strong>Department:</strong> {$selected_doctor['department_name']}</p>
                                    <p><strong>Date & Time:</strong> " . date('l, F j, Y', strtotime($earliest_slot)) . " at " . date('h:i A', strtotime($earliest_slot)) . "</p>
                                    <p><strong>Queue Number:</strong> <span class='queue-number'>#" . str_pad($assigned_queue, 3, '0', STR_PAD_LEFT) . "</span></p>
                                </div>
                                
                                <h3>Patient Information:</h3>
                                <div class='patient-info'>
                                    <p><strong>Name:</strong> {$patient_name}</p>
                                    <p><strong>Age:</strong> {$patient_age} years</p>
                                    <p><strong>Gender:</strong> {$patient_gender}</p>
                                    <p><strong>Phone:</strong> {$patient_phone}</p>
                                    <p><strong>Email:</strong> {$patient_email}</p>
                                    " . ($patient_address ? "<p><strong>Address:</strong> " . htmlspecialchars($patient_address) . "</p>" : "") . "
                                    " . ($symptoms ? "<p><strong>Symptoms:</strong> " . htmlspecialchars($symptoms) . "</p>" : "") . "
                                </div>
                                
                                <div class='footer'>
                                    <p>Please review the patient's symptoms and prepare for consultation.</p>
                                    <p>Hôpital de la Renaissance - Smart Healthcare System</p>
                                </div>
                            </div>
                        </body>
                        </html>";
                        
                        sendEmailNotification($selected_doctor['doctor_email'], $doctor_subject, $doctor_body, 'Dr. ' . $selected_doctor['doctor_name']);
                        
                        $message = "Appointment booked successfully! A confirmation email has been sent to both you and your doctor.";
                    }
                }
            } else {
                $error = "No available slots on the selected date. Please choose another date.";
            }
        } else {
            $error = "No doctors found in this department.";
        }
    } else {
        $error = implode("<br>", $errors);
    }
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
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #0f172a; color: #e2e8f0; line-height: 1.6; }
        :root {
            --primary: #2CA6A4;
            --primary-dark: #1f7f7d;
            --card-bg: #1e293b;
            --card-border: #334155;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --error: #ef4444;
            --glow: 0 0 20px rgba(44, 166, 164, 0.3);
        }
        .container { max-width: 800px; margin: 0 auto; padding: 2rem; }
        .header {
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--card-border);
            padding: 1rem 2rem;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .header-content { max-width: 1280px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; }
        .logo { display: flex; align-items: center; gap: 1rem; }
        .logo-icon {
            width: 48px; height: 48px; background: var(--primary); border-radius: 14px;
            display: flex; align-items: center; justify-content: center; font-size: 1.8rem;
            color: white; box-shadow: var(--glow);
        }
        .logo-text h1 { font-size: 1.3rem; font-weight: 700; color: var(--text-primary); }
        .logo-text span { font-size: 0.8rem; color: var(--text-secondary); }
        .nav-links { display: flex; gap: 2rem; }
        .nav-link { color: var(--text-secondary); text-decoration: none; font-weight: 500; transition: all 0.3s; }
        .nav-link:hover { color: var(--primary); }
        .page-header { text-align: center; margin-bottom: 3rem; }
        .page-header h1 { font-size: 2.5rem; font-weight: 700; margin-bottom: 1rem; color: var(--primary); }
        .page-header p { color: var(--text-secondary); font-size: 1.1rem; max-width: 600px; margin: 0 auto; }
        .card {
            background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 24px;
            padding: 2rem; box-shadow: 0 20px 25px rgba(0,0,0,0.5);
        }
        .card-header { margin-bottom: 2rem; text-align: center; }
        .card-header h2 { color: var(--text-primary); font-size: 1.5rem; margin-bottom: 0.5rem; }
        .form-group { margin-bottom: 1.5rem; }
        .form-group label { display: block; color: var(--text-secondary); font-size: 0.9rem; font-weight: 500; margin-bottom: 0.5rem; }
        .form-group label i { color: var(--primary); margin-right: 0.5rem; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 1rem; background: #334155; border: 1px solid var(--card-border);
            border-radius: 12px; color: var(--text-primary); font-size: 1rem; transition: all 0.3s;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(44, 166, 164, 0.2);
        }
        .form-group select:disabled, .form-group input:disabled { opacity: 0.6; cursor: not-allowed; background: #1e293b; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; }
        .gender-group { display: flex; gap: 1rem; align-items: center; }
        .gender-option { display: flex; align-items: center; gap: 0.5rem; cursor: pointer; padding: 0.5rem 1rem; background: #334155; border-radius: 8px; border: 1px solid var(--card-border); transition: all 0.3s; }
        .gender-option.selected { background: var(--primary); border-color: var(--primary); }
        .gender-option input { width: auto; margin: 0; padding: 0; display: none; }
        .gender-option i { font-size: 1.2rem; }
        .btn {
            padding: 1rem 2rem; border-radius: 12px; font-weight: 600; font-size: 1rem; cursor: pointer;
            transition: all 0.3s; border: none; display: inline-flex; align-items: center;
            gap: 0.5rem; justify-content: center; width: 100%;
        }
        .btn-primary { background: var(--primary); color: white; box-shadow: 0 4px 6px rgba(0,0,0,0.3); }
        .btn-primary:hover:not(:disabled) { background: var(--primary-dark); transform: translateY(-2px); box-shadow: var(--glow); }
        .btn-primary:disabled { opacity: 0.6; cursor: not-allowed; }
        .alert { padding: 1rem; border-radius: 12px; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.5rem; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }
        .alert-success { background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.2); color: #10b981; }
        .alert-error { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); color: #ef4444; }
        .alert-warning { background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.2); color: #f59e0b; }
        .booking-result { background: #334155; border-radius: 16px; padding: 2rem; margin-top: 2rem; animation: slideUp 0.5s ease; }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        .result-header { text-align: center; margin-bottom: 2rem; }
        .result-header i { font-size: 3rem; color: var(--success); margin-bottom: 1rem; }
        .detail-row { display: flex; justify-content: space-between; padding: 0.75rem 0; border-bottom: 1px solid var(--card-border); }
        .queue-number { font-size: 2rem; color: var(--primary); font-weight: 700; }
        .info-box { background: #334155; border-left: 4px solid var(--primary); padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .info-box i { color: var(--primary); margin-right: 0.5rem; }
        .loading-spinner { display: inline-block; width: 20px; height: 20px; border: 2px solid rgba(255,255,255,0.3); border-radius: 50%; border-top-color: white; animation: spin 0.8s linear infinite; margin-right: 8px; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .footer { background: var(--card-bg); border-top: 1px solid var(--card-border); padding: 2rem; margin-top: 4rem; text-align: center; color: var(--text-secondary); }
        @media (max-width: 768px) { .form-row, .form-row-3 { grid-template-columns: 1fr; } .page-header h1 { font-size: 2rem; } }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-content">
            <div class="logo">
                <div class="logo-icon"><i class="fas fa-hospital"></i></div>
                <div class="logo-text"><h1>Hôpital de la Renaissance</h1><span>Smart Healthcare System</span></div>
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
            <h1><i class="fas fa-calendar-check"></i> Smart Appointment Booking</h1>
            <p>Select a department and date - our system will automatically assign the best available doctor</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-calendar-plus" style="color: var(--primary);"></i> Book Appointment</h2>
                <p>Fill in your details - we'll handle the rest</p>
            </div>

            <?php if ($departments->num_rows == 0): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> No departments with registered doctors found. Please contact the administrator.
                </div>
            <?php endif; ?>

            <?php if ($booking_success && $booked_appointment): ?>
                <div class="booking-result">
                    <div class="result-header">
                        <i class="fas fa-check-circle"></i>
                        <h3>Appointment Confirmed!</h3>
                        <p>A confirmation email has been sent to your email address.</p>
                    </div>
                    <div class="detail-row"><span>Patient Name</span><span><?php echo htmlspecialchars($booked_appointment['patient_name']); ?></span></div>
                    <div class="detail-row"><span>Appointment ID</span><span style="color: var(--primary); font-weight: 700;">#<?php echo $booked_appointment['appointment_id']; ?></span></div>
                    <div class="detail-row"><span>Department</span><span><?php echo htmlspecialchars($booked_appointment['department_name']); ?></span></div>
                    <div class="detail-row"><span>Doctor</span><span>Dr. <?php echo htmlspecialchars($booked_appointment['doctor_name']); ?></span></div>
                    <div class="detail-row"><span>Date & Time</span><span><?php echo date('M d, Y h:i A', strtotime($booked_appointment['appointment_time'])); ?></span></div>
                    <div class="detail-row"><span>Queue Number</span><span class="queue-number">#<?php echo str_pad($booked_appointment['queue_number'], 3, '0', STR_PAD_LEFT); ?></span></div>
                    <div class="detail-row"><span>Estimated Wait</span><span><?php echo $booked_appointment['estimated_wait']; ?></span></div>
                    <div style="margin-top: 2rem; text-align: center;">
                        <a href="appointment.php" class="btn btn-primary" style="width: auto; padding: 0.75rem 2rem;"><i class="fas fa-plus"></i> Book Another</a>
                    </div>
                </div>
            <?php else: ?>
                <form method="POST" action="" id="bookingForm">
                    <input type="hidden" name="book_appointment" value="1">
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>Smart Assignment:</strong> After booking, we'll automatically find the doctor with the earliest available slot.
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Full Name</label>
                        <input type="text" name="patient_name" placeholder="Enter your full name" required>
                    </div>
                    
                    <div class="form-row-3">
                        <div class="form-group">
                            <label><i class="fas fa-envelope"></i> Email</label>
                            <input type="email" name="patient_email" placeholder="your@email.com" required>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-phone"></i> Phone</label>
                            <input type="tel" name="patient_phone" placeholder="+250 XXX XXX XXX" required>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-calendar-alt"></i> Age</label>
                            <input type="number" name="patient_age" placeholder="Age" min="1" max="150" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-venus-mars"></i> Gender</label>
                            <div class="gender-group">
                                <label class="gender-option" onclick="selectGender('Male')">
                                    <i class="fas fa-mars"></i>
                                    <input type="radio" name="patient_gender" value="Male"> Male
                                </label>
                                <label class="gender-option" onclick="selectGender('Female')">
                                    <i class="fas fa-venus"></i>
                                    <input type="radio" name="patient_gender" value="Female"> Female
                                </label>
                                <label class="gender-option" onclick="selectGender('Other')">
                                    <i class="fas fa-genderless"></i>
                                    <input type="radio" name="patient_gender" value="Other"> Other
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-map-marker-alt"></i> Address (Optional)</label>
                            <input type="text" name="patient_address" placeholder="Your address">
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
                                        (<?php echo $dept['doctor_count']; ?> doctors)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label><i class="fas fa-calendar-alt"></i> Available Dates</label>
                            <select name="appointment_date" id="appointmentDateSelect" required disabled>
                                <option value="">First select a department</option>
                            </select>
                            <small id="dateHelpText" style="color: var(--text-secondary); display: block; margin-top: 5px;"></small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-notes-medical"></i> Symptoms / Reason</label>
                        <textarea name="symptoms" rows="3" placeholder="Briefly describe your symptoms"></textarea>
                    </div>
                    
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="fas fa-calendar-check"></i> Book Appointment
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <p>© 2026 Hôpital de la Renaissance · Smart Queue System</p>
    </footer>

    <script>
        const departmentSelect = document.getElementById('departmentSelect');
        const dateSelect = document.getElementById('appointmentDateSelect');
        const dateHelpText = document.getElementById('dateHelpText');
        const submitBtn = document.getElementById('submitBtn');
        
        let availableDatesData = {};
        
        // Gender selection styling
        function selectGender(gender) {
            const options = document.querySelectorAll('.gender-option');
            options.forEach(option => {
                option.classList.remove('selected');
                const input = option.querySelector('input');
                if (input && input.value === gender) {
                    option.classList.add('selected');
                    input.checked = true;
                }
            });
        }
        
        departmentSelect.addEventListener('change', async function() {
            const departmentId = this.value;
            
            if (!departmentId) {
                dateSelect.disabled = true;
                dateSelect.innerHTML = '<option value="">First select a department</option>';
                dateHelpText.innerHTML = '';
                return;
            }
            
            // Show loading
            dateSelect.disabled = true;
            dateSelect.innerHTML = '<option value="">Loading available dates...</option>';
            dateHelpText.innerHTML = '<span class="loading-spinner"></span> Checking doctor availability for the next 3 months...';
            
            try {
                const response = await fetch(`?action=get_available_dates&department_id=${departmentId}`);
                const data = await response.json();
                
                if (data.has_available_dates && data.available_dates.length > 0) {
                    availableDatesData = data.date_details || {};
                    
                    // Build options
                    let options = '<option value="">Select an available date</option>';
                    data.available_dates.forEach(date => {
                        const details = data.date_details[date];
                        const displayDate = details ? details.date_formatted : date;
                        const slotText = details && details.total_slots ? ` (${details.total_slots} slots available)` : '';
                        options += `<option value="${date}">${displayDate} <span class="date-badge">${details?.available_doctors || 0} doctor(s) available${slotText}</span></option>`;
                    });
                    
                    dateSelect.innerHTML = options;
                    dateSelect.disabled = false;
                    dateHelpText.innerHTML = `<i class="fas fa-check-circle" style="color: var(--success);"></i> ${data.available_dates.length} available dates found. Please select one.`;
                    dateHelpText.style.color = 'var(--success)';
                } else {
                    let message = '';
                    if (data.total_doctors > 0) {
                        message = 'No available dates found in the next 3 months. This could be because:<br>' +
                                 '• Doctors may not be working on any days in the next 3 months<br>' +
                                 '• All available slots may be fully booked<br>' +
                                 '• Please check back later or try another department';
                    } else {
                        message = 'No doctors registered in this department. Please contact the administrator.';
                    }
                    dateSelect.innerHTML = '<option value="">No available dates found</option>';
                    dateSelect.disabled = true;
                    dateHelpText.innerHTML = `<i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i> ${message}`;
                    dateHelpText.style.color = 'var(--warning)';
                }
            } catch (error) {
                console.error('Error:', error);
                dateSelect.innerHTML = '<option value="">Error loading dates</option>';
                dateSelect.disabled = true;
                dateHelpText.innerHTML = '<i class="fas fa-exclamation-circle" style="color: var(--error);"></i> Error loading available dates. Please try again.';
                dateHelpText.style.color = 'var(--error)';
            }
        });
        
        document.getElementById('bookingForm')?.addEventListener('submit', function(e) {
            const departmentId = departmentSelect.value;
            const appointmentDate = dateSelect.value;
            const genderSelected = document.querySelector('input[name="patient_gender"]:checked');
            const age = document.querySelector('input[name="patient_age"]').value;
            
            if (!departmentId) {
                e.preventDefault();
                alert('Please select a department');
                return;
            }
            
            if (!appointmentDate) {
                e.preventDefault();
                alert('Please select an appointment date');
                return;
            }
            
            if (!genderSelected) {
                e.preventDefault();
                alert('Please select your gender');
                return;
            }
            
            if (!age || age < 1 || age > 150) {
                e.preventDefault();
                alert('Please enter a valid age (1-150)');
                return;
            }
            
            submitBtn.innerHTML = '<span class="loading-spinner"></span> Booking your appointment...';
            submitBtn.disabled = true;
        });
    </script>
</body>
</html>