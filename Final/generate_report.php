<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $report_type = $_POST['report_type'];
    $report_format = $_POST['report_format'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $send_email = isset($_POST['send_email']) ? 1 : 0;
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    
    switch($report_format) {
        case 'csv':
            generateCSVReport($report_type, $start_date, $end_date, $conn);
            exit();
        case 'pdf':
            $_SESSION['message'] = 'PDF generation would require PDF library (like TCPDF or mPDF)';
            header("Location: report.php");
            exit();
        case 'excel':
            generateCSVReport($report_type, $start_date, $end_date, $conn);
            exit();
        case 'html':
            generateHTMLReport($report_type, $start_date, $end_date, $conn);
            exit();
        default:
            $_SESSION['error'] = 'Invalid format selected';
            header("Location: report.php");
            exit();
    }
}

function generateCSVReport($type, $start_date, $end_date, $conn) {
    $filename = $type . "_report_" . date('Y-m-d') . ".csv";
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $output = fopen('php://output', 'w');
    
    if ($type === 'inventory') {
        fwrite($output, "\xEF\xBB\xBF");
        
        fputcsv($output, ['Component Name', 'SKU', 'Category', 'Current Stock', 'Minimum Stock', 'Status', 'Unit Price', 'Last Updated']);
        
        $sql = "SELECT c.component_name, c.sku, cat.category_name, c.current_stock, 
                       c.min_stock, c.status, c.unit_price, c.updated_at
                FROM components c 
                LEFT JOIN categories cat ON c.category_id = cat.category_id 
                WHERE DATE(c.updated_at) BETWEEN ? AND ?
                ORDER BY c.component_name";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['component_name'],
                $row['sku'],
                $row['category_name'],
                $row['current_stock'],
                $row['min_stock'],
                $row['status'],
                $row['unit_price'] ? '$' . $row['unit_price'] : 'N/A',
                date('M d, Y', strtotime($row['updated_at']))
            ]);
        }
    } elseif ($type === 'maintenance') {
        fputcsv($output, ['Ticket #', 'Computer', 'Issue', 'Priority', 'Status', 'Reported Date', 'Assigned To']);
        
        $sql = "SELECT mt.ticket_number, c.computer_name, mt.title, mt.priority, 
                       mt.status, mt.reported_date, CONCAT(u.first_name, ' ', u.last_name) as assigned_to
                FROM maintenance_tickets mt
                LEFT JOIN computers c ON mt.computer_id = c.computer_id
                LEFT JOIN users u ON mt.assigned_to = u.user_id
                WHERE DATE(mt.reported_date) BETWEEN ? AND ?
                ORDER BY mt.reported_date DESC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['ticket_number'],
                $row['computer_name'] ?: 'N/A',
                $row['title'],
                ucfirst($row['priority']),
                ucfirst($row['status']),
                date('M d, Y', strtotime($row['reported_date'])),
                $row['assigned_to'] ?: 'Not Assigned'
            ]);
        }
    }
    
    fclose($output);
    
    logActivity($conn, $_SESSION['user_id'], "export", "reports", "Exported $type report as CSV");
}

function generateHTMLReport($type, $start_date, $end_date, $conn) {
    $filename = $type . "_report_" . date('Y-m-d') . ".html";
    
    header('Content-Type: text/html');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>" . ucfirst($type) . " Report</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            h1 { color: #333; }
            table { border-collapse: collapse; width: 100%; margin-top: 20px; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
            th { background-color: #f2f2f2; }
            .header { margin-bottom: 30px; }
        </style>
    </head>
    <body>
        <div class='header'>
            <h1>" . ucfirst($type) . " Report</h1>
            <p>Date Range: $start_date to $end_date</p>
            <p>Generated: " . date('F j, Y') . "</p>
        </div>";
    
    if ($type === 'inventory') {
        echo "<table>
                <tr>
                    <th>Component Name</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th>Current Stock</th>
                    <th>Min Stock</th>
                    <th>Status</th>
                </tr>";
        
        $sql = "SELECT c.component_name, c.sku, cat.category_name, c.current_stock, c.min_stock, c.status
                FROM components c 
                LEFT JOIN categories cat ON c.category_id = cat.category_id 
                WHERE DATE(c.updated_at) BETWEEN ? AND ?
                ORDER BY c.component_name";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $status_class = '';
            if ($row['current_stock'] <= 0) {
                $status_class = 'color: red;';
            } elseif ($row['current_stock'] <= $row['min_stock']) {
                $status_class = 'color: orange;';
            } else {
                $status_class = 'color: green;';
            }
            
            echo "<tr>
                    <td>{$row['component_name']}</td>
                    <td>{$row['sku']}</td>
                    <td>{$row['category_name']}</td>
                    <td>{$row['current_stock']}</td>
                    <td>{$row['min_stock']}</td>
                    <td style='$status_class'>" . ucfirst(str_replace('_', ' ', $row['status'])) . "</td>
                  </tr>";
        }
        
        echo "</table>";
    }
    
    echo "</body></html>";
    
    logActivity($conn, $_SESSION['user_id'], "export", "reports", "Exported $type report as HTML");
}

function logActivity($conn, $user_id, $activity_type, $module, $description) {
    $sql = "INSERT INTO activity_logs (user_id, activity_type, module, description) 
            VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isss", $user_id, $activity_type, $module, $description);
    $stmt->execute();
}
?>