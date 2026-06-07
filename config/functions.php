<?php
// includes/functions.php

/**
 * Get or create user
 */
function getOrCreateUser($conn, $name, $email, $phone, $role) {
    // Check if user exists
    $check = $conn->query("SELECT user_id FROM users WHERE email = '$email' OR phone = '$phone'");
    if ($check && $check->num_rows > 0) {
        $user = $check->fetch_assoc();
        return $user['user_id'];
    }
    
    // Create new user
    $password = "welcome123"; // Default password
    $insert = "INSERT INTO users (name, email, phone, password, role) VALUES ('$name', '$email', '$phone', '$password', '$role')";
    
    if ($conn->query($insert)) {
        return $conn->insert_id;
    }
    
    return false;
}

/**
 * Get patient ID from user ID
 */
function getPatientId($conn, $user_id) {
    // Check if patient exists
    $check = $conn->query("SELECT patient_id FROM patients WHERE user_id = $user_id");
    if ($check && $check->num_rows > 0) {
        $patient = $check->fetch_assoc();
        return $patient['patient_id'];
    }
    
    // Create new patient
    $insert = "INSERT INTO patients (user_id) VALUES ($user_id)";
    if ($conn->query($insert)) {
        return $conn->insert_id;
    }
    
    return false;
}

/**
 * Find best doctor and slot
 */
function findBestDoctorSlot($conn, $department_id, $appointment_date, $preferred_time = 'any') {
    $result = ['success' => false, 'message' => '', 'doctor' => null, 'appointment_time' => null, 'queue_number' => null];
    
    // Get all doctors in department
    $doctors_query = "
        SELECT d.*, u.name as doctor_name, u.email as doctor_email, dept.name as department_name,
               (SELECT COUNT(*) FROM appointments a 
                WHERE a.doctor_id = d.doctor_id 
                AND DATE(a.appointment_time) = '$appointment_date' 
                AND a.status != 'Cancelled') as booked_count
        FROM doctors d
        JOIN users u ON d.user_id = u.user_id
        JOIN departments dept ON d.department_id = dept.department_id
        WHERE d.department_id = $department_id
        ORDER BY booked_count ASC";
    
    $doctors = $conn->query($doctors_query);
    
    if (!$doctors || $doctors->num_rows == 0) {
        $result['message'] = 'No doctors found in this department';
        return $result;
    }
    
    $selected_doctor = null;
    $earliest_slot = null;
    $assigned_queue = null;
    
    // Check each doctor for available slots
    while ($doctor = $doctors->fetch_assoc()) {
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
            
            // Check if slot matches preferred time
            if ($preferred_time != 'any') {
                $hour = (int)date('H', $next_slot_time);
                $matches = false;
                
                if ($preferred_time == 'morning' && $hour >= 8 && $hour < 12) $matches = true;
                elseif ($preferred_time == 'afternoon' && $hour >= 12 && $hour < 17) $matches = true;
                elseif ($preferred_time == 'evening' && $hour >= 17 && $hour < 20) $matches = true;
                
                if (!$matches) continue;
            }
            
            // Select this doctor if we haven't selected one yet, or if this slot is earlier
            if ($selected_doctor === null || strtotime($slot_datetime) < strtotime($earliest_slot)) {
                $selected_doctor = $doctor;
                $earliest_slot = $slot_datetime;
                $assigned_queue = $doctor['booked_count'] + 1;
            }
        }
    }
    
    if ($selected_doctor) {
        $result['success'] = true;
        $result['doctor'] = $selected_doctor;
        $result['appointment_time'] = $earliest_slot;
        $result['queue_number'] = $assigned_queue;
    } else {
        $result['message'] = 'No available slots on this date. Please choose another date.';
    }
    
    return $result;
}

/**
 * Create appointment
 */
function createAppointment($conn, $patient_id, $doctor_id, $department_id, $appointment_time, $symptoms) {
    $symptoms = $conn->real_escape_string($symptoms);
    $insert = "INSERT INTO appointments (patient_id, doctor_id, department_id, appointment_time, symptoms, status) 
               VALUES ($patient_id, $doctor_id, $department_id, '$appointment_time', '$symptoms', 'Confirmed')";
    
    if ($conn->query($insert)) {
        return $conn->insert_id;
    }
    
    return false;
}

/**
 * Create queue entry
 */
function createQueueEntry($conn, $appointment_id, $queue_number) {
    $insert = "INSERT INTO queues (appointment_id, queue_number, status) VALUES ($appointment_id, $queue_number, 'Waiting')";
    return $conn->query($insert);
}

/**
 * Get queue position and estimated wait
 */
