<?php
// patient/header.php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Now you can safely use $_SESSION
$user_id = $_SESSION['user_id'] ?? null;

// Make sure $conn exists
include "../config/database.php"; // $conn should be defined in this file

if (!$conn) {
    die("Database connection not established.");
}

// Ensure user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// ----------------------------
// Get patient details safely
// ----------------------------
$patient = [];
$stmt = $conn->prepare("
    SELECT u.name, u.phone, u.email, p.age, p.gender, p.address 
    FROM users u 
    JOIN patients p ON u.user_id = p.user_id 
    WHERE u.user_id = ?
");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $patient = $result->fetch_assoc();
    }
    $stmt->close();
} else {
    die("Prepare failed for patient details: " . $conn->error);
}

// ----------------------------
// Get unread notifications count
// ----------------------------
$notification_count = 0;
if (isset($_SESSION['patient_id'])) {
    $notif_stmt = $conn->prepare("
        SELECT COUNT(*) as total 
        FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    if ($notif_stmt) {
        $notif_stmt->bind_param("i", $_SESSION['user_id']);
        $notif_stmt->execute();
        $notif_result = $notif_stmt->get_result();
        if ($notif_result) {
            $notif_row = $notif_result->fetch_assoc();
            $notification_count = $notif_row['total'];
        }
        $notif_stmt->close();
    } else {
        $notification_count = 0; // fallback
    }
}

// ----------------------------
// Get current greeting
// ----------------------------
$hour = date('G');
if ($hour < 12) {
    $greeting = "Good Morning";
} elseif ($hour < 17) {
    $greeting = "Good Afternoon";
} else {
    $greeting = "Good Evening";
}
?>
<header class="top-header">
    <div class="header-left">
        <div class="welcome-text">
            <h1><?php echo $greeting; ?>, <?php echo htmlspecialchars($_SESSION['name']); ?></h1>
            <p><?php echo date('l, F j, Y'); ?></p>
        </div>
    </div>
    
    <div class="header-right">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" placeholder="Search appointments, records...">
        </div>
        
        <div class="notification-icon" onclick="toggleNotifications()">
            <i class="far fa-bell"></i>
            <?php if ($notification_count > 0): ?>
                <span class="notification-badge"><?php echo $notification_count; ?></span>
            <?php endif; ?>
        </div>
        
        <!-- Notification Dropdown -->
        <div class="notification-dropdown" id="notificationDropdown">
            <div class="dropdown-header">
                <h4>Notifications</h4>
                <a href="#">Mark all as read</a>
            </div>
            <div class="dropdown-body">
<?php
// Ensure $conn exists
if (!$conn) {
    echo '<div class="no-notifications"><p>Database not connected</p></div>';
} else {
    // Fetch recent notifications safely
    $notif_details_query = "SELECT * FROM notifications 
                            WHERE user_id = ? 
                            ORDER BY created_at DESC LIMIT 5";
    $notif_details_stmt = $conn->prepare($notif_details_query);

    if ($notif_details_stmt) {
        $notif_details_stmt->bind_param("i", $_SESSION['user_id']);
        $notif_details_stmt->execute();
        $notif_details_result = $notif_details_stmt->get_result();

        if ($notif_details_result && $notif_details_result->num_rows > 0) {
            while ($notif = $notif_details_result->fetch_assoc()) {
                ?>
                <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>">
                    <i class="fas fa-<?php echo $notif['icon'] ?? 'info-circle'; ?>"></i>
                    <div class="notif-content">
                        <p><?php echo htmlspecialchars($notif['message']); ?></p>
                        <span class="notif-time"><?php echo timeAgo($notif['created_at']); ?></span>
                    </div>
                </div>
                <?php
            }
        } else {
            ?>
            <div class="no-notifications">
                <i class="far fa-bell-slash"></i>
                <p>No notifications</p>
            </div>
            <?php
        }
        $notif_details_stmt->close();
    } else {
        // Prepare failed
        echo '<div class="no-notifications"><p>Could not load notifications</p></div>';
    }
}
?>
</div>
            <div class="dropdown-footer">
                <a href="notifications.php">View All</a>
            </div>
        </div>
    </div>
</header>

<style>
.top-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    background: transparent;
    position: relative;
}

.welcome-text h1 {
    font-size: 28px;
    font-weight: 700;
    color: var(--dark-text);
    margin-bottom: 5px;
}

.welcome-text p {
    color: var(--gray-text);
    font-size: 0.95rem;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 20px;
    position: relative;
}

.search-box {
    display: flex;
    align-items: center;
    background: var(--card-white);
    border-radius: 40px;
    padding: 10px 20px;
    gap: 12px;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border-light);
    width: 300px;
}

.search-box i {
    color: var(--gray-text);
    font-size: 1rem;
}

.search-box input {
    border: none;
    outline: none;
    background: transparent;
    width: 100%;
    font-size: 0.95rem;
}

.search-box input::placeholder {
    color: var(--gray-text);
}

.notification-icon {
    position: relative;
    cursor: pointer;
    width: 45px;
    height: 45px;
    background: var(--card-white);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border-light);
    transition: var(--transition);
}

.notification-icon:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
}

.notification-icon i {
    font-size: 1.2rem;
    color: var(--gray-text);
}

.notification-badge {
    position: absolute;
    top: -5px;
    right: -5px;
    background: var(--primary-teal);
    color: white;
    font-size: 0.7rem;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    border: 2px solid var(--card-white);
}

.notification-dropdown {
    position: absolute;
    top: 60px;
    right: 0;
    width: 350px;
    background: var(--card-white);
    border-radius: 16px;
    box-shadow: var(--shadow-md);
    border: 1px solid var(--border-light);
    z-index: 1000;
    display: none;
}

.notification-dropdown.show {
    display: block;
    animation: slideDown 0.3s ease;
}

.dropdown-header {
    padding: 15px 20px;
    border-bottom: 1px solid var(--border-light);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.dropdown-header h4 {
    font-size: 1rem;
    font-weight: 600;
}

.dropdown-header a {
    color: var(--primary-teal);
    font-size: 0.8rem;
    text-decoration: none;
}

.dropdown-body {
    max-height: 300px;
    overflow-y: auto;
}

.notification-item {
    padding: 12px 20px;
    display: flex;
    gap: 12px;
    align-items: start;
    border-bottom: 1px solid var(--border-light);
    transition: var(--transition);
    cursor: pointer;
}

.notification-item:hover {
    background: var(--light-bg);
}

.notification-item.unread {
    background: #F0F9FF;
}

.notification-item i {
    color: var(--primary-teal);
    font-size: 1.1rem;
    margin-top: 2px;
}

.notif-content p {
    font-size: 0.9rem;
    margin-bottom: 4px;
    color: var(--dark-text);
}

.notif-time {
    font-size: 0.7rem;
    color: var(--gray-text);
}

.no-notifications {
    padding: 30px;
    text-align: center;
    color: var(--gray-text);
}

.no-notifications i {
    font-size: 2rem;
    margin-bottom: 10px;
    opacity: 0.5;
}

.dropdown-footer {
    padding: 12px 20px;
    border-top: 1px solid var(--border-light);
    text-align: center;
}

.dropdown-footer a {
    color: var(--primary-teal);
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 500;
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

@media (max-width: 768px) {
    .search-box {
        width: 200px;
    }
    
    .notification-dropdown {
        width: 300px;
        right: -100px;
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
    
    if (!icon.contains(event.target) && !dropdown.contains(event.target)) {
        dropdown.classList.remove('show');
    }
});
</script>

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
        return date('M j, Y', $time);
    }
}
?>