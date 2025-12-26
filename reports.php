<?php
// reports.php - Reports adjusted to match current DB schema (Sales, Sale_Items, Replenishment_Orders)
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

// Get parameters for specific date report
$specific_date = $_GET['specific_date'] ?? date('Y-m-d');
$book_isbn = trim($_GET['book_isbn'] ?? '');

// Helper functions
function money($v) {
    return number_format((float)$v, 2);
}

/*
 Report A: Total sales for books in the previous month
 Uses table: Sales (sale_date, total_amount, status)
*/
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) AS total_orders,
        COALESCE(SUM(total_amount),0) AS total_sales,
        COALESCE(AVG(total_amount),0) AS avg_sale,
        COALESCE(MIN(total_amount),0) AS min_sale,
        COALESCE(MAX(total_amount),0) AS max_sale
    FROM Sales
    WHERE YEAR(sale_date) = YEAR(CURDATE() - INTERVAL 1 MONTH)
      AND MONTH(sale_date) = MONTH(CURDATE() - INTERVAL 1 MONTH)
      AND LOWER(status) != 'cancelled'
");
$stmt->execute();
$prev_month_sales = $stmt->fetch();

/*
 Report B: Total sales for books on a certain day
 Uses table: Sales
*/
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) AS total_orders,
        COALESCE(SUM(total_amount),0) AS total_sales,
        COALESCE(AVG(total_amount),0) AS avg_sale
    FROM Sales
    WHERE DATE(sale_date) = ?
      AND LOWER(status) != 'cancelled'
");
$stmt->execute([$specific_date]);
$specific_day_sales = $stmt->fetch();

