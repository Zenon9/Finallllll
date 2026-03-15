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
        WHERE u.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$current_user = $result->fetch_assoc();

if ($current_user['role_name'] !== 'Administrator') {
    header('Location: dashboard.php');
    exit();
}

$initials = strtoupper(substr($current_user['first_name'], 0, 1) . substr($current_user['last_name'], 0, 1));

$stats = [
    'total_members' => 0,
    'active_members' => 0,
    'admins_count' => 0,
    'technicians_count' => 0,
    'instructors_count' => 0,
    'staff_count' => 0
];

$total_sql = "SELECT COUNT(*) as count FROM users WHERE status != 'deleted'";
$total_result = $conn->query($total_sql);
if ($total_result) {
    $stats['total_members'] = $total_result->fetch_assoc()['count'];
}

$active_sql = "SELECT COUNT(*) as count FROM users WHERE status = 'active'";
$active_result = $conn->query($active_sql);
if ($active_result) {
    $stats['active_members'] = $active_result->fetch_assoc()['count'];
}

$roles_sql = "SELECT r.role_name, COUNT(u.user_id) as count 
              FROM users u 
              LEFT JOIN roles r ON u.role_id = r.role_id 
              WHERE u.status != 'deleted'
              GROUP BY r.role_name";
$roles_result = $conn->query($roles_sql);
if ($roles_result) {
    while ($row = $roles_result->fetch_assoc()) {
        switch($row['role_name']) {
            case 'Administrator': $stats['admins_count'] = $row['count']; break;
            case 'Lab Technician': $stats['technicians_count'] = $row['count']; break;
            case 'Instructor': $stats['instructors_count'] = $row['count']; break;
            case 'Support Staff': $stats['staff_count'] = $row['count']; break;
        }
    }
}

$team_members = [];
$members_sql = "SELECT u.*, r.role_name, d.department_name 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.role_id 
                LEFT JOIN departments d ON u.department_id = d.department_id 
                WHERE u.status != 'deleted'
                ORDER BY 
                    CASE 
                        WHEN u.status = 'active' THEN 1
                        WHEN u.status = 'inactive' THEN 2
                        WHEN u.status = 'pending' THEN 3
                        ELSE 4
                    END,
                    u.user_id DESC";
$members_result = $conn->query($members_sql);
if ($members_result) {
    while ($row = $members_result->fetch_assoc()) {
        $last_login_sql = "SELECT last_activity FROM user_sessions WHERE user_id = ? ORDER BY last_activity DESC LIMIT 1";
        $last_stmt = $conn->prepare($last_login_sql);
        $last_stmt->bind_param("i", $row['user_id']);
        $last_stmt->execute();
        $last_result = $last_stmt->get_result();
        $last_login = $last_result->fetch_assoc();
        
        $row['last_active'] = $last_login ? time_ago($last_login['last_activity']) : 'Never logged in';
        $row['initials'] = strtoupper(substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1));
        $team_members[] = $row;
    }
}

$departments = [];
$dept_result = $conn->query("SELECT * FROM departments ORDER BY department_name");
if ($dept_result) {
    while ($row = $dept_result->fetch_assoc()) {
        $departments[] = $row;
    }
}

$roles = [];
$role_result = $conn->query("SELECT * FROM roles ORDER BY role_name");
if ($role_result) {
    while ($row = $role_result->fetch_assoc()) {
        $roles[] = $row;
    }
}

function time_ago($datetime) {
    if (!$datetime) return 'Never';
    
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
        return date('M d, Y', $time);
    }
}

