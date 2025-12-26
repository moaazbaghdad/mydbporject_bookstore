<?php
// past_orders.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Database connection
$dbHost = '127.0.0.1';
$dbName = 'OnlineBookstore';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Get order details if order_id is specified
$order_id = $_GET['order_id'] ?? null;

if ($order_id) {
    // Get specific order details
    $stmt = $pdo->prepare("
        SELECT s.*, 
               GROUP_CONCAT(DISTINCT CONCAT(b.title, ' (x', si.quantity, ')') SEPARATOR ', ') as items,
               COUNT(si.sale_item_id) as item_count,
               SUM(si.subtotal) as calculated_total
        FROM Sales s
        LEFT JOIN Sale_Items si ON s.sale_id = si.sale_id
        LEFT JOIN Books b ON si.isbn = b.isbn
        WHERE s.sale_id = ? AND s.user_id = ?
        GROUP BY s.sale_id
    ");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch();
    
    if (!$order) {
        $order = null;
    } else {
        // Get detailed items
        $stmt = $pdo->prepare("
            SELECT si.*, b.title, b.isbn
            FROM Sale_Items si
            JOIN Books b ON si.isbn = b.isbn
            WHERE si.sale_id = ?
            ORDER BY si.sale_item_id
        ");
        $stmt->execute([$order_id]);
        $order_items = $stmt->fetchAll();
    }
} else {
    // Get all orders
    $stmt = $pdo->prepare("
        SELECT s.sale_id, s.sale_date, s.total_amount, s.status,
               COUNT(si.sale_item_id) as item_count
        FROM Sales s
        LEFT JOIN Sale_Items si ON s.sale_id = si.sale_id
        WHERE s.user_id = ?
        GROUP BY s.sale_id
        ORDER BY s.sale_date DESC
    ");
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll();
}

function money($v) {
    return number_format((float)$v, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $order_id ? 'Order Details' : 'Order History' ?> | OnlineBookstore</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --light: #f8f9fa;
            --dark: #2c3e50;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .header {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
            text-decoration: none;
        }
        
        .nav-links {
            display: flex;
            gap: 20px;
            align-items: center;
        }
        
        .nav-links a {
            text-decoration: none;
            color: var(--dark);
            padding: 8px 15px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        
        .nav-links a:hover, .nav-links a.active {
            background: var(--primary);
            color: white;
        }
        
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .page-title {
            color: var(--dark);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: var(--primary);
            text-decoration: none;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }
        
        .order-id {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--dark);
        }
        
        .order-date {
            color: var(--secondary);
        }
        
        .order-status {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .status-completed { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        
        .order-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .info-group {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
        }
        
        .info-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .info-group span {
            color: var(--secondary);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: var(--dark);
        }
        
        tfoot td {
            font-weight: bold;
            font-size: 1.1rem;
            color: var(--dark);
        }
        
        .orders-list {
            display: grid;
            gap: 15px;
        }
        
        .order-card {
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 20px;
            align-items: center;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            text-decoration: none;
            color: inherit;
            transition: transform 0.3s;
        }
        
        .order-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .order-icon {
            width: 50px;
            height: 50px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .order-summary {
            flex: 1;
        }
        
        .order-meta {
            display: flex;
            gap: 15px;
            color: var(--secondary);
            font-size: 0.9rem;
            margin-top: 5px;
        }
        
        .order-amount {
            font-weight: bold;
            font-size: 1.2rem;
            color: var(--primary);
        }
        
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--secondary);
        }
        
        .footer {
            text-align: center;
            padding: 20px;
            color: var(--secondary);
            border-top: 1px solid #eee;
            margin-top: 40px;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <a href="customer_dashboard.php" class="logo">OnlineBookstore</a>
        
        <div class="nav-links">
            <a href="customer_dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
            <a href="search_books.php"><i class="fas fa-search"></i> Search</a>
            <a href="shopping_cart.php"><i class="fas fa-shopping-cart"></i> Cart</a>
            <a href="past_orders.php" class="active"><i class="fas fa-history"></i> Orders</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="container">
        <?php if($order_id && $order): ?>
        <!-- Order Details -->
        <a href="past_orders.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Orders
        </a>
        
        <h1 class="page-title">
            <i class="fas fa-receipt"></i> Order #<?= $order['sale_id'] ?>
        </h1>
        
        <div class="card">
            <div class="order-header">
                <div>
                    <div class="order-id">Order #<?= $order['sale_id'] ?></div>
                    <div class="order-date">
                        <i class="far fa-calendar"></i> 
                        <?= date('F d, Y - h:i A', strtotime($order['sale_date'])) ?>
                    </div>
                </div>
                <div class="order-status status-<?= $order['status'] ?>">
                    <?= ucfirst($order['status']) ?>
                </div>
            </div>
            
            <div class="order-info">
                <div class="info-group">
                    <label>Payment Method</label>
                    <span>Credit Card ending in <?= $order['credit_card_last4'] ?></span>
                </div>
                <div class="info-group">
                    <label>Expires</label>
                    <span><?= $order['credit_card_expiry'] ?></span>
                </div>
                <div class="info-group">
                    <label>Shipping Address</label>
                    <span><?= htmlspecialchars($order['shipping_address']) ?></span>
                </div>
            </div>
            
            <h3 style="margin-bottom: 15px; color: var(--dark);">Order Items</h3>
            
            <table>
                <thead>
                    <tr>
                        <th>Book</th>
                        <th>ISBN</th>
                        <th>Quantity</th>
                        <th>Unit Price</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($order_items as $item): ?>
                    <tr>
                        <td><?= htmlspecialchars($item['title']) ?></td>
                        <td><?= $item['isbn'] ?></td>
                        <td><?= $item['quantity'] ?></td>
                        <td>$<?= money($item['unit_price']) ?></td>
                        <td>$<?= money($item['subtotal']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="text-align: right;">Total:</td>
                        <td>$<?= money($order['total_amount']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        
        <?php elseif($order_id && !$order): ?>
        <!-- Order not found -->
        <div class="card" style="text-align: center; padding: 50px;">
            <i class="fas fa-exclamation-circle fa-3x" style="color: #dc3545; margin-bottom: 20px;"></i>
            <h2>Order Not Found</h2>
            <p>The order you're looking for doesn't exist or you don't have permission to view it.</p>
            <a href="past_orders.php" class="btn" style="display: inline-block; margin-top: 20px;">
                <i class="fas fa-arrow-left"></i> Back to Orders
            </a>
        </div>
        
        <?php else: ?>
        <!-- Order List -->
        <h1 class="page-title">
            <i class="fas fa-history"></i> Order History
        </h1>
        
        <?php if(empty($orders)): ?>
        <div class="empty-state">
            <i class="fas fa-shopping-bag fa-4x" style="margin-bottom: 20px; color: #ddd;"></i>
            <h3>No orders yet</h3>
            <p>Your order history will appear here after you make a purchase.</p>
            <a href="search_books.php" class="btn" style="display: inline-block; margin-top: 20px;">
                <i class="fas fa-book"></i> Start Shopping
            </a>
        </div>
        <?php else: ?>
        <div class="orders-list">
            <?php foreach($orders as $order): ?>
            <a href="past_orders.php?order_id=<?= $order['sale_id'] ?>" class="order-card">
                <div class="order-icon">
                    <i class="fas fa-shopping-bag"></i>
                </div>
                
                <div class="order-summary">
                    <div style="font-weight: bold;">Order #<?= $order['sale_id'] ?></div>
                    <div class="order-meta">
                        <span><i class="far fa-calendar"></i> <?= date('M d, Y', strtotime($order['sale_date'])) ?></span>
                        <span><i class="fas fa-box"></i> <?= $order['item_count'] ?> item(s)</span>
                        <span class="status-<?= $order['status'] ?>" style="display: inline-block; padding: 3px 8px; border-radius: 10px; font-size: 0.8rem;">
                            <?= ucfirst($order['status']) ?>
                        </span>
                    </div>
                </div>
                
                <div class="order-amount">
                    $<?= money($order['total_amount']) ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        OnlineBookstore &copy; <?= date('Y') ?>
    </div>
</body>
</html>