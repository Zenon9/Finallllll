<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$sql = "SELECT u.*, r.role_name, d.department_name 
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        LEFT JOIN departments d ON u.department_id = d.department_id 
        WHERE u.user_id = $user_id";

$result = $conn->query($sql);
$user = $result->fetch_assoc();

$stock_data = [];
$sql_stock = "SELECT c.*, cat.category_name 
              FROM components c 
              LEFT JOIN categories cat ON c.category_id = cat.category_id 
              ORDER BY c.component_id DESC";
$result_stock = $conn->query($sql_stock);
if ($result_stock) {
    while ($row = $result_stock->fetch_assoc()) {
        if ($row['current_stock'] <= 0) {
            $status = 'Out of Stock';
            $status_class = 'out-of-stock';
        } elseif ($row['current_stock'] <= $row['min_stock']) {
            $status = 'Low Stock';
            $status_class = 'low-stock';
        } else {
            $status = 'In Stock';
            $status_class = 'in-stock';
        }
        
        $monthly_usage = rand(1, 15);
        
        $trends = ['up', 'down', 'stable'];
        $trend = $trends[array_rand($trends)];
        $trend_icons = [
            'up' => '<i class="fas fa-arrow-up"></i> ' . rand(5, 30) . '%',
            'down' => '<i class="fas fa-arrow-down"></i> ' . rand(5, 40) . '%',
            'stable' => '<i class="fas fa-minus"></i> Stable'
        ];
        
        $row['status_display'] = $status;
        $row['status_class'] = $status_class;
        $row['monthly_usage'] = $monthly_usage . ' units';
        $row['trend'] = $trend_icons[$trend];
        $row['last_updated'] = date('M d, Y', strtotime($row['updated_at']));
        
        $stock_data[] = $row;
    }
}

$stock_movement = [];
$sql_movement = "SELECT st.*, c.component_name, c.sku, 
                        CONCAT(u.first_name, ' ', u.last_name) as performed_by_name
                 FROM stock_transactions st
                 LEFT JOIN components c ON st.component_id = c.component_id
                 LEFT JOIN users u ON st.created_by = u.user_id
                 ORDER BY st.transaction_date DESC 
                 LIMIT 10";
$result_movement = $conn->query($sql_movement);
if ($result_movement) {
    while ($row = $result_movement->fetch_assoc()) {
        $row['transaction_date_formatted'] = date('M d, Y', strtotime($row['transaction_date']));
        $stock_movement[] = $row;
    }
}

$recent_activities = [];
$sql_activities = "SELECT al.*, CONCAT(u.first_name, ' ', u.last_name) as user_name
                   FROM activity_logs al
                   LEFT JOIN users u ON al.user_id = u.user_id
                   ORDER BY al.created_at DESC 
                   LIMIT 5";
$result_activities = $conn->query($sql_activities);
if ($result_activities) {
    while ($row = $result_activities->fetch_assoc()) {
        $row['created_at_formatted'] = date('M d, Y H:i', strtotime($row['created_at']));
        $row['time_ago'] = time_ago($row['created_at']);
        $recent_activities[] = $row;
    }
}

