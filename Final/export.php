<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

if (isset($_POST['export_type']) || isset($_GET['type'])) {
    $export_type = isset($_POST['export_type']) ? $_POST['export_type'] : $_GET['type'];
    $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d', strtotime('-30 days'));
    $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');
    
    switch($export_type) {
        case 'stock_movement':
            header("Content-Type: text/csv");
            header("Content-Disposition: attachment; filename=\"stock_movement_".date('Y-m-d').".csv\"");
            
            $output = fopen("php://output", "w");
            fputcsv($output, ['Date', 'Component', 'SKU', 'Transaction Type', 'Quantity', 'Previous Stock', 'New Stock', 'Reason', 'Performed By', 'Notes']);
            
            $sql = "SELECT st.*, c.component_name, c.sku, CONCAT(u.first_name, ' ', u.last_name) as performed_by_name
                    FROM stock_transactions st
                    LEFT JOIN components c ON st.component_id = c.component_id
                    LEFT JOIN users u ON st.created_by = u.user_id
                    WHERE st.transaction_date BETWEEN ? AND ?
                    ORDER BY st.transaction_date DESC";
            
            $stmt = $conn->prepare($sql);
            $end_date_with_time = $end_date . ' 23:59:59';
            $stmt->bind_param("ss", $start_date, $end_date_with_time);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                fputcsv($output, [
                    $row['transaction_date'],
                    $row['component_name'],
                    $row['sku'],
                    $row['transaction_type'],
                    $row['quantity'],
                    $row['previous_stock'],
                    $row['new_stock'],
                    $row['reason'],
                    $row['performed_by_name'],
                    $row['notes']
                ]);
            }
            
            fclose($output);
            break;
            
        case 'all_reports':
            header("Location: report.php?success=1&msg=All reports exported successfully");
            break;
            
        default:
            header("Location: report.php?error=1&msg=Invalid export type");
    }
}
?>