<?php
// cron/send_reminders.php
// Run this script every minute using cron: * * * * * php /path/to/cron/send_reminders.php

require_once '../includes/config.php';
require_once '../includes/email_functions.php';

// Get pending reminders that are due
$now = date('Y-m-d H:i:s');
$reminders = $conn->query("
    SELECT r.*, a.appointment_id, a.appointment_time
    FROM email_reminders r
    JOIN appointments a ON r.appointment_id = a.appointment_id
    WHERE r.sent = 0 
    AND r.scheduled_time <= '$now'
    ORDER BY r.scheduled_time ASC
");

if ($reminders && $reminders->num_rows > 0) {
    while ($reminder = $reminders->fetch_assoc()) {
        // Send the reminder
        $result = sendReminderEmail(
            $reminder['recipient_email'],
            $reminder['recipient_name'],
            $reminder['appointment_time'],
            $reminder['doctor_name'],
            $reminder['queue_number'] ?? 1,
            getMinutesBefore($reminder['reminder_type'])
        );
        
        // Mark as sent
        if ($result['success']) {
            $conn->query("UPDATE email_reminders SET sent = 1, sent_at = NOW() WHERE reminder_id = {$reminder['reminder_id']}");
        } else {
            // Log error
            error_log("Failed to send reminder {$reminder['reminder_id']}: " . $result['message']);
        }
    }
}

// Also check for appointments happening now
$current_time = date('Y-m-d H:i:s');
$exact_reminders = $conn->query("
    SELECT a.appointment_id, a.appointment_time, u.email, u.name as patient_name, 
           doc_user.name as doctor_name, q.queue_number
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    JOIN doctors doc ON a.doctor_id = doc.doctor_id
    JOIN users doc_user ON doc.user_id = doc_user.user_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.status = 'Confirmed'
    AND a.appointment_time BETWEEN DATE_SUB('$current_time', INTERVAL 5 MINUTE) AND DATE_ADD('$current_time', INTERVAL 5 MINUTE)
    AND a.appointment_id NOT IN (SELECT appointment_id FROM email_reminders WHERE reminder_type = 'exact' AND sent = 1)
");

if ($exact_reminders && $exact_reminders->num_rows > 0) {
    while ($app = $exact_reminders->fetch_assoc()) {
        sendReminderEmail(
            $app['email'],
            $app['patient_name'],
            $app['appointment_time'],
            $app['doctor_name'],
            $app['queue_number'] ?? 1,
            0
        );
    }
}

function getMinutesBefore($type) {
    switch ($type) {
        case '24h': return 1440;
        case '1h': return 60;
        case '10min': return 10;
        default: return 0;
    }
}

echo "Reminders processed at " . date('Y-m-d H:i:s') . "\n";