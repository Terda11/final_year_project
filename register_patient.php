<?php
session_start();
include 'include/config.php';

// Include PHPMailer
require 'phpmailer/PHPMailer.php';
require 'phpmailer/SMTP.php';
require 'phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendEmailNotification($to, $subject, $body) {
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
        $mail->addAddress($to);
        
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);

        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $doctor_id = intval($_POST['doctor_id'] ?? 0);
    $name = $conn->real_escape_string($_POST['name'] ?? '');
    $phone = $conn->real_escape_string($_POST['phone'] ?? '');
    $email = $conn->real_escape_string($_POST['email'] ?? '');
    $symptoms = $conn->real_escape_string($_POST['symptoms'] ?? '');
    $appointment_time = $_POST['appointment_time'] ?? '';

    // Check if user exists
    $user_check = $conn->query("SELECT user_id FROM users WHERE email = '$email' OR phone = '$phone'");
    
    if ($user_check->num_rows > 0) {
        $user = $user_check->fetch_assoc();
        $user_id = $user['user_id'];
        
        $patient_check = $conn->query("SELECT patient_id FROM patients WHERE user_id = $user_id");
        if ($patient_check->num_rows > 0) {
            $patient = $patient_check->fetch_assoc();
            $patient_id = $patient['patient_id'];
        } else {
            $_SESSION['error'] = "Patient record not found";
            header("Location: index.php");
            exit;
        }
    } else {
        // Create new user and patient
        $conn->begin_transaction();
        try {
            $default_password = "welcome123";
            $conn->query("INSERT INTO users (name, phone, email, password, role) 
                         VALUES ('$name', '$phone', '$email', '$default_password', 'patient')");
            $user_id = $conn->insert_id;
            
            $conn->query("INSERT INTO patients (user_id) VALUES ($user_id)");
            $patient_id = $conn->insert_id;
            
            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = "Registration failed";
            header("Location: index.php");
            exit;
        }
    }

    // Get doctor and department info
    $doctor_info = $conn->query("
        SELECT d.*, u.name as doctor_name, u.email as doctor_email, dept.name as department_name
        FROM doctors d
        JOIN users u ON d.user_id = u.user_id
        JOIN departments dept ON d.department_id = dept.department_id
        WHERE d.doctor_id = $doctor_id
    ")->fetch_assoc();

    // Create appointment
    $appointment_time = date('Y-m-d H:i:s', strtotime($appointment_time));
    $conn->query("INSERT INTO appointments (patient_id, doctor_id, department_id, appointment_time, symptoms, status) 
                 VALUES ($patient_id, $doctor_id, {$doctor_info['department_id']}, '$appointment_time', '$symptoms', 'Confirmed')");
    
    $appointment_id = $conn->insert_id;

    // Get queue number
    $queue_query = $conn->query("
        SELECT COUNT(*) + 1 as next_queue 
        FROM queues q
        JOIN appointments a ON q.appointment_id = a.appointment_id
        WHERE a.doctor_id = $doctor_id 
        AND DATE(a.appointment_time) = DATE('$appointment_time')
    ");
    $queue_number = $queue_query->fetch_assoc()['next_queue'];

    // Create queue entry
    $conn->query("INSERT INTO queues (appointment_id, queue_number, status) 
                 VALUES ($appointment_id, $queue_number, 'Waiting')");

    // Send email to patient
    $patient_subject = "Appointment Confirmation - Hôpital de la Renaissance";
    $patient_body = "
    <html>
    <body style='font-family: Arial, sans-serif;'>
        <h2 style='color: #2CA6A4;'>Appointment Confirmed</h2>
        <p>Dear <strong>$name</strong>,</p>
        <p>Your appointment has been confirmed:</p>
        <table style='border-collapse: collapse; width: 100%;'>
            <tr><td><strong>Appointment ID:</strong></td><td>#$appointment_id</td></tr>
            <tr><td><strong>Doctor:</strong></td><td>Dr. {$doctor_info['doctor_name']}</td></tr>
            <tr><td><strong>Department:</strong></td><td>{$doctor_info['department_name']}</td></tr>
            <tr><td><strong>Date:</strong></td><td>" . date('M d, Y', strtotime($appointment_time)) . "</td></tr>
            <tr><td><strong>Time:</strong></td><td>" . date('h:i A', strtotime($appointment_time)) . "</td></tr>
            <tr><td><strong>Queue Number:</strong></td><td style='font-size: 24px; color: #2CA6A4;'>#$queue_number</td></tr>
        </table>
        <p>Please arrive 15 minutes before your appointment.</p>
    </body>
    </html>";
    
    sendEmailNotification($email, $patient_subject, $patient_body);

    // Send email to doctor
    $doctor_subject = "New Appointment - " . date('M d, Y', strtotime($appointment_time));
    $doctor_body = "
    <html>
    <body style='font-family: Arial, sans-serif;'>
        <h2 style='color: #2CA6A4;'>New Appointment Assigned</h2>
        <p>Dear <strong>Dr. {$doctor_info['doctor_name']}</strong>,</p>
        <p>A new appointment has been scheduled:</p>
        <table style='border-collapse: collapse; width: 100%;'>
            <tr><td><strong>Patient:</strong></td><td>$name</td></tr>
            <tr><td><strong>Contact:</strong></td><td>$phone / $email</td></tr>
            <tr><td><strong>Appointment ID:</strong></td><td>#$appointment_id</td></tr>
            <tr><td><strong>Date:</strong></td><td>" . date('M d, Y', strtotime($appointment_time)) . "</td></tr>
            <tr><td><strong>Time:</strong></td><td>" . date('h:i A', strtotime($appointment_time)) . "</td></tr>
            <tr><td><strong>Queue Number:</strong></td><td>#$queue_number</td></tr>
            <tr><td><strong>Symptoms:</strong></td><td>$symptoms</td></tr>
        </table>
    </body>
    </html>";
    
    sendEmailNotification($doctor_info['doctor_email'], $doctor_subject, $doctor_body);

    $_SESSION['success'] = "Appointment booked successfully! Check your email for confirmation.";
    $_SESSION['appointment_id'] = $appointment_id;
    $_SESSION['queue_number'] = $queue_number;
    
    header("Location: index.php#tracking");
    exit;
}
?>