<?php
session_start();

function require_login() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit();
    }
}

function get_current_user($conn) {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    $user_id = $_SESSION['user_id'];
    $sql = "SELECT u.*, r.role_name, d.department_name 
            FROM users u 
            LEFT JOIN roles r ON u.role_id = r.role_id 
            LEFT JOIN departments d ON u.department_id = d.department_id 
            WHERE u.user_id = $user_id";
    
    $result = $conn->query($sql);
    return $result->fetch_assoc();
}
?>