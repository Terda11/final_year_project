<?php
// admin/sidebar.php
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="logo-area">
            <div class="logo-icon">
                <i class="fas fa-hospital-user"></i>
            </div>
            <div class="logo-text">
                <h2>Hôpital de la Renaissance</h2>
                <span>Admin Panel</span>
            </div>
        </div>
    </div>
    
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-item <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>">
            <i class="fas fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
        
        <a href="patients.php" class="nav-item <?php echo ($current_page == 'patients.php') ? 'active' : ''; ?>">
            <i class="fas fa-users"></i>
            <span>Patients</span>
        </a>
        
        <a href="doctors.php" class="nav-item <?php echo ($current_page == 'doctors.php') ? 'active' : ''; ?>">
            <i class="fas fa-user-md"></i>
            <span>Doctors</span>
        </a>
        
        <a href="departments.php" class="nav-item <?php echo ($current_page == 'departments.php') ? 'active' : ''; ?>">
            <i class="fas fa-building"></i>
            <span>Departments</span>
        </a>
        
        <a href="appointments.php" class="nav-item <?php echo ($current_page == 'appointments.php') ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            <span>Appointments</span>
        </a>
        
        
        <a href="reports.php" class="nav-item <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>">
            <i class="fas fa-chart-bar"></i>
            <span>Reports</span>
        </a>
        
        <a href="settings.php" class="nav-item <?php echo ($current_page == 'settings.php') ? 'active' : ''; ?>">
            <i class="fas fa-cog"></i>
            <span>Settings</span>
        </a>

        <a href="users.php" class="nav-item <?php echo ($current_page == 'users.php') ? 'active' : ''; ?>">
            <i class="fas fa-cog"></i>
            <span>User management</span>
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
                <p class="user-role">Administrator</p>
            </div>
        </div>
        
        <a href="../logout.php" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
    </div>
</aside>