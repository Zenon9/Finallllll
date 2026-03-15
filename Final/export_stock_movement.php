<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$filename = "stock_movement_" . date('Y-m-d') . ".csv";


header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');


fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, ['Date', 'Component', 'SKU', 'Transaction Type', 'Quantity', 'Previous Stock', 'New Stock', 'Reason', 'Performed By', 'Notes']);

$sql = "SELECT st.*, c.component_name, c.sku, CONCAT(u.first_name, ' ', u.last_name) as performed_by_name
        FROM stock_transactions st
        LEFT JOIN components c ON st.component_id = c.component_id
        LEFT JOIN users u ON st.created_by = u.user_id
        WHERE DATE(st.transaction_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ORDER BY st.transaction_date DESC";

$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            date('M d, Y', strtotime($row['transaction_date'])),
            $row['component_name'],
            $row['sku'],
            ucfirst(str_replace('_', ' ', $row['transaction_type'])),
            ($row['transaction_type'] == 'stock_in' ? '+' : '-') . $row['quantity'],
            $row['previous_stock'],
            $row['new_stock'],
            $row['reason'] ?: 'N/A',
            $row['performed_by_name'] ?: 'System',
            $row['notes'] ?: '-'
        ]);
    }
} else {
    fputcsv($output, ['No stock movement records found for the last 30 days']);
}

fclose($output);


$log_sql = "INSERT INTO activity_logs (user_id, activity_type, module, description) 
           VALUES (?, 'export', 'reports', ?)";
$log_stmt = $conn->prepare($log_sql);
$log_desc = "Exported stock movement report as CSV";
$log_stmt->bind_param("is", $_SESSION['user_id'], $log_desc);
$log_stmt->execute();
?>