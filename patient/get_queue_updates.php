<?php
// get_queue_updates.php
session_start();
include "../config/database.php";

header('Content-Type: application/json');

// Check database connection
if (!$conn) {
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$patient_id = $input['patient_id'] ?? $_SESSION['patient_id'];
$doctor_id = $input['doctor_id'] ?? null;

$response = [
    'changed' => false,
    'position_changed' => false,
    'new_position' => null,
    'total_waiting' => 0,
    'reload_needed' => false
];

// Check if patient's queue status has changed
$query = "SELECT q.status, q.queue_number, a.appointment_time
          FROM queues q
          JOIN appointments a ON q.appointment_id = a.appointment_id
          WHERE a.patient_id = ? 
          AND DATE(a.appointment_time) = CURDATE()
          ORDER BY q.updated_at DESC LIMIT 1";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $current = $result->fetch_assoc();
    $stmt->close();

    if ($current && $doctor_id) {
        // Get position in queue
        $position_query = "SELECT COUNT(*) as ahead FROM queues q
                          JOIN appointments a ON q.appointment_id = a.appointment_id
                          WHERE a.doctor_id = ? 
                          AND DATE(a.appointment_time) = CURDATE()
                          AND q.status = 'Waiting'
                          AND a.appointment_time <= ?
                          AND q.queue_number < ?";
        $stmt = $conn->prepare($position_query);
        if ($stmt) {
            $stmt->bind_param("isi", $doctor_id, $current['appointment_time'], $current['queue_number']);
            $stmt->execute();
            $position_result = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            $response['new_position'] = ($position_result['ahead'] ?? 0) + 1;
            
            // Get total waiting
            $total_query = "SELECT COUNT(*) as total FROM queues q
                           JOIN appointments a ON q.appointment_id = a.appointment_id
                           WHERE a.doctor_id = ? 
                           AND DATE(a.appointment_time) = CURDATE()
                           AND q.status = 'Waiting'";
            $stmt = $conn->prepare($total_query);
            if ($stmt) {
                $stmt->bind_param("i", $doctor_id);
                $stmt->execute();
                $total_result = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $response['total_waiting'] = $total_result['total'] ?? 0;
            }
            
            // Check if status changed to In Progress or Completed
            if ($current['status'] != 'Waiting') {
                $response['reload_needed'] = true;
            }
            
            $response['changed'] = true;
            $response['position_changed'] = true;
        }
    }
}

// Get now serving updates
$now_serving_query = "SELECT COUNT(*) as count FROM queues WHERE status = 'In Progress'";
$result = $conn->query($now_serving_query);
if ($result) {
    $now_serving_count = $result->fetch_assoc()['count'];
    
    // Store previous state in session to detect changes
    if (!isset($_SESSION['last_now_serving'])) {
        $_SESSION['last_now_serving'] = $now_serving_count;
    } else if ($_SESSION['last_now_serving'] != $now_serving_count) {
        $response['changed'] = true;
        $_SESSION['last_now_serving'] = $now_serving_count;
    }
}

echo json_encode($response);
?>