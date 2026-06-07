<?php
// doctor/schedule.php
require_once 'header.php';
require_once 'sidebar.php';

// Get doctor ID
$doctor_id = $_SESSION['doctor_id'];

// =============================
// CREATE DOCTOR_LEAVES TABLE IF NOT EXISTS
// =============================
$conn->query("
    CREATE TABLE IF NOT EXISTS doctor_leaves (
        leave_id INT AUTO_INCREMENT PRIMARY KEY,
        doctor_id INT NOT NULL,
        leave_date DATE NOT NULL,
        is_full_day TINYINT DEFAULT 1,
        start_time TIME,
        end_time TIME,
        reason TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id) ON DELETE CASCADE,
        UNIQUE KEY unique_leave (doctor_id, leave_date)
    )
");

// =============================
// HANDLE SCHEDULE ACTIONS
// =============================
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // Update schedule settings
    if (isset($_POST['update_schedule'])) {
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $consultation_duration = intval($_POST['consultation_duration']);
        $max_daily_patients = intval($_POST['max_daily_patients']);
        $working_days = isset($_POST['working_days']) ? implode(',', $_POST['working_days']) : '';
        $lunch_break_start = !empty($_POST['lunch_break_start']) ? $_POST['lunch_break_start'] : null;
        $lunch_break_end = !empty($_POST['lunch_break_end']) ? $_POST['lunch_break_end'] : null;
        $break_duration = intval($_POST['break_duration']);
        
        // First check if doctor record exists and has these columns
        $check_columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'working_days'");
        if ($check_columns->num_rows == 0) {
            // Add missing columns if they don't exist
            $conn->query("ALTER TABLE doctors ADD COLUMN working_days VARCHAR(50) DEFAULT '1,2,3,4,5'");
            $conn->query("ALTER TABLE doctors ADD COLUMN lunch_break_start TIME NULL");
            $conn->query("ALTER TABLE doctors ADD COLUMN lunch_break_end TIME NULL");
            $conn->query("ALTER TABLE doctors ADD COLUMN break_duration INT DEFAULT 0");
        }
        
        $update_query = "UPDATE doctors SET 
                        start_time = ?,
                        end_time = ?,
                        consultation_duration = ?,
                        max_daily_patients = ?,
                        working_days = ?,
                        lunch_break_start = ?,
                        lunch_break_end = ?,
                        break_duration = ?
                        WHERE doctor_id = ?";
        
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("ssiisssii", 
            $start_time, $end_time, $consultation_duration, 
            $max_daily_patients, $working_days, $lunch_break_start,
            $lunch_break_end, $break_duration, $doctor_id
        );
        
        if ($update_stmt->execute()) {
            $message = "Schedule updated successfully";
        } else {
            $error = "Failed to update schedule: " . $conn->error;
        }
    }
    
    // Add time off / leave
    if (isset($_POST['add_leave'])) {
        $leave_date = $_POST['leave_date'];
        $leave_reason = $_POST['leave_reason'];
        $is_full_day = isset($_POST['is_full_day']) ? 1 : 0;
        $start_time = !$is_full_day ? $_POST['leave_start_time'] : null;
        $end_time = !$is_full_day ? $_POST['leave_end_time'] : null;
        
        // Check if leave already exists for this date
        $check_query = "SELECT * FROM doctor_leaves WHERE doctor_id = ? AND leave_date = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("is", $doctor_id, $leave_date);
        $check_stmt->execute();
        $existing = $check_stmt->get_result()->fetch_assoc();
        
        if ($existing) {
            $error = "Leave already exists for this date";
        } else {
            $insert_query = "INSERT INTO doctor_leaves (doctor_id, leave_date, is_full_day, start_time, end_time, reason) 
                           VALUES (?, ?, ?, ?, ?, ?)";
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param("isiss", $doctor_id, $leave_date, $is_full_day, $start_time, $end_time, $leave_reason);
            
            if ($insert_stmt->execute()) {
                $message = "Leave added successfully";
            } else {
                $error = "Failed to add leave: " . $conn->error;
            }
        }
    }
    
    // Delete leave
    if (isset($_POST['delete_leave'])) {
        $leave_id = intval($_POST['leave_id']);
        
        $delete_query = "DELETE FROM doctor_leaves WHERE leave_id = ? AND doctor_id = ?";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->bind_param("ii", $leave_id, $doctor_id);
        
        if ($delete_stmt->execute()) {
            $message = "Leave deleted successfully";
        } else {
            $error = "Failed to delete leave";
        }
    }
}

