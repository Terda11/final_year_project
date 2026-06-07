<?php
// patient/profile.php
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in and is a patient
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../index.php");
    exit();
}

$patient_id = $_SESSION['patient_id'];
$user_id = $_SESSION['user_id'];

// ============================================
// HANDLE PROFILE UPDATE
// ============================================
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // UPDATE PROFILE INFO
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name']);
        $phone = trim($_POST['phone']);
        $email = trim($_POST['email']);
        $age = intval($_POST['age']);
        $gender = $_POST['gender'];
        $address = trim($_POST['address']);
        
        // Basic validation
        if (empty($name) || empty($phone) || empty($email)) {
            $error = "Name, phone and email are required";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email format";
        } else {
            // Check if email/phone already exists for other users
            $check_query = "SELECT user_id FROM users WHERE (email = ? OR phone = ?) AND user_id != ?";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param("ssi", $email, $phone, $user_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $error = "Email or phone number already used by another account";
            } else {
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Update users table
                    $user_query = "UPDATE users SET name = ?, phone = ?, email = ? WHERE user_id = ?";
                    $user_stmt = $conn->prepare($user_query);
                    $user_stmt->bind_param("sssi", $name, $phone, $email, $user_id);
                    $user_stmt->execute();
                    
                    // Update patients table
                    $patient_query = "UPDATE patients SET age = ?, gender = ?, address = ? WHERE user_id = ?";
                    $patient_stmt = $conn->prepare($patient_query);
                    $patient_stmt->bind_param("issi", $age, $gender, $address, $user_id);
                    $patient_stmt->execute();
                    
                    $conn->commit();
                    
                    // Update session name
                    $_SESSION['name'] = $name;
                    
                    $message = "Profile updated successfully!";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Update failed: " . $e->getMessage();
                }
            }
        }
    }
    
    // CHANGE PASSWORD - NO HASHING, NO LIMITS
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Get current password from database
        $pass_query = "SELECT password FROM users WHERE user_id = ?";
        $pass_stmt = $conn->prepare($pass_query);
        $pass_stmt->bind_param("i", $user_id);
        $pass_stmt->execute();
        $pass_result = $pass_stmt->get_result();
        $user_data = $pass_result->fetch_assoc();
        
        // DIRECT COMPARISON - NO HASHING
        if ($current_password !== $user_data['password']) {
            $error = "Current password is incorrect";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match";
        } else {
            // Update password - NO HASHING, store as plain text
            $update_pass = "UPDATE users SET password = ? WHERE user_id = ?";
            $update_stmt = $conn->prepare($update_pass);
            $update_stmt->bind_param("si", $new_password, $user_id);
            
            if ($update_stmt->execute()) {
                $message = "Password changed successfully!";
            } else {
                $error = "Error changing password";
            }
        }
    }
}

// ============================================
// GET CURRENT USER DATA
// ============================================
$query = "SELECT u.name, u.phone, u.email, u.password, u.created_at,
                 p.age, p.gender, p.address,
                 (SELECT COUNT(*) FROM appointments WHERE patient_id = ?) as total_appointments,
                 (SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'Completed') as completed_appointments,
                 (SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND appointment_time > NOW()) as upcoming_appointments
          FROM users u
          JOIN patients p ON u.user_id = p.user_id
          WHERE u.user_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iiii", $patient_id, $patient_id, $patient_id, $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Get recent activity
$activity_query = "SELECT a.appointment_time, a.status, d.name as department_name,
                          DATE_FORMAT(a.appointment_time, '%M %d, %Y') as app_date
                   FROM appointments a
                   JOIN doctors doc ON a.doctor_id = doc.doctor_id
                   JOIN departments d ON doc.department_id = d.department_id
                   WHERE a.patient_id = ?
                   ORDER BY a.appointment_time DESC
                   LIMIT 5";
