<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$sql = "SELECT r.role_name FROM users u LEFT JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if ($user['role_name'] !== 'Administrator') {
    header('Location: dashboard.php');
    exit();
}

$filename = "team_data_" . date('Y-m-d') . ".csv";

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');

fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, ['ID', 'Employee ID', 'First Name', 'Last Name', 'Email', 'Role', 'Department', 'Status', 'Phone', 'Created Date', 'Last Login']);

$sql = "SELECT u.*, r.role_name, d.department_name 
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        LEFT JOIN departments d ON u.department_id = d.department_id 
        WHERE u.status != 'deleted'
        ORDER BY u.user_id";

$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $last_sql = "SELECT last_activity FROM user_sessions WHERE user_id = ? ORDER BY last_activity DESC LIMIT 1";
        $last_stmt = $conn->prepare($last_sql);
        $last_stmt->bind_param("i", $row['user_id']);
        $last_stmt->execute();
        $last_result = $last_stmt->get_result();
        $last_login = $last_result->fetch_assoc();
        
        fputcsv($output, [
            $row['user_id'],
            $row['employee_id'],
            $row['first_name'],
            $row['last_name'],
            $row['email'],
            $row['role_name'],
            $row['department_name'] ?? 'Not assigned',
            ucfirst($row['status']),
            $row['phone'] ?? '',
            date('Y-m-d', strtotime($row['created_at'])),
            $last_login ? date('Y-m-d H:i', strtotime($last_login['last_activity'])) : 'Never'
        ]);
    }
} else {
    fputcsv($output, ['No team members found']);
}

fclose($output);

$log_sql = "INSERT INTO activity_logs (user_id, activity_type, module, description) 
           VALUES (?, 'export', 'team', ?)";
$log_stmt = $conn->prepare($log_sql);
$log_desc = "Exported team data as CSV";
$log_stmt->bind_param("is", $user_id, $log_desc);
$log_stmt->execute();
?>