<?php
// shopping_cart.php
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

// Get or create shopping cart
$stmt = $pdo->prepare("SELECT cart_id FROM Shopping_Carts WHERE user_id = ?");
$stmt->execute([$user_id]);
$cart = $stmt->fetch();

if (!$cart) {
    $stmt = $pdo->prepare("INSERT INTO Shopping_Carts (user_id) VALUES (?)");
    $stmt->execute([$user_id]);
    $cart_id = $pdo->lastInsertId();
} else {
    $cart_id = $cart['cart_id'];
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_quantity'])) {
        $cart_item_id = $_POST['cart_item_id'];
        $quantity = $_POST['quantity'];
        
        if ($quantity > 0) {
            $stmt = $pdo->prepare("UPDATE Cart_Items SET quantity = ? WHERE cart_item_id = ? AND cart_id = ?");
            $stmt->execute([$quantity, $cart_item_id, $cart_id]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM Cart_Items WHERE cart_item_id = ? AND cart_id = ?");
            $stmt->execute([$cart_item_id, $cart_id]);
        }
    } elseif (isset($_POST['remove_item'])) {
        $cart_item_id = $_POST['cart_item_id'];
        $stmt = $pdo->prepare("DELETE FROM Cart_Items WHERE cart_item_id = ? AND cart_id = ?");
        $stmt->execute([$cart_item_id, $cart_id]);
    } elseif (isset($_POST['clear_cart'])) {
        $stmt = $pdo->prepare("DELETE FROM Cart_Items WHERE cart_id = ?");
        $stmt->execute([$cart_id]);
    }
    
    header("Location: shopping_cart.php");
    exit;
}