// =============================
// GET DOCTOR'S CURRENT SCHEDULE
// =============================
$schedule_query = "
    SELECT d.*, 
           dept.name as department_name,
           u.name as doctor_name
    FROM doctors d
    JOIN users u ON d.user_id = u.user_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE d.doctor_id = ?";
$schedule_stmt = $conn->prepare($schedule_query);
$schedule_stmt->bind_param("i", $doctor_id);
$schedule_stmt->execute();
$schedule = $schedule_stmt->get_result()->fetch_assoc();

// Parse working days
$working_days_array = [];
if (!empty($schedule['working_days'])) {
    $working_days_array = explode(',', $schedule['working_days']);
}

// =============================
// GET UPCOMING LEAVES
// =============================
$leaves_query = "
    SELECT * FROM doctor_leaves 
    WHERE doctor_id = ? AND leave_date >= CURDATE()
    ORDER BY leave_date ASC
    LIMIT 10";
$leaves_stmt = $conn->prepare($leaves_query);
$leaves_stmt->bind_param("i", $doctor_id);
$leaves_stmt->execute();
$leaves = $leaves_stmt->get_result();

// =============================
// GET TODAY'S APPOINTMENTS FOR TIMELINE
// =============================
$today = date('Y-m-d');
$appointments_query = "
    SELECT 
        a.appointment_id,
        a.appointment_time,
        u.name as patient_name,
        a.status
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN users u ON p.user_id = u.user_id
    WHERE a.doctor_id = ? AND DATE(a.appointment_time) = ?
    ORDER BY a.appointment_time ASC";
$appointments_stmt = $conn->prepare($appointments_query);
$appointments_stmt->bind_param("is", $doctor_id, $today);
$appointments_stmt->execute();
$today_appointments = $appointments_stmt->get_result();

// Calculate available slots
$total_slots = 0;
$booked_slots = 0;
if ($schedule && !empty($schedule['start_time']) && !empty($schedule['end_time'])) {
    $start = strtotime($schedule['start_time']);
    $end = strtotime($schedule['end_time']);
    $duration = $schedule['consultation_duration'] * 60; // in seconds
    $total_slots = floor(($end - $start) / $duration);
    $booked_slots = $today_appointments->num_rows;
}
?>

