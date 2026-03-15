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

$action = $_GET['action'] ?? '';
$computer_id = $_GET['id'] ?? 0;

if ($action == 'delete' && $computer_id > 0) {
    $stmt = $conn->prepare("DELETE FROM computers WHERE computer_id = ?");
    $stmt->bind_param("i", $computer_id);
    if ($stmt->execute()) {
        $_SESSION['success'] = "PC deleted successfully!";
    } else {
        $_SESSION['error'] = "Error deleting PC: " . $conn->error;
    }
    $stmt->close();
    header("Location: pc-overview.php");
    exit();
}

$labs_query = "SELECT * FROM labs ORDER BY lab_id";
$labs_result = $conn->query($labs_query);
$lab_stats = [];

if ($labs_result->num_rows > 0) {
    while($lab = $labs_result->fetch_assoc()) {
        $lab_id = $lab['lab_id'];
        
        $total_query = "SELECT COUNT(*) as total FROM computers WHERE lab_id = $lab_id";
        $total_result = $conn->query($total_query);
        $total = $total_result->fetch_assoc()['total'];

        $online_query = "SELECT COUNT(*) as online FROM computers WHERE lab_id = $lab_id AND status = 'online'";
        $online_result = $conn->query($online_query);
        $online = $online_result->fetch_assoc()['online'];
        
        $maintenance_query = "SELECT COUNT(*) as maintenance FROM computers WHERE lab_id = $lab_id AND status = 'maintenance'";
        $maintenance_result = $conn->query($maintenance_query);
        $maintenance = $maintenance_result->fetch_assoc()['maintenance'];
        
        $offline_query = "SELECT COUNT(*) as offline FROM computers WHERE lab_id = $lab_id AND status = 'offline'";
        $offline_result = $conn->query($offline_query);
        $offline = $offline_result->fetch_assoc()['offline'];
        
        $reserved_query = "SELECT COUNT(*) as reserved FROM computers WHERE lab_id = $lab_id AND status = 'reserved'";
        $reserved_result = $conn->query($reserved_query);
        $reserved = $reserved_result->fetch_assoc()['reserved'];
        
        $lab_stats[] = [
            'lab' => $lab,
            'total' => $total,
            'online' => $online,
            'maintenance' => $maintenance,
            'offline' => $offline,
            'reserved' => $reserved
        ];
    }
}

$search = $_GET['search'] ?? '';
$lab_filter = $_GET['lab'] ?? '';
$status_filter = $_GET['status'] ?? '';

$where = "1=1";
if (!empty($search)) {
    $search_escaped = escape_string($conn, $search);
    $where .= " AND (c.computer_name LIKE '%$search_escaped%' OR c.ip_address LIKE '%$search_escaped%')";
}
if (!empty($lab_filter) && is_numeric($lab_filter)) {
    $where .= " AND c.lab_id = $lab_filter";
}
if (!empty($status_filter)) {
    $status_escaped = escape_string($conn, $status_filter);
    $where .= " AND c.status = '$status_escaped'";
}

$sql = "SELECT c.*, l.lab_name, l.lab_code, l.location, l.room_number 
        FROM computers c 
        LEFT JOIN labs l ON c.lab_id = l.lab_id 
        WHERE $where 
        ORDER BY c.computer_name LIMIT 100";
$result = $conn->query($sql);
$pc_list = [];
while ($row = $result->fetch_assoc()) {
    $pc_list[] = $row;
}

