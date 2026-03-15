<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}


$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$priority_filter = $_GET['priority'] ?? '';

$where = "1=1";
if (!empty($search)) {
    $search_escaped = $conn->real_escape_string($search);
    $where .= " AND (mt.ticket_number LIKE '%$search_escaped%' OR mt.title LIKE '%$search_escaped%' OR c.computer_name LIKE '%$search_escaped%')";
}
if (!empty($status_filter)) {
    $status_escaped = $conn->real_escape_string($status_filter);
    $where .= " AND mt.status = '$status_escaped'";
}
if (!empty($priority_filter)) {
    $priority_escaped = $conn->real_escape_string($priority_filter);
    $where .= " AND mt.priority = '$priority_escaped'";
}

$sql = "SELECT 
            mt.ticket_number,
            mt.title,
            mt.description,
            mt.issue_type,
            mt.priority,
            mt.status,
            c.computer_name,
            c.ip_address,
            comp.component_name,
            comp.sku,
            CONCAT(u.first_name, ' ', u.last_name) as reported_by,
            CONCAT(au.first_name, ' ', au.last_name) as assigned_to,
            DATE(mt.reported_date) as reported_date,
            mt.estimated_completion,
            mt.completion_date,
            mt.resolution_notes,
            mt.actual_duration_minutes,
            ROUND(mt.actual_duration_minutes / 60, 2) as hours_spent,
            mt.start_date
        FROM maintenance_tickets mt
        LEFT JOIN computers c ON mt.computer_id = c.computer_id
        LEFT JOIN components comp ON mt.component_id = comp.component_id
        LEFT JOIN users u ON mt.reported_by = u.user_id
        LEFT JOIN users au ON mt.assigned_to = au.user_id
        WHERE $where 
        ORDER BY mt.reported_date DESC";

$result = $conn->query($sql);


$filename = 'maintenance_data_' . date('Y-m-d_His');
if (!empty($status_filter)) $filename .= '_' . $status_filter;
if (!empty($priority_filter)) $filename .= '_' . $priority_filter;
if (!empty($search)) $filename .= '_search';
$filename .= '.csv';


header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);


$output = fopen('php://output', 'w');


fwrite($output, "\xEF\xBB\xBF");


fputcsv($output, [
    'Ticket Number',
    'Issue Title', 
    'Issue Description',
    'Issue Type',
    'Priority',
    'Status',
    'Computer Name',
    'IP Address',
    'Component Name',
    'Component SKU',
    'Reported By',
    'Assigned To',
    'Reported Date',
    'Start Date',
    'Estimated Completion',
    'Completion Date',
    'Resolution Notes',
    'Duration (minutes)',
    'Hours Spent'
]);


if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['ticket_number'] ?? '',
            $row['title'] ?? '',
            $row['description'] ?? '',
            $row['issue_type'] ?? '',
            $row['priority'] ?? '',
            $row['status'] ?? '',
            $row['computer_name'] ?? '',
            $row['ip_address'] ?? '',
            $row['component_name'] ?? '',
            $row['sku'] ?? '',
            $row['reported_by'] ?? '',
            $row['assigned_to'] ?? '',
            $row['reported_date'] ?? '',
            $row['start_date'] ?? '',
            $row['estimated_completion'] ?? '',
            $row['completion_date'] ?? '',
            $row['resolution_notes'] ?? '',
            $row['actual_duration_minutes'] ?? '',
            $row['hours_spent'] ?? ''
        ]);
    }
} else {

    fputcsv($output, ['No maintenance tickets found with the selected filters.']);
}

fclose($output);
exit;
?>