<div class="main-content">
    <!-- Top Header -->
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">My Schedule</span>
        </div>
        
        <div class="header-right">
            <!-- Date Display -->
            <div style="background: #334155; padding: 0.5rem 1.5rem; border-radius: 30px;">
                <i class="fas fa-calendar-alt" style="color: #2CA6A4;"></i>
                <span style="color: #fff; margin-left: 8px;"><?php echo date('l, F j, Y'); ?></span>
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

        <!-- Schedule Overview Cards -->
        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem; margin-bottom: 2rem;">
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Department</h3>
                    <div class="stat-icon">
                        <i class="fas fa-building"></i>
                    </div>
                </div>
                <div class="stat-number" style="font-size: 1.3rem;"><?php echo htmlspecialchars($schedule['department_name'] ?? 'N/A'); ?></div>
                <div class="stat-desc"><?php echo htmlspecialchars($schedule['specialization'] ?? 'General'); ?></div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Working Hours</h3>
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="stat-number" style="font-size: 1.3rem;">
                    <?php 
                    if ($schedule && $schedule['start_time']) {
                        echo date('h:i A', strtotime($schedule['start_time'])) . ' - ' . 
                             date('h:i A', strtotime($schedule['end_time']));
                    } else {
                        echo 'Not set';
                    }
                    ?>
                </div>
                <div class="stat-desc">Consultation: <?php echo $schedule['consultation_duration'] ?? 15; ?> min</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Today's Slots</h3>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $booked_slots; ?>/<?php echo $total_slots; ?></div>
                <div class="stat-desc"><?php echo $total_slots - $booked_slots; ?> slots available</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <h3>Max Patients/Day</h3>
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="stat-number"><?php echo $schedule['max_daily_patients'] ?? 30; ?></div>
                <div class="stat-desc"><?php echo $schedule['max_daily_patients'] ? 'Capacity limit' : 'No limit set'; ?></div>
            </div>
        </div>

        <!-- Two Column Layout -->
        <div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 1.5rem;">
            <!-- Left Column: Schedule Settings -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-sliders-h" style="color: #2CA6A4;"></i> Schedule Settings</h3>
                </div>
                
                <form method="POST">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; margin-bottom: 1.5rem;">
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Start Time</label>
                            <input type="time" name="start_time" 
                                   value="<?php echo $schedule['start_time'] ?? '08:00'; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">End Time</label>
                            <input type="time" name="end_time" 
                                   value="<?php echo $schedule['end_time'] ?? '17:00'; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Consultation Duration (minutes)</label>
                            <select name="consultation_duration" style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                                <option value="10" <?php echo ($schedule['consultation_duration'] ?? 15) == 10 ? 'selected' : ''; ?>>10 minutes</option>
                                <option value="15" <?php echo ($schedule['consultation_duration'] ?? 15) == 15 ? 'selected' : ''; ?>>15 minutes</option>
                                <option value="20" <?php echo ($schedule['consultation_duration'] ?? 15) == 20 ? 'selected' : ''; ?>>20 minutes</option>
                                <option value="30" <?php echo ($schedule['consultation_duration'] ?? 15) == 30 ? 'selected' : ''; ?>>30 minutes</option>
                                <option value="45" <?php echo ($schedule['consultation_duration'] ?? 15) == 45 ? 'selected' : ''; ?>>45 minutes</option>
                                <option value="60" <?php echo ($schedule['consultation_duration'] ?? 15) == 60 ? 'selected' : ''; ?>>60 minutes</option>
                            </select>
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Max Patients Per Day</label>
                            <input type="number" name="max_daily_patients" min="1" max="100"
                                   value="<?php echo $schedule['max_daily_patients'] ?? 30; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1.5rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Working Days</label>
                        <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                            <?php
                            $days = [
                                '1' => 'Monday',
                                '2' => 'Tuesday', 
                                '3' => 'Wednesday',
                                '4' => 'Thursday',
                                '5' => 'Friday',
                                '6' => 'Saturday',
                                '7' => 'Sunday'
                            ];
                            foreach ($days as $key => $day):
                                $checked = in_array($key, $working_days_array) ? 'checked' : '';
                            ?>
                            <label style="display: flex; align-items: center; gap: 0.3rem; color: #94a3b8;">
                                <input type="checkbox" name="working_days[]" value="<?php echo $key; ?>" <?php echo $checked; ?>>
                                <?php echo $day; ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.5rem; margin-bottom: 1.5rem;">
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Lunch Break Start</label>
                            <input type="time" name="lunch_break_start" 
                                   value="<?php echo $schedule['lunch_break_start'] ?? ''; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Lunch Break End</label>
                            <input type="time" name="lunch_break_end" 
                                   value="<?php echo $schedule['lunch_break_end'] ?? ''; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Break Duration (min)</label>
                            <input type="number" name="break_duration" min="0" max="120" step="5"
                                   value="<?php echo $schedule['break_duration'] ?? 0; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                    </div>
                    
                    <button type="submit" name="update_schedule" class="btn-primary" style="width: 100%;">
                        <i class="fas fa-save"></i> Update Schedule
                    </button>
                </form>
            </div>

            <!-- Right Column: Today's Timeline -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-clock" style="color: #2CA6A4;"></i> Today's Timeline</h3>
                    <span class="badge" style="background: #2CA6A4; color: white;"><?php echo date('M d, Y'); ?></span>
                </div>
                
                <div style="max-height: 400px; overflow-y: auto;">
                    <?php if ($today_appointments && $today_appointments->num_rows > 0): ?>
                        <?php 
                        $current_time = time();
                        while($app = $today_appointments->fetch_assoc()): 
                            $app_time = strtotime($app['appointment_time']);
                            $status = $app_time < $current_time ? 'Past' : 'Upcoming';
                            $status_class = $status == 'Past' ? 'badge-secondary' : 'badge-success';
                        ?>
                        <div style="display: flex; align-items: center; gap: 1rem; padding: 1rem; border-bottom: 1px solid #2d3748;">
                            <div style="min-width: 80px;">
                                <div style="color: #2CA6A4; font-weight: 600;"><?php echo date('h:i A', $app_time); ?></div>
                            </div>
                            <div style="flex: 1;">
                                <div style="color: #fff; font-weight: 500;"><?php echo htmlspecialchars($app['patient_name']); ?></div>
                                <div style="color: #94a3b8; font-size: 0.85rem;">Appointment #<?php echo $app['appointment_id']; ?></div>
                            </div>
                            <div>
                                <span class="badge <?php echo $status_class; ?>"><?php echo $status; ?></span>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 3rem; color: #94a3b8;">
                            <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                            <p>No appointments scheduled for today</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Time Off / Leave Management -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3><i class="fas fa-umbrella-beach" style="color: #2CA6A4;"></i> Time Off / Leave Management</h3>
                <button class="btn-primary" onclick="showLeaveModal()">
                    <i class="fas fa-plus"></i> Request Leave
                </button>
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Time</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($leaves && $leaves->num_rows > 0): ?>
                            <?php while($leave = $leaves->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div style="color: #fff;"><?php echo date('M d, Y', strtotime($leave['leave_date'])); ?></div>
                                    <small style="color: #94a3b8;"><?php echo date('l', strtotime($leave['leave_date'])); ?></small>
                                </td>
                                <td>
                                    <?php if ($leave['is_full_day']): ?>
                                        <span class="badge badge-primary">Full Day</span>
                                    <?php else: ?>
                                        <span class="badge badge-info">Partial Day</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$leave['is_full_day'] && $leave['start_time']): ?>
                                        <?php echo date('h:i A', strtotime($leave['start_time'])); ?> - 
                                        <?php echo date('h:i A', strtotime($leave['end_time'])); ?>
                                    <?php else: ?>
                                        <span style="color: #94a3b8;">All day</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($leave['reason']); ?></td>
                                <td>
                                    <span class="badge badge-warning">Upcoming</span>
                                </td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="leave_id" value="<?php echo $leave['leave_id']; ?>">
                                        <button type="submit" name="delete_leave" class="btn-icon" onclick="return confirm('Delete this leave request?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 2rem; color: #94a3b8;">
                                    No upcoming leaves scheduled
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Weekly Schedule Preview -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3><i class="fas fa-calendar-week" style="color: #2CA6A4;"></i> Weekly Schedule Preview</h3>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 0.5rem;">
                <?php 
                $week_days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                $current_day = date('N'); // 1 (Monday) to 7 (Sunday)
                
                for ($i = 0; $i < 7; $i++):
                    $day_number = $i + 1;
                    $is_working = in_array((string)$day_number, $working_days_array);
                    $is_today = ($day_number == $current_day);
                    $day_class = $is_today ? 'today' : '';
                    $working_class = $is_working ? 'working' : 'non-working';
                ?>
                <div class="day-card <?php echo $day_class . ' ' . $working_class; ?>">
                    <div class="day-name"><?php echo $week_days[$i]; ?></div>
                    <div class="working-indicator">
                        <?php if ($is_working): ?>
                            <i class="fas fa-check-circle" style="color: #10b981;"></i>
                            <span>Working</span>
                        <?php else: ?>
                            <i class="fas fa-times-circle" style="color: #ef4444;"></i>
                            <span>Off</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>
