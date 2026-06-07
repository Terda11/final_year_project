<?php
// doctor/profile.php
require_once 'header.php';
require_once 'sidebar.php';

// Get doctor ID
$doctor_id = $_SESSION['doctor_id'];
$user_id = $_SESSION['user_id'];

// =============================
// HANDLE PROFILE UPDATES
// =============================
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // Update personal information
    if (isset($_POST['update_personal'])) {
        $name = $_POST['name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Verify current password if trying to change password
            if (!empty($new_password)) {
                // Simple direct password comparison (no hashing as requested)
                $check_query = "SELECT password FROM users WHERE user_id = ?";
                $check_stmt = $conn->prepare($check_query);
                $check_stmt->bind_param("i", $user_id);
                $check_stmt->execute();
                $current = $check_stmt->get_result()->fetch_assoc();
                
                if ($current['password'] !== $current_password) {
                    throw new Exception("Current password is incorrect");
                }
                
                if ($new_password !== $confirm_password) {
                    throw new Exception("New passwords do not match");
                }
                
                // Update password
                $update_user = "UPDATE users SET name = ?, email = ?, phone = ?, password = ? WHERE user_id = ?";
                $user_stmt = $conn->prepare($update_user);
                $user_stmt->bind_param("ssssi", $name, $email, $phone, $new_password, $user_id);
            } else {
                // Update without changing password
                $update_user = "UPDATE users SET name = ?, email = ?, phone = ? WHERE user_id = ?";
                $user_stmt = $conn->prepare($update_user);
                $user_stmt->bind_param("sssi", $name, $email, $phone, $user_id);
            }
            
            $user_stmt->execute();
            $conn->commit();
            
            // Update session name
            $_SESSION['name'] = $name;
            
            $message = "Personal information updated successfully";
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
    
    // Update professional information
    if (isset($_POST['update_professional'])) {
        $specialization = $_POST['specialization'];
        $qualification = $_POST['qualification'];
        $experience = intval($_POST['experience']);
        $bio = $_POST['bio'];
        $consultation_fee = $_POST['consultation_fee'];
        
        // Check if columns exist, add them if they don't
        $check_qualification = $conn->query("SHOW COLUMNS FROM doctors LIKE 'qualification'");
        if ($check_qualification->num_rows == 0) {
            $conn->query("ALTER TABLE doctors ADD COLUMN qualification VARCHAR(255)");
        }
        
        $check_experience = $conn->query("SHOW COLUMNS FROM doctors LIKE 'experience'");
        if ($check_experience->num_rows == 0) {
            $conn->query("ALTER TABLE doctors ADD COLUMN experience INT DEFAULT 0");
        }
        
        $check_bio = $conn->query("SHOW COLUMNS FROM doctors LIKE 'bio'");
        if ($check_bio->num_rows == 0) {
            $conn->query("ALTER TABLE doctors ADD COLUMN bio TEXT");
        }
        
        $check_fee = $conn->query("SHOW COLUMNS FROM doctors LIKE 'consultation_fee'");
        if ($check_fee->num_rows == 0) {
            $conn->query("ALTER TABLE doctors ADD COLUMN consultation_fee DECIMAL(10,2)");
        }
        
        $update_query = "UPDATE doctors SET 
                        specialization = ?,
                        qualification = ?,
                        experience = ?,
                        bio = ?,
                        consultation_fee = ?
                        WHERE doctor_id = ?";
        
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("ssisdi", $specialization, $qualification, $experience, $bio, $consultation_fee, $doctor_id);
        
        if ($update_stmt->execute()) {
            $message = "Professional information updated successfully";
        } else {
            $error = "Failed to update professional information";
        }
    }
}

// =============================
// GET DOCTOR'S CURRENT PROFILE
// =============================
$profile_query = "
    SELECT u.*, d.*, dept.name as department_name
    FROM users u
    JOIN doctors d ON u.user_id = d.user_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE u.user_id = ? AND d.doctor_id = ?";
$profile_stmt = $conn->prepare($profile_query);
$profile_stmt->bind_param("ii", $user_id, $doctor_id);
$profile_stmt->execute();
$profile = $profile_stmt->get_result()->fetch_assoc();

// =============================
// GET STATISTICS
// =============================
$stats_query = "
    SELECT 
        COUNT(DISTINCT a.patient_id) as total_patients,
        COUNT(a.appointment_id) as total_appointments,
        COUNT(CASE WHEN a.status = 'Completed' THEN 1 END) as completed_appointments,
        COUNT(CASE WHEN DATE(a.appointment_time) = CURDATE() THEN 1 END) as today_appointments,
        AVG(p.age) as avg_patient_age
    FROM appointments a
    LEFT JOIN patients p ON a.patient_id = p.patient_id
    WHERE a.doctor_id = ?";
$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("i", $doctor_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();
?>

<div class="main-content">
    <!-- Top Header -->
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">My Profile</span>
        </div>
        
        <div class="header-right">
            <!-- Doctor Profile Quick View -->
            <div class="doctor-profile">
                <div class="doctor-avatar">
                    <?php echo strtoupper(substr($doctor_name, 0, 1)); ?>
                </div>
                <div class="doctor-info">
                    <div class="doctor-name">Dr. <?php echo htmlspecialchars($doctor_name); ?></div>
                    <div class="doctor-role"><?php echo htmlspecialchars($profile['specialization'] ?? 'Doctor'); ?></div>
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

        <!-- Profile Header -->
        <div class="profile-header">
            <div class="profile-avatar-large">
                <?php echo strtoupper(substr($profile['name'], 0, 2)); ?>
            </div>
            <div class="profile-title">
                <h1>Dr. <?php echo htmlspecialchars($profile['name']); ?></h1>
                <p><?php echo htmlspecialchars($profile['specialization'] ?? 'General Practitioner'); ?> · <?php echo htmlspecialchars($profile['department_name']); ?></p>
                <div class="profile-meta">
                    <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($profile['email']); ?></span>
                    <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($profile['phone']); ?></span>
                    <span><i class="fas fa-id-card"></i> Doctor ID: DOC-<?php echo str_pad($doctor_id, 3, '0', STR_PAD_LEFT); ?></span>
                </div>
            </div>
            <div class="profile-stats-small">
                <div class="stat-item">
                    <div class="stat-value"><?php echo $stats['total_patients'] ?? 0; ?></div>
                    <div class="stat-label">Patients</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo $stats['total_appointments'] ?? 0; ?></div>
                    <div class="stat-label">Appointments</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo $stats['completed_appointments'] ?? 0; ?></div>
                    <div class="stat-label">Completed</div>
                </div>
            </div>
        </div>

        <!-- Profile Tabs -->
        <div class="profile-tabs">
            <button class="tab-btn active" onclick="showTab('personal')">
                <i class="fas fa-user"></i> Personal Information
            </button>
            <button class="tab-btn" onclick="showTab('professional')">
                <i class="fas fa-stethoscope"></i> Professional Information
            </button>
            <button class="tab-btn" onclick="showTab('statistics')">
                <i class="fas fa-chart-bar"></i> Statistics
            </button>
        </div>

        <!-- Personal Information Tab -->
        <div id="personal-tab" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-user-edit"></i> Edit Personal Information</h3>
                </div>
                
                <form method="POST">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; margin-bottom: 1.5rem;">
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Full Name</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($profile['name']); ?>" required
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Email Address</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($profile['email']); ?>" required
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Phone Number</label>
                            <input type="text" name="phone" value="<?php echo htmlspecialchars($profile['phone']); ?>" required
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Department</label>
                            <input type="text" value="<?php echo htmlspecialchars($profile['department_name']); ?>" disabled
                                   style="width: 100%; padding: 0.8rem; background: #1a1f2e; border: 1px solid #374151; border-radius: 8px; color: #94a3b8;">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1.5rem; padding: 1rem; background: #1a1f2e; border-radius: 8px;">
                        <h4 style="color: #fff; margin-bottom: 1rem;">Change Password</h4>
                        <p style="color: #fbbf24; font-size: 0.9rem; margin-bottom: 1rem;">
                            <i class="fas fa-info-circle"></i> Leave blank to keep current password
                        </p>
                        
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem;">
                            <div>
                                <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Current Password</label>
                                <input type="password" name="current_password" 
                                       style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                            </div>
                            
                            <div>
                                <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">New Password</label>
                                <input type="password" name="new_password" 
                                       style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                            </div>
                            
                            <div>
                                <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Confirm Password</label>
                                <input type="password" name="confirm_password" 
                                       style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" name="update_personal" class="btn-primary" style="width: 100%;">
                        <i class="fas fa-save"></i> Update Personal Information
                    </button>
                </form>
            </div>
        </div>

        <!-- Professional Information Tab -->
        <div id="professional-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-briefcase-medical"></i> Professional Information</h3>
                </div>
                
                <form method="POST">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; margin-bottom: 1.5rem;">
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Specialization</label>
                            <input type="text" name="specialization" value="<?php echo htmlspecialchars($profile['specialization'] ?? ''); ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Qualifications</label>
                            <input type="text" name="qualification" value="<?php echo htmlspecialchars($profile['qualification'] ?? ''); ?>" 
                                   placeholder="e.g., MD, MBBS, PhD"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Years of Experience</label>
                            <input type="number" name="experience" min="0" max="60" value="<?php echo $profile['experience'] ?? 0; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                        
                        <div>
                            <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Consultation Fee ($)</label>
                            <input type="number" name="consultation_fee" min="0" step="0.01" value="<?php echo $profile['consultation_fee'] ?? 0; ?>"
                                   style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 1.5rem;">
                        <label style="color: #94a3b8; display: block; margin-bottom: 0.5rem;">Professional Bio</label>
                        <textarea name="bio" rows="6" 
                                  style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid #374151; border-radius: 8px; color: #fff;"><?php echo htmlspecialchars($profile['bio'] ?? ''); ?></textarea>
                    </div>
                    
                    <button type="submit" name="update_professional" class="btn-primary" style="width: 100%;">
                        <i class="fas fa-save"></i> Update Professional Information
                    </button>
                </form>
            </div>
        </div>

        <!-- Statistics Tab -->
        <div id="statistics-tab" class="tab-content">
            <div class="stats-grid" style="margin-bottom: 1.5rem;">
                <div class="stat-card">
                    <div class="stat-header">
                        <h3>Total Patients</h3>
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $stats['total_patients'] ?? 0; ?></div>
                    <div class="stat-desc">Unique patients treated</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-header">
                        <h3>Appointments</h3>
                        <div class="stat-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $stats['total_appointments'] ?? 0; ?></div>
                    <div class="stat-desc">Total appointments</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-header">
                        <h3>Completed</h3>
                        <div class="stat-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $stats['completed_appointments'] ?? 0; ?></div>
                    <div class="stat-desc">Successfully completed</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-header">
                        <h3>Completion Rate</h3>
                        <div class="stat-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                    </div>
                    <div class="stat-number">
                        <?php 
                        $rate = 0;
                        if (($stats['total_appointments'] ?? 0) > 0) {
                            $rate = round(($stats['completed_appointments'] / $stats['total_appointments']) * 100);
                        }
                        echo $rate . '%';
                        ?>
                    </div>
                    <div class="stat-desc">Appointment completion rate</div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
                <!-- Monthly Performance Chart Placeholder -->
                <div class="card">
                    <h3 style="color: #fff; margin-bottom: 1rem;">Monthly Performance</h3>
                    <div style="height: 200px; display: flex; align-items: flex-end; gap: 0.5rem;">
                        <?php
                        // Get last 6 months of appointment data
                        $monthly_query = "
                            SELECT 
                                DATE_FORMAT(appointment_time, '%b') as month,
                                COUNT(*) as count
                            FROM appointments
                            WHERE doctor_id = ? 
                                AND appointment_time >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                            GROUP BY DATE_FORMAT(appointment_time, '%Y-%m')
                            ORDER BY appointment_time ASC
                            LIMIT 6";
                        $monthly_stmt = $conn->prepare($monthly_query);
                        $monthly_stmt->bind_param("i", $doctor_id);
                        $monthly_stmt->execute();
                        $monthly = $monthly_stmt->get_result();
                        
                        $months = [];
                        $max_count = 1;
                        while ($row = $monthly->fetch_assoc()) {
                            $months[] = $row;
                            $max_count = max($max_count, $row['count']);
                        }
                        
                        if (empty($months)) {
                            echo '<p style="color: #94a3b8; text-align: center; width: 100%;">No data available</p>';
                        } else {
                            foreach ($months as $month):
                                $height = ($month['count'] / $max_count) * 150;
                        ?>
                        <div style="flex: 1; text-align: center;">
                            <div style="height: <?php echo $height; ?>px; background: #2CA6A4; border-radius: 4px 4px 0 0; margin-bottom: 0.5rem;"></div>
                            <div style="color: #fff; font-weight: 600;"><?php echo $month['count']; ?></div>
                            <div style="color: #94a3b8; font-size: 0.8rem;"><?php echo $month['month']; ?></div>
                        </div>
                        <?php 
                            endforeach;
                        }
                        ?>
                    </div>
                </div>
                
                <!-- Patient Age Distribution -->
                <div class="card">
                    <h3 style="color: #fff; margin-bottom: 1rem;">Patient Age Distribution</h3>
                    <div style="height: 200px; display: flex; align-items: flex-end; gap: 0.5rem;">
                        <?php
                        $age_ranges = [
                            '0-18' => 0,
                            '19-35' => 0,
                            '36-50' => 0,
                            '51-65' => 0,
                            '65+' => 0
                        ];
                        
                        $age_query = "
                            SELECT p.age
                            FROM appointments a
                            JOIN patients p ON a.patient_id = p.patient_id
                            WHERE a.doctor_id = ? AND p.age IS NOT NULL";
                        $age_stmt = $conn->prepare($age_query);
                        $age_stmt->bind_param("i", $doctor_id);
                        $age_stmt->execute();
                        $ages = $age_stmt->get_result();
                        
                        while ($age_row = $ages->fetch_assoc()) {
                            $age = $age_row['age'];
                            if ($age <= 18) $age_ranges['0-18']++;
                            elseif ($age <= 35) $age_ranges['19-35']++;
                            elseif ($age <= 50) $age_ranges['36-50']++;
                            elseif ($age <= 65) $age_ranges['51-65']++;
                            else $age_ranges['65+']++;
                        }
                        
                        $max_age = max($age_ranges) ?: 1;
                        
                        foreach ($age_ranges as $range => $count):
                            $height = ($count / $max_age) * 150;
                        ?>
                        <div style="flex: 1; text-align: center;">
                            <div style="height: <?php echo $height; ?>px; background: #f59e0b; border-radius: 4px 4px 0 0; margin-bottom: 0.5rem;"></div>
                            <div style="color: #fff; font-weight: 600;"><?php echo $count; ?></div>
                            <div style="color: #94a3b8; font-size: 0.8rem;"><?php echo $range; ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Profile specific styles */
.profile-header {
    display: flex;
    align-items: center;
    gap: 2rem;
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 20px;
    padding: 2rem;
    margin-bottom: 2rem;
}

.profile-avatar-large {
    width: 120px;
    height: 120px;
    background: #2CA6A4;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 3rem;
    font-weight: 600;
    color: white;
    box-shadow: 0 0 20px rgba(44, 166, 164, 0.3);
}

.profile-title {
    flex: 1;
}

.profile-title h1 {
    color: #fff;
    font-size: 2rem;
    margin-bottom: 0.3rem;
}

.profile-title p {
    color: #2CA6A4;
    font-size: 1rem;
    margin-bottom: 1rem;
}

.profile-meta {
    display: flex;
    gap: 2rem;
    color: #94a3b8;
    font-size: 0.95rem;
}

.profile-meta i {
    color: #2CA6A4;
    margin-right: 0.5rem;
    width: 20px;
}

.profile-stats-small {
    display: flex;
    gap: 2rem;
    background: #2d3748;
    padding: 1rem 2rem;
    border-radius: 50px;
}

.profile-stats-small .stat-item {
    text-align: center;
}

.profile-stats-small .stat-value {
    color: #2CA6A4;
    font-size: 1.5rem;
    font-weight: 700;
}

.profile-stats-small .stat-label {
    color: #94a3b8;
    font-size: 0.8rem;
}

.profile-tabs {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1.5rem;
    border-bottom: 1px solid #2d3748;
    padding-bottom: 0.5rem;
}

.tab-btn {
    padding: 0.8rem 1.5rem;
    background: none;
    border: none;
    color: #94a3b8;
    font-size: 1rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    border-radius: 8px;
}

.tab-btn:hover {
    color: #2CA6A4;
    background: #2d3748;
}

.tab-btn.active {
    color: #2CA6A4;
    background: rgba(44, 166, 164, 0.1);
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

@media (max-width: 768px) {
    .profile-header {
        flex-direction: column;
        text-align: center;
    }
    
    .profile-meta {
        flex-direction: column;
        gap: 0.5rem;
    }
    
    .profile-stats-small {
        width: 100%;
        justify-content: center;
    }
    
    .profile-tabs {
        flex-direction: column;
    }
}
</style>

<script>
function showTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => {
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

// Check URL hash on load
window.addEventListener('load', function() {
    const hash = window.location.hash.substring(1);
    if (hash && ['personal', 'professional', 'statistics'].includes(hash)) {
        const tab = document.querySelector(`.tab-btn[onclick*="${hash}"]`);
        if (tab) tab.click();
    }
});
</script>

</body>
</html>

<?php $conn->close(); ?>