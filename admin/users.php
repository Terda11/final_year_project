<?php
// admin/users.php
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

$page_title = 'User Management';

// ============================================
// HANDLE ADD USER
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_user'])) {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $password = $_POST['password']; // Plain text
    $role = $_POST['role'];
    $department_id = isset($_POST['department_id']) ? intval($_POST['department_id']) : null;
    $specialization = trim($_POST['specialization'] ?? '');
    $start_time = $_POST['start_time'] ?? null;
    $end_time = $_POST['end_time'] ?? null;
    
    // Check if email or phone already exists
    $check = $conn->prepare("SELECT user_id FROM users WHERE email = ? OR phone = ?");
    $check->bind_param("ss", $email, $phone);
    $check->execute();
    $check_result = $check->get_result();
    
    if ($check_result->num_rows > 0) {
        $error = "Email or phone already exists";
    } else {
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Insert into users table
            $user_query = "INSERT INTO users (name, phone, email, password, role, created_at) 
                          VALUES (?, ?, ?, ?, ?, NOW())";
            $user_stmt = $conn->prepare($user_query);
            $user_stmt->bind_param("sssss", $name, $phone, $email, $password, $role);
            $user_stmt->execute();
            
            $user_id = $conn->insert_id;
            
            // If role is doctor, insert into doctors table
            if ($role == 'doctor') {
                $doctor_query = "INSERT INTO doctors (user_id, department_id, specialization, start_time, end_time) 
                                VALUES (?, ?, ?, ?, ?)";
                $doctor_stmt = $conn->prepare($doctor_query);
                $doctor_stmt->bind_param("iisss", $user_id, $department_id, $specialization, $start_time, $end_time);
                $doctor_stmt->execute();
            }
            
            $conn->commit();
            $success = "User added successfully";
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error adding user: " . $e->getMessage();
        }
    }
}

// ============================================
// HANDLE EDIT USER
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_user'])) {
    $user_id = intval($_POST['user_id']);
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $department_id = isset($_POST['department_id']) ? intval($_POST['department_id']) : null;
    $specialization = trim($_POST['specialization'] ?? '');
    $start_time = $_POST['start_time'] ?? null;
    $end_time = $_POST['end_time'] ?? null;
    
    // Check if email/phone exists for other users
    $check = $conn->prepare("SELECT user_id FROM users WHERE (email = ? OR phone = ?) AND user_id != ?");
    $check->bind_param("ssi", $email, $phone, $user_id);
    $check->execute();
    $check_result = $check->get_result();
    
    if ($check_result->num_rows > 0) {
        $error = "Email or phone already used by another user";
    } else {
        $conn->begin_transaction();
        
        try {
            // Update users table
            $user_query = "UPDATE users SET name = ?, phone = ?, email = ?, role = ? WHERE user_id = ?";
            $user_stmt = $conn->prepare($user_query);
            $user_stmt->bind_param("ssssi", $name, $phone, $email, $role, $user_id);
            $user_stmt->execute();
            
            // Handle doctor-specific data
            if ($role == 'doctor') {
                // Check if doctor record exists
                $check_doctor = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = ?");
                $check_doctor->bind_param("i", $user_id);
                $check_doctor->execute();
                $doctor_exists = $check_doctor->get_result()->num_rows > 0;
                
                if ($doctor_exists) {
                    $doctor_query = "UPDATE doctors SET department_id = ?, specialization = ?, start_time = ?, end_time = ? WHERE user_id = ?";
                    $doctor_stmt = $conn->prepare($doctor_query);
                    $doctor_stmt->bind_param("isssi", $department_id, $specialization, $start_time, $end_time, $user_id);
                    $doctor_stmt->execute();
                } else {
                    $doctor_query = "INSERT INTO doctors (user_id, department_id, specialization, start_time, end_time) 
                                    VALUES (?, ?, ?, ?, ?)";
                    $doctor_stmt = $conn->prepare($doctor_query);
                    $doctor_stmt->bind_param("iisss", $user_id, $department_id, $specialization, $start_time, $end_time);
                    $doctor_stmt->execute();
                }
            } else {
                // If not doctor, delete any doctor record
                $conn->query("DELETE FROM doctors WHERE user_id = $user_id");
            }
            
            $conn->commit();
            $success = "User updated successfully";
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error updating user: " . $e->getMessage();
        }
    }
}