function get_avatar_color($name) {
    $colors = [
        'linear-gradient(135deg, #4dabf7, #339af0)',
        'linear-gradient(135deg, #40c057, #37b24d)',
        'linear-gradient(135deg, #ff922b, #fd7e14)',
        'linear-gradient(135deg, #be4bdb, #ae3ec9)',
        'linear-gradient(135deg, #15aabf, #1098ad)',
        'linear-gradient(135deg, #fa5252, #e03131)',
        'linear-gradient(135deg, #868e96, #495057)'
    ];
    
    $hash = 0;
    for ($i = 0; $i < strlen($name); $i++) {
        $hash = ord($name[$i]) + (($hash << 5) - $hash);
    }
    
    $index = abs($hash) % count($colors);
    return $colors[$index];
}

function get_role_class($role_name) {
    switch($role_name) {
        case 'Administrator': return 'admin';
        case 'Lab Technician': return 'technician';
        case 'Instructor': return 'instructor';
        case 'Support Staff': return 'staff';
        default: return 'default';
    }
}

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_user'])) {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $employee_id = trim($_POST['employee_id']);
        $department_id = intval($_POST['department_id']);
        $role_id = intval($_POST['role_id']);
        $phone = trim($_POST['phone']);
        $notes = trim($_POST['notes']);
        $password = $_POST['password'];
        
        if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
            $error_msg = "Please fill all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Please enter a valid email address.";
        } elseif (strlen($password) < 8) {
            $error_msg = "Password must be at least 8 characters long.";
        } else {
            $check_sql = "SELECT user_id FROM users WHERE email = ?";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("s", $email);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $error_msg = "Email address already exists.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                $insert_sql = "INSERT INTO users (employee_id, first_name, last_name, email, password_hash, 
                              phone, department_id, role_id, status, avatar_color, created_at) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW())";
                $insert_stmt = $conn->prepare($insert_sql);
                
                $avatar_color = get_avatar_color($first_name . ' ' . $last_name);
                $status = 'pending';
                
                $insert_stmt->bind_param("ssssssiis", 
                    $employee_id, 
                    $first_name, 
                    $last_name, 
                    $email, 
                    $hashed_password, 
                    $phone, 
                    $department_id, 
                    $role_id,
                    $status,
                    $avatar_color
                );
                
                if ($insert_stmt->execute()) {
                    $new_user_id = $conn->insert_id;
                    $success_msg = "User added successfully! An invitation email has been sent.";
                    
                    $log_sql = "INSERT INTO activity_logs (user_id, activity_type, module, description) 
                               VALUES (?, 'create', 'team', ?)";
                    $log_stmt = $conn->prepare($log_sql);
                    $log_desc = "Added new team member: " . $first_name . " " . $last_name;
                    $log_stmt->bind_param("is", $user_id, $log_desc);
                    $log_stmt->execute();
                    
                    header("Location: team.php?success=1");
                    exit();
                } else {
                    $error_msg = "Failed to add user. Please try again.";
                }
            }
        }
    }
    
    if (isset($_POST['delete_user'])) {
        $delete_user_id = intval($_POST['delete_user_id']);
        
        if ($delete_user_id == $user_id) {
            $error_msg = "You cannot delete your own account.";
        } else {
            $delete_sql = "UPDATE users SET status = 'inactive' WHERE user_id = ?";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param("i", $delete_user_id);
            
            if ($delete_stmt->execute()) {
                $success_msg = "User deactivated successfully.";
                
                $log_sql = "INSERT INTO activity_logs (user_id, activity_type, module, description) 
                           VALUES (?, 'delete', 'team', ?)";
                $log_stmt = $conn->prepare($log_sql);
                $log_desc = "Deactivated user ID: " . $delete_user_id;
                $log_stmt->bind_param("is", $user_id, $log_desc);
                $log_stmt->execute();
                
                header("Location: team.php?success=2");
                exit();
            } else {
                $error_msg = "Failed to delete user. Please try again.";
            }
        }
    }
    
    if (isset($_POST['update_user'])) {
        $update_user_id = intval($_POST['user_id']);
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $employee_id = trim($_POST['employee_id']);
        $department_id = intval($_POST['department_id']);
        $role_id = intval($_POST['role_id']);
        $phone = trim($_POST['phone']);
        $status = trim($_POST['status']);
        
        $update_sql = "UPDATE users SET first_name = ?, last_name = ?, email = ?, employee_id = ?, 
                      department_id = ?, role_id = ?, phone = ?, status = ? WHERE user_id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ssssiissi", 
            $first_name, $last_name, $email, $employee_id, 
            $department_id, $role_id, $phone, $status, $update_user_id
        );
        
        if ($update_stmt->execute()) {
            $success_msg = "User updated successfully.";
            
            $log_sql = "INSERT INTO activity_logs (user_id, activity_type, module, description) 
                       VALUES (?, 'update', 'team', ?)";
            $log_stmt = $conn->prepare($log_sql);
            $log_desc = "Updated team member: " . $first_name . " " . $last_name;
            $log_stmt->bind_param("is", $user_id, $log_desc);
            $log_stmt->execute();
            
            header("Location: team.php?success=3");
            exit();
        } else {
            $error_msg = "Failed to update user. Please try again.";
        }
    }
}

