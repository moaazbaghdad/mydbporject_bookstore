<?php
// customer_dashboard.php
session_start();

// Check if customer is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit;
}

// Database connection
$dbHost = '127.0.0.1';
$dbName = 'OnlineBookstore';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Get user info
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Get cart count
$stmt = $pdo->prepare("
    SELECT COUNT(*) as cart_count 
    FROM Shopping_Carts sc 
    JOIN Cart_Items ci ON sc.cart_id = ci.cart_id 
    WHERE sc.user_id = ?
");
$stmt->execute([$user_id]);
$cart_count = $stmt->fetch()['cart_count'];

// Get recent orders
$stmt = $pdo->prepare("
    SELECT s.sale_id, s.sale_date, s.total_amount, s.status, 
           COUNT(si.sale_item_id) as item_count
    FROM Sales s
    LEFT JOIN Sale_Items si ON s.sale_id = si.sale_id
    WHERE s.user_id = ?
    GROUP BY s.sale_id
    ORDER BY s.sale_date DESC
    LIMIT 5
");
$stmt->execute([$user_id]);
$recent_orders = $stmt->fetchAll();

// FIXED: Get recommended books - Fixed the MariaDB LIMIT issue
$stmt = $pdo->prepare("
    -- First, get user's purchased categories
    WITH UserCategories AS (
        SELECT DISTINCT b.category
        FROM Sale_Items si
        JOIN Sales s ON si.sale_id = s.sale_id
        JOIN Books b ON si.isbn = b.isbn
        WHERE s.user_id = ?
    )
    -- Then get books from those categories
    SELECT b.* 
    FROM Books b
    WHERE b.stock_quantity > 0 
    AND (
        -- If user has purchased before, show books from their categories
        EXISTS (SELECT 1 FROM UserCategories uc WHERE uc.category = b.category)
        OR 
        -- If user has no purchases yet, show random books
        NOT EXISTS (SELECT 1 FROM UserCategories)
    )
    ORDER BY RAND()
    LIMIT 6
");
$stmt->execute([$user_id]);
$recommended_books = $stmt->fetchAll();

// Alternative approach if CTE doesn't work in your MariaDB version
if (empty($recommended_books)) {
    // Simple fallback: Get random books
    $stmt = $pdo->prepare("
        SELECT b.* 
        FROM Books b
        WHERE b.stock_quantity > 0 
        ORDER BY RAND()
        LIMIT 6
    ");
    $stmt->execute();
    $recommended_books = $stmt->fetchAll();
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
    <title>My Account | OnlineBookstore</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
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
        
        .cart-icon {
            position: relative;
        }
        
        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--primary);
            color: white;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            justify-content: center;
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
        
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .welcome-section {
            background: linear-gradient(135deg, var(--primary), #3a56d4);
            color: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
        }
        
        .welcome-section h1 {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }
        
        @media (max-width: 768px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .card-header h2 {
            font-size: 1.3rem;
            color: var(--dark);
        }
        
        .btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 0.9rem;
        }
        
        .btn:hover {
            background: #3a56d4;
        }
        
        .book-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .book-card {
            border: 1px solid #eee;
            border-radius: 8px;
            overflow: hidden;
            transition: transform 0.3s;
        }
        
        .book-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .book-image {
            height: 200px;
            background: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--secondary);
        }
        
        .book-info {
            padding: 15px;
        }
        
        .book-title {
            font-weight: 600;
            margin-bottom: 5px;
            height: 40px;
            overflow: hidden;
        }
        
        .book-price {
            color: var(--primary);
            font-weight: bold;
            font-size: 1.1rem;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-completed { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        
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
            <a href="customer_dashboard.php" class="active"><i class="fas fa-home"></i> Dashboard</a>
            <a href="search_books.php"><i class="fas fa-search"></i> Search Books</a>
            <a href="shopping_cart.php" class="cart-icon">
                <i class="fas fa-shopping-cart"></i>
                <?php if($cart_count > 0): ?>
                <span class="cart-count"><?= $cart_count ?></span>
                <?php endif; ?>
            </a>
            <a href="past_orders.php"><i class="fas fa-history"></i> Orders</a>
            <a href="edit_profile.php"><i class="fas fa-user"></i> Profile</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="container">
        <!-- Welcome Section -->
        <div class="welcome-section">
            <h1>Welcome back, <?= htmlspecialchars($user['first_name']) ?>!</h1>
            <p>Browse our collection of books or continue shopping from where you left off.</p>
        </div>
        
        <div class="dashboard-grid">
            <!-- Left Column -->
            <div>
                <!-- Recommended Books -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-star"></i> Recommended For You</h2>
                    </div>
                    
                    <div class="book-grid">
                        <?php foreach($recommended_books as $book): ?>
                        <div class="book-card">
                            <div class="book-image">
                                <i class="fas fa-book fa-3x"></i>
                            </div>
                            <div class="book-info">
                                <div class="book-title"><?= htmlspecialchars(substr($book['title'], 0, 40)) ?><?= strlen($book['title']) > 40 ? '...' : '' ?></div>
                                <div class="book-price">$<?= money($book['price']) ?></div>
                                <div style="font-size: 0.9rem; color: var(--secondary); margin: 5px 0;"><?= $book['category'] ?></div>
                                <a href="add_to_cart.php?isbn=<?= $book['isbn'] ?>" class="btn" style="width: 100%; text-align: center; margin-top: 10px;">
                                    <i class="fas fa-cart-plus"></i> Add to Cart
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        
                        <?php if(empty($recommended_books)): ?>
                        <div style="grid-column: 1 / -1; text-align: center; padding: 30px; color: var(--secondary);">
                            <i class="fas fa-book-open fa-3x" style="margin-bottom: 15px;"></i>
                            <p>Start shopping to get personalized recommendations!</p>
                            <a href="search_books.php" class="btn">Browse Books</a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px;">
                        <a href="search_books.php" class="btn" style="display: flex; align-items: center; justify-content: center; gap: 10px;">
                            <i class="fas fa-search"></i> Search Books
                        </a>
                        <a href="shopping_cart.php" class="btn" style="background: var(--success); display: flex; align-items: center; justify-content: center; gap: 10px;">
                            <i class="fas fa-shopping-cart"></i> View Cart
                        </a>
                        <a href="past_orders.php" class="btn" style="background: var(--secondary); display: flex; align-items: center; justify-content: center; gap: 10px;">
                            <i class="fas fa-history"></i> Order History
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Right Column -->
            <div>
                <!-- Recent Orders -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Recent Orders</h2>
                        <a href="past_orders.php" class="btn">View All</a>
                    </div>
                    
                    <div class="table-content">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Date</th>
                                    <th>Items</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recent_orders as $order): ?>
                                <tr>
                                    <td>#<?= $order['sale_id'] ?></td>
                                    <td><?= date('M d, Y', strtotime($order['sale_date'])) ?></td>
                                    <td><?= $order['item_count'] ?> item(s)</td>
                                    <td><strong>$<?= money($order['total_amount']) ?></strong></td>
                                    <td><span class="status-badge status-<?= $order['status'] ?>"><?= ucfirst($order['status']) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                                
                                <?php if(empty($recent_orders)): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; padding: 20px; color: var(--secondary);">
                                        <i class="fas fa-shopping-bag fa-2x" style="margin-bottom: 10px;"></i>
                                        <p>No orders yet</p>
                                        <a href="search_books.php" class="btn" style="margin-top: 10px;">Start Shopping</a>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Account Summary -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-user-circle"></i> Account Summary</h2>
                    </div>
                    <div style="padding: 10px 0;">
                        <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee;">
                            <span>Member Since:</span>
                            <strong><?= date('M Y', strtotime($user['registration_date'])) ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee;">
                            <span>Total Orders:</span>
                            <strong><?= count($recent_orders) ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 10px 0;">
                            <span>Email:</span>
                            <strong><?= htmlspecialchars($user['email']) ?></strong>
                        </div>
                    </div>
                    <a href="edit_profile.php" class="btn" style="width: 100%; text-align: center; margin-top: 15px;">
                        <i class="fas fa-edit"></i> Edit Profile
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        OnlineBookstore Customer Portal &copy; <?= date('Y') ?> | <?= date('F j, Y, g:i a') ?>
    </div>
</body>
</html>