// ============================================
// HANDLE DELETE USER
// ============================================
if (isset($_GET['delete'])) {
    $user_id = intval($_GET['delete']);
    
    // Check if user has appointments
    $check_appointments = $conn->prepare("SELECT appointment_id FROM appointments WHERE doctor_id IN (SELECT doctor_id FROM doctors WHERE user_id = ?)");
    $check_appointments->bind_param("i", $user_id);
    $check_appointments->execute();
    
    if ($check_appointments->get_result()->num_rows > 0) {
        $error = "Cannot delete user with existing appointments";
    } else {
        $conn->query("DELETE FROM users WHERE user_id = $user_id");
        $success = "User deleted successfully";
    }
}

// ============================================
// HANDLE RESET PASSWORD
// ============================================
if (isset($_GET['reset_password'])) {
    $user_id = intval($_GET['reset_password']);
    $new_password = "Password123"; // Default password
    
    $reset = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
    $reset->bind_param("si", $new_password, $user_id);
    
    if ($reset->execute()) {
        $success = "Password reset to 'Password123'";
    } else {
        $error = "Error resetting password";
    }
}

// ============================================
// GET FILTERS
// ============================================
$role_filter = isset($_GET['role']) ? $_GET['role'] : 'all';
$dept_filter = isset($_GET['department']) ? intval($_GET['department']) : 0;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// ============================================
// GET USERS (ONLY DOCTORS AND STAFF - NO PATIENTS)
// ============================================
$query = "
    SELECT u.*, 
           d.doctor_id, d.department_id, d.specialization, d.start_time, d.end_time,
           dept.name as department_name
    FROM users u
    LEFT JOIN doctors d ON u.user_id = d.user_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    WHERE u.role IN ('doctor', 'receptionist')
";

$params = [];
$types = "";

if ($role_filter != 'all') {
    $query .= " AND u.role = ?";
    $params[] = $role_filter;
    $types .= "s";
}

if ($dept_filter > 0) {
    $query .= " AND d.department_id = ?";
    $params[] = $dept_filter;
    $types .= "i";
}

if (!empty($search)) {
    $query .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "sss";
}

$query .= " ORDER BY u.role, u.name";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result();

// ============================================
// GET DEPARTMENTS FOR DROPDOWN
// ============================================
$departments = $conn->query("SELECT * FROM departments ORDER BY name");

