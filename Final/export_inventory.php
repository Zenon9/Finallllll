<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}


$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$status_filter = $_GET['status'] ?? '';


$where = "1=1";
if (!empty($search)) {
    $search_escaped = escape_string($conn, $search);
    $where .= " AND (c.component_name LIKE '%$search_escaped%' OR c.sku LIKE '%$search_escaped%')";
}
if (!empty($category_filter)) {
    $category_escaped = escape_string($conn, $category_filter);
    $where .= " AND cat.category_name = '$category_escaped'";
}
if (!empty($status_filter)) {
    $status_escaped = escape_string($conn, $status_filter);
    $where .= " AND c.status = '$status_escaped'";
}


$sql = "SELECT c.sku, c.component_name, cat.category_name, 
               c.current_stock, c.min_stock, c.max_stock,
               c.unit_price, c.total_value, c.status,
               c.created_at, c.updated_at,
               c.description
        FROM components c 
        LEFT JOIN categories cat ON c.category_id = cat.category_id 
        WHERE $where 
        ORDER BY c.component_name";

$result = $conn->query($sql);


header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=inventory_' . date('Y-m-d') . '.csv');


$output = fopen('php://output', 'w');


fputcsv($output, [
    'SKU', 'Component Name', 'Category', 
    'Current Stock', 'Minimum Stock', 'Maximum Stock',
    'Unit Price', 'Total Value', 'Status',
    'Created Date', 'Last Updated', 'Description'
]);


if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {

        $status_text = '';
        switch ($row['status']) {
            case 'in_stock': $status_text = 'In Stock'; break;
            case 'low_stock': $status_text = 'Low Stock'; break;
            case 'out_of_stock': $status_text = 'Out of Stock'; break;
            default: $status_text = $row['status'];
        }
        

        $created_date = !empty($row['created_at']) ? date('Y-m-d H:i', strtotime($row['created_at'])) : '';
        $updated_date = !empty($row['updated_at']) ? date('Y-m-d H:i', strtotime($row['updated_at'])) : '';
        
        fputcsv($output, [
            $row['sku'],
            $row['component_name'],
            $row['category_name'],
            $row['current_stock'],
            $row['min_stock'],
            $row['max_stock'] ?? '',
            $row['unit_price'] ?? '',
            $row['total_value'] ?? '',
            $status_text,
            $created_date,
            $updated_date,
            $row['description'] ?? ''
        ]);
    }
} else {

    fputcsv($output, ['No inventory data found with the current filters']);
}

fclose($output);
exit;
?>