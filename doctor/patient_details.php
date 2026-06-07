<?php
// doctor/patient_details.php
require_once 'header.php';

// Get patient ID from URL
$patient_id = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
$doctor_id = $_SESSION['doctor_id'];

if (!$patient_id) {
    echo "<script>alert('No patient selected.'); window.location.href = 'patients.php';</script>";
    exit();
}

// =============================
// HANDLE FORM SUBMISSIONS
// =============================
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // Add Prescription
    if (isset($_POST['add_prescription'])) {
        $appointment_id = $_POST['appointment_id'];
        $medicine_id = $_POST['medicine_id'];
        $dosage = $_POST['dosage'];
        $frequency = $_POST['frequency'];
        $duration = $_POST['duration'];
        $instructions = $_POST['instructions'];
        
        $query = "INSERT INTO prescriptions (appointment_id, medicine_id, dosage, frequency, duration, instructions) 
                  VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iissis", $appointment_id, $medicine_id, $dosage, $frequency, $duration, $instructions);
        
        if ($stmt->execute()) {
            $message = "Prescription added successfully";
            // Refresh the page to show new prescription
            echo "<script>window.location.href = 'patient_details.php?patient_id=$patient_id#prescriptions';</script>";
            exit();
        } else {
            $error = "Failed to add prescription";
        }
    }
    
    // Add Lab Test
    elseif (isset($_POST['add_lab_test'])) {
        $appointment_id = $_POST['appointment_id'];
        $test_category_id = $_POST['test_category_id'];
        $test_name = $_POST['test_name'];
        $notes = $_POST['notes'];
        
        $query = "INSERT INTO lab_tests (appointment_id, test_category_id, test_name, notes, status) 
                  VALUES (?, ?, ?, ?, 'Pending')";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iiss", $appointment_id, $test_category_id, $test_name, $notes);
        
        if ($stmt->execute()) {
            $message = "Lab test ordered successfully";
            echo "<script>window.location.href = 'patient_details.php?patient_id=$patient_id#lab_tests';</script>";
            exit();
        } else {
            $error = "Failed to order lab test";
        }
    }
    
    // Add Medical Note
    elseif (isset($_POST['add_note'])) {
        $appointment_id = $_POST['appointment_id'];
        $notes = $_POST['notes'];
        
        $query = "INSERT INTO medical_notes (appointment_id, doctor_id, notes) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iis", $appointment_id, $doctor_id, $notes);
        
        if ($stmt->execute()) {
            $message = "Medical note added successfully";
            echo "<script>window.location.href = 'patient_details.php?patient_id=$patient_id#notes';</script>";
            exit();
        } else {
            $error = "Failed to add medical note";
        }
    }
    
    // Update Diagnosis
    elseif (isset($_POST['update_diagnosis'])) {
        $appointment_id = $_POST['appointment_id'];
        $diagnosis_title = $_POST['diagnosis_title'];
        $description = $_POST['description'];
        
        $check = $conn->prepare("SELECT diagnosis_id FROM diagnoses WHERE appointment_id = ?");
        $check->bind_param("i", $appointment_id);
        $check->execute();
        $exists = $check->get_result()->fetch_assoc();
        
        if ($exists) {
            $query = "UPDATE diagnoses SET diagnosis_title = ?, description = ? WHERE appointment_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ssi", $diagnosis_title, $description, $appointment_id);
        } else {
            $query = "INSERT INTO diagnoses (appointment_id, diagnosis_title, description) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("iss", $appointment_id, $diagnosis_title, $description);
        }
        
        if ($stmt->execute()) {
            $message = "Diagnosis saved successfully";
        } else {
            $error = "Failed to save diagnosis";
        }
    }
    
    // Complete Appointment
    elseif (isset($_POST['complete_appointment'])) {
        $appointment_id = $_POST['appointment_id'];
        
        $conn->begin_transaction();
        try {
            $queue_query = "UPDATE queues SET status = 'Completed' WHERE appointment_id = ?";
            $queue_stmt = $conn->prepare($queue_query);
            $queue_stmt->bind_param("i", $appointment_id);
            $queue_stmt->execute();
            
            $app_query = "UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?";
            $app_stmt = $conn->prepare($app_query);
            $app_stmt->bind_param("i", $appointment_id);
            $app_stmt->execute();
            
            $conn->commit();
            $message = "Appointment completed successfully";
            echo "<script>window.location.href = 'patient_details.php?patient_id=$patient_id';</script>";
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to complete appointment";
        }
    }
}

