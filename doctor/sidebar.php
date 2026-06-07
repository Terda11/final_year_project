<?php
// doctor/sidebar.php
// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!-- Sidebar -->
<div class="sidebar" id="sidebar">
    <style>
        .sidebar {
            width: 280px;
            background: var(--card-bg);
            border-right: 1px solid var(--card-border);
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 200;
        }

        .sidebar.closed {
            transform: translateX(-100%);
        }

        .sidebar-header {
            padding: 2rem 1.5rem;
            border-bottom: 1px solid var(--card-border);
            text-align: center;
        }

        .sidebar-logo {
            width: 60px;
            height: 60px;
            background: var(--primary);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 2rem;
            color: white;
            box-shadow: var(--glow);
        }

        .sidebar-header h2 {
            color: var(--text-primary);
            font-size: 1.1rem;
            margin-bottom: 0.3rem;
        }

        .sidebar-header p {
            color: var(--text-secondary);
            font-size: 0.8rem;
        }

        .sidebar-menu {
            padding: 2rem 1rem;
        }

        .menu-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            color: var(--text-secondary);
            text-decoration: none;
            border-radius: 12px;
            transition: all 0.3s;
            margin-bottom: 0.5rem;
        }

        .menu-item i {
            width: 24px;
            font-size: 1.2rem;
        }

        .menu-item:hover {
            background: #334155;
            color: var(--primary);
        }

        .menu-item.active {
            background: rgba(44, 166, 164, 0.1);
            color: var(--primary);
            border-left: 3px solid var(--primary);
        }

        .menu-item.logout {
            margin-top: 2rem;
            border-top: 1px solid var(--card-border);
            padding-top: 2rem;
        }

        .menu-item.logout:hover {
            color: var(--error);
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 150;
        }

        .sidebar-overlay.active {
            display: block;
        }

        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
        }
    </style>

    <div class="sidebar-header">
        <div class="sidebar-logo">
            <i class="fas fa-user-md"></i>
        </div>
        <h2>Dr. <?php echo htmlspecialchars($doctor_name); ?></h2>
        <p>Medical Practitioner</p>
    </div>

    <div class="sidebar-menu">
        <a href="dashboard.php" class="menu-item <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-home"></i>
            <span>Dashboard</span>
        </a>
        <a href="appointments.php" class="menu-item <?php echo $current_page == 'appointments.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            <span>Appointments</span>
        </a>
        <a href="queue.php" class="menu-item <?php echo $current_page == 'queue.php' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i>
            <span>Live Queue</span>
        </a>
        <a href="patients.php" class="menu-item <?php echo $current_page == 'patients.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-injured"></i>
            <span>My Patients</span>
        </a>
        
        <a href="schedule.php" class="menu-item <?php echo $current_page == 'schedule.php' ? 'active' : ''; ?>">
            <i class="fas fa-clock"></i>
            <span>My Schedule</span>
        </a>
        <a href="reports.php" class="menu-item <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>">
            <i class="fas fa-chart-bar"></i>
            <span>Reports</span>
        </a>
        <a href="profile.php" class="menu-item <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-circle"></i>
            <span>Profile</span>
        </a>
        <a href="notifications.php" class="menu-item <?php echo $current_page == 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            <span>Notifications</span>
            <?php if ($unread_count > 0): ?>
                <span class="badge" style="background: var(--error); color: white; margin-left: auto;"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="../logout.php" class="menu-item logout">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
    </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}
</script>