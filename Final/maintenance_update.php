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

$ticket_id = $_GET['id'] ?? 0;

if ($ticket_id <= 0) {
    $_SESSION['error'] = "Invalid ticket ID";
    header("Location: maintenance.php");
    exit();
}

$stmt = $conn->prepare("SELECT mt.*, c.computer_name, c.ip_address, com.component_name,
                               CONCAT(u.first_name, ' ', u.last_name) as reporter_name,
                               CONCAT(au.first_name, ' ', au.last_name) as assigned_name
                        FROM maintenance_tickets mt
                        LEFT JOIN computers c ON mt.computer_id = c.computer_id
                        LEFT JOIN components com ON mt.component_id = com.component_id
                        LEFT JOIN users u ON mt.reported_by = u.user_id
                        LEFT JOIN users au ON mt.assigned_to = au.user_id
                        WHERE mt.ticket_id = ?");
$stmt->bind_param("i", $ticket_id);
$stmt->execute();
$result = $stmt->get_result();
$ticket = $result->fetch_assoc();
$stmt->close();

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

$sql = "SELECT u.*, r.role_name 
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        WHERE u.status = 'active' 
        ORDER BY u.first_name, u.last_name";
$result = $conn->query($sql);
$all_users = [];
while ($row = $result->fetch_assoc()) {
    $all_users[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action == 'update_ticket') {
        $status = $_POST['status'] ?? '';
        $priority = $_POST['priority'] ?? '';
        $assigned_to = $_POST['assigned_to'] ?? null;
        $start_date = $_POST['start_date'] ?? null;
        $estimated_completion = $_POST['estimated_completion'] ?? null;
        $resolution_notes = $_POST['resolution_notes'] ?? '';
        $update_description = $_POST['update_description'] ?? '';
        $update_type = $_POST['update_type'] ?? 'progress';
        
        if (empty($status) || empty($priority)) {
            $_SESSION['error'] = "Status and Priority are required";
            header("Location: maintenance_update.php?id=" . $ticket_id);
            exit();
        }
        
        $completion_date = null;
        $actual_duration_minutes = null;
        if ($status == 'completed' && $ticket['status'] != 'completed') {
            $completion_date = date('Y-m-d H:i:s');
            
            if ($ticket['start_date']) {
                $start = new DateTime($ticket['start_date']);
                $end = new DateTime($completion_date);
                $interval = $start->diff($end);
                $actual_duration_minutes = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;
            }
        } elseif ($status != 'completed' && $ticket['status'] == 'completed') {
            $completion_date = null;
            $actual_duration_minutes = null;
        } else {
            $completion_date = $ticket['completion_date'];
            $actual_duration_minutes = $ticket['actual_duration_minutes'];
        }
        
        if (!$ticket['start_date'] && $status == 'in_progress') {
            $start_date = $start_date ?: date('Y-m-d H:i:s');
        } elseif ($ticket['start_date'] && $start_date) {
            $start_date = $ticket['start_date'];
        } else {
            $start_date = null;
        }
        
        $stmt = $conn->prepare("UPDATE maintenance_tickets SET 
            status = ?, 
            priority = ?, 
            assigned_to = ?, 
            start_date = ?, 
            estimated_completion = ?, 
            completion_date = ?, 
            actual_duration_minutes = ?,
            resolution_notes = ?
            WHERE ticket_id = ?");
        
        if (!$stmt) {
            $_SESSION['error'] = "Database error: " . $conn->error;
            header("Location: maintenance_update.php?id=" . $ticket_id);
            exit();
        }
        
        $assigned_to = (empty($assigned_to) || $assigned_to == '') ? null : $assigned_to;
        $start_date = (empty($start_date) || $start_date == '') ? null : $start_date;
        $estimated_completion = (empty($estimated_completion) || $estimated_completion == '') ? null : $estimated_completion;
        $resolution_notes = (empty($resolution_notes) || $resolution_notes == '') ? null : $resolution_notes;
        
        $stmt->bind_param("ssisssiii", 
            $status, 
            $priority, 
            $assigned_to, 
            $start_date, 
            $estimated_completion, 
            $completion_date, 
            $actual_duration_minutes,
            $resolution_notes,
            $ticket_id
        );
        
        if ($stmt->execute()) {
            if (!empty($update_description)) {
                $update_stmt = $conn->prepare("INSERT INTO maintenance_updates 
                    (ticket_id, update_type, description, updated_by, created_at) 
                    VALUES (?, ?, ?, ?, NOW())");
                $update_stmt->bind_param("issi", $ticket_id, $update_type, $update_description, $user_id);
                $update_stmt->execute();
                $update_stmt->close();
            }
            
            $log_stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity_type, module, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
            $activity_type = 'update';
            $module = 'maintenance';
            $log_description = "Updated maintenance ticket: " . $ticket['ticket_number'];
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            
            $log_stmt->bind_param("isssss", $user_id, $activity_type, $module, $log_description, $ip_address, $user_agent);
            $log_stmt->execute();
            $log_stmt->close();
            
            $_SESSION['success'] = "Ticket updated successfully!";
            $stmt->close();
            header("Location: maintenance_update.php?id=" . $ticket_id);
            exit();
        } else {
            $_SESSION['error'] = "Error updating ticket: " . $stmt->error;
            $stmt->close();
            header("Location: maintenance_update.php?id=" . $ticket_id);
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Ticket - Maintenance</title>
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
                <h2>Update Maintenance Ticket</h2>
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
                <h1><i class="fas fa-edit"></i> Update Ticket: <?php echo htmlspecialchars($ticket['ticket_number']); ?></h1>
                <div class="page-actions">
                    <a href="maintenance.php" class="btn" style="background-color: #e9ecef;">
                        <i class="fas fa-arrow-left"></i> Back to Tickets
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

            <section class="update-form-section">
                <div class="form-container">
                    <div class="ticket-info-card">
                        <h3><i class="fas fa-info-circle"></i> Ticket Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Ticket ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($ticket['ticket_number']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Component:</span>
                                <span class="info-value">
                                    <?php 
                                    if ($ticket['computer_name']) {
                                        echo htmlspecialchars($ticket['computer_name']);
                                        if ($ticket['component_name']) {
                                            echo ' (' . htmlspecialchars($ticket['component_name']) . ')';
                                        }
                                    } elseif ($ticket['component_name']) {
                                        echo htmlspecialchars($ticket['component_name']);
                                    } else {
                                        echo 'Not specified';
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Reported By:</span>
                                <span class="info-value"><?php echo htmlspecialchars($ticket['reporter_name']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Reported Date:</span>
                                <span class="info-value"><?php echo date('M d, Y H:i', strtotime($ticket['reported_date'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Issue:</span>
                                <span class="info-value"><?php echo htmlspecialchars($ticket['title']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Current Status:</span>
                                <span class="info-value">
                                    <span class="status <?php echo str_replace('_', '-', $ticket['status']); ?>">
                                        <?php echo ucwords(str_replace('_', ' ', $ticket['status'])); ?>
                                    </span>
                                </span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Current Priority:</span>
                                <span class="info-value">
                                    <span class="priority <?php echo $ticket['priority']; ?>">
                                        <?php echo ucfirst($ticket['priority']); ?>
                                    </span>
                                </span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Assigned To:</span>
                                <span class="info-value"><?php echo $ticket['assigned_name'] ? htmlspecialchars($ticket['assigned_name']) : 'Unassigned'; ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <form method="POST" action="" class="update-form">
                        <input type="hidden" name="action" value="update_ticket">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="status">Status *</label>
                                <select class="form-control" id="status" name="status" required>
                                    <option value="">Select Status</option>
                                    <option value="pending" <?php echo ($ticket['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                    <option value="in_progress" <?php echo ($ticket['status'] == 'in_progress') ? 'selected' : ''; ?>>In Progress</option>
                                    <option value="completed" <?php echo ($ticket['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                    <option value="cancelled" <?php echo ($ticket['status'] == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="priority">Priority *</label>
                                <select class="form-control" id="priority" name="priority" required>
                                    <option value="">Select Priority</option>
                                    <option value="critical" <?php echo ($ticket['priority'] == 'critical') ? 'selected' : ''; ?>>Critical</option>
                                    <option value="high" <?php echo ($ticket['priority'] == 'high') ? 'selected' : ''; ?>>High</option>
                                    <option value="medium" <?php echo ($ticket['priority'] == 'medium') ? 'selected' : ''; ?>>Medium</option>
                                    <option value="low" <?php echo ($ticket['priority'] == 'low') ? 'selected' : ''; ?>>Low</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="assigned_to">Assign To</label>
                                <select class="form-control" id="assigned_to" name="assigned_to">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($all_users as $assign_user): ?>
                                    <option value="<?php echo $assign_user['user_id']; ?>"
                                        <?php echo ($ticket['assigned_to'] == $assign_user['user_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($assign_user['first_name'] . ' ' . $assign_user['last_name'] . ' (' . $assign_user['role_name'] . ')'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="start_date">Start Date</label>
                                <?php if ($ticket['start_date']): ?>
                                <input type="text" class="form-control" 
                                       value="<?php echo date('Y-m-d H:i', strtotime($ticket['start_date'])); ?>" 
                                       disabled>
                                <input type="hidden" name="start_date" value="<?php echo date('Y-m-d\TH:i', strtotime($ticket['start_date'])); ?>">
                                <small class="form-text">Start date already set</small>
                                <?php else: ?>
                                <input type="datetime-local" class="form-control" id="start_date" name="start_date">
                                <small class="form-text">Leave empty to use current date/time when status changes to In Progress</small>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="estimated_completion">Estimated Completion</label>
                                <input type="date" class="form-control" id="estimated_completion" name="estimated_completion" 
                                       value="<?php echo !empty($ticket['estimated_completion']) ? date('Y-m-d', strtotime($ticket['estimated_completion'])) : ''; ?>">
                            </div>
                            <div class="form-group">
                                <label for="update_type">Update Type</label>
                                <select class="form-control" id="update_type" name="update_type">
                                    <option value="progress">Progress Update</option>
                                    <option value="status_change">Status Change</option>
                                    <option value="assignment">Assignment</option>
                                    <option value="note">General Note</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="update_description">Update Description *</label>
                            <textarea class="form-control" id="update_description" name="update_description" 
                                      rows="4" placeholder="Describe what was done, what's next, or any important information..." required></textarea>
                            <small class="form-text">This will be recorded in the ticket history</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="resolution_notes">Resolution Notes</label>
                            <textarea class="form-control" id="resolution_notes" name="resolution_notes" 
                                      rows="3" placeholder="Final resolution details (for completed tickets)..."><?php echo htmlspecialchars($ticket['resolution_notes'] ?? ''); ?></textarea>
                            <small class="form-text">Detailed notes about how the issue was resolved</small>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Update Ticket
                            </button>
                            <a href="maintenance.php" class="btn" style="background-color: #e9ecef;">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        </div>
                    </form>
                    
                    <?php if (!empty($updates)): ?>
                    <div class="updates-history">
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
                <p>Update Maintenance Ticket &copy; <?php echo date('Y'); ?></p>
            </footer>
        </main>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {

        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
        

        const statusSelect = document.getElementById('status');
        const startDateInput = document.getElementById('start_date');
        
        if (startDateInput && startDateInput.type === 'datetime-local') {
            statusSelect.addEventListener('change', function() {
                if (this.value === 'in_progress' && !startDateInput.value) {
                    const now = new Date();
                    const localDateTime = now.toISOString().slice(0, 16);
                    startDateInput.value = localDateTime;
                }
            });
        }
        

        const estimatedCompletionInput = document.getElementById('estimated_completion');
        
        statusSelect.addEventListener('change', function() {
            if (this.value === 'completed' && estimatedCompletionInput && !estimatedCompletionInput.value) {
                const tomorrow = new Date();
                tomorrow.setDate(tomorrow.getDate() + 1);
                estimatedCompletionInput.value = tomorrow.toISOString().split('T')[0];
            }
        });
    });
    </script>
    
    <style>

    .update-form-section {
        background: white;
        border-radius: 8px;
        padding: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }
    
    .form-container {
        max-width: 900px;
        margin: 0 auto;
    }
    
    .ticket-info-card {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 25px;
        border-left: 4px solid #4dabf7;
    }
    
    .ticket-info-card h3 {
        margin-top: 0;
        margin-bottom: 15px;
        color: #333;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 15px;
    }
    
    .info-item {
        display: flex;
        flex-direction: column;
        padding: 8px 0;
        border-bottom: 1px solid #e9ecef;
    }
    
    .info-item:last-child {
        border-bottom: none;
    }
    
    .info-label {
        font-weight: 500;
        color: #495057;
        font-size: 0.9em;
        margin-bottom: 5px;
    }
    
    .info-value {
        color: #212529;
        font-weight: 400;
    }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }
    
    .form-group {
        margin-bottom: 20px;
    }
    
    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: 500;
        color: #333;
    }
    
    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #ced4da;
        border-radius: 6px;
        font-size: 14px;
        transition: border-color 0.15s ease-in-out;
    }
    
    .form-control:focus {
        border-color: #4dabf7;
        outline: none;
        box-shadow: 0 0 0 3px rgba(77, 171, 247, 0.1);
    }
    
    .form-control:disabled {
        background-color: #f8f9fa;
        cursor: not-allowed;
    }
    
    .form-text {
        display: block;
        margin-top: 5px;
        font-size: 12px;
        color: #6c757d;
    }
    
    .update-form {
        margin-bottom: 30px;
    }
    
    .updates-history {
        margin-top: 40px;
        padding-top: 20px;
        border-top: 1px solid #dee2e6;
    }
    
    .updates-history h3 {
        margin-top: 0;
        margin-bottom: 20px;
        color: #333;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .updates-list {
        max-height: 400px;
        overflow-y: auto;
        padding-right: 10px;
    }
    
    .update-item {
        background: #f8f9fa;
        border-radius: 6px;
        padding: 15px;
        margin-bottom: 15px;
        border-left: 3px solid #4dabf7;
    }
    
    .update-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
        padding-bottom: 10px;
        border-bottom: 1px solid #e9ecef;
    }
    
    .update-meta {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .update-author {
        font-weight: 500;
        color: #495057;
    }
    
    .update-type {
        background: #e9ecef;
        padding: 2px 8px;
        border-radius: 4px;
        font-size: 0.8em;
        color: #6c757d;
    }
    
    .update-date {
        font-size: 0.85em;
        color: #6c757d;
    }
    
    .update-content {
        color: #212529;
        line-height: 1.5;
    }
    
    .form-actions {
        display: flex;
        justify-content: flex-start;
        gap: 15px;
        margin-top: 30px;
        padding-top: 20px;
        border-top: 1px solid #dee2e6;
    }
    
    .btn {
        padding: 10px 20px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 500;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        transition: all 0.2s ease;
    }
    
    .btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }
    
    .btn-success {
        background-color: #40c057;
        color: white;
    }
    
    .btn-success:hover {
        background-color: #37b24d;
    }
    
    .alert {
        padding: 15px 20px;
        border-radius: 6px;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 12px;
        transition: opacity 0.3s ease;
    }
    
    .alert-success {
        background-color: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }
    
    .alert-danger {
        background-color: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }
    
    .alert i {
        font-size: 1.2em;
    }
    
    .page-title {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 25px;
        padding-bottom: 15px;
        border-bottom: 1px solid #dee2e6;
    }
    
    .page-title h1 {
        margin: 0;
        color: #333;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .status {
        padding: 4px 10px;
        border-radius: 4px;
        font-size: 0.85em;
        font-weight: 500;
    }
    
    .status.pending {
        background-color: #fff3cd;
        color: #856404;
    }
    
    .status.in-progress {
        background-color: #d1ecf1;
        color: #0c5460;
    }
    
    .status.completed {
        background-color: #d4edda;
        color: #155724;
    }
    
    .status.cancelled {
        background-color: #f8d7da;
        color: #721c24;
    }
    
    .priority {
        padding: 4px 10px;
        border-radius: 4px;
        font-size: 0.85em;
        font-weight: 500;
    }
    
    .priority.critical {
        background-color: #fa5252;
        color: white;
    }
    
    .priority.high {
        background-color: #ff6b6b;
        color: white;
    }
    
    .priority.medium {
        background-color: #ff922b;
        color: white;
    }
    
    .priority.low {
        background-color: #4dabf7;
        color: white;
    }
    </style>
</body>
</html>