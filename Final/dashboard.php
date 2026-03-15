<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}
$user_id = $_SESSION['user_id'];
$sql = "SELECT u.*, r.role_name, d.department_name 
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        LEFT JOIN departments d ON u.department_id = d.department_id 
        WHERE u.user_id = $user_id";

$result = $conn->query($sql);
$user = $result->fetch_assoc();


$stats = [
    'total_computers' => 0,
    'available_computers' => 0,
    'maintenance_computers' => 0,
    'damaged_computers' => 0
];

try {
    $sql = "SELECT COUNT(*) as total FROM computers";
    $result = $conn->query($sql);
    if ($result) {
        $stats['total_computers'] = $result->fetch_assoc()['total'];
    }
    

    $sql = "SELECT COUNT(*) as available FROM computers WHERE status = 'online'";
    $result = $conn->query($sql);
    if ($result) {
        $stats['available_computers'] = $result->fetch_assoc()['available'];
    }
    

    $sql = "SELECT COUNT(*) as maintenance FROM computers WHERE status = 'maintenance'";
    $result = $conn->query($sql);
    if ($result) {
        $stats['maintenance_computers'] = $result->fetch_assoc()['maintenance'];
    }
    

    $sql = "SELECT COUNT(*) as damaged FROM computers WHERE status = 'offline'";
    $result = $conn->query($sql);
    if ($result) {
        $stats['damaged_computers'] = $result->fetch_assoc()['damaged'];
    }
} catch (Exception $e) {

    error_log("Dashboard stats error: " . $e->getMessage());
}

$recent_activity = [];
try {
    $sql = "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as user_name 
            FROM activity_logs a 
            LEFT JOIN users u ON a.user_id = u.user_id 
            ORDER BY created_at DESC LIMIT 5";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $recent_activity[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Recent activity error: " . $e->getMessage());
}


