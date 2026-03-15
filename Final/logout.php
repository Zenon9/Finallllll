<?php
session_start();
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $ip_address = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];
    
    $sql = "INSERT INTO activity_logs (user_id, activity_type, description, ip_address, user_agent) 
            VALUES ($user_id, 'logout', 'User logged out', '$ip_address', '$user_agent')";
    $conn->query($sql);
}

session_destroy();

if (isset($_COOKIE['lab_auth'])) {
    setcookie('lab_auth', '', time() - 3600, "/");
}

header('Location: login.php');
exit();
?>