$sql = "SELECT * FROM labs ORDER BY lab_name";
$result = $conn->query($sql);
$all_labs = [];
while ($row = $result->fetch_assoc()) {
    $all_labs[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PC Overview - School Computer Laboratory</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/pc.css">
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
                <li class="active"><a href="pc-overview.php"><i class="fas fa-desktop"></i> PC Overview</a></li>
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
                <h2>Computer Laboratory PC Overview</h2>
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
                <h1><i class="fas fa-desktop"></i> PC Units Overview</h1>
                <div class="page-actions">
                    <button class="btn btn-success" onclick="openAddPCModal()">
                        <i class="fas fa-plus-circle"></i> Add New PC
                    </button>
                    <button class="btn btn-primary" onclick="exportPCData()">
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

            <section class="labs-overview">
                <h2 class="section-title"><i class="fas fa-building"></i> Computer Labs Overview</h2>
                <div class="lab-cards">
                    <?php foreach($lab_stats as $stat): 
                        $lab = $stat['lab'];
                        $lab_class = 'lab-' . strtolower(str_replace(' ', '-', preg_replace('/[^a-zA-Z0-9]/', '', $lab['lab_name'])));
                    ?>
                    <div class="lab-card <?php echo $lab_class; ?>">
                        <div class="lab-header">
                            <div class="lab-name"><?php echo $lab['lab_code']; ?> - <?php echo $lab['lab_name']; ?></div>
                            <div class="pc-count"><?php echo $stat['total']; ?></div>
                        </div>
                        <p><?php echo $lab['location']; ?>, Room <?php echo $lab['room_number']; ?></p>
                        <div class="lab-stats">
                            <div class="stat">
                                <div class="stat-value"><?php echo $stat['online']; ?></div>
                                <div class="stat-label">Online</div>
                            </div>
                            <div class="stat">
                                <div class="stat-value"><?php echo $stat['maintenance']; ?></div>
                                <div class="stat-label">Maintenance</div>
                            </div>
                            <div class="stat">
                                <div class="stat-value"><?php echo $stat['offline']; ?></div>
                                <div class="stat-label">Offline</div>
                            </div>
                            <div class="stat">
                                <div class="stat-value"><?php echo $stat['reserved']; ?></div>
                                <div class="stat-label">Reserved</div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    
                    <?php if (empty($lab_stats)): ?>
                    <div class="lab-card" style="grid-column: span 2;">
                        <div class="lab-header">
                            <div class="lab-name">No Labs Found</div>
                            <div class="pc-count">0</div>
                        </div>
                        <p>No laboratory data available</p>
                        <div class="lab-stats">
                            <div class="stat">
                                <div class="stat-value">0</div>
                                <div class="stat-label">Online</div>
                            </div>
                            <div class="stat">
                                <div class="stat-value">0</div>
                                <div class="stat-label">Offline</div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="pc-table">
                <div class="table-header">
                    <h2 class="section-title"><i class="fas fa-list"></i> All PC Units</h2>
                    <div class="search-filter">
                        <form method="GET" action="" class="filter-form" style="display: flex; gap: 10px; align-items: center;">
                            <input type="text" class="search-box" name="search" placeholder="Search PC..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                            <select class="filter-select" name="lab">
                                <option value="">All Labs</option>
                                <?php foreach ($all_labs as $lab): ?>
                                <option value="<?php echo $lab['lab_id']; ?>"
                                    <?php echo ($lab_filter == $lab['lab_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($lab['lab_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <select class="filter-select" name="status">
                                <option value="">All Status</option>
                                <option value="online" <?php echo ($status_filter == 'online') ? 'selected' : ''; ?>>Online</option>
                                <option value="offline" <?php echo ($status_filter == 'offline') ? 'selected' : ''; ?>>Offline</option>
                                <option value="maintenance" <?php echo ($status_filter == 'maintenance') ? 'selected' : ''; ?>>Maintenance</option>
                                <option value="reserved" <?php echo ($status_filter == 'reserved') ? 'selected' : ''; ?>>Reserved</option>
                            </select>
                            <button type="submit" class="btn" style="padding: 8px 15px;">
                                <i class="fas fa-search"></i> Filter
                            </button>
                            <a href="pc-overview.php" class="btn" style="background-color: #e9ecef; padding: 8px 15px;">
                                <i class="fas fa-redo"></i> Clear
                            </a>
                        </form>
                    </div>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>PC Name</th>
                            <th>IP Address</th>
                            <th>Category</th>
                            <th>Lab</th>
                            <th>Status</th>
                            <th>Last Check</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="pcTable">
                        <?php if (empty($pc_list)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #666;">
                                <i class="fas fa-desktop fa-2x" style="margin-bottom: 15px; display: block;"></i>
                                <h3>No PC units found</h3>
                                <p>Try changing your search filters or add new PC units</p>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($pc_list as $pc): 
                                $status_class = strtolower($pc['status']);
                                $status_text = ucfirst($pc['status']);
                                $last_check = $pc['last_check'] ? date('M d, Y H:i', strtotime($pc['last_check'])) : 'Never';
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($pc['computer_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($pc['ip_address']); ?></td>
                                <td><?php echo ucfirst($pc['category']); ?></td>
                                <td><?php echo htmlspecialchars($pc['lab_name']); ?></td>
                                <td><span class="status <?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                                <td><?php echo $last_check; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-primary" onclick="editPC(<?php echo $pc['computer_id']; ?>)" 
                                                style="padding: 5px 10px; font-size: 0.8rem; margin-right: 5px;">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-danger" onclick="confirmDeletePC(<?php echo $pc['computer_id']; ?>, '<?php echo htmlspecialchars($pc['computer_name']); ?>')"
                                                style="padding: 5px 10px; font-size: 0.8rem;">
                                            <i class="fas fa-trash"></i>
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
                <p>Computer Laboratory PC Overview &copy; <?php echo date('Y'); ?> | <span id="current-date"><?php echo date('M d, Y'); ?></span></p>
            </footer>
        </main>
    </div>

    <div id="pcModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-desktop"></i> <span id="modalTitle">Add New PC Unit</span></h3>
                <span class="modal-close" onclick="closePCModal()">&times;</span>
            </div>
            <div class="modal-body">
                <form id="pcForm" method="POST" action="pc_actions.php">
                    <input type="hidden" id="computer_id" name="computer_id" value="">
                    <input type="hidden" id="formAction" name="action" value="add">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="pcName">PC Name *</label>
                            <input type="text" class="form-control" id="pcName" name="pcName" 
                                   placeholder="e.g., CS-PC-01" required>
                        </div>
                        <div class="form-group">
                            <label for="ipAddress">IP Address *</label>
                            <input type="text" class="form-control" id="ipAddress" name="ipAddress" 
                                   placeholder="e.g., 192.168.1.101" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="pcCategory">Category *</label>
                            <select class="form-control" id="pcCategory" name="pcCategory" required>
                                <option value="">Select Category</option>
                                <option value="desktop">Desktop</option>
                                <option value="laptop">Laptop</option>
                                <option value="workstation">Workstation</option>
                                <option value="server">Server</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="labLocation">Lab Location *</label>
                            <select class="form-control" id="labLocation" name="labLocation" required>
                                <option value="">Select Lab</option>
                                <?php foreach ($all_labs as $lab): ?>
                                <option value="<?php echo $lab['lab_id']; ?>">
                                    <?php echo htmlspecialchars($lab['lab_name'] . ' - ' . $lab['location']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="status">Status *</label>
                            <select class="form-control" id="status" name="status" required>
                                <option value="">Select Status</option>
                                <option value="online">Online</option>
                                <option value="offline">Offline</option>
                                <option value="maintenance">Maintenance</option>
                                <option value="reserved">Reserved</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="macAddress">MAC Address</label>
                            <input type="text" class="form-control" id="macAddress" name="macAddress" 
                                   placeholder="e.g., 00:1A:2B:3C:4D:5E">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="specifications">Specifications</label>
                        <textarea class="form-control" id="specifications" name="specifications" 
                                  rows="3" placeholder="Enter PC specifications (CPU, RAM, Storage, GPU, etc.)"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Notes (Optional)</label>
                        <textarea class="form-control" id="notes" name="notes" 
                                  rows="2" placeholder="Additional information about this PC..."></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save"></i> Save PC
                        </button>
                        <button type="button" class="btn" onclick="closePCModal()" style="background-color: #e9ecef;">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <form id="deleteForm" action="pc_actions.php" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="computer_id" id="deleteComputerId">
    </form>

    <div id="confirmModal" class="modal" style="display: none;">
        <div class="modal-content" style="max-width: 400px;">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> <span id="confirmTitle">Delete PC Unit</span></h3>
                <span class="modal-close" onclick="closeConfirmModal()">&times;</span>
            </div>
            <div class="modal-body">
                <p id="confirmMessage">Are you sure you want to delete this PC unit? This action cannot be undone.</p>
                <div class="form-actions" style="justify-content: center; gap: 10px;">
                    <button type="button" class="btn btn-danger" onclick="submitDeleteForm()">
                        <i class="fas fa-trash"></i> Delete
                    </button>
                    <button type="button" class="btn" onclick="closeConfirmModal()" style="background-color: #e9ecef;">
                        Cancel
                    </button>
                </div>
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

    let deleteComputerId = null;
    let deletePcName = null;

    function openAddPCModal() {
        document.getElementById('modalTitle').textContent = 'Add New PC Unit';
        document.getElementById('formAction').value = 'add';
        document.getElementById('computer_id').value = '';
        document.getElementById('pcForm').reset();
        document.getElementById('pcModal').style.display = 'block';
    }

    function editPC(computerId) {
        window.location.href = 'pc_edit.php?id=' + computerId;
    }

    function confirmDeletePC(computerId, pcName) {
        deleteComputerId = computerId;
        deletePcName = pcName;
        
        document.getElementById('confirmTitle').textContent = 'Delete ' + pcName;
        document.getElementById('confirmMessage').textContent = 
            'Are you sure you want to delete PC unit "' + pcName + '"? This action cannot be undone.';
        document.getElementById('confirmModal').style.display = 'block';
    }

    function submitDeleteForm() {
        if (deleteComputerId) {
            document.getElementById('deleteComputerId').value = deleteComputerId;
            document.getElementById('deleteForm').submit();
        }
    }

    function closeConfirmModal() {
        document.getElementById('confirmModal').style.display = 'none';
        deleteComputerId = null;
        deletePcName = null;
    }

    function closePCModal() {
        document.getElementById('pcModal').style.display = 'none';
        document.getElementById('pcForm').reset();
    }

    function exportPCData() {
        const search = document.querySelector('input[name="search"]')?.value || '';
        const lab = document.querySelector('select[name="lab"]')?.value || '';
        const status = document.querySelector('select[name="status"]')?.value || '';
        
        let exportUrl = 'export_pc.php';
        const params = [];
        if (search) params.push(`search=${encodeURIComponent(search)}`);
        if (lab) params.push(`lab=${lab}`);
        if (status) params.push(`status=${status}`);
        
        if (params.length > 0) {
            exportUrl += '?' + params.join('&');
        }
        
        window.location.href = exportUrl;
    }
    </script>
</body>
</html>