if (isset($_GET['success'])) {
    switch($_GET['success']) {
        case '1': $success_msg = "User added successfully!"; break;
        case '2': $success_msg = "User deactivated successfully!"; break;
        case '3': $success_msg = "User updated successfully!"; break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team Management - School Computer Laboratory</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/manage.css">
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
                <li><a href="maintenance.php"><i class="fas fa-tools"></i> Maintenance Records</a></li>
                <li><a href="report.php"><i class="fas fa-clipboard-check"></i> Report Records</a></li>
                <li><a href="profile.php"><i class="fas fa-user-cog"></i> Profile Settings</a></li>
                <li class="active"><a href="#"><i class="fas fa-users-cog"></i> Team Management <span class="role-badge">Admin</span></a></li>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>

        <main class="main">
            <header class="topbar">
                <h2>Team Management</h2>
                <div class="user-info">
                    <div class="user-avatar"><?php echo $initials; ?></div>
                    <div class="user-details">
                        <div class="user-name"><?php echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($current_user['role_name']); ?></div>
                    </div>
                </div>
            </header>
            <div class="page-title">
                <h1><i class="fas fa-users-cog"></i> Team Management</h1>
                <div class="page-actions">
                    <button class="btn btn-success" onclick="openAddUserModal()">
                        <i class="fas fa-user-plus"></i> Add New Member
                    </button>
                    <button class="btn btn-primary" onclick="exportTeamData()">
                        <i class="fas fa-file-export"></i> Export Team
                    </button>
                </div>
            </div>

            <?php if ($success_msg): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success_msg; ?>
            </div>
            <?php endif; ?>
            
            <?php if ($error_msg): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error_msg; ?>
            </div>
            <?php endif; ?>

            <section class="team-overview">
                <h2 class="section-title"><i class="fas fa-chart-pie"></i> Team Overview</h2>
                <div class="stats-cards">
                    <div class="stat-card total">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Total Team Members</div>
                            <div class="stat-value"><?php echo $stats['total_members']; ?></div>
                            <div class="stat-change">All departments</div>
                        </div>
                    </div>
                    <div class="stat-card active">
                        <div class="stat-icon">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Active Members</div>
                            <div class="stat-value"><?php echo $stats['active_members']; ?></div>
                            <div class="stat-change">Currently active</div>
                        </div>
                    </div>
                    <div class="stat-card inactive">
                        <div class="stat-icon">
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Administrators</div>
                            <div class="stat-value"><?php echo $stats['admins_count']; ?></div>
                            <div class="stat-change">Full system access</div>
                        </div>
                    </div>
                    <div class="stat-card admins">
                        <div class="stat-icon">
                            <i class="fas fa-tools"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-title">Technicians</div>
                            <div class="stat-value"><?php echo $stats['technicians_count']; ?></div>
                            <div class="stat-change">Maintenance & repairs</div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="team-table">
                <div class="table-header">
                    <h2 class="section-title"><i class="fas fa-list"></i> All Team Members</h2>
                    <div class="search-filter">
                        <input type="text" class="search-box" placeholder="Search team members..." id="searchTeam" onkeyup="filterTable()">
                        <select class="filter-select" id="roleFilter" onchange="filterTable()">
                            <option value="">All Roles</option>
                            <?php foreach ($roles as $role): ?>
                            <option value="<?php echo htmlspecialchars($role['role_name']); ?>">
                                <?php echo htmlspecialchars($role['role_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <select class="filter-select" id="statusFilter" onchange="filterTable()">
                            <option value="">All Status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>Team Member</th>
                            <th>Role</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>Last Active</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="teamTable">
                        <?php if (empty($team_members)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px; color: #666;">
                                <i class="fas fa-info-circle"></i> No team members found
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($team_members as $member): ?>
                            <tr data-role="<?php echo htmlspecialchars($member['role_name']); ?>" 
                                data-status="<?php echo htmlspecialchars($member['status']); ?>">
                                <td>
                                    <div class="user-cell">
                                        <div class="user-avatar-small" style="background: <?php echo get_avatar_color($member['first_name'] . ' ' . $member['last_name']); ?>">
                                            <?php echo $member['initials']; ?>
                                        </div>
                                        <div class="user-info-small">
                                            <h4><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></h4>
                                            <p><?php echo htmlspecialchars($member['email']); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="role-badge-table <?php echo get_role_class($member['role_name']); ?>">
                                    <?php echo htmlspecialchars($member['role_name']); ?>
                                </span></td>
                                <td><?php echo htmlspecialchars($member['department_name'] ?? 'Not assigned'); ?></td>
                                <td>
                                    <span class="status <?php echo $member['status']; ?>">
                                        <?php echo ucfirst($member['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo $member['last_active']; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="action-btn edit" onclick="editUser(<?php echo $member['user_id']; ?>)">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <?php if ($member['user_id'] != $user_id): ?>
                                        <button class="action-btn delete" onclick="confirmDeleteUser(<?php echo $member['user_id']; ?>, '<?php echo htmlspecialchars(addslashes($member['first_name'] . ' ' . $member['last_name'])); ?>')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <footer class="footer">
                <p>Team Management &copy; <?php echo date('Y'); ?> | <span id="current-date"><?php echo date('M d, Y'); ?></span></p>
            </footer>
        </main>
    </div>

    <!-- Add/Edit User Modal -->
    <div id="userModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title" id="modalTitle">Add New Team Member</div>
                <button class="modal-close" onclick="closeUserModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="userForm" method="POST" action="">
                    <input type="hidden" id="user_id" name="user_id" value="">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="firstName">First Name *</label>
                            <input type="text" class="form-control" id="firstName" name="first_name" required>
                        </div>
                        <div class="form-group">
                            <label for="lastName">Last Name *</label>
                            <input type="text" class="form-control" id="lastName" name="last_name" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="email">Email Address *</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        <div class="form-group">
                            <label for="employeeId">Employee ID</label>
                            <input type="text" class="form-control" id="employeeId" name="employee_id">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="department_id">Department *</label>
                            <select class="form-control" id="department_id" name="department_id" required>
                                <option value="">Select Department</option>
                                <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['department_id']; ?>">
                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="phone">Phone Number</label>
                            <input type="tel" class="form-control" id="phone" name="phone">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="role_id">Role *</label>
                            <select class="form-control" id="role_id" name="role_id" required>
                                <option value="">Select Role</option>
                                <?php foreach ($roles as $role): ?>
                                <option value="<?php echo $role['role_id']; ?>">
                                    <?php echo htmlspecialchars($role['role_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group" id="statusField" style="display: none;">
                            <label for="status">Status</label>
                            <select class="form-control" id="status" name="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="pending">Pending</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group" id="passwordFields">
                        <label for="password">Initial Password *</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                        <div class="form-hint">User will be prompted to change on first login</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Notes (Optional)</label>
                        <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Additional information about this team member..."></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-success" name="add_user" id="submitBtn">
                            <i class="fas fa-user-plus"></i> Add Member
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeUserModal()">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="confirmModal" class="confirm-modal">
        <div class="confirm-content">
            <div class="confirm-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="confirm-title" id="confirmTitle">Delete Team Member</div>
            <div class="confirm-message" id="confirmMessage">
                Are you sure you want to remove this team member? This action cannot be undone.
            </div>
            <form id="deleteForm" method="POST" action="" style="display: none;">
                <input type="hidden" id="delete_user_id" name="delete_user_id" value="">
                <input type="hidden" name="delete_user" value="1">
            </form>
            <div class="confirm-actions">
                <button class="btn btn-danger" onclick="document.getElementById('deleteForm').submit()">
                    <i class="fas fa-trash"></i> Delete
                </button>
                <button class="btn btn-secondary" onclick="closeConfirmModal()">
                    Cancel
                </button>
            </div>
        </div>
    </div>

    <script>
        let isEditing = false;
        let currentUserId = null;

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
                    const isLogout = this.querySelector('.fa-sign-out-alt') !== null;
                    if (!isLogout) {
                        menuItems.forEach(i => i.classList.remove('active'));
                        this.classList.add('active');
                    }
                });
            });
        });

        function filterTable() {
            const searchValue = document.getElementById('searchTeam').value.toLowerCase();
            const roleValue = document.getElementById('roleFilter').value;
            const statusValue = document.getElementById('statusFilter').value;
            
            const rows = document.querySelectorAll('#teamTable tr');
            
            rows.forEach(row => {
                const name = row.cells[0]?.querySelector('h4')?.textContent.toLowerCase() || '';
                const email = row.cells[0]?.querySelector('p')?.textContent.toLowerCase() || '';
                const role = row.dataset.role || '';
                const status = row.dataset.status || '';
                
                const matchesSearch = name.includes(searchValue) || email.includes(searchValue);
                const matchesRole = !roleValue || role === roleValue;
                const matchesStatus = !statusValue || status === statusValue;
                
                if (matchesSearch && matchesRole && matchesStatus) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        function openAddUserModal() {
            isEditing = false;
            document.getElementById('modalTitle').textContent = 'Add New Team Member';
            document.getElementById('submitBtn').innerHTML = '<i class="fas fa-user-plus"></i> Add Member';
            document.getElementById('submitBtn').name = 'add_user';
            document.getElementById('userForm').reset();
            document.getElementById('passwordFields').style.display = 'block';
            document.getElementById('statusField').style.display = 'none';
            document.getElementById('user_id').value = '';
            
            document.getElementById('userModal').classList.add('active');
        }

        function editUser(userId) {
            alert('Edit functionality would be implemented with AJAX or separate page\nUser ID: ' + userId);
        }

        function confirmDeleteUser(userId, userName) {
            document.getElementById('confirmTitle').textContent = `Delete ${userName}`;
            document.getElementById('confirmMessage').textContent = `Are you sure you want to remove ${userName} from the team? This action cannot be undone.`;
            document.getElementById('delete_user_id').value = userId;
            
            document.getElementById('confirmModal').classList.add('active');
        }

        function closeConfirmModal() {
            document.getElementById('confirmModal').classList.remove('active');
            document.getElementById('delete_user_id').value = '';
        }

        function closeUserModal() {
            document.getElementById('userModal').classList.remove('active');
            document.getElementById('userForm').reset();
            isEditing = false;
            currentUserId = null;
        }

        function exportTeamData() {
            if (confirm('Export all team data to CSV?')) {
                window.location.href = 'export_team.php';
            }
        }

        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>