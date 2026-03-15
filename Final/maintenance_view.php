<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$ticket_id = $_GET['id'] ?? 0;

if ($ticket_id <= 0) {
    $_SESSION['error'] = "Invalid ticket ID";
    header("Location: maintenance.php");
    exit();
}


$sql = "SELECT mt.*, c.computer_name, c.ip_address, com.component_name,
               CONCAT(u.first_name, ' ', u.last_name) as reporter_name,
               CONCAT(au.first_name, ' ', au.last_name) as assigned_name,
               r.role_name as reporter_role, ar.role_name as assigned_role
        FROM maintenance_tickets mt
        LEFT JOIN computers c ON mt.computer_id = c.computer_id
        LEFT JOIN components com ON mt.component_id = com.component_id
        LEFT JOIN users u ON mt.reported_by = u.user_id
        LEFT JOIN users au ON mt.assigned_to = au.user_id
        LEFT JOIN roles r ON u.role_id = r.role_id
        LEFT JOIN roles ar ON au.role_id = ar.role_id
        WHERE mt.ticket_id = $ticket_id";

$result = $conn->query($sql);
$ticket = $result->fetch_assoc();

if (!$ticket) {
    $_SESSION['error'] = "Ticket not found";
    header("Location: maintenance.php");
    exit();
}


$sql = "SELECT mu.*, CONCAT(u.first_name, ' ', u.last_name) as updater_name
        FROM maintenance_updates mu
        LEFT JOIN users u ON mu.updated_by = u.user_id
        WHERE mu.ticket_id = $ticket_id
        ORDER BY mu.created_at DESC";
$updates_result = $conn->query($sql);
$updates = [];
while ($row = $updates_result->fetch_assoc()) {
    $updates[] = $row;
}

$sql = "SELECT u.*, r.role_name, d.department_name 
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        LEFT JOIN departments d ON u.department_id = d.department_id 
        WHERE u.user_id = $user_id";
