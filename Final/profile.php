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
$user = $result->fetch_assoc();

$initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));

$stats = [
    'pcs_managed' => 0,
    'issues_resolved' => 0
];

$pc_sql = "SELECT COUNT(*) as count FROM computers";
$pc_result = $conn->query($pc_sql);
if ($pc_result) {
    $stats['pcs_managed'] = $pc_result->fetch_assoc()['count'];
}

$ticket_sql = "SELECT COUNT(*) as count FROM maintenance_tickets WHERE status = 'completed'";
$ticket_result = $conn->query($ticket_sql);
if ($ticket_result) {
    $stats['issues_resolved'] = $ticket_result->fetch_assoc()['count'];
}

$recent_activities = [];
$activity_sql = "SELECT al.*, CONCAT(u.first_name, ' ', u.last_name) as user_name
                 FROM activity_logs al
                 LEFT JOIN users u ON al.user_id = u.user_id
                 WHERE al.user_id = ?
                 ORDER BY al.created_at DESC 
                 LIMIT 6";
$activity_stmt = $conn->prepare($activity_sql);
$activity_stmt->bind_param("i", $user_id);
$activity_stmt->execute();
$activity_result = $activity_stmt->get_result();
if ($activity_result) {
    while ($row = $activity_result->fetch_assoc()) {
        $row['created_at_formatted'] = date('M d, Y, H:i', strtotime($row['created_at']));
        $row['time_ago'] = time_ago($row['created_at']);
        $recent_activities[] = $row;
    }
}

function time_ago($datetime) {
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
    } else {
        $days = floor($diff / 86400);
        if ($days < 7) {
            return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
        } else {
            return date('M d, Y', $time);
        }
    }
}

function get_activity_icon($type) {
    switch($type) {
        case 'login': return 'fa-sign-in-alt';
        case 'logout': return 'fa-sign-out-alt';
        case 'create': return 'fa-plus-circle';
        case 'update': return 'fa-edit';
        case 'delete': return 'fa-trash';
        case 'export': return 'fa-file-export';
        case 'import': return 'fa-file-import';
        case 'system': return 'fa-cog';
        default: return 'fa-history';
    }
}

