<?php
session_start();
require_once 'db.php';


header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

class AuthAPI {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    public function is_logged_in() {
        return isset($_SESSION['user_id']);
    }
    
    public function login($email, $password) {
        $email = escape_string($this->conn, $email);
        

        $sql = "SELECT u.*, r.role_name 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.role_id 
                WHERE u.email = '$email' AND u.status = 'active' 
                LIMIT 1";
        
        $result = $this->conn->query($sql);
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            

            if (password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['user_role'] = $user['role_name'];
                $_SESSION['user_email'] = $user['email'];
                
                $update_sql = "UPDATE users SET last_login = NOW() WHERE user_id = " . $user['user_id'];
                $this->conn->query($update_sql);
                
                $this->log_activity($user['user_id'], 'login', 'User logged in via API');
                
                return [
                    'success' => true,
                    'message' => 'Login successful',
                    'user' => [
                        'id' => $user['user_id'],
                        'name' => $user['first_name'] . ' ' . $user['last_name'],
                        'email' => $user['email'],
                        'role' => $user['role_name'],
                        'role_id' => $user['role_id']
                    ]
                ];
            }
        }
        
        return [
            'success' => false,
            'message' => 'Invalid email or password'
        ];
    }
    
    public function logout() {
        $user_id = $_SESSION['user_id'] ?? null;
        
        if ($user_id) {
            $ip_address = $_SERVER['REMOTE_ADDR'];
            $user_agent = $_SERVER['HTTP_USER_AGENT'];
            $log_sql = "INSERT INTO activity_logs (user_id, activity_type, description, ip_address, user_agent) 
                       VALUES ($user_id, 'logout', 'User logged out via API', '$ip_address', '$user_agent')";
            $this->conn->query($log_sql);
        }
        
        session_destroy();
        
        return [
            'success' => true,
            'message' => 'Logged out successfully'
        ];
    }
    
    public function checkAuth() {
        if (isset($_SESSION['user_id'])) {
            $user_id = $_SESSION['user_id'];
            $sql = "SELECT u.*, r.role_name 
                    FROM users u 
                    LEFT JOIN roles r ON u.role_id = r.role_id 
                    WHERE u.user_id = $user_id";
            
            $result = $this->conn->query($sql);
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                return [
                    'logged_in' => true,
                    'user' => [
                        'id' => $user['user_id'],
                        'name' => $user['first_name'] . ' ' . $user['last_name'],
                        'email' => $user['email'],
                        'role' => $user['role_name'],
                        'role_id' => $user['role_id']
                    ]
                ];
            }
        }
        
        return ['logged_in' => false];
    }
    
    private function log_activity($user_id, $activity_type, $description) {
        $ip_address = $_SERVER['REMOTE_ADDR'];
        $user_agent = $_SERVER['HTTP_USER_AGENT'];
        
        $sql = "INSERT INTO activity_logs (user_id, activity_type, description, ip_address, user_agent) 
                VALUES ($user_id, '$activity_type', '$description', '$ip_address', '$user_agent')";
        
        $this->conn->query($sql);
    }
}

$auth = new AuthAPI($conn);

$input = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        if (!isset($input['email']) || !isset($input['password'])) {
            json_response(['success' => false, 'message' => 'Email and password required'], 400);
        }
        $result = $auth->login($input['email'], $input['password']);
        echo json_encode($result);
        break;
        
    case 'logout':
        $result = $auth->logout();
        echo json_encode($result);
        break;
        
    case 'check':
        $result = $auth->checkAuth();
        echo json_encode($result);
        break;
        
    default:
        echo json_encode(['error' => 'Invalid action']);
        break;
}
?>