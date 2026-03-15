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

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action == 'add_ticket') {
        $component_id = $_POST['component_id'] ?? '';
        $issue_type = $_POST['issue_type'] ?? '';
        $priority = $_POST['priority'] ?? '';
        $title = $_POST['title'] ?? '';
        $description = $_POST['description'] ?? '';
        $additional_notes = $_POST['additional_notes'] ?? '';
        $estimated_completion = $_POST['estimated_completion'] ?? null;
        
        if (empty($title) || empty($description) || empty($issue_type) || empty($priority)) {
            $_SESSION['error'] = "Please fill all required fields";
            header("Location: maintenance.php");
            exit();
        }
        
        $ticket_number = 'MT-' . date('Y') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO maintenance_tickets 
            (ticket_number, computer_id, component_id, reported_by, issue_type, title, description, 
             priority, status, estimated_completion, reported_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())");
        
        $computer_id = null;
        
        $stmt->bind_param("siiisssss", 
            $ticket_number, 
            $computer_id, 
            $component_id, 
            $user_id, 
            $issue_type, 
            $title, 
            $description, 
            $priority, 
            $estimated_completion
        );
        
        if ($stmt->execute()) {
            $log_stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity_type, module, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
            $activity_type = 'create';
            $module = 'maintenance';
            $log_description = "Created maintenance ticket: " . $ticket_number;
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            
            $log_stmt->bind_param("isssss", $user_id, $activity_type, $module, $log_description, $ip_address, $user_agent);
            $log_stmt->execute();
            $log_stmt->close();
            
            $_SESSION['success'] = "Maintenance ticket created successfully! Ticket ID: " . $ticket_number;
            $stmt->close();
            header("Location: maintenance.php");
            exit();
        } else {
            $_SESSION['error'] = "Error creating ticket: " . $stmt->error;
            $stmt->close();
            header("Location: maintenance.php");
            exit();
        }
    }
}

$stats = [
    'pending' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'total' => 0
];

try {
    $sql = "SELECT COUNT(*) as pending FROM maintenance_tickets WHERE status = 'pending'";
    $result = $conn->query($sql);
    if ($result) {
        $stats['pending'] = $result->fetch_assoc()['pending'];
    }
    
    $sql = "SELECT COUNT(*) as in_progress FROM maintenance_tickets WHERE status = 'in_progress'";
    $result = $conn->query($sql);
    if ($result) {
        $stats['in_progress'] = $result->fetch_assoc()['in_progress'];
    }
    
    $sql = "SELECT COUNT(*) as completed FROM maintenance_tickets WHERE status = 'completed'";
    $result = $conn->query($sql);
    if ($result) {
        $stats['completed'] = $result->fetch_assoc()['completed'];
    }
    
    $sql = "SELECT COUNT(*) as total FROM maintenance_tickets";
    $result = $conn->query($sql);
    if ($result) {
        $stats['total'] = $result->fetch_assoc()['total'];
    }
} catch (Exception $e) {
    error_log("Maintenance stats error: " . $e->getMessage());
}

