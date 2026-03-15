<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    sendResponse(['success' => false, 'error' => 'Unauthorized'], 401);
}

$action = $_GET['action'] ?? '';

function sendResponse($data, $status = 200) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    header('Content-Type: application/json');
    http_response_code($status);
    echo json_encode($data);
    exit;
}

switch ($action) {
    case 'add_inventory':
        addInventory();
        break;
        
    case 'add_stock_transaction':
        addStockTransaction();
        break;
        
    case 'update_inventory':
        updateInventory();
        break;
        
    case 'get_inventory':
        getInventory();
        break;
        
    default:
        sendResponse(['success' => false, 'error' => 'Invalid action: ' . $action], 404);
}


function addInventory() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        sendResponse(['success' => false, 'error' => 'Invalid JSON input'], 400);
    }
    
    $required = ['sku', 'component_name', 'category_name', 'current_stock'];
    $missing = [];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            $missing[] = $field;
        }
    }
    
    if (!empty($missing)) {
        sendResponse(['success' => false, 'error' => 'Missing: ' . implode(', ', $missing)], 400);
    }
    

    $sku = $conn->real_escape_string($input['sku']);
    $name = $conn->real_escape_string($input['component_name']);
    $category = $conn->real_escape_string($input['category_name']);
    $stock = (int)$input['current_stock'];
    $min_stock = isset($input['min_stock']) ? (int)$input['min_stock'] : 5;
    $description = isset($input['description']) ? $conn->real_escape_string($input['description']) : '';
    

    $check = $conn->query("SELECT component_id FROM components WHERE sku = '$sku'");
    if ($check->num_rows > 0) {
        sendResponse(['success' => false, 'error' => 'SKU already exists'], 400);
    }
    

    $cat_result = $conn->query("SELECT category_id FROM categories WHERE category_name = '$category'");
    if ($cat_result->num_rows > 0) {
        $category_id = $cat_result->fetch_assoc()['category_id'];
    } else {
        $conn->query("INSERT INTO categories (category_name) VALUES ('$category')");
        $category_id = $conn->insert_id;
    }
    

    $status = 'in_stock';
    if ($stock <= 0) $status = 'out_of_stock';
    elseif ($stock <= $min_stock) $status = 'low_stock';

    $sql = "INSERT INTO components (sku, component_name, category_id, description, 
            current_stock, min_stock, status, created_at) 
            VALUES ('$sku', '$name', $category_id, '$description', 
            $stock, $min_stock, '$status', NOW())";
    
    if ($conn->query($sql)) {
        $id = $conn->insert_id;
        

        $user_id = $_SESSION['user_id'];
        $conn->query("INSERT INTO activity_logs (user_id, activity_type, description) 
                     VALUES ($user_id, 'create', 'Added: $name')");
        
        sendResponse([
            'success' => true,
            'message' => 'Component added',
            'id' => $id
        ]);
    } else {
        sendResponse(['success' => false, 'error' => 'Database error: ' . $conn->error], 500);
    }
}

function addStockTransaction() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        sendResponse(['success' => false, 'error' => 'Invalid JSON'], 400);
    }
    

    $required = ['component_id', 'transaction_type', 'quantity'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            sendResponse(['success' => false, 'error' => "Missing: $field"], 400);
        }
    }
    
    $component_id = (int)$input['component_id'];
    $type = $conn->real_escape_string($input['transaction_type']);
    $quantity = (int)$input['quantity'];
    $reason = isset($input['reason']) ? $conn->real_escape_string($input['reason']) : '';
    $notes = isset($input['notes']) ? $conn->real_escape_string($input['notes']) : '';
    $user_id = $_SESSION['user_id'];
    

    if (!in_array($type, ['stock_in', 'stock_out'])) {
        sendResponse(['success' => false, 'error' => 'Invalid type'], 400);
    }
    

    $conn->begin_transaction();
    
    try {

        $sql = "SELECT current_stock, min_stock, component_name 
                FROM components 
                WHERE component_id = $component_id FOR UPDATE";
        $result = $conn->query($sql);
        
        if ($result->num_rows === 0) {
            throw new Exception('Component not found');
        }
        
        $row = $result->fetch_assoc();
        $current = $row['current_stock'];
        $min = $row['min_stock'];
        $name = $row['component_name'];
        

        if ($type === 'stock_in') {
            $new_stock = $current + $quantity;
        } else {
            if ($quantity > $current) {
                throw new Exception("Not enough stock. Available: $current");
            }
            $new_stock = $current - $quantity;
        }
        

        $update_sql = "UPDATE components SET current_stock = $new_stock WHERE component_id = $component_id";
        if (!$conn->query($update_sql)) {
            throw new Exception('Failed to update stock');
        }
        

        $status = 'in_stock';
        if ($new_stock <= 0) {
            $status = 'out_of_stock';
        } elseif ($new_stock <= $min) {
            $status = 'low_stock';
        }
        
        $conn->query("UPDATE components SET status = '$status' WHERE component_id = $component_id");
        
            $trans_sql = "INSERT INTO stock_transactions 
             (component_id, transaction_type, quantity, previous_stock, new_stock,
              reason, notes, created_by, transaction_date)
             VALUES ($component_id, '$type', $quantity, $current, $new_stock,
             '$reason', '$notes', $user_id, NOW())";
        
        if (!$conn->query($trans_sql)) {
            throw new Exception('Failed to record transaction');
        }
        

        $conn->query("INSERT INTO activity_logs (user_id, activity_type, description) 
                     VALUES ($user_id, 'stock_$type', '$type $quantity of $name')");
        
        $conn->commit();
        
        sendResponse([
            'success' => true,
            'message' => "Stock $type successful",
            'new_stock' => $new_stock,
            'status' => $status
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        sendResponse(['success' => false, 'error' => $e->getMessage()], 500);
    }
}

function updateInventory() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($_GET['id'] ?? 0);
    
    if (!$id || !$input) {
        sendResponse(['success' => false, 'error' => 'Invalid request'], 400);
    }
    
    $updates = [];
    
    if (isset($input['min_stock'])) {
        $min = (int)$input['min_stock'];
        $updates[] = "min_stock = $min";
    }
    
    if (empty($updates)) {
        sendResponse(['success' => false, 'error' => 'Nothing to update'], 400);
    }
    
    $sql = "UPDATE components SET " . implode(', ', $updates) . " WHERE component_id = $id";
    
    if ($conn->query($sql)) {
        sendResponse(['success' => true, 'message' => 'Updated']);
    } else {
        sendResponse(['success' => false, 'error' => 'Update failed'], 500);
    }
}

function getInventory() {
    global $conn;
    
    $search = $_GET['search'] ?? '';
    $category = $_GET['category'] ?? '';
    $status = $_GET['status'] ?? '';
    
    $where = ["1=1"];
    
    if ($search) {
        $search = $conn->real_escape_string($search);
        $where[] = "(c.component_name LIKE '%$search%' OR c.sku LIKE '%$search%')";
    }
    
    if ($category) {
        $category = $conn->real_escape_string($category);
        $where[] = "cat.category_name = '$category'";
    }
    
    if ($status) {
        $status = $conn->real_escape_string($status);
        $where[] = "c.status = '$status'";
    }
    
    $where_clause = implode(' AND ', $where);
    
    $sql = "SELECT c.*, cat.category_name 
            FROM components c 
            LEFT JOIN categories cat ON c.category_id = cat.category_id 
            WHERE $where_clause 
            ORDER BY c.component_name 
            LIMIT 100";
    
    $result = $conn->query($sql);
    $items = [];
    
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }
    
    sendResponse(['success' => true, 'data' => $items]);
}
?>