function getQueuePosition($conn, $appointment_id, $department_id, $appointment_date) {
    // Get appointment details
    $app = $conn->query("
        SELECT a.*, d.consultation_duration
        FROM appointments a
        JOIN doctors d ON a.doctor_id = d.doctor_id
        WHERE a.appointment_id = $appointment_id
    ")->fetch_assoc();
    
    // Count patients ahead in the same department for the same day
    $ahead = $conn->query("
        SELECT COUNT(*) as total_ahead
        FROM queues q
        JOIN appointments a ON q.appointment_id = a.appointment_id
        JOIN doctors d ON a.doctor_id = d.doctor_id
        WHERE d.department_id = $department_id
        AND DATE(a.appointment_time) = '$appointment_date'
        AND q.status = 'Waiting'
        AND a.appointment_time < '{$app['appointment_time']}'
    ")->fetch_assoc();
    
    $total_ahead = $ahead['total_ahead'] ?? 0;
    $position = $total_ahead + 1;
    $estimated_wait = $total_ahead * ($app['consultation_duration'] ?? 15) . ' minutes';
    
    return [
        'position' => $position,
        'total_ahead' => $total_ahead,
        'estimated_wait' => $estimated_wait
    ];
}

/**
 * Get appointment details for tracking
 */
function getAppointmentDetails($conn, $appointment_id, $email = '', $phone = '') {
    $appointment_id = intval($appointment_id);
    
    $query = "
        SELECT a.*, 
               u.name as patient_name,
               u.email,
               u.phone,
               doc_user.name as doctor_name,
               doc_user.email as doctor_email,
               d.name as department_name,
               d.department_id,
               doc.consultation_duration,
               q.queue_id,
               q.queue_number,
               q.status as queue_status,
               q.created_at as queue_created,
               q.updated_at as queue_updated,
               (SELECT COUNT(*) FROM queues q2
                JOIN appointments a2 ON q2.appointment_id = a2.appointment_id
                WHERE a2.doctor_id = a.doctor_id
                AND DATE(a2.appointment_time) = DATE(a.appointment_time)
                AND q2.status = 'Waiting'
                AND q2.queue_number < q.queue_number) as patients_ahead,
               (SELECT COUNT(*) FROM queues q3
                JOIN appointments a3 ON q3.appointment_id = a3.appointment_id
                WHERE a3.doctor_id = a.doctor_id
                AND DATE(a3.appointment_time) = DATE(a.appointment_time)
                AND q3.status = 'Waiting') as total_in_queue,
               (SELECT q4.queue_number FROM queues q4
                JOIN appointments a4 ON q4.appointment_id = a4.appointment_id
                WHERE a4.doctor_id = a.doctor_id
                AND DATE(a4.appointment_time) = DATE(a.appointment_time)
                AND q4.status = 'In Progress'
                LIMIT 1) as currently_serving
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN users u ON p.user_id = u.user_id
        JOIN doctors doc ON a.doctor_id = doc.doctor_id
        JOIN users doc_user ON doc.user_id = doc_user.user_id
        JOIN departments d ON doc.department_id = d.department_id
        LEFT JOIN queues q ON a.appointment_id = q.appointment_id
        WHERE a.appointment_id = $appointment_id
    ";
    
    if (!empty($email)) {
        $email = $conn->real_escape_string($email);
        $query .= " AND (u.email = '$email'";
        if (!empty($phone)) {
            $phone = $conn->real_escape_string($phone);
            $query .= " OR u.phone = '$phone'";
        }
        $query .= ")";
    }
    
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        $data = $result->fetch_assoc();
        
        // Calculate estimated wait
        if ($data['patients_ahead'] > 0) {
            $data['estimated_wait'] = ($data['patients_ahead'] * $data['consultation_duration']) . ' minutes';
        } else {
            $data['estimated_wait'] = 'You are next!';
        }
        
        // Calculate position in queue
        $data['position'] = ($data['patients_ahead'] ?? 0) + 1;
        
        return $data;
    }
    
    return false;
}

/**
 * Get live queue status for all departments
 */
function getLiveQueueStatus($conn) {
    return $conn->query("
        SELECT 
            d.name as department_name,
            d.department_id,
            COUNT(CASE WHEN q.status = 'Waiting' THEN 1 END) as waiting,
            MAX(CASE WHEN q.status = 'In Progress' THEN q.queue_number END) as serving,
            MIN(CASE WHEN q.status = 'Waiting' THEN q.queue_number END) as next,
            d.average_service_time as avg_time
        FROM departments d
        LEFT JOIN doctors doc ON d.department_id = doc.department_id
        LEFT JOIN appointments a ON doc.doctor_id = a.doctor_id AND DATE(a.appointment_time) = CURDATE()
        LEFT JOIN queues q ON a.appointment_id = q.appointment_id
        GROUP BY d.department_id
        HAVING waiting > 0 OR serving IS NOT NULL
        ORDER BY waiting DESC
    ");
}