$result = $conn->query($sql);
$user = $result->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Ticket - Maintenance</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/main.css">
</head>
<body>
    <div class="app">
        <aside class="sidebar">
            <div class="logo">
                <i class="fas fa-laptop-code"></i> <span>LAB SYS</span>
            </div>
            <ul class="menu">
                <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="inventory.php"><i class="fas fa-boxes"></i> Inventory</a></li>
                <li><a href="pc-overview.php"><i class="fas fa-desktop"></i> PC Overview</a></li>
                <li class="active"><a href="maintenance.php"><i class="fas fa-tools"></i> Maintenance Records</a></li>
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
                <h2>Maintenance Ticket Details</h2>
                <div class="user-info">
                    <div class="user-avatar">
                        <?php 
                        $initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
                        echo $initials;
                        ?>
                    </div>
                    <div class="user-details">
                        <div class="user-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($user['role_name']); ?></div>
                    </div>
                </div>
            </header>
            
            <div class="page-title">
                <h1><i class="fas fa-ticket-alt"></i> Ticket: <?php echo htmlspecialchars($ticket['ticket_number']); ?></h1>
                <div class="page-actions">
                    <a href="maintenance.php" class="btn" style="background-color: #e9ecef;">
                        <i class="fas fa-arrow-left"></i> Back to Tickets
                    </a>
                    <a href="maintenance_update.php?id=<?php echo $ticket_id; ?>" class="btn btn-primary">
                        <i class="fas fa-edit"></i> Update Ticket
                    </a>
                </div>
            </div>

            <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success']; ?>
            </div>
            <?php unset($_SESSION['success']); endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error']; ?>
            </div>
            <?php unset($_SESSION['error']); endif; ?>

            <section class="ticket-details-section">
                <div class="details-container">
                    <div class="ticket-header">
                        <div class="ticket-status">
                            <span class="status <?php echo str_replace('_', '-', $ticket['status']); ?>">
                                <?php echo ucwords(str_replace('_', ' ', $ticket['status'])); ?>
                            </span>
                            <span class="priority <?php echo $ticket['priority']; ?>">
                                <?php echo ucfirst($ticket['priority']); ?> Priority
                            </span>
                        </div>
                        <div class="ticket-meta">
                            <span><i class="fas fa-calendar"></i> Reported: <?php echo date('M d, Y H:i', strtotime($ticket['reported_date'])); ?></span>
                            <?php if ($ticket['start_date']): ?>
                            <span><i class="fas fa-play-circle"></i> Started: <?php echo date('M d, Y H:i', strtotime($ticket['start_date'])); ?></span>
                            <?php endif; ?>
                            <?php if ($ticket['completion_date']): ?>
                            <span><i class="fas fa-check-circle"></i> Completed: <?php echo date('M d, Y H:i', strtotime($ticket['completion_date'])); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="details-grid">
                        <div class="detail-card">
                            <h3><i class="fas fa-info-circle"></i> Basic Information</h3>
                            <div class="detail-item">
                                <span class="detail-label">Ticket ID:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($ticket['ticket_number']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Issue Title:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($ticket['title']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Issue Type:</span>
                                <span class="detail-value"><?php echo ucfirst($ticket['issue_type']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Description:</span>
                                <div class="detail-value"><?php echo nl2br(htmlspecialchars($ticket['description'])); ?></div>
                            </div>
                        </div>
                        
                        <div class="detail-card">
                            <h3><i class="fas fa-desktop"></i> Equipment Details</h3>
                            <div class="detail-item">
                                <span class="detail-label">Computer:</span>
                                <span class="detail-value"><?php echo $ticket['computer_name'] ? htmlspecialchars($ticket['computer_name']) : 'Not specified'; ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">IP Address:</span>
                                <span class="detail-value"><?php echo $ticket['ip_address'] ? htmlspecialchars($ticket['ip_address']) : 'N/A'; ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Component:</span>
                                <span class="detail-value"><?php echo $ticket['component_name'] ? htmlspecialchars($ticket['component_name']) : 'Not specified'; ?></span>
                            </div>
                        </div>
                        
                        <div class="detail-card">
                            <h3><i class="fas fa-users"></i> Personnel</h3>
                            <div class="detail-item">
                                <span class="detail-label">Reported By:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($ticket['reporter_name']); ?> (<?php echo htmlspecialchars($ticket['reporter_role']); ?>)</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Assigned To:</span>
                                <span class="detail-value">
                                    <?php 
                                    if ($ticket['assigned_name']) {
                                        echo htmlspecialchars($ticket['assigned_name']) . ' (' . htmlspecialchars($ticket['assigned_role']) . ')';
                                    } else {
                                        echo 'Unassigned';
                                    }
                                    ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="detail-card">
                            <h3><i class="fas fa-chart-line"></i> Timeline</h3>
                            <div class="detail-item">
                                <span class="detail-label">Estimated Completion:</span>
                                <span class="detail-value">
                                    <?php 
                                    if ($ticket['estimated_completion']) {
                                        echo date('M d, Y', strtotime($ticket['estimated_completion']));
                                    } else {
                                        echo 'Not set';
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Duration:</span>
                                <span class="detail-value">
                                    <?php 
                                    if ($ticket['actual_duration_minutes']) {
                                        $hours = floor($ticket['actual_duration_minutes'] / 60);
                                        $minutes = $ticket['actual_duration_minutes'] % 60;
                                        echo $hours . 'h ' . $minutes . 'm';
                                    } elseif ($ticket['start_date']) {
                                        echo 'In progress';
                                    } else {
                                        echo 'Not started';
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Last Updated:</span>
                                <span class="detail-value">
                                    <?php 
                                    if ($ticket['updated_at']) {
                                        echo date('M d, Y H:i', strtotime($ticket['updated_at']));
                                    } else {
                                        echo 'Never';
                                    }
                                    ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($ticket['resolution_notes']): ?>
                    <div class="detail-card">
                        <h3><i class="fas fa-check-circle"></i> Resolution Notes</h3>
                        <div class="detail-item">
                            <div class="detail-value"><?php echo nl2br(htmlspecialchars($ticket['resolution_notes'])); ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($updates)): ?>
                    <div class="updates-section">
                        <h3><i class="fas fa-history"></i> Update History</h3>
                        <div class="updates-list">
                            <?php foreach ($updates as $update): ?>
                            <div class="update-item">
                                <div class="update-header">
                                    <div class="update-meta">
                                        <span class="update-author"><?php echo htmlspecialchars($update['updater_name']); ?></span>
                                        <span class="update-type"><?php echo ucwords(str_replace('_', ' ', $update['update_type'])); ?></span>
                                    </div>
                                    <div class="update-date">
                                        <?php echo date('M d, Y H:i', strtotime($update['created_at'])); ?>
                                    </div>
                                </div>
                                <div class="update-content">
                                    <?php echo nl2br(htmlspecialchars($update['description'])); ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>

            <footer class="footer">
                <p>View Maintenance Ticket &copy; <?php echo date('Y'); ?></p>
            </footer>
        </main>
    </div>
</body>
</html>