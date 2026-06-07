<?php
// doctor/consultation.php
require_once 'header.php';
require_once 'sidebar.php';

// Get doctor ID
$doctor_id = $_SESSION['doctor_id'];

// Get appointment ID from URL
$appointment_id = isset($_GET['appointment_id']) ? intval($_GET['appointment_id']) : 0;

if (!$appointment_id) {
    header("Location: appointments.php");
    exit();
}

// =============================
// GET APPOINTMENT DETAILS
// =============================
$appointment_query = "
    SELECT 
        a.*,
        p.patient_id,
        p.age,
        p.gender,
        p.address,
        u.name as patient_name,
        u.phone,
        u.email,
        u.created_at as patient_since,
        d.name as doctor_name,
        dept.name as department_name,
        dept.department_id,
        q.queue_number,
        q.status as queue_status,
        q.created_at as queue_join_time,
        TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as waiting_minutes,
        TIMESTAMPDIFF(MINUTE, q.updated_at, NOW()) as consultation_minutes
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    JOIN doctors doc ON a.doctor_id = doc.doctor_id
    JOIN users d ON doc.user_id = d.user_id
    JOIN departments dept ON doc.department_id = dept.department_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.appointment_id = ? AND a.doctor_id = ?";

$appointment_stmt = $conn->prepare($appointment_query);
$appointment_stmt->bind_param("ii", $appointment_id, $doctor_id);
$appointment_stmt->execute();
$appointment = $appointment_stmt->get_result()->fetch_assoc();

if (!$appointment) {
    header("Location: appointments.php");
    exit();
}

// =============================
// HANDLE FORM SUBMISSIONS
// =============================
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // Save Diagnosis
    if (isset($_POST['save_diagnosis'])) {
        $diagnosis_title = $_POST['diagnosis_title'];
        $diagnosis_description = $_POST['diagnosis_description'];
        
        // Check if diagnosis exists
        $check_query = "SELECT diagnosis_id FROM diagnoses WHERE appointment_id = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("i", $appointment_id);
        $check_stmt->execute();
        $exists = $check_stmt->get_result()->fetch_assoc();
        
        if ($exists) {
            $query = "UPDATE diagnoses SET diagnosis_title = ?, description = ? WHERE appointment_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ssi", $diagnosis_title, $diagnosis_description, $appointment_id);
        } else {
            $query = "INSERT INTO diagnoses (appointment_id, diagnosis_title, description) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("iss", $appointment_id, $diagnosis_title, $diagnosis_description);
        }
        
        if ($stmt->execute()) {
            $message = "Diagnosis saved successfully";
        } else {
            $error = "Failed to save diagnosis";
        }
    }
    
    // Add Prescription
    if (isset($_POST['add_prescription'])) {
        $medicine_id = $_POST['medicine_id'];
        $dosage = $_POST['dosage'];
        $frequency = $_POST['frequency'];
        $duration = intval($_POST['duration']);
        $instructions = $_POST['instructions'];
        
        $query = "INSERT INTO prescriptions (appointment_id, medicine_id, dosage, frequency, duration, instructions) 
                  VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iissis", $appointment_id, $medicine_id, $dosage, $frequency, $duration, $instructions);
        
        if ($stmt->execute()) {
            $message = "Prescription added successfully";
        } else {
            $error = "Failed to add prescription";
        }
    }
    
    // Update Prescription
    if (isset($_POST['update_prescription'])) {
        $prescription_id = $_POST['prescription_id'];
        $medicine_id = $_POST['medicine_id'];
        $dosage = $_POST['dosage'];
        $frequency = $_POST['frequency'];
        $duration = intval($_POST['duration']);
        $instructions = $_POST['instructions'];
        
        $query = "UPDATE prescriptions SET medicine_id = ?, dosage = ?, frequency = ?, duration = ?, instructions = ? 
                  WHERE prescription_id = ? AND appointment_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("issiiii", $medicine_id, $dosage, $frequency, $duration, $instructions, $prescription_id, $appointment_id);
        
        if ($stmt->execute()) {
            $message = "Prescription updated successfully";
        } else {
            $error = "Failed to update prescription";
        }
    }
    
    // Delete Prescription
    if (isset($_POST['delete_prescription'])) {
        $prescription_id = $_POST['prescription_id'];
        
        $query = "DELETE FROM prescriptions WHERE prescription_id = ? AND appointment_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $prescription_id, $appointment_id);
        
        if ($stmt->execute()) {
            $message = "Prescription deleted successfully";
        } else {
            $error = "Failed to delete prescription";
        }
    }
    
    // Add Lab Test
    if (isset($_POST['add_lab_test'])) {
        $test_category_id = $_POST['test_category_id'];
        $test_name = $_POST['test_name'];
        $test_notes = $_POST['test_notes'];
        
        $query = "INSERT INTO lab_tests (appointment_id, test_category_id, test_name, notes, status) 
                  VALUES (?, ?, ?, ?, 'Pending')";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iiss", $appointment_id, $test_category_id, $test_name, $test_notes);
        
        if ($stmt->execute()) {
            $message = "Lab test ordered successfully";
        } else {
            $error = "Failed to order lab test";
        }
    }
    
    // Update Lab Test Result
    if (isset($_POST['update_lab_result'])) {
        $test_id = $_POST['test_id'];
        $result_value = $_POST['result_value'];
        $normal_range = $_POST['normal_range'];
        $test_notes = $_POST['test_notes'];
        $status = $_POST['status'];
        
        $completed_date = ($status == 'Completed') ? date('Y-m-d H:i:s') : null;
        
        $query = "UPDATE lab_tests SET result_value = ?, normal_range = ?, notes = ?, status = ?, completed_date = ? 
                  WHERE test_id = ? AND appointment_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("sssssii", $result_value, $normal_range, $test_notes, $status, $completed_date, $test_id, $appointment_id);
        
        if ($stmt->execute()) {
            $message = "Lab test updated successfully";
        } else {
            $error = "Failed to update lab test";
        }
    }
    
    // Delete Lab Test
    if (isset($_POST['delete_lab_test'])) {
        $test_id = $_POST['test_id'];
        
        $query = "DELETE FROM lab_tests WHERE test_id = ? AND appointment_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $test_id, $appointment_id);
        
        if ($stmt->execute()) {
            $message = "Lab test deleted successfully";
        } else {
            $error = "Failed to delete lab test";
        }
    }
    
    // Add Medical Note
    if (isset($_POST['add_note'])) {
        $note_content = $_POST['note_content'];
        
        $query = "INSERT INTO medical_notes (appointment_id, doctor_id, notes) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iis", $appointment_id, $doctor_id, $note_content);
        
        if ($stmt->execute()) {
            $message = "Medical note added successfully";
        } else {
            $error = "Failed to add medical note";
        }
    }
    
    // Complete Appointment
    if (isset($_POST['complete_appointment'])) {
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update queue status
            $queue_query = "UPDATE queues SET status = 'Completed' WHERE appointment_id = ?";
            $queue_stmt = $conn->prepare($queue_query);
            $queue_stmt->bind_param("i", $appointment_id);
            $queue_stmt->execute();
            
            // Update appointment status
            $app_query = "UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?";
            $app_stmt = $conn->prepare($app_query);
            $app_stmt->bind_param("i", $appointment_id);
            $app_stmt->execute();
            
            $conn->commit();
            
            // Redirect back to appointments or queue
            header("Location: appointments.php?success=completed");
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to complete appointment: " . $e->getMessage();
        }
    }
}

