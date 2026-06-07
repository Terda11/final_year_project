<?php
// admin/header.php
$page_title = $page_title ?? 'Dashboard';

// Get notifications
$notifications = [];

// Pending appointments
$pending = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE status = 'Pending'")->fetch_assoc()['total'];
if ($pending > 0) {
    $notifications[] = [
        'icon' => 'calendar-alt',
        'message' => "$pending pending appointments",
        'link' => 'appointments.php?status=pending'
    ];
}

// Waiting queue
$waiting = $conn->query("SELECT COUNT(*) as total FROM queues WHERE status = 'Waiting'")->fetch_assoc()['total'];
if ($waiting > 0) {
    $notifications[] = [
        'icon' => 'clock',
        'message' => "$waiting patients in queue",
        'link' => 'appointments.php'
    ];
}

// New patients today
$new_patients = $conn->query("SELECT COUNT(*) as total FROM patients WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['total'];
if ($new_patients > 0) {
    $notifications[] = [
        'icon' => 'user-plus',
        'message' => "$new_patients new patients today",
        'link' => 'patients.php?filter=today'
    ];
}
?>
<header class="admin-header">
    <div class="header-left">
        <h1><?php echo $page_title; ?></h1>
        <p><?php echo date('l, F j, Y'); ?></p>
    </div>
    
    <div class="header-right">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" placeholder="Search patients, doctors...">
        </div>
        
        <div class="notification-icon" onclick="toggleNotifications()">
            <i class="fas fa-bell"></i>
            <?php if (count($notifications) > 0): ?>
                <span class="badge"><?php echo count($notifications); ?></span>
            <?php endif; ?>
            
            <div class="notification-dropdown" id="notificationDropdown">
                <?php if (count($notifications) > 0): ?>
                    <?php foreach($notifications as $notif): ?>
                        <a href="<?php echo $notif['link']; ?>" class="dropdown-item">
                            <i class="fas fa-<?php echo $notif['icon']; ?>"></i>
                            <?php echo $notif['message']; ?>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dropdown-item" style="color: #94a3b8;">
                        <i class="fas fa-check-circle"></i> No notifications
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<style>
.notification-icon {
    position: relative;
    cursor: pointer;
}

.notification-dropdown {
    position: absolute;
    top: 50px;
    right: 0;
    width: 280px;
    background: #1a1f2e;
    border: 1px solid #2d3748;
    border-radius: 12px;
    padding: 10px;
    display: none;
    z-index: 1000;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
}

.notification-dropdown.show {
    display: block;
    animation: slideDown 0.2s ease;
}

.dropdown-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    color: #e2e8f0;
    text-decoration: none;
    border-radius: 8px;
    transition: all 0.2s;
}

.dropdown-item:hover {
    background: #2d3748;
}

.dropdown-item i {
    color: #2CA6A4;
    width: 20px;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>

<script>
function toggleNotifications() {
    document.getElementById('notificationDropdown').classList.toggle('show');
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notificationDropdown');
    const icon = document.querySelector('.notification-icon');
    
    if (icon && !icon.contains(event.target) && dropdown && !dropdown.contains(event.target)) {
        dropdown.classList.remove('show');
    }
});
</script>