</div>

<!-- Leave Request Modal -->
<div id="leaveModal" class="modal">
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h3>Request Time Off</h3>
            <button class="close-modal" onclick="closeLeaveModal()">&times;</button>
        </div>
        
        <form method="POST">
            <div style="margin-bottom: 1rem;">
                <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Leave Date</label>
                <input type="date" name="leave_date" min="<?php echo date('Y-m-d'); ?>" required
                       style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
            </div>
            
            <div style="margin-bottom: 1rem;">
                <label style="display: flex; align-items: center; gap: 0.5rem; color: #94a3b8;">
                    <input type="checkbox" name="is_full_day" checked onchange="toggleLeaveTime()">
                    Full Day Leave
                </label>
            </div>
            
            <div id="leaveTimeFields" style="display: none; margin-bottom: 1rem;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Start Time</label>
                        <input type="time" name="leave_start_time" id="leave_start_time"
                               style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                    </div>
                    <div>
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">End Time</label>
                        <input type="time" name="leave_end_time" id="leave_end_time"
                               style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                    </div>
                </div>
            </div>
            
            <div style="margin-bottom: 1.5rem;">
                <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Reason</label>
                <textarea name="leave_reason" rows="3" required
                          style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"></textarea>
            </div>
            
            <div style="display: flex; gap: 1rem;">
                <button type="submit" name="add_leave" class="btn-primary" style="flex: 1;">
                    <i class="fas fa-calendar-plus"></i> Request Leave
                </button>
                <button type="button" class="btn-secondary" onclick="closeLeaveModal()" style="flex: 1;">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<style>
