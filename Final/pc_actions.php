<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$action = $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'];

switch($action) {
    case 'add':
        addPC($conn, $user_id);
        break;
    case 'edit':
        editPC($conn, $user_id);
        break;
    case 'delete':
        deletePC($conn, $user_id);
        break;
    default:
        header("Location: pc-overview.php");
        exit();
}

function addPC($conn, $user_id) {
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
        header("Location: pc-overview.php");
        exit();
    }
    
    if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
        $_SESSION['error'] = "Invalid IP address";
        header("Location: pc-overview.php");
        exit();
    }
    

    $check_stmt = $conn->prepare("SELECT computer_id FROM computers WHERE computer_name = ?");
    $check_stmt->bind_param("s", $pcName);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    if ($check_result->num_rows > 0) {
        $_SESSION['error'] = "PC name already exists";
        $check_stmt->close();
        header("Location: pc-overview.php");
        exit();
    }
    $check_stmt->close();
    
    $specifications_json = null;
    if (!empty($specifications)) {
        $spec_array = [
            'description' => $specifications
        ];
        $specifications_json = json_encode($spec_array, JSON_UNESCAPED_UNICODE);
        

        if (!json_validate($specifications_json)) {
            $_SESSION['error'] = "Invalid specifications format";
            header("Location: pc-overview.php");
            exit();
        }
    }
    

    $stmt = $conn->prepare("INSERT INTO computers (computer_name, lab_id, ip_address, mac_address, category, specifications, status, purchase_date, notes, last_check) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    
    if (!$stmt) {
        $_SESSION['error'] = "Database error: " . $conn->error;
        header("Location: pc-overview.php");
        exit();
    }
    

    $purchaseDate = (empty($purchaseDate) || $purchaseDate == '') ? null : $purchaseDate;
    
    $stmt->bind_param("sisssssss", 
        $pcName, 
        $labLocation, 
        $ipAddress, 
        $macAddress, 
        $pcCategory, 
        $specifications_json,
        $status, 
        $purchaseDate, 
        $notes
    );
    
    if ($stmt->execute()) {
        $description = "Added PC: " . $pcName;
        logActivity($conn, $user_id, 'create', 'pc_overview', $description);
        
        $_SESSION['success'] = "PC added successfully!";
    } else {
        $_SESSION['error'] = "Error adding PC: " . $stmt->error;
    }
    
    $stmt->close();
    header("Location: pc-overview.php");
    exit();
}

function editPC($conn, $user_id) {
    $computer_id = $_POST['computer_id'] ?? 0;
    $pcName = $_POST['pcName'] ?? '';
    $ipAddress = $_POST['ipAddress'] ?? '';
    $pcCategory = $_POST['pcCategory'] ?? '';
    $labLocation = $_POST['labLocation'] ?? '';
    $status = $_POST['status'] ?? '';
    $specifications = $_POST['specifications'] ?? '';
    $macAddress = $_POST['macAddress'] ?? '';
    $purchaseDate = $_POST['purchaseDate'] ?? null;
    $notes = $_POST['notes'] ?? '';
    
    if ($computer_id <= 0) {
        $_SESSION['error'] = "Invalid PC ID";
        header("Location: pc-overview.php");
        exit();
    }
    
    if (empty($pcName) || empty($ipAddress) || empty($pcCategory) || empty($labLocation) || empty($status)) {
        $_SESSION['error'] = "All required fields must be filled";
        header("Location: pc-overview.php");
        exit();
    }
    
    if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
        $_SESSION['error'] = "Invalid IP address";
        header("Location: pc-overview.php");
        exit();
    }
    
    $check_stmt = $conn->prepare("SELECT computer_id FROM computers WHERE computer_name = ? AND computer_id != ?");
    $check_stmt->bind_param("si", $pcName, $computer_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    if ($check_result->num_rows > 0) {
        $_SESSION['error'] = "PC name already exists";
        $check_stmt->close();
        header("Location: pc-overview.php");
        exit();
    }
    $check_stmt->close();
    

    $specifications_json = null;
    if (!empty($specifications)) {

        $spec_array = [
            'description' => $specifications
        ];
        $specifications_json = json_encode($spec_array, JSON_UNESCAPED_UNICODE);
        

        if (!json_validate($specifications_json)) {
            $_SESSION['error'] = "Invalid specifications format";
            header("Location: pc-overview.php");
            exit();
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
        header("Location: pc-overview.php");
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
        $description = "Updated PC: " . $pcName;
        logActivity($conn, $user_id, 'update', 'pc_overview', $description);
        
        $_SESSION['success'] = "PC updated successfully!";
    } else {
        $_SESSION['error'] = "Error updating PC: " . $stmt->error;
    }
    
    $stmt->close();
    header("Location: pc-overview.php");
    exit();
}

function deletePC($conn, $user_id) {
    $computer_id = $_POST['computer_id'] ?? 0;
    
    if ($computer_id <= 0) {
        $_SESSION['error'] = "Invalid PC ID";
        header("Location: pc-overview.php");
        exit();
    }
    
    $stmt = $conn->prepare("SELECT computer_name FROM computers WHERE computer_id = ?");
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
    
    $stmt = $conn->prepare("DELETE FROM computers WHERE computer_id = ?");
    $stmt->bind_param("i", $computer_id);
    
    if ($stmt->execute()) {
        $description = "Deleted PC: " . $pc['computer_name'];
        logActivity($conn, $user_id, 'delete', 'pc_overview', $description);
        
        $_SESSION['success'] = "PC deleted successfully!";
    } else {
        $_SESSION['error'] = "Error deleting PC: " . $stmt->error;
    }
    
    $stmt->close();
    header("Location: pc-overview.php");
    exit();
}

function logActivity($conn, $user_id, $activity_type, $module, $description) {
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity_type, module, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    $stmt->bind_param("isssss", $user_id, $activity_type, $module, $description, $ip_address, $user_agent);
    $stmt->execute();
    $stmt->close();
}

function json_validate($string) {
    if (empty($string)) {
        return true;
    }
    
    json_decode($string);
    return json_last_error() === JSON_ERROR_NONE;
}
?>