// =============================
// GET PATIENT INFORMATION
// =============================
$patient_query = "
    SELECT 
        p.*,
        u.name,
        u.phone,
        u.email,
        u.created_at as user_since
    FROM patients p
    JOIN users u ON p.user_id = u.user_id
    WHERE p.patient_id = ?";
$patient_stmt = $conn->prepare($patient_query);
$patient_stmt->bind_param("i", $patient_id);
$patient_stmt->execute();
$patient = $patient_stmt->get_result()->fetch_assoc();

if (!$patient) {
    echo "<script>alert('Patient not found.'); window.location.href = 'patients.php';</script>";
    exit();
}

// =============================
// GET PATIENT'S APPOINTMENTS
// =============================
$appointments_query = "
    SELECT 
        a.*,
        d.name as department_name,
        q.queue_number,
        q.status as queue_status,
        u.name as doctor_name,
        (SELECT COUNT(*) FROM prescriptions WHERE appointment_id = a.appointment_id) as prescription_count,
        (SELECT COUNT(*) FROM lab_tests WHERE appointment_id = a.appointment_id) as lab_test_count,
        (SELECT COUNT(*) FROM medical_notes WHERE appointment_id = a.appointment_id) as note_count
    FROM appointments a
    JOIN doctors doc ON a.doctor_id = doc.doctor_id
    JOIN users u ON doc.user_id = u.user_id
    JOIN departments d ON a.department_id = d.department_id
    LEFT JOIN queues q ON a.appointment_id = q.appointment_id
    WHERE a.patient_id = ? AND a.doctor_id = ?
    ORDER BY a.appointment_time DESC";
$appointments_stmt = $conn->prepare($appointments_query);
$appointments_stmt->bind_param("ii", $patient_id, $doctor_id);
$appointments_stmt->execute();
$appointments = $appointments_stmt->get_result();

// Get current/latest appointment
$current_appointment = $appointments->fetch_assoc();
$appointments->data_seek(0);

// =============================
// GET DATA FOR CURRENT APPOINTMENT
// =============================
$prescriptions = null;
$lab_tests = null;
$medical_notes = null;
$diagnosis = null;

if ($current_appointment) {
    $prescriptions_query = "
        SELECT p.*, m.name as medicine_name, m.dosage_form
        FROM prescriptions p
        JOIN medicines m ON p.medicine_id = m.medicine_id
        WHERE p.appointment_id = ?
        ORDER BY p.created_at DESC";
    $prescriptions_stmt = $conn->prepare($prescriptions_query);
    $prescriptions_stmt->bind_param("i", $current_appointment['appointment_id']);
    $prescriptions_stmt->execute();
    $prescriptions = $prescriptions_stmt->get_result();
    
    $lab_tests_query = "
        SELECT lt.*, ltc.category_name
        FROM lab_tests lt
        JOIN lab_test_categories ltc ON lt.test_category_id = ltc.category_id
        WHERE lt.appointment_id = ?
        ORDER BY lt.requested_date DESC";
    $lab_tests_stmt = $conn->prepare($lab_tests_query);
    $lab_tests_stmt->bind_param("i", $current_appointment['appointment_id']);
    $lab_tests_stmt->execute();
    $lab_tests = $lab_tests_stmt->get_result();
    
    $notes_query = "
        SELECT mn.*, u.name as doctor_name
        FROM medical_notes mn
        JOIN doctors d ON mn.doctor_id = d.doctor_id
        JOIN users u ON d.user_id = u.user_id
        WHERE mn.appointment_id = ?
        ORDER BY mn.created_at DESC";
    $notes_stmt = $conn->prepare($notes_query);
    $notes_stmt->bind_param("i", $current_appointment['appointment_id']);
    $notes_stmt->execute();
    $medical_notes = $notes_stmt->get_result();
    
    $diagnosis_query = "SELECT * FROM diagnoses WHERE appointment_id = ?";
    $diagnosis_stmt = $conn->prepare($diagnosis_query);
    $diagnosis_stmt->bind_param("i", $current_appointment['appointment_id']);
    $diagnosis_stmt->execute();
    $diagnosis = $diagnosis_stmt->get_result()->fetch_assoc();
}

