<?php

session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}


$search = $_GET['search'] ?? '';
$lab_filter = $_GET['lab'] ?? '';
$status_filter = $_GET['status'] ?? '';


$where = "1=1";
if (!empty($search)) {
    $search_escaped = escape_string($conn, $search);
    $where .= " AND (c.computer_name LIKE '%$search_escaped%' OR c.ip_address LIKE '%$search_escaped%')";
}
if (!empty($lab_filter) && is_numeric($lab_filter)) {
    $where .= " AND c.lab_id = $lab_filter";
}
if (!empty($status_filter)) {
    $status_escaped = escape_string($conn, $status_filter);
    $where .= " AND c.status = '$status_escaped'";
}


$sql = "SELECT c.computer_name, c.ip_address, c.mac_address, c.category, 
               l.lab_name, l.location, l.room_number, c.status, c.last_check, 
               c.specifications, c.notes 
        FROM computers c 
        LEFT JOIN labs l ON c.lab_id = l.lab_id 
        WHERE $where 
        ORDER BY c.computer_name";

$result = $conn->query($sql);


header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=pc_inventory_' . date('Y-m-d') . '.csv');


$output = fopen('php://output', 'w');


fputcsv($output, [
    'PC Name', 'IP Address', 'MAC Address', 'Category', 
    'Lab Name', 'Location', 'Room Number', 'Status', 
    'Last Check', 'Specifications', 'Notes'
]);


if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['computer_name'],
            $row['ip_address'],
            $row['mac_address'],
            $row['category'],
            $row['lab_name'],
            $row['location'],
            $row['room_number'],
            $row['status'],
            $row['last_check'],
            $row['specifications'],
            $row['notes']
        ]);
    }
}

fclose($output);
exit;
?>