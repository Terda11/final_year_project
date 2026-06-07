<?php
// includes/email_functions.php
require_once 'phpmailer/PHPMailer.php';
require_once 'phpmailer/SMTP.php';
require_once 'phpmailer/Exception.php';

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
        $mail->Password   = 'bswcdfbbfvzcukbh';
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

/**
 * Send appointment confirmation to patient
 */
function sendAppointmentConfirmation($email, $name, $appointment) {
    $subject = "Appointment Confirmation - Hôpital de la Renaissance";
    
    $body = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { padding: 20px; background: #f9f9f9; border: 1px solid #ddd; }
            .details { background: white; padding: 15px; border-radius: 5px; margin: 20px 0; }
            .detail-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee; }
            .queue-number { font-size: 24px; font-weight: bold; color: #2CA6A4; }
            .reminder { background: #fff3cd; border-left: 4px solid #ffc107; padding: 10px; margin: 20px 0; }
            .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
            .track-link { display: inline-block; background: #2CA6A4; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 20px 0; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>🏥 Hôpital de la Renaissance</h2>
                <p>Appointment Confirmation</p>
            </div>
            <div class='content'>
                <p>Dear <strong>{$name}</strong>,</p>
                <p>Your appointment has been confirmed with the following details:</p>
                
                <div class='details'>
                    <div class='detail-row'>
                        <span>Appointment ID:</span>
                        <span><strong>APT-" . str_pad($appointment['appointment_id'], 4, '0', STR_PAD_LEFT) . "</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Department:</span>
                        <span><strong>{$appointment['department_name']}</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Doctor:</span>
                        <span><strong>Dr. {$appointment['doctor_name']}</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Date:</span>
                        <span><strong>" . date('l, F j, Y', strtotime($appointment['appointment_time'])) . "</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Time:</span>
                        <span><strong>" . date('h:i A', strtotime($appointment['appointment_time'])) . "</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Queue Number:</span>
                        <span class='queue-number'>#" . str_pad($appointment['queue_number'], 2, '0', STR_PAD_LEFT) . "</span>
                    </div>
                    <div class='detail-row'>
                        <span>Estimated Wait:</span>
                        <span>{$appointment['estimated_wait']}</span>
                    </div>
                </div>
                
                <div class='reminder'>
                    <strong><i class='fas fa-bell'></i> Important Reminders:</strong>
                    <ul style='margin-top: 10px;'>
                        <li>Please arrive 15 minutes before your scheduled time</li>
                        <li>Bring your ID and insurance card</li>
                        <li>You will receive reminders 24 hours, 1 hour, and 10 minutes before your appointment</li>
                    </ul>
                </div>
                
                <p><strong>Symptoms:</strong> {$appointment['symptoms']}</p>
                
                <div style='text-align: center;'>
                    <a href='http://localhost/shqm/track.php?appointment={$appointment['appointment_id']}&email=" . urlencode($email) . "' class='track-link'>
                        <i class='fas fa-search'></i> Track Your Appointment
                    </a>
                </div>
                
                <p>Thank you for choosing Hôpital de la Renaissance.</p>
            </div>
            <div class='footer'>
                <p>This is an automated message. Please do not reply to this email.</p>
                <p>© 2026 Hôpital de la Renaissance. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>";
    
    return sendEmailNotification($email, $subject, $body);
}

/**
 * Send notification to doctor
 */
function sendDoctorNotification($email, $doctor_name, $appointment) {
    $subject = "New Appointment Assigned - " . date('Y-m-d', strtotime($appointment['appointment_time']));
    
    $body = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { padding: 20px; background: #f9f9f9; border: 1px solid #ddd; }
            .details { background: white; padding: 15px; border-radius: 5px; margin: 20px 0; }
            .detail-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee; }
            .symptoms { background: #fff3cd; border-left: 4px solid #ffc107; padding: 10px; margin: 20px 0; }
            .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>🏥 Hôpital de la Renaissance</h2>
                <p>New Appointment Assignment</p>
            </div>
            <div class='content'>
                <p>Dear <strong>Dr. {$doctor_name}</strong>,</p>
                <p>A new appointment has been assigned to you:</p>
                
                <div class='details'>
                    <div class='detail-row'>
                        <span>Appointment ID:</span>
                        <span><strong>APT-" . str_pad($appointment['appointment_id'], 4, '0', STR_PAD_LEFT) . "</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Patient Name:</span>
                        <span><strong>{$appointment['patient_name']}</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Patient Contact:</span>
                        <span>{$appointment['patient_phone']} / {$appointment['patient_email']}</span>
                    </div>
                    <div class='detail-row'>
                        <span>Department:</span>
                        <span><strong>{$appointment['department_name']}</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Date:</span>
                        <span><strong>" . date('l, F j, Y', strtotime($appointment['appointment_time'])) . "</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Time:</span>
                        <span><strong>" . date('h:i A', strtotime($appointment['appointment_time'])) . "</strong></span>
                    </div>
                    <div class='detail-row'>
                        <span>Queue Number:</span>
                        <span><strong>#" . str_pad($appointment['queue_number'], 2, '0', STR_PAD_LEFT) . "</strong></span>
                    </div>
                </div>
                
                <div class='symptoms'>
                    <h4 style='margin: 0; color: #856404;'>Patient Symptoms:</h4>
                    <p style='margin: 10px 0 0; color: #856404;'>{$appointment['symptoms']}</p>
                </div>
                
                <p>Total appointments for today: <span style='background: #2CA6A4; color: white; padding: 3px 10px; border-radius: 3px;'>" . ($appointment['total_ahead'] + 1) . "</span></p>
            </div>
            <div class='footer'>
                <p>This is an automated notification from the hospital management system.</p>
                <p>© 2026 Hôpital de la Renaissance</p>
            </div>
        </div>
    </body>
    </html>";
    
    return sendEmailNotification($email, $subject, $body);
}

/**
 * Send reminder email
 */
function sendReminderEmail($email, $name, $appointment_time, $doctor_name, $queue_number, $minutes_before) {
    $time_remaining = $minutes_before == 1440 ? '24 hours' : ($minutes_before == 60 ? '1 hour' : ($minutes_before == 10 ? '10 minutes' : $minutes_before . ' minutes'));
    
    $subject = "Appointment Reminder - " . $time_remaining . " to go";
    
    $body = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #2CA6A4; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { padding: 20px; background: #f9f9f9; border: 1px solid #ddd; }
            .reminder-box { background: #e3f2fd; border-left: 4px solid #2196f3; padding: 15px; margin: 20px 0; }
            .time-badge { background: #ff9800; color: white; padding: 5px 15px; border-radius: 20px; display: inline-block; }
            .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
            .track-link { display: inline-block; background: #2CA6A4; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>🏥 Hôpital de la Renaissance</h2>
                <p>Appointment Reminder</p>
            </div>
            <div class='content'>
                <div class='reminder-box'>
                    <span class='time-badge'><i class='fas fa-clock'></i> {$time_remaining} remaining</span>
                </div>
                
                <p>Dear <strong>{$name}</strong>,</p>
                <p>This is a reminder for your upcoming appointment:</p>
                
                <p><strong>Doctor:</strong> Dr. {$doctor_name}<br>
                <strong>Date:</strong> " . date('l, F j, Y', strtotime($appointment_time)) . "<br>
                <strong>Time:</strong> " . date('h:i A', strtotime($appointment_time)) . "<br>
                <strong>Queue Number:</strong> #" . str_pad($queue_number, 2, '0', STR_PAD_LEFT) . "</p>
                
                " . ($minutes_before <= 10 ? "
                <div style='background: #f8d7da; border-left: 4px solid #dc3545; padding: 10px; margin: 20px 0;'>
                    <strong><i class='fas fa-exclamation-triangle'></i> Urgent:</strong> Your appointment is in less than 10 minutes. Please proceed to the department immediately.
                </div>
                " : "") . "
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='http://localhost/shqm/track.php' class='track-link'>
                        <i class='fas fa-search'></i> Check Live Queue Status
                    </a>
                </div>
                
                <p>Thank you for choosing Hôpital de la Renaissance.</p>
            </div>
            <div class='footer'>
                <p>This is an automated reminder. Please do not reply.</p>
            </div>
        </div>
    </body>
    </html>";
    
    return sendEmailNotification($email, $subject, $body);
}

/**
 * Schedule reminders in database
 */
function scheduleReminders($conn, $appointment_id, $appointment_time, $patient_email, $patient_name, $doctor_name) {
    // Create reminders table if not exists
    $conn->query("
        CREATE TABLE IF NOT EXISTS email_reminders (
            reminder_id INT AUTO_INCREMENT PRIMARY KEY,
            appointment_id INT NOT NULL,
            recipient_email VARCHAR(255) NOT NULL,
            recipient_name VARCHAR(255) NOT NULL,
            doctor_name VARCHAR(255) NOT NULL,
            reminder_type ENUM('24h', '1h', '10min', 'exact') NOT NULL,
            scheduled_time DATETIME NOT NULL,
            sent TINYINT DEFAULT 0,
            sent_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE,
            INDEX (scheduled_time, sent)
        )
    ");
    
    $appointment_timestamp = strtotime($appointment_time);
    
    // Schedule 24h reminder
    $reminder_24h = date('Y-m-d H:i:s', $appointment_timestamp - 86400);
    if ($reminder_24h > date('Y-m-d H:i:s')) {
        $conn->query("INSERT INTO email_reminders (appointment_id, recipient_email, recipient_name, doctor_name, reminder_type, scheduled_time) 
                     VALUES ($appointment_id, '$patient_email', '$patient_name', '$doctor_name', '24h', '$reminder_24h')");
    }
    
    // Schedule 1h reminder
    $reminder_1h = date('Y-m-d H:i:s', $appointment_timestamp - 3600);
    if ($reminder_1h > date('Y-m-d H:i:s')) {
        $conn->query("INSERT INTO email_reminders (appointment_id, recipient_email, recipient_name, doctor_name, reminder_type, scheduled_time) 
                     VALUES ($appointment_id, '$patient_email', '$patient_name', '$doctor_name', '1h', '$reminder_1h')");
    }
    
    // Schedule 10min reminder
    $reminder_10min = date('Y-m-d H:i:s', $appointment_timestamp - 600);
    if ($reminder_10min > date('Y-m-d H:i:s')) {
        $conn->query("INSERT INTO email_reminders (appointment_id, recipient_email, recipient_name, doctor_name, reminder_type, scheduled_time) 
                     VALUES ($appointment_id, '$patient_email', '$patient_name', '$doctor_name', '10min', '$reminder_10min')");
    }
    
    // Schedule exact time reminder
    $conn->query("INSERT INTO email_reminders (appointment_id, recipient_email, recipient_name, doctor_name, reminder_type, scheduled_time) 
                 VALUES ($appointment_id, '$patient_email', '$patient_name', '$doctor_name', 'exact', '$appointment_time')");
}