$pending_tickets = [];
try {
    $sql = "SELECT mt.*, c.computer_name, c.ip_address, 
                   CONCAT(u.first_name, ' ', u.last_name) as reporter_name
            FROM maintenance_tickets mt
            LEFT JOIN computers c ON mt.computer_id = c.computer_id
            LEFT JOIN users u ON mt.reported_by = u.user_id
            WHERE mt.status = 'pending'
            ORDER BY 
                CASE mt.priority 
                    WHEN 'critical' THEN 1
                    WHEN 'high' THEN 2
                    WHEN 'medium' THEN 3
                    WHEN 'low' THEN 4
                    ELSE 5
                END,
                mt.reported_date DESC";
    
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pending_tickets[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Pending tickets error: " . $e->getMessage());
}

$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$priority_filter = $_GET['priority'] ?? '';

$where = "1=1";
if (!empty($search)) {
    $search_escaped = escape_string($conn, $search);
    $where .= " AND (mt.ticket_number LIKE '%$search_escaped%' OR mt.title LIKE '%$search_escaped%' OR c.computer_name LIKE '%$search_escaped%')";
}
if (!empty($status_filter)) {
    $status_escaped = escape_string($conn, $status_filter);
    $where .= " AND mt.status = '$status_escaped'";
}
if (!empty($priority_filter)) {
    $priority_escaped = escape_string($conn, $priority_filter);
    $where .= " AND mt.priority = '$priority_escaped'";
}

$sql = "SELECT mt.*, c.computer_name, c.ip_address, 
               CONCAT(u.first_name, ' ', u.last_name) as reporter_name,
               CONCAT(au.first_name, ' ', au.last_name) as assigned_name
        FROM maintenance_tickets mt
        LEFT JOIN computers c ON mt.computer_id = c.computer_id
        LEFT JOIN users u ON mt.reported_by = u.user_id
        LEFT JOIN users au ON mt.assigned_to = au.user_id
        WHERE $where
        ORDER BY mt.reported_date DESC LIMIT 100";

$result = $conn->query($sql);
$maintenance_tickets = [];
while ($row = $result->fetch_assoc()) {
    $maintenance_tickets[] = $row;
}

$sql = "SELECT * FROM computers ORDER BY computer_name";
$result = $conn->query($sql);
$all_computers = [];
while ($row = $result->fetch_assoc()) {
    $all_computers[] = $row;
}

$sql = "SELECT * FROM components ORDER BY component_name";
$result = $conn->query($sql);
$all_components = [];
while ($row = $result->fetch_assoc()) {
    $all_components[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Records - School Computer Laboratory</title>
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
                <li class="dean-option"><a href="team.php"><i class="fas fa-users-cog"></i> Team Management <span class="role-badge">Dean</span></a></li>
                <?php endif; ?>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>

        <main class="main">
            <header class="topbar">
                <h2>Maintenance Records & Management</h2>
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
                <h1><i class="fas fa-tools"></i> Maintenance Management</h1>
                <div class="page-actions">
                    <button class="btn btn-success" onclick="openReportModal()">
                        <i class="fas fa-plus-circle"></i> Report New Issue
                    </button>
                    <button class="btn btn-primary" onclick="exportMaintenanceData()">
                        <i class="fas fa-file-export"></i> Export Data
                    </button>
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

            <section class="maintenance-stats">
                <h2 class="section-title"><i class="fas fa-chart-bar"></i> Maintenance Overview</h2>
                <div class="stats-cards">
                    <div class="stat-card pending">
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Pending</div>
                            <div class="stat-value"><?php echo $stats['pending']; ?></div>
                            <div class="stat-change">Awaiting action</div>
                        </div>
                    </div>
                    <div class="stat-card repairs">
                        <div class="stat-icon">
                            <i class="fas fa-wrench"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">In Progress</div>
                            <div class="stat-value"><?php echo $stats['in_progress']; ?></div>
                            <div class="stat-change">Being repaired</div>
                        </div>
                    </div>
                    <div class="stat-card in-progress">
                        <div class="stat-icon">
                            <i class="fas fa-sync-alt"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Total Tickets</div>
                            <div class="stat-value"><?php echo $stats['total']; ?></div>
                            <div class="stat-change">All time</div>
                        </div>
                    </div>
                    <div class="stat-card complete">
                        <div class="stat-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Completed</div>
                            <div class="stat-value"><?php echo $stats['completed']; ?></div>
                            <div class="stat-change">Resolved issues</div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="pending-maintenance">
                <h2 class="section-title"><i class="fas fa-exclamation-triangle"></i> Pending Maintenance by Priority</h2>
                <div class="priority-cards">
                    <?php 
                    $priority_groups = ['critical' => [], 'high' => [], 'medium' => [], 'low' => []];
                    foreach ($pending_tickets as $ticket) {
                        $priority_groups[$ticket['priority']][] = $ticket;
                    }
                    
                    $priority_labels = [
                        'critical' => 'Critical (Urgent)',
                        'high' => 'High Priority',
                        'medium' => 'Medium Priority',
                        'low' => 'Low Priority'
                    ];
                    
                    foreach ($priority_groups as $priority => $tickets): 
                        if (count($tickets) > 0):
                    ?>
                    <div class="priority-card <?php echo $priority; ?>">
                        <div class="priority-header">
                            <h3><?php echo $priority_labels[$priority]; ?></h3>
                            <span class="priority-badge <?php echo $priority; ?>">
                                <?php echo ucfirst($priority); ?>
                            </span>
                        </div>
                        <?php foreach ($tickets as $ticket): ?>
                        <div class="pending-item">
                            <div class="pending-info">
                                <h4><?php echo htmlspecialchars($ticket['computer_name'] ?: 'Component #' . $ticket['component_id']); ?></h4>
                                <p><?php echo htmlspecialchars($ticket['title']); ?></p>
                            </div>
                            <div class="pending-action">
                                <button class="action-btn update" onclick="updateTicket(<?php echo $ticket['ticket_id']; ?>)">
                                    <i class="fas fa-edit"></i> Update
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; endforeach; ?>
                    
                    <?php if (empty($pending_tickets)): ?>
                    <div class="priority-card" style="grid-column: span 3;">
                        <div class="priority-header">
                            <h3>No Pending Tickets</h3>
                            <span class="priority-badge" style="background-color: #40c057;">Great!</span>
                        </div>
                        <div class="pending-item">
                            <div class="pending-info">
                                <h4>All systems operational</h4>
                                <p>No pending maintenance tickets at this time.</p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="maintenance-table">
                <div class="table-header">
                    <h2 class="section-title"><i class="fas fa-clipboard-list"></i> Maintenance Tickets</h2>
                    <div class="search-filter">
                        <form method="GET" action="" class="filter-form" style="display: flex; gap: 10px; align-items: center;">
                            <input type="text" class="search-box" name="search" placeholder="Search tickets..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                            <select class="filter-select" name="status">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo ($status_filter == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="in_progress" <?php echo ($status_filter == 'in_progress') ? 'selected' : ''; ?>>In Progress</option>
                                <option value="completed" <?php echo ($status_filter == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled" <?php echo ($status_filter == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                            <select class="filter-select" name="priority">
                                <option value="">All Priority</option>
                                <option value="critical" <?php echo ($priority_filter == 'critical') ? 'selected' : ''; ?>>Critical</option>
                                <option value="high" <?php echo ($priority_filter == 'high') ? 'selected' : ''; ?>>High</option>
                                <option value="medium" <?php echo ($priority_filter == 'medium') ? 'selected' : ''; ?>>Medium</option>
                                <option value="low" <?php echo ($priority_filter == 'low') ? 'selected' : ''; ?>>Low</option>
                            </select>
                            <button type="submit" class="btn" style="padding: 8px 15px;">
                                <i class="fas fa-search"></i> Filter
                            </button>
                            <a href="maintenance.php" class="btn" style="background-color: #e9ecef; padding: 8px 15px;">
                                <i class="fas fa-redo"></i> Clear
                            </a>
                        </form>
                    </div>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>Ticket ID</th>
                            <th>Component</th>
                            <th>Issue</th>
                            <th>Reported By</th>
                            <th>Reported Date</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="maintenanceTable">
                        <?php if (empty($maintenance_tickets)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 40px; color: #666;">
                                <i class="fas fa-clipboard-list fa-2x" style="margin-bottom: 15px; display: block;"></i>
                                <h3>No maintenance tickets found</h3>
                                <p>Try changing your search filters or report a new issue</p>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($maintenance_tickets as $ticket): 
                                $priority_class = $ticket['priority'];
                                $priority_text = ucfirst($ticket['priority']);
                                
                                $status_class = str_replace('_', '-', $ticket['status']);
                                $status_text = ucwords(str_replace('_', ' ', $ticket['status']));
                                
                                $reported_date = date('M d, Y', strtotime($ticket['reported_date']));
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($ticket['ticket_number']); ?></strong></td>
                                <td><?php echo htmlspecialchars($ticket['computer_name'] ?: 'Component #' . $ticket['component_id']); ?></td>
                                <td><?php echo htmlspecialchars($ticket['title']); ?></td>
                                <td><?php echo htmlspecialchars($ticket['reporter_name']); ?></td>
                                <td><?php echo $reported_date; ?></td>
                                <td><span class="priority <?php echo $priority_class; ?>"><?php echo $priority_text; ?></span></td>
                                <td><span class="status <?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="action-btn view" onclick="viewTicket(<?php echo $ticket['ticket_id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <button class="action-btn update" onclick="updateTicket(<?php echo $ticket['ticket_id']; ?>)">
                                            <i class="fas fa-edit"></i> Update
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <footer class="footer">
                <p>Maintenance Records & Management &copy; <?php echo date('Y'); ?> | <span id="current-date"><?php echo date('M d, Y'); ?></span></p>
            </footer>
        </main>
    </div>

    <div id="reportModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus-circle"></i> Report New Maintenance Issue</h3>
                <span class="modal-close" onclick="closeReportModal()">&times;</span>
            </div>
            <div class="modal-body">
                <form id="maintenanceForm" method="POST" action="">
                    <input type="hidden" name="action" value="add_ticket">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="component_id">Component/Equipment</label>
                            <select class="form-control" id="component_id" name="component_id">
                                <option value="">Select Component</option>
                                <?php foreach ($all_components as $component): ?>
                                <option value="<?php echo $component['component_id']; ?>">
                                    <?php echo htmlspecialchars($component['component_name'] . ' (' . $component['sku'] . ')'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="computer_id">Computer (Optional)</label>
                            <select class="form-control" id="computer_id" name="computer_id">
                                <option value="">Select Computer</option>
                                <?php foreach ($all_computers as $computer): ?>
                                <option value="<?php echo $computer['computer_id']; ?>">
                                    <?php echo htmlspecialchars($computer['computer_name'] . ' - ' . $computer['ip_address']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="issue_type">Issue Type *</label>
                            <select class="form-control" id="issue_type" name="issue_type" required>
                                <option value="">Select Issue Type</option>
                                <option value="hardware">Hardware Failure</option>
                                <option value="software">Software Issue</option>
                                <option value="network">Network Problem</option>
                                <option value="peripheral">Peripheral Issue</option>
                                <option value="power">Power Issue</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="priority">Priority Level *</label>
                            <select class="form-control" id="priority" name="priority" required>
                                <option value="">Select Priority</option>
                                <option value="critical">Critical (Urgent - System Down)</option>
                                <option value="high">High (Affects Functionality)</option>
                                <option value="medium">Medium (Standard Issue)</option>
                                <option value="low">Low (Minor Issue)</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="title">Issue Title *</label>
                            <input type="text" class="form-control" id="title" name="title" 
                                   placeholder="Brief description of the issue" required>
                        </div>
                        <div class="form-group">
                            <label for="estimated_completion">Estimated Completion</label>
                            <input type="date" class="form-control" id="estimated_completion" name="estimated_completion">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Issue Description *</label>
                        <textarea class="form-control" id="description" name="description" 
                                  rows="4" placeholder="Describe the issue in detail..." required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="additional_notes">Additional Notes (Optional)</label>
                        <textarea class="form-control" id="additional_notes" name="additional_notes" 
                                  rows="3" placeholder="Any additional information..."></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-paper-plane"></i> Submit Report
                        </button>
                        <button type="button" class="btn" onclick="closeReportModal()" style="background-color: #e9ecef;">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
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
        
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
    });

    function openReportModal() {
        document.getElementById('reportModal').style.display = 'block';
    }

    function closeReportModal() {
        document.getElementById('reportModal').style.display = 'none';
        document.getElementById('maintenanceForm').reset();
    }

    function viewTicket(ticketId) {
        window.location.href = 'maintenance_view.php?id=' + ticketId;
    }

    function updateTicket(ticketId) {
        window.location.href = 'maintenance_update.php?id=' + ticketId;
    }

    function exportMaintenanceData() {
    const search = document.querySelector('input[name="search"]')?.value || '';
    const status = document.querySelector('select[name="status"]')?.value || '';
    const priority = document.querySelector('select[name="priority"]')?.value || '';
    
    let exportUrl = 'export_maintenance.php';
    const params = [];
    if (search) params.push(`search=${encodeURIComponent(search)}`);
    if (status) params.push(`status=${status}`);
    if (priority) params.push(`priority=${priority}`);
    
    if (params.length > 0) {
        exportUrl += '?' + params.join('&');
    }
    

    const exportBtn = document.querySelector('.btn-primary');
    const originalHtml = exportBtn.innerHTML;
    exportBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Exporting...';
    exportBtn.disabled = true;
    
    window.open(exportUrl, '_blank');
    
    setTimeout(() => {
        exportBtn.innerHTML = originalHtml;
        exportBtn.disabled = false;
    }, 2000);
}
    </script>
</body>
</html>