/*
 Report C: Top 5 Customers (Last 3 Months)
 Uses tables: Users, Sales
*/
$stmt = $pdo->prepare("
    SELECT 
        u.user_id,
        CONCAT(u.first_name, ' ', u.last_name) AS customer_name,
        u.email,
        COUNT(s.sale_id) AS order_count,
        COALESCE(SUM(s.total_amount),0) AS total_spent,
        MAX(s.sale_date) AS last_order_date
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
$top_customers = $stmt->fetchAll();

/*
 Report D: Top 10 Selling Books (Last 3 Months)
 Uses tables: Sale_Items, Sales, Books
*/
$stmt = $pdo->prepare("
    SELECT 
        b.isbn,
        b.title,
        b.category,
        b.price AS price,
        SUM(si.quantity) AS total_copies_sold,
        COALESCE(SUM(si.subtotal), 0) AS total_revenue
    FROM Sale_Items si
    JOIN Sales s ON si.sale_id = s.sale_id
    JOIN Books b ON si.isbn = b.isbn
    WHERE s.sale_date >= CURDATE() - INTERVAL 3 MONTH
      AND LOWER(s.status) != 'cancelled'
    GROUP BY b.isbn, b.title, b.category, b.price
    ORDER BY total_copies_sold DESC
    LIMIT 10
");
$stmt->execute();
$top_books = $stmt->fetchAll();

/*
 Report E: Total Number of Times a Specific Book Has Been Ordered (Replenishment)
 Uses table: Replenishment_Orders (isbn, quantity, status, order_date)
*/
$book_order_count = null;
$book_info = null;
if ($book_isbn !== '') {
    // Get book info
    $stmt = $pdo->prepare("SELECT isbn, title FROM Books WHERE isbn = ?");
    $stmt->execute([$book_isbn]);
    $book_info = $stmt->fetch();

    if ($book_info) {
        // Count replenishment orders for this book
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) AS order_count,
                COALESCE(SUM(quantity),0) AS total_quantity
            FROM Replenishment_Orders
            WHERE isbn = ?
              AND LOWER(status) != 'cancelled'
        ");
        $stmt->execute([$book_isbn]);
        $book_order_count = $stmt->fetch();

        // Detailed order history (if you want details)
        $stmt = $pdo->prepare("
            SELECT
                ro.order_id,
                ro.order_date,
                ro.status,
                ro.quantity,
                ro.admin_user_id,
                p.name AS publisher_name
            FROM Replenishment_Orders ro
            JOIN Books b ON ro.isbn = b.isbn
            LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
            WHERE ro.isbn = ?
            ORDER BY ro.order_date DESC
        ");
        $stmt->execute([$book_isbn]);
        $order_details = $stmt->fetchAll();
    } else {
        $book_order_count = ['order_count' => 0, 'total_quantity' => 0];
        $order_details = [];
    }
} else {
    $order_details = [];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Reports | OnlineBookstore Admin</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* (same CSS as your original file) */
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
        * { margin:0; padding:0; box-sizing:border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: #f5f7fb; color:#333; }
        .header { background:white; box-shadow:0 2px 10px rgba(0,0,0,0.1); padding:15px 30px; display:flex; justify-content:space-between; align-items:center; position:sticky; top:0; z-index:100; }
        .header h1 { color:var(--dark); display:flex; align-items:center; gap:10px; font-size:1.5rem; }
        .header-actions { display:flex; gap:15px; align-items:center; }
        .btn { padding:8px 16px; border:none; border-radius:6px; cursor:pointer; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:8px; transition:all .3s; }
        .btn-primary { background:var(--primary); color:white; }
        .btn-outline { background:transparent; border:1px solid var(--primary); color:var(--primary); }
        .container { max-width:1200px; margin:20px auto; padding:0 20px; }
        .reports-container { display:grid; gap:20px; }
        .report-section { background:white; border-radius:10px; overflow:hidden; box-shadow:0 2px 10px rgba(0,0,0,0.05); }
        .report-header { padding:15px 20px; background:#f8f9fa; border-bottom:1px solid #eee; display:flex; justify-content:space-between; align-items:center; }
        .report-header h2 { color:var(--dark); display:flex; align-items:center; gap:10px; font-size:1.2rem; }
        .report-body { padding:20px; }
        .stats-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px,1fr)); gap:15px; margin-bottom:20px; }
        .stat-card { background:#f8f9fa; padding:20px; border-radius:8px; text-align:center; border-left:4px solid var(--primary); }
        .stat-card h3 { font-size:2rem; color:var(--primary); margin-bottom:5px; }
        .stat-card p { color:var(--secondary); font-size:.9rem; }
        table { width:100%; border-collapse:collapse; }
        thead { background:#f8f9fa; }
        th { padding:12px 15px; text-align:left; font-weight:600; color:var(--dark); border-bottom:2px solid #eee; }
        td { padding:12px 15px; border-bottom:1px solid #eee; }
        tbody tr:hover { background:#f8f9fa; }
        .rank { display:inline-block; width:24px; height:24px; background:var(--primary); color:white; border-radius:50%; text-align:center; line-height:24px; font-size:.8rem; font-weight:bold; }
        .rank-1 { background:#ffd700; } .rank-2 { background:#c0c0c0; } .rank-3 { background:#cd7f32; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; color:var(--dark); font-size:.9rem; }
        .form-control { padding:10px; border:1px solid #ddd; border-radius:6px; font-size:1rem; width:100%; max-width:300px; transition:border-color .3s; }
        .form-control:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 3px rgba(67,97,238,.1); }
        .search-form { display:flex; gap:10px; align-items:flex-end; }
        .book-search-container { background:#f8f9fa; padding:15px; border-radius:8px; margin-bottom:20px; }
        .no-data { text-align:center; padding:40px; color:var(--secondary); }
        .no-data i { font-size:3rem; margin-bottom:10px; color:#ddd; display:block; }
        @media (max-width:768px) {
            .header { flex-direction:column; gap:15px; padding:15px; }
            .header-actions { width:100%; justify-content:space-between; }
            .search-form { flex-direction:column; align-items:stretch; }
            .form-control { max-width:100%; }
            .stats-grid { grid-template-columns:1fr; }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h1><i class="fas fa-chart-bar"></i> System Reports</h1>
        <div class="header-actions">
            <a href="admin_dashboard.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
            <button onclick="window.print()" class="btn btn-outline">
                <i class="fas fa-print"></i> Print Reports
            </button>
        </div>
    </div>

    <!-- Main Container -->
    <div class="container">
        <div class="reports-container">
            <!-- Report A -->
            <div class="report-section">
                <div class="report-header">
                    <h2><i class="fas fa-calendar-alt"></i> A. Total Sales - Previous Month</h2>
                    <span style="color: var(--secondary); font-size: 0.9rem;">
                        <?= date('F Y', strtotime('last month')) ?>
                    </span>
                </div>
                <div class="report-body">
                    <?php if ($prev_month_sales['total_orders'] > 0): ?>
                        <div class="stats-grid">
                            <div class="stat-card">
                                <h3><?= number_format($prev_month_sales['total_orders']) ?></h3>
                                <p>Total Orders</p>
                            </div>
                            <div class="stat-card">
                                <h3>$<?= money($prev_month_sales['total_sales']) ?></h3>
                                <p>Total Sales</p>
                            </div>
                            <div class="stat-card">
                                <h3>$<?= money($prev_month_sales['avg_sale']) ?></h3>
                                <p>Average Order Value</p>
                            </div>
                            <div class="stat-card">
                                <h3>$<?= money($prev_month_sales['min_sale']) ?></h3>
                                <p>Smallest Order</p>
                            </div>
                            <div class="stat-card">
                                <h3>$<?= money($prev_month_sales['max_sale']) ?></h3>
                                <p>Largest Order</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-chart-line"></i>
                            <h3>No Sales Last Month</h3>
                            <p>No sales recorded for <?= date('F Y', strtotime('last month')) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Report B -->
            <div class="report-section">
                <div class="report-header">
                    <h2><i class="fas fa-calendar-day"></i> B. Total Sales - Specific Day</h2>
                </div>
                <div class="report-body">
                    <form method="GET" class="search-form">
                        <div class="form-group">
                            <label for="specific_date">Select Date</label>
                            <input type="date" id="specific_date" name="specific_date" class="form-control" 
                                   value="<?= htmlspecialchars($specific_date) ?>" max="<?= date('Y-m-d') ?>">
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> View Report
                        </button>
                    </form>
                    
                    <div style="margin-top:20px;">
                        <h3 style="margin-bottom:15px; color:var(--dark);">
                            Sales for <?= date('F j, Y', strtotime($specific_date)) ?>
                        </h3>
                        
                        <?php if ($specific_day_sales['total_orders'] > 0): ?>
                            <div class="stats-grid">
                                <div class="stat-card">
                                    <h3><?= number_format($specific_day_sales['total_orders']) ?></h3>
                                    <p>Total Orders</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($specific_day_sales['total_sales']) ?></h3>
                                    <p>Total Sales</p>
                                </div>
                                <div class="stat-card">
                                    <h3>$<?= money($specific_day_sales['avg_sale']) ?></h3>
                                    <p>Average Order Value</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="no-data" style="padding:20px;">
                                <i class="fas fa-calendar-times"></i>
                                <h3>No Sales on This Date</h3>
                                <p>No sales recorded for <?= date('F j, Y', strtotime($specific_date)) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Report C -->
            <div class="report-section">
                <div class="report-header">
                    <h2><i class="fas fa-trophy"></i> C. Top 5 Customers (Last 3 Months)</h2>
                    <span style="color: var(--secondary); font-size: 0.9rem;">
                        <?= date('M j, Y', strtotime('-3 months')) ?> - <?= date('M j, Y') ?>
                    </span>
                </div>
                <div class="report-body">
                    <?php if (!empty($top_customers)): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Rank</th>
                                    <th>Customer Name</th>
                                    <th>Email</th>
                                    <th>Orders</th>
                                    <th>Total Spent</th>
                                    <th>Last Order</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_customers as $index => $customer): ?>
                                <tr>
                                    <td><span class="rank rank-<?= $index + 1 ?>"><?= $index + 1 ?></span></td>
                                    <td><strong><?= htmlspecialchars($customer['customer_name']) ?></strong></td>
                                    <td><?= htmlspecialchars($customer['email']) ?></td>
                                    <td><?= number_format($customer['order_count']) ?></td>
                                    <td><strong>$<?= money($customer['total_spent']) ?></strong></td>
                                    <td><?= date('M j, Y', strtotime($customer['last_order_date'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <div style="margin-top:20px; padding:15px; background:#f8f9fa; border-radius:8px;">
                            <p><strong>Total Revenue from Top 5 Customers:</strong> 
                               $<?= money(array_sum(array_column($top_customers, 'total_spent'))) ?></p>
                            <p><strong>Average Spending per Customer:</strong> 
                               $<?= money(array_sum(array_column($top_customers, 'total_spent')) / count($top_customers)) ?></p>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-users"></i>
                            <h3>No Customer Data</h3>
                            <p>No customer purchases in the last 3 months.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Report D -->
            <div class="report-section">
                <div class="report-header">
                    <h2><i class="fas fa-book"></i> D. Top 10 Selling Books (Last 3 Months)</h2>
                    <span style="color: var(--secondary); font-size: 0.9rem;">
                        <?= date('M j, Y', strtotime('-3 months')) ?> - <?= date('M j, Y') ?>
                    </span>
                </div>
                <div class="report-body">
                    <?php if (!empty($top_books)): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Rank</th>
                                    <th>ISBN</th>
                                    <th>Title</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th>Copies Sold</th>
                                    <th>Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_books as $index => $book): ?>
                                <tr>
                                    <td><span class="rank rank-<?= min($index + 1, 3) ?>"><?= $index + 1 ?></span></td>
                                    <td><code><?= htmlspecialchars($book['isbn']) ?></code></td>
                                    <td><strong><?= htmlspecialchars($book['title']) ?></strong></td>
                                    <td><span style="background:#e3f2fd; padding:3px 8px; border-radius:4px; font-size:0.85rem;"><?= htmlspecialchars($book['category']) ?></span></td>
                                    <td>$<?= money($book['price']) ?></td>
                                    <td><strong><?= number_format($book['total_copies_sold']) ?></strong></td>
                                    <td><strong>$<?= money($book['total_revenue']) ?></strong></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <div style="margin-top:20px; padding:15px; background:#f8f9fa; border-radius:8px;">
                            <p><strong>Total Books Sold:</strong> <?= number_format(array_sum(array_column($top_books, 'total_copies_sold'))) ?> copies</p>
                            <p><strong>Total Revenue from Top 10 Books:</strong> $<?= money(array_sum(array_column($top_books, 'total_revenue'))) ?></p>
                            <p><strong>Average Price of Top Sellers:</strong> $<?= money(array_sum(array_column($top_books, 'price')) / count($top_books)) ?></p>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-book"></i>
                            <h3>No Book Sales Data</h3>
                            <p>No book sales in the last 3 months.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Report E -->
            <div class="report-section">
                <div class="report-header">
                    <h2><i class="fas fa-clipboard-list"></i> E. Book Replenishment Order History</h2>
                </div>
                <div class="report-body">
                    <div class="book-search-container">
                        <form method="GET" class="search-form">
                            <div class="form-group">
                                <label for="book_isbn">Enter Book ISBN</label>
                                <input type="text" id="book_isbn" name="book_isbn" class="form-control" 
                                       placeholder="Enter ISBN (e.g., 9780132350884)" 
                                       value="<?= htmlspecialchars($book_isbn) ?>">
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Check Orders
                            </button>
                        </form>
                    </div>
                    
                    <?php if ($book_isbn !== ''): ?>
                        <div style="margin-top:20px;">
                            <?php if ($book_info): ?>
                                <?php if ($book_order_count && $book_order_count['order_count'] > 0): ?>
                                    <h3 style="color:var(--dark); margin-bottom:15px;">
                                        <i class="fas fa-book"></i> <?= htmlspecialchars($book_info['title']) ?> 
                                        (ISBN: <code><?= htmlspecialchars($book_isbn) ?></code>)
                                    </h3>
                                    
                                    <div class="stats-grid">
                                        <div class="stat-card">
                                            <h3><?= number_format($book_order_count['order_count']) ?></h3>
                                            <p>Total Times Ordered</p>
                                        </div>
                                        <div class="stat-card">
                                            <h3><?= number_format($book_order_count['total_quantity']) ?></h3>
                                            <p>Total Quantity Ordered</p>
                                        </div>
                                        <div class="stat-card">
                                            <h3><?= number_format($book_order_count['total_quantity'] / max(1, $book_order_count['order_count'])) ?></h3>
                                            <p>Average per Order</p>
                                        </div>
                                    </div>
                                    
                                    <!-- Detailed order history -->
                                    <h4 style="margin:20px 0 10px 0; color:var(--dark);">Order Details:</h4>
                                    <?php if (!empty($order_details)): ?>
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Order ID</th>
                                                    <th>Order Date</th>
                                                    <th>Publisher</th>
                                                    <th>Quantity</th>
                                                    <th>Status</th>
                                                    <th>Admin</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($order_details as $order): ?>
                                                <tr>
                                                    <td>#<?= htmlspecialchars($order['order_id']) ?></td>
                                                    <td><?= date('M j, Y', strtotime($order['order_date'])) ?></td>
                                                    <td><?= htmlspecialchars($order['publisher_name'] ?? '—') ?></td>
                                                    <td><?= number_format($order['quantity']) ?></td>
                                                    <td>
                                                        <span style="
                                                            padding:3px 8px;
                                                            border-radius:4px;
                                                            font-size:0.85rem;
                                                            background: <?= (strtolower($order['status']) == 'confirmed') ? '#d4edda' : '#fff3cd' ?>;
                                                            color: <?= (strtolower($order['status']) == 'confirmed') ? '#155724' : '#856404' ?>;
                                                        "><?= htmlspecialchars(ucfirst($order['status'])) ?></span>
                                                    </td>
                                                    <td><?= htmlspecialchars($order['admin_user_id'] ?? '—') ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    <?php endif; ?>
                                    
                                <?php else: ?>
                                    <div class="no-data" style="padding:20px;">
                                        <i class="fas fa-box-open"></i>
                                        <h3>No Replenishment Orders</h3>
                                        <p>No replenishment orders found for <strong><?= htmlspecialchars($book_info['title']) ?></strong> (ISBN: <code><?= htmlspecialchars($book_isbn) ?></code>)</p>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="no-data" style="padding:20px;">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <h3>Book Not Found</h3>
                                    <p>No book found with ISBN: <code><?= htmlspecialchars($book_isbn) ?></code></p>
                                    <p style="margin-top:10px;">
                                        <a href="manage_books.php" class="btn btn-primary">
                                            <i class="fas fa-book"></i> View All Books
                                        </a>
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-data" style="padding:20px;">
                            <i class="fas fa-search"></i>
                            <h3>Enter a Book ISBN</h3>
                            <p>Please enter a book ISBN to view its replenishment order history.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Report Summary -->
        <div style="margin-top:30px; padding:20px; background:white; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,0.05);">
            <h3 style="color:var(--dark); margin-bottom:15px; display:flex; align-items:center; gap:10px;">
                <i class="fas fa-chart-pie"></i> Report Summary
            </h3>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px,1fr)); gap:15px;">
                <div style="text-align:center;">
                    <div style="font-size:1.2rem; font-weight:bold; color:var(--primary);">
                        <?= $prev_month_sales['total_orders'] ?? 0 ?>
                    </div>
                    <div style="color:var(--secondary); font-size:0.9rem;">Orders Last Month</div>
                </div>
                <div style="text-align:center;">
                    <div style="font-size:1.2rem; font-weight:bold; color:var(--success);">
                        <?= count($top_customers) ?>
                    </div>
                    <div style="color:var(--secondary); font-size:0.9rem;">Top Customers</div>
                </div>
                <div style="text-align:center;">
                    <div style="font-size:1.2rem; font-weight:bold; color:var(--info);">
                        <?= count($top_books) ?>
                    </div>
                    <div style="color:var(--secondary); font-size:0.9rem;">Top Selling Books</div>
                </div>
                <div style="text-align:center;">
                    <div style="font-size:1.2rem; font-weight:bold; color:var(--warning);">
                        <?= ($book_order_count && isset($book_order_count['order_count'])) ? $book_order_count['order_count'] : '--' ?>
                    </div>
                    <div style="color:var(--secondary); font-size:0.9rem;">Book Orders Checked</div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div style="text-align:center; margin-top:30px; color:var(--secondary); font-size:0.9rem; padding:20px;">
            <p>OnlineBookstore System Reports &copy; <?= date('Y') ?> | Generated on <?= date('F j, Y, g:i a') ?></p>
            <p style="margin-top:5px; font-size:0.85rem;"><i class="fas fa-info-circle"></i> Reports A-E as per project requirements</p>
        </div>
    </div>
</body>
</html>