// Get cart items with book details
$stmt = $pdo->prepare("
    SELECT ci.cart_item_id, ci.isbn, ci.quantity, b.title, b.price, b.stock_quantity,
           b.category, p.name as publisher_name
    FROM Cart_Items ci
    JOIN Books b ON ci.isbn = b.isbn
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    WHERE ci.cart_id = ?
    ORDER BY ci.added_date DESC
");
$stmt->execute([$cart_id]);
$cart_items = $stmt->fetchAll();

// Calculate totals
$subtotal = 0;
foreach ($cart_items as $item) {
    $subtotal += $item['price'] * $item['quantity'];
}
$tax = $subtotal * 0.08; // 8% tax
$shipping = count($cart_items) > 0 ? 5.00 : 0; // $5 shipping
$total = $subtotal + $tax + $shipping;

function money($v) {
    return number_format((float)$v, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart | OnlineBookstore</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --danger: #e74c3c;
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
        
        .cart-container {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }
        
        @media (max-width: 992px) {
            .cart-container {
                grid-template-columns: 1fr;
            }
        }
        
        .cart-items {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        
        .cart-summary {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            height: fit-content;
        }
        
        .cart-item {
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 20px;
            padding: 20px 0;
            border-bottom: 1px solid #eee;
            align-items: start;
        }
        
        .cart-item:last-child {
            border-bottom: none;
        }
        
        .item-image {
            width: 80px;
            height: 100px;
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            border-radius: 5px;
        }
        
        .item-details {
            flex: 1;
        }
        
        .item-title {
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 5px;
        }
        
        .item-isbn {
            color: var(--secondary);
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        
        .item-price {
            color: var(--primary);
            font-weight: bold;
            font-size: 1.1rem;
        }
        
        .item-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            align-items: flex-end;
        }
        
        .quantity-selector {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .quantity-selector input {
            width: 60px;
            padding: 5px;
            text-align: center;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
        }
        
        .btn-success {
            background: var(--success);
            color: white;
        }
        
        .btn:hover {
            opacity: 0.9;
        }
        
        .cart-actions {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .summary-total {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--dark);
        }
        
        .empty-cart {
            text-align: center;
            padding: 40px 20px;
            color: var(--secondary);
        }
        
        .stock-warning {
            color: #dc3545;
            font-size: 0.9rem;
            margin-top: 5px;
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
            <a href="shopping_cart.php" class="active"><i class="fas fa-shopping-cart"></i> Cart</a>
            <a href="past_orders.php"><i class="fas fa-history"></i> Orders</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="container">
        <h1 class="page-title">
            <i class="fas fa-shopping-cart"></i> Shopping Cart
        </h1>
        
        <?php if(empty($cart_items)): ?>
        <div class="empty-cart">
            <i class="fas fa-shopping-cart fa-4x" style="margin-bottom: 20px; color: #ddd;"></i>
            <h3>Your cart is empty</h3>
            <p>Add some books to your cart to get started!</p>
            <a href="search_books.php" class="btn btn-primary" style="margin-top: 20px;">
                <i class="fas fa-book"></i> Browse Books
            </a>
        </div>
        <?php else: ?>
        <div class="cart-container">
            <!-- Cart Items -->
            <div class="cart-items">
                <form method="POST" action="shopping_cart.php">
                    <?php foreach($cart_items as $item): ?>
                    <div class="cart-item">
                        <div class="item-image">
                            <i class="fas fa-book fa-2x"></i>
                        </div>
                        
                        <div class="item-details">
                            <div class="item-title"><?= htmlspecialchars($item['title']) ?></div>
                            <div class="item-isbn">ISBN: <?= $item['isbn'] ?></div>
                            <div class="item-price">$<?= money($item['price']) ?></div>
                            
                            <?php if($item['stock_quantity'] < $item['quantity']): ?>
                            <div class="stock-warning">
                                <i class="fas fa-exclamation-triangle"></i> 
                                Only <?= $item['stock_quantity'] ?> in stock
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="item-actions">
                            <div class="quantity-selector">
                                <input type="hidden" name="cart_item_id" value="<?= $item['cart_item_id'] ?>">
                                <label>Qty:</label>
                                <input type="number" name="quantity" value="<?= $item['quantity'] ?>" 
                                       min="1" max="<?= min($item['stock_quantity'], 10) ?>">
                                <button type="submit" name="update_quantity" class="btn btn-primary">
                                    <i class="fas fa-sync"></i>
                                </button>
                            </div>
                            
                            <button type="submit" name="remove_item" class="btn btn-danger">
                                <i class="fas fa-trash"></i> Remove
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </form>
                
                <!-- Cart Actions -->
                <div class="cart-actions">
                    <form method="POST" action="shopping_cart.php" onsubmit="return confirm('Clear entire cart?')">
                        <button type="submit" name="clear_cart" class="btn btn-danger">
                            <i class="fas fa-trash-alt"></i> Clear Cart
                        </button>
                    </form>
                    
                    <a href="search_books.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Continue Shopping
                    </a>
                </div>
            </div>
            
            <!-- Order Summary -->
            <div class="cart-summary">
                <h3 style="margin-bottom: 20px; color: var(--dark);">Order Summary</h3>
                
                <div class="summary-row">
                    <span>Subtotal (<?= count($cart_items) ?> items)</span>
                    <span>$<?= money($subtotal) ?></span>
                </div>
                
                <div class="summary-row">
                    <span>Shipping</span>
                    <span>$<?= money($shipping) ?></span>
                </div>
                
                <div class="summary-row">
                    <span>Tax (8%)</span>
                    <span>$<?= money($tax) ?></span>
                </div>
                
                <div class="summary-row summary-total">
                    <span>Total</span>
                    <span>$<?= money($total) ?></span>
                </div>
                
                <a href="checkout.php" class="btn btn-success" style="width: 100%; text-align: center; margin-top: 20px; padding: 12px;">
                    <i class="fas fa-lock"></i> Proceed to Checkout
                </a>
                
                <p style="font-size: 0.9rem; color: var(--secondary); margin-top: 15px; text-align: center;">
                    <i class="fas fa-shield-alt"></i> Secure checkout
                </p>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        OnlineBookstore &copy; <?= date('Y') ?>
    </div>
</body>
</html>