$pending_tickets = [];
try {
    $sql = "SELECT mt.*, c.computer_name, c.ip_address 
            FROM maintenance_tickets mt 
            LEFT JOIN computers c ON mt.computer_id = c.computer_id 
            WHERE mt.status = 'pending' 
            ORDER BY mt.priority DESC, mt.reported_date DESC LIMIT 5";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pending_tickets[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Pending tickets error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - School Computer Laboratory Inventory System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/dash.css">
</head>
<body>
    <div class="app">
        <aside class="sidebar">
            <div class="logo">
                <i class="fas fa-laptop-code"></i> <span>LAB SYS</span>
            </div>
            <ul class="menu">
                <li class="active"><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="pc-overview.php"><i class="fas fa-desktop"></i> PC Overview</a></li>
                <li><a href="maintenance.php"><i class="fas fa-tools"></i> Maintenance Records</a></li>
                <li><a href="report.php"><i class="fas fa-clipboard-check"></i> Report Records</a></li>
                <li><a href="profile.php"><i class="fas fa-user-cog"></i> Profile Settings</a></li>
                <?php if ($user['role_name'] === 'Administrator' || $user['role_name'] === 'Dean'): ?>
                <li class="dean-option"><a href="team.php"><i class="fas fa-users-cog"></i> Team Management <span class="role-badge">Admin</span></a></li>
                <?php endif; ?>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>

        <main class="main">
            <header class="topbar">
                <h2>School Computer Laboratory Inventory System</h2>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)); ?></div>
                    <div class="user-details">
                        <div class="user-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($user['role_name']); ?></div>
                    </div>
                </div>
            </header>

            <h1 class="page-title">Dashboard Overview</h1>

            <section class="cards">
                <div class="card blue">
                    <p class="card-title">Total Computers in Labs</p>
                    <p class="card-value"><?php echo $stats['total_computers']; ?></p>
                    <p class="card-info">Across all computer labs</p>
                </div>
                <div class="card green">
                    <p class="card-title">Available & Working</p>
                    <p class="card-value"><?php echo $stats['available_computers']; ?></p>
                    <p class="card-info">Ready for student use</p>
                </div>
                <div class="card orange">
                    <p class="card-title">Under Maintenance</p>
                    <p class="card-value"><?php echo $stats['maintenance_computers']; ?></p>
                    <p class="card-info">Being repaired/checked</p>
                </div>
                <div class="card red">
                    <p class="card-title">Damaged Computers</p>
                    <p class="card-value"><?php echo $stats['damaged_computers']; ?></p>
                    <p class="card-info">Awaiting replacement</p>
                </div>
            </section>

            <section class="quick-actions">
                <h2 class="section-title"><i class="fas fa-bolt"></i> Quick Actions</h2>
                <div class="actions-grid">
                    <div class="action-btn" onclick="location.href='inventory.php?action=add'">
                        <div class="action-icon">
                            <i class="fas fa-plus-circle"></i>
                        </div>
                        <h3>Add Components</h3>
                        <p>Add new hardware components to the inventory</p>
                    </div>
                    <div class="action-btn" onclick="location.href='inventory.php?action=adjust'">
                        <div class="action-icon">
                            <i class="fas fa-minus-circle"></i>
                        </div>
                        <h3>Remove Stock</h3>
                        <p>Update inventory when components are removed</p>
                    </div>
                    <div class="action-btn" onclick="location.href='maintenance.php?action=add'">
                        <div class="action-icon">
                            <i class="fas fa-clipboard-list"></i>
                        </div>
                        <h3>Maintenance Record</h3>
                        <p>Log maintenance activities and repairs</p>
                    </div>
                    <div class="action-btn" onclick="location.href='report.php'">
                        <div class="action-icon">
                            <i class="fas fa-file-export"></i>
                        </div>
                        <h3>Generate Report</h3>
                        <p>Create and export inventory reports</p>
                    </div>
                </div>
            </section>

            <section class="table-box">
                <h2><i class="fas fa-history"></i> Recent Activity</h2>
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Activity Type</th>
                            <th>Description</th>
                            <th>Date & Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_activity)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 30px; color: #666;">
                                <i class="fas fa-info-circle"></i> No recent activity
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($recent_activity as $activity): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($activity['user_name'] ?? 'System'); ?></td>
                                <td><?php echo htmlspecialchars(ucfirst($activity['activity_type'])); ?></td>
                                <td><?php echo htmlspecialchars($activity['description']); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($activity['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <section class="table-box">
                <h2><i class="fas fa-exclamation-circle"></i> Pending Maintenance Requests</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Ticket #</th>
                            <th>Computer</th>
                            <th>Issue Description</th>
                            <th>Priority</th>
                            <th>Request Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pending_tickets)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px; color: #666;">
                                <i class="fas fa-check-circle"></i> No pending maintenance requests
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($pending_tickets as $ticket): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($ticket['ticket_number']); ?></td>
                                <td><?php echo htmlspecialchars($ticket['computer_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($ticket['title']); ?></td>
                                <td>
                                    <?php 
                                    $priority_class = '';
                                    switch ($ticket['priority']) {
                                        case 'critical': $priority_class = 'critical'; break;
                                        case 'high': $priority_class = 'high'; break;
                                        case 'medium': $priority_class = 'medium'; break;
                                        default: $priority_class = 'low';
                                    }
                                    echo '<span class="priority ' . $priority_class . '">' . ucfirst($ticket['priority']) . '</span>';
                                    ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($ticket['reported_date'])); ?></td>
                                <td><span class="status pending">Pending</span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <footer class="footer">
                <p>School Computer Laboratory Inventory System &copy; <?php echo date('Y'); ?> | Last Updated: <span id="current-date"><?php echo date('M d, Y'); ?></span></p>
            </footer>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            const options = { year: 'numeric', month: 'short', day: 'numeric' };
            const dateString = now.toLocaleDateString('en-US', options);
            const dateElement = document.getElementById('current-date');
            if (dateElement) {
                dateElement.textContent = dateString;
            }
            
            const menuItems = document.querySelectorAll('.menu li');
            menuItems.forEach(item => {
                item.addEventListener('click', function(e) {
                    if (!this.querySelector('.fa-sign-out-alt')) {
                        menuItems.forEach(i => i.classList.remove('active'));
                        this.classList.add('active');
                    }
                });
            });
        });
    </script>
</body>
</html>