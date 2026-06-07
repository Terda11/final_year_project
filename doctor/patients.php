<?php
// doctor/patients.php
require_once 'header.php';

// Get doctor_id from session
$doctor_id = $_SESSION['doctor_id'];

// Get search parameter
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query to get doctor's patients
$patients_query = "
    SELECT DISTINCT 
        p.patient_id,
        u.name,
        u.phone,
        u.email,
        p.age,
        p.gender,
        p.address,
        p.created_at as registered_date,
        (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id AND doctor_id = ?) as total_visits,
        (SELECT MAX(appointment_time) FROM appointments WHERE patient_id = p.patient_id AND doctor_id = ?) as last_visit,
        (SELECT status FROM appointments WHERE patient_id = p.patient_id AND doctor_id = ? ORDER BY appointment_time DESC LIMIT 1) as last_status
    FROM patients p
    JOIN users u ON p.user_id = u.user_id
    JOIN appointments a ON p.patient_id = a.patient_id
    WHERE a.doctor_id = ?
";

$params = [$doctor_id, $doctor_id, $doctor_id, $doctor_id];
$types = "iiii";

if (!empty($search)) {
    $patients_query .= " AND (u.name LIKE ? OR u.phone LIKE ? OR u.email LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

$patients_query .= " ORDER BY last_visit DESC";

$stmt = $conn->prepare($patients_query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$patients = $stmt->get_result();

$total_patients = $patients->num_rows;
?>

<?php require_once 'sidebar.php'; ?>

<div class="main-content">
    <div class="top-header">
        <div class="header-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title">My Patients</span>
        </div>
        
        <div class="header-right">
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

    <div class="content">
        <!-- Search Bar -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <form method="GET" action="">
                <div style="display: flex; gap: 1rem; align-items: flex-end;">
                    <div style="flex: 1;">
                        <label style="color: var(--text-secondary); font-size: 0.8rem;">Search Patients</label>
                        <input type="text" name="search" placeholder="Search by name, phone or email..." 
                               value="<?php echo htmlspecialchars($search); ?>"
                               style="width: 100%; padding: 0.8rem; background: #334155; border: 1px solid var(--card-border); border-radius: 8px; color: var(--text-primary);">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Search
                        </button>
                        <?php if (!empty($search)): ?>
                        <a href="patients.php" class="btn btn-outline">
                            <i class="fas fa-undo"></i> Reset
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <!-- Patients List -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-users"></i> My Patients</h3>
                <span class="badge" style="background: var(--primary);"><?php echo $total_patients; ?> patients</span>
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Contact</th>
                            <th>Age/Gender</th>
                            <th>Total Visits</th>
                            <th>Last Visit</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total_patients > 0): ?>
                            <?php while($patient = $patients->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 0.8rem;">
                                        <div style="width: 40px; height: 40px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600;">
                                            <?php echo strtoupper(substr($patient['name'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <div style="color: var(--text-primary); font-weight: 500;"><?php echo htmlspecialchars($patient['name']); ?></div>
                                            <div style="color: var(--text-secondary); font-size: 0.8rem;">ID: P-<?php echo str_pad($patient['patient_id'], 4, '0', STR_PAD_LEFT); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="color: var(--text-primary);"><?php echo htmlspecialchars($patient['phone']); ?></div>
                                    <div style="color: var(--text-secondary); font-size: 0.8rem;"><?php echo htmlspecialchars($patient['email']); ?></div>
                                </td>
                                <td>
                                    <?php echo $patient['age']; ?> years<br>
                                    <span style="color: var(--text-secondary);"><?php echo $patient['gender']; ?></span>
                                </td>
                                <td>
                                    <span class="badge" style="background: var(--primary);">
                                        <?php echo $patient['total_visits']; ?> visits
                                    </span>
                                </td>
                                <td>
                                    <?php if ($patient['last_visit']): ?>
                                        <?php echo date('M d, Y', strtotime($patient['last_visit'])); ?>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">No visits</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($patient['last_status'] == 'Completed'): ?>
                                        <span class="badge badge-completed">Completed</span>
                                    <?php elseif ($patient['last_status'] == 'Confirmed'): ?>
                                        <span class="badge badge-confirmed">Upcoming</span>
                                    <?php else: ?>
                                        <span class="badge badge-waiting"><?php echo $patient['last_status'] ?? 'Pending'; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 0.5rem;">
                                        <a href="patient_details.php?patient_id=<?php echo $patient['patient_id']; ?>" class="btn btn-primary btn-sm">
                                            <i class="fas fa-eye"></i> View Details
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-users" style="font-size: 3rem; color: var(--text-muted); margin-bottom: 1rem;"></i>
                                    <p style="color: var(--text-secondary);">No patients found</p>
                                    <?php if (!empty($search)): ?>
                                    <a href="patients.php" class="btn btn-outline" style="margin-top: 1rem;">Clear Search</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
.badge-completed { background: rgba(16, 185, 129, 0.2); color: #10b981; }
.badge-confirmed { background: rgba(59, 130, 246, 0.2); color: #3b82f6; }
.badge-waiting { background: rgba(245, 158, 11, 0.2); color: #f59e0b; }
</style>

<script>
function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    if (sidebar && mainContent) {
        if (sidebar.style.left === '-280px') {
            sidebar.style.left = '0';
            mainContent.style.marginLeft = '280px';
        } else {
            sidebar.style.left = '-280px';
            mainContent.style.marginLeft = '0';
        }
    }
}
</script>

</body>
</html>

<?php $conn->close(); ?>