$activity_stmt = $conn->prepare($activity_query);
$activity_stmt->bind_param("i", $patient_id);
$activity_stmt->execute();
$recent_activity = $activity_stmt->get_result();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-teal: #2CA6A4;
            --dark-teal: #1F7F7D;
            --light-teal: #E6F4F4;
            --sidebar-bg: #F0F9FA;
            --page-bg: #F5F7FA;
            --card-white: #FFFFFF;
            --dark-text: #0F172A;
            --gray-text: #64748B;
            --border-light: #E2E8F0;
            --warning-yellow: #FEF3C7;
            --warning-text: #92400E;
            --success-green: #D1FAE5;
            --success-text: #065F46;
            --danger-red: #FEE2E2;
            --danger-text: #991B1B;
            --shadow-sm: 0 4px 12px rgba(0, 0, 0, 0.03);
            --shadow-md: 0 8px 24px rgba(0, 0, 0, 0.05);
            --transition: all 0.2s ease;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--page-bg);
            color: var(--dark-text);
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: var(--sidebar-bg);
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            border-right: 1px solid var(--border-light);
            padding: 28px 20px;
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            box-shadow: 2px 0 12px rgba(0,0,0,0.02);
            z-index: 100;
        }

        .sidebar-header {
            margin-bottom: 30px;
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logo-icon {
            width: 42px;
            height: 42px;
            background: var(--primary-teal);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
            box-shadow: 0 6px 12px rgba(44,166,164,0.2);
        }

        .logo-text h2 {
            font-size: 1rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--dark-text);
        }

        .logo-text span {
            font-size: 0.75rem;
            color: var(--gray-text);
        }

        .sidebar-nav {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            border-radius: 14px;
            color: var(--gray-text);
            font-weight: 500;
            transition: var(--transition);
            cursor: pointer;
            text-decoration: none;
        }

        .nav-item i {
            width: 22px;
            font-size: 1.2rem;
            color: var(--primary-teal);
            transition: var(--transition);
        }

        .nav-item:hover {
            background: rgba(255,255,255,0.7);
            color: var(--primary-teal);
        }

        .nav-item.active {
            background: var(--card-white);
            color: var(--primary-teal);
            font-weight: 600;
            box-shadow: var(--shadow-sm);
            border: 1px solid rgba(44,166,164,0.1);
        }

        .nav-item.active i {
            color: var(--primary-teal);
        }

        .sidebar-footer {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid var(--border-light);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
            padding: 10px;
            background: rgba(255,255,255,0.5);
            border-radius: 12px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary-teal);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
        }

        .user-details {
            flex: 1;
        }

        .user-name {
            font-weight: 600;
            color: var(--dark-text);
            font-size: 0.9rem;
            margin-bottom: 2px;
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--gray-text);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            background: #FEE2E2;
            border-radius: 12px;
            color: #DC2626;
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }

        .logout-btn:hover {
            background: #FECACA;
            transform: translateY(-2px);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
            transition: var(--transition);
        }

        /* Page Header */
        .page-header {
            margin-bottom: 30px;
        }

        .page-header h1 {
            font-size: 28px;
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 5px;
        }

        .page-header p {
            color: var(--gray-text);
        }

        /* Alerts */
        .alert {
            padding: 16px 24px;
            border-radius: 16px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
        }

        .alert-success {
            background: var(--success-green);
            color: var(--success-text);
            border: 1px solid #6EE7B7;
        }

        .alert-error {
            background: var(--danger-red);
            color: var(--danger-text);
            border: 1px solid #FCA5A5;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Profile Grid */
        .profile-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
        }

        /* Profile Card */
        .profile-card {
            background: var(--card-white);
            border-radius: 24px;
            padding: 30px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 25px;
            margin-bottom: 30px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--border-light);
        }

        .profile-avatar-large {
            width: 100px;
            height: 100px;
            background: var(--primary-teal);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            font-weight: 600;
            box-shadow: 0 10px 20px rgba(44,166,164,0.2);
        }

        .profile-title h2 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .profile-title p {
            color: var(--gray-text);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .profile-title p i {
            color: var(--primary-teal);
        }

        /* Form Styles */
        .form-section {
            margin-bottom: 30px;
        }

        .form-section h3 {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--dark-text);
        }

        .form-section h3 i {
            color: var(--primary-teal);
            margin-right: 10px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--gray-text);
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px 18px;
            border: 1px solid var(--border-light);
            border-radius: 16px;
            font-size: 1rem;
            transition: var(--transition);
            background: #F9FAFC;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(44,166,164,0.15);
            background: white;
        }

        .form-group input:read-only {
            background: #F1F5F9;
            cursor: not-allowed;
        }

        .btn-primary {
            background: var(--primary-teal);
            color: white;
            border: none;
            border-radius: 40px;
            padding: 14px 32px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 8px 16px rgba(44,166,164,0.15);
            font-size: 1rem;
        }

        .btn-primary:hover {
            background: var(--dark-teal);
            transform: scale(1.02);
        }

        .btn-secondary {
            background: transparent;
            color: var(--gray-text);
            border: 1px solid var(--border-light);
            border-radius: 40px;
            padding: 14px 32px;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 1rem;
        }

        .btn-secondary:hover {
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        /* Stats Card */
        .stats-card {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            margin-bottom: 25px;
        }

        .stats-card h3 {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .stats-card h3 i {
            color: var(--primary-teal);
        }

        .stat-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid var(--border-light);
        }

        .stat-item:last-child {
            border-bottom: none;
        }

        .stat-label {
            color: var(--gray-text);
            font-size: 0.95rem;
        }

        .stat-value {
            font-weight: 700;
            font-size: 1.2rem;
            color: var(--primary-teal);
        }

        /* Activity List */
        .activity-list {
            list-style: none;
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid var(--border-light);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            background: var(--light-teal);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-teal);
        }

        .activity-details {
            flex: 1;
        }

        .activity-details p {
            font-weight: 500;
            margin-bottom: 3px;
        }

        .activity-details small {
            color: var(--gray-text);
            font-size: 0.8rem;
        }

        .activity-badge {
            font-size: 0.75rem;
            padding: 3px 10px;
            border-radius: 30px;
            background: var(--success-green);
            color: var(--success-text);
        }

        /* Password Section */
        .password-section {
            background: var(--card-white);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            margin-top: 25px;
        }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
                padding: 20px 10px;
            }
            
            .logo-text, .nav-item span, .user-details, .logout-btn span {
                display: none;
            }
            
            .main-content {
                margin-left: 80px;
            }
            
            .profile-grid {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 20px 15px;
            }
            
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-title p {
                justify-content: center;
            }
        }

        /* Tab Navigation */
        .profile-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            border-bottom: 2px solid var(--border-light);
            padding-bottom: 10px;
        }

        .profile-tab {
            padding: 10px 20px;
            border: none;
            background: transparent;
            font-weight: 600;
            color: var(--gray-text);
            cursor: pointer;
            transition: var(--transition);
            border-radius: 40px;
        }

        .profile-tab:hover {
            color: var(--primary-teal);
        }

        .profile-tab.active {
            background: var(--light-teal);
            color: var(--primary-teal);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Info Box */
        .info-box {
            background: #EFF6FF;
            border: 1px solid #BFDBFE;
            border-radius: 16px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            color: #1E40AF;
        }

        .info-box i {
            font-size: 1.5rem;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo-area">
                <div class="logo-icon">
                    <i class="fas fa-hospital"></i>
                </div>
                <div class="logo-text">
                    <h2>Hôpital de la Renaissance</h2>
                    <span>Patient Portal</span>
                </div>
            </div>
        </div>
        
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-home"></i>
                <span>Dashboard</span>
            </a>
            <a href="appointments.php" class="nav-item">
                <i class="fas fa-calendar-check"></i>
                <span>Appointments</span>
            </a>
            <a href="queue-status.php" class="nav-item">
                <i class="fas fa-clock"></i>
                <span>Queue Status</span>
            </a>
            <a href="medical-records.php" class="nav-item">
                <i class="fas fa-file-medical"></i>
                <span>Medical Records</span>
            </a>
            <a href="profile.php" class="nav-item active">
                <i class="fas fa-user-circle"></i>
                <span>My Profile</span>
            </a>
        </nav>
        
        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar">
                    <?php 
                    $initial = substr($_SESSION['name'], 0, 1);
                    echo strtoupper($initial);
                    ?>
                </div>
                <div class="user-details">
                    <p class="user-name"><?php echo htmlspecialchars($_SESSION['name']); ?></p>
                    <p class="user-role">Patient</p>
                </div>
            </div>
            
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h1>My Profile</h1>
            <p>Manage your personal information and account settings</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- Profile Tabs -->
        <div class="profile-tabs">
            <button class="profile-tab active" onclick="showTab('info')">
                <i class="fas fa-user"></i> Personal Info
            </button>
            <button class="profile-tab" onclick="showTab('password')">
                <i class="fas fa-lock"></i> Change Password
            </button>
            <button class="profile-tab" onclick="showTab('activity')">
                <i class="fas fa-history"></i> Recent Activity
            </button>
        </div>

        <!-- TAB 1: Personal Info -->
        <div id="tab-info" class="tab-content active">
            <div class="profile-grid">
                <!-- Left Column - Profile Form -->
                <div class="profile-card">
                    <div class="profile-header">
                        <div class="profile-avatar-large">
                            <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                        </div>
                        <div class="profile-title">
                            <h2><?php echo htmlspecialchars($user['name']); ?></h2>
                            <p>
                                <i class="fas fa-calendar-alt"></i> 
                                Member since <?php echo date('F Y', strtotime($user['created_at'])); ?>
                            </p>
                        </div>
                    </div>

                    <form method="POST" action="">
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div class="form-section">
                            <h3><i class="fas fa-user-circle"></i> Basic Information</h3>
                            
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Age</label>
                                    <input type="number" name="age" value="<?php echo $user['age']; ?>" min="1" max="150">
                                </div>
                                
                                <div class="form-group">
                                    <label>Gender</label>
                                    <select name="gender">
                                        <option value="Male" <?php echo ($user['gender'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                                        <option value="Female" <?php echo ($user['gender'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                                        <option value="Other" <?php echo ($user['gender'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>Address</label>
                                <textarea name="address" rows="3"><?php echo htmlspecialchars($user['address']); ?></textarea>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h3><i class="fas fa-address-card"></i> Contact Information</h3>
                            
                            <div class="form-group">
                                <label>Email Address</label>
                                <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </form>
                </div>

                <!-- Right Column - Stats -->
                <div>
                    <div class="stats-card">
                        <h3><i class="fas fa-chart-bar"></i> Account Statistics</h3>
                        
                        <div class="stat-item">
                            <span class="stat-label">Total Appointments</span>
                            <span class="stat-value"><?php echo $user['total_appointments']; ?></span>
                        </div>
                        
                        <div class="stat-item">
                            <span class="stat-label">Completed Visits</span>
                            <span class="stat-value"><?php echo $user['completed_appointments']; ?></span>
                        </div>
                        
                        <div class="stat-item">
                            <span class="stat-label">Upcoming</span>
                            <span class="stat-value"><?php echo $user['upcoming_appointments']; ?></span>
                        </div>
                        
                        <div class="stat-item">
                            <span class="stat-label">Member Since</span>
                            <span class="stat-value"><?php echo date('M Y', strtotime($user['created_at'])); ?></span>
                        </div>
                    </div>
                    
                    <div class="stats-card">
                        <h3><i class="fas fa-shield-alt"></i> Account Status</h3>
                        
                        <div style="display: flex; align-items: center; gap: 15px; padding: 10px 0;">
                            <div style="width: 50px; height: 50px; background: var(--success-green); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-check-circle" style="color: var(--success-text); font-size: 1.5rem;"></i>
                            </div>
                            <div>
                                <p style="font-weight: 600;">Account Active</p>
                                <p style="color: var(--gray-text); font-size: 0.85rem;">Your account is in good standing</p>
                            </div>
                        </div>
                        
                        <div style="margin-top: 15px; background: #F1F5F9; border-radius: 12px; padding: 15px;">
                            <p style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                                <i class="fas fa-id-card" style="color: var(--primary-teal);"></i>
                                <span style="font-weight: 500;">Patient ID: </span>
                                <span style="color: var(--gray-text);"><?php echo str_pad($patient_id, 6, '0', STR_PAD_LEFT); ?></span>
                            </p>
                            <p style="display: flex; align-items: center; gap: 10px;">
                                <i class="fas fa-fingerprint" style="color: var(--primary-teal);"></i>
                                <span style="font-weight: 500;">User ID: </span>
                                <span style="color: var(--gray-text);"><?php echo str_pad($user_id, 6, '0', STR_PAD_LEFT); ?></span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: Change Password - NO HASHING, NO LIMITS -->
        <div id="tab-password" class="tab-content">
            <div class="profile-card" style="max-width: 500px; margin: 0 auto;">
                <h3 style="margin-bottom: 25px;"><i class="fas fa-lock"></i> Change Password</h3>
                
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <div>
                        <strong>No password restrictions!</strong>
                        <p style="font-size: 0.9rem; margin-top: 5px;">You can use any password you want - no minimum length, no complexity requirements.</p>
                    </div>
                </div>
                
                <form method="POST" action="">
                    <input type="hidden" name="change_password" value="1">
                    
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="text" name="current_password" placeholder="Enter your current password" required>
                        <small style="color: var(--gray-text);">Plain text - no hashing</small>
                    </div>
                    
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="text" name="new_password" placeholder="Enter new password" required>
                        <small style="color: var(--gray-text);">Any password you want - no limits!</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="text" name="confirm_password" placeholder="Confirm new password" required>
                    </div>
                    
                    <div style="background: #F1F5F9; padding: 15px; border-radius: 12px; margin: 20px 0;">
                        <p style="display: flex; align-items: center; gap: 10px; color: var(--gray-text);">
                            <i class="fas fa-exclamation-triangle" style="color: #92400E;"></i>
                            Password is stored as plain text. Use only for testing/development.
                        </p>
                    </div>
                    
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-key"></i> Change Password
                    </button>
                </form>
            </div>
        </div>

        <!-- TAB 3: Recent Activity -->
        <div id="tab-activity" class="tab-content">
            <div class="profile-card">
                <h3 style="margin-bottom: 20px;"><i class="fas fa-history"></i> Recent Activity</h3>
                
                <?php if ($recent_activity->num_rows > 0): ?>
                    <ul class="activity-list">
                        <?php while($activity = $recent_activity->fetch_assoc()): ?>
                            <li class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-<?php echo ($activity['status'] == 'Completed') ? 'check-circle' : 'calendar'; ?>"></i>
                                </div>
                                <div class="activity-details">
                                    <p><?php echo htmlspecialchars($activity['department_name']); ?> Appointment</p>
                                    <small><?php echo $activity['app_date']; ?></small>
                                </div>
                                <span class="activity-badge"><?php echo $activity['status']; ?></span>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                    
                    <div style="text-align: center; margin-top: 20px;">
                        <a href="appointments.php" class="btn-secondary">
                            <i class="fas fa-calendar-alt"></i> View All Appointments
                        </a>
                    </div>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px; color: var(--gray-text);">
                        <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 15px;"></i>
                        <h4>No Activity Yet</h4>
                        <p>Your recent appointments will appear here</p>
                        <a href="appointments.php?action=book" class="btn-primary" style="margin-top: 20px; display: inline-block;">
                            <i class="fas fa-plus-circle"></i> Book First Appointment
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        // Tab switching
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.profile-tab').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById('tab-' + tabName).classList.add('active');
            
            // Add active class to clicked button
            event.target.classList.add('active');
        }

        // Confirm before leaving if form is dirty
        let formChanged = false;
        
        document.querySelectorAll('input, select, textarea').forEach(field => {
            field.addEventListener('change', () => {
                formChanged = true;
            });
        });
        
        window.addEventListener('beforeunload', function(e) {
            if (formChanged) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
        
        // Reset form changed flag on submit
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', () => {
                formChanged = false;
            });
        });
    </script>
</body>
</html>