function time_ago($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } else {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Records - School Computer Laboratory</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/report.css">
</head>
<body>
    <div class="app">
      <aside class="sidebar">
            <div class="logo">
                <i class="fas fa-laptop-code"></i> <span>LAB SYS</span>
            </div>
            <ul class="menu">
                <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="inventory.php"><i class="fas fa-boxes"></i> Inventory</a></li>
                <li><a href="pc-overview.php"><i class="fas fa-desktop"></i> PC Overview</a></li>
                <li><a href="maintenance.php"><i class="fas fa-tools"></i> Maintenance Records</a></li>
                <li class="active"><a href="#"><i class="fas fa-clipboard-check"></i> Report Records</a></li>
                <li><a href="profile.php"><i class="fas fa-user-cog"></i> Profile Settings</a></li>
                <?php if ($user['role_name'] === 'Administrator' || $user['role_name'] === 'Dean'): ?>
                <li class="dean-option"><a href="team.php"><i class="fas fa-users-cog"></i> Team Management <span class="role-badge"><?php echo $user['role_name']; ?></span></a></li>
                <?php endif; ?>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>


        <main class="main">

            <header class="topbar">
                <h2>Report Records & Analytics</h2>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)); ?></div>
                    <div class="user-details">
                        <div class="user-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($user['role_name']); ?></div>
                    </div>
                </div>
            </header>


            <div class="page-title">
                <h1><i class="fas fa-chart-bar"></i> Report Records</h1>
                <div class="page-actions">
                    <button class="btn btn-success" onclick="generateReport()">
                        <i class="fas fa-plus-circle"></i> Generate New Report
                    </button>
                    <button class="btn btn-primary" onclick="exportAllReports()">
                        <i class="fas fa-file-export"></i> Export All
                    </button>
                </div>
            </div>


            <section class="report-types">
                <h2 class="section-title"><i class="fas fa-file-alt"></i> Report Types</h2>
                <div class="report-cards">
                    <div class="report-card inventory" onclick="openReportModal('inventory')">
                        <div class="report-icon">
                            <i class="fas fa-boxes"></i>
                        </div>
                        <div class="report-content">
                            <div class="report-title">Inventory Reports</div>
                            <div class="report-desc">
                                Stock levels, component usage, reorder alerts, and inventory valuation reports.
                            </div>
                        </div>
                    </div>
                    <div class="report-card maintenance" onclick="openReportModal('maintenance')">
                        <div class="report-icon">
                            <i class="fas fa-tools"></i>
                        </div>
                        <div class="report-content">
                            <div class="report-title">Maintenance Reports</div>
                            <div class="report-desc">
                                Repair history, maintenance costs, technician performance, and downtime analysis.
                            </div>
                        </div>
                    </div>
                    <div class="report-card pc-status" onclick="openReportModal('pc-status')">
                        <div class="report-icon">
                            <i class="fas fa-desktop"></i>
                        </div>
                        <div class="report-content">
                            <div class="report-title">PC Status Reports</div>
                            <div class="report-desc">
                                Computer availability, usage statistics, hardware specs, and lab utilization.
                            </div>
                        </div>
                    </div>
                    <div class="report-card audit" onclick="openReportModal('audit')">
                        <div class="report-icon">
                            <i class="fas fa-clipboard-check"></i>
                        </div>
                        <div class="report-content">
                            <div class="report-title">Audit & Compliance</div>
                            <div class="report-desc">
                                Software licenses, security compliance, access logs, and system audit trails.
                            </div>
                        </div>
                    </div>
                </div>
            </section>


            <section class="stock-reports">
                <h2 class="section-title"><i class="fas fa-chart-line"></i> Stock Level Reports</h2>
                
                <div class="report-table">
                    <div class="table-header">
                        <h3>Current Stock Status</h3>
                        <div class="table-actions">
                            <form method="GET" action="" class="date-filter">
                                <input type="date" class="date-input" name="start_date" id="startDate" 
                                       value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days')); ?>">
                                <span>to</span>
                                <input type="date" class="date-input" name="end_date" id="endDate" 
                                       value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d'); ?>">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-filter"></i> Filter
                                </button>
                                <?php if(isset($_GET['start_date'])): ?>
                                <button type="button" class="btn" onclick="window.location.href='report.php'">
                                    <i class="fas fa-times"></i> Clear
                                </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Component</th>
                                <th>Category</th>
                                <th>Current Stock</th>
                                <th>Min. Stock</th>
                                <th>Status</th>
                                <th>Monthly Usage</th>
                                <th>Stock Trend</th>
                                <th>Last Updated</th>
                            </tr>
                        </thead>
                        <tbody id="stockTable">
                            <?php if (empty($stock_data)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 30px; color: #666;">
                                    <i class="fas fa-info-circle"></i> No stock data available
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($stock_data as $item): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($item['component_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($item['category_name']); ?></td>
                                    <td><?php echo $item['current_stock']; ?></td>
                                    <td><?php echo $item['min_stock']; ?></td>
                                    <td><span class="status <?php echo $item['status_class']; ?>"><?php echo $item['status_display']; ?></span></td>
                                    <td><?php echo $item['monthly_usage']; ?></td>
                                    <td><span class="trend"><?php echo $item['trend']; ?></span></td>
                                    <td><?php echo $item['last_updated']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>


                <div class="report-table">
                    <div class="table-header">
                        <h3>Stock Movement Report (Last 30 Days)</h3>
                        <form method="POST" action="export_stock_movement.php" style="display: inline;">
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-download"></i> Export CSV
                            </button>
                        </form>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Component</th>
                                <th>Transaction Type</th>
                                <th>Quantity</th>
                                <th>Source/Destination</th>
                                <th>Performed By</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stock_movement)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 30px; color: #666;">
                                    <i class="fas fa-info-circle"></i> No stock movement records
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($stock_movement as $movement): ?>
                                <tr>
                                    <td><?php echo $movement['transaction_date_formatted']; ?></td>
                                    <td><?php echo htmlspecialchars($movement['component_name'] . ' (' . $movement['sku'] . ')'); ?></td>
                                    <td>
                                        <?php if ($movement['transaction_type'] == 'stock_in'): ?>
                                        <span style="color: #40c057; font-weight: 600;">Stock In</span>
                                        <?php elseif ($movement['transaction_type'] == 'stock_out'): ?>
                                        <span style="color: #fa5252; font-weight: 600;">Stock Out</span>
                                        <?php else: ?>
                                        <span style="color: #4dabf7; font-weight: 600;">Adjustment</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($movement['transaction_type'] == 'stock_in'): ?>
                                        +<?php echo $movement['quantity']; ?>
                                        <?php else: ?>
                                        -<?php echo $movement['quantity']; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($movement['reason'] ?: 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($movement['performed_by_name'] ?: 'System'); ?></td>
                                    <td><?php echo htmlspecialchars($movement['notes'] ?: '-'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="recent-activities">
                <h2 class="section-title"><i class="fas fa-history"></i> Recent System Activities</h2>
                
                <div class="activity-timeline">
                    <?php if (empty($recent_activities)): ?>
                    <div style="text-align: center; padding: 30px; color: #666;">
                        <i class="fas fa-info-circle"></i> No recent activities
                    </div>
                    <?php else: ?>
                        <?php foreach ($recent_activities as $activity): ?>
                        <div class="activity-item">
                            <div class="activity-icon <?php echo $activity['activity_type']; ?>">
                                <i class="fas 
                                    <?php 
                                    switch($activity['activity_type']) {
                                        case 'login': echo 'fa-sign-in-alt'; break;
                                        case 'logout': echo 'fa-sign-out-alt'; break;
                                        case 'create': echo 'fa-plus'; break;
                                        case 'update': echo 'fa-edit'; break;
                                        case 'delete': echo 'fa-trash'; break;
                                        default: echo 'fa-history';
                                    }
                                    ?>
                                "></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title">
                                    <span><?php echo ucfirst($activity['activity_type']); ?> Activity</span>
                                    <span style="color: #4dabf7; font-weight: 600;"><?php echo htmlspecialchars($activity['module'] ?: 'System'); ?></span>
                                </div>
                                <div class="activity-desc">
                                    <?php echo htmlspecialchars($activity['description']); ?>
                                </div>
                                <div class="activity-time">
                                    <i class="far fa-clock"></i> <?php echo $activity['time_ago']; ?> | 
                                    Performed by: <?php echo htmlspecialchars($activity['user_name'] ?: 'System'); ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>


            <footer class="footer">
                <p>Report Records & Analytics &copy; <?php echo date('Y'); ?> | <span id="current-date"><?php echo date('M d, Y'); ?></span></p>
            </footer>
        </main>
    </div>


    <div id="reportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title" id="modalTitle">Generate New Report</div>
                <button class="modal-close" onclick="closeReportModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="reportForm" method="POST" action="generate_report.php" target="_blank">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="reportType">Report Type *</label>
                            <select class="form-control" id="reportType" name="report_type" required onchange="updateReportFields()">
                                <option value="">Select Report Type</option>
                                <option value="inventory">Inventory Report</option>
                                <option value="maintenance">Maintenance Report</option>
                                <option value="pc-status">PC Status Report</option>
                                <option value="audit">Audit Report</option>
                                <option value="custom">Custom Report</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="reportFormat">Output Format *</label>
                            <select class="form-control" id="reportFormat" name="report_format" required>
                                <option value="">Select Format</option>
                                <option value="excel">Excel Spreadsheet</option>
                                <option value="csv">CSV File</option>
                                <option value="html">HTML Report</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="startDateReport">Start Date *</label>
                            <input type="date" class="form-control" id="startDateReport" name="start_date" required>
                        </div>
                        <div class="form-group">
                            <label for="endDateReport">End Date *</label>
                            <input type="date" class="form-control" id="endDateReport" name="end_date" required>
                        </div>
                    </div>
                    <div class="form-group" id="reportOptions">
                        <label>Report Options</label>
                        <div style="margin-top: 10px;">
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="include_charts" id="includeCharts" value="1" checked> Include Charts & Graphs
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="include_summary" id="includeSummary" value="1" checked> Include Executive Summary
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="send_email" id="sendEmail" value="1"> Send via Email
                            </label>
                        </div>
                    </div>
                    <div class="form-group" id="emailField" style="display: none;">
                        <label for="emailAddress">Email Address</label>
                        <input type="email" class="form-control" id="emailAddress" name="email" placeholder="Enter email address">
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-file-export"></i> Generate Report
                        </button>
                        <button type="button" class="btn" onclick="closeReportModal()" style="background-color: #e9ecef;">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let currentReportType = 'inventory';

        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            const options = { year: 'numeric', month: 'short', day: 'numeric' };
            const dateString = now.toLocaleDateString('en-US', options);
            
            const dateElement = document.getElementById('current-date');
            if (dateElement) {
                dateElement.textContent = dateString;
            }
            
            const today = now.toISOString().split('T')[0];
            const firstDay = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().split('T')[0];
            
            document.getElementById('startDateReport').value = firstDay;
            document.getElementById('endDateReport').value = today;
            
            const menuItems = document.querySelectorAll('.menu li');
            menuItems.forEach(item => {
                item.addEventListener('click', function(e) {
                    const isLogout = this.querySelector('.fa-sign-out-alt') !== null;
                    if (!isLogout) {
                        menuItems.forEach(i => i.classList.remove('active'));
                        this.classList.add('active');
                    }
                });
            });
            
            const sendEmailCheckbox = document.getElementById('sendEmail');
            const emailField = document.getElementById('emailField');
            
            if (sendEmailCheckbox && emailField) {
                sendEmailCheckbox.addEventListener('change', function() {
                    emailField.style.display = this.checked ? 'block' : 'none';
                });
            }
        });

        function openReportModal(type) {
            currentReportType = type;
            
            const titles = {
                'inventory': 'Generate Inventory Report',
                'maintenance': 'Generate Maintenance Report',
                'pc-status': 'Generate PC Status Report',
                'audit': 'Generate Audit Report'
            };
            
            document.getElementById('modalTitle').textContent = titles[type] || 'Generate Custom Report';
            document.getElementById('reportType').value = type;
            updateReportFields();
            
            document.getElementById('reportModal').classList.add('active');
        }

        function generateReport() {
            currentReportType = 'custom';
            document.getElementById('modalTitle').textContent = 'Generate New Report';
            document.getElementById('reportType').value = '';
            updateReportFields();
            
            document.getElementById('reportModal').classList.add('active');
        }

        function updateReportFields() {
            const reportType = document.getElementById('reportType').value;
            const reportOptions = document.getElementById('reportOptions');
            
            if (reportType === 'inventory') {
                reportOptions.innerHTML = `
                    <label>Inventory Report Options</label>
                    <div style="margin-top: 10px;">
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_stock_levels" id="includeStockLevels" checked> Include Stock Levels
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_movement" id="includeMovement" checked> Include Stock Movement
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_reorder" id="includeReorder" checked> Include Reorder Alerts
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="send_email" id="sendEmail"> Send via Email
                        </label>
                    </div>
                `;
            } else if (reportType === 'maintenance') {
                reportOptions.innerHTML = `
                    <label>Maintenance Report Options</label>
                    <div style="margin-top: 10px;">
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_open_tickets" id="includeOpenTickets" checked> Include Open Tickets
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_costs" id="includeCosts" checked> Include Cost Analysis
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_technician" id="includeTechnician" checked> Include Technician Performance
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="send_email" id="sendEmail"> Send via Email
                        </label>
                    </div>
                `;
            } else {
                reportOptions.innerHTML = `
                    <label>Report Options</label>
                    <div style="margin-top: 10px;">
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_charts" id="includeCharts" checked> Include Charts & Graphs
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="include_summary" id="includeSummary" checked> Include Executive Summary
                        </label>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox" name="send_email" id="sendEmail"> Send via Email
                        </label>
                    </div>
                `;
            }
            
            const sendEmailCheckbox = document.getElementById('sendEmail');
            const emailField = document.getElementById('emailField');
            
            if (sendEmailCheckbox && emailField) {
                sendEmailCheckbox.addEventListener('change', function() {
                    emailField.style.display = this.checked ? 'block' : 'none';
                });
            }
        }

        function closeReportModal() {
            document.getElementById('reportModal').classList.remove('active');
            document.getElementById('reportForm').reset();
            document.getElementById('emailField').style.display = 'none';
            
            const now = new Date();
            const today = now.toISOString().split('T')[0];
            const firstDay = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().split('T')[0];
            
            document.getElementById('startDateReport').value = firstDay;
            document.getElementById('endDateReport').value = today;
        }

        function exportAllReports() {
            if (confirm('This will download a CSV file with all current inventory data. Continue?')) {
                const csvContent = generateAllReportsCSV();
                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                const link = document.createElement("a");
                
                if (navigator.msSaveBlob) {
                    navigator.msSaveBlob(blob, "all_reports_" + new Date().toISOString().slice(0,10) + ".csv");
                } else {
                    link.href = URL.createObjectURL(blob);
                    link.setAttribute("download", "all_reports_" + new Date().toISOString().slice(0,10) + ".csv");
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                }
            }
        }

        function generateAllReportsCSV() {
            let csv = "\uFEFF";
            

            csv += "INVENTORY REPORT\n";
            csv += "Component,Category,Current Stock,Min Stock,Status,Last Updated\n";
            <?php foreach ($stock_data as $item): ?>
            csv += "<?php echo addslashes($item['component_name']); ?>,<?php echo addslashes($item['category_name']); ?>,<?php echo $item['current_stock']; ?>,<?php echo $item['min_stock']; ?>,<?php echo $item['status_display']; ?>,<?php echo $item['last_updated']; ?>\n";
            <?php endforeach; ?>
            
            csv += "\n\nSTOCK MOVEMENT REPORT\n";
            csv += "Date,Component,Transaction Type,Quantity,Reason,Performed By\n";
            <?php foreach ($stock_movement as $movement): ?>
            csv += "<?php echo $movement['transaction_date_formatted']; ?>,<?php echo addslashes($movement['component_name']); ?>,<?php echo $movement['transaction_type']; ?>,<?php echo $movement['transaction_type'] == 'stock_in' ? '+' : '-'; ?><?php echo $movement['quantity']; ?>,<?php echo addslashes($movement['reason'] ?: 'N/A'); ?>,<?php echo addslashes($movement['performed_by_name'] ?: 'System'); ?>\n";
            <?php endforeach; ?>
            
            csv += "\n\nRECENT ACTIVITIES\n";
            csv += "Time,Activity Type,Description,User\n";
            <?php foreach ($recent_activities as $activity): ?>
            csv += "<?php echo $activity['time_ago']; ?>,<?php echo $activity['activity_type']; ?>,<?php echo addslashes($activity['description']); ?>,<?php echo addslashes($activity['user_name'] ?: 'System'); ?>\n";
            <?php endforeach; ?>
            
            return csv;
        }


        function generateInventoryReport() {
            openReportModal('inventory');
        }

        function generateMaintenanceReport() {
            openReportModal('maintenance');
        }

        function generatePCStatusReport() {
            openReportModal('pc-status');
        }

        function generateAuditReport() {
            openReportModal('audit');
        }
    </script>
</body>
</html>