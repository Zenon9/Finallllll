<?php
if (!function_exists('json_response')) {
    function json_response($data, $statusCode = 200) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        http_response_code($statusCode);
        header('Content-Type: application/json');
        
        echo json_encode($data);
        exit();
    }
}

if (!function_exists('escape_string')) {
    function escape_string($conn, $string) {
        return $conn->real_escape_string($string);
    }
}

if (!function_exists('execute_query')) {
    function execute_query($conn, $sql) {
        $result = $conn->query($sql);
        if (!$result) {
            error_log("SQL Error: " . $conn->error . " - Query: " . $sql);
            return false;
        }
        return $result;
    }
}

if (!function_exists('get_current_user_id')) {
    function get_current_user_id() {
        return isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
    }
}
?>