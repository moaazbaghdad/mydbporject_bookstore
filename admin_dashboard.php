<?php
// admin_dashboard.php
// Modern admin dashboard for OnlineBookstore


session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}


// --- Configuration ---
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
    http_response_code(500);
    echo "<h1>Database connection failed</h1>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    exit;
}

// ---------------------------
// Fetch dashboard data (unchanged from original)
// ---------------------------

// KPI: Total Sales Today
$stmt = $pdo->query("SELECT COALESCE(SUM(total_amount),0) AS total_sales_today FROM Sales WHERE DATE(sale_date) = CURDATE() AND status NOT IN ('cancelled')");
$kpiSalesToday = $stmt->fetchColumn();

// KPI: Total Sales This Month
$stmt = $pdo->query("SELECT COALESCE(SUM(total_amount),0) AS total_sales_month FROM Sales WHERE YEAR(sale_date) = YEAR(CURDATE()) AND MONTH(sale_date) = MONTH(CURDATE()) AND status NOT IN ('cancelled')");
$kpiSalesMonth = $stmt->fetchColumn();

// KPI: Orders Today
$stmt = $pdo->query("SELECT COUNT(*) FROM Sales WHERE DATE(sale_date) = CURDATE()");
$kpiOrdersToday = (int)$stmt->fetchColumn();

// KPI: Active Customers
$stmt = $pdo->query("SELECT COUNT(*) FROM Users WHERE role = 'customer'");
$kpiCustomers = (int)$stmt->fetchColumn();

// KPI: Total Books in Inventory
$stmt = $pdo->query("SELECT COALESCE(SUM(stock_quantity),0) FROM Books");
$kpiBooksInStock = (int)$stmt->fetchColumn();

// KPI: Low Stock Items
$stmt = $pdo->query("SELECT COUNT(*) FROM Books WHERE stock_quantity < threshold");
$kpiLowStock = (int)$stmt->fetchColumn();

// KPI: Pending Orders
$stmt = $pdo->query("SELECT COUNT(*) FROM Replenishment_Orders WHERE status = 'pending'");
$kpiPendingOrders = (int)$stmt->fetchColumn();

// Inventory: Low stock books
$stmt = $pdo->prepare("SELECT isbn, title, stock_quantity, threshold FROM Books WHERE stock_quantity < threshold ORDER BY stock_quantity ASC LIMIT 5");
$stmt->execute();
$lowStockBooks = $stmt->fetchAll();

// Out of stock books
$stmt = $pdo->prepare("SELECT isbn, title FROM Books WHERE stock_quantity = 0 LIMIT 5");
$stmt->execute();
$outOfStockBooks = $stmt->fetchAll();

// Recent Sales (latest 5)
$stmt = $pdo->query("SELECT s.sale_id, COALESCE(CONCAT(u.first_name, ' ', u.last_name),'Guest') AS customer_name, s.sale_date, s.total_amount, s.status FROM Sales s LEFT JOIN Users u ON s.user_id = u.user_id ORDER BY s.sale_date DESC LIMIT 5");
$recentSales = $stmt->fetchAll();

// Pending Replenishment Orders
$stmt = $pdo->query("SELECT ro.order_id, ro.isbn, b.title, ro.quantity, ro.order_date FROM Replenishment_Orders ro JOIN Books b ON ro.isbn = b.isbn WHERE ro.status = 'pending' ORDER BY ro.order_date ASC LIMIT 5");
$pendingReplenishments = $stmt->fetchAll();

