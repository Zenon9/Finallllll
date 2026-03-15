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

$computer_id = $_GET['id'] ?? 0;

if ($computer_id <= 0) {
    $_SESSION['error'] = "Invalid PC ID";
    header("Location: pc-overview.php");
    exit();
}

$stmt = $conn->prepare("SELECT c.*, l.lab_name, l.lab_code, l.location, l.room_number 
                        FROM computers c 
                        LEFT JOIN labs l ON c.lab_id = l.lab_id 
                        WHERE c.computer_id = ?");
$stmt->bind_param("i", $computer_id);
$stmt->execute();
$result = $stmt->get_result();
$pc = $result->fetch_assoc();
$stmt->close();

if (!$pc) {
    $_SESSION['error'] = "PC not found";
    header("Location: pc-overview.php");
    exit();
}

$sql = "SELECT * FROM labs ORDER BY lab_name";
$result = $conn->query($sql);
$all_labs = [];
while ($row = $result->fetch_assoc()) {
    $all_labs[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $pcName = $_POST['pcName'] ?? '';
    $ipAddress = $_POST['ipAddress'] ?? '';
    $pcCategory = $_POST['pcCategory'] ?? '';
    $labLocation = $_POST['labLocation'] ?? '';
    $status = $_POST['status'] ?? '';
    $specifications = $_POST['specifications'] ?? '';
    $macAddress = $_POST['macAddress'] ?? '';
    $purchaseDate = $_POST['purchaseDate'] ?? null;
    $notes = $_POST['notes'] ?? '';
    
    if (empty($pcName) || empty($ipAddress) || empty($pcCategory) || empty($labLocation) || empty($status)) {
        $_SESSION['error'] = "All required fields must be filled";
        header("Location: pc_edit.php?id=" . $computer_id);
        exit();
    }
    

    if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
        $_SESSION['error'] = "Invalid IP address format";
        header("Location: pc_edit.php?id=" . $computer_id);
        exit();
    }
    

    $check_stmt = $conn->prepare("SELECT computer_id FROM computers WHERE computer_name = ? AND computer_id != ?");
    $check_stmt->bind_param("si", $pcName, $computer_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    if ($check_result->num_rows > 0) {
        $_SESSION['error'] = "PC name already exists";
        $check_stmt->close();
        header("Location: pc_edit.php?id=" . $computer_id);
        exit();
    }
    $check_stmt->close();
    

    $specifications_json = null;
    if (!empty($specifications)) {
        $decoded = json_decode($specifications, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $specifications_json = $specifications;
        } else {
            $spec_array = [
                'description' => $specifications
            ];
            $specifications_json = json_encode($spec_array, JSON_UNESCAPED_UNICODE);
        }
    }
    
    $stmt = $conn->prepare("UPDATE computers SET 
        computer_name = ?, 
        lab_id = ?, 
        ip_address = ?, 
        mac_address = ?, 
        category = ?, 
        specifications = ?, 
        status = ?, 
        purchase_date = ?, 
        notes = ?, 
        updated_at = NOW() 
        WHERE computer_id = ?");
    
    if (!$stmt) {
        $_SESSION['error'] = "Database error: " . $conn->error;
        header("Location: pc_edit.php?id=" . $computer_id);
        exit();
    }
    
    $purchaseDate = (empty($purchaseDate) || $purchaseDate == '') ? null : $purchaseDate;
    
    $stmt->bind_param("sisssssssi", 
        $pcName, 
        $labLocation, 
        $ipAddress, 
        $macAddress, 
        $pcCategory, 
        $specifications_json, 
        $status, 
        $purchaseDate, 
        $notes,
        $computer_id
    );
    
    if ($stmt->execute()) {
$log_stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity_type, module, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
$activity_type = 'update';
$module = 'pc_overview';
$description = "Updated PC: " . $pcName;
$ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

$log_stmt->bind_param("isssss", $user_id, $activity_type, $module, $description, $ip_address, $user_agent);
$log_stmt->execute();
$log_stmt->close();
        
        $_SESSION['success'] = "PC updated successfully!";
        $stmt->close();
        header("Location: pc-overview.php");
        exit();
    } else {
        $_SESSION['error'] = "Error updating PC: " . $stmt->error;
        $stmt->close();
        header("Location: pc_edit.php?id=" . $computer_id);
        exit();
    }
}

$specs_display = '';
if (!empty($pc['specifications'])) {
    $specs_array = json_decode($pc['specifications'], true);
    if (is_array($specs_array)) {
        if (isset($specs_array['description'])) {
            $specs_display = $specs_array['description'];
        } else {
            $specs_display = implode(', ', array_map(
                function($key, $value) {
                    return "$key: $value";
                },
                array_keys($specs_array),
                array_values($specs_array)
            ));
        }
    } else {
        $specs_display = $pc['specifications'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit PC - School Computer Laboratory</title>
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
                <h2>Edit PC Unit</h2>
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
                <h1><i class="fas fa-edit"></i> Edit PC Unit: <?php echo htmlspecialchars($pc['computer_name']); ?></h1>
                <div class="page-actions">
                    <a href="pc-overview.php" class="btn" style="background-color: #e9ecef;">
                        <i class="fas fa-arrow-left"></i> Back to Overview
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

            <section class="edit-form-section">
                <div class="form-container">
                    <form method="POST" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="pcName">PC Name *</label>
                                <input type="text" class="form-control" id="pcName" name="pcName" 
                                       value="<?php echo htmlspecialchars($pc['computer_name']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="ipAddress">IP Address *</label>
                                <input type="text" class="form-control" id="ipAddress" name="ipAddress" 
                                       value="<?php echo htmlspecialchars($pc['ip_address']); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="pcCategory">Category *</label>
                                <select class="form-control" id="pcCategory" name="pcCategory" required>
                                    <option value="">Select Category</option>
                                    <option value="desktop" <?php echo ($pc['category'] == 'desktop') ? 'selected' : ''; ?>>Desktop</option>
                                    <option value="laptop" <?php echo ($pc['category'] == 'laptop') ? 'selected' : ''; ?>>Laptop</option>
                                    <option value="workstation" <?php echo ($pc['category'] == 'workstation') ? 'selected' : ''; ?>>Workstation</option>
                                    <option value="server" <?php echo ($pc['category'] == 'server') ? 'selected' : ''; ?>>Server</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="labLocation">Lab Location *</label>
                                <select class="form-control" id="labLocation" name="labLocation" required>
                                    <option value="">Select Lab</option>
                                    <?php foreach ($all_labs as $lab): ?>
                                    <option value="<?php echo $lab['lab_id']; ?>"
                                        <?php echo ($pc['lab_id'] == $lab['lab_id']) ? 'selected' : ''; ?>>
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
                                    <option value="online" <?php echo ($pc['status'] == 'online') ? 'selected' : ''; ?>>Online</option>
                                    <option value="offline" <?php echo ($pc['status'] == 'offline') ? 'selected' : ''; ?>>Offline</option>
                                    <option value="maintenance" <?php echo ($pc['status'] == 'maintenance') ? 'selected' : ''; ?>>Maintenance</option>
                                    <option value="reserved" <?php echo ($pc['status'] == 'reserved') ? 'selected' : ''; ?>>Reserved</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="macAddress">MAC Address</label>
                                <input type="text" class="form-control" id="macAddress" name="macAddress" 
                                       value="<?php echo htmlspecialchars($pc['mac_address'] ?? ''); ?>"
                                       placeholder="e.g., 00:1A:2B:3C:4D:5E">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="purchaseDate">Purchase Date</label>
                                <input type="date" class="form-control" id="purchaseDate" name="purchaseDate" 
                                       value="<?php echo !empty($pc['purchase_date']) ? htmlspecialchars($pc['purchase_date']) : ''; ?>">
                            </div>
                            <div class="form-group">
                                <label for="lastCheck">Last Check</label>
                                <input type="text" class="form-control" id="lastCheck" 
                                       value="<?php echo !empty($pc['last_check']) ? date('M d, Y H:i', strtotime($pc['last_check'])) : 'Never'; ?>" 
                                       disabled>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="specifications">Specifications</label>
                            <textarea class="form-control" id="specifications" name="specifications" 
                                      rows="4" placeholder="Enter PC specifications (CPU, RAM, Storage, GPU, etc.)"><?php echo htmlspecialchars($specs_display); ?></textarea>
                            <small class="form-text">Enter specifications as plain text or valid JSON</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="notes">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" 
                                      rows="3" placeholder="Additional information about this PC..."><?php echo htmlspecialchars($pc['notes'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="pc-info">
                            <h3><i class="fas fa-info-circle"></i> PC Information</h3>
                            <div class="info-grid">
                                <div class="info-item">
                                    <span class="info-label">Lab:</span>
                                    <span class="info-value"><?php echo htmlspecialchars($pc['lab_name']); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Location:</span>
                                    <span class="info-value"><?php echo htmlspecialchars($pc['location']); ?>, Room <?php echo htmlspecialchars($pc['room_number']); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Created:</span>
                                    <span class="info-value"><?php echo !empty($pc['created_at']) ? date('M d, Y', strtotime($pc['created_at'])) : 'Unknown'; ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Last Updated:</span>
                                    <span class="info-value"><?php echo !empty($pc['updated_at']) ? date('M d, Y', strtotime($pc['updated_at'])) : 'Never'; ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Update PC
                            </button>
                            <a href="pc-overview.php" class="btn" style="background-color: #e9ecef;">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="button" class="btn btn-danger" onclick="confirmDelete()">
                                <i class="fas fa-trash"></i> Delete PC
                            </button>
                        </div>
                    </form>
                </div>
            </section>

            <footer class="footer">
                <p>Edit PC Unit &copy; <?php echo date('Y'); ?></p>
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
    });

    function confirmDelete() {
        if (confirm('Are you sure you want to delete this PC? This action cannot be undone.')) {
            window.location.href = 'pc-overview.php?action=delete&id=<?php echo $computer_id; ?>';
        }
    }
    </script>
    
    <style>
    .edit-form-section {
        background: white;
        border-radius: 8px;
        padding: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }
    
    .form-container {
        max-width: 800px;
        margin: 0 auto;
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
    
    .pc-info {
        background: #f8f9fa;
        border-radius: 6px;
        padding: 20px;
        margin: 25px 0;
        border-left: 4px solid #4dabf7;
    }
    
    .pc-info h3 {
        margin-top: 0;
        margin-bottom: 15px;
        color: #333;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 15px;
    }
    
    .info-item {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px solid #e9ecef;
    }
    
    .info-item:last-child {
        border-bottom: none;
    }
    
    .info-label {
        font-weight: 500;
        color: #495057;
    }
    
    .info-value {
        color: #212529;
        font-weight: 400;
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
    
    .btn-danger {
        background-color: #fa5252;
        color: white;
    }
    
    .btn-danger:hover {
        background-color: #e03131;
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
    </style>
</body>
</html>