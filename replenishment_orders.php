<?php
// replenishment_orders.php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// --- Database Configuration ---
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

// Handle form actions
$action = $_POST['action'] ?? '';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'confirm_order') {
        $order_id = $_POST['order_id'] ?? '';
        
        if ($order_id) {
            try {
                $pdo->beginTransaction();
                
                // 1. Get order details
                $stmt = $pdo->prepare("
                    SELECT ro.isbn, ro.quantity, b.stock_quantity, b.threshold
                    FROM Replenishment_Orders ro
                    JOIN Books b ON ro.isbn = b.isbn
                    WHERE ro.order_id = ? AND ro.status = 'pending'
                ");
                $stmt->execute([$order_id]);
                $order = $stmt->fetch();
                
                if ($order) {
                    // 2. Update book stock
                    $new_stock = $order['stock_quantity'] + $order['quantity'];
                    $stmt = $pdo->prepare("
                        UPDATE Books 
                        SET stock_quantity = ? 
                        WHERE isbn = ?
                    ");
                    $stmt->execute([$new_stock, $order['isbn']]);
                    
                    // 3. Update order status to confirmed
                    $stmt = $pdo->prepare("
                        UPDATE Replenishment_Orders 
                        SET status = 'confirmed', 
                            confirmation_date = NOW(),
                            admin_user_id = ?
                        WHERE order_id = ? 
                          AND status = 'pending'
                    ");
                    $stmt->execute([$_SESSION['user_id'], $order_id]);
                    
                    $pdo->commit();
                    $message = "Order #$order_id confirmed successfully! Stock has been updated.";
                } else {
                    $error = "Order not found or already processed.";
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Error confirming order: " . $e->getMessage();
            }
        }
    } elseif ($action === 'cancel_order') {
        $order_id = $_POST['order_id'] ?? '';
        
        if ($order_id) {
            // For your schema, we don't have 'cancelled' status, only 'pending' and 'confirmed'
            // Let's delete pending orders instead
            $stmt = $pdo->prepare("
                DELETE FROM Replenishment_Orders 
                WHERE order_id = ? 
                  AND status = 'pending'
            ");
            if ($stmt->execute([$order_id])) {
                $message = "Order #$order_id has been cancelled and removed.";
            } else {
                $error = "Error cancelling order.";
            }
        }
    } elseif ($action === 'create_order') {
        $isbn = $_POST['isbn'] ?? '';
        $quantity = intval($_POST['quantity'] ?? 0);
        
        if ($isbn && $quantity > 0) {
            try {
                // Check if book exists
                $stmt = $pdo->prepare("SELECT isbn, title FROM Books WHERE isbn = ?");
                $stmt->execute([$isbn]);
                $book = $stmt->fetch();
                
                if ($book) {
                    // Create new replenishment order
                    $stmt = $pdo->prepare("
                        INSERT INTO Replenishment_Orders (isbn, quantity, admin_user_id, status)
                        VALUES (?, ?, ?, 'pending')
                    ");
                    $stmt->execute([$isbn, $quantity, $_SESSION['user_id']]);
                    
                    $message = "Replenishment order created for: " . htmlspecialchars($book['title']);
                } else {
                    $error = "Book with ISBN $isbn not found.";
                }
            } catch (Exception $e) {
                $error = "Error creating order: " . $e->getMessage();
            }
        } else {
            $error = "Please provide valid ISBN and quantity.";
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$search_query = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// Build query for fetching orders
$query = "
    SELECT 
        ro.order_id,
        ro.isbn,
        ro.order_date,
        ro.quantity,
        ro.status,
        ro.confirmation_date,
        ro.admin_user_id,
        b.title as book_title,
        b.stock_quantity,
        b.threshold,
        b.price,
        b.category,
        p.name as publisher_name,
        u.username as admin_username
    FROM Replenishment_Orders ro
    JOIN Books b ON ro.isbn = b.isbn
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    LEFT JOIN Users u ON ro.admin_user_id = u.user_id
    WHERE 1=1
";

$params = [];

// Apply filters
if ($status_filter && in_array($status_filter, ['pending', 'confirmed'])) {
    $query .= " AND ro.status = ?";
    $params[] = $status_filter;
}

if ($search_query) {
    $query .= " AND (b.title LIKE ? OR b.isbn LIKE ? OR p.name LIKE ?)";
    $search_param = "%$search_query%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$query .= " AND DATE(ro.order_date) BETWEEN ? AND ?";
$params[] = $date_from;
$params[] = $date_to;

$query .= " ORDER BY ro.order_date DESC, ro.status ASC";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Fetch low stock books for quick order creation
$low_stock_books = $pdo->query("
    SELECT b.isbn, b.title, b.stock_quantity, b.threshold, p.name as publisher_name
    FROM Books b
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    WHERE b.stock_quantity < b.threshold
    ORDER BY b.stock_quantity ASC
    LIMIT 10
")->fetchAll();

// Helper function for status badge
function getStatusBadge($status) {
    $badges = [
        'pending' => '<span class="status-badge status-warning">Pending</span>',
        'confirmed' => '<span class="status-badge status-success">Confirmed</span>'
    ];
    return $badges[$status] ?? '<span class="status-badge status-secondary">Unknown</span>';
}

// Helper function to format date
function formatDate($date) {
    if (!$date) return '-';
    return date('M j, Y g:i A', strtotime($date));
}

// Get statistics
$stats = [
    'total' => 0,
    'pending' => 0,
    'confirmed' => 0,
    'total_quantity' => 0
];

if ($orders) {
    $stats['total'] = count($orders);
    foreach ($orders as $order) {
        if ($order['status'] === 'pending') $stats['pending']++;
        if ($order['status'] === 'confirmed') $stats['confirmed']++;
        $stats['total_quantity'] += $order['quantity'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Replenishment Orders | OnlineBookstore Admin</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS matching your admin dashboard style -->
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
            --sidebar-width: 250px;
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

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            padding: 30px;
            width: calc(100% - var(--sidebar-width));
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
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

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background: #2a4bd7;
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-warning {
            background: var(--warning);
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

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border-left: 4px solid var(--primary);
        }

        .stat-card .stat-title {
            font-size: 0.9rem;
            color: var(--secondary);
            margin-bottom: 10px;
            font-weight: 500;
        }

        .stat-card .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
        }

        /* Cards */
        .card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }

        .card-header {
            padding: 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #e0e6ef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h3 {
            margin: 0;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 25px;
        }

        /* Filters */
        .filters {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 15px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.9rem;
        }

        .form-control {
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
            width: 100%;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }

        /* Alerts */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-success {
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }

        .alert-danger {
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }

        /* Tables */
        .table-container {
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
            border-bottom: 2px solid #e0e6ef;
            white-space: nowrap;
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #e0e6ef;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        /* Status Badges */
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-warning {
            background: #fff3cd;
            color: #856404;
        }

        .status-success {
            background: #d4edda;
            color: #155724;
        }

        .status-secondary {
            background: #e9ecef;
            color: #495057;
        }

        /* Stock Indicators */
        .stock-low {
            color: var(--danger);
            font-weight: 600;
        }

        .stock-ok {
            color: var(--success);
            font-weight: 600;
        }

        .stock-critical {
            color: white;
            background: var(--danger);
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: background 0.3s;
        }

        .action-btn.confirm {
            background: #d4edda;
            color: #155724;
        }

        .action-btn.confirm:hover {
            background: #c3e6cb;
        }

        .action-btn.cancel {
            background: #f8d7da;
            color: #721c24;
        }

        .action-btn.cancel:hover {
            background: #f5c6cb;
        }

        /* Create Order Form */
        .create-order-form {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            align-items: end;
        }

        /* Low Stock Books */
        .low-stock-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }

        .low-stock-item {
            background: white;
            border: 1px solid #e0e6ef;
            border-radius: 8px;
            padding: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .book-info h4 {
            margin-bottom: 5px;
            color: var(--dark);
        }

        .book-info .isbn {
            font-size: 0.85rem;
            color: var(--secondary);
            font-family: monospace;
        }

        .stock-info {
            text-align: right;
        }

        .stock-number {
            font-size: 1.2rem;
            font-weight: 700;
        }

        /* No Results */
        .no-results {
            text-align: center;
            padding: 50px 20px;
            color: var(--secondary);
        }

        .no-results i {
            font-size: 3rem;
            margin-bottom: 20px;
            opacity: 0.5;
            display: block;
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
                padding: 20px;
            }
            
            .sidebar:hover ~ .main-content {
                margin-left: var(--sidebar-width);
                width: calc(100% - var(--sidebar-width));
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
            
            .filter-row {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
                min-width: 100px;
            }
            
            .low-stock-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Bookstore Admin</h2>
            <div class="subtitle">Replenishment System</div>
        </div>
        
        <ul class="nav-links">
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_books.php"><i class="fas fa-book"></i> <span>Manage Books</span></a></li>
            <li><a href="add_publisher.php"><i class="fas fa-building"></i> <span>Add Publisher</span></a></li>
            <li><a href="replenishment_orders.php" class="active"><i class="fas fa-truck-loading"></i> <span>Replenishment</span></a></li>
            <li><a href="manage_users.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> <span>Sales</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-truck-loading"></i> Replenishment Orders</h1>
            <div class="header-actions">
                <form method="GET" action="" style="display: flex; gap: 10px;">
                    <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>" 
                           placeholder="Search books..." class="form-control" style="width: 200px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Search
                    </button>
                </form>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-title">Total Orders</div>
                <div class="stat-value"><?= $stats['total'] ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-title">Pending Orders</div>
                <div class="stat-value"><?= $stats['pending'] ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--success);">
                <div class="stat-title">Confirmed Orders</div>
                <div class="stat-value"><?= $stats['confirmed'] ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--info);">
                <div class="stat-title">Total Quantity</div>
                <div class="stat-value"><?= $stats['total_quantity'] ?></div>
            </div>
        </div>

        <!-- Create New Order Form -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-plus-circle"></i> Create New Replenishment Order</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="" class="create-order-form">
                    <input type="hidden" name="action" value="create_order">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="isbn"><i class="fas fa-barcode"></i> Book ISBN</label>
                            <input type="text" id="isbn" name="isbn" class="form-control" 
                                   placeholder="Enter book ISBN" required maxlength="13">
                        </div>
                        
                        <div class="form-group">
                            <label for="quantity"><i class="fas fa-boxes"></i> Quantity</label>
                            <input type="number" id="quantity" name="quantity" class="form-control" 
                                   placeholder="Enter quantity" required min="1" value="10">
                        </div>
                        
                        <div class="form-group">
                            <button type="submit" class="btn btn-primary" style="height: 42px;">
                                <i class="fas fa-plus"></i> Create Order
                            </button>
                        </div>
                    </div>
                    
                    <p style="margin-top: 10px; font-size: 0.9rem; color: var(--secondary);">
                        <i class="fas fa-info-circle"></i> Enter the ISBN of the book you want to reorder and the quantity needed.
                    </p>
                </form>
                
                <?php if ($low_stock_books): ?>
                    <div style="margin-top: 20px;">
                        <h4 style="margin-bottom: 15px; color: var(--dark);">
                            <i class="fas fa-exclamation-triangle"></i> Low Stock Books (Quick Order)
                        </h4>
                        <div class="low-stock-grid">
                            <?php foreach ($low_stock_books as $book): ?>
                                <div class="low-stock-item">
                                    <div class="book-info">
                                        <h4><?= htmlspecialchars(substr($book['title'], 0, 30)) ?><?= strlen($book['title']) > 30 ? '...' : '' ?></h4>
                                        <div class="isbn">ISBN: <?= htmlspecialchars($book['isbn']) ?></div>
                                        <?php if ($book['publisher_name']): ?>
                                            <div style="font-size: 0.85rem; color: var(--secondary);">
                                                <?= htmlspecialchars($book['publisher_name']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="stock-info">
                                        <div class="stock-number <?= $book['stock_quantity'] == 0 ? 'stock-critical' : 'stock-low' ?>">
                                            <?= $book['stock_quantity'] ?>
                                        </div>
                                        <div style="font-size: 0.8rem; color: var(--secondary);">
                                            Threshold: <?= $book['threshold'] ?>
                                        </div>
                                        <button type="button" class="btn btn-warning btn-sm" 
                                                style="margin-top: 5px; padding: 5px 10px; font-size: 0.8rem;"
                                                onclick="document.getElementById('isbn').value='<?= $book['isbn'] ?>'; document.getElementById('quantity').value='<?= max(10, $book['threshold'] - $book['stock_quantity'] + 5) ?>'; document.getElementById('quantity').focus();">
                                            <i class="fas fa-cart-plus"></i> Quick Order
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-filter"></i> Filter Orders</h3>
            </div>
            <div class="card-body">
                <form method="GET" class="filters">
                    <div class="filter-row">
                        <div class="form-group">
                            <label for="status"><i class="fas fa-tag"></i> Status</label>
                            <select name="status" id="status" class="form-control">
                                <option value="">All Status</option>
                                <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="confirmed" <?= $status_filter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="date_from"><i class="fas fa-calendar-alt"></i> From Date</label>
                            <input type="date" name="date_from" id="date_from" class="form-control" 
                                   value="<?= htmlspecialchars($date_from) ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="date_to"><i class="fas fa-calendar-alt"></i> To Date</label>
                            <input type="date" name="date_to" id="date_to" class="form-control" 
                                   value="<?= htmlspecialchars($date_to) ?>">
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Apply Filters
                        </button>
                        <a href="replenishment_orders.php" class="btn btn-outline">
                            <i class="fas fa-times"></i> Clear Filters
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Orders Table -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clipboard-list"></i> Replenishment Orders</h3>
                <span style="font-size: 0.9rem; color: var(--secondary);">
                    <?= count($orders) ?> order(s) found
                </span>
            </div>
            <div class="card-body">
                <?php if (empty($orders)): ?>
                    <div class="no-results">
                        <i class="fas fa-clipboard-check"></i>
                        <h3>No Orders Found</h3>
                        <p>No replenishment orders match your filters.</p>
                        <?php if ($status_filter || $search_query || $date_from != date('Y-m-01') || $date_to != date('Y-m-d')): ?>
                            <a href="replenishment_orders.php" class="btn btn-primary" style="margin-top: 15px;">
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Book Details</th>
                                    <th>Quantity</th>
                                    <th>Order Date</th>
                                    <th>Status</th>
                                    <th>Confirmed By</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td><strong>#<?= $order['order_id'] ?></strong></td>
                                        <td>
                                            <div style="font-weight: 600; color: var(--dark);">
                                                <?= htmlspecialchars($order['book_title']) ?>
                                            </div>
                                            <div style="font-size: 0.85rem; color: var(--secondary);">
                                                ISBN: <?= htmlspecialchars($order['isbn']) ?>
                                                <?php if ($order['publisher_name']): ?>
                                                    • Publisher: <?= htmlspecialchars($order['publisher_name']) ?>
                                                <?php endif; ?>
                                            </div>
                                            <div style="font-size: 0.85rem;">
                                                Stock: <span class="<?= $order['stock_quantity'] < $order['threshold'] ? 'stock-low' : 'stock-ok' ?>">
                                                    <?= $order['stock_quantity'] ?>
                                                </span> / Threshold: <?= $order['threshold'] ?>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?= $order['quantity'] ?></strong> units
                                        </td>
                                        <td>
                                            <?= formatDate($order['order_date']) ?>
                                            <?php if ($order['confirmation_date']): ?>
                                                <br>
                                                <small style="color: var(--success);">
                                                    Confirmed: <?= formatDate($order['confirmation_date']) ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= getStatusBadge($order['status']) ?>
                                        </td>
                                        <td>
                                            <?= $order['admin_username'] ? htmlspecialchars($order['admin_username']) : '-' ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <?php if ($order['status'] === 'pending'): ?>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="confirm_order">
                                                        <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                                        <button type="submit" class="action-btn confirm" 
                                                                onclick="return confirm('Confirm order #<?= $order['order_id'] ?> for <?= $order['quantity'] ?> copies of \"<?= htmlspecialchars(addslashes($order['book_title'])) ?>\"? This will update stock to <?= $order['stock_quantity'] + $order['quantity'] ?> units.')">
                                                            <i class="fas fa-check"></i> Confirm
                                                        </button>
                                                    </form>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="cancel_order">
                                                        <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                                        <button type="submit" class="action-btn cancel" 
                                                                onclick="return confirm('Cancel order #<?= $order['order_id'] ?>?')">
                                                            <i class="fas fa-times"></i> Cancel
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span style="color: var(--secondary); font-size: 0.9rem;">
                                                        <i class="fas fa-check-circle"></i> Processed
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Auto-close alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Set default date range to last 30 days
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            const thirtyDaysAgo = new Date();
            thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
            const thirtyDaysAgoStr = thirtyDaysAgo.toISOString().split('T')[0];
            
            // Set date fields if empty
            const dateFrom = document.getElementById('date_from');
            const dateTo = document.getElementById('date_to');
            
            if (!dateFrom.value) {
                dateFrom.value = thirtyDaysAgoStr;
            }
            if (!dateTo.value) {
                dateTo.value = today;
            }
            
            // Validate date range
            dateFrom.addEventListener('change', function() {
                if (dateTo.value && this.value > dateTo.value) {
                    dateTo.value = this.value;
                }
            });
            
            dateTo.addEventListener('change', function() {
                if (dateFrom.value && this.value < dateFrom.value) {
                    dateFrom.value = this.value;
                }
            });
        });
    </script>
</body>
</html>