// Best-selling books (last 30 days) - Fixed query
$stmt = $pdo->query("
    SELECT b.isbn, b.title AS book_title, COALESCE(SUM(si.quantity), 0) AS total_sold 
    FROM Books b 
    LEFT JOIN Sale_Items si ON b.isbn = si.isbn 
    LEFT JOIN Sales s ON si.sale_id = s.sale_id 
        AND s.sale_date >= CURDATE() - INTERVAL 30 DAY 
        AND s.status NOT IN ('cancelled')
    GROUP BY b.isbn, b.title 
    ORDER BY total_sold DESC 
    LIMIT 5
");
$topBooks = $stmt->fetchAll();

// Top customers (last 30 days)
$stmt = $pdo->query("
    SELECT u.user_id, CONCAT(u.first_name, ' ', u.last_name) AS customer_name, 
           COALESCE(SUM(s.total_amount), 0) AS total_spent 
    FROM Users u 
    LEFT JOIN Sales s ON u.user_id = s.user_id 
        AND s.sale_date >= CURDATE() - INTERVAL 30 DAY 
        AND s.status NOT IN ('cancelled')
    WHERE u.role = 'customer'
    GROUP BY u.user_id 
    ORDER BY total_spent DESC 
    LIMIT 5
");
$topCustomers = $stmt->fetchAll();

// Sales trend (last 7 days) for chart
$stmt = $pdo->query("
    SELECT DATE(sale_date) AS day, COALESCE(SUM(total_amount),0) AS total 
    FROM Sales 
    WHERE sale_date >= CURDATE() - INTERVAL 6 DAY 
        AND status NOT IN ('cancelled')
    GROUP BY day 
    ORDER BY day ASC
");
$salesTrendRows = $stmt->fetchAll();

// Prepare chart data
$chartLabels = [];
$chartData = [];
$days = [];
for ($i = 6; $i >= 0; $i--) {
    $d = new DateTime();
    $d->modify("-{$i} days");
    $days[$d->format('Y-m-d')] = 0.0;
}
foreach ($salesTrendRows as $r) {
    $days[$r['day']] = (float)$r['total'];
}
foreach ($days as $day => $total) {
    $chartLabels[] = date('D', strtotime($day)); // Show day names
    $chartData[] = $total;
}

// Category distribution
$stmt = $pdo->query("SELECT category, COUNT(*) as count FROM Books GROUP BY category");
$categoryData = $stmt->fetchAll();

// Helper functions
function money($v) {
    return number_format((float)$v, 2);
}

function getStatusColor($status) {
    $colors = [
        'pending' => 'warning',
        'processing' => 'info',
        'shipped' => 'primary',
        'delivered' => 'success',
        'cancelled' => 'danger',
        'completed' => 'success'
    ];
    return $colors[strtolower($status)] ?? 'secondary';
}

function getStockColor($stock, $threshold) {
    if ($stock == 0) return 'danger';
    if ($stock < $threshold) return 'warning';
    return 'success';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | OnlineBookstore Admin</title>
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --info: #17a2b8;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #f8f9fa;
            --dark: #2c3e50;
            --sidebar-width: 250px;
            --header-height: 70px;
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
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--dark) 0%, #1a252f 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            text-align: center;
        }

        .sidebar-header h2 {
            font-size: 1.5rem;
            font-weight: 600;
        }

        .sidebar-header .subtitle {
            font-size: 0.85rem;
            opacity: 0.7;
            margin-top: 5px;
        }

        .nav-links {
            padding: 20px 0;
        }

        .nav-links li {
            list-style: none;
        }

        .nav-links a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }

        .nav-links a:hover,
        .nav-links a.active {
            background: rgba(255,255,255,0.1);
            color: white;
            border-left-color: var(--primary);
        }

        .nav-links a i {
            width: 30px;
            font-size: 1.1rem;
        }

        .nav-links .badge {
            margin-left: auto;
            background: var(--primary);
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.75rem;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            padding: 20px;
            width: calc(100% - var(--sidebar-width));
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 15px 0;
            border-bottom: 1px solid #e0e6ef;
        }

        .header h1 {
            font-size: 1.8rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
            border-left: 4px solid var(--primary);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }

        .stat-card.warning { border-left-color: var(--warning); }
        .stat-card.success { border-left-color: var(--success); }
        .stat-card.danger { border-left-color: var(--danger); }
        .stat-card.info { border-left-color: var(--info); }

        .stat-card .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .stat-card .stat-title {
            font-size: 0.9rem;
            color: var(--secondary);
            font-weight: 500;
        }

        .stat-card .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }

        .stat-card .stat-icon.primary { background: var(--primary); }
        .stat-card .stat-icon.success { background: var(--success); }
        .stat-card .stat-icon.warning { background: var(--warning); }
        .stat-card .stat-icon.danger { background: var(--danger); }
        .stat-card .stat-icon.info { background: var(--info); }

        .stat-card .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--dark);
        }

        .stat-card .stat-change {
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .stat-card .stat-change.positive { color: var(--success); }
        .stat-card .stat-change.negative { color: var(--danger); }

        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        @media (max-width: 1200px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Chart Container */
        .chart-container {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            height: 100%;
        }

        .chart-container h3 {
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Tables */
        .table-container {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }

        .table-header {
            padding: 15px 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #e0e6ef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-header h3 {
            margin: 0;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-header .btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
        }

        .table-content {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f8f9fa;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 1px solid #e0e6ef;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #e0e6ef;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-badge.pending { background: #fff3cd; color: #856404; }
        .status-badge.completed { background: #d4edda; color: #155724; }
        .status-badge.processing { background: #d1ecf1; color: #0c5460; }
        .status-badge.shipped { background: #cce5ff; color: #004085; }
        .status-badge.delivered { background: #d4edda; color: #155724; }
        .status-badge.cancelled { background: #f8d7da; color: #721c24; }

        .stock-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .stock-badge.low { background: #fff3cd; color: #856404; }
        .stock-badge.out { background: #f8d7da; color: #721c24; }
        .stock-badge.good { background: #d4edda; color: #155724; }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .action-btn {
            background: white;
            border-radius: 10px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: var(--dark);
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }

        .action-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
            color: var(--primary);
        }

        .action-btn i {
            font-size: 2rem;
            margin-bottom: 10px;
            color: var(--primary);
        }

        .action-btn span {
            font-weight: 600;
            text-align: center;
        }

        /* Footer */
        .footer {
            text-align: center;
            padding: 20px;
            color: var(--secondary);
            font-size: 0.9rem;
            border-top: 1px solid #e0e6ef;
            margin-top: 30px;
        }

        /* Mobile Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
                overflow: hidden;
            }
            
            .sidebar:hover {
                width: var(--sidebar-width);
            }
            
            .sidebar-header h2,
            .nav-links a span,
            .sidebar-header .subtitle {
                display: none;
            }
            
            .sidebar:hover .sidebar-header h2,
            .sidebar:hover .nav-links a span,
            .sidebar:hover .sidebar-header .subtitle {
                display: block;
            }
            
            .main-content {
                margin-left: 70px;
                width: calc(100% - 70px);
            }
            
            .sidebar:hover ~ .main-content {
                margin-left: var(--sidebar-width);
                width: calc(100% - var(--sidebar-width));
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .header-actions {
                width: 100%;
                justify-content: space-between;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(0,0,0,.1);
            border-radius: 50%;
            border-top-color: var(--primary);
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Bookstore Admin</h2>
            <div class="subtitle">Dashboard </div>
        </div>
        
        <ul class="nav-links">
            <li><a href="#" class="active"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_books.php"><i class="fas fa-book"></i> <span>Manage Books</span></a></li>
            <li><a href="replenishment_orders.php"><i class="fas fa-truck-loading"></i> <span>Replenishment</span> 
                <?php if($kpiPendingOrders > 0): ?>
                <span class="badge"><?= $kpiPendingOrders ?></span>
                <?php endif; ?>
            </a></li>
            <li><a href="manage_users.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> <span>Sales</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-tachometer-alt"></i> Dashboard Overview</h1>
            
            <div class="header-actions">
                <div style="position: relative;">
                    <i class="fas fa-bell" style="font-size: 1.2rem; cursor: pointer;"></i>
                    <?php if($kpiLowStock > 0 || $kpiPendingOrders > 0): ?>
                    <span style="position: absolute; top: -5px; right: -5px; background: var(--danger); color: white; width: 18px; height: 18px; border-radius: 50%; font-size: 0.7rem; display: flex; align-items: center; justify-content: center;">
                        <?= $kpiLowStock + $kpiPendingOrders ?>
                    </span>
                    <?php endif; ?>
                </div>
                
                <div class="user-profile">
                    <div class="user-avatar">A</div>
                    <div>
                        <div style="font-weight: 600;">Admin User</div>
                        <div style="font-size: 0.85rem; color: var(--secondary);">Administrator</div>
                    </div>
                    <i class="fas fa-chevron-down" style="margin-left: 5px;"></i>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="add_book.php" class="action-btn">
                <i class="fas fa-plus-circle"></i>
                <span>Add New Book</span>
            </a>
            <a href="manage_books" class="action-btn">
                <i class="fas fa-boxes"></i>
                <span>Manage Inventory</span>
            </a>
            <a href="sales.php" class="action-btn">
                <i class="fas fa-clipboard-check"></i>
                <span>Process Orders</span>
            </a>
            <a href="generate_report.php" class="action-btn">
                <i class="fas fa-file-export"></i>
                <span>Generate Report</span>
            </a>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-title">Today's Sales</div>
                    <div class="stat-icon primary"><i class="fas fa-dollar-sign"></i></div>
                </div>
                <div class="stat-value">$<?= money($kpiSalesToday) ?></div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i>
                    12% from yesterday
                </div>
            </div>
            
            <div class="stat-card success">
                <div class="stat-header">
                    <div class="stat-title">Monthly Revenue</div>
                    <div class="stat-icon success"><i class="fas fa-chart-line"></i></div>
                </div>
                <div class="stat-value">$<?= money($kpiSalesMonth) ?></div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i>
                    8% from last month
                </div>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-header">
                    <div class="stat-title">Active Customers</div>
                    <div class="stat-icon warning"><i class="fas fa-users"></i></div>
                </div>
                <div class="stat-value"><?= $kpiCustomers ?></div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i>
                    5 new today
                </div>
            </div>
            
            <div class="stat-card danger">
                <div class="stat-header">
                    <div class="stat-title">Low Stock Items</div>
                    <div class="stat-icon danger"><i class="fas fa-exclamation-triangle"></i></div>
                </div>
                <div class="stat-value"><?= $kpiLowStock ?></div>
                <div class="stat-change negative">
                    <i class="fas fa-arrow-down"></i>
                    Needs attention
                </div>
            </div>
        </div>

        <!-- Dashboard Grid -->
        <div class="dashboard-grid">
            <!-- Left Column -->
            <div>
                <!-- Sales Chart -->
                <div class="chart-container">
                    <h3><i class="fas fa-chart-line"></i> Sales Trend (Last 7 Days)</h3>
                    <canvas id="salesChart" height="250"></canvas>
                </div>
                
                <!-- Recent Sales Table -->
                <div class="table-container">
                    <div class="table-header">
                        <h3><i class="fas fa-shopping-cart"></i> Recent Sales</h3>
                        <a href="sales.php" class="btn">View All</a>
                    </div>
                    <div class="table-content">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Customer</th>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recentSales as $sale): ?>
                                <tr>
                                    <td>#<?= $sale['sale_id'] ?></td>
                                    <td><?= htmlspecialchars($sale['customer_name']) ?></td>
                                    <td><?= date('M d, Y', strtotime($sale['sale_date'])) ?></td>
                                    <td><strong>$<?= money($sale['total_amount']) ?></strong></td>
                                    <td><span class="status-badge <?= $sale['status'] ?>"><?= ucfirst($sale['status']) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($recentSales)): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; padding: 30px; color: var(--secondary);">
                                        <i class="fas fa-shopping-cart" style="font-size: 2rem; margin-bottom: 10px; display: block;"></i>
                                        No recent sales
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Right Column -->
            <div>
                <!-- Inventory Alerts -->
                <div class="table-container">
                    <div class="table-header">
                        <h3><i class="fas fa-exclamation-triangle"></i> Inventory Alerts</h3>
                        <a href="manage_inventory.php" class="btn">Manage</a>
                    </div>
                    <div class="table-content">
                        <table>
                            <thead>
                                <tr>
                                    <th>Book</th>
                                    <th>Stock</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($lowStockBooks as $book): ?>
                                <tr>
                                    <td><?= htmlspecialchars(substr($book['title'], 0, 30)) . (strlen($book['title']) > 30 ? '...' : '') ?></td>
                                    <td><?= $book['stock_quantity'] ?></td>
                                    <td><span class="stock-badge low">Low Stock</span></td>
                                </tr>
                                <?php endforeach; ?>
                                
                                <?php foreach($outOfStockBooks as $book): ?>
                                <tr>
                                    <td><?= htmlspecialchars(substr($book['title'], 0, 30)) . (strlen($book['title']) > 30 ? '...' : '') ?></td>
                                    <td>0</td>
                                    <td><span class="stock-badge out">Out of Stock</span></td>
                                </tr>
                                <?php endforeach; ?>
                                
                                <?php if(empty($lowStockBooks) && empty($outOfStockBooks)): ?>
                                <tr>
                                    <td colspan="3" style="text-align: center; padding: 20px; color: var(--success);">
                                        <i class="fas fa-check-circle" style="margin-right: 5px;"></i>
                                        All books are sufficiently stocked
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Pending Replenishment -->
                <div class="table-container">
                    <div class="table-header">
                        <h3><i class="fas fa-truck-loading"></i> Pending Replenishment</h3>
                        <a href="replenishment_orders.php" class="btn">View All</a>
                    </div>
                    <div class="table-content">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Book</th>
                                    <th>Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($pendingReplenishments as $order): ?>
                                <tr>
                                    <td>#<?= $order['order_id'] ?></td>
                                    <td><?= htmlspecialchars(substr($order['title'], 0, 25)) . (strlen($order['title']) > 25 ? '...' : '') ?></td>
                                    <td><?= $order['quantity'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($pendingReplenishments)): ?>
                                <tr>
                                    <td colspan="3" style="text-align: center; padding: 20px; color: var(--secondary);">
                                        No pending orders
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Top Books Chart -->
                <div class="chart-container">
                    <h3><i class="fas fa-trophy"></i> Top Selling Books (30 Days)</h3>
                    <canvas id="topBooksChart" height="200"></canvas>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            OnlineBookstore Admin Dashboard &copy; <?= date('Y') ?> | Last updated: <?= date('F j, Y, g:i a') ?>
        </div>
    </div>

    <script>
        // Sales Chart
        const salesCtx = document.getElementById('salesChart').getContext('2d');
        const salesChart = new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chartLabels) ?>,
                datasets: [{
                    label: 'Sales ($)',
                    data: <?= json_encode($chartData) ?>,
                    backgroundColor: 'rgba(67, 97, 238, 0.1)',
                    borderColor: 'rgba(67, 97, 238, 1)',
                    borderWidth: 2,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: 'rgba(67, 97, 238, 1)',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: function(context) {
                                return 'Sales: $' + context.parsed.y.toFixed(2);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            drawBorder: false
                        },
                        ticks: {
                            callback: function(value) {
                                return '$' + value;
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });

        // Top Books Chart
        const topBooksCtx = document.getElementById('topBooksChart').getContext('2d');
        const topBooksChart = new Chart(topBooksCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_column($topBooks, 'book_title')) ?>,
                datasets: [{
                    label: 'Copies Sold',
                    data: <?= json_encode(array_column($topBooks, 'total_sold')) ?>,
                    backgroundColor: [
                        'rgba(67, 97, 238, 0.8)',
                        'rgba(67, 97, 238, 0.6)',
                        'rgba(67, 97, 238, 0.4)',
                        'rgba(67, 97, 238, 0.3)',
                        'rgba(67, 97, 238, 0.2)'
                    ],
                    borderColor: 'rgba(67, 97, 238, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            drawBorder: false
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });

        // Auto-refresh dashboard every 60 seconds
        setTimeout(function() {
            window.location.reload();
        }, 60000);
    </script>
</body>
</html>