// =============================
// GET EXISTING DATA
// =============================

// Get Diagnosis
$diagnosis_query = "SELECT * FROM diagnoses WHERE appointment_id = ?";
$diagnosis_stmt = $conn->prepare($diagnosis_query);
$diagnosis_stmt->bind_param("i", $appointment_id);
$diagnosis_stmt->execute();
$diagnosis = $diagnosis_stmt->get_result()->fetch_assoc();

// Get Prescriptions
$prescriptions_query = "
    SELECT p.*, m.name as medicine_name, m.dosage_form 
    FROM prescriptions p
    JOIN medicines m ON p.medicine_id = m.medicine_id
    WHERE p.appointment_id = ?
    ORDER BY p.created_at DESC";
$prescriptions_stmt = $conn->prepare($prescriptions_query);
$prescriptions_stmt->bind_param("i", $appointment_id);
$prescriptions_stmt->execute();
$prescriptions = $prescriptions_stmt->get_result();

// Get Lab Tests
$lab_tests_query = "
    SELECT lt.*, ltc.category_name 
    FROM lab_tests lt
    JOIN lab_test_categories ltc ON lt.test_category_id = ltc.category_id
    WHERE lt.appointment_id = ?
    ORDER BY lt.requested_date DESC";
$lab_tests_stmt = $conn->prepare($lab_tests_query);
$lab_tests_stmt->bind_param("i", $appointment_id);
$lab_tests_stmt->execute();
$lab_tests = $lab_tests_stmt->get_result();

// Get Medical Notes
$notes_query = "
    SELECT mn.*, u.name as doctor_name
    FROM medical_notes mn
    JOIN doctors d ON mn.doctor_id = d.doctor_id
    JOIN users u ON d.user_id = u.user_id
    WHERE mn.appointment_id = ?
    ORDER BY mn.created_at DESC";
$notes_stmt = $conn->prepare($notes_query);
$notes_stmt->bind_param("i", $appointment_id);
$notes_stmt->execute();
$medical_notes = $notes_stmt->get_result();

// Get Medicines List
$medicines_query = "SELECT * FROM medicines ORDER BY name";
$medicines = $conn->query($medicines_query);

// Get Lab Categories
$categories_query = "SELECT * FROM lab_test_categories ORDER BY category_name";
$categories = $conn->query($categories_query);