// ============================================
// GET USER FOR EDITING
// ============================================
$edit_user = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_query = "
        SELECT u.*, d.doctor_id, d.department_id, d.specialization, d.start_time, d.end_time
        FROM users u
        LEFT JOIN doctors d ON u.user_id = d.user_id
        WHERE u.user_id = ? AND u.role IN ('doctor', 'receptionist')
    ";
    $edit_stmt = $conn->prepare($edit_query);
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_user = $edit_stmt->get_result()->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management · Admin</title>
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

        /* Sidebar - Dark Theme */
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
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px 35px;
        }

        /* Header */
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

        .page-header h1 {
            font-size: 24px;
            font-weight: 700;
            color: #fff;
            margin-bottom: 5px;
        }

        .page-header p {
            color: #94a3b8;
            font-size: 0.9rem;
        }

        .btn-primary {
            background: #2CA6A4;
            color: white;
            border: none;
            border-radius: 40px;
            padding: 12px 28px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn-primary:hover {
            background: #1f7f7d;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #2d3748;
            color: #fff;
            border: 1px solid #374151;
            border-radius: 40px;
            padding: 10px 24px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-secondary:hover {
            border-color: #2CA6A4;
            color: #2CA6A4;
        }

        .btn-danger {
            background: #991b1b;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-danger:hover {
            background: #b91c1c;
        }

        /* Alerts */
        .alert {
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
        }

        .alert-success {
            background: #065f46;
            color: #d1fae5;
            border: 1px solid #10b981;
        }

        .alert-error {
            background: #991b1b;
            color: #fee2e2;
            border: 1px solid #ef4444;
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

        /* Filter Bar */
        .filter-bar {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .filter-group label {
            color: #94a3b8;
            font-size: 0.9rem;
        }

        .filter-select, .filter-input {
            background: #2d3748;
            border: 1px solid #374151;
            color: #fff;
            padding: 10px 16px;
            border-radius: 12px;
            outline: none;
            min-width: 150px;
        }

        .filter-input {
            min-width: 250px;
        }

        .filter-select:focus, .filter-input:focus {
            border-color: #2CA6A4;
        }

        /* Users Table */
        .table-container {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 20px;
            padding: 25px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 15px 10px;
            color: #94a3b8;
            font-weight: 500;
            font-size: 0.9rem;
            border-bottom: 1px solid #2d3748;
        }

        td {
            padding: 15px 10px;
            color: #e2e8f0;
            border-bottom: 1px solid #2d3748;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover td {
            background: #2d3748;
        }

        .role-badge {
            padding: 5px 12px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
        }

        .role-doctor {
            background: #065f46;
            color: #34d399;
        }

        .role-receptionist {
            background: #854d0e;
            color: #fbbf24;
        }

        .status-badge {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }

        .status-active {
            background: #10b981;
            box-shadow: 0 0 10px #10b981;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-icon {
            background: #2d3748;
            border: none;
            color: #94a3b8;
            width: 35px;
            height: 35px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-icon:hover {
            background: #2CA6A4;
            color: white;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: #1a1f2e;
            border: 1px solid #2d3748;
            border-radius: 24px;
            padding: 30px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalSlide 0.3s ease;
        }

        @keyframes modalSlide {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #2d3748;
        }

        .modal-header h2 {
            color: #fff;
            font-size: 1.5rem;
        }

        .close-btn {
            background: none;
            border: none;
            color: #94a3b8;
            font-size: 1.5rem;
            cursor: pointer;
        }

        .close-btn:hover {
            color: #fff;
        }

        /* Form */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #94a3b8;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            background: #2d3748;
            border: 1px solid #374151;
            border-radius: 12px;
            color: #fff;
            font-size: 1rem;
            transition: all 0.2s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2CA6A4;
            box-shadow: 0 0 0 3px rgba(44,166,164,0.2);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .checkbox-group input[type="checkbox"] {
            width: auto;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #2d3748;
        }

        /* Info Box */
        .info-box {
            background: #2d3748;
            border-left: 4px solid #2CA6A4;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #94a3b8;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-box i {
            color: #2CA6A4;
            font-size: 1.2rem;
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
            
            .filter-bar {
                flex-direction: column;
                align-items: stretch;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 15px;
                align-items: start;
            }
        }

        .time-inputs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .empty-state {
            text-align: center;
            padding: 50px;
            color: #94a3b8;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #2d3748;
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
            <div>
                <h1><i class="fas fa-users-cog" style="color: #2CA6A4; margin-right: 10px;"></i>User Management</h1>
                <p>Manage doctors and staff members</p>
            </div>
            <button class="btn-primary" onclick="openModal('addModal')">
                <i class="fas fa-user-plus"></i> Add New User
            </button>
        </div>

        <!-- Messages -->
        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <form method="GET" action="" style="display: flex; gap: 15px; flex-wrap: wrap; width: 100%;">
                <div class="filter-group">
                    <label>Role:</label>
                    <select name="role" class="filter-select" onchange="this.form.submit()">
                        <option value="all" <?php echo $role_filter == 'all' ? 'selected' : ''; ?>>All Roles</option>
                        <option value="doctor" <?php echo $role_filter == 'doctor' ? 'selected' : ''; ?>>Doctors Only</option>
                        <option value="receptionist" <?php echo $role_filter == 'receptionist' ? 'selected' : ''; ?>>Staff Only</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>Department:</label>
                    <select name="department" class="filter-select" onchange="this.form.submit()">
                        <option value="0">All Departments</option>
                        <?php while($dept = $departments->fetch_assoc()): ?>
                            <option value="<?php echo $dept['department_id']; ?>" <?php echo $dept_filter == $dept['department_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endwhile; ?>
                        <?php $departments->data_seek(0); ?>
                    </select>
                </div>
                
                <div class="filter-group" style="flex: 1;">
                    <input type="text" name="search" class="filter-input" placeholder="Search by name, email, or phone..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                
                <button type="submit" class="btn-secondary">
                    <i class="fas fa-search"></i> Filter
                </button>
                
                <a href="users.php" class="btn-secondary">
                    <i class="fas fa-redo"></i> Reset
                </a>
            </form>
        </div>

        <!-- Users Table -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Contact</th>
                        <th>Role</th>
                        <th>Department</th>
                        <th>Working Hours</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($users->num_rows > 0): ?>
                        <?php while($user = $users->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <div style="width: 40px; height: 40px; background: #2d3748; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #2CA6A4; font-weight: 600;">
                                            <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <strong style="color: #fff;"><?php echo htmlspecialchars($user['name']); ?></strong>
                                            <div style="color: #94a3b8; font-size: 0.8rem;">ID: <?php echo str_pad($user['user_id'], 5, '0', STR_PAD_LEFT); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div><i class="fas fa-envelope" style="color: #2CA6A4; width: 20px;"></i> <?php echo htmlspecialchars($user['email']); ?></div>
                                    <div><i class="fas fa-phone" style="color: #2CA6A4; width: 20px;"></i> <?php echo htmlspecialchars($user['phone']); ?></div>
                                </td>
                                <td>
                                    <span class="role-badge role-<?php echo $user['role']; ?>">
                                        <i class="fas fa-<?php echo $user['role'] == 'doctor' ? 'user-md' : 'user-tie'; ?>"></i>
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($user['role'] == 'doctor'): ?>
                                        <strong><?php echo htmlspecialchars($user['department_name'] ?? 'Not Assigned'); ?></strong>
                                        <div style="color: #94a3b8; font-size: 0.8rem;"><?php echo htmlspecialchars($user['specialization']); ?></div>
                                    <?php else: ?>
                                        <span style="color: #94a3b8;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user['role'] == 'doctor' && $user['start_time']): ?>
                                        <span style="color: #2CA6A4;"><?php echo date('h:i A', strtotime($user['start_time'])); ?></span> - 
                                        <span style="color: #2CA6A4;"><?php echo date('h:i A', strtotime($user['end_time'])); ?></span>
                                    <?php else: ?>
                                        <span style="color: #94a3b8;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="?edit=<?php echo $user['user_id']; ?>" class="btn-icon" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="?reset_password=<?php echo $user['user_id']; ?>" class="btn-icon" title="Reset Password" 
                                           onclick="return confirm('Reset password to default?')">
                                            <i class="fas fa-key"></i>
                                        </a>
                                        <a href="?delete=<?php echo $user['user_id']; ?>" class="btn-icon" title="Delete" 
                                           onclick="return confirm('Are you sure? This cannot be undone.')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty-state">
                                <i class="fas fa-users-slash"></i>
                                <h3>No Users Found</h3>
                                <p>No doctors or staff members match your criteria</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Add User Modal -->
        <div id="addModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2><i class="fas fa-user-plus" style="color: #2CA6A4; margin-right: 10px;"></i> Add New User</h2>
                    <button class="close-btn" onclick="closeModal('addModal')">&times;</button>
                </div>
                
                <form method="POST" action="">
                    <input type="hidden" name="add_user" value="1">
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Note:</strong> Passwords are stored as plain text. Default password will be what you enter.
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" required placeholder="Enter full name">
                        </div>
                        
                        <div class="form-group">
                            <label>Role</label>
                            <select name="role" id="roleSelect" required onchange="toggleDoctorFields()">
                                <option value="doctor">Doctor</option>
                                <option value="receptionist">Receptionist</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Phone</label>
                            <input type="tel" name="phone" required placeholder="+235 XX XX XX XX">
                        </div>
                        
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" required placeholder="email@example.com">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Password</label>
                        <input type="text" name="password" required placeholder="Enter password (plain text)" value="Password123">
                    </div>
                    
                    <!-- Doctor-specific fields -->
                    <div id="doctorFields">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Department</label>
                                <select name="department_id">
                                    <option value="">Select Department</option>
                                    <?php while($dept = $departments->fetch_assoc()): ?>
                                        <option value="<?php echo $dept['department_id']; ?>">
                                            <?php echo htmlspecialchars($dept['name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Specialization</label>
                                <input type="text" name="specialization" placeholder="e.g., Cardiologist">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Start Time</label>
                                <input type="time" name="start_time" value="09:00">
                            </div>
                            
                            <div class="form-group">
                                <label>End Time</label>
                                <input type="time" name="end_time" value="17:00">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal('addModal')">Cancel</button>
                        <button type="submit" class="btn-primary">Add User</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Edit User Modal -->
        <?php if ($edit_user): ?>
        <div id="editModal" class="modal active">
            <div class="modal-content">
                <div class="modal-header">
                    <h2><i class="fas fa-user-edit" style="color: #2CA6A4; margin-right: 10px;"></i> Edit User</h2>
                    <a href="users.php" class="close-btn">&times;</a>
                </div>
                
                <form method="POST" action="">
                    <input type="hidden" name="edit_user" value="1">
                    <input type="hidden" name="user_id" value="<?php echo $edit_user['user_id']; ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($edit_user['name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Role</label>
                            <select name="role" id="editRoleSelect" required onchange="toggleEditDoctorFields()">
                                <option value="doctor" <?php echo $edit_user['role'] == 'doctor' ? 'selected' : ''; ?>>Doctor</option>
                                <option value="receptionist" <?php echo $edit_user['role'] == 'receptionist' ? 'selected' : ''; ?>>Receptionist</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Phone</label>
                            <input type="tel" name="phone" value="<?php echo htmlspecialchars($edit_user['phone']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($edit_user['email']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" name="is_active" id="is_active" checked>
                        <label for="is_active">Account Active</label>
                    </div>
                    
                    <!-- Doctor-specific fields -->
                    <div id="editDoctorFields" style="<?php echo $edit_user['role'] != 'doctor' ? 'display: none;' : ''; ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Department</label>
                                <select name="department_id">
                                    <option value="">Select Department</option>
                                    <?php 
                                    $departments->data_seek(0);
                                    while($dept = $departments->fetch_assoc()): 
                                    ?>
                                        <option value="<?php echo $dept['department_id']; ?>"
                                            <?php echo ($edit_user['department_id'] == $dept['department_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($dept['name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Specialization</label>
                                <input type="text" name="specialization" value="<?php echo htmlspecialchars($edit_user['specialization']); ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Start Time</label>
                                <input type="time" name="start_time" value="<?php echo $edit_user['start_time']; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>End Time</label>
                                <input type="time" name="end_time" value="<?php echo $edit_user['end_time']; ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="info-box" style="margin-top: 20px;">
                        <i class="fas fa-key"></i>
                        <div>
                            <strong>Password:</strong> Leave blank to keep current password. 
                            <a href="?reset_password=<?php echo $edit_user['user_id']; ?>" style="color: #2CA6A4;">Click here to reset</a>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="users.php" class="btn-secondary">Cancel</a>
                        <button type="submit" class="btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <script>
        // Toggle doctor fields in add modal
        function toggleDoctorFields() {
            const role = document.getElementById('roleSelect').value;
            const doctorFields = document.getElementById('doctorFields');
            
            if (role === 'doctor') {
                doctorFields.style.display = 'block';
            } else {
                doctorFields.style.display = 'none';
            }
        }
        
        // Toggle doctor fields in edit modal
        function toggleEditDoctorFields() {
            const role = document.getElementById('editRoleSelect').value;
            const doctorFields = document.getElementById('editDoctorFields');
            
            if (role === 'doctor') {
                doctorFields.style.display = 'block';
            } else {
                doctorFields.style.display = 'none';
            }
        }
        
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        }
        
        // Initialize doctor fields on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleDoctorFields();
        });
    </script>
</body>
</html>