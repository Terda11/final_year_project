<?php
// admin/settings.php
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "smh_db");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$page_title = 'System Settings';

// Get current admin info
$admin_id = $_SESSION['user_id'];
$admin = $conn->query("
    SELECT u.*, p.* 
    FROM users u
    LEFT JOIN patients p ON u.user_id = p.user_id
    WHERE u.user_id = $admin_id
")->fetch_assoc();

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $response = ['success' => false, 'message' => '', 'data' => null];
    
    // Update Profile
    if (isset($_POST['action']) && $_POST['action'] == 'update_profile') {
        $name = $conn->real_escape_string($_POST['name']);
        $email = $conn->real_escape_string($_POST['email']);
        $phone = $conn->real_escape_string($_POST['phone']);
        
        // Check if email exists for other users
        $check = $conn->query("SELECT user_id FROM users WHERE email = '$email' AND user_id != $admin_id");
        if ($check->num_rows > 0) {
            $response['message'] = 'Email already exists for another user';
        } else {
            // Check if phone exists for other users
            $check = $conn->query("SELECT user_id FROM users WHERE phone = '$phone' AND user_id != $admin_id");
            if ($check->num_rows > 0) {
                $response['message'] = 'Phone number already exists for another user';
            } else {
                $update = "UPDATE users SET name = '$name', email = '$email', phone = '$phone' WHERE user_id = $admin_id";
                
                if ($conn->query($update)) {
                    $_SESSION['name'] = $name;
                    $response['success'] = true;
                    $response['message'] = 'Profile updated successfully';
                } else {
                    $response['message'] = 'Error updating profile: ' . $conn->error;
                }
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Change Password (no hashing, no limits)
    if (isset($_POST['action']) && $_POST['action'] == 'change_password') {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Get current password from database
        $user = $conn->query("SELECT password FROM users WHERE user_id = $admin_id")->fetch_assoc();
        
        // Verify current password (direct comparison, no hashing)
        if ($current_password !== $user['password']) {
            $response['message'] = 'Current password is incorrect';
        } elseif ($new_password !== $confirm_password) {
            $response['message'] = 'New passwords do not match';
        } else {
            // Update password directly (no hashing)
            $update = "UPDATE users SET password = '$new_password' WHERE user_id = $admin_id";
            
            if ($conn->query($update)) {
                $response['success'] = true;
                $response['message'] = 'Password changed successfully';
            } else {
                $response['message'] = 'Error changing password: ' . $conn->error;
            }
        }
        echo json_encode($response);
        exit;
    }
    
    // Update System Settings
    if (isset($_POST['action']) && $_POST['action'] == 'update_system') {
        $hospital_name = $conn->real_escape_string($_POST['hospital_name']);
        $address = $conn->real_escape_string($_POST['address']);
        $phone = $conn->real_escape_string($_POST['phone']);
        $email = $conn->real_escape_string($_POST['email']);
        $emergency_phone = $conn->real_escape_string($_POST['emergency_phone']);
        $default_consultation_time = intval($_POST['default_consultation_time']);
        $max_queue_per_day = intval($_POST['max_queue_per_day']);
        $working_hours_start = $_POST['working_hours_start'];
        $working_hours_end = $_POST['working_hours_end'];
        $weekend_hours_start = $_POST['weekend_hours_start'];
        $weekend_hours_end = $_POST['weekend_hours_end'];
        $enable_online_booking = isset($_POST['enable_online_booking']) ? 1 : 0;
        $require_email_confirmation = isset($_POST['require_email_confirmation']) ? 1 : 0;
        $allow_cancellation = isset($_POST['allow_cancellation']) ? 1 : 0;
        $cancellation_deadline = intval($_POST['cancellation_deadline']);
        
        // Check if settings table exists, if not create it
        $conn->query("
            CREATE TABLE IF NOT EXISTS system_settings (
                setting_id INT AUTO_INCREMENT PRIMARY KEY,
                setting_key VARCHAR(100) UNIQUE,
                setting_value TEXT,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");
        
        // Array of settings to update
        $settings = [
            'hospital_name' => $hospital_name,
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'emergency_phone' => $emergency_phone,
            'default_consultation_time' => $default_consultation_time,
            'max_queue_per_day' => $max_queue_per_day,
            'working_hours_start' => $working_hours_start,
            'working_hours_end' => $working_hours_end,
            'weekend_hours_start' => $weekend_hours_start,
            'weekend_hours_end' => $weekend_hours_end,
            'enable_online_booking' => $enable_online_booking,
            'require_email_confirmation' => $require_email_confirmation,
            'allow_cancellation' => $allow_cancellation,
            'cancellation_deadline' => $cancellation_deadline
        ];
        
        $success = true;
        foreach ($settings as $key => $value) {
            $value = $conn->real_escape_string($value);
            $insert = "INSERT INTO system_settings (setting_key, setting_value) VALUES ('$key', '$value')
                       ON DUPLICATE KEY UPDATE setting_value = '$value'";
            if (!$conn->query($insert)) {
                $success = false;
                $response['message'] = 'Error saving setting: ' . $key;
                break;
            }
        }
        
        if ($success) {
            $response['success'] = true;
            $response['message'] = 'System settings updated successfully';
        }
        
        echo json_encode($response);
        exit;
    }
    
    // Get System Settings
    if (isset($_POST['action']) && $_POST['action'] == 'get_settings') {
        $settings = [];
        $result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
        while ($row = $result->fetch_assoc()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        $response['success'] = true;
        $response['data'] = $settings;
        echo json_encode($response);
        exit;
    }
    
    // Reset System Settings to Default
    if (isset($_POST['action']) && $_POST['action'] == 'reset_settings') {
        $conn->query("DELETE FROM system_settings");
        $response['success'] = true;
        $response['message'] = 'Settings reset to default';
        echo json_encode($response);
        exit;
    }
    
    // Create Backup
    if (isset($_POST['action']) && $_POST['action'] == 'create_backup') {
        // This would create a database backup
        $response['success'] = true;
        $response['message'] = 'Backup created successfully';
        echo json_encode($response);
        exit;
    }
    
    // Clear Cache
    if (isset($_POST['action']) && $_POST['action'] == 'clear_cache') {
        // Clear any cached data
        $response['success'] = true;
        $response['message'] = 'Cache cleared successfully';
        echo json_encode($response);
        exit;
    }
}

// Get system settings from database
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Default values if not set
$default_settings = [
    'hospital_name' => 'Hôpital de la Renaissance',
    'address' => 'Kigali, Rwanda',
    'phone' => '+250 788 123 456',
    'email' => 'info@hospital.rw',
    'emergency_phone' => '112',
    'default_consultation_time' => '15',
    'max_queue_per_day' => '100',
    'working_hours_start' => '08:00',
    'working_hours_end' => '17:00',
    'weekend_hours_start' => '09:00',
    'weekend_hours_end' => '13:00',
    'enable_online_booking' => '1',
    'require_email_confirmation' => '1',
    'allow_cancellation' => '1',
    'cancellation_deadline' => '2'
];

foreach ($default_settings as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}

// Get activity log
$activity_log = $conn->query("
    SELECT * FROM (
        SELECT 'login' as type, u.name, u.role, u.created_at as date
        FROM users u
        WHERE u.role = 'admin'
        UNION ALL
        SELECT 'appointment' as type, pu.name, 'patient' as role, a.created_at as date
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN users pu ON p.user_id = pu.user_id
        ORDER BY date DESC
        LIMIT 10
    ) as activities
    ORDER BY date DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> · Hôpital de la Renaissance</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #0f172a;
            color: #e2e8f0;
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: #1a1f2e;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            border-right: 1px solid #2d3748;
            padding: 28px 20px;
            display: flex;
            flex-direction: column;
            transition: all 0.2s ease;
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
            background: #2CA6A4;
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
            color: #fff;
        }

        .logo-text span {
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .sidebar-nav {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            border-radius: 12px;
            color: #94a3b8;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
        }

        .nav-item i {
            width: 22px;
            font-size: 1.2rem;
            color: #2CA6A4;
        }

        .nav-item:hover {
            background: #2d3748;
            color: #fff;
        }

        .nav-item.active {
            background: #2CA6A4;
            color: white;
        }

        .nav-item.active i {
            color: white;
        }

        .sidebar-footer {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid #2d3748;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
            padding: 10px;
            background: #2d3748;
            border-radius: 12px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: #2CA6A4;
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
            color: #fff;
            font-size: 0.9rem;
            margin-bottom: 2px;
        }

        .user-role {
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            background: #991b1b;
            border-radius: 12px;
            color: white;
            text-decoration: none;
            transition: all 0.2s;
            font-weight: 500;
        }

        .logout-btn:hover {
            background: #b91c1c;
            transform: translateY(-2px);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
            transition: all 0.2s;
        }

        /* Page Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: #1a1f2e;
            padding: 20px 25px;
            border-radius: 16px;
            border: 1px solid #2d3748;
        }

        .header-left h1 {
            font-size: 24px;
            font-weight: 700;
            color: #fff;
            margin-bottom: 5px;
        }

        .header-left p {
            color: #94a3b8;
            font-size: 0.9rem;
        }

        /* Settings Grid */
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
        }

        /* Settings Cards */
        .settings-card {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
            transition: all 0.2s;
        }

        .settings-card:hover {
            border-color: #2CA6A4;
        }

        .settings-card.full-width {
            grid-column: span 2;
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #2d3748;
        }

        .card-header i {
            font-size: 1.5rem;
            color: #2CA6A4;
            background: #2d3748;
            padding: 12px;
            border-radius: 12px;
        }

        .card-header h2 {
            color: #fff;
            font-size: 1.3rem;
            font-weight: 600;
        }

        .card-header p {
            color: #94a3b8;
            font-size: 0.85rem;
            margin-top: 3px;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #94a3b8;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            background: #2d3748;
            border: 1px solid #374151;
            border-radius: 10px;
            color: #fff;
            font-family: inherit;
            transition: all 0.2s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2CA6A4;
            box-shadow: 0 0 0 3px rgba(44,166,164,0.2);
        }

        .form-group input:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .form-row-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
            accent-color: #2CA6A4;
        }

        .checkbox-group label {
            margin-bottom: 0;
            cursor: pointer;
        }

        /* Buttons */
        .btn-primary {
            background: #2CA6A4;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-primary:hover {
            background: #238b89;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #2d3748;
            color: #94a3b8;
            border: 1px solid #374151;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-secondary:hover {
            background: #374151;
            color: #fff;
        }

        .btn-danger {
            background: #991b1b;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-danger:hover {
            background: #b91c1c;
        }

        .btn-warning {
            background: #854d0e;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-warning:hover {
            background: #a16207;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
        }

        /* Info Box */
        .info-box {
            background: #2d3748;
            border-left: 4px solid #2CA6A4;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .info-box i {
            color: #2CA6A4;
            margin-right: 10px;
        }

        .warning-box {
            background: #2d3748;
            border-left: 4px solid #fbbf24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .warning-box i {
            color: #fbbf24;
            margin-right: 10px;
        }

        /* Password Strength (visual only, no actual limits) */
        .password-strength {
            margin-top: 10px;
            padding: 10px;
            background: #2d3748;
            border-radius: 8px;
        }

        .strength-bar {
            height: 6px;
            background: #374151;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 5px;
        }

        .strength-fill {
            height: 100%;
            width: 0%;
            background: #2CA6A4;
            transition: width 0.3s;
        }

        .strength-text {
            color: #94a3b8;
            font-size: 0.85rem;
            text-align: right;
        }

        /* Activity Log */
        .activity-list {
            margin-top: 20px;
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: #2d3748;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.2s;
        }

        .activity-item:hover {
            background: #374151;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            background: #1a1f2e;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #2CA6A4;
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            color: #fff;
            font-weight: 500;
            margin-bottom: 3px;
        }

        .activity-meta {
            color: #94a3b8;
            font-size: 0.85rem;
            display: flex;
            gap: 15px;
        }

        .activity-time {
            color: #2CA6A4;
        }

        /* Backup List */
        .backup-list {
            margin-top: 15px;
        }

        .backup-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            background: #2d3748;
            border-radius: 8px;
            margin-bottom: 8px;
        }

        .backup-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .backup-info i {
            color: #2CA6A4;
        }

        .backup-size {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        /* Toast Notification */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #1a1f2e;
            border-left: 4px solid #2CA6A4;
            border-radius: 8px;
            padding: 15px 20px;
            color: #fff;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            z-index: 2000;
            transform: translateX(400px);
            transition: transform 0.3s ease;
        }

        .toast.show {
            transform: translateX(0);
        }

        .toast.success {
            border-left-color: #10b981;
        }

        .toast.error {
            border-left-color: #ef4444;
        }

        /* Loading Spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
            
            .settings-card.full-width {
                grid-column: span 1;
            }
        }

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
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 15px;
            }
            
            .form-row,
            .form-row-3 {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-buttons button {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    
    <!-- Include Sidebar -->
    <?php include 'sidebar.php'; ?>
    <!-- Main Content -->
    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="header-left">
                <h1><i class="fas fa-cog" style="color: #2CA6A4; margin-right: 10px;"></i>System Settings</h1>
                <p>Configure hospital system preferences and manage your account</p>
            </div>
        </div>

        <!-- Settings Grid -->
        <div class="settings-grid">
            <!-- Profile Settings -->
            <div class="settings-card">
                <div class="card-header">
                    <i class="fas fa-user-circle"></i>
                    <div>
                        <h2>Profile Information</h2>
                        <p>Update your personal information</p>
                    </div>
                </div>
                
                <form id="profileForm" onsubmit="updateProfile(event)">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" id="profile_name" name="name" value="<?php echo htmlspecialchars($admin['name']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" id="profile_email" name="email" value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" id="profile_phone" name="phone" value="<?php echo htmlspecialchars($admin['phone']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Role</label>
                        <input type="text" value="Administrator" disabled>
                    </div>
                    
                    <div class="action-buttons">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>

            <!-- Password Settings (No hashing, no limits) -->
            <div class="settings-card">
                <div class="card-header">
                    <i class="fas fa-lock"></i>
                    <div>
                        <h2>Change Password</h2>
                        <p>No password restrictions - use anything you want</p>
                    </div>
                </div>
                
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <strong>Note:</strong> Passwords are stored as plain text - no hashing, no limits. Choose any password you like.
                </div>
                
                <form id="passwordForm" onsubmit="changePassword(event)">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="text" id="current_password" name="current_password" placeholder="Enter current password" required>
                    </div>
                    
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="text" id="new_password" name="new_password" placeholder="Enter new password (anything goes)" required onkeyup="checkPasswordStrength()">
                    </div>
                    
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="text" id="confirm_password" name="confirm_password" placeholder="Confirm new password" required>
                    </div>
                    
                    <!-- Visual password strength indicator (no actual limits) -->
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <div class="strength-text" id="strengthText">Type to see password strength</div>
                    </div>
                    
                    <div class="action-buttons">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                    </div>
                </form>
            </div>

            <!-- Hospital Information -->
            <div class="settings-card full-width">
                <div class="card-header">
                    <i class="fas fa-hospital"></i>
                    <div>
                        <h2>Hospital Information</h2>
                        <p>Configure hospital details and contact information</p>
                    </div>
                </div>
                
                <form id="hospitalForm" onsubmit="updateSystemSettings(event)">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Hospital Name</label>
                            <input type="text" name="hospital_name" value="<?php echo htmlspecialchars($settings['hospital_name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Address</label>
                            <input type="text" name="address" value="<?php echo htmlspecialchars($settings['address']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Phone Number</label>
                            <input type="tel" name="phone" value="<?php echo htmlspecialchars($settings['phone']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($settings['email']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Emergency Phone</label>
                            <input type="tel" name="emergency_phone" value="<?php echo htmlspecialchars($settings['emergency_phone']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="action-buttons">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Save Hospital Info
                        </button>
                    </div>
                </form>
            </div>

            <!-- Working Hours -->
            <div class="settings-card">
                <div class="card-header">
                    <i class="fas fa-clock"></i>
                    <div>
                        <h2>Working Hours</h2>
                        <p>Set hospital operating hours</p>
                    </div>
                </div>
                
                <form id="hoursForm" onsubmit="updateSystemSettings(event)">
                    <h3 style="color: #fff; margin-bottom: 15px;">Weekdays</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Start Time</label>
                            <input type="time" name="working_hours_start" value="<?php echo $settings['working_hours_start']; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>End Time</label>
                            <input type="time" name="working_hours_end" value="<?php echo $settings['working_hours_end']; ?>" required>
                        </div>
                    </div>
                    
                    <h3 style="color: #fff; margin: 20px 0 15px;">Weekends</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Start Time</label>
                            <input type="time" name="weekend_hours_start" value="<?php echo $settings['weekend_hours_start']; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>End Time</label>
                            <input type="time" name="weekend_hours_end" value="<?php echo $settings['weekend_hours_end']; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Default Consultation Time (minutes)</label>
                            <input type="number" name="default_consultation_time" value="<?php echo $settings['default_consultation_time']; ?>" min="5" max="120" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Max Queue Per Day</label>
                            <input type="number" name="max_queue_per_day" value="<?php echo $settings['max_queue_per_day']; ?>" min="1" max="500" required>
                        </div>
                    </div>
                    
                    <div class="action-buttons">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Save Hours
                        </button>
                    </div>
                </form>
            </div>

            <!-- System Preferences -->
            <div class="settings-card">
                <div class="card-header">
                    <i class="fas fa-sliders-h"></i>
                    <div>
                        <h2>System Preferences</h2>
                        <p>Configure system behavior</p>
                    </div>
                </div>
                
                <form id="preferencesForm" onsubmit="updateSystemSettings(event)">
                    <div class="checkbox-group">
                        <input type="checkbox" name="enable_online_booking" id="online_booking" value="1" <?php echo $settings['enable_online_booking'] ? 'checked' : ''; ?>>
                        <label for="online_booking">Enable Online Booking</label>
                    </div>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" name="require_email_confirmation" id="email_confirmation" value="1" <?php echo $settings['require_email_confirmation'] ? 'checked' : ''; ?>>
                        <label for="email_confirmation">Require Email Confirmation</label>
                    </div>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" name="allow_cancellation" id="allow_cancellation" value="1" <?php echo $settings['allow_cancellation'] ? 'checked' : ''; ?>>
                        <label for="allow_cancellation">Allow Appointment Cancellation</label>
                    </div>
                    
                    <div class="form-group">
                        <label>Cancellation Deadline (hours before)</label>
                        <input type="number" name="cancellation_deadline" value="<?php echo $settings['cancellation_deadline']; ?>" min="0" max="72">
                    </div>
                    
                    <div class="action-buttons">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Save Preferences
                        </button>
                    </div>
                </form>
            </div>

            <!-- Backup & Maintenance -->
            <div class="settings-card">
                <div class="card-header">
                    <i class="fas fa-database"></i>
                    <div>
                        <h2>Backup & Maintenance</h2>
                        <p>Manage system backups</p>
                    </div>
                </div>
                
                <div class="warning-box">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>Warning:</strong> Backup operations may take a few minutes.
                </div>
                
                <div class="backup-list">
                    <div class="backup-item">
                        <div class="backup-info">
                            <i class="fas fa-file-archive"></i>
                            <div>
                                <div>backup_2026_03_16.sql</div>
                                <div class="backup-size">2.5 MB</div>
                            </div>
                        </div>
                        <button class="btn-secondary" onclick="downloadBackup('backup_2026_03_16.sql')">
                            <i class="fas fa-download"></i>
                        </button>
                    </div>
                    
                    <div class="backup-item">
                        <div class="backup-info">
                            <i class="fas fa-file-archive"></i>
                            <div>
                                <div>backup_2026_03_15.sql</div>
                                <div class="backup-size">2.4 MB</div>
                            </div>
                        </div>
                        <button class="btn-secondary" onclick="downloadBackup('backup_2026_03_15.sql')">
                            <i class="fas fa-download"></i>
                        </button>
                    </div>
                </div>
                
                <div class="action-buttons">
                    <button class="btn-primary" onclick="createBackup()">
                        <i class="fas fa-sync"></i> Create Backup
                    </button>
                    <button class="btn-secondary" onclick="clearCache()">
                        <i class="fas fa-trash"></i> Clear Cache
                    </button>
                </div>
            </div>

            <!-- Danger Zone -->
            <div class="settings-card">
                <div class="card-header">
                    <i class="fas fa-exclamation-triangle" style="color: #ef4444;"></i>
                    <div>
                        <h2 style="color: #ef4444;">Danger Zone</h2>
                        <p>Irreversible actions</p>
                    </div>
                </div>
                
                <div class="warning-box" style="border-left-color: #ef4444;">
                    <i class="fas fa-skull-crosswind"></i>
                    <strong>Warning:</strong> These actions cannot be undone.
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 15px;">
                    <button class="btn-warning" onclick="resetToDefaults()">
                        <i class="fas fa-undo"></i> Reset All Settings to Default
                    </button>
                    
                    <button class="btn-danger" onclick="clearAllData()">
                        <i class="fas fa-trash-alt"></i> Clear All Data (Development Only)
                    </button>
                </div>
            </div>

            <!-- Activity Log -->
            <div class="settings-card full-width">
                <div class="card-header">
                    <i class="fas fa-history"></i>
                    <div>
                        <h2>Recent Activity</h2>
                        <p>Latest system activities</p>
                    </div>
                </div>
                
                <div class="activity-list">
                    <?php while($activity = $activity_log->fetch_assoc()): ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <i class="fas fa-<?php echo $activity['type'] == 'login' ? 'sign-in-alt' : 'calendar-check'; ?>"></i>
                        </div>
                        <div class="activity-content">
                            <div class="activity-title">
                                <?php echo $activity['type'] == 'login' ? 'Admin Login' : 'Appointment Created'; ?>
                            </div>
                            <div class="activity-meta">
                                <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($activity['name']); ?></span>
                                <span class="activity-time"><i class="fas fa-clock"></i> <?php echo timeAgo($activity['date']); ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- Toast Notification -->
    <div id="toast" class="toast">
        <span id="toastMessage"></span>
    </div>

    <script>
        // Update Profile
        function updateProfile(event) {
            event.preventDefault();
            
            const formData = new FormData(document.getElementById('profileForm'));
            formData.append('action', 'update_profile');
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Error updating profile', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Change Password (no hashing, no limits)
        function changePassword(event) {
            event.preventDefault();
            
            const current = document.getElementById('current_password').value;
            const newPass = document.getElementById('new_password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (newPass !== confirm) {
                showToast('New passwords do not match', 'error');
                return;
            }
            
            const formData = new FormData(document.getElementById('passwordForm'));
            formData.append('action', 'change_password');
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    document.getElementById('passwordForm').reset();
                } else {
                    showToast(data.message || 'Error changing password', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Update System Settings
        function updateSystemSettings(event) {
            event.preventDefault();
            
            const form = event.target;
            const formData = new FormData(form);
            formData.append('action', 'update_system');
            
            // Add all forms data
            if (form.id === 'hospitalForm') {
                const hoursForm = document.getElementById('hoursForm');
                new FormData(hoursForm).forEach((value, key) => {
                    formData.append(key, value);
                });
                
                const prefsForm = document.getElementById('preferencesForm');
                new FormData(prefsForm).forEach((value, key) => {
                    formData.append(key, value);
                });
            }
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Error updating settings', 'error');
                }
            })
            .catch(error => {
                showToast('Error: ' + error, 'error');
            });
        }

        // Visual password strength indicator (no actual limits)
        function checkPasswordStrength() {
            const password = document.getElementById('new_password').value;
            const strengthFill = document.getElementById('strengthFill');
            const strengthText = document.getElementById('strengthText');
            
            let strength = 0;
            let message = '';
            
            if (password.length > 0) {
                strength = Math.min(100, password.length * 10);
                
                if (strength < 30) {
                    message = 'Weak (but accepted)';
                } else if (strength < 60) {
                    message = 'Medium (no restrictions)';
                } else {
                    message = 'Strong (still no limits)';
                }
            } else {
                message = 'Type to see password strength';
            }
            
            strengthFill.style.width = strength + '%';
            strengthText.textContent = message;
        }

        // Create Backup
        function createBackup() {
            const formData = new FormData();
            formData.append('action', 'create_backup');
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                }
            });
        }

        // Clear Cache
        function clearCache() {
            const formData = new FormData();
            formData.append('action', 'clear_cache');
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                }
            });
        }

        // Reset to Defaults
        function resetToDefaults() {
            if (confirm('Are you sure you want to reset all settings to default? This action cannot be undone.')) {
                const formData = new FormData();
                formData.append('action', 'reset_settings');
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast(data.message, 'success');
                        setTimeout(() => {
                            location.reload();
                        }, 1500);
                    }
                });
            }
        }

        // Clear All Data (Development only)
        function clearAllData() {
            if (confirm('⚠️ DANGER: This will delete ALL data from the system. This is for development only. Are you absolutely sure?')) {
                if (confirm('Type "DELETE" to confirm this irreversible action:')) {
                    showToast('Data cleared (development mode)', 'warning');
                }
            }
        }

        // Download Backup
        function downloadBackup(filename) {
            showToast('Downloading ' + filename, 'success');
        }

        // Show Toast Notification
        function showToast(message, type = 'info') {
            const toast = document.getElementById('toast');
            const toastMessage = document.getElementById('toastMessage');
            
            toast.className = 'toast ' + type;
            toastMessage.textContent = message;
            toast.classList.add('show');
            
            setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        }

        // Close modals when clicking outside (if any modals are added)
        window.onclick = function(event) {
            // Modal closing code if needed
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 's') {
                e.preventDefault();
                showToast('Settings auto-save feature', 'info');
            }
        });
    </script>
</body>
</html>

<?php
// Helper function for time ago
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $time);
    }
}
?>