// Get Patient History Summary
$history_query = "
    SELECT 
        COUNT(*) as total_visits,
        COUNT(CASE WHEN status = 'Completed' THEN 1 END) as completed_visits,
        MIN(appointment_time) as first_visit,
        MAX(appointment_time) as last_visit
    FROM appointments 
    WHERE patient_id = ? AND doctor_id = ?";
$history_stmt = $conn->prepare($history_query);
$history_stmt->bind_param("ii", $appointment['patient_id'], $doctor_id);
$history_stmt->execute();
$history = $history_stmt->get_result()->fetch_assoc();
?>

<div class="main-content">
    <!-- Top Header -->
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">Patient Consultation</span>
        </div>
        
        <div class="header-right">
            <!-- Timer Display -->
            <div class="timer-display" id="timerDisplay">
                <i class="fas fa-hourglass-half"></i>
                <span id="consultationTimer"><?php echo $appointment['consultation_minutes'] ?? 0; ?></span> min
            </div>
            
            <!-- Doctor Profile -->
            <div class="doctor-profile">
                <div class="doctor-avatar">
                    <?php echo strtoupper(substr($doctor_name, 0, 1)); ?>
                </div>
                <div class="doctor-info">
                    <div class="doctor-name">Dr. <?php echo htmlspecialchars($doctor_name); ?></div>
                    <div class="doctor-role">Doctor</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="content">
        
        <?php if ($message): ?>
            <div class="alert alert-success fade-in">
                <i class="fas fa-check-circle"></i> <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error fade-in">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- Patient Header Card -->
        <div class="patient-header-card">
            <div class="patient-avatar-large">
                <?php echo strtoupper(substr($appointment['patient_name'], 0, 2)); ?>
            </div>
            <div class="patient-info-summary">
                <h1><?php echo htmlspecialchars($appointment['patient_name']); ?></h1>
                <div class="patient-meta">
                    <span><i class="fas fa-id-card"></i> ID: PAT-<?php echo str_pad($appointment['patient_id'], 4, '0', STR_PAD_LEFT); ?></span>
                    <span><i class="fas fa-user"></i> <?php echo $appointment['age']; ?> years, <?php echo $appointment['gender']; ?></span>
                    <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($appointment['phone']); ?></span>
                    <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($appointment['email']); ?></span>
                </div>
                <div class="appointment-meta">
                    <span class="badge" style="background: #2CA6A4;">Dr. <?php echo htmlspecialchars($appointment['doctor_name']); ?></span>
                    <span class="badge" style="background: #f59e0b;"><?php echo htmlspecialchars($appointment['department_name']); ?></span>
                    <span class="badge" style="background: #3b82f6;">Queue #<?php echo str_pad($appointment['queue_number'], 3, '0', STR_PAD_LEFT); ?></span>
                    <span class="badge" style="background: #8b5cf6;"><?php echo date('M d, Y h:i A', strtotime($appointment['appointment_time'])); ?></span>
                </div>
            </div>
            <div class="patient-stats">
                <div class="stat-item">
                    <div class="stat-value"><?php echo $history['total_visits'] ?? 1; ?></div>
                    <div class="stat-label">Total Visits</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo $history['completed_visits'] ?? 0; ?></div>
                    <div class="stat-label">Completed</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo $appointment['waiting_minutes'] ?? 0; ?></div>
                    <div class="stat-label">Wait Time (min)</div>
                </div>
            </div>
        </div>

        <!-- Symptoms Section -->
        <?php if ($appointment['symptoms']): ?>
        <div class="symptoms-card">
            <div class="symptoms-icon">
                <i class="fas fa-notes-medical"></i>
            </div>
            <div class="symptoms-content">
                <h3>Patient's Symptoms / Complaints</h3>
                <p><?php echo nl2br(htmlspecialchars($appointment['symptoms'])); ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Consultation Tabs -->
        <div class="consultation-tabs">
            <button class="tab-btn active" onclick="showConsultTab('diagnosis')">
                <i class="fas fa-stethoscope"></i> Diagnosis
            </button>
            <button class="tab-btn" onclick="showConsultTab('prescriptions')">
                <i class="fas fa-prescription"></i> Prescriptions
            </button>
            <button class="tab-btn" onclick="showConsultTab('lab_tests')">
                <i class="fas fa-flask"></i> Lab Tests
            </button>
            <button class="tab-btn" onclick="showConsultTab('notes')">
                <i class="fas fa-file-medical"></i> Medical Notes
            </button>
            <button class="tab-btn" onclick="showConsultTab('history')">
                <i class="fas fa-history"></i> History
            </button>
        </div>

        <!-- Diagnosis Tab -->
        <div id="diagnosis-tab" class="consult-tab active">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-stethoscope" style="color: #2CA6A4;"></i> Diagnosis</h3>
                </div>
                
                <form method="POST">
                    <div style="margin-bottom: 1rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Diagnosis Title</label>
                        <input type="text" name="diagnosis_title" 
                               value="<?php echo htmlspecialchars($diagnosis['diagnosis_title'] ?? ''); ?>"
                               placeholder="e.g., Acute Bronchitis, Hypertension, etc."
                               style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Clinical Description</label>
                        <textarea name="diagnosis_description" rows="5" 
                                  placeholder="Describe your clinical findings, observations, and diagnosis in detail..."
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"><?php echo htmlspecialchars($diagnosis['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <button type="submit" name="save_diagnosis" class="btn-primary">
                        <i class="fas fa-save"></i> Save Diagnosis
                    </button>
                </form>
            </div>
        </div>

        <!-- Prescriptions Tab -->
        <div id="prescriptions-tab" class="consult-tab">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header">
                    <h3><i class="fas fa-prescription" style="color: #2CA6A4;"></i> Add Prescription</h3>
                </div>
                
                <form method="POST">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1rem;">
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Medicine</label>
                            <select name="medicine_id" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                                <option value="">Select Medicine</option>
                                <?php 
                                $medicines->data_seek(0);
                                while($med = $medicines->fetch_assoc()): 
                                ?>
                                <option value="<?php echo $med['medicine_id']; ?>">
                                    <?php echo htmlspecialchars($med['name'] . ' - ' . $med['dosage_form']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Dosage</label>
                            <input type="text" name="dosage" placeholder="e.g., 500mg, 1 tablet, 10ml" required
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Frequency</label>
                            <select name="frequency" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                                <option value="">Select Frequency</option>
                                <option value="Once daily">Once daily</option>
                                <option value="Twice daily">Twice daily</option>
                                <option value="Three times daily">Three times daily</option>
                                <option value="Four times daily">Four times daily</option>
                                <option value="Every 4 hours">Every 4 hours</option>
                                <option value="Every 6 hours">Every 6 hours</option>
                                <option value="Every 8 hours">Every 8 hours</option>
                                <option value="At bedtime">At bedtime</option>
                                <option value="As needed">As needed (PRN)</option>
                                <option value="Before meals">Before meals</option>
                                <option value="After meals">After meals</option>
                            </select>
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Duration (days)</label>
                            <input type="number" name="duration" min="1" max="90" required
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Special Instructions</label>
                        <textarea name="instructions" rows="3" placeholder="e.g., Take with food, avoid alcohol, etc."
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"></textarea>
                    </div>
                    
                    <button type="submit" name="add_prescription" class="btn-primary">
                        <i class="fas fa-plus"></i> Add Prescription
                    </button>
                </form>
            </div>
            
            <!-- Prescriptions List -->
            <?php if ($prescriptions && $prescriptions->num_rows > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Current Prescriptions</h3>
                </div>
                
                <div class="prescriptions-list">
                    <?php while($rx = $prescriptions->fetch_assoc()): ?>
                    <div class="prescription-item" id="rx-<?php echo $rx['prescription_id']; ?>">
                        <div class="prescription-header">
                            <div>
                                <span class="medicine-name"><?php echo htmlspecialchars($rx['medicine_name']); ?></span>
                                <span class="medicine-form"><?php echo htmlspecialchars($rx['dosage_form']); ?></span>
                            </div>
                            <div class="prescription-actions">
                                <button class="btn-icon" onclick="editPrescription(<?php echo $rx['prescription_id']; ?>)" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="prescription_id" value="<?php echo $rx['prescription_id']; ?>">
                                    <button type="submit" name="delete_prescription" class="btn-icon" onclick="return confirm('Delete this prescription?')" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="prescription-details">
                            <div class="detail-row">
                                <span class="detail-label">Dosage:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($rx['dosage']); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Frequency:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($rx['frequency']); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Duration:</span>
                                <span class="detail-value"><?php echo $rx['duration']; ?> days</span>
                            </div>
                            <?php if ($rx['instructions']): ?>
                            <div class="detail-row">
                                <span class="detail-label">Instructions:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($rx['instructions']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Lab Tests Tab -->
        <div id="lab_tests-tab" class="consult-tab">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header">
                    <h3><i class="fas fa-flask" style="color: #2CA6A4;"></i> Order Lab Test</h3>
                </div>
                
                <form method="POST">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1rem;">
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Test Category</label>
                            <select name="test_category_id" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                                <option value="">Select Category</option>
                                <?php 
                                $categories->data_seek(0);
                                while($cat = $categories->fetch_assoc()): 
                                ?>
                                <option value="<?php echo $cat['category_id']; ?>">
                                    <?php echo htmlspecialchars($cat['category_name']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Test Name</label>
                            <input type="text" name="test_name" required placeholder="e.g., Complete Blood Count, Lipid Profile"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Clinical Notes / Reason</label>
                        <textarea name="test_notes" rows="3" 
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"></textarea>
                    </div>
                    
                    <button type="submit" name="add_lab_test" class="btn-primary">
                        <i class="fas fa-plus"></i> Order Test
                    </button>
                </form>
            </div>
            
            <!-- Lab Tests List -->
            <?php if ($lab_tests && $lab_tests->num_rows > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Ordered Lab Tests</h3>
                </div>
                
                <div class="lab-tests-list">
                    <?php while($test = $lab_tests->fetch_assoc()): ?>
                    <div class="lab-test-item" id="test-<?php echo $test['test_id']; ?>">
                        <div class="lab-test-header">
                            <div>
                                <span class="test-name"><?php echo htmlspecialchars($test['test_name']); ?></span>
                                <span class="test-category">(<?php echo htmlspecialchars($test['category_name']); ?>)</span>
                            </div>
                            <div>
                                <span class="badge <?php 
                                    if($test['status'] == 'Completed') echo 'badge-success';
                                    elseif($test['status'] == 'In Progress') echo 'badge-info';
                                    elseif($test['status'] == 'Pending') echo 'badge-warning';
                                    else echo 'badge-secondary';
                                ?>"><?php echo $test['status']; ?></span>
                            </div>
                        </div>
                        
                        <?php if ($test['status'] == 'Pending'): ?>
                        <div class="test-result-form">
                            <form method="POST">
                                <input type="hidden" name="test_id" value="<?php echo $test['test_id']; ?>">
                                <input type="hidden" name="status" value="Completed">
                                
                                <div style="display: grid; grid-template-columns: 2fr 1fr auto; gap: 0.5rem; margin-top: 0.5rem;">
                                    <input type="text" name="result_value" placeholder="Result value" required
                                           style="padding: 0.5rem; background: #334155; border: 1px solid #374151; border-radius: 4px; color: #fff;">
                                    <input type="text" name="normal_range" placeholder="Normal range"
                                           style="padding: 0.5rem; background: #334155; border: 1px solid #374151; border-radius: 4px; color: #fff;">
                                    <button type="submit" name="update_lab_result" class="btn-primary btn-sm">
                                        <i class="fas fa-check"></i> Save
                                    </button>
                                </div>
                                <textarea name="test_notes" rows="2" placeholder="Additional notes" 
                                          style="width: 100%; margin-top: 0.5rem; padding: 0.5rem; background: #334155; border: 1px solid #374151; border-radius: 4px; color: #fff;"><?php echo htmlspecialchars($test['notes']); ?></textarea>
                            </form>
                        </div>
                        <?php else: ?>
                        <div class="test-result-display">
                            <div class="result-row">
                                <span class="result-label">Result:</span>
                                <span class="result-value"><?php echo htmlspecialchars($test['result_value']); ?></span>
                                <?php if ($test['normal_range']): ?>
                                <span class="normal-range">(Normal: <?php echo htmlspecialchars($test['normal_range']); ?>)</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($test['notes']): ?>
                            <div class="result-notes">
                                <i class="fas fa-comment"></i> <?php echo htmlspecialchars($test['notes']); ?>
                            </div>
                            <?php endif; ?>
                            <div class="result-meta">
                                <small>Completed: <?php echo date('M d, Y h:i A', strtotime($test['completed_date'])); ?></small>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div style="margin-top: 0.5rem; text-align: right;">
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="test_id" value="<?php echo $test['test_id']; ?>">
                                <button type="submit" name="delete_lab_test" class="btn-icon" onclick="return confirm('Delete this lab test?')" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Medical Notes Tab -->
        <div id="notes-tab" class="consult-tab">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header">
                    <h3><i class="fas fa-file-medical" style="color: #2CA6A4;"></i> Add Medical Note</h3>
                </div>
                
                <form method="POST">
                    <div style="margin-bottom: 1rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Clinical Notes</label>
                        <textarea name="note_content" rows="5" required
                                  placeholder="Document your clinical observations, treatment plan, follow-up recommendations, etc."
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"></textarea>
                    </div>
                    
                    <button type="submit" name="add_note" class="btn-primary">
                        <i class="fas fa-plus"></i> Add Note
                    </button>
                </form>
            </div>
            
            <!-- Medical Notes List -->
            <?php if ($medical_notes && $medical_notes->num_rows > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Medical History Notes</h3>
                </div>
                
                <div class="notes-timeline">
                    <?php while($note = $medical_notes->fetch_assoc()): ?>
                    <div class="note-item">
                        <div class="note-header">
                            <div class="note-author">
                                <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($note['doctor_name']); ?>
                            </div>
                            <div class="note-date">
                                <i class="fas fa-clock"></i> <?php echo date('M d, Y h:i A', strtotime($note['created_at'])); ?>
                            </div>
                        </div>
                        <div class="note-content">
                            <?php echo nl2br(htmlspecialchars($note['notes'])); ?>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- History Tab -->
        <div id="history-tab" class="consult-tab">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-history" style="color: #2CA6A4;"></i> Patient Visit History</h3>
                </div>
                
                <?php
                // Get all previous appointments for this patient with this doctor
                $history_appointments_query = "
                    SELECT 
                        a.appointment_id,
                        a.appointment_time,
                        a.status,
                        a.symptoms,
                        d.name as doctor_name,
                        dept.name as department_name,
                        q.queue_number,
                        q.status as queue_status,
                        (SELECT COUNT(*) FROM prescriptions WHERE appointment_id = a.appointment_id) as rx_count,
                        (SELECT COUNT(*) FROM lab_tests WHERE appointment_id = a.appointment_id) as test_count,
                        (SELECT diagnosis_title FROM diagnoses WHERE appointment_id = a.appointment_id) as diagnosis
                    FROM appointments a
                    JOIN doctors doc ON a.doctor_id = doc.doctor_id
                    JOIN users d ON doc.user_id = d.user_id
                    JOIN departments dept ON doc.department_id = dept.department_id
                    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
                    WHERE a.patient_id = ? AND a.doctor_id = ? AND a.appointment_id != ?
                    ORDER BY a.appointment_time DESC
                    LIMIT 10";
                
                $history_appointments_stmt = $conn->prepare($history_appointments_query);
                $history_appointments_stmt->bind_param("iii", $appointment['patient_id'], $doctor_id, $appointment_id);
                $history_appointments_stmt->execute();
                $history_appointments = $history_appointments_stmt->get_result();
                ?>
                
                <?php if ($history_appointments && $history_appointments->num_rows > 0): ?>
                <div class="history-list">
                    <?php while($prev = $history_appointments->fetch_assoc()): ?>
                    <div class="history-item">
                        <div class="history-date">
                            <div class="date"><?php echo date('M d, Y', strtotime($prev['appointment_time'])); ?></div>
                            <div class="time"><?php echo date('h:i A', strtotime($prev['appointment_time'])); ?></div>
                        </div>
                        <div class="history-details">
                            <div class="history-diagnosis">
                                <?php if ($prev['diagnosis']): ?>
                                    <strong><?php echo htmlspecialchars($prev['diagnosis']); ?></strong>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">No diagnosis recorded</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($prev['symptoms']): ?>
                            <div class="history-symptoms">
                                <i class="fas fa-notes-medical"></i> <?php echo htmlspecialchars(substr($prev['symptoms'], 0, 100)) . '...'; ?>
                            </div>
                            <?php endif; ?>
                            <div class="history-meta">
                                <span class="badge <?php echo 'badge-' . strtolower($prev['queue_status'] ?? $prev['status']); ?>">
                                    <?php echo $prev['queue_status'] ?? $prev['status']; ?>
                                </span>
                                <?php if ($prev['rx_count'] > 0): ?>
                                <span class="badge badge-info">Rx: <?php echo $prev['rx_count']; ?></span>
                                <?php endif; ?>
                                <?php if ($prev['test_count'] > 0): ?>
                                <span class="badge badge-primary">Tests: <?php echo $prev['test_count']; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="history-action">
                            <a href="consultation.php?appointment_id=<?php echo $prev['appointment_id']; ?>" class="btn-icon" title="View Details">
                                <i class="fas fa-eye"></i>
                            </a>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                <?php else: ?>
                <div style="text-align: center; padding: 3rem; color: #94a3b8;">
                    <i class="fas fa-history" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                    <p>No previous visit history with you</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Complete Appointment Button -->
        <div style="margin-top: 2rem; display: flex; gap: 1rem; justify-content: flex-end;">
            <a href="appointments.php" class="btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Appointments
            </a>
            <form method="POST">
                <button type="submit" name="complete_appointment" class="btn-primary" style="padding: 1rem 3rem;" 
                        onclick="return confirm('Complete this appointment and move to next patient?')">
                    <i class="fas fa-check-circle"></i> Complete Appointment
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Edit Prescription Modal -->
<div id="editPrescriptionModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3>Edit Prescription</h3>
            <button class="close-modal" onclick="closeEditModal()">&times;</button>
        </div>
        
        <form method="POST" id="editPrescriptionForm">
            <input type="hidden" name="prescription_id" id="edit_prescription_id">
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1rem;">
                <div>
                    <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Medicine</label>
                    <select name="medicine_id" id="edit_medicine_id" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        <option value="">Select Medicine</option>
                        <?php 
                        $medicines->data_seek(0);
                        while($med = $medicines->fetch_assoc()): 
                        ?>
                        <option value="<?php echo $med['medicine_id']; ?>">
                            <?php echo htmlspecialchars($med['name'] . ' - ' . $med['dosage_form']); ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div>
                    <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Dosage</label>
                    <input type="text" name="dosage" id="edit_dosage" required
                           style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                </div>
                
                <div>
                    <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Frequency</label>
                    <select name="frequency" id="edit_frequency" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        <option value="">Select Frequency</option>
                        <option value="Once daily">Once daily</option>
                        <option value="Twice daily">Twice daily</option>
                        <option value="Three times daily">Three times daily</option>
                        <option value="Four times daily">Four times daily</option>
                        <option value="Every 4 hours">Every 4 hours</option>
                        <option value="Every 6 hours">Every 6 hours</option>
                        <option value="Every 8 hours">Every 8 hours</option>
                        <option value="At bedtime">At bedtime</option>
                        <option value="As needed">As needed (PRN)</option>
                    </select>
                </div>
                
                <div>
                    <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Duration (days)</label>
                    <input type="number" name="duration" id="edit_duration" min="1" max="90" required
                           style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                </div>
            </div>
            
            <div style="margin-bottom: 1rem;">
                <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Instructions</label>
                <textarea name="instructions" id="edit_instructions" rows="3"
                          style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"></textarea>
            </div>
            
            <div style="display: flex; gap: 1rem;">
                <button type="submit" name="update_prescription" class="btn-primary" style="flex: 1;">
                    <i class="fas fa-save"></i> Update Prescription
                </button>
                <button type="button" class="btn-secondary" onclick="closeEditModal()" style="flex: 1;">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<style>
/* Consultation-specific styles */
.patient-header-card {
    display: flex;
    align-items: center;
    gap: 2rem;
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 20px;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
}

.patient-avatar-large {
    width: 100px;
    height: 100px;
    background: #2CA6A4;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.5rem;
    font-weight: 600;
    color: white;
    box-shadow: 0 0 20px rgba(44, 166, 164, 0.3);
}

.patient-info-summary {
    flex: 1;
}

.patient-info-summary h1 {
    color: #fff;
    font-size: 1.8rem;
    margin-bottom: 0.5rem;
}

.patient-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 1.5rem;
    color: #94a3b8;
    margin-bottom: 0.5rem;
}

.patient-meta i {
    color: #2CA6A4;
    width: 20px;
}

.appointment-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.patient-stats {
    display: flex;
    gap: 1.5rem;
    background: #2d3748;
    padding: 1rem 1.5rem;
    border-radius: 50px;
}

.patient-stats .stat-item {
    text-align: center;
    min-width: 60px;
}

.patient-stats .stat-value {
    color: #2CA6A4;
    font-size: 1.3rem;
    font-weight: 700;
}

.patient-stats .stat-label {
    color: #94a3b8;
    font-size: 0.75rem;
}

.symptoms-card {
    display: flex;
    gap: 1.5rem;
    background: #1a1f2e;
    border-left: 4px solid #f59e0b;
    border-radius: 12px;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
}

.symptoms-icon {
    width: 50px;
    height: 50px;
    background: rgba(245, 158, 11, 0.1);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #f59e0b;
    font-size: 1.5rem;
}

.symptoms-content h3 {
    color: #fff;
    margin-bottom: 0.5rem;
}

.symptoms-content p {
    color: #94a3b8;
    line-height: 1.6;
}

.consultation-tabs {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1.5rem;
    border-bottom: 1px solid #2d3748;
    padding-bottom: 0.5rem;
    overflow-x: auto;
}

.consult-tab {
    display: none;
}

.consult-tab.active {
    display: block;
    animation: fadeIn 0.3s ease;
}

.timer-display {
    background: #334155;
    padding: 0.5rem 1.5rem;
    border-radius: 30px;
    color: #fff;
    font-weight: 600;
}

.timer-display i {
    color: #2CA6A4;
    margin-right: 0.5rem;
}

.prescriptions-list {
    display: grid;
    gap: 1rem;
}

.prescription-item {
    background: #2d3748;
    border-radius: 12px;
    padding: 1rem;
}

.prescription-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.5rem;
}

.medicine-name {
    color: #2CA6A4;
    font-weight: 600;
    font-size: 1.1rem;
}

.medicine-form {
    color: #94a3b8;
    font-size: 0.9rem;
    margin-left: 0.5rem;
}

.prescription-actions {
    display: flex;
    gap: 0.3rem;
}

.prescription-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 0.5rem;
}

.detail-row {
    display: flex;
    gap: 0.5rem;
}

.detail-label {
    color: #94a3b8;
    font-size: 0.9rem;
}

.detail-value {
    color: #fff;
}

.lab-tests-list {
    display: grid;
    gap: 1rem;
}

.lab-test-item {
    background: #2d3748;
    border-radius: 12px;
    padding: 1rem;
}

.lab-test-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.5rem;
}

.test-name {
    color: #fff;
    font-weight: 600;
}

.test-category {
    color: #94a3b8;
    font-size: 0.9rem;
    margin-left: 0.5rem;
}

.test-result-form {
    margin-top: 0.5rem;
    padding-top: 0.5rem;
    border-top: 1px solid #374151;
}

.test-result-display {
    margin-top: 0.5rem;
    padding: 0.5rem;
    background: #1a1f2e;
    border-radius: 8px;
}

.result-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.result-label {
    color: #94a3b8;
}

.result-value {
    color: #2CA6A4;
    font-weight: 600;
    font-size: 1.1rem;
}

.normal-range {
    color: #94a3b8;
    font-size: 0.9rem;
}

.result-notes {
    color: #94a3b8;
    font-size: 0.9rem;
    margin-top: 0.3rem;
}

.result-notes i {
    color: #2CA6A4;
    margin-right: 0.3rem;
}

.result-meta {
    margin-top: 0.3rem;
    color: #6b7280;
    font-size: 0.8rem;
}

.notes-timeline {
    display: grid;
    gap: 1rem;
}

.note-item {
    background: #2d3748;
    border-radius: 12px;
    padding: 1rem;
    border-left: 3px solid #2CA6A4;
}

.note-header {
    display: flex;
    justify-content: space-between;
    margin-bottom: 0.5rem;
}

.note-author {
    color: #2CA6A4;
    font-weight: 500;
}

.note-date {
    color: #94a3b8;
    font-size: 0.9rem;
}

.note-content {
    color: #fff;
    line-height: 1.6;
}

.history-list {
    display: grid;
    gap: 1rem;
}

.history-item {
    display: flex;
    gap: 1rem;
    background: #2d3748;
    border-radius: 12px;
    padding: 1rem;
    align-items: center;
}

.history-date {
    min-width: 100px;
    text-align: center;
}

.history-date .date {
    color: #2CA6A4;
    font-weight: 600;
}

.history-date .time {
    color: #94a3b8;
    font-size: 0.85rem;
}

.history-details {
    flex: 1;
}

.history-diagnosis {
    color: #fff;
    margin-bottom: 0.3rem;
}

.history-symptoms {
    color: #94a3b8;
    font-size: 0.9rem;
    margin-bottom: 0.3rem;
}

.history-symptoms i {
    color: #2CA6A4;
    margin-right: 0.3rem;
}

.history-meta {
    display: flex;
    gap: 0.5rem;
}

.history-action {
    min-width: 40px;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.8);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal.active {
    display: flex;
}

.modal-content {
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 24px;
    padding: 2rem;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
}

.modal-header h3 {
    color: #fff;
}

.close-modal {
    background: none;
    border: none;
    color: #94a3b8;
    font-size: 1.8rem;
    cursor: pointer;
}

.close-modal:hover {
    color: #fff;
}

.fade-in {
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}

@media (max-width: 768px) {
    .patient-header-card {
        flex-direction: column;
        text-align: center;
    }
    
    .patient-meta {
        justify-content: center;
    }
    
    .appointment-meta {
        justify-content: center;
    }
    
    .patient-stats {
        width: 100%;
        justify-content: center;
    }
    
    .symptoms-card {
        flex-direction: column;
        text-align: center;
    }
    
    .symptoms-icon {
        margin: 0 auto;
    }
    
    .consultation-tabs {
        flex-wrap: wrap;
    }
    
    .tab-btn {
        flex: 1 1 auto;
    }
    
    .history-item {
        flex-direction: column;
        text-align: center;
    }
    
    .history-meta {
        justify-content: center;
    }
}
</style>

<script>
let consultationTimer;
let minutes = <?php echo $appointment['consultation_minutes'] ?? 0; ?>;

function startTimer() {
    consultationTimer = setInterval(updateTimer, 60000); // Update every minute
}

function updateTimer() {
    minutes++;
    document.getElementById('consultationTimer').innerText = minutes;
}

// Start timer if appointment is in progress
<?php if ($appointment['queue_status'] == 'In Progress'): ?>
startTimer();
<?php endif; ?>

function showConsultTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.consult-tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Remove active class from all buttons
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Add active class to clicked button
    event.target.classList.add('active');
}

// Edit Prescription
function editPrescription(id) {
    // In a real application, you would fetch the prescription data via AJAX
    // For now, we'll just show the modal
    document.getElementById('editPrescriptionModal').classList.add('active');
    
    // Set the prescription ID
    document.getElementById('edit_prescription_id').value = id;
    
    // For demo purposes, you'd populate the form with actual data
    // This would normally be done via an AJAX call
}

function closeEditModal() {
    document.getElementById('editPrescriptionModal').classList.remove('active');
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('editPrescriptionModal');
    if (event.target == modal) {
        closeEditModal();
    }
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl+S to save diagnosis
    if (e.ctrlKey && e.key === 's') {
        e.preventDefault();
        if (document.querySelector('#diagnosis-tab.active')) {
            document.querySelector('button[name="save_diagnosis"]')?.click();
        }
    }
    
    // Escape to close modal
    if (e.key === 'Escape') {
        closeEditModal();
    }
});

// Pause timer when leaving page
window.addEventListener('beforeunload', function() {
    clearInterval(consultationTimer);
});
</script>

</body>
</html>

<?php $conn->close(); ?>