/* Additional styles */
.day-card {
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 12px;
    padding: 1rem;
    text-align: center;
    transition: all 0.2s;
}

.day-card.today {
    border-color: #2CA6A4;
    background: rgba(44, 166, 164, 0.1);
}

.day-card.working {
    border-left: 3px solid #10b981;
}

.day-card.non-working {
    border-left: 3px solid #ef4444;
}

.day-name {
    color: #fff;
    font-weight: 600;
    margin-bottom: 0.5rem;
}

.working-indicator {
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
}

.alert {
    padding: 1rem;
    border-radius: 12px;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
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

.fade-in {
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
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
    max-width: 500px;
    width: 90%;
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

@media (max-width: 768px) {
    .day-card {
        padding: 0.5rem;
    }
    
    .working-indicator span {
        display: none;
    }
}
</style>

<script>
function showLeaveModal() {
    document.getElementById('leaveModal').classList.add('active');
}

function closeLeaveModal() {
    document.getElementById('leaveModal').classList.remove('active');
}

function toggleLeaveTime() {
    const isFullDay = document.querySelector('input[name="is_full_day"]').checked;
    const timeFields = document.getElementById('leaveTimeFields');
    
    if (isFullDay) {
        timeFields.style.display = 'none';
        document.getElementById('leave_start_time').required = false;
        document.getElementById('leave_end_time').required = false;
    } else {
        timeFields.style.display = 'block';
        document.getElementById('leave_start_time').required = true;
        document.getElementById('leave_end_time').required = true;
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('leaveModal');
    if (event.target == modal) {
        closeLeaveModal();
    }
}
</script>

</body>
</html>

<?php $conn->close(); ?>