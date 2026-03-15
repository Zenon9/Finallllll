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


$component_id = $_GET['id'] ?? 0;

if ($component_id <= 0) {
    $_SESSION['error'] = "Invalid component ID";
    header("Location: inventory.php");
    exit();
}


$stmt = $conn->prepare("SELECT c.*, cat.category_name 
                        FROM components c 
                        LEFT JOIN categories cat ON c.category_id = cat.category_id 
                        WHERE c.component_id = ?");
$stmt->bind_param("i", $component_id);
$stmt->execute();
$result = $stmt->get_result();
$component = $result->fetch_assoc();
$stmt->close();

if (!$component) {
    $_SESSION['error'] = "Component not found";
    header("Location: inventory.php");
    exit();
}


$sql = "SELECT * FROM categories ORDER BY category_name";
$result = $conn->query($sql);
$all_categories = [];
while ($row = $result->fetch_assoc()) {
    $all_categories[] = $row;
}


if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action == 'update') {
        $sku = $_POST['sku'] ?? '';
        $component_name = $_POST['component_name'] ?? '';
        $category_id = $_POST['category_id'] ?? '';
        $description = $_POST['description'] ?? '';
        $current_stock = $_POST['current_stock'] ?? 0;
        $min_stock = $_POST['min_stock'] ?? 5;
        $max_stock = $_POST['max_stock'] ?? 100;
        $unit_price = $_POST['unit_price'] ?? null;
        

        if (empty($sku) || empty($component_name) || empty($category_id)) {
            $_SESSION['error'] = "SKU, Component Name, and Category are required";
            header("Location: edit_inventory.php?id=" . $component_id);
            exit();
        }
        

        if ($current_stock < 0 || $min_stock < 0 || $max_stock < 0) {
            $_SESSION['error'] = "Stock levels cannot be negative";
            header("Location: edit_inventory.php?id=" . $component_id);
            exit();
        }
        
        if ($min_stock > $max_stock) {
            $_SESSION['error'] = "Minimum stock cannot be greater than maximum stock";
            header("Location: edit_inventory.php?id=" . $component_id);
            exit();
        }
        

        $check_stmt = $conn->prepare("SELECT component_id FROM components WHERE sku = ? AND component_id != ?");
        $check_stmt->bind_param("si", $sku, $component_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        if ($check_result->num_rows > 0) {
            $_SESSION['error'] = "SKU already exists";
            $check_stmt->close();
            header("Location: edit_inventory.php?id=" . $component_id);
            exit();
        }
        $check_stmt->close();
        

        $total_value = null;
        if (!empty($unit_price) && is_numeric($unit_price) && is_numeric($current_stock)) {
            $total_value = $unit_price * $current_stock;
        }
        

        $status = 'in_stock';
        if ($current_stock == 0) {
            $status = 'out_of_stock';
        } elseif ($current_stock <= $min_stock) {
            $status = 'low_stock';
        }
        

        $stmt = $conn->prepare("UPDATE components SET 
            sku = ?, 
            component_name = ?, 
            category_id = ?, 
            description = ?, 
            current_stock = ?, 
            min_stock = ?, 
            max_stock = ?, 
            unit_price = ?, 
            total_value = ?, 
            status = ?, 
            updated_at = NOW() 
            WHERE component_id = ?");
        
        if (!$stmt) {
            $_SESSION['error'] = "Database error: " . $conn->error;
            header("Location: edit_inventory.php?id=" . $component_id);
            exit();
        }
        

        $unit_price = (empty($unit_price) || $unit_price == '') ? null : $unit_price;
        
        $stmt->bind_param("ssisiiiddsi", 
            $sku, 
            $component_name, 
            $category_id, 
            $description, 
            $current_stock, 
            $min_stock, 
            $max_stock, 
            $unit_price, 
            $total_value, 
            $status,
            $component_id
        );
        
        if ($stmt->execute()) {

            $log_stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity_type, module, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
            $activity_type = 'update';
            $module = 'inventory';
            $log_description = "Updated inventory item: " . $component_name;
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            
            $log_stmt->bind_param("isssss", $user_id, $activity_type, $module, $log_description, $ip_address, $user_agent);
            $log_stmt->execute();
            $log_stmt->close();
            
            $_SESSION['success'] = "Component updated successfully!";
            $stmt->close();
            header("Location: inventory.php");
            exit();
        } else {
            $_SESSION['error'] = "Error updating component: " . $stmt->error;
            $stmt->close();
            header("Location: edit_inventory.php?id=" . $component_id);
            exit();
        }
    } elseif ($action == 'delete') {

        $stmt = $conn->prepare("DELETE FROM components WHERE component_id = ?");
        $stmt->bind_param("i", $component_id);
        
        if ($stmt->execute()) {

            $log_stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity_type, module, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
            $activity_type = 'delete';
            $module = 'inventory';
            $log_description = "Deleted inventory item: " . $component['component_name'];
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            
            $log_stmt->bind_param("isssss", $user_id, $activity_type, $module, $log_description, $ip_address, $user_agent);
            $log_stmt->execute();
            $log_stmt->close();
            
            $_SESSION['success'] = "Component deleted successfully!";
            $stmt->close();
            header("Location: inventory.php");
            exit();
        } else {
            $_SESSION['error'] = "Error deleting component: " . $stmt->error;
            $stmt->close();
            header("Location: edit_inventory.php?id=" . $component_id);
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
    <title>Edit Inventory - School Computer Laboratory</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/inven.css">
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
                <h2>Edit Inventory Item</h2>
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
                <h1><i class="fas fa-edit"></i> Edit Component: <?php echo htmlspecialchars($component['component_name']); ?></h1>
                <div class="page-actions">
                    <a href="inventory.php" class="btn" style="background-color: #e9ecef;">
                        <i class="fas fa-arrow-left"></i> Back to Inventory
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
                        <input type="hidden" name="action" value="update">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="sku">SKU *</label>
                                <input type="text" class="form-control" id="sku" name="sku" 
                                       value="<?php echo htmlspecialchars($component['sku']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="component_name">Component Name *</label>
                                <input type="text" class="form-control" id="component_name" name="component_name" 
                                       value="<?php echo htmlspecialchars($component['component_name']); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="category_id">Category *</label>
                                <select class="form-control" id="category_id" name="category_id" required>
                                    <option value="">Select Category</option>
                                    <?php foreach ($all_categories as $category): ?>
                                    <option value="<?php echo $category['category_id']; ?>"
                                        <?php echo ($component['category_id'] == $category['category_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="current_stock">Current Stock *</label>
                                <input type="number" class="form-control" id="current_stock" name="current_stock" 
                                       value="<?php echo $component['current_stock']; ?>" min="0" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="min_stock">Minimum Stock *</label>
                                <input type="number" class="form-control" id="min_stock" name="min_stock" 
                                       value="<?php echo $component['min_stock']; ?>" min="0" required>
                            </div>
                            <div class="form-group">
                                <label for="max_stock">Maximum Stock</label>
                                <input type="number" class="form-control" id="max_stock" name="max_stock" 
                                       value="<?php echo $component['max_stock']; ?>" min="1">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="unit_price">Unit Price ($)</label>
                                <input type="number" class="form-control" id="unit_price" name="unit_price" 
                                       value="<?php echo $component['unit_price'] ?? ''; ?>" min="0" step="0.01">
                            </div>
                            <div class="form-group">
                                <label for="total_value">Total Value ($)</label>
                                <input type="text" class="form-control" id="total_value" 
                                       value="<?php echo $component['total_value'] ? '$' . number_format($component['total_value'], 2) : 'Not calculated'; ?>" 
                                       disabled>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea class="form-control" id="description" name="description" 
                                      rows="4" placeholder="Enter component description..."><?php echo htmlspecialchars($component['description'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="component-info">
                            <h3><i class="fas fa-info-circle"></i> Component Information</h3>
                            <div class="info-grid">
                                <div class="info-item">
                                    <span class="info-label">Status:</span>
                                    <span class="info-value">
                                        <?php 
                                        $status_class = '';
                                        $status_text = '';
                                        switch ($component['status']) {
                                            case 'in_stock':
                                                $status_class = 'in-stock';
                                                $status_text = 'In Stock';
                                                break;
                                            case 'low_stock':
                                                $status_class = 'low-stock';
                                                $status_text = 'Low Stock';
                                                break;
                                            case 'out_of_stock':
                                                $status_class = 'out-of-stock';
                                                $status_text = 'Out of Stock';
                                                break;
                                            default:
                                                $status_class = '';
                                                $status_text = $component['status'];
                                        }
                                        echo '<span class="status ' . $status_class . '">' . $status_text . '</span>';
                                        ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Created:</span>
                                    <span class="info-value"><?php echo !empty($component['created_at']) ? date('M d, Y H:i', strtotime($component['created_at'])) : 'Unknown'; ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Last Updated:</span>
                                    <span class="info-value"><?php echo !empty($component['updated_at']) ? date('M d, Y H:i', strtotime($component['updated_at'])) : 'Never'; ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Stock Status:</span>
                                    <span class="info-value">
                                        <?php 
                                        $stock_percentage = ($component['current_stock'] / $component['max_stock']) * 100;
                                        echo $component['current_stock'] . ' of ' . $component['max_stock'] . ' (' . round($stock_percentage, 1) . '%)';
                                        ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Update Component
                            </button>
                            <a href="inventory.php" class="btn" style="background-color: #e9ecef;">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="button" class="btn btn-danger" onclick="confirmDelete()">
                                <i class="fas fa-trash"></i> Delete Component
                            </button>
                        </div>
                    </form>
                    
                    <form id="deleteForm" method="POST" action="" style="display: none;">
                        <input type="hidden" name="action" value="delete">
                    </form>
                </div>
            </section>

            <footer class="footer">
                <p>Edit Inventory Item &copy; <?php echo date('Y'); ?></p>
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
        
        const unitPriceInput = document.getElementById('unit_price');
        const stockInput = document.getElementById('current_stock');
        const totalValueInput = document.getElementById('total_value');
        
        function calculateTotalValue() {
            const unitPrice = parseFloat(unitPriceInput.value) || 0;
            const stock = parseInt(stockInput.value) || 0;
            
            if (unitPrice > 0 && stock > 0) {
                const totalValue = unitPrice * stock;
                totalValueInput.value = '$' + totalValue.toFixed(2);
            } else {
                totalValueInput.value = 'Not calculated';
            }
        }
        
        if (unitPriceInput && stockInput) {
            unitPriceInput.addEventListener('input', calculateTotalValue);
            stockInput.addEventListener('input', calculateTotalValue);
        }
    });

    function confirmDelete() {
        if (confirm('Are you sure you want to delete this component?\n\nThis action cannot be undone and will also delete all associated stock transactions.')) {
            document.getElementById('deleteForm').submit();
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
    
    .component-info {
        background: #f8f9fa;
        border-radius: 6px;
        padding: 20px;
        margin: 25px 0;
        border-left: 4px solid #4dabf7;
    }
    
    .component-info h3 {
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
    
    .status {
        padding: 4px 10px;
        border-radius: 4px;
        font-size: 0.85em;
        font-weight: 500;
    }
    
    .status.in-stock {
        background-color: #d4edda;
        color: #155724;
    }
    
    .status.low-stock {
        background-color: #fff3cd;
        color: #856404;
    }
    
    .status.out-of-stock {
        background-color: #f8d7da;
        color: #721c24;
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