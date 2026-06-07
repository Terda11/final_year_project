<?php
// patient/sidebar.php
// Check if user is logged in and is a patient
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../index.php");
    exit();
}

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>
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
        <a href="dashboard.php" class="nav-item <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>">
            <i class="fas fa-home"></i>
            <span>Dashboard</span>
        </a>
        
        <a href="appointments.php" class="nav-item <?php echo ($current_page == 'appointments.php') ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            <span>Appointments</span>
            <?php
            // Get upcoming appointments count
            if (isset($_SESSION['patient_id'])) {
                $count_query = "SELECT COUNT(*) as total FROM appointments 
                               WHERE patient_id = ? AND status = 'Confirmed' 
                               AND appointment_time > NOW()";
                $count_stmt = $conn->prepare($count_query);
                $count_stmt->bind_param("i", $_SESSION['patient_id']);
                $count_stmt->execute();
                $count_result = $count_stmt->get_result();
                $count_row = $count_result->fetch_assoc();
                if ($count_row['total'] > 0) {
                    echo '<span class="nav-badge">' . $count_row['total'] . '</span>';
                }
            }
            ?>
        </a>
        
        <a href="queue-status.php" class="nav-item <?php echo ($current_page == 'queue-status.php') ? 'active' : ''; ?>">
            <i class="fas fa-clock"></i>
            <span>Queue Status</span>
        </a>
        
        <a href="medical-records.php" class="nav-item <?php echo ($current_page == 'medical-records.php') ? 'active' : ''; ?>">
            <i class="fas fa-file-medical"></i>
            <span>Medical Records</span>
        </a>
        
        <a href="profile.php" class="nav-item <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>">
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

<style>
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

.nav-badge {
    background: var(--primary-teal);
    color: white;
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: 20px;
    margin-left: auto;
}
</style>