<?php
// generate_report.php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

// Database configuration
$dbHost = '127.0.0.1';
$dbName = 'OnlineBookstore';
$dbUser = 'root';
$dbPass = ''; // set your password
$dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Initialize variables
$report_type = $_GET['report_type'] ?? 'previous_month_sales';
$specific_date = $_GET['specific_date'] ?? date('Y-m-d');
$book_isbn = $_GET['book_isbn'] ?? '';
$export = $_GET['export'] ?? '';
$report_data = [];
$columns = [];
$report_title = '';
$error = '';

// Helper function to format money
function money($v) {
    return number_format((float)$v, 2);
}

// Process report generation if form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (isset($_GET['generate']) || $export)) {
    // Validate inputs
    if ($report_type === 'daily_sales' && empty($specific_date)) {
        $error = "Please select a date for daily sales report.";
    } elseif ($report_type === 'book_order_count' && empty($book_isbn)) {
        $error = "Please enter a book ISBN for order history report.";
    } else {
        // Generate report based on type
        switch ($report_type) {
            case 'previous_month_sales':
                // Report A: Total sales for books in the previous month
                $columns = ['Total Orders', 'Total Revenue ($)', 'Average Order Value ($)', 'Minimum Order ($)', 'Maximum Order ($)'];
                $stmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as total_orders,
                        COALESCE(SUM(total_amount), 0) as total_revenue,
                        COALESCE(AVG(total_amount), 0) as avg_order_value,
                        COALESCE(MIN(total_amount), 0) as min_order_value,
                        COALESCE(MAX(total_amount), 0) as max_order_value
                    FROM Sales 
                    WHERE YEAR(sale_date) = YEAR(CURDATE() - INTERVAL 1 MONTH)
                      AND MONTH(sale_date) = MONTH(CURDATE() - INTERVAL 1 MONTH)
                      AND LOWER(status) != 'cancelled'
                ");
                $stmt->execute();
                $report_data = $stmt->fetch();
                $report_title = "Total Sales - Previous Month (" . date('F Y', strtotime('-1 month')) . ")";
                break;
                
            case 'daily_sales':
                // Report B: Total sales for books on a certain day
                $columns = ['Date', 'Total Orders', 'Total Revenue ($)', 'Average Order Value ($)'];
                $stmt = $pdo->prepare("
                    SELECT 
                        DATE(sale_date) as sale_date,
                        COUNT(*) as total_orders,
                        COALESCE(SUM(total_amount), 0) as total_revenue,
                        COALESCE(AVG(total_amount), 0) as avg_order_value
                    FROM Sales 
                    WHERE DATE(sale_date) = ?
                      AND LOWER(status) != 'cancelled'
                    GROUP BY DATE(sale_date)
                ");
                $stmt->execute([$specific_date]);
                $report_data = $stmt->fetch();
                $report_title = "Total Sales for " . date('F j, Y', strtotime($specific_date));
                break;
                
            case 'top5_customers':
                // Report C: Top 5 Customers (For the Last 3 Months)
                $columns = ['Rank', 'Customer Name', 'Email', 'Total Orders', 'Total Spent ($)', 'Last Order Date'];
                $stmt = $pdo->prepare("
                    SELECT 
                        ROW_NUMBER() OVER (ORDER BY SUM(s.total_amount) DESC) as rank,
                        CONCAT(u.first_name, ' ', u.last_name) as customer_name,
                        u.email,
                        COUNT(s.sale_id) as order_count,
                        COALESCE(SUM(s.total_amount), 0) as total_spent,
                        MAX(s.sale_date) as last_order_date
                    FROM Users u
                    JOIN Sales s ON u.user_id = s.user_id
                    WHERE s.sale_date >= CURDATE() - INTERVAL 3 MONTH
                      AND LOWER(s.status) != 'cancelled'
                      AND u.role = 'customer'
                    GROUP BY u.user_id
                    ORDER BY total_spent DESC
                    LIMIT 5
                ");
                $stmt->execute();
                $report_data = $stmt->fetchAll();
                $report_title = "Top 5 Customers (Last 3 Months)";
                break;
                
            case 'top10_books':
                // Report D: Top 10 Selling Books (For the Last 3 Months)
                $columns = ['Rank', 'ISBN', 'Title', 'Category', 'Price ($)', 'Copies Sold', 'Revenue ($)'];
                $stmt = $pdo->prepare("
                    SELECT 
                        ROW_NUMBER() OVER (ORDER BY SUM(si.quantity) DESC) as rank,
                        b.isbn,
                        b.title,
                        b.category,
                        b.price,
                        COALESCE(SUM(si.quantity), 0) as total_sold,
                        COALESCE(SUM(si.subtotal), 0) as total_revenue
                    FROM Books b
                    LEFT JOIN Sale_Items si ON b.isbn = si.isbn
                    LEFT JOIN Sales s ON si.sale_id = s.sale_id 
                        AND s.sale_date >= CURDATE() - INTERVAL 3 MONTH
                        AND LOWER(s.status) != 'cancelled'
                    GROUP BY b.isbn, b.title, b.category, b.price
                    HAVING total_sold > 0
                    ORDER BY total_sold DESC
                    LIMIT 10
                ");
                $stmt->execute();
                $report_data = $stmt->fetchAll();
                $report_title = "Top 10 Selling Books (Last 3 Months)";
                break;
                
            case 'book_order_count':
                // Report E: Total Number of Times a Specific Book Has Been Ordered
                $columns = ['Book Title', 'ISBN', 'Total Times Ordered', 'Total Quantity Ordered', 'Average per Order'];
                
                // Get book info
                $stmt = $pdo->prepare("SELECT isbn, title FROM Books WHERE isbn = ?");
                $stmt->execute([$book_isbn]);
                $book_info = $stmt->fetch();
                
                if ($book_info) {
                    // Count replenishment orders
                    $stmt = $pdo->prepare("
                        SELECT 
                            COUNT(*) as order_count,
                            COALESCE(SUM(quantity), 0) as total_quantity
                        FROM Replenishment_Orders
                        WHERE isbn = ?
                          AND LOWER(status) != 'cancelled'
                    ");
                    $stmt->execute([$book_isbn]);
                    $order_data = $stmt->fetch();
                    
                    $report_data = [
                        'title' => $book_info['title'],
                        'isbn' => $book_isbn,
                        'order_count' => $order_data['order_count'],
                        'total_quantity' => $order_data['total_quantity'],
                        'avg_per_order' => $order_data['order_count'] > 0 ? 
                            round($order_data['total_quantity'] / $order_data['order_count'], 2) : 0
                    ];
                    $report_title = "Book Order History - " . $book_info['title'];
                } else {
                    $error = "No book found with ISBN: $book_isbn";
                }
                break;
        }
        
        // Handle export if requested
        if ($export && empty($error)) {
            switch ($export) {
                case 'csv':
                    exportAsCSV($report_title, $columns, $report_data);
                    break;
                case 'excel':
                    exportAsExcel($report_title, $columns, $report_data);
                    break;
                case 'pdf':
                    exportAsPDF($report_title, $columns, $report_data, $specific_date);
                    break;
            }
        }
    }
}

// Export functions
function exportAsCSV($title, $columns, $data) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ', '_', $title)) . '_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // Add headers
    fputcsv($output, ['OnlineBookstore - ' . $title]);
    fputcsv($output, ['Generated: ' . date('Y-m-d H:i:s')]);
    fputcsv($output, []); // Empty line
    
    // Add column headers
    fputcsv($output, $columns);
    
    // Add data
    if (isset($data[0]) && is_array($data[0])) {
        // Multi-row data
        foreach ($data as $row) {
            fputcsv($output, array_values($row));
        }
    } else {
        // Single row data
        fputcsv($output, array_values($data));
    }
    
    fclose($output);
    exit;
}

function exportAsExcel($title, $columns, $data) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ', '_', $title)) . '_' . date('Y-m-d') . '.xls"');
    
    echo '<html><head><meta charset="UTF-8"></head><body>';
    echo '<table border="1">';
    
    // Title
    echo '<tr><th colspan="' . count($columns) . '" style="background:#4CAF50;color:white;font-size:16px;">';
    echo 'OnlineBookstore - ' . $title;
    echo '</th></tr>';
    
    // Generated date
    echo '<tr><td colspan="' . count($columns) . '">';
    echo '<strong>Generated:</strong> ' . date('Y-m-d H:i:s');
    echo '</td></tr>';
    
    // Empty row
    echo '<tr><td colspan="' . count($columns) . '"></td></tr>';
    
    // Column headers
    echo '<tr>';
    foreach ($columns as $column) {
        echo '<th style="background:#f2f2f2;font-weight:bold;">' . $column . '</th>';
    }
    echo '</tr>';
    
    // Data
    if (isset($data[0]) && is_array($data[0])) {
        // Multi-row data
        foreach ($data as $row) {
            echo '<tr>';
            foreach ($row as $value) {
                // Format money values
                if (is_numeric($value) && strpos(implode('', $columns), '$') !== false) {
                    $value = '$' . money($value);
                }
                echo '<td>' . htmlspecialchars($value) . '</td>';
            }
            echo '</tr>';
        }
    } else {
        // Single row data
        echo '<tr>';
        foreach ($data as $value) {
            echo '<td>' . htmlspecialchars($value) . '</td>';
        }
        echo '</tr>';
    }
    
    echo '</table>';
    echo '</body></html>';
    exit;
}

function exportAsPDF($title, $columns, $data, $specific_date) {
    // For PDF, we'll show a printable HTML version
    // In production, you would use a library like TCPDF, mPDF, or Dompdf
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= htmlspecialchars($title) ?> - OnlineBookstore</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                margin: 20px;
                color: #333;
            }
            
            .header {
                text-align: center;
                margin-bottom: 30px;
                border-bottom: 2px solid #333;
                padding-bottom: 10px;
            }
            
            .header h1 {
                color: #2c3e50;
                margin-bottom: 5px;
                font-size: 24px;
            }
            
            .meta-info {
                text-align: center;
                margin-bottom: 20px;
                font-size: 14px;
                color: #666;
            }
            
            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 20px;
                margin-bottom: 30px;
            }
            
            th {
                background-color: #f8f9fa;
                border: 1px solid #dee2e6;
                padding: 12px;
                text-align: left;
                font-weight: bold;
                color: #495057;
            }
            
            td {
                border: 1px solid #dee2e6;
                padding: 10px;
            }
            
            tr:nth-child(even) {
                background-color: #f8f9fa;
            }
            
            .summary {
                margin-top: 30px;
                padding: 15px;
                background-color: #f8f9fa;
                border-radius: 5px;
                border: 1px solid #dee2e6;
            }
            
            .footer {
                margin-top: 50px;
                text-align: center;
                font-size: 12px;
                color: #666;
                border-top: 1px solid #dee2e6;
                padding-top: 10px;
            }
            
            .no-print {
                margin-top: 30px;
                text-align: center;
            }
            
            @media print {
                .no-print {
                    display: none;
                }
                
                body {
                    margin: 0;
                    font-size: 12px;
                }
                
                table {
                    font-size: 11px;
                }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>OnlineBookstore</h1>
            <h2><?= htmlspecialchars($title) ?></h2>
        </div>
        
        <div class="meta-info">
            <p><strong>Generated:</strong> <?= date('F j, Y, g:i a') ?></p>
            <?php if ($specific_date): ?>
                <p><strong>Report Date:</strong> <?= date('F j, Y', strtotime($specific_date)) ?></p>
            <?php endif; ?>
        </div>
        
        <?php if (isset($data[0]) && is_array($data[0])): ?>
            <!-- Multi-row data table -->
            <table>
                <thead>
                    <tr>
                        <?php foreach ($columns as $column): ?>
                        <th><?= htmlspecialchars($column) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data as $row): ?>
                    <tr>
                        <?php foreach ($row as $value): ?>
                        <td>
                            <?php 
                            // Format money values
                            if (is_numeric($value) && preg_match('/\$/', implode('', $columns))) {
                                echo '$' . money($value);
                            } else {
                                echo htmlspecialchars($value);
                            }
                            ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div class="summary">
                <p><strong>Total Records:</strong> <?= count($data) ?></p>
                <?php if (strpos($title, 'Top 10 Selling Books') !== false): ?>
                    <p><strong>Total Books Sold:</strong> <?= array_sum(array_column($data, 'total_sold')) ?></p>
                    <p><strong>Total Revenue:</strong> $<?= money(array_sum(array_column($data, 'total_revenue'))) ?></p>
                <?php elseif (strpos($title, 'Top 5 Customers') !== false): ?>
                    <p><strong>Total Spent:</strong> $<?= money(array_sum(array_column($data, 'total_spent'))) ?></p>
                <?php endif; ?>
            </div>
            
        <?php else: ?>
            <!-- Single row data -->
            <div class="summary">
                <h3>Report Summary</h3>
                <table style="max-width: 600px; margin: 0 auto;">
                    <tbody>
                        <?php foreach ($columns as $index => $column): 
                            $value = is_array($data) ? ($data[array_keys($data)[$index]] ?? '') : '';
                        ?>
                        <tr>
                            <td style="font-weight: bold; width: 250px;"><?= htmlspecialchars($column) ?></td>
                            <td>
                                <?php 
                                if (is_numeric($value) && strpos($column, '$') !== false) {
                                    echo '$' . money($value);
                                } else {
                                    echo htmlspecialchars($value);
                                }
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        
        <div class="footer">
            <p>OnlineBookstore Management System &copy; <?= date('Y') ?></p>
            <p>Report generated automatically by the system.</p>
        </div>
        
        <div class="no-print">
            <button onclick="window.print()" style="padding: 10px 20px; background: #4361ee; color: white; border: none; border-radius: 5px; cursor: pointer; margin-right: 10px;">
                Print Report
            </button>
            <button onclick="window.close()" style="padding: 10px 20px; background: #6c757d; color: white; border: none; border-radius: 5px; cursor: pointer;">
                Close Window
            </button>
        </div>
        
        <script>
            // Auto-print when page loads
            window.onload = function() {
                setTimeout(function() {
                    window.print();
                }, 500);
            };
        </script>
    </body>
    </html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Reports | OnlineBookstore Admin</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --danger: #e74c3c;
            --warning: #f39c12;
            --info: #17a2b8;
            --light: #f8f9fa;
            --dark: #2c3e50;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f5f7fb;
            color: #333;
            min-height: 100vh;
        }
        
        .header {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header h1 {
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.5rem;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all .3s;
            font-size: 14px;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-success {
            background: var(--success);
            color: white;
        }
        
        .btn-outline {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }
        
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .card-header {
            padding: 20px;
            background: linear-gradient(135deg, var(--primary), #3a56d4);
            color: white;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .card-header h2 {
            font-size: 1.3rem;
        }
        
        .card-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.95rem;
        }
        
        .form-control {
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 1rem;
            width: 100%;
            max-width: 400px;
            transition: all .3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }
        
        .form-row {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .form-col {
            flex: 1;
            min-width: 250px;
        }
        
        .report-description {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary);
        }
        
        .report-description h4 {
            color: var(--dark);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .report-description p {
            color: var(--secondary);
            line-height: 1.6;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        
        .alert-success {
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        
        .report-results {
            margin-top: 30px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        thead {
            background: #f8f9fa;
        }
        
        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 2px solid #eee;
        }
        
        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        
        tbody tr:hover {
            background: #f8f9fa;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            border-left: 5px solid var(--primary);
            transition: transform .3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card h3 {
            font-size: 2.2rem;
            color: var(--primary);
            margin-bottom: 8px;
        }
        
        .stat-card p {
            color: var(--secondary);
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .export-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            flex-wrap: wrap;
        }
        
        .export-btn {
            padding: 12px 25px;
            border-radius: 6px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            transition: all .3s;
        }
        
        .export-pdf {
            background: #e74c3c;
            color: white;
        }
        
        .export-excel {
            background: #2ecc71;
            color: white;
        }
        
        .export-csv {
            background: #3498db;
            color: white;
        }
        
        .export-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            opacity: 0.9;
        }
        
        .no-data {
            text-align: center;
            padding: 50px 20px;
            color: var(--secondary);
        }
        
        .no-data i {
            font-size: 4rem;
            margin-bottom: 15px;
            color: #ddd;
            display: block;
        }
        
        .footer {
            text-align: center;
            margin-top: 40px;
            color: var(--secondary);
            font-size: 0.9rem;
            padding: 20px;
            border-top: 1px solid #eee;
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 15px;
                padding: 15px;
            }
            
            .header-actions {
                width: 100%;
                justify-content: center;
            }
            
            .form-row {
                flex-direction: column;
            }
            
            .form-col {
                width: 100%;
            }
            
            .export-buttons {
                flex-direction: column;
            }
            
            .export-btn {
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h1><i class="fas fa-chart-line"></i> Generate Reports</h1>
        <div class="header-actions">
            <a href="reports.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Back to Reports
            </a>
            <a href="admin_dashboard.php" class="btn btn-outline">
                <i class="fas fa-home"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- Main Container -->
    <div class="container">
        <!-- Report Selection Card -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-cog"></i>
                <h2>Report Configuration</h2>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>
                
                <form method="GET" action="generate_report.php">
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label for="report_type"><i class="fas fa-chart-bar"></i> Select Report Type</label>
                                <select name="report_type" id="report_type" class="form-control" required onchange="toggleReportFields()">
                                    <option value="previous_month_sales" <?= $report_type === 'previous_month_sales' ? 'selected' : '' ?>>A. Total Sales - Previous Month</option>
                                    <option value="daily_sales" <?= $report_type === 'daily_sales' ? 'selected' : '' ?>>B. Total Sales - Specific Day</option>
                                    <option value="top5_customers" <?= $report_type === 'top5_customers' ? 'selected' : '' ?>>C. Top 5 Customers (Last 3 Months)</option>
                                    <option value="top10_books" <?= $report_type === 'top10_books' ? 'selected' : '' ?>>D. Top 10 Selling Books (Last 3 Months)</option>
                                    <option value="book_order_count" <?= $report_type === 'book_order_count' ? 'selected' : '' ?>>E. Book Replenishment Order History</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Dynamic fields based on report type -->
                    <div id="report_fields">
                        <?php if ($report_type === 'daily_sales'): ?>
                            <div class="form-group">
                                <label for="specific_date"><i class="fas fa-calendar-day"></i> Select Date</label>
                                <input type="date" id="specific_date" name="specific_date" class="form-control" 
                                       value="<?= htmlspecialchars($specific_date) ?>" max="<?= date('Y-m-d') ?>" required>
                            </div>
                        <?php elseif ($report_type === 'book_order_count'): ?>
                            <div class="form-group">
                                <label for="book_isbn"><i class="fas fa-barcode"></i> Enter Book ISBN</label>
                                <input type="text" id="book_isbn" name="book_isbn" class="form-control" 
                                       placeholder="Enter ISBN (e.g., 9780132350884)" 
                                       value="<?= htmlspecialchars($book_isbn) ?>" required>
                                <small style="color: #666; display: block; margin-top: 5px;">
                                    Enter the ISBN of the book to view its replenishment order history
                                </small>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" name="generate" value="1" class="btn btn-primary">
                            <i class="fas fa-play-circle"></i> Generate Report
                        </button>
                    </div>
                </form>
                
                <!-- Report Descriptions -->
                <div class="report-description">
                    <h4><i class="fas fa-info-circle"></i> Report Description</h4>
                    <?php
                    $descriptions = [
                        'previous_month_sales' => 'Summarizes all sales that occurred in the month before the current date.',
                        'daily_sales' => 'The admin inputs a date; the system returns total sales for that date.',
                        'top5_customers' => 'Customers ranked by total purchase amount in descending order for the last 3 months.',
                        'top10_books' => 'Books ranked by the total number of copies sold in the last 3 months.',
                        'book_order_count' => 'Shows how many times the admin placed orders (replenishment orders) for a particular book.'
                    ];
                    ?>
                    <p><?= $descriptions[$report_type] ?? 'Select a report type to see its description.' ?></p>
                </div>
            </div>
        </div>

        <!-- Report Results -->
        <?php if (!empty($report_data) && empty($error)): ?>
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-chart-pie"></i>
                    <h2><?= htmlspecialchars($report_title) ?></h2>
                </div>
                <div class="card-body">
                    <div class="report-results">
                        <?php if ($report_type === 'previous_month_sales'): ?>
                            <!-- Stats Grid for Monthly Sales -->
                            <div class="stats-grid">
                                <div class="stat-card">
                                    <h3><?= number_format($report_data['total_orders']) ?></h3>
                                    <p>Total Orders</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($report_data['total_revenue']) ?></h3>
                                    <p>Total Revenue</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($report_data['avg_order_value']) ?></h3>
                                    <p>Average Order Value</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($report_data['min_order_value']) ?></h3>
                                    <p>Smallest Order</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($report_data['max_order_value']) ?></h3>
                                    <p>Largest Order</p>
                                </div>
                            </div>
                            
                        <?php elseif ($report_type === 'daily_sales'): ?>
                            <!-- Stats Grid for Daily Sales -->
                            <div class="stats-grid">
                                <div class="stat-card">
                                    <h3><?= number_format($report_data['total_orders']) ?></h3>
                                    <p>Total Orders</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($report_data['total_revenue']) ?></h3>
                                    <p>Total Revenue</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($report_data['avg_order_value']) ?></h3>
                                    <p>Average Order Value</p>
                                </div>
                            </div>
                            
                        <?php elseif (isset($report_data[0]) && is_array($report_data[0])): ?>
                            <!-- Table for multi-row data -->
                            <table>
                                <thead>
                                    <tr>
                                        <?php foreach ($columns as $column): ?>
                                            <th><?= htmlspecialchars($column) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($report_data as $row): ?>
                                        <tr>
                                            <?php foreach ($row as $value): ?>
                                                <td>
                                                    <?php
                                                    // Format money values
                                                    if (is_numeric($value) && preg_match('/\$/', implode('', $columns))) {
                                                        echo '$' . money($value);
                                                    } else {
                                                        echo htmlspecialchars($value);
                                                    }
                                                    ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            
                            <!-- Summary for table reports -->
                            <div class="report-description" style="margin-top: 20px;">
                                <h4><i class="fas fa-chart-bar"></i> Report Summary</h4>
                                <?php if ($report_type === 'top5_customers'): ?>
                                    <p><strong>Total Revenue from Top 5 Customers:</strong> 
                                       $<?= money(array_sum(array_column($report_data, 'total_spent'))) ?></p>
                                <?php elseif ($report_type === 'top10_books'): ?>
                                    <p><strong>Total Books Sold:</strong> <?= number_format(array_sum(array_column($report_data, 'total_sold'))) ?> copies</p>
                                    <p><strong>Total Revenue from Top 10 Books:</strong> $<?= money(array_sum(array_column($report_data, 'total_revenue'))) ?></p>
                                <?php endif; ?>
                            </div>
                            
                        <?php else: ?>
                            <!-- Single row data display -->
                            <div class="stats-grid">
                                <?php foreach ($report_data as $key => $value): ?>
                                    <?php if (!empty($value) && !is_numeric(array_search($key, array_keys($report_data)))): ?>
                                        <div class="stat-card">
                                            <h3>
                                                <?php
                                                if (is_numeric($value) && strpos($key, 'count') !== false || strpos($key, 'quantity') !== false) {
                                                    echo number_format($value);
                                                } elseif (is_numeric($value) && strpos($key, 'avg') !== false) {
                                                    echo number_format($value, 2);
                                                } else {
                                                    echo htmlspecialchars($value);
                                                }
                                                ?>
                                            </h3>
                                            <p>
                                                <?php
                                                $labels = [
                                                    'title' => 'Book Title',
                                                    'isbn' => 'ISBN',
                                                    'order_count' => 'Total Times Ordered',
                                                    'total_quantity' => 'Total Quantity Ordered',
                                                    'avg_per_order' => 'Average per Order'
                                                ];
                                                echo $labels[$key] ?? ucwords(str_replace('_', ' ', $key));
                                                ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Export Buttons -->
                        <div class="export-buttons">
                            <a href="generate_report.php?report_type=<?= urlencode($report_type) ?>&specific_date=<?= urlencode($specific_date) ?>&book_isbn=<?= urlencode($book_isbn) ?>&export=pdf" 
                               class="export-btn export-pdf" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export as PDF
                            </a>
                            <a href="generate_report.php?report_type=<?= urlencode($report_type) ?>&specific_date=<?= urlencode($specific_date) ?>&book_isbn=<?= urlencode($book_isbn) ?>&export=excel" 
                               class="export-btn export-excel" target="_blank">
                                <i class="fas fa-file-excel"></i> Export as Excel
                            </a>
                            <a href="generate_report.php?report_type=<?= urlencode($report_type) ?>&specific_date=<?= urlencode($specific_date) ?>&book_isbn=<?= urlencode($book_isbn) ?>&export=csv" 
                               class="export-btn export-csv" target="_blank">
                                <i class="fas fa-file-csv"></i> Export as CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['generate'])): ?>
            <!-- No data found -->
            <div class="card">
                <div class="card-body">
                    <div class="no-data">
                        <i class="fas fa-database"></i>
                        <h3>No Data Found</h3>
                        <p>No data available for the selected report criteria.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="footer">
            <p>OnlineBookstore Report Generator &copy; <?= date('Y') ?></p>
            <p><i class="fas fa-info-circle"></i> Reports A-E as per project requirements</p>
        </div>
    </div>

    <script>
        // Function to toggle report fields based on selected report type
        function toggleReportFields() {
            const reportType = document.getElementById('report_type').value;
            const reportFields = document.getElementById('report_fields');
            
            let html = '';
            
            if (reportType === 'daily_sales') {
                html = `
                    <div class="form-group">
                        <label for="specific_date"><i class="fas fa-calendar-day"></i> Select Date</label>
                        <input type="date" id="specific_date" name="specific_date" class="form-control" 
                               value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                `;
            } else if (reportType === 'book_order_count') {
                html = `
                    <div class="form-group">
                        <label for="book_isbn"><i class="fas fa-barcode"></i> Enter Book ISBN</label>
                        <input type="text" id="book_isbn" name="book_isbn" class="form-control" 
                               placeholder="Enter ISBN (e.g., 9780132350884)" required>
                        <small style="color: #666; display: block; margin-top: 5px;">
                            Enter the ISBN of the book to view its replenishment order history
                        </small>
                    </div>
                `;
            }
            
            reportFields.innerHTML = html;
            
            // Update report description
            const descriptions = {
                'previous_month_sales': 'Summarizes all sales that occurred in the month before the current date.',
                'daily_sales': 'The admin inputs a date; the system returns total sales for that date.',
                'top5_customers': 'Customers ranked by total purchase amount in descending order for the last 3 months.',
                'top10_books': 'Books ranked by the total number of copies sold in the last 3 months.',
                'book_order_count': 'Shows how many times the admin placed orders (replenishment orders) for a particular book.'
            };
            
            const descElement = document.querySelector('.report-description p');
            if (descElement) {
                descElement.textContent = descriptions[reportType] || 'Select a report type to see its description.';
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleReportFields();
        });
    </script>
</body>
</html>