function get_activity_color($type) {
    switch($type) {
        case 'login': return '#40c057';
        case 'logout': return '#fa5252';
        case 'create': return '#4dabf7';
        case 'update': return '#ff922b';
        case 'delete': return '#ff6b6b';
        case 'export': return '#be4bdb';
        case 'import': return '#20c997';
        default: return '#868e96';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Settings - School Computer Laboratory</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/profile.css">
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
                <li class="active"><a href="#"><i class="fas fa-user-cog"></i> Profile Settings</a></li>
                <?php if ($user['role_name'] === 'Administrator' || $user['role_name'] === 'Dean'): ?>
                <li class="dean-option"><a href="team.php"><i class="fas fa-users-cog"></i> Team Management <span class="role-badge"><?php echo $user['role_name']; ?></span></a></li>
                <?php endif; ?>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>

        <main class="main">
            <header class="topbar">
                <h2>Profile Settings</h2>
                <div class="user-info">
                    <div class="user-avatar"><?php echo $initials; ?></div>
                    <div class="user-details">
                        <div class="user-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($user['role_name']); ?></div>
                    </div>
                </div>
            </header>

            <h1 class="page-title"><i class="fas fa-user-cog"></i> My Profile</h1>

            <div class="profile-content">
                <div class="profile-sidebar">
                    <div class="profile-header">
                        <div class="profile-avatar">
                            <?php echo $initials; ?>
                            <div class="avatar-edit" onclick="changeAvatar()">
                                <i class="fas fa-camera"></i>
                            </div>
                        </div>
                        <div class="profile-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                        <div class="profile-role"><?php echo htmlspecialchars($user['role_name']); ?></div>
                        <div style="color: #666; font-size: 0.9rem; margin-bottom: 20px;">
                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?>
                        </div>
                    </div>

                    <div class="profile-stats">
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $stats['pcs_managed']; ?></div>
                            <div class="stat-label">PCs Managed</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $stats['issues_resolved']; ?></div>
                            <div class="stat-label">Issues Resolved</div>
                        </div>
                    </div>

                    <ul class="profile-menu">
                        <li class="active" onclick="switchTab('profile')">
                            <i class="fas fa-user"></i> Personal Information
                        </li>
                        <li onclick="switchTab('security')">
                            <i class="fas fa-shield-alt"></i> Security Settings
                        </li>
                        <li onclick="switchTab('notifications')">
                            <i class="fas fa-bell"></i> Notifications
                        </li>
                        <li onclick="switchTab('preferences')">
                            <i class="fas fa-cog"></i> Preferences
                        </li>
                        <li onclick="switchTab('activity')">
                            <i class="fas fa-history"></i> Activity Log
                        </li>
                    </ul>
                </div>

                <div class="profile-main">
                    <div id="profile" class="tab-content active">
                        <h2 class="section-title"><i class="fas fa-user"></i> Personal Information</h2>
                        
                        <form id="profileForm">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="fullName">Full Name</label>
                                    <input type="text" class="form-control" id="fullName" value="<?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="email">Email Address</label>
                                    <input type="email" class="form-control" id="email" value="<?php echo htmlspecialchars($user['email']); ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="position">Position</label>
                                    <input type="text" class="form-control" id="position" value="<?php echo htmlspecialchars($user['role_name']); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="department">Department</label>
                                    <input type="text" class="form-control" id="department" value="<?php echo htmlspecialchars($user['department_name'] ?? 'Not assigned'); ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="phone">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="employeeId">Employee ID</label>
                                    <input type="text" class="form-control" id="employeeId" value="<?php echo htmlspecialchars($user['employee_id']); ?>" disabled>
                                    <div class="form-hint">Cannot be changed</div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="bio">Bio / Description</label>
                                <textarea class="form-control" id="bio" rows="4">System administrator with experience managing computer laboratory infrastructure. Specialized in network administration and hardware maintenance.</textarea>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="resetProfileForm()">
                                    <i class="fas fa-undo"></i> Reset
                                </button>
                            </div>
                        </form>
                    </div>

                    <div id="security" class="tab-content">
                        <h2 class="section-title"><i class="fas fa-shield-alt"></i> Security Settings</h2>
                        
                        <div class="security-item">
                            <div class="security-info">
                                <h4>Password</h4>
                                <p>Last changed: Jan 15, 2026</p>
                            </div>
                            <div class="security-status">
                                <span class="status-badge active">Active</span>
                                <button class="btn btn-primary" onclick="openPasswordModal()">
                                    <i class="fas fa-key"></i> Change
                                </button>
                            </div>
                        </div>
                        
                        <div class="security-item">
                            <div class="security-info">
                                <h4>Two-Factor Authentication</h4>
                                <p>Add an extra layer of security to your account</p>
                            </div>
                            <div class="security-status">
                                <span class="status-badge inactive">Inactive</span>
                                <button class="btn btn-primary" onclick="enableTwoFactor()">
                                    <i class="fas fa-mobile-alt"></i> Enable
                                </button>
                            </div>
                        </div>
                        
                        <div class="security-item">
                            <div class="security-info">
                                <h4>Session Management</h4>
                                <p>Manage active sessions and devices</p>
                            </div>
                            <div class="security-status">
                                <button class="btn btn-primary" onclick="viewSessions()">
                                    <i class="fas fa-laptop"></i> View Sessions
                                </button>
                            </div>
                        </div>
                        
                        <div class="security-item">
                            <div class="security-info">
                                <h4>Login History</h4>
                                <p>View your recent login activities</p>
                            </div>
                            <div class="security-status">
                                <button class="btn btn-primary" onclick="viewLoginHistory()">
                                    <i class="fas fa-history"></i> View History
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="notifications" class="tab-content">
                        <h2 class="section-title"><i class="fas fa-bell"></i> Notification Settings</h2>
                        
                        <div class="notification-group">
                            <h4>Email Notifications</h4>
                            <div class="notification-item">
                                <div class="notification-info">
                                    <h5>System Alerts</h5>
                                    <p>Critical system alerts and emergencies</p>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox" checked>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                            <div class="notification-item">
                                <div class="notification-info">
                                    <h5>Maintenance Updates</h5>
                                    <p>Updates on maintenance requests and repairs</p>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox" checked>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                            <div class="notification-item">
                                <div class="notification-info">
                                    <h5>Inventory Alerts</h5>
                                    <p>Low stock alerts and inventory updates</p>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox">
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        
                        <div class="notification-group">
                            <h4>In-App Notifications</h4>
                            <div class="notification-item">
                                <div class="notification-info">
                                    <h5>New Requests</h5>
                                    <p>Notify when new maintenance requests are submitted</p>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox" checked>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                            <div class="notification-item">
                                <div class="notification-info">
                                    <h5>Task Assignments</h5>
                                    <p>Notify when you're assigned new tasks</p>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox" checked>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                            <div class="notification-item">
                                <div class="notification-info">
                                    <h5>Report Generation</h5>
                                    <p>Notify when scheduled reports are generated</p>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox">
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button class="btn btn-success" onclick="saveNotificationSettings()">
                                <i class="fas fa-save"></i> Save Settings
                            </button>
                        </div>
                    </div>

                    <div id="preferences" class="tab-content">
                        <h2 class="section-title"><i class="fas fa-cog"></i> Preferences</h2>
                        
                        <div class="preferences-grid">
                            <div class="preference-item">
                                <h4>Interface Preferences</h4>
                                <div class="form-group">
                                    <label for="theme">Theme</label>
                                    <select class="form-control" id="theme">
                                        <option value="light" selected>Light Mode</option>
                                        <option value="dark">Dark Mode</option>
                                        <option value="auto">Auto (System)</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="language">Language</label>
                                    <select class="form-control" id="language">
                                        <option value="en" selected>English</option>
                                        <option value="es">Spanish</option>
                                        <option value="fr">French</option>
                                        <option value="de">German</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="preference-item">
                                <h4>Dashboard Preferences</h4>
                                <div class="form-group">
                                    <label for="defaultView">Default Dashboard View</label>
                                    <select class="form-control" id="defaultView">
                                        <option value="overview" selected>Overview</option>
                                        <option value="inventory">Inventory</option>
                                        <option value="maintenance">Maintenance</option>
                                        <option value="reports">Reports</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="refreshRate">Auto-refresh Rate</label>
                                    <select class="form-control" id="refreshRate">
                                        <option value="5">5 minutes</option>
                                        <option value="15" selected>15 minutes</option>
                                        <option value="30">30 minutes</option>
                                        <option value="60">1 hour</option>
                                        <option value="0">Never</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button class="btn btn-success" onclick="savePreferences()">
                                <i class="fas fa-save"></i> Save Preferences
                            </button>
                        </div>
                    </div>

                    <div id="activity" class="tab-content">
                        <h2 class="section-title"><i class="fas fa-history"></i> Activity Log</h2>
                        
                        <div class="activity-log">
                            <?php if (empty($recent_activities)): ?>
                            <div style="text-align: center; padding: 30px; color: #666;">
                                <i class="fas fa-info-circle"></i> No recent activities found
                            </div>
                            <?php else: ?>
                                <?php foreach ($recent_activities as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-icon" style="background-color: <?php echo get_activity_color($activity['activity_type']); ?>">
                                        <i class="fas <?php echo get_activity_icon($activity['activity_type']); ?>"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title">
                                            <?php echo ucfirst($activity['activity_type']); ?> 
                                            <?php if ($activity['module']): ?>
                                            in <?php echo ucfirst($activity['module']); ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="activity-desc">
                                            <?php echo htmlspecialchars($activity['description']); ?>
                                        </div>
                                        <div class="activity-time">
                                            <i class="far fa-clock"></i> <?php echo $activity['created_at_formatted']; ?>
                                            <?php if ($activity['ip_address']): ?>
                                            | IP: <?php echo $activity['ip_address']; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <footer class="footer">
                <p>Profile Settings &copy; <?php echo date('Y'); ?> | <span id="current-date"><?php echo date('M d, Y'); ?></span></p>
            </footer>
        </main>
    </div>

    <div id="passwordModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">Change Password</div>
                <button class="modal-close" onclick="closePasswordModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="passwordForm">
                    <div class="form-group">
                        <label for="currentPassword">Current Password</label>
                        <input type="password" class="form-control" id="currentPassword" required>
                    </div>
                    <div class="form-group">
                        <label for="newPassword">New Password</label>
                        <input type="password" class="form-control" id="newPassword" required>
                        <div class="form-hint">Minimum 8 characters with letters and numbers</div>
                    </div>
                    <div class="form-group">
                        <label for="confirmPassword">Confirm New Password</label>
                        <input type="password" class="form-control" id="confirmPassword" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closePasswordModal()">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let activeTab = 'profile';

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
            
            const profileForm = document.getElementById('profileForm');
            if (profileForm) {
                profileForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    saveProfile();
                });
            }
            
            const passwordForm = document.getElementById('passwordForm');
            if (passwordForm) {
                passwordForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    changePassword();
                });
            }
            
            initializeToggleSwitches();
        });

        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            document.querySelectorAll('.profile-menu li').forEach(item => {
                item.classList.remove('active');
            });
            
            document.getElementById(tabId).classList.add('active');
            
            event.target.closest('li').classList.add('active');
            
            activeTab = tabId;
        }

        function saveProfile() {
            const fullName = document.getElementById('fullName').value;
            const email = document.getElementById('email').value;
            const position = document.getElementById('position').value;
            const phone = document.getElementById('phone').value;
            const bio = document.getElementById('bio').value;
            
            if (!fullName || !email || !position) {
                alert('Please fill all required fields');
                return;
            }
            
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailPattern.test(email)) {
                alert('Please enter a valid email address');
                return;
            }
            
            const initials = getInitials(fullName);
            document.querySelector('.profile-avatar').textContent = initials;
            document.querySelector('.user-avatar').textContent = initials;
            document.querySelector('.user-name').textContent = fullName;
            document.querySelector('.profile-name').textContent = fullName;
            document.querySelector('.profile-role').textContent = position;
            document.querySelector('.user-role').textContent = position;
            
            alert('Profile updated successfully!');
            
            console.log('Profile saved:', {
                fullName,
                email,
                position,
                phone,
                bio
            });
            
            addActivityLog('Profile Updated', 'Updated personal information');
        }

        function getInitials(name) {
            return name.split(' ')
                .map(word => word.charAt(0))
                .join('')
                .toUpperCase()
                .substring(0, 2);
        }

        function resetProfileForm() {
            if (confirm('Reset all changes to original values?')) {
                document.getElementById('profileForm').reset();
                document.getElementById('fullName').value = '<?php echo htmlspecialchars($user["first_name"] . " " . $user["last_name"]); ?>';
                document.getElementById('email').value = '<?php echo htmlspecialchars($user["email"]); ?>';
                document.getElementById('position').value = '<?php echo htmlspecialchars($user["role_name"]); ?>';
                document.getElementById('phone').value = '<?php echo htmlspecialchars($user["phone"] ?? ""); ?>';
            }
        }

        function openPasswordModal() {
            document.getElementById('passwordModal').classList.add('active');
            document.getElementById('passwordForm').reset();
        }

        function closePasswordModal() {
            document.getElementById('passwordModal').classList.remove('active');
        }

        function changePassword() {
            const currentPassword = document.getElementById('currentPassword').value;
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            if (!currentPassword || !newPassword || !confirmPassword) {
                alert('Please fill all password fields');
                return;
            }
            
            if (newPassword.length < 8) {
                alert('New password must be at least 8 characters long');
                return;
            }
            
            if (!/\d/.test(newPassword) || !/[a-zA-Z]/.test(newPassword)) {
                alert('New password must contain both letters and numbers');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                alert('New passwords do not match');
                return;
            }
            
            alert('Password changed successfully!');
            closePasswordModal();
            
            addActivityLog('Password Changed', 'Successfully changed account password');
        }

        function enableTwoFactor() {
            if (confirm('Enable two-factor authentication for your account?\nYou will need to set up an authenticator app.')) {
                alert('Two-factor authentication enabled!\nPlease scan the QR code with your authenticator app.');
            }
        }

        function viewSessions() {
            alert('Showing active sessions...\nIn a real application, this would show a list of active sessions.');
        }

        function viewLoginHistory() {
            alert('Showing login history...\nIn a real application, this would show detailed login history.');
        }

        function initializeToggleSwitches() {
            document.querySelectorAll('.toggle-switch input').forEach(switchElement => {
                switchElement.addEventListener('change', function() {
                    const isChecked = this.checked;
                    const notificationName = this.closest('.notification-item').querySelector('h5').textContent;
                    
                    console.log(`Notification "${notificationName}" ${isChecked ? 'enabled' : 'disabled'}`);
                });
            });
        }

        function saveNotificationSettings() {
            alert('Notification settings saved!');
        }

        function savePreferences() {
            const theme = document.getElementById('theme').value;
            const language = document.getElementById('language').value;
            const defaultView = document.getElementById('defaultView').value;
            const refreshRate = document.getElementById('refreshRate').value;
            
            alert(`Preferences saved!\nTheme: ${theme}\nLanguage: ${language}\nDefault View: ${defaultView}\nRefresh Rate: ${refreshRate} minutes`);
            
            if (theme === 'dark') {
                console.log('Applying dark mode...');
            }
        }

        function changeAvatar() {
            alert('Avatar change functionality\nIn a real application, this would allow uploading a new profile picture.');
        }

        function addActivityLog(title, description) {
            const activityLog = document.querySelector('.activity-log');
            const now = new Date();
            const timeString = now.toLocaleDateString('en-US', { 
                month: 'short', 
                day: 'numeric', 
                year: 'numeric' 
            }) + ', ' + now.toLocaleTimeString('en-US', { 
                hour: '2-digit', 
                minute: '2-digit' 
            });
            
            const activityItem = document.createElement('div');
            activityItem.className = 'activity-item';
            activityItem.innerHTML = `
                <div class="activity-icon system">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="activity-content">
                    <div class="activity-title">${title}</div>
                    <div class="activity-desc">${description}</div>
                    <div class="activity-time">${timeString}</div>
                </div>
            `;
            
            activityLog.insertBefore(activityItem, activityLog.firstChild);
        }
    </script>
</body>
</html>