// =============================
// GET DROPDOWN DATA
// =============================
$medicines = $conn->query("SELECT * FROM medicines ORDER BY name");
$categories = $conn->query("SELECT * FROM lab_test_categories ORDER BY category_name");
?>

<?php require_once 'sidebar.php'; ?>

<div class="main-content">
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">Patient Details</span>
        </div>
        
        <div class="header-right">
            <div style="display: flex; gap: 0.5rem;">
                <button class="btn btn-outline" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
                <a href="patients.php" class="btn btn-outline">
                    <i class="fas fa-arrow-left"></i> Back to Patients
                </a>
            </div>
            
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
        <div class="card" style="margin-bottom: 2rem; background: linear-gradient(145deg, var(--card-bg), #1a2635);">
            <div style="display: flex; align-items: center; gap: 2rem; flex-wrap: wrap;">
                <div style="width: 80px; height: 80px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: white; font-weight: 600;">
                    <?php echo strtoupper(substr($patient['name'], 0, 1)); ?>
                </div>
                
                <div style="flex: 1;">
                    <h1 style="color: var(--text-primary); font-size: 1.8rem; margin-bottom: 0.5rem;">
                        <?php echo htmlspecialchars($patient['name']); ?>
                    </h1>
                    <div style="display: flex; gap: 1.5rem; flex-wrap: wrap; color: var(--text-secondary); font-size: 0.9rem;">
                        <span><i class="fas fa-id-card"></i> Patient ID: P-<?php echo str_pad($patient['patient_id'], 4, '0', STR_PAD_LEFT); ?></span>
                        <span><i class="fas fa-calendar-alt"></i> Age: <?php echo $patient['age']; ?> years</span>
                        <span><i class="fas fa-venus-mars"></i> Gender: <?php echo $patient['gender']; ?></span>
                        <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($patient['phone']); ?></span>
                        <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($patient['email']); ?></span>
                    </div>
                    <?php if ($patient['address']): ?>
                    <div style="margin-top: 0.8rem; color: var(--text-secondary); font-size: 0.9rem;">
                        <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($patient['address']); ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div style="text-align: right;">
                    <div style="color: var(--text-secondary); font-size: 0.8rem;">Member since</div>
                    <div style="color: var(--text-primary); font-size: 1rem;"><?php echo date('M d, Y', strtotime($patient['user_since'])); ?></div>
                </div>
            </div>
        </div>

        <?php if ($appointments->num_rows == 0): ?>
            <div class="card" style="text-align: center; padding: 3rem;">
                <i class="fas fa-calendar-times" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem;"></i>
                <h3 style="color: var(--text-primary); margin-bottom: 0.5rem;">No Appointments Found</h3>
                <p style="color: var(--text-secondary); margin-bottom: 1.5rem;">This patient hasn't had any appointments with you yet.</p>
                <a href="appointments.php" class="btn btn-primary">
                    <i class="fas fa-calendar-plus"></i> Go to Appointments
                </a>
            </div>
        <?php else: ?>
        
        <!-- Current Appointment Section -->
        <?php if ($current_appointment): ?>
        <div class="card" style="margin-bottom: 2rem; border-left: 4px solid var(--primary);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h3 style="color: var(--text-primary); font-size: 1.1rem;">
                    <i class="fas fa-stethoscope" style="color: var(--primary);"></i>
                    Most Recent Appointment
                </h3>
                <span class="badge <?php echo 'badge-' . strtolower($current_appointment['queue_status'] ?? $current_appointment['status']); ?>">
                    <?php echo $current_appointment['queue_status'] ?? $current_appointment['status']; ?>
                </span>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
                <div>
                    <div style="color: var(--text-secondary); font-size: 0.8rem;">Doctor</div>
                    <div style="color: var(--text-primary);">Dr. <?php echo htmlspecialchars($current_appointment['doctor_name']); ?></div>
                </div>
                <div>
                    <div style="color: var(--text-secondary); font-size: 0.8rem;">Department</div>
                    <div style="color: var(--text-primary);"><?php echo htmlspecialchars($current_appointment['department_name']); ?></div>
                </div>
                <div>
                    <div style="color: var(--text-secondary); font-size: 0.8rem;">Date & Time</div>
                    <div style="color: var(--text-primary);"><?php echo date('M d, Y h:i A', strtotime($current_appointment['appointment_time'])); ?></div>
                </div>
                <?php if ($current_appointment['queue_number']): ?>
                <div>
                    <div style="color: var(--text-secondary); font-size: 0.8rem;">Queue Number</div>
                    <div style="color: var(--primary); font-size: 1.3rem; font-weight: 700;">
                        #<?php echo str_pad($current_appointment['queue_number'], 3, '0', STR_PAD_LEFT); ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($current_appointment['symptoms']): ?>
            <div style="background: #334155; padding: 0.8rem; border-radius: 10px;">
                <p style="color: var(--text-secondary); font-size: 0.8rem; margin-bottom: 0.3rem;">Symptoms:</p>
                <p style="color: var(--text-primary);"><?php echo htmlspecialchars($current_appointment['symptoms']); ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Tabs Navigation -->
        <div style="display: flex; gap: 0.3rem; margin-bottom: 1.5rem; border-bottom: 1px solid var(--card-border); flex-wrap: wrap;">
            <button class="tab-btn active" onclick="showTab('diagnosis')">
                <i class="fas fa-notes-medical"></i> Diagnosis
            </button>
            <button class="tab-btn" onclick="showTab('prescriptions')">
                <i class="fas fa-prescription"></i> Prescriptions
            </button>
            <button class="tab-btn" onclick="showTab('lab_tests')">
                <i class="fas fa-flask"></i> Lab Tests
            </button>
            <button class="tab-btn" onclick="showTab('notes')">
                <i class="fas fa-file-medical"></i> Medical Notes
            </button>
            <button class="tab-btn" onclick="showTab('history')">
                <i class="fas fa-history"></i> Visit History
            </button>
        </div>

        <!-- Diagnosis Tab -->
        <div id="diagnosis-tab" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-stethoscope"></i> Diagnosis</h3>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="appointment_id" value="<?php echo $current_appointment['appointment_id']; ?>">
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Diagnosis Title</label>
                        <input type="text" name="diagnosis_title" value="<?php echo htmlspecialchars($diagnosis['diagnosis_title'] ?? ''); ?>" 
                               style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Description</label>
                        <textarea name="description" rows="4" 
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);"><?php echo htmlspecialchars($diagnosis['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <button type="submit" name="update_diagnosis" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Diagnosis
                    </button>
                </form>
            </div>
        </div>

        <!-- Prescriptions Tab -->
        <div id="prescriptions-tab" class="tab-content">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header">
                    <h3><i class="fas fa-prescription"></i> Add Prescription</h3>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="appointment_id" value="<?php echo $current_appointment['appointment_id']; ?>">
                    
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1rem;">
                        <div>
                            <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Medicine</label>
                            <select name="medicine_id" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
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
                            <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Dosage</label>
                            <input type="text" name="dosage" placeholder="e.g., 500mg" required 
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                        </div>
                        
                        <div>
                            <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Frequency</label>
                            <select name="frequency" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                                <option value="">Select Frequency</option>
                                <option value="Once daily">Once daily</option>
                                <option value="Twice daily">Twice daily</option>
                                <option value="Three times daily">Three times daily</option>
                                <option value="Four times daily">Four times daily</option>
                                <option value="Every 4 hours">Every 4 hours</option>
                                <option value="Every 6 hours">Every 6 hours</option>
                                <option value="Every 8 hours">Every 8 hours</option>
                                <option value="At bedtime">At bedtime</option>
                                <option value="As needed">As needed</option>
                            </select>
                        </div>
                        
                        <div>
                            <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Duration (days)</label>
                            <input type="number" name="duration" required min="1" max="90" value="7"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Instructions</label>
                        <textarea name="instructions" rows="2" 
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);"></textarea>
                    </div>
                    
                    <button type="submit" name="add_prescription" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Prescription
                    </button>
                </form>
            </div>
            
            <?php if ($prescriptions && $prescriptions->num_rows > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Current Prescriptions</h3>
                </div>
                
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Instructions</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php while($rx = $prescriptions->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($rx['medicine_name']); ?></td>
                                <td><?php echo htmlspecialchars($rx['dosage']); ?></td>
                                <td><?php echo htmlspecialchars($rx['frequency']); ?></td>
                                <td><?php echo $rx['duration']; ?> days</td>
                                <td><?php echo htmlspecialchars($rx['instructions']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($rx['created_at'])); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Lab Tests Tab -->
        <div id="lab_tests-tab" class="tab-content">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header">
                    <h3><i class="fas fa-flask"></i> Order Lab Test</h3>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="appointment_id" value="<?php echo $current_appointment['appointment_id']; ?>">
                    
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1rem;">
                        <div>
                            <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Test Category</label>
                            <select name="test_category_id" required style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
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
                            <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Test Name</label>
                            <input type="text" name="test_name" required placeholder="e.g., Complete Blood Count"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Clinical Notes</label>
                        <textarea name="notes" rows="2" 
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);"></textarea>
                    </div>
                    
                    <button type="submit" name="add_lab_test" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Order Test
                    </button>
                </form>
            </div>
            
            <?php if ($lab_tests && $lab_tests->num_rows > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Ordered Tests</h3>
                </div>
                
                <div class="table-responsive">
                    <table>
                        <thead><tr><th>Test Name</th><th>Category</th><th>Status</th><th>Requested</th><th>Result</th></tr></thead>
                        <tbody>
                            <?php while($test = $lab_tests->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($test['test_name']); ?></td>
                                <td><?php echo htmlspecialchars($test['category_name']); ?></td>
                                <td><span class="badge badge-<?php echo strtolower($test['status']); ?>"><?php echo $test['status']; ?></span></td>
                                <td><?php echo date('M d, Y', strtotime($test['requested_date'])); ?></td>
                                <td><?php echo $test['result_value'] ? htmlspecialchars($test['result_value']) : '<span style="color: var(--text-muted);">Pending</span>'; ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Medical Notes Tab -->
        <div id="notes-tab" class="tab-content">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header">
                    <h3><i class="fas fa-file-medical"></i> Add Medical Note</h3>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="appointment_id" value="<?php echo $current_appointment['appointment_id']; ?>">
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="color: var(--text-secondary); display: block; margin-bottom: 0.5rem;">Clinical Notes</label>
                        <textarea name="notes" rows="4" required 
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);"></textarea>
                    </div>
                    
                    <button type="submit" name="add_note" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Note
                    </button>
                </form>
            </div>
            
            <?php if ($medical_notes && $medical_notes->num_rows > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Medical History Notes</h3>
                </div>
                
                <?php while($note = $medical_notes->fetch_assoc()): ?>
                <div style="padding: 1rem; border-bottom: 1px solid var(--card-border);">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span style="color: var(--primary); font-weight: 500;">Dr. <?php echo htmlspecialchars($note['doctor_name']); ?></span>
                        <span style="color: var(--text-secondary); font-size: 0.8rem;"><?php echo date('M d, Y h:i A', strtotime($note['created_at'])); ?></span>
                    </div>
                    <p style="color: var(--text-primary); line-height: 1.5;"><?php echo nl2br(htmlspecialchars($note['notes'])); ?></p>
                </div>
                <?php endwhile; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Visit History Tab -->
        <div id="history-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-history"></i> Visit History</h3>
                </div>
                
                <div class="table-responsive">
                    <table>
                        <thead><tr><th>Date</th><th>Doctor</th><th>Department</th><th>Status</th><th>Prescriptions</th><th>Lab Tests</th></tr></thead>
                        <tbody>
                            <?php 
                            $appointments->data_seek(0);
                            while($visit = $appointments->fetch_assoc()): 
                            ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($visit['appointment_time'])); ?><br><small><?php echo date('h:i A', strtotime($visit['appointment_time'])); ?></small></td>
                                <td>Dr. <?php echo htmlspecialchars($visit['doctor_name']); ?></td>
                                <td><?php echo htmlspecialchars($visit['department_name']); ?></td>
                                <td><span class="badge badge-<?php echo strtolower($visit['queue_status'] ?? $visit['status']); ?>"><?php echo $visit['queue_status'] ?? $visit['status']; ?></span></td>
                                <td><span class="badge" style="background: var(--primary);"><?php echo $visit['prescription_count']; ?> Rx</span></td>
                                <td><span class="badge" style="background: var(--info);"><?php echo $visit['lab_test_count']; ?> tests</span></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Complete Appointment Button -->
        <?php if ($current_appointment && ($current_appointment['queue_status'] == 'In Progress' || $current_appointment['status'] == 'Confirmed')): ?>
        <div style="margin-top: 2rem; text-align: right;">
            <form method="POST">
                <input type="hidden" name="appointment_id" value="<?php echo $current_appointment['appointment_id']; ?>">
                <button type="submit" name="complete_appointment" class="btn btn-primary" style="padding: 0.8rem 2rem;" onclick="return confirm('Complete this appointment?')">
                    <i class="fas fa-check-circle"></i> Complete Appointment
                </button>
            </form>
        </div>
        <?php endif; ?>
        
        <?php endif; ?>
    </div>
</div>

<style>
.badge-waiting, .badge-pending { background: rgba(245, 158, 11, 0.2); color: #f59e0b; }
.badge-in-progress, .badge-confirmed { background: rgba(59, 130, 246, 0.2); color: #3b82f6; }
.badge-completed { background: rgba(16, 185, 129, 0.2); color: #10b981; }
.badge-cancelled, .badge-skipped { background: rgba(239, 68, 68, 0.2); color: #ef4444; }

.tab-btn {
    padding: 0.8rem 1.5rem;
    background: none;
    border: none;
    color: var(--text-secondary);
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
    border-bottom: 3px solid transparent;
}

.tab-btn:hover { color: var(--primary); }
.tab-btn.active { color: var(--primary); border-bottom-color: var(--primary); }
.tab-content { display: none; }
.tab-content.active { display: block; animation: fadeIn 0.3s ease; }

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.alert {
    padding: 1rem;
    border-radius: 12px;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}
.alert-success { background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.2); color: #10b981; }
.alert-error { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); color: #ef4444; }

@media print {
    .sidebar, .top-header, .tab-btn, .btn { display: none !important; }
    .main-content { margin: 0; padding: 0; }
}
</style>

<script>
function showTab(tabName) {
    document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    
    const targetTab = document.getElementById(tabName + '-tab');
    if (targetTab) targetTab.classList.add('active');
    
    const buttons = document.querySelectorAll('.tab-btn');
    for (let btn of buttons) {
        if (btn.textContent.toLowerCase().includes(tabName.toLowerCase())) {
            btn.classList.add('active');
            break;
        }
    }
    window.location.hash = tabName;
}

window.addEventListener('load', function() {
    const hash = window.location.hash.substring(1);
    const validTabs = ['diagnosis', 'prescriptions', 'lab_tests', 'notes', 'history'];
    if (hash && validTabs.includes(hash)) showTab(hash);
});

function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    if (sidebar && mainContent) {
        if (sidebar.style.left === '-280px') {
            sidebar.style.left = '0';
            mainContent.style.marginLeft = '280px';
        } else {
            sidebar.style.left = '-280px';
            mainContent.style.marginLeft = '0';
        }
    }
}
</script>

</body>
</html>

<?php $conn->close(); ?>