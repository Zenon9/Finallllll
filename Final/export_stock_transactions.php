<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$component_id = $_GET['component_id'] ?? '';

$where = "1=1";
if (!empty($start_date)) {
    $where .= " AND DATE(st.transaction_date) >= '$start_date'";
}
if (!empty($end_date)) {
    $where .= " AND DATE(st.transaction_date) <= '$end_date'";
}
if (!empty($component_id) && is_numeric($component_id)) {
    $where .= " AND st.component_id = $component_id";
}

$sql = "SELECT st.transaction_id, c.sku, c.component_name,
               st.transaction_type, st.quantity,
               st.previous_stock, st.new_stock,
               st.reference_number, st.reason,
               u.first_name, u.last_name,
               st.transaction_date, st.notes
        FROM stock_transactions st
        LEFT JOIN components c ON st.component_id = c.component_id
        LEFT JOIN users u ON st.performed_by = u.user_id
        WHERE $where
        ORDER BY st.transaction_date DESC";

$result = $conn->query($sql);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=stock_transactions_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');

fputcsv($output, [
    'Transaction ID', 'SKU', 'Component Name',
    'Transaction Type', 'Quantity',
    'Previous Stock', 'New Stock',
    'Reference Number', 'Reason',
    'Performed By', 'Transaction Date', 'Notes'
]);

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $transaction_type = '';
        switch ($row['transaction_type']) {
            case 'stock_in': $transaction_type = 'Stock In'; break;
            case 'stock_out': $transaction_type = 'Stock Out'; break;
            case 'adjustment': $transaction_type = 'Adjustment'; break;
            default: $transaction_type = $row['transaction_type'];
        }
        
        fputcsv($output, [
            $row['transaction_id'],
            $row['sku'],
            $row['component_name'],
            $transaction_type,
            $row['quantity'],
            $row['previous_stock'],
            $row['new_stock'],
            $row['reference_number'] ?? '',
            $row['reason'] ?? '',
            $row['first_name'] . ' ' . $row['last_name'],
            date('Y-m-d H:i', strtotime($row['transaction_date'])),
            $row['notes'] ?? ''
        ]);
    }
}

fclose($output);
exit;
?>