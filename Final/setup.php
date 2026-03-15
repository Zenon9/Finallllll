<?php
require_once 'db.php';

echo "<h2>Setting up Lab Inventory System...</h2>";

$roles = [
    ['Administrator', 'Full system access'],
    ['Technician', 'Can manage maintenance and inventory'],
    ['Lab Manager', 'Can view reports and manage labs'],
    ['Viewer', 'Read-only access']
];

foreach ($roles as $role) {
    $role_name = escape_string($conn, $role[0]);
    $description = escape_string($conn, $role[1]);
    
    $sql = "INSERT IGNORE INTO roles (role_name, description) 
            VALUES ('$role_name', '$description')";
    
    if ($conn->query($sql)) {
        echo "Added role: $role_name<br>";
    } else {
        echo "Error adding role $role_name: " . $conn->error . "<br>";
    }
}

$sql = "INSERT IGNORE INTO departments (department_name, description) 
        VALUES ('IT Department', 'Information Technology Department')";
if ($conn->query($sql)) {
    echo "Added department: IT Department<br>";
} else {
    echo "Error adding department: " . $conn->error . "<br>";
}

$categories = [
    ['CPU', 'Central Processing Units', 'cpu'],
    ['RAM', 'Memory Modules', 'memory'],
    ['Storage', 'Hard Drives & SSDs', 'storage'],
    ['Motherboard', 'Mainboards', 'motherboard'],
    ['GPU', 'Graphics Cards', 'gpu'],
    ['PSU', 'Power Supply Units', 'power'],
    ['Peripherals', 'Keyboards, Mice, Monitors', 'peripheral']
];

foreach ($categories as $category) {
    $name = escape_string($conn, $category[0]);
    $desc = escape_string($conn, $category[1]);
    $icon = escape_string($conn, $category[2]);
    
    $sql = "INSERT IGNORE INTO categories (category_name, description, icon) 
            VALUES ('$name', '$desc', '$icon')";
    if ($conn->query($sql)) {
        echo "Added category: $name<br>";
    } else {
        echo "Error adding category $name: " . $conn->error . "<br>";
    }
}

$labs = [
    ['CS101', 'Computer Science Lab 1', 'Main Building', 'Room 101', 30],
    ['ENGG202', 'Engineering Lab', 'Engineering Block', 'Room 202', 25],
    ['BIO305', 'Biology Computer Lab', 'Science Building', 'Room 305', 20]
];

foreach ($labs as $lab) {
    $lab_code = escape_string($conn, $lab[0]);
    $lab_name = escape_string($conn, $lab[1]);
    $building = escape_string($conn, $lab[2]);
    $room = escape_string($conn, $lab[3]);
    $capacity = (int)$lab[4];
    
    $sql = "INSERT IGNORE INTO labs (lab_code, lab_name, building, room_number, capacity) 
            VALUES ('$lab_code', '$lab_name', '$building', '$room', $capacity)";
    if ($conn->query($sql)) {
        echo "Added lab: $lab_name ($lab_code)<br>";
    } else {
        echo "Error adding lab $lab_name: " . $conn->error . "<br>";
    }
}

$sql = "SELECT role_id FROM roles WHERE role_name = 'Administrator' LIMIT 1";
$result = $conn->query($sql);
if ($result->num_rows > 0) {
    $admin_role = $result->fetch_assoc();
    $role_id = $admin_role['role_id'];
    
    $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
    $sql = "INSERT IGNORE INTO users (
                employee_id, first_name, last_name, email, 
                password_hash, role_id, status
            ) VALUES (
                'ADMIN001',
                'Admin',
                'User',
                'admin@lab.edu',
                '$admin_password',
                $role_id,
                'active'
            )";
    
    if ($conn->query($sql)) {
        echo "Admin user created: admin@lab.edu / admin123<br>";
    } else {
        echo "Error creating admin: " . $conn->error . "<br>";
    }
} else {
    echo "Error: Administrator role not found!<br>";
}

$category_map = [];
$sql = "SELECT category_id, category_name FROM categories";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) {
    $category_map[$row['category_name']] = $row['category_id'];
}

$components = [
    ['CPU-001', 'Intel Core i5-12400', 'CPU', '6 cores, 12 threads, 2.5GHz base', 10, 299.99],
    ['RAM-001', 'Corsair Vengeance 16GB DDR4', 'RAM', '3200MHz, CL16', 25, 89.99],
    ['SSD-001', 'Samsung 970 EVO Plus 1TB', 'Storage', 'NVMe M.2 SSD', 15, 129.99],
    ['MB-001', 'ASUS PRIME B660M-A', 'Motherboard', 'LGA 1700, DDR4', 8, 149.99],
    ['GPU-001', 'NVIDIA GeForce RTX 3060', 'GPU', '12GB GDDR6', 6, 329.99]
];

foreach ($components as $component) {
    $sku = escape_string($conn, $component[0]);
    $name = escape_string($conn, $component[1]);
    $category_name = $component[2];
    $description = escape_string($conn, $component[3]);
    $stock = (int)$component[4];
    $price = (float)$component[5];
    
    if (isset($category_map[$category_name])) {
        $category_id = $category_map[$category_name];
        
        $sql = "INSERT IGNORE INTO components (
                    sku, component_name, category_id, description, 
                    current_stock, unit_price, status, created_at
                ) VALUES (
                    '$sku', '$name', $category_id, '$description',
                    $stock, $price, 'in_stock', NOW()
                )";
        
        if ($conn->query($sql)) {
            echo "Added component: $name ($sku)<br>";
        } else {
            echo "Error adding component $name: " . $conn->error . "<br>";
        }
    } else {
        echo "Skipping component $name - category '$category_name' not found<br>";
    }
}

$lab_map = [];
$sql = "SELECT lab_id, lab_code FROM labs";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) {
    $lab_map[$row['lab_code']] = $row['lab_id'];
}

$computers = [
    ['PC-CS101-01', 'CS101', '192.168.1.10', 'desktop', 'online'],
    ['PC-CS101-02', 'CS101', '192.168.1.11', 'desktop', 'online'],
    ['PC-ENGG202-01', 'ENGG202', '192.168.2.10', 'workstation', 'maintenance'],
    ['PC-BIO305-01', 'BIO305', '192.168.3.10', 'desktop', 'online'],
    ['PC-BIO305-02', 'BIO305', '192.168.3.11', 'desktop', 'offline']
];

foreach ($computers as $computer) {
    $computer_name = escape_string($conn, $computer[0]);
    $lab_code = $computer[1];
    $ip_address = escape_string($conn, $computer[2]);
    $category = escape_string($conn, $computer[3]);
    $status = escape_string($conn, $computer[4]);
    
    if (isset($lab_map[$lab_code])) {
        $lab_id = $lab_map[$lab_code];
        
        $sql = "INSERT IGNORE INTO computers (
                    computer_name, lab_id, ip_address, category, status, created_at
                ) VALUES (
                    '$computer_name', $lab_id, '$ip_address', '$category', '$status', NOW()
                )";
        
        if ($conn->query($sql)) {
            echo "Added computer: $computer_name<br>";
        } else {
            echo "Error adding computer $computer_name: " . $conn->error . "<br>";
        }
    } else {
        echo "Skipping computer $computer_name - lab '$lab_code' not found<br>";
    }
}

echo "<h3 style='color: green; margin-top: 30px;'>✅ Setup Complete!</h3>";
echo "<p><strong>You can now login with:</strong></p>";
echo "<p>📧 Email: <strong>admin@lab.edu</strong></p>";
echo "<p>🔑 Password: <strong>admin123</strong></p>";
echo "<br>";
echo "<p><a href='index.php' style='background: #4dabf7; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Login Page</a></p>";
?>